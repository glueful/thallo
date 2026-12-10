<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Glueful\Bootstrap\ApplicationContext;
use Thallo\Contracts\Style\StyleClassProvider;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\ThemeLocator;
use Thallo\Render\TwigFactory;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;

/**
 * Custom style values spec §3.4.2: a template still drawing a target through `style_classes()` —
 * a theme written before `style_element()` — never shows a custom class without its variable. The
 * custom value is not drawn there, so the theme's own value for the property stays in force.
 */
final class CustomValueOlderTemplateTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
    }

    /**
     * @param array<string,mixed> $settings
     * @param array<string,mixed> $data
     */
    private function render(string $template, array $settings, array $data = []): string
    {
        $base = $this->container()->get(ApplicationContext::class)->getBasePath();
        $extension = $this->container()->get(RenderContextExtension::class);
        $extension->resetPerRenderState();
        $extension->setAnnotationScope('none');
        $env = (new TwigFactory(
            new ThemeLocator('default', $base . '/themes'),
            $extension,
            $base . '/storage/cache/twig',
        ))->environment();
        $env->setLoader(new ChainLoader([new ArrayLoader(['blocks/button.twig' => $template]), $env->getLoader()]));
        return $env->createTemplate('{{ blocks(l) }}')->render(['l' => [[
            'id' => 'olderbutton1', 'type' => 'button', 'data' => $data, 'settings' => $settings,
        ]]]);
    }

    private static function padding(): array
    {
        $twelve = ['type' => 'literal', 'number' => 12, 'unit' => 'px'];
        return ['spacing' => ['padding' => ['top' => ['base' => $twelve]]]];
    }

    private const OLDER = '<div class="x{{ style_classes(\'root\') }}"{{ style_attrs(\'root\') }}>'
        . '<a class="y{{ style_classes(\'control\') }}"{{ style_attrs(\'control\') }}></a></div>';

    public function testAnOlderTemplateKeepsTheThemesPadding(): void
    {
        $html = $this->render(self::OLDER, ['style' => self::padding()]);
        self::assertStringNotContainsString('-custom', $html);
        self::assertStringNotContainsString('style=', $html);
        self::assertStringContainsString('<div class="x">', $html);
    }

    public function testAnOlderTemplateIgnoresAStyleClassesCustomValueToo(): void
    {
        $this->connection()->table('style_classes')->insert([
            'id' => 'customclass1', 'name' => 'Tight', 'name_key' => 'tight', 'version' => 1,
            'style' => json_encode(self::padding()),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->container()->get(StyleClassProvider::class)->refresh();
        $html = $this->render(self::OLDER, ['classes' => ['customclass1']]);
        self::assertStringNotContainsString('-custom', $html);
        self::assertStringNotContainsString('style=', $html);
        // Control: the same class through style_element() is drawn.
        $current = $this->render(
            '<div{{ style_element("root", "x") }}><a{{ style_element("control", "y") }}></a></div>',
            ['classes' => ['customclass1']],
        );
        self::assertStringContainsString('<div class="x t-pt-custom" style="--t-custom-pt:12px">', $current);
    }

    public function testAnOlderTemplateDrawsTheOrdinaryBackgroundNotAGradient(): void
    {
        // Gradient backgrounds spec: only style_element() draws a gradient; through
        // style_classes() the Background stays a plain fill.
        $accent = ['type' => 'token', 'value' => 'color.accent'];
        $style = [
            'colors' => ['surface' => $accent],
            'gradient' => ['to' => ['type' => 'token', 'value' => 'color.surface'], 'from_stop' => [
                'type' => 'literal', 'number' => 20, 'unit' => '%',
            ]],
        ];
        $html = $this->render(self::OLDER, ['style' => $style]);
        self::assertStringContainsString('<a class="y t-bg-accent">', $html);
        self::assertStringNotContainsString('t-gto-', $html);
        self::assertStringNotContainsString('t-gdir-', $html);
        self::assertStringNotContainsString('style=', $html);
        // Control: the same settings through style_element() draw the gradient.
        $current = $this->render(
            '<div{{ style_element("root", "x") }}><a{{ style_element("control", "y") }}></a></div>',
            ['style' => $style],
        );
        self::assertStringContainsString(
            '<a class="y t-bg-accent t-gto-surface t-gdir-down" style="--t-custom-gfs:20%">',
            $current,
        );
    }

    /** A Container template written before style_element(): its root through style_classes(). */
    private const OLDER_CONTAINER = '<section class="thallo-block thallo-block-container{{ style_classes(\'root\') }}"'
        . '{{ style_attrs(\'root\') }}><div class="thallo-block-container__overlay"></div></section>';

    /** @param array<string,mixed> $overlay */
    private function renderContainer(array $overlay): string
    {
        $base = $this->container()->get(ApplicationContext::class)->getBasePath();
        $extension = $this->container()->get(RenderContextExtension::class);
        $extension->resetPerRenderState();
        $extension->setAnnotationScope('none');
        $env = (new TwigFactory(
            new ThemeLocator('default', $base . '/themes'),
            $extension,
            $base . '/storage/cache/twig',
        ))->environment();
        $env->setLoader(new ChainLoader([
            new ArrayLoader(['blocks/container.twig' => self::OLDER_CONTAINER]),
            $env->getLoader(),
        ]));
        return $env->createTemplate('{{ blocks(l) }}')->render(['l' => [[
            'id' => 'oldercontai1', 'type' => 'container', 'data' => ['content' => []],
            'settings' => ['style' => ['overlay' => $overlay]],
        ]]]);
    }

    public function testAnOlderTemplateDrawsAnUpFadeWithoutACustomVariable(): void
    {
        // Overlay fade spec: Up is a preset, so the commonest scrim draws on an older template.
        $html = $this->renderContainer([
            'tone' => ['base' => ['type' => 'choice', 'value' => 'dark']],
            'fade' => ['base' => ['type' => 'choice', 'value' => 'linear']],
            'direction' => ['base' => ['type' => 'choice', 'value' => 'up']],
        ]);
        self::assertStringContainsString('t-ovfade-linear', $html);
        self::assertStringContainsString('t-ovdir-up', $html);
        self::assertStringNotContainsString('--t-custom-', $html);
    }

    public function testAnOlderTemplateDropsACustomOverlayAngle(): void
    {
        // The md custom angle is dropped with its class; base Up survives and draws at md too.
        $html = $this->renderContainer([
            'fade' => ['base' => ['type' => 'choice', 'value' => 'linear']],
            'direction' => [
                'base' => ['type' => 'choice', 'value' => 'up'],
                'md' => ['type' => 'literal', 'number' => 45, 'unit' => 'deg'],
            ],
        ]);
        self::assertStringContainsString('t-ovdir-up', $html);
        self::assertStringNotContainsString('ovdir-custom', $html);
        self::assertStringNotContainsString('--t-custom-', $html);
    }

    public function testAnOlderTemplateDropsACustomOverlayOpacity(): void
    {
        // Overlay control spec, Part 1: the md custom opacity goes with its class; base 75 draws.
        $html = $this->renderContainer([
            'tone' => ['base' => ['type' => 'choice', 'value' => 'dark']],
            'opacity' => [
                'base' => ['type' => 'choice', 'value' => '75'],
                'md' => ['type' => 'literal', 'number' => 33, 'unit' => '%'],
            ],
        ]);
        self::assertStringContainsString('t-ovopacity-75', $html);
        self::assertStringNotContainsString('ovopacity-custom', $html);
        self::assertStringNotContainsString('--t-custom-', $html);
    }

    public function testAConditionalAttributeNeverSplitsAClassFromItsVariable(): void
    {
        $template = '<div class="x{{ style_classes(\'root\') }}"'
            . '{% if data.flag %}{{ style_attrs(\'root\') }}{% endif %}>'
            . '<a class="{{ style_classes(\'control\') }}"></a></div>';
        foreach ([false, true] as $flag) {
            $html = $this->render($template, ['style' => self::padding()], ['flag' => $flag]);
            self::assertStringNotContainsString('-custom', $html, $flag ? 'flag on' : 'flag off');
            self::assertStringNotContainsString('style=', $html);
        }
    }

    public function testTwoElementsSharingATarget(): void
    {
        $template = '<div{{ style_element("root", "a") }}></div><div class="b{{ style_classes(\'root\') }}"></div>'
            . '<a{{ style_element("control") }}></a>';
        $html = $this->render($template, ['style' => self::padding()]);
        self::assertStringContainsString('<div class="a t-pt-custom" style="--t-custom-pt:12px"></div>', $html);
        self::assertStringContainsString('<div class="b"></div>', $html);
    }
}
