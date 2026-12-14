<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Delivery\EntryTargetResolver;
use Thallo\Render\Contribution\RenderContributionRegistry;
use Thallo\Render\Contribution\TemplatePathContributor;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Themes\Check\DrawnTemplates;
use Thallo\Render\Themes\Check\TemplateDependencies;
use Thallo\Render\Themes\Check\TemplateGraph;
use Thallo\Render\Themes\Check\TemplateLayers;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Twig\RenderDepthExtension;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Loader\ArrayLoader;

/** What a theme's templates need, looked up in the order the site uses: real folders, real sources. */
final class TemplateGraphTest extends TestCase
{
    private const REPO = __DIR__ . '/../../..';

    /** What the embeds below draw into. */
    private const BOX = '{% block a %}{% endblock %}';

    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/thallo-template-graph-' . bin2hex(random_bytes(4));
        foreach (['theme', 'pack', 'default', 'off'] as $layer) {
            mkdir($this->tmp . '/' . $layer, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->tmp, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->tmp);
    }

    public function testAMissingIncludeNamesFileAndLine(): void
    {
        $this->write('theme', ['page.twig' => "<main>\n{% include 'partials/gone.twig' %}\n</main>"]);

        self::assertSame(
            [[
                'file' => 'page.twig',
                'line' => 2,
                'message' => 'include target "partials/gone.twig" does not exist.',
                'refuses' => true,
            ]],
            array_map(static fn (ThemeProblem $p): array => $p->toArray(), $this->problems()),
        );
    }

    /** For one theme under the edits of many workspaces: each file is taken apart once. */
    public function testOneThatRemembersAnswersTheSameForEverySetOfEdits(): void
    {
        $this->write('theme', [
            'a.twig' => "{% include 'b.twig' %}{% include 'of-off.twig' %}",
            'b.twig' => "{% if x %}{% include 'gone.twig' %}{% endif %}",
            'index.twig' => "{% extends 'a.twig' %}",
        ]);
        $this->write('off', ['of-off.twig' => 'x']);
        $layers = new TemplateLayers(
            "{$this->tmp}/theme",
            ["{$this->tmp}/pack"],
            "{$this->tmp}/default",
            switchedOff: ["{$this->tmp}/off" => 'Commerce'],
        );
        $edits = [
            [],
            ['b.twig' => "{% include 'a.twig' %}"],
            ['b.twig' => 'x'],
            ['a.twig' => "{% include 'b.twig' %}", 'c.twig' => "\n{% include 'gone.twig' %}"],
            ['b.twig' => "{% include 'a.twig' %}"],
            ['c.twig' => '{% if %}'],
            [],
        ];
        $remembers = $this->graph()->remembering();
        foreach ($edits as $i => $of) {
            $under = $layers->withOverrides($of);
            self::assertEquals($this->graph()->problems($under), $remembers->problems($under), "set {$i}");
        }
    }

    public function testOneThatRemembersReadsAFileOnce(): void
    {
        $this->write('theme', ['a.twig' => str_repeat('{% if a %}{{ b }}{% endif %}', 4000)]);
        $graph = $this->graph()->remembering();
        $times = [];
        for ($i = 0; $i < 4; $i++) {
            $start = hrtime(true);
            $graph->problems($this->layers()->withOverrides(['b.twig' => (string) $i]));
            $times[] = hrtime(true) - $start;
        }
        self::assertLessThan($times[0] / 4, min(array_slice($times, 1)));
    }

    public function testAMissingParentIsAProblem(): void
    {
        $this->write('theme', ['page.twig' => "{% extends 'layout.twig' %}"]);

        self::assertSame(['page.twig:1 extends target "layout.twig" does not exist.'], $this->lines());
    }

    public function testAMissingBlockTemplateIsAProblem(): void
    {
        $this->write('theme', ['page.twig' => "\n{{ block('title', 'gone.twig') }}"]);

        self::assertSame(['page.twig:2 block target "gone.twig" does not exist.'], $this->lines());
    }

    /** The site takes it, when it is saved and when it is drawn. */
    #[DataProvider('variableBlockTemplates')]
    public function testAVariableBlockTemplateIsANotice(string $source): void
    {
        $expected = [['page.twig:1 the template of block() is not a constant string, so it is not checked.', false]];
        $seen = static fn (array $problems): array => array_map(
            static fn (ThemeProblem $p): array => [self::format([$p])[0], $p->refuses],
            $problems,
        );

        self::assertSame($expected, $seen($this->problems(['page.twig' => $source])));
        $this->write('theme', ['page.twig' => $source]);
        self::assertSame($expected, $seen($this->problems()));
    }

    /** @return iterable<string, array{string}> */
    public static function variableBlockTemplates(): iterable
    {
        yield 'drawn' => ["{{ block('title', data.template) }}"];
        yield 'asked for' => ["{% if block('title', data.template) is defined %}x{% endif %}"];
    }

    /**
     * A page the site draws all the same fails while the pack is off. Nothing else does.
     *
     * @param array<string,string> $templates the theme's
     * @param array<string,bool> $expected file => whether it refuses
     */
    #[DataProvider('needsOfASwitchedOffPack')]
    public function testWhatASwitchedOffPackWouldSupply(array $templates, array $expected): void
    {
        $this->write('off', ['shop/_card.twig' => "{% include 'nowhere.twig' %}", 'shop/product.twig' => 'x']);
        $this->write('theme', $templates);
        $folders = fn (array $packs, array $off): TemplateLayers
            => new TemplateLayers($this->tmp . '/theme', $packs, $this->tmp . '/default', switchedOff: $off);
        $off = $folders([], [$this->tmp . '/off' => 'Commerce']);

        foreach ([$off, $off->withOverrides($templates)] as $layers) {
            $seen = [];
            foreach ($this->graph()->problems($layers) as $problem) {
                if (str_starts_with($problem->message, 'draws itself again')) {
                    continue;
                }
                self::assertSame('needs "shop/_card.twig" from Commerce, which is switched off.', $problem->message);
                self::assertSame(['Commerce', null], [$problem->pack, $problem->missing]);
                $seen[$problem->file] = $problem->refuses;
            }
            self::assertSame($expected, $seen);
            self::assertNotContains('shop/_card.twig', $layers->names());
            self::assertNull($layers->get('shop/_card.twig'));
        }
        // On, only the pack's own fault is left.
        $refusals = array_filter(
            $this->graph()->problems($folders([$this->tmp . '/off'], [])),
            static fn (ThemeProblem $problem): bool => $problem->refuses,
        );
        self::assertSame(
            ['shop/_card.twig:1 include target "nowhere.twig" does not exist.'],
            self::format(array_values($refusals)),
        );
    }

    /** @return iterable<string, array{array<string,string>, array<string,bool>}> */
    public static function needsOfASwitchedOffPack(): iterable
    {
        $card = "{% include 'shop/_card.twig' %}";
        $if = static fn (string $what): string => "{% if data.x %}{$what}{% endif %}";
        $partial = "{% include 'partials/p.twig' %}";
        $layout = '{% block head %}{% endblock %}<main>{% block main %}{% endblock %}</main>';
        $fills = static fn (string $block, string $with): string
            => "{% extends 'layout.twig' %}{% block {$block} %}{$with}{% endblock %}";

        yield 'a page that always needs it' => [['index.twig' => $card], ['index.twig' => true]];
        yield 'the function' => [['index.twig' => "{{ include('shop/_card.twig') }}"], ['index.twig' => true]];
        yield 'as its parent' => [['entry.twig' => "{% extends 'shop/_card.twig' %}"], ['entry.twig' => true]];
        yield 'as an embed' => [['404.twig' => "{% embed 'shop/_card.twig' %}{% endembed %}"], ['404.twig' => true]];
        yield 'its macros' => [['error.twig' => "{% import 'shop/_card.twig' as m %}"], ['error.twig' => true]];
        yield 'in a block of the page itself' => [
            ['index.twig' => "{% block main %}{$card}{% endblock %}"],
            ['index.twig' => true],
        ];

        yield 'the pack has the page too' => [['shop/product.twig' => $card], ['shop/product.twig' => false]];
        yield 'a partial only such a page uses' => [
            ['shop/product.twig' => $partial, 'partials/p.twig' => $card],
            ['partials/p.twig' => false],
        ];
        yield "a page that uses the theme's copy of one of the pack's" => [
            ['shop/product.twig' => $card, 'index.twig' => "{% include 'shop/product.twig' %}"],
            ['shop/product.twig' => false],
        ];
        yield 'a partial that a page uses as well' => [
            ['shop/product.twig' => $partial, 'index.twig' => $partial, 'partials/p.twig' => $card],
            ['partials/p.twig' => true],
        ];
        yield 'in a condition' => [['index.twig' => $if($card)], ['index.twig' => false]];
        yield 'ignored when missing' => [['index.twig' => "{% include 'shop/_card.twig' ignore missing %}"], []];
        yield 'a condition on the way' => [
            ['index.twig' => $if($partial), 'partials/p.twig' => $card],
            ['partials/p.twig' => false],
        ];
        yield 'a condition on one way, none on the other' => [
            ['index.twig' => $if($partial) . "{% include 'partials/q.twig' %}", 'partials/q.twig' => $partial,
                'partials/p.twig' => $card],
            ['partials/p.twig' => true],
        ];
        $sometimes = ['entry/a', 'terms/a', 'listing/a', 'archive/a', 'layouts/entry', 'search/results', 'terms'];
        foreach ([...$sometimes, 'listing'] as $name) {
            yield "{$name}, which this site may not draw" => [["{$name}.twig" => $card], ["{$name}.twig" => false]];
        }
        yield 'nothing refers to it' => [['partials/p.twig' => $card], ['partials/p.twig' => false]];
        yield 'a block, drawn where somebody put it' => [['blocks/a.twig' => $card], ['blocks/a.twig' => false]];

        yield 'in what a page puts into its layout' => [
            ['layout.twig' => $layout, 'index.twig' => $fills('main', $card)],
            ['index.twig' => true],
        ];
        yield 'in a block its layout does not draw' => [
            ['layout.twig' => $layout, 'index.twig' => $fills('aside', $card)],
            ['index.twig' => false],
        ];
        yield 'in a block its layout draws in a condition' => [
            ['layout.twig' => $if('{% block main %}{% endblock %}'), 'index.twig' => $fills('main', $card)],
            ['index.twig' => false],
        ];
        yield 'in a block of the layout that the page keeps' => [
            ['layout.twig' => "{% block head %}{$card}{% endblock %}", 'index.twig' => $fills('main', 'x')],
            ['layout.twig' => true],
        ];
        yield 'in a block of the layout that the page replaces' => [
            ['layout.twig' => "{% block head %}{$card}{% endblock %}", 'index.twig' => $fills('head', 'x')],
            ['layout.twig' => false],
        ];
        yield 'in one that the page adds to' => [
            [
                'layout.twig' => "{% block head %}{$card}{% endblock %}",
                'index.twig' => $fills('head', '{{ parent() }}'),
            ],
            ['layout.twig' => true],
        ];
        $head = "{% block head %}{$card}{% endblock %}";
        yield 'in one that the page replaces through use' => [
            [
                'layout.twig' => $head,
                'blocks/parts.twig' => '{% block head %}x{% endblock %}',
                'index.twig' => "{% extends 'layout.twig' %}{% use 'blocks/parts.twig' %}",
            ],
            ['layout.twig' => false],
        ];
        yield 'in one that the layout between them replaces through use' => [
            [
                'layout.twig' => $head,
                'blocks/parts.twig' => '{% block head %}x{% endblock %}',
                'wide.twig' => "{% extends 'layout.twig' %}{% use 'blocks/parts.twig' %}",
                'index.twig' => "{% extends 'wide.twig' %}",
            ],
            ['layout.twig' => false],
        ];
        yield 'in one that an embed replaces through use' => [
            [
                'layout.twig' => $head,
                'blocks/parts.twig' => '{% block head %}x{% endblock %}',
                'index.twig' => "{% embed 'layout.twig' %}{% use 'blocks/parts.twig' %}{% endembed %}",
            ],
            ['layout.twig' => false],
        ];
        yield 'in a block inside one that the page replaces' => [
            [
                'layout.twig' => "{% block main %}{% block deep %}{$card}{% endblock %}{% endblock %}",
                'index.twig' => $fills('main', 'x'),
            ],
            ['layout.twig' => false],
        ];
        yield 'through two layouts' => [
            [
                'layout.twig' => $layout,
                'wide.twig' => $fills('main', '{% block wide %}{% endblock %}'),
                'index.twig' => "{% extends 'wide.twig' %}{% block wide %}{$card}{% endblock %}",
            ],
            ['index.twig' => true],
        ];
        yield 'in what an embed fills in' => [
            [
                'box.twig' => '{% block a %}{% endblock %}',
                'index.twig' => "{% embed 'box.twig' %}{% block a %}{$card}{% endblock %}{% endembed %}",
            ],
            ['index.twig' => true],
        ];
        yield 'in a circle' => [
            ['index.twig' => "{$partial}{$card}", 'partials/p.twig' => $if("{% include 'index.twig' %}")],
            ['index.twig' => true],
        ];
    }

    /** An upload is checked while others wait for it, and may hold two thousand files. */
    public function testEachTemplateIsParsedOnce(): void
    {
        $templates = ['index.twig' => "{% include 'p0.twig' %}"];
        for ($i = 0; $i < 60; $i++) {
            $next = $i + 1;
            $templates["p{$i}.twig"] = "{% extends 'p{$next}.twig' %}"
                . "{% set a %}{% include 'p{$next}.twig' %}{% endset %}";
        }
        $templates['p60.twig'] = "{% include 'shop/_card.twig' %}";
        $this->write('off', ['shop/_card.twig' => 'x']);
        $this->write('theme', $templates);
        $counting = new class extends AbstractExtension {
            public int $parsed = 0;

            /** Each parse has an environment of its own, which asks for these once. */
            public function getFunctions(): array
            {
                $this->parsed++;
                return [];
            }
        };

        $problems = (new TemplateGraph(new TemplateDependencies($counting)))->problems(new TemplateLayers(
            $this->tmp . '/theme',
            [],
            $this->tmp . '/default',
            switchedOff: [$this->tmp . '/off' => 'Commerce'],
        ));

        self::assertSame(
            [['p60.twig', true]],
            array_map(static fn (ThemeProblem $p): array => [$p->file, $p->refuses], $problems),
        );
        self::assertSame(count($templates), $counting->parsed);
    }

    /** Two thousand pages on a layout of thousands of blocks would take minutes. */
    public function testItStopsAfterSoManyBlocks(): void
    {
        $this->write('off', ['shop/_card.twig' => 'x']);
        $this->write('theme', [
            'index.twig' => "{% include 'a.twig' %}{% include 'b.twig' %}",
            'a.twig' => "{% extends 'layout.twig' %}",
            'b.twig' => "{% include 'shop/_card.twig' %}",
            'layout.twig' => '{% block x %}{% endblock %}{% block y %}{% endblock %}',
        ]);
        $layers = new TemplateLayers(
            $this->tmp . '/theme',
            [],
            $this->tmp . '/default',
            switchedOff: [$this->tmp . '/off' => 'Commerce'],
        );
        $parser = new TemplateDependencies(
            new RenderContextExtension(null, $this->createStub(EntryTargetResolver::class)),
        );
        $outlines = [];
        foreach ($layers->names() as $name) {
            $module = $parser->parse((string) ($layers->get($name)['source'] ?? ''), $name);
            self::assertNotNull($module);
            $outlines[$name] = DrawnTemplates::outline($module, $name);
        }

        // Outside the blocks counts as one: index 1, a 1 + layout 3, b 1.
        self::assertSame([], (new DrawnTemplates($layers, $outlines, 5))->needsOfSwitchedOffPacks());
        self::assertCount(1, (new DrawnTemplates($layers, $outlines, 6))->needsOfSwitchedOffPacks());
    }

    /** The renderer stops such a page before it gets there. */
    public function testAChainLongerThanTheRendererAllowsIsNotFollowedToItsEnd(): void
    {
        $this->write('off', ['shop/_card.twig' => 'x']);
        $limit = RenderDepthExtension::LIMIT;
        foreach ([$limit => true, $limit + 1 => false] as $length => $refuses) {
            $templates = ['index.twig' => "{% extends 'p2.twig' %}"];
            for ($i = 2; $i < $length; $i++) {
                $next = $i + 1;
                $templates["p{$i}.twig"] = "{% extends 'p{$next}.twig' %}";
            }
            $templates["p{$length}.twig"] = "{% include 'shop/_card.twig' %}";
            $problems = $this->graph()->problems(new TemplateLayers(
                null,
                [],
                $this->tmp . '/default',
                $templates,
                [$this->tmp . '/off' => 'Commerce'],
            ));
            self::assertSame([$refuses], array_column($problems, 'refuses'), "{$length} templates");
        }
    }

    /** Each pack off by itself, and both. */
    #[DataProvider('switchedOffPacks')]
    public function testWhatThalloShipsNeverRefusesWhateverPackIsOff(string ...$off): void
    {
        $packs = ['Commerce' => 'thallo-commerce', 'Accounts' => 'thallo-account', 'Search' => 'thallo-search'];
        $folder = static fn (string $pack): string => self::REPO . "/packages/{$packs[$pack]}/templates";
        $problems = $this->graph()->problems(new TemplateLayers(
            null,
            array_map($folder, array_values(array_diff(array_keys($packs), $off))),
            self::REPO . '/packages/thallo-render/themes/default/templates',
            switchedOff: array_combine(array_map($folder, $off), $off),
        ));

        self::assertSame([], self::format(array_values(array_filter(
            $problems,
            static fn (ThemeProblem $problem): bool => $problem->refuses || $problem->pack !== null,
        ))));
    }

    /** @return iterable<string, list<string>> */
    public static function switchedOffPacks(): iterable
    {
        yield 'Commerce' => ['Commerce'];
        yield 'Accounts' => ['Accounts'];
        yield 'both' => ['Commerce', 'Accounts'];
    }

    public function testAFileThatIsThereIsNotASwitchedOffPacks(): void
    {
        $this->write('off', ['shop/_buy.twig' => 'x']);
        $this->write('theme', ['page.twig' => "{% include 'shop/_buy.twig' %}", 'shop/_buy.twig' => 'x']);

        self::assertSame([], $this->graph()->problems(new TemplateLayers(
            $this->tmp . '/theme',
            [],
            $this->tmp . '/default',
            switchedOff: [$this->tmp . '/off' => 'Commerce'],
        )));
    }

    /** A block of the template itself needs no other file, and neither do its own macros. */
    public function testATemplatesOwnBlocksAndMacrosNeedNothing(): void
    {
        $this->write('theme', ['page.twig' => '{% import _self as m %}{% macro a() %}a{% endmacro %}'
            . "{% block title %}t{% endblock %}{{ block('title') }}{{ m.a() }}"]);

        self::assertSame([], $this->lines());
    }

    #[DataProvider('targetsThatAreNotConstant')]
    public function testATargetThatIsNotConstantIsAProblemInAThemeOrAnOverride(string $source, string $kind): void
    {
        $this->write('default', ['a.twig' => 'a', 'b.twig' => 'b']);
        $expected = ["page.twig:1 {$kind} target must be a constant string."];

        self::assertSame($expected, $this->lines(['page.twig' => $source]));
        $this->write('theme', ['page.twig' => $source]);
        self::assertSame($expected, $this->lines());
    }

    /** @return iterable<string, array{string, string}> */
    public static function targetsThatAreNotConstant(): iterable
    {
        yield 'include, a variable' => ['{% include data.x %}', 'include'];
        yield 'include, a list' => ["{% include ['a.twig', 'b.twig'] %}", 'include'];
        yield 'include, ignore missing' => ['{% include data.x ignore missing %}', 'include'];
        yield 'include(), a list' => ["{{ include(['a.twig', 'b.twig']) }}", 'include'];
        yield 'extends, a list' => ["{% extends ['a.twig', 'b.twig'] %}", 'extends'];
        yield 'extends, a ternary' => ["{% extends data.x ? 'a.twig' : 'b.twig' %}", 'extends'];
        yield 'embed, a variable' => ['{% embed data.x %}{% endembed %}', 'embed'];
        yield 'import, a variable' => ['{% import data.x as m %}', 'import'];
    }

    public function testATargetThatIsNotConstantIsSkippedInAPackAndTheDefault(): void
    {
        $this->write('pack', ['a.twig' => '{% include data.x %}']);
        $this->write('default', ['b.twig' => "{% extends data.x ? 'a.twig' : 'c.twig' %}"]);

        self::assertSame([], $this->lines());
    }

    public function testAMissingTargetInAPackOrTheDefaultIsStillAProblem(): void
    {
        $this->write('pack', ['a.twig' => "{% include 'gone.twig' %}"]);
        $this->write('default', ['b.twig' => "{% include 'gone.twig' %}"]);

        self::assertSame([
            'a.twig:1 include target "gone.twig" does not exist.',
            'b.twig:1 include target "gone.twig" does not exist.',
        ], $this->lines());
    }

    public function testIgnoreMissingIsOptionalAsATagAndAsAFunction(): void
    {
        $this->write('theme', ['page.twig' => implode("\n", [
            "{% include 'gone.twig' ignore missing %}",
            "{{ include('gone.twig', ignore_missing = true) }}",
            "{{ include('gone.twig', {}, true, true) }}",
            "{% embed 'gone.twig' ignore missing %}{% endembed %}",
            "{{ include(ignore_missing: true, template: 'gone.twig') }}",
            "{{ include('gone.twig', ignore_missing = false) }}",
            "{{ include('gone.twig', {}, true) }}",
            "{{ include('gone.twig', ignore_missing = data.maybe) }}",
            "{{ include(ignore_missing: false, template: 'gone.twig') }}",
        ])]);

        self::assertSame([
            'page.twig:6 include target "gone.twig" does not exist.',
            'page.twig:7 include target "gone.twig" does not exist.',
            'page.twig:8 include target "gone.twig" does not exist.',
            'page.twig:9 include target "gone.twig" does not exist.',
        ], $this->lines());
    }

    public function testATemplateTheDefaultSuppliesIsNotMissing(): void
    {
        $this->write('theme', ['page.twig' => "{% extends 'layout.twig' %}"]);
        $this->write('default', ['layout.twig' => '<html></html>']);

        self::assertSame([], $this->lines());
    }

    public function testATemplateAPackSuppliesIsNotMissing(): void
    {
        $this->write('theme', ['page.twig' => "{% include 'shop/card.twig' %}"]);
        $this->write('pack', ['shop/card.twig' => 'card']);

        self::assertSame([], $this->lines());
    }

    /** The site's loader tidies a name and loads any file, so neither is missing. */
    public function testANameIsReadTheWayTheSiteReadsIt(): void
    {
        $this->write('theme', [
            'page.twig' => "{% include './partials//card.twig' %}{% include 'logo.svg' %}{% include '../x.twig' %}",
            'partials/card.twig' => 'card',
            'logo.svg' => '<svg/>',
        ]);
        file_put_contents($this->tmp . '/x.twig', 'outside the templates folder');

        self::assertSame(['page.twig:1 include target "../x.twig" does not exist.'], $this->lines());
    }

    public function testAnExtendsCircleThroughAPackTemplateRefuses(): void
    {
        $this->write('theme', ['layout.twig' => "\n{% extends 'shop/page.twig' %}"]);
        $this->write('pack', ['shop/page.twig' => "{% extends 'layout.twig' %}"]);
        $this->write('default', ['layout.twig' => '<html></html>']);

        $problems = $this->problems();
        self::assertSame(
            ['layout.twig:2 never ends: layout.twig > shop/page.twig > layout.twig.'],
            self::format($problems),
        );
        self::assertTrue($problems[0]->refuses);
    }

    #[DataProvider('stepsThatAlwaysRun')]
    public function testAnUnconditionalSelfIncludeRefuses(string $source): void
    {
        $this->write('theme', ['_tree.twig' => $source]);

        $problems = $this->problems();
        self::assertSame(['_tree.twig:1 never ends: _tree.twig > _tree.twig.'], self::format($problems));
        self::assertTrue($problems[0]->refuses);
        $this->assertNeverEnds(['_tree.twig' => $source, 'box.twig' => self::BOX], '_tree.twig');
    }

    /** @return iterable<string, array{string}> */
    public static function stepsThatAlwaysRun(): iterable
    {
        yield 'the tag' => ["<ul>{% include '_tree.twig' %}</ul>"];
        yield 'the function' => ["{{ include('_tree.twig') }}"];
        yield 'in a block' => ["{% block a %}{% include '_tree.twig' %}{% endblock %}"];
        yield 'in a captured value' => ["{% set x %}{% include '_tree.twig' %}{% endset %}"];
        yield 'ignore missing, but it exists' => ["{% include '_tree.twig' ignore missing %}"];
        yield 'both always and sometimes' => [
            "{% if data.x %}{% include '_tree.twig' %}{% endif %}{% include '_tree.twig' %}",
        ];
        yield 'a block drawn both always and sometimes' => [
            "{% if data.x %}{% block a %}{% include '_tree.twig' %}{% endblock %}{% endif %}{{ block('a') }}",
        ];
        yield 'extends' => ["{% extends '_tree.twig' %}"];
        yield 'use' => ["{% use '_tree.twig' %}"];
        yield 'embed' => ["{% embed '_tree.twig' %}{% endembed %}"];
    }

    #[DataProvider('stepsThatSometimesRun')]
    public function testAConditionalSelfIncludeIsANotice(string $source): void
    {
        $this->write('theme', ['_tree.twig' => $source]);

        $problems = $this->problems();
        self::assertSame([
            '_tree.twig:1 draws itself again; the renderer stops it at ' . RenderDepthExtension::LIMIT
                . ' levels: _tree.twig > _tree.twig.',
        ], self::format($problems));
        self::assertFalse($problems[0]->refuses);
    }

    /** It draws nothing, but it loads the template it names. */
    public function testAskingWhetherABlockIsThereIsNoStep(): void
    {
        $this->write('theme', [
            'ask.twig' => "{% if block('a', 'ask.twig') is defined %}x{% endif %}"
                . "{{ block('a', 'ask.twig') is not defined ? 'x' : 'y' }}",
            'lost.twig' => "{{ block('a', 'nowhere.twig') is defined ? 'x' : 'y' }}",
        ]);

        self::assertSame(['lost.twig:1 block target "nowhere.twig" does not exist.'], $this->lines());
    }

    /** @return iterable<string, array{string}> */
    public static function stepsThatSometimesRun(): iterable
    {
        yield 'if' => ["{% if data.x %}{% include '_tree.twig' %}{% endif %}"];
        yield 'else' => ["{% if data.x %}x{% else %}{% include '_tree.twig' %}{% endif %}"];
        yield 'for' => ["{% for x in data.kids %}{% include '_tree.twig' %}{% endfor %}"];
        yield 'a macro' => ["{% macro m() %}{% include '_tree.twig' %}{% endmacro %}"];
        yield 'a ternary' => ["{{ data.x ? include('_tree.twig') : '' }}"];
        yield 'and' => ["{{ data.x and include('_tree.twig') }}"];
        yield 'or' => ["{{ data.x or include('_tree.twig') }}"];
        yield '??' => ["{{ data.x ?? include('_tree.twig') }}"];
        yield '?:' => ["{{ data.x ?: include('_tree.twig') }}"];
        yield 'block()' => ["{{ block('a', '_tree.twig') }}"];
        yield 'an arrow function' => ["{{ data.kids|map(k => include('_tree.twig'))|join }}"];
        yield 'a block the template only asks about' => [
            "{% if data.x %}{% block a %}{% include '_tree.twig' %}{% endblock %}{% endif %}"
                . "{{ block('a') is defined ? 'y' : 'n' }}{% set x = block('a') is defined %}",
        ];
        yield 'inside what an embed draws' => [
            "{% embed 'box.twig' %}{% block a %}{% include '_tree.twig' %}{% endblock %}{% endembed %}",
        ];
        yield 'a block inside an if' => [
            "{% if data.x %}{% block a %}{% include '_tree.twig' %}{% endblock %}{% endif %}",
        ];
        yield 'an embed inside an if' => ["{% if data.x %}{% embed '_tree.twig' %}{% endembed %}{% endif %}"];
        yield 'inside an embed inside an if' => [
            "{% if data.x %}{% embed 'box.twig' %}{% block a %}{% include '_tree.twig' %}{% endblock %}"
                . '{% endembed %}{% endif %}',
        ];
    }

    /**
     * A child may replace the block that holds the include, so the circle may end: these do.
     *
     * @param array<string,string> $templates
     */
    #[DataProvider('circlesAReplacedBlockEnds')]
    public function testACircleThroughABlockAChildMayReplaceIsANotice(array $templates, string $problem): void
    {
        $this->write('theme', $templates);

        $problems = $this->problems();
        self::assertSame([$problem], self::format($problems));
        self::assertFalse($problems[0]->refuses);
        foreach (array_keys($templates) as $name) {
            self::assertSame('x', self::render($templates, $name));
        }
    }

    /** @return iterable<string, array{array<string,string>, string}> */
    public static function circlesAReplacedBlockEnds(): iterable
    {
        $again = 'draws itself again; the renderer stops it at 128 levels:';
        yield 'extends' => [
            [
                'layout.twig' => "{% block h %}{% include 'h.twig' %}{% endblock %}",
                'h.twig' => "{% extends 'layout.twig' %}{% block h %}x{% endblock %}",
            ],
            "h.twig:1 {$again} h.twig > layout.twig > h.twig.",
        ];
        yield 'an embed, which extends too' => [
            [
                'box.twig' => "{% block h %}{% include 'h.twig' %}{% endblock %}",
                'h.twig' => "{% embed 'box.twig' %}{% block h %}x{% endblock %}{% endembed %}",
            ],
            "box.twig:1 {$again} box.twig > h.twig > box.twig.",
        ];
        yield 'use' => [
            [
                'parts.twig' => "{% block h %}{% include 'page.twig' %}{% endblock %}",
                'page.twig' => "{% use 'parts.twig' %}{% block h %}x{% endblock %}",
            ],
            "page.twig:1 {$again} page.twig > parts.twig > page.twig.",
        ];
        yield 'an embed of itself, in the block it replaces' => [
            ['a.twig' => "{% block h %}{% embed 'a.twig' %}{% block h %}x{% endblock %}{% endembed %}{% endblock %}"],
            "a.twig:1 {$again} a.twig > a.twig.",
        ];
    }

    /** @param array<string,string> $templates */
    #[DataProvider('circlesThatNeverEnd')]
    public function testACircleOfStepsThatAlwaysRunRefuses(array $templates, int $line): void
    {
        $this->write('theme', $templates);

        $problems = $this->problems();
        self::assertSame(["a.twig:{$line} never ends: a.twig > b.twig > a.twig."], self::format($problems));
        self::assertTrue($problems[0]->refuses);
        $this->assertNeverEnds($templates, 'a.twig');
    }

    /** @return iterable<string, array{array<string,string>, int}> */
    public static function circlesThatNeverEnd(): iterable
    {
        $child = "{% extends 'b.twig' %}{% block h %}x{% endblock %}";
        $always = "{% include 'a.twig' %}";
        $sometimes = "{% if data.x %}{% include 'a.twig' %}{% endif %}";
        $inBlock = "{% block h %}{% include 'a.twig' %}{% endblock %}";

        yield 'extends only' => [['a.twig' => $child, 'b.twig' => "{% extends 'a.twig' %}"], 1];
        yield 'use only' => [['a.twig' => "{% use 'b.twig' %}", 'b.twig' => "{% use 'a.twig' %}"], 1];
        yield 'an include in a block nothing replaces' => [
            ['a.twig' => "{% include 'b.twig' %}", 'b.twig' => $inBlock],
            1,
        ];
        yield 'extends and an include outside any block' => [['a.twig' => $child, 'b.twig' => $always], 1];
        // A step that may not run does not hide one that does, whichever comes first.
        foreach (['on one line' => '', 'on two lines' => "\n"] as $where => $gap) {
            yield "always, then in a block, {$where}" => [
                ['a.twig' => $child, 'b.twig' => $always . $gap . $inBlock],
                1,
            ];
            yield "in a block, then always, {$where}" => [
                ['a.twig' => $child, 'b.twig' => $inBlock . $gap . $always],
                1,
            ];
            yield "always, then in an if, {$where}" => [
                ['a.twig' => $child, 'b.twig' => $always . $gap . $sometimes],
                1,
            ];
            yield "in an if, then always, {$where}" => [
                ['a.twig' => $child, 'b.twig' => $sometimes . $gap . $always],
                1,
            ];
        }
        // The include draws b.twig with its own block, whatever the extends replaces. A child
        // template may include outside its blocks only to keep the result.
        $kept = "{% set kept %}{% include 'b.twig' %}{% endset %}";
        yield 'extends, then an include of the same file' => [
            ['a.twig' => $child . "\n" . $kept, 'b.twig' => $inBlock],
            2,
        ];
        yield 'an include, then extends of the same file' => [
            ['a.twig' => $kept . "\n" . $child, 'b.twig' => $inBlock],
            1,
        ];
    }

    /** Twig takes no blocks from a template that extends or draws outside them, so these fail at once. */
    #[DataProvider('useCirclesTwigRefuses')]
    public function testAUseCircleWithNothingToReplaceRefuses(string $used): void
    {
        $templates = ['a.twig' => "{% use 'b.twig' %}", 'b.twig' => $used];
        $this->write('theme', $templates);

        $problems = $this->problems();
        self::assertSame(['a.twig:1 never ends: a.twig > b.twig > a.twig.'], self::format($problems));
        self::assertTrue($problems[0]->refuses);
        $this->expectExceptionMessage('cannot be used as a trait');
        self::render($templates, 'a.twig');
    }

    /** @return iterable<string, array{string}> */
    public static function useCirclesTwigRefuses(): iterable
    {
        yield 'use and extends' => ["{% extends 'a.twig' %}"];
        yield 'an include outside any block' => ["{% block h %}{% endblock %}{% include 'a.twig' %}"];
    }

    /** One on a line runs sometimes and one is in a block: neither makes the other certain. */
    public function testTwoStepsThatMayNotRunDoNotMakeOneThatAlwaysDoes(): void
    {
        $templates = [
            'a.twig' => "{% extends 'b.twig' %}{% block h %}x{% endblock %}",
            'b.twig' => "{% if data.x %}{% include 'a.twig' %}{% endif %}"
                . "{% block h %}{% include 'a.twig' %}{% endblock %}",
        ];
        $this->write('theme', $templates);

        self::assertSame(
            ['a.twig:1 draws itself again; the renderer stops it at 128 levels: a.twig > b.twig > a.twig.'],
            $this->lines(),
        );
        self::assertSame('x', self::render($templates, 'a.twig'));
    }

    public function testAMissingTargetNamedTwiceOnALineIsOneProblem(): void
    {
        $this->write('theme', [
            'page.twig' => "{% include 'gone.twig' %}{% block a %}{% include 'gone.twig' %}{% endblock %}",
        ]);

        self::assertSame(['page.twig:1 include target "gone.twig" does not exist.'], $this->lines());
    }

    /** Importing a template draws none of it, so a circle of imports ends by itself. */
    public function testAnImportCircleIsFineAndAMissingImportIsAProblem(): void
    {
        $this->write('theme', [
            'a.twig' => "{% import 'b.twig' as b %}{% macro x() %}x{% endmacro %}",
            'b.twig' => "{% from 'a.twig' import x %}",
            'c.twig' => "{% import 'gone.twig' as g %}\n{% from 'gone.twig' import x %}",
        ]);

        self::assertSame([
            'c.twig:1 import target "gone.twig" does not exist.',
            'c.twig:2 import target "gone.twig" does not exist.',
        ], $this->lines());
    }

    public function testAMissingUseAndAMissingEmbedAreProblems(): void
    {
        $this->write('theme', ['a.twig' => implode("\n", [
            "{% use 'gone.twig' %}",
            "{% embed 'gone.twig' %}",
            "{% block x %}{% embed 'box.twig' %}{% block y %}",
            "{% include 'gone.twig' %}{% endblock %}{% endembed %}{% endblock %}",
            '{% endembed %}',
        ])]);

        self::assertSame([
            'a.twig:1 use target "gone.twig" does not exist.',
            'a.twig:2 embed target "gone.twig" does not exist.',
            'a.twig:4 include target "gone.twig" does not exist.',
        ], $this->lines());
    }

    public function testEachCircleIsReportedOnceAtItsFirstTemplate(): void
    {
        $this->write('theme', [
            'c.twig' => "{% include 'b.twig' %}",
            'b.twig' => "\n{% include 'c.twig' %}{% if data.x %}{% include 'a.twig' %}{% endif %}",
            'a.twig' => "{% include 'b.twig' %}",
            'page.twig' => "{% include 'c.twig' %}",
        ]);

        // a.twig goes round through b.twig too, but only sometimes: the certain circle is the one named.
        self::assertSame(['b.twig:2 never ends: b.twig > c.twig > b.twig.'], $this->lines());
    }

    public function testCirclesThatShareNoTemplateAreEachReported(): void
    {
        $this->write('theme', [
            'a.twig' => "{% include 'b.twig' %}",
            'b.twig' => "{% include 'a.twig' %}{% if data.x %}{% include 'c.twig' %}{% endif %}",
            'c.twig' => "{% include 'c.twig' %}{% if data.x %}{% include 'a.twig' %}{% endif %}",
            'd.twig' => "{% if data.x %}{% include 'd.twig' %}{% endif %}",
        ]);

        self::assertSame([
            'a.twig:1 never ends: a.twig > b.twig > a.twig.',
            'c.twig:1 never ends: c.twig > c.twig.',
            'd.twig:1 draws itself again; the renderer stops it at 128 levels: d.twig > d.twig.',
        ], $this->lines());
    }

    /** An upload is not trusted: one long ring is answered quickly, and its name stays short. */
    public function testALongRingIsFoundQuickly(): void
    {
        $templates = [];
        for ($i = 0; $i < 2000; $i++) {
            $templates[sprintf('t%04d.twig', $i)] = sprintf("{%% include 't%04d.twig' %%}", ($i + 1) % 2000);
        }
        $layers = $this->layers()->withOverrides($templates);

        $start = hrtime(true);
        $lines = self::format($this->graph()->problems($layers));
        self::assertLessThan(20, (hrtime(true) - $start) / 1e9);
        self::assertSame(['t0000.twig:1 never ends: t0000.twig > t0001.twig > t0002.twig > t0003.twig > ... > '
            . 't1998.twig > t1999.twig > t0000.twig.'], $lines);
    }

    public function testManyTemplatesWithNoCircleAreReadQuickly(): void
    {
        $templates = [];
        for ($i = 0; $i < 2000; $i++) {
            $source = '';
            for ($to = $i + 1; $to <= min($i + 10, 1999); $to++) {
                $source .= sprintf("{%% include 't%04d.twig' %%}\n", $to);
            }
            $templates[sprintf('t%04d.twig', $i)] = $source;
        }
        $layers = $this->layers()->withOverrides($templates);

        $start = hrtime(true);
        $lines = self::format($this->graph()->problems($layers));
        self::assertLessThan(20, (hrtime(true) - $start) / 1e9);
        self::assertSame([], $lines);
    }

    public function testAnOverrideThatNeedsARemovedPartialNamesTheOverride(): void
    {
        $this->write('theme', ['page.twig' => 'page']);
        $override = ['page.twig' => "<p></p>\n{% include 'partials/removed.twig' %}"];

        self::assertSame([], $this->lines());
        self::assertSame(
            ['page.twig:2 include target "partials/removed.twig" does not exist.'],
            $this->lines($override),
        );
    }

    /** The loader drops an override of these two, and neither is walked whoever supplies it. */
    public function testTheDiskOnlyTemplatesAreNeverWalkedOrOverridden(): void
    {
        $this->write('default', ['blocks/html.twig' => 'html']);
        $this->write('theme', ['blocks/shortcode.twig' => "{% include data.x %}{% include 'gone.twig' %}"]);
        $override = ['blocks/html.twig' => "{% include 'gone.twig' %}"];

        self::assertSame([], $this->lines($override));
        self::assertSame(
            ['source' => 'html', 'layer' => 'default'],
            $this->layers()->withOverrides($override)->get('blocks/html.twig'),
        );
    }

    /**
     * Whether the parent draws the block is the parent's to say, so none of these is certain to go on.
     *
     * @param array<string,string> $templates
     */
    #[DataProvider('blocksAnotherTemplateDraws')]
    public function testAnIncludeInABlockAnotherTemplateDrawsIsANotice(array $templates, string $html): void
    {
        $this->write('theme', $templates);

        $problems = $this->problems();
        self::assertSame([
            'tree.twig:1 draws itself again; the renderer stops it at 128 levels: tree.twig > tree.twig.',
        ], self::format($problems));
        self::assertFalse($problems[0]->refuses);
        $item = ['t' => 'A', 'kids' => [['t' => 'B', 'kids' => [['t' => 'C', 'kids' => []]]]]];
        self::assertSame($html, self::render($templates, 'tree.twig', ['item' => $item]));
    }

    /** @return iterable<string, array{array<string,string>, string}> */
    public static function blocksAnotherTemplateDraws(): iterable
    {
        $card = '<li>{{ item.t }}{% if item.kids %}{% block kids %}{% endblock %}{% endif %}</li>';
        $block = "{% block kids %}{% include 'tree.twig' with {item: item.kids[0]} %}{% endblock %}";
        $tree = '<li>A<li>B<li>C</li></li></li>';

        yield 'extends' => [['card.twig' => $card, 'tree.twig' => "{% extends 'card.twig' %}" . $block], $tree];
        yield 'embed' => [
            ['card.twig' => $card, 'tree.twig' => "{% embed 'card.twig' %}" . $block . '{% endembed %}'],
            $tree,
        ];
        yield 'a block the parent never draws' => [
            ['card.twig' => '<li>{{ item.t }}</li>', 'tree.twig' => "{% extends 'card.twig' %}" . $block],
            '<li>A</li>',
        ];
    }

    /**
     * `layout` draws `part`, which draws `layout`: it never ends, and nothing draws `layout` itself.
     *
     * @param array<string,string> $templates
     */
    #[DataProvider('circlesNothingReaches')]
    public function testACircleReachedOnlyThroughTemplatesThatReplaceItsBlockIsANotice(
        array $templates,
        string $page = 'page.twig',
    ): void {
        $this->write('theme', $templates);

        $problems = $this->problems();
        self::assertSame(
            ['layout.twig:1 draws itself again; the renderer stops it at 128 levels: '
                . 'layout.twig > part.twig > layout.twig.'],
            self::format($problems),
        );
        self::assertFalse($problems[0]->refuses);
        self::assertSame('x', self::render($templates, $page));
        $this->assertNeverEnds($templates, 'layout.twig');
    }

    /** @return iterable<string, array{0: array<string,string>, 1?: string}> */
    public static function circlesNothingReaches(): iterable
    {
        $circle = [
            'layout.twig' => "{% block h %}{% include 'part.twig' %}{% endblock %}",
            'part.twig' => "{% include 'layout.twig' %}",
        ];
        $page = "{% extends 'layout.twig' %}{% block h %}x{% endblock %}";
        yield 'extends' => [$circle + ['page.twig' => $page]];
        yield 'two pages' => [$circle + ['page.twig' => $page, 'index.twig' => $page]];
        yield 'an embed' => [
            $circle + [
                'page.twig' => "{% embed 'layout.twig' %}{% block h %}x{% endblock %}{% endembed %}",
            ],
        ];
        yield 'a layout between them' => [
            $circle + [
                'middle.twig' => "{% extends 'layout.twig' %}{% block other %}{% endblock %}",
                'page.twig' => "{% extends 'middle.twig' %}{% block h %}x{% endblock %}",
            ],
        ];
        yield 'a layout between them that replaces it' => [
            $circle + [
                'middle.twig' => $page,
                'page.twig' => "{% extends 'middle.twig' %}",
            ],
        ];
        yield 'what only asks about it' => [
            $circle + [
                'page.twig' => $page,
                'ask.twig' => "{{ block('h', 'layout.twig') is defined ? 'x' }}",
            ],
            'ask.twig',
        ];
    }

    /** @param array<string,string> $templates */
    #[DataProvider('circlesAPageReaches')]
    public function testACircleThatAPageCanReachStillRefuses(array $templates, string $page = 'other.twig'): void
    {
        $templates += [
            'page.twig' => "{% extends 'layout.twig' %}{% block h %}x{% endblock %}",
            'layout.twig' => "{% block h %}{% include 'part.twig' %}{% endblock %}",
            'part.twig' => "{% include 'layout.twig' %}",
        ];
        $this->write('default', ['index.twig' => 'x']);
        $this->write('theme', $templates);

        $problems = $this->problems();
        self::assertCount(1, $problems);
        self::assertStringContainsString('never ends: ', $problems[0]->message);
        self::assertTrue($problems[0]->refuses);
        $this->assertNeverEnds($templates, $page);
    }

    /** @return iterable<string, array{0: array<string,string>, 1?: string}> */
    public static function circlesAPageReaches(): iterable
    {
        yield 'a page that leaves the block' => [['other.twig' => "{% extends 'layout.twig' %}"]];
        yield 'a page that replaces another block' => [
            ['other.twig' => "{% extends 'layout.twig' %}{% block x %}x{% endblock %}"],
        ];
        yield 'a page that keeps the block as well' => [
            ['other.twig' => "{% extends 'layout.twig' %}{% block h %}{{ parent() }}{% endblock %}"],
        ];
        yield 'a page that may keep it' => [
            [
                'other.twig' => "{% extends 'layout.twig' %}"
                    . '{% block h %}{% if 1 %}{{ parent() }}{% endif %}{% endblock %}',
            ],
        ];
        yield 'a page that includes it' => [['other.twig' => "{% include 'layout.twig' %}"]];
        yield 'a page that includes the part' => [['other.twig' => "{% include 'part.twig' %}"]];
        yield 'a page that draws the block' => [['other.twig' => "{{ block('h', 'layout.twig') }}"]];
        yield 'a page through a layout between them' => [
            [
                'middle.twig' => "{% extends 'layout.twig' %}",
                'other.twig' => "{% extends 'middle.twig' %}",
                'ends.twig' => "{% extends 'middle.twig' %}{% block h %}x{% endblock %}",
            ],
        ];
        yield 'a page that includes the layout between them' => [
            [
                'middle.twig' => "{% extends 'layout.twig' %}",
                'other.twig' => "{% include 'middle.twig' %}",
                'ends.twig' => "{% extends 'middle.twig' %}{% block h %}x{% endblock %}",
            ],
        ];
        yield 'an embed in the layout that has a block of that name' => [
            [
                'layout.twig' => "{% block h %}{% include 'part.twig' %}{% endblock %}{% embed 'box.twig' %}"
                    . "{% block h %}{% include 'part.twig' %}{% endblock %}{% endembed %}",
                'box.twig' => '{% block h %}{% endblock %}',
            ],
            'page.twig',
        ];
        yield 'the circle holds a page in a folder' => [
            [
                'account/login.twig' => "{% block h %}{% include 'part.twig' %}{% endblock %}",
                'part.twig' => "{% include 'account/login.twig' %}",
                'layout.twig' => 'x',
                'page.twig' => "{% extends 'account/login.twig' %}{% block h %}x{% endblock %}",
            ],
            'account/login.twig',
        ];
        yield 'a page in a folder is a layout too' => [
            [
                'entry/post.twig' => "{% extends 'layout.twig' %}",
                'page.twig' => "{% extends 'entry/post.twig' %}{% block h %}x{% endblock %}",
            ],
            'entry/post.twig',
        ];
        yield 'a page that uses it, and an embed that replaces the block, on one line' => [
            [
                'other.twig' => "{% use 'layout.twig' %}{{ block('h') }}"
                    . "{% embed 'plain.twig' %}{% use 'layout.twig' %}{% block h %}x{% endblock %}{% endembed %}",
                'plain.twig' => 'x',
            ],
        ];
        yield 'a page that uses it, and an embed that replaces the block, on two lines' => [
            [
                'other.twig' => "{% use 'layout.twig' %}{{ block('h') }}" . "\n"
                    . "{% embed 'plain.twig' %}{% use 'layout.twig' %}{% block h %}x{% endblock %}{% endembed %}",
                'plain.twig' => 'x',
            ],
        ];
        yield 'the circle holds a page of the site' => [
            [
                'index.twig' => "{% block h %}{% include 'part.twig' %}{% endblock %}",
                'part.twig' => "{% include 'index.twig' %}",
                'layout.twig' => 'x',
                'page.twig' => "{% extends 'index.twig' %}{% block h %}x{% endblock %}",
            ],
            'index.twig',
        ];
        yield 'a second part of the layout outside the block' => [
            [
                'layout.twig' => "{% block h %}{% include 'part.twig' %}{% endblock %}{% include 'part.twig' %}",
            ],
            'page.twig',
        ];
    }

    /** A new page that the site draws by its name must be one the graph takes for one. */
    public function testWhateverTheSiteDrawsByNameMayBeDrawn(): void
    {
        $packages = self::REPO . '/packages';
        $layers = new TemplateLayers(
            null,
            array_map(static fn (string $pack): string => "{$packages}/thallo-{$pack}/templates", [
                'account', 'commerce', 'search',
            ]),
            $packages . '/thallo-render/themes/default/templates',
        );
        $names = [];
        foreach (glob($packages . '/*/src') ?: [] as $src) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src));
            foreach ($files as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
                    if (
                        is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING
                        && preg_match('~\A[\'"]([\w/-]+\.twig)[\'"]\z~', $token[1], $m) === 1
                    ) {
                        $names[$m[1]] = $file->getFilename();
                    }
                }
            }
        }
        // What the linter calls a source that has no name, and the layout, which only pages extend.
        unset($names['template.twig'], $names['layout.twig']);

        self::assertGreaterThan(30, count($names));
        foreach ($names + ['entry/x.twig' => '', 'listing/x.twig' => '', 'blocks/x.twig' => ''] as $name => $file) {
            self::assertTrue($layers->mayBeDrawn((string) $name), "{$name} in {$file}");
        }
        foreach (['layout.twig', 'part.twig', 'partials/part.twig', './@part.twig'] as $name) {
            self::assertFalse($layers->mayBeDrawn($name), $name);
        }
    }

    /** Twig takes `@` at the start of a name for something else, so the site reaches these by `./@…`. */
    public function testATemplateWhoseNameStartsWithAnAtSignIsWalkedLikeAnyOther(): void
    {
        $this->write('theme', [
            '@card.twig' => "{% include 'gone.twig' %}",
            '@parts/list.twig' => "\n{% include 'lost.twig' %}",
            '@round.twig' => "{% include './@round.twig' %}",
            'page.twig' => "{% include './@card.twig' %}{% include '@card.twig' %}",
        ]);

        self::assertSame([
            '@card.twig:1 include target "gone.twig" does not exist.',
            '@parts/list.twig:2 include target "lost.twig" does not exist.',
            '@round.twig:1 never ends: @round.twig > @round.twig.',
            'page.twig:1 include target "@card.twig" does not exist.',
        ], $this->lines());
    }

    /** The check refuses it; here it counts as one that does not parse, so a site that has it goes on. */
    public function testATemplateOverALimitListsNothing(): void
    {
        $this->write('theme', [
            'page.twig' => "{% include 'gone.twig' %}" . str_repeat('x', 512 * 1024),
            'other.twig' => "{% include 'page.twig' %}",
        ]);

        self::assertSame([], $this->lines());
        self::assertSame([], $this->lines(['page.twig' => str_repeat('{% if a %}', 600)]));
    }

    /** However it is written, a name that means one file is one template. */
    public function testOtherSpellingsOfANameAreTheSameTemplate(): void
    {
        $this->write('default', ['blocks/shortcode.twig' => "{% include 'gone.twig' %}"]);
        $this->write('theme', [
            'a.twig' => "{% include 'gone.twig' %}{% include data.x %}",
            'page.twig' => "{% include './blocks/shortcode.twig' %}{% include '/a.twig' %}"
                . "{% include 'sub/../a.twig' %}{% include '@__main__/a.twig' %}{% include 'sub//..//a.twig' %}",
            'self.twig' => "{% include './self.twig' %}",
        ]);

        self::assertSame([
            'a.twig:1 include target "gone.twig" does not exist.',
            'a.twig:1 include target must be a constant string.',
            'self.twig:1 never ends: self.twig > self.twig.',
        ], $this->lines());
    }

    /** The site finds an override by its exact name, so another spelling still reads the file. */
    public function testAnotherSpellingReadsTheFileUnderAnOverride(): void
    {
        $this->write('theme', ['a.twig' => "{% include 'gone.twig' %}"]);

        self::assertSame([], $this->lines(['a.twig' => 'fine']));
        self::assertSame(
            ['a.twig:1 include target "gone.twig" does not exist.'],
            $this->lines(['a.twig' => "{% include './a.twig' %}"]),
        );
    }

    public function testWhatCannotBeReadIsAProblemAndNotAWarning(): void
    {
        $this->write('theme', [
            'locked.twig' => 'x',
            'page.twig' => "{% include 'locked.twig' %}",
            'shut/in.twig' => 'x',
        ]);
        chmod($this->tmp . '/theme/locked.twig', 0);
        chmod($this->tmp . '/theme/shut', 0);
        $asRoot = is_readable($this->tmp . '/theme/locked.twig');
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        });
        try {
            $lines = $asRoot ? [] : $this->lines();
        } finally {
            restore_error_handler();
            chmod($this->tmp . '/theme/locked.twig', 0644);
            chmod($this->tmp . '/theme/shut', 0755);
        }
        if ($asRoot) {
            self::markTestSkipped('This user can read every file.');
        }

        self::assertSame(['locked.twig:1 cannot be read.', 'shut:1 cannot be read.'], $lines);
        self::assertSame([], $warnings);
    }

    /** The linter reports it, with the line. */
    public function testATemplateThatDoesNotParseListsNothing(): void
    {
        $this->write('theme', ['page.twig' => "{% include 'gone.twig' %}{% if %}"]);

        self::assertSame([], $this->lines());
    }

    public function testTheLayersAnswerInTheOrderTheSiteLoads(): void
    {
        $all = ['a.twig' => '', 'b.twig' => '', 'c.twig' => '', 'd.twig' => ''];
        $this->write('default', array_map(static fn (): string => 'default', $all));
        $this->write('pack', array_map(static fn (): string => 'package', array_slice($all, 0, 3)));
        $this->write('theme', array_map(static fn (): string => 'theme', array_slice($all, 0, 2)) + [
            'deep/e.twig' => 'theme',
            'notes.txt' => 'not a template',
        ]);
        $layers = $this->layers()->withOverrides(['a.twig' => 'override', 'only.twig' => 'override']);

        self::assertSame(
            ['a.twig', 'b.twig', 'box.twig', 'c.twig', 'd.twig', 'deep/e.twig', 'only.twig'],
            $layers->names(),
        );
        $expected = ['a.twig' => 'override', 'b.twig' => 'theme', 'c.twig' => 'package', 'd.twig' => 'default'];
        foreach ($expected as $name => $layer) {
            self::assertSame(['source' => $layer, 'layer' => $layer], $layers->get($name));
        }
        self::assertNull($layers->get('gone.twig'));
        self::assertFalse($layers->exists('gone.twig'));
        self::assertTrue($layers->exists('only.twig'));
        self::assertTrue($layers->exists('d.twig'));
        self::assertSame('theme', $this->layers()->get('a.twig')['layer'] ?? null);
    }

    public function testTheShippedDefaultThemeHasNoProblems(): void
    {
        $packs = self::contributedTemplateDirs();
        // Every pack that holds templates contributes them: a folder found no other way fails here.
        $folders = array_map('realpath', (array) glob(self::REPO . '/packages/*/templates', GLOB_ONLYDIR));
        self::assertNotSame([], $folders);
        self::assertEqualsCanonicalizing($folders, array_map('realpath', $packs));

        $layers = new TemplateLayers(null, $packs, self::REPO . '/packages/thallo-render/themes/default/templates');

        self::assertGreaterThan(80, count($layers->names()));
        self::assertSame([], self::format($this->graph()->problems($layers)));
    }

    /**
     * The template folders of every pack, read as RenderServiceProvider reads them: through the
     * registry, from each TemplatePathContributor class the packages hold.
     *
     * @return list<string>
     */
    private static function contributedTemplateDirs(): array
    {
        $registry = new RenderContributionRegistry();
        foreach ((array) glob(self::REPO . '/packages/*/src', GLOB_ONLYDIR) as $src) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator((string) $src, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($files as $file) {
                $code = $file->getExtension() === 'php' ? (string) file_get_contents($file->getPathname()) : '';
                if (preg_match('/^final class (\w+) implements TemplatePathContributor\b/m', $code, $class) !== 1) {
                    continue;
                }
                preg_match('/^namespace ([\w\\\\]+);/m', $code, $namespace);
                $contributor = new ($namespace[1] . '\\' . $class[1])();
                self::assertInstanceOf(TemplatePathContributor::class, $contributor);
                $registry->registerTemplatePaths($contributor);
            }
        }
        return $registry->frozenTemplatePaths();
    }

    /**
     * @param array<string,string> $templates
     * @param array<string,mixed> $context
     */
    private static function render(array $templates, string $name, array $context = []): string
    {
        $env = new Environment(new ArrayLoader($templates));
        $env->addExtension(new RenderDepthExtension());
        return trim($env->render($name, $context));
    }

    /** @param array<string,string> $templates */
    private function assertNeverEnds(array $templates, string $name): void
    {
        try {
            self::render($templates, $name);
            self::fail("{$name} ended.");
        } catch (RuntimeError $e) {
            self::assertStringContainsString('nests more than 128 deep', $e->getMessage());
        }
    }

    /** @param array<string,string> $templates */
    private function write(string $layer, array $templates): void
    {
        foreach ($templates as $name => $source) {
            $file = $this->tmp . '/' . $layer . '/' . $name;
            if (!is_dir(dirname($file))) {
                mkdir(dirname($file), 0755, true);
            }
            file_put_contents($file, $source);
        }
    }

    private function layers(): TemplateLayers
    {
        $this->write('default', ['box.twig' => self::BOX]);
        return new TemplateLayers($this->tmp . '/theme', [$this->tmp . '/pack'], $this->tmp . '/default');
    }

    private function graph(): TemplateGraph
    {
        return new TemplateGraph(new TemplateDependencies(
            new RenderContextExtension(null, $this->createStub(EntryTargetResolver::class)),
        ));
    }

    /**
     * @param array<string,string> $overrides
     * @return list<ThemeProblem>
     */
    private function problems(array $overrides = []): array
    {
        return $this->graph()->problems($this->layers()->withOverrides($overrides));
    }

    /**
     * @param array<string,string> $overrides
     * @return list<string>
     */
    private function lines(array $overrides = []): array
    {
        return self::format($this->problems($overrides));
    }

    /**
     * @param list<ThemeProblem> $problems
     * @return list<string>
     */
    private static function format(array $problems): array
    {
        return array_map(static fn (ThemeProblem $p): string => "{$p->file}:{$p->line} {$p->message}", $problems);
    }
}
