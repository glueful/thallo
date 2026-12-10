<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Render\Style\ClassNames;
use Thallo\Render\Style\StyleCompiler;
use Thallo\Render\Style\ThemeVocabulary;

/**
 * Custom lengths (custom style values spec §3.1–3.2): one fixed `custom` class per property and
 * breakpoint reading its own registered, non-inheriting variable. The artifact never depends on a
 * stored value.
 */
final class StyleCompilerCustomTest extends TestCase
{
    private const DEFAULT_THEME = __DIR__ . '/../../../packages/thallo-render/themes/default';

    private static function css(): string
    {
        $json = json_decode((string) file_get_contents(self::DEFAULT_THEME . '/theme.json'), true);
        return StyleCompiler::compile(ThemeVocabulary::fromThemeJson($json, self::DEFAULT_THEME));
    }

    /** The declarations of the rule for one class within one breakpoint's block of the artifact. */
    private static function rule(string $css, string $class, string $breakpoint): ?string
    {
        $block = self::block($css, $breakpoint);
        $selector = preg_quote(ClassNames::selector($class), '/');
        return preg_match('/(?<![\w-])' . $selector . ' \{ ([^}]*) \}/', $block, $m) === 1 ? trim($m[1]) : null;
    }

    /** The base rules (before the first media block), or one media block. */
    private static function block(string $css, string $breakpoint): string
    {
        if ($breakpoint === 'base') {
            return (string) strstr($css, '@media', true);
        }
        $min = StyleSchema::BREAKPOINT_MIN_WIDTH[$breakpoint];
        $start = strpos($css, "@media (min-width: {$min}px) {");
        self::assertNotFalse($start);
        $next = strpos($css, '@media', $start + 1);
        return substr($css, $start, $next === false ? null : $next - $start);
    }

    /** @return list<string> */
    private static function breakpointsOf(string $path): array
    {
        return StyleSchema::property($path)?->responsive ? StyleSchema::BREAKPOINTS : ['base'];
    }

    public function testEachLiteralPathHasACustomRulePerBreakpoint(): void
    {
        $css = self::css();
        $property = [
            'spacing.padding.top' => 'padding-top', 'spacing.padding.right' => 'padding-right',
            'spacing.padding.bottom' => 'padding-bottom', 'spacing.padding.left' => 'padding-left',
            'spacing.margin.top' => 'margin-top', 'spacing.margin.bottom' => 'margin-bottom',
            'layout.gap.column' => 'column-gap', 'layout.gap.row' => 'row-gap', 'radius' => 'border-radius',
        ];
        foreach (StyleSchema::LITERAL_PATHS as $path) {
            foreach (StyleSchema::BREAKPOINTS as $bp) {
                $rule = self::rule($css, ClassNames::for($path, 'custom', $bp), $bp);
                // A gradient's opacities and stops are variables its drawing rule reads, no class.
                if (in_array($path, StyleSchema::GRADIENT_PATHS, true) && $path !== 'gradient.direction') {
                    self::assertNull($rule, "{$path} {$bp} draws through the direction's rule");
                    continue;
                }
                if (!in_array($bp, self::breakpointsOf($path), true)) {
                    self::assertNull($rule, "{$path} is not responsive: no {$bp} custom class");
                    continue;
                }
                self::assertNotNull($rule, "{$path} {$bp}");
                $variable = StyleCompiler::customVariable($path, $bp);
                self::assertStringContainsString("var({$variable})", $rule, "{$path} {$bp}");
                if (isset($property[$path])) {
                    self::assertSame("{$property[$path]}: var({$variable});", $rule);
                }
            }
        }
        self::assertSame('--t-custom-minh', StyleCompiler::customVariable('layout.min_height', 'base'));
        self::assertSame('--t-custom-minh-md', StyleCompiler::customVariable('layout.min_height', 'md'));
    }

    public function testEveryCustomVariableIsRegisteredNonInheriting(): void
    {
        $css = self::css();
        $expected = [];
        foreach (StyleSchema::LITERAL_PATHS as $path) {
            foreach (self::breakpointsOf($path) as $bp) {
                $expected[] = StyleCompiler::customVariable($path, $bp);
            }
        }
        preg_match_all('/@property (--t-custom-[a-z0-9-]+) \{([^}]*)\}/', $css, $m);
        self::assertSame($expected, $m[1], 'one registration per variable, derived from responsiveness');
        foreach ($m[2] as $i => $body) {
            self::assertStringContainsString('inherits: false', $body, $m[1][$i]);
        }
    }

    /**
     * Each path's registration (custom type values design, "Variable registration per path"): a
     * line height that may be a bare number; sizes unparsed, so `2em` reaches `font-size` as written
     * and resolves against the parent instead of forming a cycle; every other path as before.
     */
    public function testRegistrationsPerPath(): void
    {
        $css = self::css();
        $registrations = [
            "@property --t-custom-leading { syntax: '<number> | <length>'; inherits: false; initial-value: 0; }",
            "@property --t-custom-leading-md { syntax: '<number> | <length>'; inherits: false; initial-value: 0; }",
            "@property --t-custom-size { syntax: '*'; inherits: false; }",
            "@property --t-custom-size-lg { syntax: '*'; inherits: false; }",
            "@property --t-custom-msize { syntax: '*'; inherits: false; }",
            "@property --t-custom-msize-lg { syntax: '*'; inherits: false; }",
            "@property --t-custom-tracking { syntax: '<length-percentage>'; inherits: false; initial-value: 0px; }",
            "@property --t-custom-pt { syntax: '<length-percentage>'; inherits: false; initial-value: 0px; }",
            "@property --t-custom-radius { syntax: '<length-percentage>'; inherits: false; initial-value: 0px; }",
        ];
        foreach ($registrations as $registration) {
            self::assertStringContainsString($registration . "\n", $css);
        }
    }

    public function testTypeCustomRules(): void
    {
        $css = self::css();
        $declarations = [
            'typography.line_height' => 'line-height: var(--t-custom-leading);',
            'typography.letter_spacing' => 'letter-spacing: var(--t-custom-tracking);',
            'typography.size' => 'font-size: var(--t-custom-size);',
            'marker.size' => 'font-size: var(--t-custom-msize);',
        ];
        foreach ($declarations as $path => $declaration) {
            $rule = ClassNames::selector(ClassNames::for($path, 'custom', 'base')) . ' { ' . $declaration . ' }';
            self::assertStringContainsString($rule, self::block($css, 'base'), $path);
        }
        $md = ClassNames::selector(ClassNames::for('typography.size', 'custom', 'md'))
            . ' { font-size: var(--t-custom-size-md); }';
        self::assertStringContainsString($md, self::block($css, 'md'));
    }

    public function testLetterSpacingHasNoBreakpointCustom(): void
    {
        $css = self::css();
        foreach (['md', 'lg'] as $bp) {
            $selector = ClassNames::selector(ClassNames::for('typography.letter_spacing', 'custom', $bp));
            self::assertStringNotContainsString($selector, $css, $bp);
            self::assertStringNotContainsString("--t-custom-tracking-{$bp}", $css, $bp);
        }
    }

    public function testCustomWidthKeepsTheTokenRulesOtherDeclarations(): void
    {
        $css = self::css();
        self::assertSame(
            'max-width: var(--t-custom-w); width: 100%;',
            self::rule($css, 't-w-custom', 'base'),
        );
        self::assertSame(
            'max-width: var(--t-custom-cw); margin-inline: auto; --thallo-default-gutter: var(--t-spacing-lg);',
            self::rule($css, 't-cw-custom', 'base'),
        );
        $token = (string) self::rule($css, 't-cw-content', 'base');
        self::assertSame(
            str_replace('var(--t-width-content)', 'var(--t-custom-cw)', $token),
            self::rule($css, 't-cw-custom', 'base'),
        );
    }

    public function testCustomMinHeightMirrorsTheChoiceRule(): void
    {
        $css = self::css();
        self::assertSame(
            str_replace('50vh', 'var(--t-custom-minh-md)', (string) self::rule($css, 'md:t-minh-half', 'md')),
            self::rule($css, 'md:t-minh-custom', 'md'),
        );
    }

    public function testCornersStillZeroOnlyTheUnselectedCornersAndReadNoVariable(): void
    {
        $css = self::css();
        self::assertSame(
            'border-top-right-radius: 0; border-bottom-right-radius: 0;',
            self::rule($css, 't-corners-tl-bl', 'base'),
        );
        self::assertStringNotContainsString('--t-custom-radius', (string) self::rule($css, 't-corners-tl-bl', 'base'));
        // The corners modifier follows the radius rule, so it narrows a custom radius as it does a token.
        self::assertGreaterThan(strpos($css, '.t-radius-custom {'), strpos($css, '.t-corners-tl-bl {'));
    }

    public function testVersionIs39(): void
    {
        self::assertSame(39, StyleCompiler::VERSION);
    }
}
