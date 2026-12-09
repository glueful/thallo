<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Templates;

use Thallo\Contracts\Style\BlockStyleRegistry;
use Thallo\Contracts\Style\BlockTemplateTargetCheck;
use Thallo\Contracts\Style\StyleTargets;
use Symfony\Component\HttpFoundation\Request;
use Glueful\Cache\Drivers\ArrayCacheDriver;
use Thallo\Core\Content\Blocks\BlockFactory;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\BlockUsageScanner;
use Thallo\Core\Content\Blocks\Migration\BlockMigrationRepository;
use Thallo\Core\Content\Http\Controllers\BlockTypeController;
use Thallo\Core\Content\Starter\Kinds\BlockTypeKind;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\Http\Controllers\TemplatesAdminController;
use Thallo\Render\Templates\BlockTemplateTargetChecker;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeLocator;

/**
 * Custom style values spec §3.4.1, §3.6: `style_element()` draws its target and each `also` entry
 * (never its `over`), and a target whose every drawing goes through it can carry custom lengths.
 * A part drawn through `parent` belongs to the parent type and is decided by the child template.
 */
final class TemplateLinterCustomTargetsTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
    }

    private function linter(): TemplateLinter
    {
        return $this->container()->get(TemplateLinter::class);
    }

    private function targets(string $type): StyleTargets
    {
        $targets = $this->container()->get(BlockStyleRegistry::class)->targetsFor($type);
        self::assertNotNull($targets);
        return $targets;
    }

    /** @return array{supported: list<string>, unsupported: list<string>} */
    private function custom(string $source, string $type = 'button'): array
    {
        return $this->linter()->customValueTargets($source, "blocks/{$type}.twig", $this->targets($type));
    }

    public function testEveryDrawingThroughStyleElementIsSupported(): void
    {
        $source = '<div{{ style_element("root", "b") }}><a{{ style_element("control") }}></a></div>';
        self::assertSame(['supported' => ['root', 'control'], 'unsupported' => []], $this->custom($source));
    }

    public function testADrawingThroughStyleClassesIsUnsupported(): void
    {
        $source = '<div class="b{{ style_classes(\'root\') }}"{{ style_attrs(\'root\') }}>'
            . '<a{{ style_element("control") }}></a></div>';
        self::assertSame(['supported' => ['control'], 'unsupported' => ['root']], $this->custom($source));
    }

    public function testOneOfTwoDrawingsThroughStyleClassesIsUnsupported(): void
    {
        $source = '<div{{ style_element("root") }}></div><div class="{{ style_classes(\'root\') }}"></div>'
            . '<a{{ style_element("control") }}></a>';
        self::assertSame(['root'], $this->custom($source)['unsupported']);
    }

    public function testATargetHoldingNoCustomPathIsInNeitherList(): void
    {
        // A shadow takes no typed value (typography does since settings version 25: its size).
        $targets = StyleTargets::fromDeclaration([
            'targets' => ['root' => ['kind' => 'box'], 'label' => ['kind' => 'box']],
            'map' => ['spacing' => 'root', 'shadow' => 'label'],
        ]);
        $source = '<div{{ style_element("root") }}><span class="{{ style_classes(\'label\') }}"></span></div>';
        self::assertSame(
            ['supported' => ['root'], 'unsupported' => []],
            $this->linter()->customValueTargets($source, 'blocks/x.twig', $targets),
        );
    }

    public function testBackgroundAloneNeedsStyleElement(): void
    {
        // Gradient backgrounds spec: a target offered only Background still takes the gradient's
        // typed settings, anchored to it, so drawing it through style_classes() loses them.
        $targets = StyleTargets::fromDeclaration([
            'targets' => ['root' => ['kind' => 'box'], 'label' => ['kind' => 'box']],
            'map' => ['spacing' => 'root', 'colors.surface' => 'label'],
        ]);
        $source = '<div{{ style_element("root") }}><span class="{{ style_classes(\'label\') }}"></span></div>';
        self::assertSame(
            ['supported' => ['root'], 'unsupported' => ['label']],
            $this->linter()->customValueTargets($source, 'blocks/x.twig', $targets),
        );
    }

    public function testATargetDeclaredWithoutCustomValuesIsInNeitherList(): void
    {
        // Shortcode's `content` is drawn by the included shortcode template, which only takes
        // classes: its declaration says it takes no custom values, so the inspector offers none.
        $targets = StyleTargets::fromDeclaration(StyleTargets::root('box', ['spacing'], [
            'targets' => ['content' => ['kind' => 'box', 'optional' => true, 'custom' => false]],
            'map' => ['radius' => 'content'],
        ]));
        $source = '<div{{ style_element("root", "b") }}><i class="{{ style_classes(\'content\') }}"></i></div>';
        self::assertSame(
            ['supported' => ['root'], 'unsupported' => []],
            $this->linter()->customValueTargets($source, 'blocks/x.twig', $targets),
        );
        self::assertFalse($targets->takesCustom('content'));
        self::assertTrue($targets->takesCustom('root'));
    }

    public function testTheStarterUsesStyleElementAndLintsClean(): void
    {
        foreach (['button', 'navigation', 'social_links', 'container'] as $type) {
            $starter = (string) $this->linter()->starterFor("blocks/{$type}.twig");
            self::assertStringContainsString('style_element(', $starter, $type);
            self::assertStringNotContainsString('style_classes(', $starter, $type);
            self::assertSame([], $this->linter()->lint($starter, "blocks/{$type}.twig"), $type);
        }
    }

    public function testStyleElementDrawsItsTarget(): void
    {
        $source = '<div{{ style_element("root", "b") }}><a{{ style_element("control") }}></a></div>';
        self::assertSame([], $this->linter()->lint($source, 'blocks/button.twig'));
        $undeclared = $this->linter()->lint($source . '<i{{ style_element("nope") }}></i>', 'blocks/button.twig');
        self::assertCount(1, $undeclared);
        self::assertStringContainsString('"nope" is not declared', $undeclared[0]['message']);
    }

    public function testNeverStyledSuggestsStyleElement(): void
    {
        $issues = $this->linter()->lint('<div{{ style_element("root") }}></div>', 'blocks/button.twig');
        self::assertCount(1, $issues);
        self::assertStringContainsString("add style_element('control')", $issues[0]['message']);
    }

    /** Every Navigation target and part drawn through style_element, `current` only as given. */
    private function navigation(string $item): string
    {
        $targets = $this->targets('navigation');
        $out = '';
        foreach ([...$targets->names(), ...$targets->parts()] as $name) {
            $out .= match ($name) {
                'item' => $item,
                'current' => '',
                default => '<i{{ style_element("' . $name . '") }}></i>',
            };
        }
        return $out;
    }

    /** @return list<string> the lint messages naming the `current` part */
    private function currentIssues(string $source): array
    {
        $issues = $this->linter()->lintTargets($source, 'blocks/navigation.twig', $this->targets('navigation'));
        return array_values(array_filter(
            array_map(static fn (array $i): string => $i['message'], $issues),
            static fn (string $m): bool => str_contains($m, '"current"'),
        ));
    }

    public function testOverWithoutAlsoDoesNotDraw(): void
    {
        $over = $this->navigation('<a{{ style_element("item", "x", over="current") }}></a>');
        self::assertCount(1, $this->currentIssues($over));
        self::assertStringContainsString('never styled', $this->currentIssues($over)[0]);

        $classes = $this->navigation('<a class="x{{ style_classes(\'item\', \'current\') }}"></a>');
        self::assertCount(1, $this->currentIssues($classes));

        $also = $this->navigation('<a{{ style_element("item", "x", over="current", also=["current"]) }}></a>');
        self::assertSame([], $this->currentIssues($also));
        self::assertContains('current', $this->linter()->customValueTargets(
            $also,
            'blocks/navigation.twig',
            $this->targets('navigation'),
        )['supported']);
    }

    public function testOverAndAlsoMustNameDeclaredConstants(): void
    {
        $issues = $this->linter()->lintTargets(
            $this->navigation('<a{{ style_element("item", "x", over="nope", also=["current", name]) }}></a>'),
            'blocks/navigation.twig',
            $this->targets('navigation'),
        );
        $messages = implode("\n", array_map(static fn (array $i): string => $i['message'], $issues));
        self::assertStringContainsString('"nope" is not declared', $messages);
        self::assertStringContainsString('also', $messages);
    }

    private function checker(): BlockTemplateTargetCheck
    {
        return $this->container()->get(BlockTemplateTargetCheck::class);
    }

    private function override(string $path, string $source): void
    {
        $theme = $this->container()->get(ThemeLocator::class)->activePaths()['name'];
        (new TemplateRepository($this->connection()))->save($theme, $path, $source, null);
    }

    public function testAChildTemplateDecidesItsParentsPart(): void
    {
        $this->override(
            'blocks/social_link.twig',
            '<div{{ style_element("root", "y") }}><a{{ style_element("icon", "z", parent="icon") }}></a></div>',
        );
        $parent = $this->checker()->customTargets('social_links', $this->targets('social_links'), ['social_link']);
        self::assertContains('icon', $parent['supported']);
        $child = $this->checker()->customTargets('social_link', $this->targets('social_link'), []);
        self::assertContains('icon', $child['supported']);

        $this->override(
            'blocks/social_link.twig',
            '<div{{ style_element("root", "y") }}>'
                . '<a class="z{{ parent_style_classes(\'icon\', \'icon\') }}{{ style_classes(\'icon\') }}"></a></div>',
        );
        $parent = $this->checker()->customTargets('social_links', $this->targets('social_links'), ['social_link']);
        self::assertContains('icon', $parent['unsupported']);
        self::assertNotContains('icon', $parent['supported']);
        $child = $this->checker()->customTargets('social_link', $this->targets('social_link'), []);
        self::assertContains('icon', $child['unsupported']);
    }

    private function saveRequest(string $source): Request
    {
        $body = (string) json_encode(['source' => $source]);
        $request = Request::create('/x', 'PUT', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
        $request->attributes->set('user', ['uuid' => 'user00000001']);
        return $request;
    }

    public function testSavingWithTheOlderHelpersWarnsWithoutRefusing(): void
    {
        $api = $this->container()->get(TemplatesAdminController::class);
        $older = '<div class="b{{ style_classes(\'root\') }}"{{ style_attrs(\'root\') }}>'
            . '<a{{ style_element("control") }}></a></div>';
        $saved = $api->save($this->saveRequest($older), 'blocks/button.twig');
        self::assertSame(200, $saved->getStatusCode(), (string) $saved->getContent());
        self::assertSame(
            ['root: custom values will not apply until this element uses style_element()'],
            json_decode((string) $saved->getContent(), true)['data']['warnings'],
        );

        $current = '<div{{ style_element("root", "b") }}><a{{ style_element("control") }}></a></div>';
        $saved = $api->save($this->saveRequest($current), 'blocks/button.twig');
        self::assertSame([], json_decode((string) $saved->getContent(), true)['data']['warnings']);
    }

    public function testTheBlockTypePayloadNamesItsCustomTargets(): void
    {
        $this->override(
            'blocks/button.twig',
            '<div{{ style_element("root", "b") }}><a class="{{ style_classes(\'control\') }}"></a></div>',
        );
        $shown = $this->container()->get(BlockTypeController::class)->show(Request::create('/x', 'GET'), 'button');
        $row = json_decode((string) $shown->getContent(), true)['data']['block_type'];
        self::assertSame(['root'], $row['custom_targets']);
        self::assertSame(['control'], $row['custom_unsupported']);

        $listed = $this->container()->get(BlockTypeController::class)->index(Request::create('/x', 'GET'));
        $rows = json_decode((string) $listed->getContent(), true)['data']['block_types'];
        $button = array_values(array_filter($rows, static fn (array $r): bool => $r['slug'] === 'button'))[0];
        self::assertSame(['root'], $button['custom_targets']);
        self::assertSame(['control'], $button['custom_unsupported']);
    }

    /** What a template offers is worked out once per source: the block-type list reads every one. */
    public function testATemplatesVerdictIsWorkedOutOncePerSource(): void
    {
        $driver = new ArrayCacheDriver();
        $checker = new BlockTemplateTargetChecker(
            $this->linter(),
            $this->container()->get(ThemeLocator::class),
            new TemplateRepository($this->connection()),
            $driver,
        );
        $first = $checker->customTargets('button', $this->targets('button'));
        $second = $checker->customTargets('button', $this->targets('button'));
        self::assertSame($first, $second);
        self::assertSame(1, $driver->getKeyCount('*'));

        // A changed template is a new source, so its verdict is its own.
        $this->override('blocks/button.twig', '<div class="b{{ style_classes(\'root\') }}"></div>');
        self::assertSame(['supported' => [], 'unsupported' => ['root']], $checker->customTargets(
            'button',
            $this->targets('button'),
        ));
        self::assertSame(2, $driver->getKeyCount('*'));
    }

    /** The custom-value answer is advice for the inspector: when it fails, the list still loads. */
    public function testABlockTypeIsListedWhenItsTemplateCheckFails(): void
    {
        $failing = new class implements BlockTemplateTargetCheck {
            public function problems(string $blockSlug, StyleTargets $targets): array
            {
                return [];
            }

            public function customTargets(string $blockSlug, StyleTargets $targets, array $childSlugs = []): array
            {
                throw new \RuntimeException('template store unavailable');
            }
        };
        $get = fn (string $id): object => $this->container()->get($id);
        $controller = new BlockTypeController(
            $get(BlockTypeRepository::class),
            $get(BlockUsageScanner::class),
            $get(BlockMigrationRepository::class),
            $get(BlockTypeKind::class),
            $get(BlockFactory::class),
            $failing,
        );
        $shown = $controller->show(Request::create('/x', 'GET'), 'button');
        self::assertSame(200, $shown->getStatusCode());
        $row = json_decode((string) $shown->getContent(), true)['data']['block_type'];
        self::assertSame([], $row['custom_targets']);
        self::assertSame([], $row['custom_unsupported']);
    }
}
