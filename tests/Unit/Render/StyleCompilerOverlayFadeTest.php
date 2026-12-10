<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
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

    private const FADE = 'linear-gradient(var(--thallo-overlay-angle, 180deg), '
        . 'var(--thallo-overlay-bg, transparent) 0%, transparent var(--thallo-overlay-end, 100%))';

    private static function css(): string
    {
        $json = json_decode((string) file_get_contents(self::DEFAULT_THEME . '/theme.json'), true);
        return StyleCompiler::compile(ThemeVocabulary::fromThemeJson($json, self::DEFAULT_THEME));
    }

    public function testOverlayFadeLinearSetsTheGradientVariable(): void
    {
        $css = self::css();
        self::assertStringContainsString('.t-ovfade-linear { --thallo-overlay-fade: ' . self::FADE . '; }', $css);
        self::assertStringContainsString('.t-ovfade-none { --thallo-overlay-fade: initial; }', $css);
        self::assertStringContainsString('.md\\:t-ovfade-linear { --thallo-overlay-fade: ' . self::FADE . '; }', $css);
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

    public function testCompilerVersionIs39(): void
    {
        self::assertSame(39, StyleCompiler::VERSION);
    }
}
