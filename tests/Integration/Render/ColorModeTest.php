<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Thallo\Core\Tests\Support\AppTestCase;
use Psr\Log\NullLogger;
use Thallo\Contracts\Delivery\EntryTargetResolver;
use Thallo\Contracts\Settings\ColorModeSetting;
use Thallo\Contracts\Settings\ThemeAppearanceProvider;
use Thallo\Render\ColorMode;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\ThemeAppearanceSource;
use Thallo\Render\ThemeLocator;
use Thallo\Render\TwigFactory;

final class ColorModeTest extends AppTestCase
{
    /** A site whose Appearance › Colour mode is $mode. */
    private function appearance(string $mode): ThemeAppearanceSource
    {
        $provider = new class ($mode) implements ThemeAppearanceProvider, ColorModeSetting {
            public function __construct(private readonly string $mode)
            {
            }

            public function accent(): string
            {
                return 'blue';
            }

            public function neutral(): string
            {
                return 'slate';
            }

            public function radius(): string
            {
                return 'round';
            }

            public function font(): string
            {
                return 'sans';
            }

            public function fontFamilies(): array
            {
                return [];
            }

            public function background(): string
            {
                return 'plain';
            }

            public function colorMode(): string
            {
                return $this->mode;
            }
        };
        return new ThemeAppearanceSource($provider, new NullLogger());
    }

    /** Render the real layout.twig with color mode forced on/off, or a site's chosen mode. */
    private function renderLayout(bool $colorMode, ?string $mode = null): string
    {
        $base = $this->appContext()->getBasePath();
        $ext = new RenderContextExtension(
            null,
            $this->container()->get(EntryTargetResolver::class),
            'en',
            colorModeEnabled: $colorMode,
            appearance: $mode === null ? null : $this->appearance($mode),
            themeArtifacts: new \Thallo\Render\Style\ThemeStylesheetArtifacts(
                sys_get_temp_dir() . '/thallo-style-test',
            ),
            compiledArtifacts: new \Thallo\Render\Style\CompiledStyleArtifacts(
                sys_get_temp_dir() . '/thallo-style-test',
            ),
        );
        $env = (new TwigFactory(
            new ThemeLocator('default', $base . '/themes'),
            $ext,
            $base . '/storage/cache/twig',
        ))->environment();
        return $env->load('layout.twig')->render([
            'site' => ['locale' => 'en', 'name' => 'Test Site'],
            'preview' => false,
        ]);
    }

    /** Render a single block through the real theme with color mode forced on/off, or a site's mode. */
    private function renderBlock(
        string $type,
        array $data,
        bool $colorMode,
        ?string $mode = null,
        bool $canvas = false,
    ): string {
        $base = $this->appContext()->getBasePath();
        $ext = new RenderContextExtension(
            null,
            $this->container()->get(EntryTargetResolver::class),
            'en',
            colorModeEnabled: $colorMode,
            appearance: $mode === null ? null : $this->appearance($mode),
        );
        if ($canvas) {
            $ext->setAnnotationScope('entry');
        }
        $env = (new TwigFactory(
            new ThemeLocator('default', $base . '/themes'),
            $ext,
            $base . '/storage/cache/twig',
        ))->environment();
        return $env->createTemplate('{{ blocks(list) }}')->render([
            'list' => [['id' => 'b1', 'type' => $type, 'data' => $data]],
        ]);
    }

    public function testToggleBlockRendersControlWhenEnabledAndNothingWhenDisabled(): void
    {
        $on = $this->renderBlock('color_mode', [], colorMode: true);
        self::assertStringContainsString('thallo-block-color_mode', $on);
        self::assertStringContainsString('data-color-mode-set="system"', $on);

        // Feature off → the toggle emits nothing (a dead switch would only confuse).
        $off = $this->renderBlock('color_mode', [], colorMode: false);
        self::assertSame('', trim($off));
    }

    public function testPublishedHashMatchesTheResolverConstant(): void
    {
        // The documented CSP hash is the source of truth; if the resolver bytes
        // change without re-publishing, this fails (color-mode spec §6). The
        // constant is the bare base64 digest; docs render it as 'sha256-<digest>'.
        self::assertSame(
            base64_encode(hash('sha256', ColorMode::RESOLVER_JS, true)),
            ColorMode::RESOLVER_SHA256,
        );
    }

    public function testLayoutEmitsResolverAndMarkerVerbatimWhenEnabled(): void
    {
        $html = $this->renderLayout(colorMode: true);
        self::assertStringContainsString(ColorMode::scriptTag(), $html);       // byte-for-byte resolver
        self::assertStringContainsString('data-color-mode-enabled="true"', $html);
        self::assertStringNotContainsString('data-theme=', $html);             // mode-agnostic HTML
        // No-flash ordering: the resolver precedes the first stylesheet.
        self::assertLessThan(
            strpos($html, '<link rel="stylesheet"'),
            strpos($html, 'thallo.colorMode'),
            'resolver must be emitted before the CSS links',
        );
    }

    public function testLayoutEmitsNeitherScriptNorMarkerWhenDisabled(): void
    {
        $html = $this->renderLayout(colorMode: false);
        self::assertStringNotContainsString('thallo.colorMode', $html);        // no resolver
        self::assertStringNotContainsString('data-color-mode-enabled', $html); // no marker → runtime inert
    }

    public function testASiteFixedToDarkIsDarkBeforeItPaintsAndOffersNoSwitch(): void
    {
        // The env switch is on; the site's own choice wins.
        $html = $this->renderLayout(colorMode: true, mode: 'dark');
        self::assertStringContainsString(ColorMode::darkScriptTag(), $html);
        self::assertStringNotContainsString('thallo.colorMode', $html);        // no visitor resolver
        self::assertStringNotContainsString('data-color-mode-enabled', $html); // switch stays hidden
        self::assertLessThan(
            strpos($html, '<link rel="stylesheet"'),
            strpos($html, ColorMode::DARK_JS),
            'the dark marker must be set before the CSS links',
        );
        self::assertSame('', trim($this->renderBlock('color_mode', [], colorMode: true, mode: 'dark')));
    }

    public function testASiteFixedToLightHasNoScriptAndNoSwitchEvenWhenTheInstallAllowsChoosing(): void
    {
        $html = $this->renderLayout(colorMode: true, mode: 'light');
        self::assertStringNotContainsString('thallo.colorMode', $html);
        self::assertStringNotContainsString(ColorMode::DARK_JS, $html);
        self::assertStringNotContainsString('data-color-mode-enabled', $html);
        self::assertSame('', trim($this->renderBlock('color_mode', [], colorMode: true, mode: 'light')));
    }

    public function testASiteOnSystemLetsVisitorsChooseEvenWhenTheInstallDefaultIsLight(): void
    {
        $html = $this->renderLayout(colorMode: false, mode: 'system');
        self::assertStringContainsString(ColorMode::scriptTag(), $html);
        self::assertStringContainsString('data-color-mode-enabled="true"', $html);
        self::assertStringContainsString(
            'data-color-mode-set="system"',
            $this->renderBlock('color_mode', [], colorMode: false, mode: 'system'),
        );
    }

    public function testPublishedHashMatchesTheDarkScriptConstant(): void
    {
        self::assertSame(base64_encode(hash('sha256', ColorMode::DARK_JS, true)), ColorMode::DARK_SHA256);
    }

    public function testOnTheEditorsCanvasAFixedSitesSwitchSaysWhyItIsHidden(): void
    {
        $note = $this->renderBlock('color_mode', [], colorMode: true, mode: 'dark', canvas: true);
        self::assertStringContainsString("colour mode is fixed in Appearance", $note);
        self::assertStringNotContainsString('data-color-mode-set', $note);
    }
}
