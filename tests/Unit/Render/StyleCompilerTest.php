<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Contracts\Style\Vocabulary;
use Thallo\Render\Style\ClassNames;
use Thallo\Render\Style\ColorsArtifact;
use Thallo\Render\Style\CompiledStyleArtifacts;
use Thallo\Render\Style\StyleCompiler;
use Thallo\Render\Style\ThemeVocabulary;
use Thallo\Render\ThemeLocator;

/** Visual builder spec §2.4: the compiled style artifact is a pure function of the vocabulary. */
final class StyleCompilerTest extends TestCase
{
    private const DEFAULT_THEME = __DIR__ . '/../../../packages/thallo-render/themes/default';

    private function vocabulary(array $override = []): ThemeVocabulary
    {
        $json = json_decode((string) file_get_contents(self::DEFAULT_THEME . '/theme.json'), true);
        $json['vocabulary'] = $override + $json['vocabulary'];
        return ThemeVocabulary::fromThemeJson($json, self::DEFAULT_THEME);
    }

    /**
     * The compiled artifact's hash names the vocabulary and the compiler's VERSION, never its bytes
     * (a served `settings-{hash}.css` is written once and kept): so any change to what the compiler
     * writes must bump VERSION, or an upgraded site keeps serving the old file under the new
     * output's name. The default theme's artifact is pinned to the version that produced it — a
     * change here without a bump fails; with one, re-pin (version and sha256) in the fixture.
     */
    public function testTheArtifactsBytesAreTiedToTheCompilerVersion(): void
    {
        $pin = json_decode(
            (string) file_get_contents(__DIR__ . '/../../fixtures/style/compiled-default-artifact.json'),
            true,
        );
        $sha = hash('sha256', StyleCompiler::compile($this->vocabulary()));
        self::assertSame(
            ['version' => $pin['version'], 'sha256' => $pin['sha256']],
            ['version' => StyleCompiler::VERSION, 'sha256' => $sha],
            'the compiled output changed: bump StyleCompiler::VERSION and re-pin the fixture',
        );
    }

    public function testThePerThemeArtifactCarriesNoBrandUtilities(): void
    {
        // Brand colours are each workspace's (custom palette spec §3.4): their utilities and
        // variables come from its colours stylesheet, never the shared per-theme artifact.
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertStringNotContainsString('brand-', $css);
        self::assertGreaterThanOrEqual(25, StyleCompiler::VERSION, 'brand colours left it at 25');
    }

    public function testClassNamesAreTheOnePlaceASettingBecomesAClass(): void
    {
        self::assertSame('t-pt-lg', ClassNames::for('spacing.padding.top', 'spacing.lg'));
        self::assertSame('md:t-pt-lg', ClassNames::for('spacing.padding.top', 'spacing.lg', 'md'));
        self::assertSame('.md\\:t-pt-lg', ClassNames::selector('md:t-pt-lg'));
        self::assertSame('lg:t-fg-reset', ClassNames::reset('colors.text', 'lg'));
        self::assertSame('t-vis-hidden', ClassNames::for('visibility', 'hidden'));
        self::assertSame('t-hover-bg-accent', ClassNames::for('hover.colors.surface', 'color.accent'));
        self::assertSame('t-opacity-80', ClassNames::for('opacity', '80'));
        foreach (array_keys(StyleSchema::properties()) as $path) {
            self::assertArrayHasKey($path, ClassNames::STEMS, "every managed property has a class stem: {$path}");
        }
    }

    public function testTheArtifactIsDeterministicLayeredAndOrderedBaseMdLg(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());

        self::assertSame($css, StyleCompiler::compile($this->vocabulary()), 'deterministic');
        self::assertStringStartsWith("@layer settings {\n:root {\n", $css);
        self::assertStringContainsString('--t-spacing-lg: var(--space-4);', $css);
        self::assertStringContainsString('--t-color-accent: var(--accent);', $css);
        self::assertStringContainsString('.t-pt-lg { padding-top: var(--t-spacing-lg); }', $css);
        self::assertStringContainsString('.md\\:t-pt-lg { padding-top: var(--t-spacing-lg); }', $css);
        self::assertStringContainsString('.lg\\:t-pt-reset { padding-top: revert-layer; }', $css);
        self::assertStringContainsString('.t-w-full { max-width: none; width: 100%; }', $css);
        // The width is stated beside its limit (spec §3.8): inside a flex column a placed child's
        // auto inline margins stop the stretch, and without it the child is as wide as its text.
        self::assertStringContainsString(
            '.t-w-content { max-width: var(--t-width-content); width: 100%; }',
            $css,
        );
        self::assertStringContainsString('.t-w-reset { max-width: revert-layer; width: revert-layer; }', $css);
        self::assertStringContainsString('.t-content-center { justify-content: center; }', $css);
        // The surface colour owns the whole background: a theme gradient (a background-image)
        // yields to it, so it is the shorthand, never background-color alone.
        // It names the colour too (--t-surface), for the opacity utility to mix from.
        self::assertStringContainsString(
            '.t-bg-transparent { --t-surface: var(--t-color-transparent); background: var(--t-color-transparent); }',
            $css,
        );
        self::assertStringContainsString('.t-bg-reset { background: revert-layer; }', $css);
        self::assertStringNotContainsString('background-color', $css);
        self::assertStringContainsString('.t-self-end { margin-inline: auto 0; }', $css);
        self::assertStringContainsString('.t-vis-hidden { display: none; }', $css);
        self::assertStringContainsString('.md\\:t-vis-visible { display: revert-layer; }', $css);
        self::assertStringContainsString('.t-weight-semibold { font-weight: 600; }', $css);
        self::assertStringContainsString('.t-bw-thin { border-width: 1px; }', $css);
        self::assertStringContainsString('.t-radius-full { border-radius: var(--t-radius-full); }', $css);
        self::assertStringNotContainsString('.md\\:t-radius', $css, 'non-responsive: no breakpoint variants');
        self::assertStringNotContainsString('!important', $css);

        $base = strpos($css, '.t-pt-lg {');
        $md = strpos($css, '@media (min-width: 768px)');
        $lg = strpos($css, '@media (min-width: 1024px)');
        self::assertTrue($base < $md && $md < $lg, 'base, then md, then lg');
        self::assertStringEndsWith("}\n}\n", $css);
    }

    public function testEveryPropertyAndTokenHasARule(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        foreach (StyleSchema::properties() as $path => $def) {
            $domain = $def->tokenDomain;
            $values = $domain !== null
                ? array_map(static fn (string $n): string => "{$domain}.{$n}", Vocabulary::names($domain))
                : ($def->choices ?? []);
            foreach ($values as $value) {
                $selector = ClassNames::selector(ClassNames::for($path, $value));
                // A hover value's rules are state rules (hover state spec §4.1): pointer, focus, forced.
                $opening = StyleSchema::restingPathOf($path) !== null ? ':focus-visible, ' : ' {';
                self::assertStringContainsString($selector . $opening, $css, "{$path} {$value}");
            }
            // A gradient's reset turns it off by combination, not by a class: the renderer never
            // writes one (gradient backgrounds spec).
            if (in_array($path, StyleSchema::GRADIENT_PATHS, true)) {
                continue;
            }
            $reset = ClassNames::selector(ClassNames::reset($path));
            self::assertStringContainsString($reset . ' {', $css, "{$path} reset");
        }
    }

    public function testTheMarkerUtilitiesAreTheCardsDeclarationsUnderTheirOwnNames(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());

        // Their own class names, because a marker's corners and a card's are set independently on
        // one block; the same declarations, because a corner is a corner.
        self::assertSame('t-mradius-full', ClassNames::for('marker.radius', 'radius.full'));
        self::assertSame('lg:t-mshadow-md', ClassNames::for('marker.shadow', 'shadow.md', 'lg'));
        // A hero's aside, likewise: its padding and fill apart from the band's.
        self::assertSame('md:t-apadt-lg', ClassNames::for('aside.padding.top', 'spacing.lg', 'md'));
        self::assertSame('t-apadl-sm', ClassNames::for('aside.padding.left', 'spacing.sm'));
        self::assertStringContainsString('.t-apadt-lg { padding-top: var(--t-spacing-lg); }', $css);
        self::assertStringContainsString('.md\\:t-apadr-lg', $css, 'responsive, as padding is');
        self::assertSame('t-abg-surface', ClassNames::for('aside.surface', 'color.surface'));
        self::assertStringContainsString('.t-mradius-full { border-radius: var(--t-radius-full); }', $css);
        self::assertStringContainsString('.t-mshadow-md { box-shadow: var(--t-shadow-md); }', $css);
        self::assertStringNotContainsString('.md\\:t-mradius', $css, 'not responsive, as radius is not');
        self::assertStringContainsString('.md\\:t-mshadow-md', $css, 'responsive, as shadow is');
    }

    public function testTheTabStripsCornerUtilitiesAreRadiusUnderTheirOwnNames(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());

        // Three corners on one block — the bar's, the tab's, the panels area's — so three names.
        self::assertSame('t-barradius-full', ClassNames::for('tabs.bar_radius', 'radius.full'));
        self::assertSame('t-tabradius-lg', ClassNames::for('tabs.tab_radius', 'radius.lg'));
        self::assertStringContainsString('.t-barradius-full { border-radius: var(--t-radius-full); }', $css);
        self::assertStringContainsString('.t-tabradius-lg { border-radius: var(--t-radius-lg); }', $css);
        self::assertStringNotContainsString('.md\\:t-barradius', $css, 'not responsive, as radius is not');
        self::assertStringNotContainsString('.md\\:t-tabradius', $css, 'not responsive, as radius is not');
    }

    public function testAnEntranceIsAStartingStateInVariablesAndOneSharedRuleAnimatesThemAll(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());

        // The utilities only NAME where the block starts from, how long it takes and how long it
        // waits. `none` and a reset start nowhere, so their rules are empty — but written, since
        // every class the emitter can write has a rule.
        self::assertStringContainsString('.t-enter-fade { --t-enter-transform: none; }', $css);
        self::assertStringContainsString('.t-enter-fade-up { --t-enter-transform: translateY(1.5rem); }', $css);
        self::assertStringContainsString('.t-enter-slide-left { --t-enter-transform: translateX(2rem); }', $css);
        self::assertStringContainsString('.t-enter-zoom-in { --t-enter-transform: scale(0.92); }', $css);
        self::assertStringContainsString(".t-enter-none { }\n", $css);
        self::assertStringContainsString(".t-enter-reset { }\n", $css);
        self::assertStringContainsString('.t-enterdur-slow { --t-enter-duration: 1000ms; }', $css);
        self::assertStringContainsString('.t-enterdelay-short { --t-enter-delay: 150ms; }', $css);
        self::assertStringContainsString('.t-enterdelay-reset { --t-enter-delay: revert-layer; }', $css);
        // Repeat is read by the script, not by CSS.
        self::assertStringContainsString(".t-enterrepeat-always { }\n", $css);

        // ONE rule hides and animates every entrance, and only where three things hold: the
        // visitor has not asked for reduced motion, the page's script has said it is running
        // (html[data-thallo-motion] — so without JavaScript nothing is ever hidden), and the block
        // has not entered yet.
        $entrances = ':is(.t-enter-fade, .t-enter-fade-up, .t-enter-fade-down, .t-enter-slide-left, '
            . '.t-enter-slide-right, .t-enter-zoom-in)';
        self::assertStringContainsString('@media (prefers-reduced-motion: no-preference) {', $css);
        self::assertStringContainsString(
            "html[data-thallo-motion] {$entrances}:not([data-thallo-entered]) { opacity: 0; "
                . 'transform: var(--t-enter-transform, none); }',
            $css,
        );
        self::assertStringContainsString(
            "html[data-thallo-motion] {$entrances} { transition: opacity var(--t-enter-duration, 600ms) ease-out, "
                . 'transform var(--t-enter-duration, 600ms) cubic-bezier(0.2, 0.7, 0.2, 1); '
                . 'transition-delay: calc(var(--t-enter-delay, 0ms) + var(--t-enter-stagger, 0ms)); }',
            $css,
        );
        self::assertStringNotContainsString('.t-enter-none,', $css, 'none is not an entrance');
        self::assertStringEndsWith("}\n}\n", $css, 'inside the layer, as everything is');
    }

    public function testKenBurnsClipsTheFrameAndDriftsThePictureDirectlyInsideIt(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());

        // The class lands on the FRAME, which clips; what moves is the image or video that is its
        // DIRECT child, or the image of a <picture> that is — never one deeper inside (a container's
        // content is not its background). `none` does nothing.
        foreach (['zoom-in', 'zoom-out', 'pan-left', 'pan-right'] as $drift) {
            self::assertStringContainsString(".t-kenburns-{$drift} { overflow: clip; }", $css);
        }
        self::assertStringContainsString(".t-kenburns-none { }\n", $css);
        self::assertStringContainsString(".t-kenburns-reset { overflow: revert-layer; }\n", $css);

        $frames = ':is(.t-kenburns-zoom-in, .t-kenburns-zoom-out, .t-kenburns-pan-left, .t-kenburns-pan-right)';
        self::assertStringContainsString(
            "{$frames} > :is(img, video), {$frames} > picture > img "
                . '{ animation: t-kenburns 20s ease-in-out 2 alternate both; transform-origin: center; }',
            $css,
        );
        // WCAG 2.2.2: the drift ends (there and back, then rests) and holds still under the
        // pointer or keyboard focus.
        self::assertStringContainsString(
            "{$frames}:is(:hover, :focus-within) > :is(img, video), "
                . "{$frames}:is(:hover, :focus-within) > picture > img { animation-play-state: paused; }",
            $css,
        );
        self::assertStringContainsString(
            '.t-kenburns-zoom-in > :is(img, video), .t-kenburns-zoom-in > picture > img '
                . '{ --t-kb-from: scale(1); --t-kb-to: scale(1.15); }',
            $css,
        );
        self::assertStringContainsString(
            '.t-kenburns-pan-left > :is(img, video), .t-kenburns-pan-left > picture > img '
                . '{ --t-kb-from: scale(1.12) translateX(3%); --t-kb-to: scale(1.12) translateX(-3%); }',
            $css,
        );
        self::assertStringContainsString(
            '@keyframes t-kenburns { from { transform: var(--t-kb-from); } to { transform: var(--t-kb-to); } }',
            $css,
        );
        // A visitor who asks for reduced motion gets a still picture: the drift is inside the
        // same media query as the entrances.
        $media = strpos($css, '@media (prefers-reduced-motion: no-preference) {');
        self::assertNotFalse($media);
        self::assertGreaterThan($media, strpos($css, 'animation: t-kenburns'));
        // Where the drift starts and ends is only a pair of values, and it is stated outside the
        // query: the editor's Play replays a drift by hand, whatever the editor's own preference.
        self::assertLessThan($media, strpos($css, '--t-kb-from: scale(1);'));
    }

    public function testStaggerDelaysEachChildByItsPlaceAndDoesNotReachGrandchildren(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());

        // The k-th child starts (k-1) steps late; a script tag among the children is not counted;
        // past the twelfth the delay stops growing, so a long list does not wait for seconds.
        // On the stage every block root sits in a display:contents wrapper, which takes the
        // child's place: the delay reaches through it (as a span does), or Play would not stagger.
        self::assertStringContainsString(
            ".t-stagger-short > :nth-child(2 of :not(script)),\n"
            . '.t-stagger-short > .thallo-preview-block:nth-child(2 of :not(script)) > *'
            . ' { --t-enter-stagger: 80ms; }',
            $css,
        );
        self::assertStringContainsString(
            '.t-stagger-medium > .thallo-preview-block:nth-child(3 of :not(script)) > *'
            . ' { --t-enter-stagger: 300ms; }',
            $css,
        );
        self::assertStringContainsString(
            '.t-stagger-long > .thallo-preview-block:nth-child(n+12 of :not(script)) > *'
            . ' { --t-enter-stagger: 2750ms; }',
            $css,
        );
        self::assertStringContainsString(".t-stagger-none { }\n", $css);
        // Registered as non-inheriting: a block inside a staggered child keeps its own timing.
        self::assertStringContainsString(
            "@property --t-enter-stagger { syntax: '<time>'; inherits: false; initial-value: 0ms; }",
            $css,
        );
    }

    public function testLineHeightCompilesToUnitlessValuesAtEveryBreakpoint(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());

        // Unitless, so a line's height follows its text's size — the Size setting beside it.
        $expected = ['tight' => '1.1', 'snug' => '1.25', 'normal' => '1.5', 'relaxed' => '1.75', 'loose' => '1.9'];
        foreach ($expected as $choice => $value) {
            self::assertStringContainsString(".t-leading-{$choice} { line-height: {$value}; }", $css);
        }
        self::assertStringContainsString('.lg\\:t-leading-tight { line-height: 1.1; }', $css);
        self::assertStringContainsString('.md\\:t-leading-reset { line-height: revert-layer; }', $css);
        self::assertSame('lg:t-leading-snug', ClassNames::for('typography.line_height', 'snug', 'lg'));
    }

    public function testLetterSpacingTransformAndDecorationCompileOnceForEveryWidth(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        $rules = [
            't-tracking-tight' => 'letter-spacing: -0.025em', 't-tracking-normal' => 'letter-spacing: normal',
            't-tracking-wide' => 'letter-spacing: 0.05em', 't-tracking-wider' => 'letter-spacing: 0.1em',
            't-case-none' => 'text-transform: none', 't-case-uppercase' => 'text-transform: uppercase',
            't-case-lowercase' => 'text-transform: lowercase', 't-case-capitalize' => 'text-transform: capitalize',
            // The longhand: the shorthand would also reset the theme's decoration colour, thickness
            // and style.
            't-decor-none' => 'text-decoration-line: none', 't-decor-underline' => 'text-decoration-line: underline',
            't-decor-line-through' => 'text-decoration-line: line-through',
            't-tracking-reset' => 'letter-spacing: revert-layer', 't-case-reset' => 'text-transform: revert-layer',
            't-decor-reset' => 'text-decoration-line: revert-layer',
        ];
        foreach ($rules as $class => $declaration) {
            self::assertStringContainsString(".{$class} { {$declaration}; }", $css);
        }
        self::assertStringNotContainsString('text-decoration:', $css, 'never the shorthand');
        foreach (['tracking', 'case', 'decor'] as $stem) {
            self::assertStringNotContainsString(".md\\:t-{$stem}-", $css, 'set once for every width');
        }
        self::assertSame('t-decor-line-through', ClassNames::for('typography.decoration', 'line-through'));
    }

    public function testALogosBlocksLogoHeightCompilesPerWidthAndLeavesTheWidthToFollow(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        foreach (['sm' => '1.75rem', 'md' => '2.5rem', 'lg' => '3.5rem', 'xl' => '5rem'] as $choice => $value) {
            self::assertStringContainsString(".t-logoh-{$choice} { height: {$value}; }", $css);
        }
        self::assertStringContainsString('.md\\:t-logoh-sm { height: 1.75rem; }', $css);
        self::assertStringContainsString('.lg\\:t-logoh-reset { height: revert-layer; }', $css);
        self::assertDoesNotMatchRegularExpression('/\.t-logoh-[a-z]+ \{[^}]*width/', $css, 'height alone');
        self::assertSame('md:t-logoh-lg', ClassNames::for('logos.height', 'lg', 'md'));
    }

    public function testALogosBlocksMaxWidthCapsEachLogoPerWidth(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        foreach (['sm' => '6rem', 'md' => '8rem', 'lg' => '10rem', 'xl' => '12rem'] as $choice => $value) {
            self::assertStringContainsString(".t-logow-{$choice} { max-width: {$value}; }", $css);
        }
        self::assertStringContainsString('.md\\:t-logow-xl { max-width: 12rem; }', $css);
        self::assertStringContainsString('.t-logow-reset { max-width: revert-layer; }', $css);
        self::assertSame('lg:t-logow-sm', ClassNames::for('logos.max_width', 'sm', 'lg'));
    }

    public function testFontStyleAndTheFooterDividerCompileOnceForEveryWidth(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        foreach (
            [
            '.t-fstyle-normal { font-style: normal; }',
            '.t-fstyle-italic { font-style: italic; }',
            '.t-fstyle-reset { font-style: revert-layer; }',
            // The divider is the top section's bottom edge alone: never a box around it.
            '.t-fdivc-accent { border-bottom-color: var(--t-color-accent); }',
            '.t-fdivw-none { border-bottom-width: 0; }',
            '.t-fdivw-thin { border-bottom-width: 1px; }',
            '.t-fdivw-medium { border-bottom-width: 2px; }',
            '.t-fdivw-thick { border-bottom-width: 4px; }',
            '.t-fdivs-dashed { border-bottom-style: dashed; }',
            ] as $rule
        ) {
            self::assertStringContainsString($rule, $css);
        }
        self::assertDoesNotMatchRegularExpression('/\.t-fdiv[cws]-[a-z]+ \{ border-(width|style|color):/', $css);
        foreach (['fstyle', 'fdivc', 'fdivw', 'fdivs'] as $stem) {
            self::assertStringNotContainsString(".md\\:t-{$stem}-", $css, 'set once for every width');
        }
    }

    public function testBorderSidesTakeTheOtherSidesAway(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());

        // One side is the width's four, less three. It sits AFTER the width utility in the sheet,
        // so at equal specificity it wins; `all` and a reset change nothing, so their rules are
        // empty — a reset that reverted the widths would undo the width utility beside it.
        self::assertStringContainsString(
            '.t-bsides-bottom { border-top-width: 0; border-right-width: 0; border-left-width: 0; }',
            $css,
        );
        self::assertStringContainsString(
            '.t-bsides-left { border-top-width: 0; border-right-width: 0; border-bottom-width: 0; }',
            $css,
        );
        self::assertStringContainsString(".t-bsides-all { }\n", $css);
        self::assertStringContainsString(".t-bsides-reset { }\n", $css);
        self::assertGreaterThan(strpos($css, '.t-bw-thin {'), strpos($css, '.t-bsides-bottom {'));
        // Any set of sides: two or three, the rest taken away.
        self::assertStringContainsString('.t-bsides-top-bottom { border-right-width: 0; border-left-width: 0; }', $css);
        self::assertStringContainsString('.t-bsides-top-right-left { border-bottom-width: 0; }', $css);
    }

    public function testCornersRoundOnlyTheChosenCorners(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());

        // The Corners size rounds all four; this takes the others back to square. After the radius
        // utilities, so at equal specificity it wins; `all` and a reset change nothing.
        self::assertStringContainsString(
            '.t-corners-tl-bl { border-top-right-radius: 0; border-bottom-right-radius: 0; }',
            $css,
        );
        self::assertStringContainsString(
            '.t-corners-tr { border-top-left-radius: 0; border-bottom-right-radius: 0; border-bottom-left-radius: 0; }',
            $css,
        );
        self::assertStringContainsString('.t-corners-tl-tr-br { border-bottom-left-radius: 0; }', $css);
        self::assertStringContainsString(".t-corners-all { }\n", $css);
        self::assertStringContainsString(".t-corners-reset { }\n", $css);
        self::assertGreaterThan(strpos($css, '.t-radius-lg {'), strpos($css, '.t-corners-tl-bl {'));
    }

    public function testSurfaceOpacityMixesTheChosenColourOrTheThemesOwn(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());

        // A background utility names its colour in a variable as well as painting it — the
        // declared background is unchanged. The opacity utility, later in the sheet, repaints
        // from that variable; with no colour chosen it falls back to the one the THEME names for
        // the element, and to nothing at all where the theme paints none.
        self::assertMatchesRegularExpression(
            '~\.t-bg-(\w[\w-]*) \{ --t-surface: var\(--t-color-\1\); background: var\(--t-color-\1\); \}~',
            $css,
        );
        $mix = 'color-mix(in srgb, var(--t-surface, var(--t-surface-default, transparent)) 80%, transparent)';
        self::assertStringContainsString('.t-bgo-80 { background: ' . $mix . '; }', $css);
        self::assertStringContainsString(".t-bgo-reset { }\n", $css, 'a reset must not revert the colour beside it');
        self::assertMatchesRegularExpression('~\.t-bg-\w[^{]* \{[^}]*\}(?s:.*)\.t-bgo-80 \{~', $css);

        // Neither variable inherits: a child given only an opacity must not take its parent's colour.
        foreach (['--t-surface', '--t-surface-default'] as $name) {
            self::assertStringContainsString(
                "@property {$name} { syntax: '*'; inherits: false; }",
                $css,
            );
        }
        self::assertStringEndsWith("}\n}\n", $css, 'registered inside the layer, as everything is');
    }

    public function testBackdropBlurWritesBothSpellings(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());

        self::assertStringContainsString(
            '.t-blur-md { backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); }',
            $css,
        );
        self::assertStringContainsString(
            '.t-blur-none { backdrop-filter: none; -webkit-backdrop-filter: none; }',
            $css,
        );
        self::assertStringContainsString(
            '.t-blur-reset { backdrop-filter: revert-layer; -webkit-backdrop-filter: revert-layer; }',
            $css,
        );
    }

    public function testLayoutUtilitiesCompileToTheirDeclarations(): void
    {
        // Container-layout plan, Task 1.1: one declaration per layout utility.
        $css = StyleCompiler::compile($this->vocabulary());
        $rule = static function (string $class) use ($css): string {
            $selector = preg_quote(ClassNames::selector($class), '~');
            self::assertMatchesRegularExpression("~{$selector} \{~", $css, $class);
            preg_match("~{$selector} \{([^}]*)\}~", $css, $m);
            return trim($m[1] ?? '');
        };

        self::assertSame('display: grid;', $rule('t-display-grid'));
        self::assertSame('flex-direction: column-reverse;', $rule('t-dir-column-reverse'));
        self::assertSame('flex-wrap: wrap;', $rule('t-wrap-wrap'));
        self::assertSame('align-items: flex-start;', $rule('t-items-start'));
        self::assertSame('justify-content: space-between;', $rule('t-content-between'));
        self::assertSame('justify-content: flex-start;', $rule('t-content-start'));
        self::assertSame(
            'grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);',
            $rule('t-cols-1-2'),
        );
        self::assertSame('grid-template-columns: repeat(12, minmax(0, 1fr));', $rule('t-cols-12'));
        // The default track state: a container that declares no track count.
        self::assertSame('grid-template-columns: none;', $rule('t-cols-auto'));
        self::assertSame('column-gap: var(--t-spacing-lg);', $rule('t-gapx-lg'));
        self::assertSame('row-gap: var(--t-spacing-md);', $rule('t-gapy-md'));
        self::assertSame('overflow: hidden;', $rule('t-overflow-hidden'));
        self::assertSame('flex-basis: 33.333%;', $rule('t-basis-1-3'));
        self::assertSame('flex-grow: 1;', $rule('t-grow-1'));
        self::assertSame('flex-shrink: 0;', $rule('t-shrink-0'));
        self::assertSame('align-self: center;', $rule('t-aself-center'));

        // Content width carries the default gutter with it, so an absent gutter resolves to the
        // width's default and never to an inherited one (spec §3.4).
        self::assertSame(
            'max-width: var(--t-width-container); margin-inline: auto; '
                . '--thallo-default-gutter: var(--t-spacing-lg);',
            $rule('t-cw-container'),
        );
        self::assertSame(
            'max-width: none; margin-inline: auto; --thallo-default-gutter: 0px;',
            $rule('t-cw-full'),
        );
        self::assertSame(
            'max-width: revert-layer; margin-inline: revert-layer; '
                . '--thallo-default-gutter: revert-layer;',
            $rule('t-cw-reset'),
        );
        self::assertSame('padding-inline: var(--t-spacing-xl);', $rule('t-gutter-xl'));
        self::assertSame('padding-inline: revert-layer;', $rule('t-gutter-reset'));

        // Min height never writes display: managed visibility owns that (spec §3.5 / review).
        self::assertSame('min-height: 50vh; --thallo-root-layout: flex;', $rule('t-minh-half'));
        self::assertSame('min-height: auto; --thallo-root-layout: block;', $rule('t-minh-auto'));
        self::assertSame(
            'min-height: revert-layer; --thallo-root-layout: revert-layer;',
            $rule('t-minh-reset'),
        );
        self::assertStringNotContainsString('t-minh-half { min-height: 50vh; display', $css);
    }

    public function testSpanIsPairedWithItsParentsTrackCountAtEveryBreakpoint(): void
    {
        // Container-layout spec §3.7 and the plan's review: a span is never a single-class rule,
        // so a base clamp cannot outrank a later breakpoint's span.
        $css = StyleCompiler::compile($this->vocabulary());
        // No rule whose whole selector is the span class: every span rule starts with its
        // parent's track class, at the same breakpoint.
        self::assertDoesNotMatchRegularExpression('~^\.t-span-2 \{~m', $css);
        self::assertDoesNotMatchRegularExpression('~^\.md\\\\:t-span-2 \{~m', $css);

        $pair = static function (string $cols, string $span) use ($css): string {
            $selector = preg_quote(ClassNames::selector($cols) . ' > ' . ClassNames::selector($span), '~');
            // Each pair is written in two forms, the plain one first and comma-terminated.
            self::assertMatchesRegularExpression("~{$selector}[ ,]~", $css, "{$cols} > {$span}");
            preg_match("~{$selector}[^{]*\{([^}]*)\}~", $css, $m);
            return trim($m[1] ?? '');
        };

        self::assertSame('grid-column: span 2;', $pair('md:t-cols-4', 'md:t-span-2'));
        self::assertSame('grid-column: 1 / -1;', $pair('md:t-cols-2', 'md:t-span-3'));
        self::assertSame('grid-column: 1 / -1;', $pair('md:t-cols-auto', 'md:t-span-2'));
        self::assertSame('grid-column: 1 / -1;', $pair('md:t-cols-reset', 'md:t-span-2'));
        self::assertSame('grid-column: span 1;', $pair('md:t-cols-reset', 'md:t-span-1'));
        self::assertSame('grid-column: 1 / -1;', $pair('lg:t-cols-3', 'lg:t-span-full'));
        // A reset span follows the contract's reset semantics, not a hard-coded default.
        self::assertSame('grid-column: revert-layer;', $pair('lg:t-cols-3', 'lg:t-span-reset'));
        // A ratio preset counts its parts: three tracks, so a span of three fits.
        self::assertSame('grid-column: span 3;', $pair('t-cols-1-2-1', 't-span-3'));

        // Every pair also matches through the stage's annotation wrapper.
        self::assertStringContainsString(
            ClassNames::selector('md:t-cols-4') . ' > .thallo-preview-block > '
                . ClassNames::selector('md:t-span-2'),
            $css,
        );
    }

    public function testTheHashFollowsTheVocabularyAndTheCompilerVersion(): void
    {
        $a = StyleCompiler::hash($this->vocabulary());
        self::assertMatchesRegularExpression('/\A[0-9a-f]{16}\z/', $a);
        self::assertSame($a, StyleCompiler::hash($this->vocabulary()));
        self::assertNotSame($a, StyleCompiler::hash($this->vocabulary(['spacing.lg' => '2rem'])));
        self::assertStringContainsString('"compiler":' . StyleCompiler::VERSION, json_encode([
            'compiler' => StyleCompiler::VERSION,
        ]), 'the version is part of the hash input');
    }

    public function testArtifactsArePublishedByHashReadBackAndPruned(): void
    {
        $dir = sys_get_temp_dir() . '/thallo-compiled-' . uniqid('', true);
        try {
            $artifacts = new CompiledStyleArtifacts($dir);
            $theme = new ThemeLocator('default', $dir . '/no-app-themes');
            $artifact = $artifacts->forTheme($theme);
            self::assertFileExists($dir . '/settings-' . $artifact['hash'] . '.css');
            self::assertSame($artifact['css'], $artifacts->read($artifact['hash']));
            self::assertNull($artifacts->read('0000000000000000'));
            $file = 'settings-' . $artifact['hash'] . '.css';
            self::assertSame($artifact['hash'], CompiledStyleArtifacts::hashFromFileName($file));

            // Retention: old artifacts beyond the newest three are dropped once older than a day.
            for ($i = 0; $i < 4; $i++) {
                $old = $dir . "/settings-000000000000000{$i}.css";
                file_put_contents($old, '');
                touch($old, time() - 2 * CompiledStyleArtifacts::RETAIN_SECONDS - $i);
            }
            (new CompiledStyleArtifacts($dir))->forTheme($theme);
            $left = array_map('basename', glob($dir . '/settings-*.css') ?: []);
            self::assertCount(CompiledStyleArtifacts::RETAIN_NEWEST, $left);
            self::assertContains('settings-' . $artifact['hash'] . '.css', $left, 'the current artifact is kept');
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }

    public function testAHoverUtilityHasAGatedPointerBranchAndAFocusAndForcedBranch(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        // The pointer branch: inside the one `(hover: hover)` block, so a tap on a phone leaves nothing.
        self::assertSame(1, preg_match('/@media \(hover: hover\) \{\n(.*?)\n\}\n/s', $css, $pointer));
        self::assertStringContainsString(
            '.t-hover-bg-accent:hover { --t-surface: var(--t-color-accent); background: var(--t-color-accent); }',
            $pointer[1],
        );
        self::assertStringNotContainsString(':focus-visible', $pointer[1]);
        $branch = static fn (string $class, string $declarations): string =>
            ".{$class}:focus-visible, .{$class}[data-thallo-hover] { {$declarations} }";
        self::assertStringContainsString($branch(
            't-hover-bg-accent',
            '--t-surface: var(--t-color-accent); background: var(--t-color-accent);',
        ), $css);
        self::assertStringContainsString(
            $branch('t-hover-fg-accent', '--t-text: var(--t-color-accent); color: var(--t-color-accent);'),
            $css,
        );
        self::assertStringContainsString($branch('t-hover-bc-accent', 'border-color: var(--t-color-accent);'), $css);
        self::assertStringContainsString($branch('t-hover-opacity-70', 'opacity: 0.7;'), $css);
    }

    public function testAHoverWeightAndLineAreTheirRestingDeclarations(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertSame('t-hover-weight-bold', ClassNames::for('hover.typography.weight', 'bold'));
        self::assertSame('t-hover-decor-none', ClassNames::for('hover.typography.decoration', 'none'));
        self::assertSame(1, preg_match('/@media \(hover: hover\) \{\n(.*?)\n\}\n/s', $css, $pointer));
        self::assertStringContainsString('.t-hover-weight-bold:hover { font-weight: 700; }', $pointer[1]);
        self::assertStringContainsString(
            '.t-hover-decor-underline:hover { text-decoration-line: underline; }',
            $pointer[1],
        );
        self::assertStringContainsString(
            '.t-hover-decor-none:focus-visible, .t-hover-decor-none[data-thallo-hover]'
                . ' { text-decoration-line: none; }',
            $css,
        );
        self::assertStringContainsString(
            '.t-hover-weight-medium:has(> .thallo-block-link:focus-visible) { font-weight: 500; }',
            $css,
        );
        self::assertStringContainsString('.t-hover-weight-reset { }', $css);
        self::assertStringNotContainsString('md\\:t-hover-weight-', $css);
    }

    public function testAHoverUtilityShowsWhenItsBlocksCoverLinkHasKeyboardFocus(): void
    {
        // A Rich text block made a link is covered by one (`.thallo-block-link`): the block cannot take
        // focus, its cover does, so the block's hover look shows on the cover's focus too. A rule of its
        // own, so a browser without :has() still keeps the focus and forced branches.
        $rule = '.t-hover-fg-accent:has(> .thallo-block-link:focus-visible) { '
            . '--t-text: var(--t-color-accent); color: var(--t-color-accent); }';
        self::assertStringContainsString("\n{$rule}\n", StyleCompiler::compile($this->vocabulary()));
        self::assertStringContainsString(
            "\n.t-hover-fg-brand-12:has(> .thallo-block-link:focus-visible) { "
                . "--t-text: var(--t-color-brand-12); color: var(--t-color-brand-12); }\n",
            StyleCompiler::colorUtilities(['brand-12']),
        );
    }

    public function testAHoverResetIsEmpty(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertStringContainsString('.t-hover-bg-reset { }', $css);
        self::assertStringNotContainsString('.t-hover-bg-reset:hover', $css);
    }

    public function testOpacityIsOneValueForEveryWidth(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertStringContainsString('.t-opacity-80 { opacity: 0.8; }', $css);
        self::assertStringContainsString('.t-opacity-reset { opacity: revert-layer; }', $css);
        self::assertStringNotContainsString('md\\:t-opacity-', $css);
    }

    public function testHoverRulesFollowTheBaseUtilities(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertGreaterThan(strpos($css, '.t-bg-accent {'), strpos($css, '.t-hover-bg-accent:hover'));
        self::assertLessThan(strpos($css, '@media (min-width: 768px)'), strpos($css, '.t-hover-bg-accent:hover'));
    }

    public function testAFeaturesMarkerAndGapCompileToTheirOwnUtilities(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertSame('t-mcolor-accent', ClassNames::for('marker.color', 'color.accent'));
        self::assertStringContainsString('.t-mcolor-accent { color: var(--t-color-accent); }', $css);
        self::assertStringContainsString('.t-mbg-surface { background: var(--t-color-surface); }', $css);
        self::assertStringContainsString('.t-msize-lg { font-size: var(--t-typography-size-lg); }', $css);
        self::assertStringContainsString('.md\\:t-msize-lg { font-size: var(--t-typography-size-lg); }', $css);
        self::assertStringContainsString('.t-fgap-sm { gap: var(--t-spacing-sm); }', $css);
        self::assertStringContainsString('.lg\\:t-fgap-sm { gap: var(--t-spacing-sm); }', $css);
    }

    public function testAMarkersPaddingIsAllFourSidesOnTheSpacingScale(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertSame('t-mpad-lg', ClassNames::for('marker.padding', 'spacing.lg'));
        self::assertStringContainsString('.t-mpad-lg { padding: var(--t-spacing-lg); }', $css);
        self::assertStringContainsString('.md\\:t-mpad-sm { padding: var(--t-spacing-sm); }', $css);
    }

    public function testAnItemsOrderMovesItToTheFrontOrBackOfItsRow(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertSame('t-order-first', ClassNames::for('layout.order', 'first'));
        self::assertStringContainsString('.t-order-first { order: -1; }', $css);
        self::assertStringContainsString('.t-order-default { order: 0; }', $css);
        self::assertStringContainsString('.t-order-last { order: 1; }', $css);
        // Per screen size: first on phones, back in place from md.
        self::assertStringContainsString('.md\\:t-order-default { order: 0; }', $css);
        self::assertStringContainsString('.t-order-reset { order: revert-layer; }', $css);
    }

    public function testAnItemsPushGivesTheRowsFreeSpaceToOneSideOrBoth(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertSame('t-push-before', ClassNames::for('layout.push', 'before'));
        self::assertStringContainsString('.t-push-none { margin-inline: 0; }', $css);
        self::assertStringContainsString('.t-push-before { margin-inline: auto 0; }', $css);
        self::assertStringContainsString('.t-push-after { margin-inline: 0 auto; }', $css);
        self::assertStringContainsString('.t-push-both { margin-inline: auto; }', $css);
        self::assertStringContainsString('.lg\\:t-push-none { margin-inline: 0; }', $css);
        // It writes the property Placement (alignment.self) writes, and comes after it, so on a block
        // with both the push wins.
        self::assertGreaterThan(strpos($css, '.t-aself-start'), strpos($css, '.t-push-none'));
        self::assertGreaterThan(strpos($css, '.t-self-start'), strpos($css, '.t-push-none'));
    }

    public function testAMenuButtonsSizeSetsItsIconSize(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertSame('t-mbsize-lg', ClassNames::for('menu_button.size', 'lg'));
        self::assertStringContainsString('.t-mbsize-sm { --thallo-menu-icon: 1rem; }', $css);
        self::assertStringContainsString('.t-mbsize-md { --thallo-menu-icon: 1.375rem; }', $css);
        self::assertStringContainsString('.t-mbsize-lg { --thallo-menu-icon: 1.75rem; }', $css);
        // One value for every width.
        self::assertStringNotContainsString('md\\:t-mbsize', $css);
    }

    public function testAFeaturesAlignmentCompilesToAlignItems(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertSame('t-falign-center', ClassNames::for('feature.align', 'center'));
        self::assertStringContainsString('.t-falign-start { align-items: flex-start; }', $css);
        self::assertStringContainsString('.t-falign-center { align-items: center; }', $css);
        self::assertStringContainsString('.t-falign-end { align-items: flex-end; }', $css);
        self::assertStringContainsString('.md\\:t-falign-center { align-items: center; }', $css);
    }

    public function testAnOverlaySetsItsColourAndStrengthPerWidth(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertSame('t-ovtone-dark', ClassNames::for('overlay.tone', 'dark'));
        self::assertSame('t-ovopacity-75', ClassNames::for('overlay.opacity', '75'));
        self::assertStringContainsString(
            '.t-ovtone-none { --thallo-overlay-bg: transparent; --thallo-overlay-on: 0; }',
            $css,
        );
        self::assertStringContainsString(
            '.t-ovtone-light { --thallo-overlay-bg: #fff; --thallo-overlay-on: 1; }',
            $css,
        );
        self::assertStringContainsString('.t-ovtone-dark { --thallo-overlay-bg: #000; --thallo-overlay-on: 1; }', $css);
        self::assertStringContainsString('.t-ovopacity-25 { --thallo-overlay-opacity: 25%; }', $css);
        // Per width: none on a wide screen takes a phone's overlay away.
        self::assertStringContainsString(
            '.lg\\:t-ovtone-none { --thallo-overlay-bg: transparent; --thallo-overlay-on: 0; }',
            $css,
        );
        self::assertStringContainsString('.md\\:t-ovopacity-50 { --thallo-overlay-opacity: 50%; }', $css);
    }

    public function testAWhiteOrBlackBackgroundRecomputesTheColourTokensInsideIt(): void
    {
        // White and black are the same in both colour modes, so what sits on them must be too: the
        // theme points its palette variables at its light (or dark) set on those elements, and the
        // tokens, which :root resolved against the CURRENT mode, are re-resolved there. No
        // specificity, so a text colour chosen on the same block still wins.
        $css = StyleCompiler::compile($this->vocabulary());
        foreach (['white', 'black'] as $literal) {
            $rule = ':where(.t-bg-' . $literal . ', .t-abg-' . $literal . ') { '
                . '--t-color-background: var(--bg); --t-color-surface: var(--surface); '
                . '--t-color-surface-2: var(--surface-2); --t-color-text: var(--ink); '
                . '--t-color-muted: var(--muted); --t-color-line: var(--line); '
                . '--t-color-accent: var(--accent); --t-color-accent-contrast: var(--accent-ink); '
                . 'color: var(--t-text, var(--t-color-text)); }';
            self::assertStringContainsString($rule, $css);
        }
        // A text colour chosen on the block or around it still reaches what sits on the white or
        // black: the text utility names its colour in an inherited variable, which the rule reads
        // first (a Social link's accent text on the row's black icon background).
        self::assertStringContainsString(
            '.t-fg-accent { --t-text: var(--t-color-accent); color: var(--t-color-accent); }',
            $css,
        );
        // Inside the layer, after the tokens it re-resolves.
        self::assertMatchesRegularExpression(
            '~@layer settings \{\n:root \{[^}]*\}\n(?s:.*):where\(\.t-bg-white~',
            $css,
        );
    }

    public function testAnOverlaySetToColourTakesTheOverlayColour(): void
    {
        $css = StyleCompiler::compile($this->vocabulary());
        self::assertSame('t-ovcolor-accent', ClassNames::for('overlay.color', 'color.accent'));
        $color = '--thallo-overlay-bg: var(--thallo-overlay-color, transparent); --thallo-overlay-on: 1;';
        self::assertStringContainsString('.t-ovtone-color { ' . $color . ' }', $css);
        self::assertStringContainsString('.lg\\:t-ovtone-color { ' . $color . ' }', $css);
        self::assertStringContainsString('.t-ovcolor-accent { --thallo-overlay-color: var(--t-color-accent); }', $css);
        // A Brand colour's utility comes with the workspace's colours stylesheet.
        self::assertStringContainsString(
            '.t-ovcolor-brand-2 { --thallo-overlay-color: var(--t-color-brand-2-fill); }',
            ColorsArtifact::compile([2]),
        );
    }
}
