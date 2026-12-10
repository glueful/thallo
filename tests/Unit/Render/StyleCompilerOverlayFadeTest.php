<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Render\Style\ColorsArtifact;
use Thallo\Render\Style\StyleCompiler;
use Thallo\Render\Style\ThemeVocabulary;

/**
 * Overlay fade spec, "Drawing": the three overlay settings are classes on the Container root that
 * set the variables the theme's overlay layer reads; custom angles and ends read their width's
 * registered variable. Up joins the background gradient's directions at 0deg.
 */
final class StyleCompilerOverlayFadeTest extends TestCase
{
    private const DEFAULT_THEME = __DIR__ . '/../../../packages/thallo-render/themes/default';

    /** Overlay control spec, Part 2: both ends carry their own colour and opacity in the stops. */
    private const FADE = 'linear-gradient(var(--thallo-overlay-angle, 180deg), '
        . 'color-mix(in srgb, var(--thallo-overlay-bg, transparent) var(--thallo-overlay-opacity, 50%), transparent) '
        . 'var(--thallo-overlay-start, 0%), '
        . 'color-mix(in srgb, var(--thallo-overlay-to, transparent) '
        . 'var(--thallo-overlay-to-opacity, 100%), transparent) '
        . 'var(--thallo-overlay-end, 100%))';

    private const BLOCKS_CSS = self::DEFAULT_THEME . '/assets/blocks.css';

    private static function css(): string
    {
        $json = json_decode((string) file_get_contents(self::DEFAULT_THEME . '/theme.json'), true);
        return StyleCompiler::compile(ThemeVocabulary::fromThemeJson($json, self::DEFAULT_THEME));
    }

    public function testOverlayFadeLinearSetsTheGradientVariable(): void
    {
        $css = self::css();
        $layer = ' --thallo-overlay-layer: 100%; }';
        self::assertStringContainsString(
            '.t-ovfade-linear { --thallo-overlay-fade: ' . self::FADE . ';' . $layer,
            $css,
        );
        self::assertStringContainsString(
            '.t-ovfade-none { --thallo-overlay-fade: initial; --thallo-overlay-layer: initial; }',
            $css,
        );
        self::assertStringContainsString(
            '.md\\:t-ovfade-linear { --thallo-overlay-fade: ' . self::FADE . ';' . $layer,
            $css,
        );
    }

    public function testOverlayDirectionPresetsSetTheAngle(): void
    {
        $css = self::css();
        foreach (['up' => '0deg', 'down' => '180deg', 'across' => '90deg', 'diagonal' => '135deg'] as $name => $angle) {
            self::assertStringContainsString(".t-ovdir-{$name} { --thallo-overlay-angle: {$angle}; }", $css);
        }
        foreach (['50', '75', '100'] as $end) {
            self::assertStringContainsString(".t-ovend-{$end} { --thallo-overlay-end: {$end}%; }", $css);
        }
    }

    public function testOverlayCustomClassesReadTheirWidthsVariable(): void
    {
        $css = self::css();
        self::assertStringContainsString(
            '.md\\:t-ovdir-custom { --thallo-overlay-angle: var(--t-custom-ovdir-md); }',
            $css,
        );
        self::assertStringContainsString('.t-ovend-custom { --thallo-overlay-end: var(--t-custom-ovend); }', $css);
    }

    public function testOverlayCustomVariablesAreRegistered(): void
    {
        $css = self::css();
        self::assertStringContainsString(
            "@property --t-custom-ovdir { syntax: '<angle>'; inherits: false; initial-value: 180deg; }",
            $css,
        );
        self::assertStringContainsString(
            "@property --t-custom-ovend-lg { syntax: '<percentage>'; inherits: false; initial-value: 100%; }",
            $css,
        );
    }

    public function testGradientUpDrawsAtZeroDegrees(): void
    {
        self::assertStringContainsString('.t-gdir-up { background: linear-gradient(0deg, ', self::css());
    }

    public function testOverlayOpacityPresetsArePercentages(): void
    {
        $css = self::css();
        foreach (['25', '50', '75'] as $step) {
            self::assertStringContainsString(".t-ovopacity-{$step} { --thallo-overlay-opacity: {$step}%; }", $css);
        }
    }

    public function testOverlayCustomOpacityReadsItsWidthsVariable(): void
    {
        $css = self::css();
        self::assertStringContainsString(
            '.md\\:t-ovopacity-custom { --thallo-overlay-opacity: var(--t-custom-ovopacity-md); }',
            $css,
        );
        self::assertStringContainsString(
            "@property --t-custom-ovopacity { syntax: '<percentage>'; inherits: false; initial-value: 50%; }",
            $css,
        );
    }

    public function testToneSetsTheOverlaysOnSwitch(): void
    {
        $css = self::css();
        self::assertStringContainsString(
            '.t-ovtone-none { --thallo-overlay-bg: transparent; --thallo-overlay-on: 0; }',
            $css,
        );
        self::assertStringContainsString('.t-ovtone-dark { --thallo-overlay-bg: #000; --thallo-overlay-on: 1; }', $css);
        self::assertStringContainsString(
            '.md\\:t-ovtone-light { --thallo-overlay-bg: #fff; --thallo-overlay-on: 1; }',
            $css,
        );
        self::assertStringContainsString(
            '.t-ovtone-color { --thallo-overlay-bg: var(--thallo-overlay-color, transparent);'
                . ' --thallo-overlay-on: 1; }',
            $css,
        );
    }

    public function testFadeToNamesItsColour(): void
    {
        $css = self::css();
        self::assertStringContainsString('.t-ovto-accent { --thallo-overlay-to: var(--t-color-accent); }', $css);
        self::assertStringContainsString(
            '.t-ovto-transparent { --thallo-overlay-to: var(--t-color-transparent); }',
            $css,
        );
    }

    public function testFadeToIsABackgroundPath(): void
    {
        // A brand Fade to paints its unchanged fill, as From (overlay.color) does — never the text
        // colour a brand can lighten to in dark mode.
        // A Brand colour's utility comes with the workspace's colours stylesheet.
        self::assertStringContainsString(
            '.t-ovto-brand-2 { --thallo-overlay-to: var(--t-color-brand-2-fill); }',
            ColorsArtifact::compile([2]),
        );
    }

    public function testFadeToOpacityAndStartSetTheirVariables(): void
    {
        $css = self::css();
        foreach (['25', '50', '75', '100'] as $step) {
            self::assertStringContainsString(
                ".t-ovtoopacity-{$step} { --thallo-overlay-to-opacity: {$step}%; }",
                $css,
            );
        }
        foreach (['0', '25', '50'] as $step) {
            self::assertStringContainsString(".t-ovstart-{$step} { --thallo-overlay-start: {$step}%; }", $css);
        }
        self::assertStringContainsString(
            '.lg\\:t-ovtoopacity-custom { --thallo-overlay-to-opacity: var(--t-custom-ovtoopacity-lg); }',
            $css,
        );
        self::assertStringContainsString(
            '.t-ovstart-custom { --thallo-overlay-start: var(--t-custom-ovstart); }',
            $css,
        );
        self::assertStringContainsString(
            "@property --t-custom-ovtoopacity { syntax: '<percentage>'; inherits: false; initial-value: 100%; }",
            $css,
        );
        self::assertStringContainsString(
            "@property --t-custom-ovstart-md { syntax: '<percentage>'; inherits: false; initial-value: 0%; }",
            $css,
        );
    }

    public function testTheOverlayLayerMultipliesItsSwitch(): void
    {
        $theme = (string) file_get_contents(self::BLOCKS_CSS);
        self::assertStringContainsString(
            'opacity: calc(var(--thallo-overlay-on, 1) * '
                . 'var(--thallo-overlay-layer, var(--thallo-overlay-opacity, 50%)));',
            $theme,
        );
    }

    public function testTheOverlayIsOffUntilTurnedOn(): void
    {
        $theme = (string) file_get_contents(self::BLOCKS_CSS);
        foreach (
            [
                '--thallo-overlay-on: 0;', '--thallo-overlay-layer: initial;', '--thallo-overlay-to: transparent;',
                '--thallo-overlay-to-opacity: initial;', '--thallo-overlay-start: initial;',
            ] as $reset
        ) {
            self::assertMatchesRegularExpression(
                '/\\.thallo-block-container \\{[^}]*' . preg_quote($reset, '/') . '/',
                $theme,
                $reset,
            );
        }
        self::assertMatchesRegularExpression(
            '/\\.thallo-block-container--overlay-light \\{[^}]*--thallo-overlay-on: 1;/',
            $theme,
        );
        self::assertMatchesRegularExpression(
            '/\\.thallo-block-container--overlay-dark \\{[^}]*--thallo-overlay-on: 1;/',
            $theme,
        );
    }

    public function testCompilerVersionIs40(): void
    {
        self::assertSame(40, StyleCompiler::VERSION);
    }
}
