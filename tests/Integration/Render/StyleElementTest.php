<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Glueful\Bootstrap\ApplicationContext;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\ThemeLocator;
use Thallo\Render\TwigFactory;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;

/**
 * `style_element()` (custom style values spec §3.4, §3.4.1): one ` class` and at most one ` style`
 * per element, every source's variables merged with the classes' own precedence. Block templates
 * are replaced here by small ones over the real block types' declarations.
 */
final class StyleElementTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
    }

    /**
     * @param array<string,string> $templates block template path => source, ahead of the theme's
     * @param list<array<string,mixed>> $blocks
     */
    private function render(array $templates, array $blocks, string $scope = 'none'): string
    {
        $extension = $this->container()->get(RenderContextExtension::class);
        $extension->resetPerRenderState();
        $extension->setAnnotationScope($scope);
        return $this->environment($templates)->createTemplate('{{ blocks(l) }}')->render(['l' => $blocks]);
    }

    /** @param array<string,string> $templates */
    private function environment(array $templates): Environment
    {
        $base = $this->container()->get(ApplicationContext::class)->getBasePath();
        $extension = $this->container()->get(RenderContextExtension::class);
        $env = (new TwigFactory(
            new ThemeLocator('default', $base . '/themes'),
            $extension,
            $base . '/storage/cache/twig',
        ))->environment();
        $env->setLoader(new ChainLoader([new ArrayLoader($templates), $env->getLoader()]));
        return $env;
    }

    private static function lit(int $px): array
    {
        return ['type' => 'literal', 'number' => $px, 'unit' => 'px'];
    }

    private static function token(string $value): array
    {
        return ['type' => 'token', 'value' => $value];
    }

    /** One Social links block holding one Social link, each with an `icon` part. */
    private function social(array $parentIcon, array $childIcon): string
    {
        return $this->render(
            ['blocks/social_link.twig' => '<a{{ style_element("icon", "icon", parent="icon") }}>x</a>'],
            [[
                'id' => 'social000001', 'type' => 'social_links', 'settings' => ['parts' => ['icon' => $parentIcon]],
                'data' => ['items' => [[
                    'id' => 'sociallink01', 'type' => 'social_link', 'data' => ['icon' => 'brand:github', 'url' => '/'],
                    'settings' => ['parts' => ['icon' => $childIcon]],
                ]]],
            ]],
        );
    }

    /** @return array{class: string, style: ?string, count: int} the icon link's attributes */
    private static function link(string $html): array
    {
        self::assertSame(1, preg_match('~<a class="(icon[^"]*)"(?: style="([^"]*)")?~', $html, $m), $html);
        preg_match('~<a [^>]*>~', $html, $tag);
        return ['class' => $m[1], 'style' => $m[2] ?? null, 'count' => substr_count($tag[0], ' style="')];
    }

    private static function padding(array $value): array
    {
        return ['spacing' => ['padding' => ['top' => ['base' => $value]]]];
    }

    public function testParentLiteralChildPreset(): void
    {
        $link = self::link($this->social(self::padding(self::lit(12)), self::padding(self::token('spacing.sm'))));
        self::assertStringContainsString('t-pt-sm', $link['class']);
        self::assertStringNotContainsString('t-pt-custom', $link['class']);
        self::assertNull($link['style']);
    }

    public function testParentPresetChildLiteral(): void
    {
        $link = self::link($this->social(self::padding(self::token('spacing.sm')), self::padding(self::lit(12))));
        self::assertStringContainsString('t-pt-custom', $link['class']);
        self::assertStringNotContainsString('t-pt-sm', $link['class']);
        self::assertSame('--t-custom-pt:12px', $link['style']);
        self::assertSame(1, $link['count']);
    }

    public function testParentLiteralAloneReachesTheChild(): void
    {
        $link = self::link($this->social(self::padding(self::lit(12)), []));
        self::assertStringContainsString('t-pt-custom', $link['class']);
        self::assertSame('--t-custom-pt:12px', $link['style']);
    }

    public function testChildResetOverParentLiteral(): void
    {
        $link = self::link($this->social(self::padding(self::lit(12)), self::padding(['type' => 'reset'])));
        self::assertStringContainsString('t-pt-reset', $link['class']);
        self::assertNull($link['style']);
    }

    /** A custom value that will not be drawn sets nothing, so it hides nothing beneath it (spec §4). */
    public function testAChildLiteralThatIsRefusedLeavesTheParentsValue(): void
    {
        $link = self::link($this->social(self::padding(self::token('spacing.sm')), self::padding(self::lit(5000))));
        self::assertStringContainsString('t-pt-sm', $link['class']);
        self::assertStringNotContainsString('t-pt-custom', $link['class']);
        self::assertNull($link['style']);
    }

    /** A Social link template written before `style_element()`: its parent's part through `parent_style_classes()`. */
    private function olderSocial(array $parentIcon, array $childIcon): string
    {
        return $this->render(
            ['blocks/social_link.twig' => '<a class="icon{{ parent_style_classes("icon", "icon") }}'
                . '{{ style_classes("icon") }}">x</a>'],
            [[
                'id' => 'social000001', 'type' => 'social_links', 'settings' => ['parts' => ['icon' => $parentIcon]],
                'data' => ['items' => [[
                    'id' => 'sociallink01', 'type' => 'social_link', 'data' => ['icon' => 'brand:github', 'url' => '/'],
                    'settings' => ['parts' => ['icon' => $childIcon]],
                ]]],
            ]],
        );
    }

    public function testAnOlderChildTemplateDropsItsParentsLiteral(): void
    {
        $link = self::link($this->olderSocial(self::padding(self::lit(12)), []));
        self::assertSame('icon', $link['class']);
        self::assertNull($link['style']);
    }

    public function testAnOlderChildTemplateKeepsItsParentsValueUnderALiteralItCannotDraw(): void
    {
        $link = self::link($this->olderSocial(self::padding(self::token('spacing.sm')), self::padding(self::lit(12))));
        self::assertSame('icon t-pt-sm', $link['class']);
        self::assertNull($link['style']);
    }

    /** A Navigation whose one element draws `item` with `current` over it, as the active link does. */
    private function navigation(array $parts): string
    {
        return $this->render(
            ['blocks/navigation.twig' => '<a{{ style_element("item", "nav", over="current", also=["current"]) }}>'
                . 'x</a>'],
            [['id' => 'navigation01', 'type' => 'navigation', 'data' => [], 'settings' => ['parts' => $parts]]],
        );
    }

    public function testNavigationCurrentLiteralOverItemLiteral(): void
    {
        $html = $this->navigation(['item' => ['radius' => self::lit(4)], 'current' => ['radius' => self::lit(8)]]);
        preg_match('~<a [^>]*>~', $html, $tag);
        self::assertSame(1, substr_count($tag[0], ' style="'));
        self::assertStringContainsString('style="--t-custom-radius:8px"', $tag[0]);
        self::assertSame(1, substr_count($tag[0], 't-radius-custom'));
    }

    public function testNavigationItemLiteralCurrentSilent(): void
    {
        $html = $this->navigation(['item' => ['radius' => self::lit(4)], 'current' => []]);
        self::assertStringContainsString('style="--t-custom-radius:4px"', $html);
    }

    public function testACurrentLiteralThatIsRefusedLeavesTheItemsValue(): void
    {
        $html = $this->navigation([
            'item' => ['radius' => self::token('radius.md')],
            'current' => ['radius' => self::lit(5000)],
        ]);
        self::assertStringContainsString('t-radius-md', $html);
        self::assertStringNotContainsString(' style="', $html);
    }

    /** An older template's `style_classes()` never draws a custom value, so the part beneath keeps its own. */
    public function testACurrentLiteralAnOlderTemplateCannotDrawLeavesTheItemsValue(): void
    {
        $html = $this->render(
            ['blocks/navigation.twig' => '<a class="nav{{ style_classes("item", "current") }}'
                . '{{ style_classes("current") }}">x</a>'],
            [['id' => 'navigation01', 'type' => 'navigation', 'data' => [], 'settings' => ['parts' => [
                'item' => ['radius' => self::token('radius.md')],
                'current' => ['radius' => self::lit(8)],
            ]]]],
        );
        self::assertStringContainsString('class="nav t-radius-md"', $html);
    }

    public function testNoStyleAttributeWithoutLiterals(): void
    {
        $html = $this->navigation(['item' => ['radius' => self::token('radius.md')]]);
        self::assertStringNotContainsString(' style="', $html);
        self::assertStringContainsString('class="nav t-radius-md"', $html);
    }

    private function button(array $settings, string $template, string $scope = 'none'): string
    {
        return $this->render(
            ['blocks/button.twig' => $template],
            [[
                'id' => 'button000001', 'type' => 'button',
                'data' => ['label' => 'Go', 'url' => '/'], 'settings' => $settings,
            ]],
            $scope,
        );
    }

    /** An anchor names one element: a target drawn twice in one block carries its attributes once. */
    public function testATargetDrawnTwiceWritesItsAdvancedAttributesOnce(): void
    {
        $html = $this->button(
            ['advanced' => ['anchor' => 'go', 'accessibility' => ['label' => 'Go now']]],
            '<div{{ style_element("root", "a") }}></div><div{{ style_element("root", "b") }}></div>',
        );
        self::assertSame(1, substr_count($html, 'id="go"'), $html);
        self::assertStringContainsString('<div class="a" id="go"', $html);
        self::assertStringContainsString('<div class="b"></div>', $html);
    }

    public function testStageAnnotationClassIsPresent(): void
    {
        $html = $this->button([], '<div{{ style_element("root", "b") }}></div>', 'entry');
        self::assertMatchesRegularExpression('~class="b[^"]*\bthallo-stage-target--root\b~', $html);
    }

    public function testHoverFalseOmitsHoverClasses(): void
    {
        $settings = ['style' => ['hover' => ['colors' => ['text' => self::token('color.accent')]],
            'colors' => ['text' => self::token('color.text')]]];
        $with = $this->button($settings, '<span{{ style_element("control", "c") }}></span>');
        $without = $this->button($settings, '<span{{ style_element("control", "c", hover=false) }}></span>');
        self::assertStringContainsString('hover', $with);
        self::assertStringNotContainsString('t-hover', $without);
    }

    public function testCardCopyOmitsTheAnchor(): void
    {
        $settings = ['advanced' => ['anchor' => 'go']];
        $html = $this->button($settings, '<div{{ style_element("root", "b") }}></div>');
        self::assertStringContainsString('id="go"', $html);
        $extension = $this->container()->get(RenderContextExtension::class);
        $copy = new \ReflectionProperty($extension, 'cardCopy');
        $copy->setValue($extension, true);
        try {
            $env = $this->environment(['blocks/button.twig' => '<div{{ style_element("root", "b") }}></div>']);
            $html = $env->createTemplate('{{ blocks(l) }}')->render(['l' => [[
                'id' => 'button000001', 'type' => 'button', 'data' => [], 'settings' => $settings,
            ]]]);
        } finally {
            $copy->setValue($extension, false);
        }
        self::assertStringNotContainsString('id="go"', $html);
    }

    public function testTheBaseArgumentIsEscaped(): void
    {
        $html = $this->button([], '<div{{ style_element("root", "x\\" onmouseover=\\"a") }}></div>');
        self::assertStringContainsString('<div class="x&quot; onmouseover=&quot;a">', $html);
        self::assertStringNotContainsString('onmouseover="a', $html);
    }

    public function testAttributeValuesAreEscaped(): void
    {
        $html = $this->button(
            ['advanced' => ['accessibility' => ['label' => 'a"b<c'], 'attributes' => ['data-x' => 'q"q']]],
            '<div{{ style_element("root", "b") }}><span{{ style_element("control", "c") }}></span></div>',
        );
        self::assertStringContainsString('aria-label="a&quot;b&lt;c"', $html);
        self::assertStringContainsString('data-x="q&quot;q"', $html);
    }
}
