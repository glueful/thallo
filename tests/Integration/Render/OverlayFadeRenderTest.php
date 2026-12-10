<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Glueful\Bootstrap\ApplicationContext;
use Thallo\Contracts\Style\StyleClassProvider;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\Palette\PaletteFixtures;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\ThemeLocator;
use Thallo\Render\TwigFactory;

/**
 * Overlay fade spec: the default theme's Container draws its fade from classes on its root, per
 * width; a custom angle or end writes its width's variable beside its class.
 */
final class OverlayFadeRenderTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;
    use PaletteFixtures;

    private const BLOCKS_CSS = __DIR__ . '/../../../packages/thallo-render/themes/default/assets/blocks.css';

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
    }

    /**
     * @param array<string,mixed> $settings
     * @param array<string,mixed> $data
     */
    private function render(array $settings, array $data = []): string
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
        return $env->createTemplate('{{ blocks(l) }}')->render(['l' => [[
            'id' => 'fadecontain1', 'type' => 'container', 'data' => $data + ['content' => []], 'settings' => $settings,
        ]]]);
    }

    private static function choice(string $value): array
    {
        return ['type' => 'choice', 'value' => $value];
    }

    /** The root element's opening tag. */
    private static function root(string $html): string
    {
        self::assertSame(1, preg_match('/<[a-z]+[^>]*thallo-block-container[^>]*>/', $html, $m), $html);
        return $m[0];
    }

    public function testAFadeRendersItsClassesPerWidth(): void
    {
        $root = self::root($this->render(['style' => ['overlay' => [
            'tone' => ['base' => self::choice('dark')],
            'fade' => ['base' => self::choice('linear')],
            'direction' => ['base' => self::choice('up'), 'md' => self::choice('across')],
            'fade_end' => ['base' => self::choice('75')],
        ]]]));
        foreach (['t-ovfade-linear', 't-ovdir-up', 'md:t-ovdir-across', 't-ovend-75'] as $class) {
            $pattern = '/class="[^"]*(?<![\w:-])' . preg_quote($class, '/') . '(?![\w-])/';
            self::assertMatchesRegularExpression($pattern, $root, $class);
        }
    }

    public function testACustomAngleWritesItsVariable(): void
    {
        $root = self::root($this->render(['style' => ['overlay' => [
            'tone' => ['base' => self::choice('dark')],
            'fade' => ['base' => self::choice('linear')],
            'direction' => ['md' => ['type' => 'literal', 'number' => 45, 'unit' => 'deg']],
        ]]]));
        self::assertStringContainsString('md:t-ovdir-custom', $root);
        self::assertStringContainsString('--t-custom-ovdir-md:45deg', $root);
    }

    public function testACustomOpacityWritesItsVariable(): void
    {
        $root = self::root($this->render(['style' => ['overlay' => [
            'tone' => ['base' => self::choice('dark')],
            'opacity' => ['md' => ['type' => 'literal', 'number' => 33, 'unit' => '%']],
        ]]]));
        self::assertStringContainsString('md:t-ovopacity-custom', $root);
        self::assertStringContainsString('--t-custom-ovopacity-md:33%', $root);
    }

    public function testTheThemesOverlayOpacitiesArePercentages(): void
    {
        $css = (string) file_get_contents(self::BLOCKS_CSS);
        self::assertStringContainsString('--thallo-overlay-opacity: 50%;', $css);
        self::assertStringContainsString(
            '.thallo-block-container--overlay-75 { --thallo-overlay-opacity: 75%; }',
            $css,
        );
        self::assertStringContainsString('var(--thallo-overlay-layer, var(--thallo-overlay-opacity, 50%))', $css);
    }

    public function testAFadeWithNoToneDrawsNothing(): void
    {
        $html = $this->render(['style' => ['overlay' => ['fade' => ['base' => self::choice('linear')]]]]);
        self::assertStringContainsString('t-ovfade-linear', self::root($html));
        // No tone anywhere: the root's reset keeps the overlay's colour transparent.
        $css = (string) file_get_contents(self::BLOCKS_CSS);
        self::assertStringContainsString('--thallo-overlay-bg: transparent;', $css);
    }

    public function testAStyleClassFadeDraws(): void
    {
        $this->connection()->table('style_classes')->insert([
            'id' => 'fadeclass001', 'name' => 'Scrim', 'name_key' => 'scrim', 'version' => 1,
            'style' => json_encode(['overlay' => ['fade' => ['base' => self::choice('linear')]]]),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->container()->get(StyleClassProvider::class)->refresh();
        self::assertStringContainsString('t-ovfade-linear', self::root($this->render(['classes' => ['fadeclass001']])));
    }

    public function testTheFadeUsesTheOverlayFieldsTone(): void
    {
        $html = $this->render(
            ['style' => ['overlay' => ['fade' => ['base' => self::choice('linear')]]]],
            ['overlay' => 'dark', 'background_image' => null],
        );
        $root = self::root($html);
        self::assertStringContainsString('thallo-block-container--overlay-dark', $root);
        self::assertStringContainsString('t-ovfade-linear', $root);
        self::assertStringContainsString('thallo-block-container__overlay', $html);
    }

    public function testTheOverlayLayerReadsTheFadeFirst(): void
    {
        $css = (string) file_get_contents(self::BLOCKS_CSS);
        self::assertStringContainsString(
            'background: var(--thallo-overlay-fade, var(--thallo-overlay-bg, transparent));',
            $css,
        );
        self::assertStringContainsString(
            '--thallo-overlay-fade: initial; --thallo-overlay-angle: initial; --thallo-overlay-end: initial;',
            $css,
        );
    }

    /**
     * Overlay control spec, Part 2: a style class that fades the overlay to Bronze (brand 2).
     *
     * @param array<string,mixed> $overlay
     */
    private function bronzeClass(array $overlay = []): void
    {
        $this->configure(2, 'Bronze', '#8a6a2a');
        $this->connection()->table('style_classes')->insert([
            'id' => 'bronzeclass1', 'name' => 'Bronze scrim', 'name_key' => 'bronze-scrim', 'version' => 1,
            'style' => json_encode(['overlay' => $overlay + [
                'fade' => ['base' => self::choice('linear')],
                'to' => self::tok('color.brand-2'),
            ]]),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->container()->get(StyleClassProvider::class)->refresh();
    }

    /** @param array<string,mixed> $overlay the block's own overlay settings */
    private function overBronze(array $overlay): string
    {
        return self::root($this->render(['classes' => ['bronzeclass1'], 'style' => ['overlay' => $overlay]]));
    }

    private static function hasClass(string $root, string $class): bool
    {
        return preg_match('/class="[^"]*(?<![\w:-])' . preg_quote($class, '/') . '(?![\w-])/', $root) === 1;
    }

    public function testChoosingTransparentOverridesTheClass(): void
    {
        $this->bronzeClass();
        $root = $this->overBronze(['to' => self::tok('color.transparent')]);
        self::assertTrue(self::hasClass($root, 't-ovto-transparent'), $root);
        self::assertFalse(self::hasClass($root, 't-ovto-brand-2'), $root);
    }

    public function testResetBypassesTheClass(): void
    {
        $this->bronzeClass();
        $root = $this->overBronze(['to' => ['type' => 'reset']]);
        self::assertTrue(self::hasClass($root, 't-ovto-reset'), $root);
        self::assertFalse(self::hasClass($root, 't-ovto-brand-2'), $root);
    }

    public function testRemovingTheDeclarationInheritsTheClass(): void
    {
        $this->bronzeClass();
        $root = $this->overBronze([]);
        self::assertTrue(self::hasClass($root, 't-ovto-brand-2'), $root);
        self::assertTrue(self::hasClass($root, 't-ovfade-linear'), $root);
    }

    public function testAnUnavailableFadeToFallsThrough(): void
    {
        $this->bronzeClass();
        $this->configure(3, 'Teal', '#1f6f6a');
        $this->clear(3);
        $root = $this->overBronze(['to' => self::tok('color.brand-3')]);
        self::assertTrue(self::hasClass($root, 't-ovto-brand-2'), $root);
        self::assertStringNotContainsString('t-ovto-brand-3', $root);
        $alone = self::root($this->render(['style' => ['overlay' => ['to' => self::tok('color.brand-3')]]]));
        self::assertStringNotContainsString('t-ovto', $alone);
    }

    public function testNoneAtMdTurnsTheWholeOverlayOff(): void
    {
        $this->bronzeClass(['tone' => ['base' => self::choice('dark')]]);
        $root = $this->overBronze(['tone' => ['md' => self::choice('none')]]);
        foreach (['t-ovtone-dark', 'md:t-ovtone-none', 't-ovfade-linear', 't-ovto-brand-2'] as $class) {
            self::assertTrue(self::hasClass($root, $class), "{$class} in {$root}");
        }
        // The reverse: None from the class, the fade on the block.
        $this->connection()->table('style_classes')->where('id', '=', 'bronzeclass1')->update([
            'style' => json_encode(['overlay' => ['tone' => ['base' => self::choice('none')]]]),
        ]);
        $this->container()->get(StyleClassProvider::class)->refresh();
        $root = $this->overBronze(['fade' => ['base' => self::choice('linear')]]);
        self::assertTrue(self::hasClass($root, 't-ovtone-none'), $root);
        self::assertTrue(self::hasClass($root, 't-ovfade-linear'), $root);
    }
}
