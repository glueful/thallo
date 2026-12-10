<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Render\Style\StyleCompiler;
use Thallo\Render\Style\ThemeVocabulary;

/**
 * Gradient backgrounds spec, "Drawing": one rule per direction class reads registered,
 * non-inheriting variables — From from Background's chain, Fade to from its class, the two
 * opacities and stops from typed values — and the brand colours stylesheet repeats those rules,
 * because a brand Background there would otherwise paint over them.
 */
final class StyleCompilerGradientTest extends TestCase
{
    private const DEFAULT_THEME = __DIR__ . '/../../../packages/thallo-render/themes/default';

    private const STOPS = 'color-mix(in srgb, var(--t-surface, var(--t-surface-default, transparent)) '
        . 'var(--t-custom-gfop), transparent) var(--t-custom-gfs), '
        . 'color-mix(in srgb, var(--t-gradient-to) var(--t-custom-gtop), transparent) var(--t-custom-gts)';

    private static function css(): string
    {
        $json = json_decode((string) file_get_contents(self::DEFAULT_THEME . '/theme.json'), true);
        return StyleCompiler::compile(ThemeVocabulary::fromThemeJson($json, self::DEFAULT_THEME));
    }

    public function testRegistrations(): void
    {
        $css = self::css();
        foreach (
            [
            "@property --t-gradient-to { syntax: '*'; inherits: false; }",
            "@property --t-custom-gfop { syntax: '<percentage>'; inherits: false; initial-value: 100%; }",
            "@property --t-custom-gtop { syntax: '<percentage>'; inherits: false; initial-value: 100%; }",
            "@property --t-custom-gfs { syntax: '<percentage>'; inherits: false; initial-value: 0%; }",
            "@property --t-custom-gts { syntax: '<percentage>'; inherits: false; initial-value: 100%; }",
            "@property --t-custom-gdir { syntax: '<angle>'; inherits: false; initial-value: 180deg; }",
            ] as $line
        ) {
            self::assertStringContainsString($line, $css);
        }
    }

    public function testFadeToNamesItsColour(): void
    {
        self::assertStringContainsString('.t-gto-accent { --t-gradient-to: var(--t-color-accent); }', self::css());
    }

    public function testDirectionRulesDrawTheGradient(): void
    {
        $css = self::css();
        foreach (['down' => '180deg', 'across' => '90deg', 'diagonal' => '135deg'] as $name => $angle) {
            self::assertStringContainsString(
                ".t-gdir-{$name} { background: linear-gradient({$angle}, " . self::STOPS . '); }',
                $css,
            );
        }
        self::assertStringContainsString(
            '.t-gdir-radial { background: radial-gradient(circle, ' . self::STOPS . '); }',
            $css,
        );
        self::assertStringContainsString(
            '.t-gdir-custom { background: linear-gradient(var(--t-custom-gdir), ' . self::STOPS . '); }',
            $css,
        );
    }

    public function testDirectionRulesFollowTheBackgroundRules(): void
    {
        $css = self::css();
        $draw = strpos($css, '.t-gdir-down {');
        self::assertIsInt($draw);
        self::assertGreaterThan(strrpos($css, '.t-bgo-'), $draw);
        self::assertGreaterThan(strrpos($css, '.t-bg-'), $draw);
        // Hover Background still wins, by one more pseudo-class: its rules follow and are more specific.
        self::assertGreaterThan($draw, strpos($css, '.t-hover-bg-'));
    }

    public function testOpacitiesAndStopsAreVariablesOnly(): void
    {
        $css = self::css();
        foreach (['gfop', 'gtop', 'gfs', 'gts'] as $stem) {
            self::assertStringNotContainsString(".t-{$stem}-", $css);
        }
    }

    public function testNoBreakpointGradientRules(): void
    {
        $css = self::css();
        self::assertStringNotContainsString('md\:t-gdir', $css);
        self::assertStringNotContainsString('md\:t-gto', $css);
    }

    public function testColorUtilitiesRepeatTheDirectionRules(): void
    {
        $css = StyleCompiler::colorUtilities(['brand-1']);
        self::assertStringContainsString(
            '.t-gto-brand-1 { --t-gradient-to: var(--t-color-brand-1-fill); }',
            $css,
        );
        $lastBackground = strrpos($css, '.t-bg-');
        foreach (['down', 'across', 'diagonal', 'radial', 'custom'] as $name) {
            $at = strpos($css, ".t-gdir-{$name} {");
            self::assertIsInt($at, $name);
            self::assertGreaterThan($lastBackground, $at, $name);
        }
    }

    public function testVersionIs39(): void
    {
        self::assertSame(39, StyleCompiler::VERSION);
    }
}
