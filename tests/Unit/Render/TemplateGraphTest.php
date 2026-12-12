<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Delivery\EntryTargetResolver;
use Thallo\Render\Contribution\RenderContributionRegistry;
use Thallo\Render\Contribution\TemplatePathContributor;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Themes\Check\TemplateDependencies;
use Thallo\Render\Themes\Check\TemplateGraph;
use Thallo\Render\Themes\Check\TemplateLayers;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Twig\RenderDepthExtension;

/** What a theme's templates need, looked up in the order the site uses: real folders, real sources. */
final class TemplateGraphTest extends TestCase
{
    private const REPO = __DIR__ . '/../../..';

    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/thallo-template-graph-' . bin2hex(random_bytes(4));
        foreach (['theme', 'pack', 'default'] as $layer) {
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

    public function testAVariableBlockTemplateInAThemeIsAProblem(): void
    {
        $this->write('theme', ['page.twig' => "{{ block('title', data.template) }}"]);

        self::assertSame(['page.twig:1 block target must be a constant string.'], $this->lines());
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
        yield 'inside what an embed draws' => [
            "{% embed 'box.twig' %}{% block a %}{% include '_tree.twig' %}{% endblock %}{% endembed %}",
        ];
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
        yield 'a block inside an if' => [
            "{% if data.x %}{% block a %}{% include '_tree.twig' %}{% endblock %}{% endif %}",
        ];
        yield 'an embed inside an if' => ["{% if data.x %}{% embed '_tree.twig' %}{% endembed %}{% endif %}"];
        yield 'inside an embed inside an if' => [
            "{% if data.x %}{% embed 'box.twig' %}{% block a %}{% include '_tree.twig' %}{% endblock %}"
                . '{% endembed %}{% endif %}',
        ];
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

        self::assertSame([
            'a.twig:1 draws itself again; the renderer stops it at 128 levels: a.twig > b.twig > a.twig.',
            'b.twig:2 never ends: b.twig > c.twig > b.twig.',
        ], $this->lines());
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
        // What the embeds above draw into.
        $this->write('default', ['box.twig' => '{% block a %}{% endblock %}']);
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
