<?php

declare(strict_types=1);

namespace Thallo\Render\Style;

use Thallo\Contracts\Style\FontStacks;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Contracts\Style\ValueKind;
use Thallo\Contracts\Style\Vocabulary;

/**
 * Compiles a theme's vocabulary into the compiled style artifact (visual builder spec §2.4):
 * `@layer settings` holding the `--t-*` custom properties, one utility per managed property,
 * value and breakpoint, and one `revert-layer` utility per property and breakpoint, emitted
 * base, then md, then lg. Deterministic: a pure function of the vocabulary, the vocabulary
 * schema version and this class's VERSION, which together are the artifact's hash.
 */
final class StyleCompiler
{
    // 2: colors.surface compiles to the background shorthand (a theme gradient yields to it).
    // 4: layout.display compiles flex and grid only (container-layout spec §11.1).
    // 7: a background utility names its colour (--t-surface) for the opacity utility to mix.
    // 8: typography.line_height.
    // 9: motion — entrances, and the one shared rule that animates them.
    // 10: a hero's aside — aside.padding and aside.surface.
    // 11: the aside's padding is a side each.
    // 12: layout.columns `theme` — the theme's own tracks, for a target that declares them.
    // 13: typography.family's reset (t-font-reset: family and synthesis back to the context's).
    // 14: the built-in typefaces, Theme from the theme's declared face, and t-font-inherit.
    // 15: color.black, a literal #000000 like white — its token and its colour utilities.
    // 16: typography.letter_spacing, typography.transform and typography.decoration.
    // 17: logos.height.
    // 18: logos.max_width.
    // 19: typography.style, and the footer divider (footer.divider_color, _width, _style).
    // 20: opacity, and the hover state (hover.colors.*, hover.opacity).
    // 21: a Feature's marker colour, background and size, and feature.gap.
    // 22: typography.line_height `relaxed` 1.65 → 1.75 (1.65 is the theme's body line height).
    // 23: feature.align.
    // 24: the six site-controlled brand colour tokens (custom palette spec §3.1).
    // 25: brand colours leave the per-theme artifact for each workspace's colours stylesheet (custom
    //     palette spec §3.4).
    // 26: a hover utility also shows on the keyboard focus of its block's cover link (`.thallo-block-link`).
    // 27: border.sides takes any set of sides; corners, which corners the Corners size rounds.
    // 28: hover.typography.weight and hover.typography.decoration.
    // 29: marker.padding.
    // 30: layout.order, layout.push and menu_button.size.
    // 31: overlay.tone and overlay.opacity.
    // 32: overlay.tone `color` and overlay.color.
    // 33: a white or black background re-resolves the colour tokens inside it (fixedSurfaceRules());
    //     a text colour also names itself in --t-text.
    // 34: a brand colour painted as a background reads its `-fill` variable (the colour as entered).
    // 35: custom lengths — one `custom` class per literal path and breakpoint, reading its own
    //     registered, non-inheriting `--t-custom-*` variable (custom style values spec §3).
    // 36: custom type values — font size, line height, letter spacing and marker size, each
    //     variable registered for what it holds (customRegistration()).
    // 37: gradient backgrounds — Fade to (`t-gto-*`, `--t-gradient-to`) and one drawing rule per
    //     direction (`t-gdir-*`), reading the registered opacity, stop and angle variables; the
    //     brand colours stylesheet repeats the drawing rules (gradientRules()).
    // 38: the overlay fade — overlay.fade, overlay.direction and overlay.fade_end; gradient Up.
    // 39: overlay opacities are percentages, and a custom one reads `--t-custom-ovopacity*`.
    // 40: overlay From / Fade to — overlay.to, .to_opacity, .fade_start; the tone's on switch; a
    //     fade's stops carry both ends' colour and opacity.
    // 41: Ken Burns moves the <img> in a frame's <picture>, not the <picture>, which has no box.
    public const VERSION = 41;

    /** The colour properties that paint a background: a brand colour keeps its entered value there. */
    private const BACKGROUND_PATHS = [
        'colors.surface', 'aside.surface', 'marker.background', 'overlay.color', 'overlay.to', 'gradient.to',
    ];

    /** A gradient direction's angle; `radial` draws a circle, `custom` reads its own variable. */
    private const GRADIENT_ANGLES = ['up' => '0deg', 'down' => '180deg', 'across' => '90deg', 'diagonal' => '135deg'];

    /** The built-in typefaces' synthesis: the browser's default (an uploaded family's is `style`). */
    private const BUILT_IN_SYNTHESIS = 'weight style';

    /** Where an entrance STARTS from; `none` starts nowhere. */
    private const ENTRANCES = [
        'fade' => 'none',
        'fade-up' => 'translateY(1.5rem)',
        'fade-down' => 'translateY(-1.5rem)',
        'slide-left' => 'translateX(2rem)',
        'slide-right' => 'translateX(-2rem)',
        'zoom-in' => 'scale(0.92)',
    ];
    private const MOTION_TIMES = [
        'motion.duration' => ['--t-enter-duration', ['fast' => 300, 'normal' => 600, 'slow' => 1000]],
        'motion.delay' => ['--t-enter-delay', ['none' => 0, 'short' => 150, 'medium' => 300, 'long' => 600]],
    ];
    /** The step between one child's entrance and the next, in ms. */
    private const STAGGER_STEPS = ['short' => 80, 'medium' => 150, 'long' => 250];
    /** Ken Burns: where the picture's drift starts and ends. */
    private const KEN_BURNS = [
        'zoom-in' => ['scale(1)', 'scale(1.15)'],
        'zoom-out' => ['scale(1.15)', 'scale(1)'],
        'pan-left' => ['scale(1.12) translateX(3%)', 'scale(1.12) translateX(-3%)'],
        'pan-right' => ['scale(1.12) translateX(-3%)', 'scale(1.12) translateX(3%)'],
    ];
    /** Past this child the stagger stops growing: a long list must not wait for seconds. */
    private const STAGGER_CAP = 12;

    /** `backdrop.blur` radii. */
    private const BLUR = ['none' => 'none', 'sm' => 'blur(4px)', 'md' => 'blur(12px)', 'lg' => 'blur(24px)'];

    /**
     * Modifiers: properties that adjust what ANOTHER property declares — the border's sides, the
     * surface's opacity, the corners a radius rounds. Theirs is the later rule, so they win over the
     * utility they modify; and
     * their reset rule is EMPTY, because reverting the declarations they share would undo that
     * utility too. Absent, reset, or `all`: the modified property stands as it is — but every
     * class the emitter can write has a rule, so the empty ones are written.
     */
    private const MODIFIERS = ['border.sides', 'corners', 'colors.surface_opacity'];

    /** A corner's name in `corners` → its border-radius longhand. */
    private const CORNER_PROPERTY = [
        'tl' => 'border-top-left-radius',
        'tr' => 'border-top-right-radius',
        'br' => 'border-bottom-right-radius',
        'bl' => 'border-bottom-left-radius',
    ];

    /**
     * Properties whose utilities carry NO declaration for some or all values, and whose reset is
     * likewise empty: an entrance of `none`, the repeat (read by the page's script, not by CSS),
     * and the stagger (written on the CHILDREN by motionRules(), not on the element itself).
     */
    private const EMPTY_RESET = ['motion.entrance', 'motion.repeat', 'motion.stagger'];

    private const MEDIA = ['md' => 768, 'lg' => 1024];

    private const CHOICE_DECLARATIONS = [
        'alignment.text' => ['text-align' => ['start' => 'start', 'center' => 'center', 'end' => 'end']],
        'alignment.content' => [
            'justify-content' => [
                'start' => 'flex-start', 'center' => 'center', 'end' => 'flex-end',
                // Distribution keywords (container-layout spec §3.2): a container's inner area
                // spreads its children with the same property.
                'between' => 'space-between', 'around' => 'space-around', 'evenly' => 'space-evenly',
            ],
        ],
        'alignment.self' => ['margin-inline' => ['start' => '0 auto', 'center' => 'auto', 'end' => 'auto 0']],
        'typography.weight' => [
            'font-weight' => ['regular' => '400', 'medium' => '500', 'semibold' => '600', 'bold' => '700'],
        ],
        'visibility' => ['display' => ['visible' => 'revert-layer', 'hidden' => 'none']],
        // Unitless: a line's height follows its text's size — the Size setting beside it. None is the
        // default theme's body line height (1.65): Relaxed was, and changed nothing on body text.
        'typography.line_height' => ['line-height' => [
            'tight' => '1.1', 'snug' => '1.25', 'normal' => '1.5', 'relaxed' => '1.75', 'loose' => '1.9',
        ]],
        'typography.letter_spacing' => ['letter-spacing' => [
            'tight' => '-0.025em', 'normal' => 'normal', 'wide' => '0.05em', 'wider' => '0.1em',
        ]],
        'typography.transform' => ['text-transform' => [
            'none' => 'none', 'uppercase' => 'uppercase', 'lowercase' => 'lowercase', 'capitalize' => 'capitalize',
        ]],
        // The longhand only: `text-decoration` would also reset the theme's decoration colour,
        // thickness and style. `none` takes away a line the element itself is given; one drawn by an
        // ancestor still shows (CSS decoration propagates to descendants).
        'typography.decoration' => ['text-decoration-line' => [
            'none' => 'none', 'underline' => 'underline', 'line-through' => 'line-through',
        ]],
        // Height alone: the width follows each logo's own proportions. `md` is the theme's 2.5rem.
        'logos.height' => ['height' => ['sm' => '1.75rem', 'md' => '2.5rem', 'lg' => '3.5rem', 'xl' => '5rem']],
        // A cap, not a width: a logo narrower than it is untouched, a wider one scales down whole
        // inside its box (the theme draws logos with `object-fit: contain`). Unset, nothing caps it.
        'logos.max_width' => ['max-width' => ['sm' => '6rem', 'md' => '8rem', 'lg' => '10rem', 'xl' => '12rem']],
        'typography.style' => ['font-style' => ['normal' => 'normal', 'italic' => 'italic']],
        // The whole element — text and icon included — unlike the backdrop's surface opacity.
        'opacity' => ['opacity' => [
            '100' => '1', '90' => '0.9', '80' => '0.8', '70' => '0.7', '60' => '0.6', '50' => '0.5',
        ]],
        // The divider is the top section's bottom edge alone, never a box around the section.
        'footer.divider_width' => ['border-bottom-width' => [
            'none' => '0', 'thin' => '1px', 'medium' => '2px', 'thick' => '4px',
        ]],
        'footer.divider_style' => ['border-bottom-style' => [
            'solid' => 'solid', 'dashed' => 'dashed', 'dotted' => 'dotted',
        ]],
        'border.width' => ['border-width' => ['none' => '0', 'thin' => '1px', 'thick' => '2px']],
        'border.style' => ['border-style' => ['solid' => 'solid', 'dashed' => 'dashed']],
        // Layout (container-layout spec §3.2). `layout.columns`, `layout.min_height`,
        // `layout.content_width` and `layout.span` are compiled by hand below: their declarations
        // are not one property = one value.
        'layout.display' => ['display' => ['flex' => 'flex', 'grid' => 'grid']],
        'layout.direction' => ['flex-direction' => [
            'row' => 'row', 'column' => 'column', 'row-reverse' => 'row-reverse',
            'column-reverse' => 'column-reverse',
        ]],
        'layout.wrap' => ['flex-wrap' => ['nowrap' => 'nowrap', 'wrap' => 'wrap']],
        'layout.align_items' => ['align-items' => [
            'start' => 'flex-start', 'center' => 'center', 'end' => 'flex-end',
            'stretch' => 'stretch', 'baseline' => 'baseline',
        ]],
        'layout.overflow' => ['overflow' => [
            'visible' => 'visible', 'hidden' => 'hidden', 'auto' => 'auto',
        ]],
        'layout.basis' => ['flex-basis' => [
            'auto' => 'auto', '1/4' => '25%', '1/3' => '33.333%', '1/2' => '50%',
            '2/3' => '66.667%', '3/4' => '75%', 'full' => '100%',
        ]],
        'layout.grow' => ['flex-grow' => ['0' => '0', '1' => '1']],
        'layout.shrink' => ['flex-shrink' => ['0' => '0', '1' => '1']],
        'layout.align_self' => ['align-self' => [
            'start' => 'flex-start', 'center' => 'center', 'end' => 'flex-end', 'stretch' => 'stretch',
        ]],
        // Where a Feature's marker sits against its text, on the block's own flex row or column.
        'feature.align' => ['align-items' => [
            'start' => 'flex-start', 'center' => 'center', 'end' => 'flex-end',
        ]],
        // An item moved to the front or the back of its row; Default puts it back in place.
        'layout.order' => ['order' => ['first' => '-1', 'default' => '0', 'last' => '1']],
        // Which side of an item the row's free space goes to. It writes the property Placement
        // (alignment.self) writes and is emitted after it, so on a block with both the push wins; None
        // takes the theme's own push away.
        'layout.push' => ['margin-inline' => [
            'none' => '0', 'before' => 'auto 0', 'after' => '0 auto', 'both' => 'auto',
        ]],
        // A Navigation block's menu button: its icon's size, read by the theme's glyph.
        'menu_button.size' => ['--thallo-menu-icon' => ['sm' => '1rem', 'md' => '1.375rem', 'lg' => '1.75rem']],
        // A Container's overlay, read by the theme's overlay layer. Set on the root, where the block's
        // own Overlay field sets them in the theme layer, so a width's value here wins over it.
        // The tone is also the overlay's switch (overlay control spec, Part 2): the theme's layer
        // multiplies its opacity by --thallo-overlay-on, so None takes a fade away with the colour.
        'overlay.tone' => [
            '--thallo-overlay-bg' => [
                'none' => 'transparent', 'light' => '#fff', 'dark' => '#000',
                'color' => 'var(--thallo-overlay-color, transparent)',
            ],
            '--thallo-overlay-on' => ['none' => '0', 'light' => '1', 'dark' => '1', 'color' => '1'],
        ],
        // Percentages (overlay control spec, Part 1): `opacity` takes them, and so does color-mix(),
        // which a fade's stops will need; a custom opacity is a percentage too.
        'overlay.opacity' => ['--thallo-overlay-opacity' => ['25' => '25%', '50' => '50%', '75' => '75%']],
        // The overlay's fade (overlay fade spec): Linear draws the overlay's colour at the start,
        // clear at the end, along the angle; None takes a narrower width's fade away. The angle and
        // the end are their own variables, so a width can change one and keep the other.
        // Part 2: each end carries its own colour and opacity in its stop (From at the overlay's
        // opacity from Fade starts at; Fade to at its own at Fade ends at), so the layer itself
        // draws at full strength (--thallo-overlay-layer) while it fades.
        'overlay.fade' => [
            '--thallo-overlay-fade' => [
                'none' => 'initial',
                'linear' => 'linear-gradient(var(--thallo-overlay-angle, 180deg), '
                    . 'color-mix(in srgb, var(--thallo-overlay-bg, transparent) '
                    . 'var(--thallo-overlay-opacity, 50%), transparent) var(--thallo-overlay-start, 0%), '
                    . 'color-mix(in srgb, var(--thallo-overlay-to, transparent) '
                    . 'var(--thallo-overlay-to-opacity, 100%), transparent) var(--thallo-overlay-end, 100%))',
            ],
            '--thallo-overlay-layer' => ['none' => 'initial', 'linear' => '100%'],
        ],
        'overlay.direction' => ['--thallo-overlay-angle' => [
            'up' => '0deg', 'down' => '180deg', 'across' => '90deg', 'diagonal' => '135deg',
        ]],
        'overlay.fade_end' => ['--thallo-overlay-end' => ['50' => '50%', '75' => '75%', '100' => '100%']],
        'overlay.to_opacity' => ['--thallo-overlay-to-opacity' => [
            '25' => '25%', '50' => '50%', '75' => '75%', '100' => '100%',
        ]],
        'overlay.fade_start' => ['--thallo-overlay-start' => ['0' => '0%', '25' => '25%', '50' => '50%']],
    ];

    /** Track presets: the class value => its `grid-template-columns` and its track count. */
    private const TRACKS = [
        '1' => 1, '2' => 2, '3' => 3, '4' => 4, '6' => 6, '12' => 12,
        '1-2' => 2, '2-1' => 2, '1-3' => 2, '3-1' => 2, '1-2-1' => 3, '1-1-2' => 3, '2-1-1' => 3,
    ];

    /** token properties: the CSS property that reads the token variable */
    private const TOKEN_PROPERTY = [
        'spacing.padding.top' => 'padding-top',
        'spacing.padding.right' => 'padding-right',
        'spacing.padding.bottom' => 'padding-bottom',
        'spacing.padding.left' => 'padding-left',
        'spacing.margin.top' => 'margin-top',
        'spacing.margin.bottom' => 'margin-bottom',
        'typography.size' => 'font-size',
        'shadow' => 'box-shadow',
        'radius' => 'border-radius',
        // The marker's own corners and shadow: the same declarations under their own class names,
        // since they land on the marker while `radius` and `shadow` land on the card.
        'marker.shadow' => 'box-shadow',
        'marker.radius' => 'border-radius',
        // Its colour (the icon's, or the number's), its fill, and its size (the icon is 1em).
        'marker.color' => 'color',
        'marker.background' => 'background',
        'marker.size' => 'font-size',
        // The room inside it, all four sides of the chip or badge.
        'marker.padding' => 'padding',
        // The space between a Feature's marker and its text, beside or above it.
        'feature.gap' => 'gap',
        // A tab strip's corners, likewise: the bar's and the tab's, beside the panels area's.
        'tabs.bar_radius' => 'border-radius',
        'tabs.tab_radius' => 'border-radius',
        // A hero's aside: its padding and its fill, beside the band's own.
        'aside.padding.top' => 'padding-top',
        'aside.padding.right' => 'padding-right',
        'aside.padding.bottom' => 'padding-bottom',
        'aside.padding.left' => 'padding-left',
        'aside.surface' => 'background',
        // The shorthand: the surface colour owns the whole background, so a theme's gradient
        // (a background-image) yields to a managed colour exactly like a flat theme fill does.
        'colors.surface' => 'background',
        // Fade to only names its colour: the direction's drawing rule paints it (gradientRules()).
        'gradient.to' => '--t-gradient-to',
        'colors.text' => 'color',
        'colors.border' => 'border-color',
        'footer.divider_color' => 'border-bottom-color',
        // The colour a Container's overlay set to Colour takes (overlay.tone reads it).
        'overlay.color' => '--thallo-overlay-color',
        // The colour a fade reaches (overlay control spec, Part 2); Clear is color.transparent.
        'overlay.to' => '--thallo-overlay-to',
        'layout.gap.column' => 'column-gap',
        'layout.gap.row' => 'row-gap',
        'layout.gutter' => 'padding-inline',
    ];

    public static function hash(ThemeVocabulary $vocabulary): string
    {
        return substr(hash('sha256', json_encode([
            'vocabulary' => $vocabulary->values(),
            // Theme's typeface is compiled from the declared face, so a new face is a new artifact.
            'face' => $vocabulary->themeFaceStack(),
            'schema' => Vocabulary::VERSION,
            'settings' => StyleSchema::VERSION,
            'compiler' => self::VERSION,
        ])), 0, 16);
    }

    public static function compile(ThemeVocabulary $vocabulary): string
    {
        $out = "@layer settings {\n";
        $out .= ":root {\n";
        foreach ($vocabulary->values() as $token => $value) {
            $out .= '  ' . self::variable($token) . ': ' . $value . ";\n";
        }
        $out .= "}\n";
        // The surface variables do not inherit: a child given only an opacity must not mix its
        // PARENT's colour.
        foreach (['--t-surface', '--t-surface-default', '--t-gradient-to'] as $name) {
            $out .= "@property {$name} { syntax: '*'; inherits: false; }\n";
        }
        // A custom value applies only on the element that sets it, never to a nested block that
        // uses the same class (custom style values spec §3.2).
        foreach (StyleSchema::LITERAL_PATHS as $path) {
            $breakpoints = StyleSchema::property($path)?->responsive ? StyleSchema::BREAKPOINTS : ['base'];
            foreach ($breakpoints as $bp) {
                $out .= '@property ' . self::customVariable($path, $bp)
                    . ' { ' . self::customRegistration($path) . " }\n";
            }
        }
        $out .= self::fixedSurfaceRules($vocabulary) . self::rules('base') . self::fontRules($vocabulary);
        foreach (self::MEDIA as $bp => $min) {
            $out .= "@media (min-width: {$min}px) {\n" . self::rules($bp) . "}\n";
        }
        return $out . "}\n";
    }

    /**
     * White and black look the same in both colour modes, so what sits on them must as well. The
     * theme points its palette variables at its light set on a white background and its dark set on
     * a black one (THEMING.md, "Fixed backgrounds"); the colour tokens, which :root resolved
     * against the current mode, are re-resolved on those elements so everything inside follows.
     * Only tokens that name a variable can change; a literal is the same everywhere. `:where()`
     * keeps the rule at no specificity, so a text colour chosen on the same block wins, and one
     * chosen on a block around it is read from `--t-text`, which the text utility sets.
     */
    private static function fixedSurfaceRules(ThemeVocabulary $vocabulary): string
    {
        $tokens = '';
        foreach ($vocabulary->values() as $token => $value) {
            if (str_starts_with($token, 'color.') && str_contains($value, 'var(')) {
                $tokens .= self::variable($token) . ': ' . $value . '; ';
            }
        }
        $out = '';
        foreach (['white', 'black'] as $literal) {
            $selectors = [];
            foreach (['colors.surface', 'aside.surface'] as $path) {
                $selectors[] = ClassNames::selector(ClassNames::for($path, $literal));
            }
            $out .= ':where(' . implode(', ', $selectors) . ') { ' . $tokens
                . "color: var(--t-text, var(--t-color-text)); }\n";
        }
        return $out;
    }

    /**
     * The typeface utilities (block typeface spec §3.3), one value for every width: each built-in
     * sets its named stack and the browser's synthesis; `theme` the theme's declared face (or the
     * system stack); `inherit` — a removed or unknown family — takes both from the parent; `reset`
     * returns the target to its contextual default. Every resolved family sets synthesis, because
     * `font-synthesis` inherits.
     */
    private static function fontRules(ThemeVocabulary $vocabulary): string
    {
        $out = '';
        $stacks = [];
        foreach (['serif', 'humanist', 'geometric', 'slab', 'mono', 'system'] as $id) {
            $stacks[$id] = (string) FontStacks::named($id);
        }
        $stacks['theme'] = $vocabulary->themeFaceStack();
        foreach ($stacks as $id => $stack) {
            $out .= ClassNames::selector(ClassNames::forFont($id))
                . ' { font-family: ' . $stack . '; font-synthesis: ' . self::BUILT_IN_SYNTHESIS . "; }\n";
        }
        $out .= ClassNames::selector(ClassNames::forFont('inherit'))
            . " { font-family: inherit; font-synthesis: inherit; }\n";
        return $out . ClassNames::selector(ClassNames::reset('typography.family'))
            . " { font-family: revert-layer; font-synthesis: revert-layer; }\n";
    }

    /** `spacing.lg` → `--t-spacing-lg` */
    /**
     * The variable a property reads its value from: a brand colour painted as a background reads
     * the colour as entered (`-fill`), the same in every mode, while text, borders and icons read
     * the mode's text value, lightened in dark mode (custom palette spec §2.3).
     */
    private static function colourVariable(string $path, string $value): string
    {
        $variable = self::variable($value);
        $brand = preg_match('/\Acolor\.brand-[1-9][0-9]*\z/', $value) === 1;
        return $brand && in_array($path, self::BACKGROUND_PATHS, true) ? $variable . '-fill' : $variable;
    }

    /** A custom length's variable for a path at a breakpoint: `--t-custom-minh`, `--t-custom-minh-md`. */
    public static function customVariable(string $path, string $breakpoint): string
    {
        $stem = ClassNames::STEMS[$path] ?? throw new \InvalidArgumentException("unknown managed property {$path}");
        return '--t-custom-' . $stem . ($breakpoint === 'base' ? '' : '-' . $breakpoint);
    }

    /**
     * A custom variable's registration (custom type values design, "Variable registration per
     * path"), never inheriting. A line height may be a bare number, which must stay a number so a
     * descendant with another font size scales from it. A size is left unparsed: registered as a
     * length, `2em` read by `font-size` on the same element is a dependency cycle and the variable
     * would be invalid; unparsed, it reaches `font-size` as written and resolves against the parent.
     * The settings validator, not the syntax, keeps the value to its units. The initial values are
     * backstops only: the renderer never writes a `custom` class without its variable.
     */
    private static function customRegistration(string $path): string
    {
        return match ($path) {
            // A gradient's values (gradient backgrounds spec): the defaults the drawing rule falls
            // back to when a block sets Fade to and leaves these — the colours whole, the blend the
            // whole height, downward.
            'gradient.from_opacity', 'gradient.to_opacity', 'gradient.to_stop'
                => "syntax: '<percentage>'; inherits: false; initial-value: 100%;",
            'gradient.from_stop' => "syntax: '<percentage>'; inherits: false; initial-value: 0%;",
            'gradient.direction', 'overlay.direction' => "syntax: '<angle>'; inherits: false; initial-value: 180deg;",
            'overlay.fade_end' => "syntax: '<percentage>'; inherits: false; initial-value: 100%;",
            'overlay.opacity' => "syntax: '<percentage>'; inherits: false; initial-value: 50%;",
            'overlay.to_opacity' => "syntax: '<percentage>'; inherits: false; initial-value: 100%;",
            'overlay.fade_start' => "syntax: '<percentage>'; inherits: false; initial-value: 0%;",
            'typography.line_height' => "syntax: '<number> | <length>'; inherits: false; initial-value: 0;",
            'typography.size', 'marker.size' => "syntax: '*'; inherits: false;",
            default => "syntax: '<length-percentage>'; inherits: false; initial-value: 0px;",
        };
    }

    /**
     * What a `custom` class declares: the property's own rule with the token's or the preset's length
     * replaced by the custom variable, every other declaration of that rule kept.
     */
    private static function customDeclarations(string $path, string $length): string
    {
        return match ($path) {
            'width' => "max-width: {$length}; width: 100%;",
            'layout.content_width' => "max-width: {$length}; margin-inline: auto; --thallo-default-gutter: var("
                . self::variable('spacing.lg') . ');',
            'layout.min_height' => "min-height: {$length}; --thallo-root-layout: flex;",
            // Preset choices, not tokens: their one property, with the custom value.
            'typography.line_height' => "line-height: {$length};",
            'typography.letter_spacing' => "letter-spacing: {$length};",
            // The overlay fade's variables, read by the fade the theme's overlay layer draws.
            'overlay.direction' => "--thallo-overlay-angle: {$length};",
            'overlay.fade_end' => "--thallo-overlay-end: {$length};",
            'overlay.opacity' => "--thallo-overlay-opacity: {$length};",
            'overlay.to_opacity' => "--thallo-overlay-to-opacity: {$length};",
            'overlay.fade_start' => "--thallo-overlay-start: {$length};",
            default => self::TOKEN_PROPERTY[$path] . ": {$length};",
        };
    }

    public static function variable(string $token): string
    {
        return '--t-' . str_replace('.', '-', $token);
    }

    /**
     * The colour utilities for some colour names (custom palette spec §3.4): each colour property's
     * resting rule and each colour hover rule, from the same property table and declarations
     * compile() writes — so the colours stylesheet and the per-theme artifact cannot drift — then
     * the surface opacity rules again, because a modifier must follow the utility it modifies.
     * Colour properties are not responsive: one breakpoint is all there is.
     *
     * @param list<string> $names colour names, e.g. `brand-4`
     */
    public static function colorUtilities(array $names): string
    {
        $tokens = array_map(static fn (string $name): string => "color.{$name}", $names);
        $out = '';
        foreach (StyleSchema::properties() as $path => $def) {
            if ($def->tokenDomain !== 'color' || $def->responsive || StyleSchema::restingPathOf($path) !== null) {
                continue;
            }
            foreach ($tokens as $value) {
                $out .= ClassNames::selector(ClassNames::for($path, $value))
                    . ' { ' . self::declarations($path, $value) . " }\n";
            }
        }
        foreach (StyleSchema::property('colors.surface_opacity')?->choices ?? [] as $value) {
            $out .= ClassNames::selector(ClassNames::for('colors.surface_opacity', $value))
                . ' { ' . self::declarations('colors.surface_opacity', $value) . " }\n";
        }
        // The drawing rules too: a brand Background here sets `background` after the settings
        // artifact's, which would paint over a gradient whose From is a brand colour.
        $out .= self::gradientRules();
        $pointer = '';
        $other = '';
        foreach (StyleSchema::HOVER as $hover => $resting) {
            if (StyleSchema::property($hover)?->tokenDomain !== 'color') {
                continue;
            }
            foreach ($tokens as $value) {
                $selector = ClassNames::selector(ClassNames::for($hover, $value));
                $declarations = self::declarations($resting, $value);
                $pointer .= "{$selector}:hover { {$declarations} }\n";
                $other .= "{$selector}:focus-visible, {$selector}[data-thallo-hover] { {$declarations} }\n"
                    . self::coverFocusRule($selector, $declarations);
            }
        }
        return $out . "@media (hover: hover) {\n{$pointer}}\n{$other}";
    }

    /**
     * The gradient's drawing rules (gradient backgrounds spec, "Drawing"), one per direction:
     * From is Background's colour — the block's, else the theme's resting fill, else transparent —
     * mixed to its opacity; Fade to is `--t-gradient-to`, mixed to its own; each at its stop.
     */
    private static function gradientRules(): string
    {
        $stops = 'color-mix(in srgb, var(--t-surface, var(--t-surface-default, transparent)) var('
            . self::customVariable('gradient.from_opacity', 'base') . '), transparent) var('
            . self::customVariable('gradient.from_stop', 'base') . '), '
            . 'color-mix(in srgb, var(--t-gradient-to) var(' . self::customVariable('gradient.to_opacity', 'base')
            . '), transparent) var(' . self::customVariable('gradient.to_stop', 'base') . ')';
        $out = '';
        foreach (StyleSchema::property('gradient.direction')?->choices ?? [] as $name) {
            $image = $name === 'radial'
                ? "radial-gradient(circle, {$stops})"
                : 'linear-gradient(' . self::GRADIENT_ANGLES[$name] . ", {$stops})";
            $out .= ClassNames::selector(ClassNames::for('gradient.direction', $name)) . " { background: {$image}; }\n";
        }
        return $out . ClassNames::selector(ClassNames::for('gradient.direction', 'custom'))
            . ' { background: linear-gradient(var(' . self::customVariable('gradient.direction', 'base')
            . "), {$stops}); }\n";
    }

    private static function rules(string $bp): string
    {
        $out = '';
        foreach (StyleSchema::properties() as $path => $def) {
            if ($bp !== 'base' && !$def->responsive) {
                continue;
            }
            // A span has no rule of its own: spanRules() pairs it with the parent's track count.
            if ($path === 'layout.span') {
                continue;
            }
            // The typeface's values are not a token or choice table: fontRules() compiles the
            // built-ins with the theme's face; uploaded families go to the workspace's fonts artifact.
            if ($path === 'typography.family') {
                continue;
            }
            // The hover state has rules of its own (hoverRules()), written once after the base utilities.
            if (StyleSchema::restingPathOf($path) !== null) {
                continue;
            }
            // A gradient (gradient backgrounds spec): Fade to's colour classes, then the drawing
            // rules, once, in Fade to's place in the table — after Background and its opacity. The
            // other five are values the drawing rules read; the renderer writes them as variables
            // and never writes a reset class for any of the six.
            if (in_array($path, StyleSchema::GRADIENT_PATHS, true)) {
                if ($path === 'gradient.to') {
                    foreach (self::valuesFor($path, $def->tokenDomain, $def->choices) as $value) {
                        $out .= ClassNames::selector(ClassNames::for($path, $value))
                            . ' { ' . self::declarations($path, $value) . " }\n";
                    }
                    $out .= self::gradientRules();
                }
                continue;
            }
            foreach (self::valuesFor($path, $def->tokenDomain, $def->choices) as $value) {
                $declarations = self::declarations($path, $value);
                $out .= ClassNames::selector(ClassNames::for($path, $value, $bp))
                    . ($declarations === '' ? " { }\n" : ' { ' . $declarations . " }\n");
            }
            if (in_array($path, StyleSchema::LITERAL_PATHS, true)) {
                $out .= ClassNames::selector(ClassNames::for($path, 'custom', $bp))
                    . ' { ' . self::customDeclarations($path, 'var(' . self::customVariable($path, $bp) . ')') . " }\n";
            }
            $emptyReset = in_array($path, self::MODIFIERS, true) || in_array($path, self::EMPTY_RESET, true);
            if ($def->accepts(ValueKind::Reset) && $emptyReset) {
                $out .= ClassNames::selector(ClassNames::reset($path, $bp)) . " { }\n";
            } elseif ($def->accepts(ValueKind::Reset)) {
                $reset = implode(' ', array_map(
                    static fn (string $property): string => "{$property}: revert-layer;",
                    self::cssProperties($path),
                ));
                $out .= ClassNames::selector(ClassNames::reset($path, $bp)) . ' { ' . $reset . " }\n";
            }
        }
        return $out . ($bp === 'base' ? self::hoverRules() : '') . self::spanRules($bp)
            . ($bp === 'base' ? self::motionRules() : '');
    }

    /**
     * The hover state (hover state spec §4.1): each value's declarations are its resting path's — on
     * the pointer only where the primary input can hover, so a tap leaves nothing behind; on keyboard
     * focus and the stage's forced preview, everywhere. One more pseudo-class than a resting utility,
     * so it wins over it. A reset is empty: no hover value from this layer, never `revert-layer`,
     * which would undo the resting utility while hovered.
     */
    private static function hoverRules(): string
    {
        $pointer = '';
        $other = '';
        foreach (StyleSchema::HOVER as $hover => $resting) {
            $def = StyleSchema::property($hover);
            if ($def === null) {
                continue;
            }
            foreach (self::valuesFor($hover, $def->tokenDomain, $def->choices) as $value) {
                $selector = ClassNames::selector(ClassNames::for($hover, $value));
                $declarations = self::declarations($resting, $value);
                $pointer .= "{$selector}:hover { {$declarations} }\n";
                $other .= "{$selector}:focus-visible, {$selector}[data-thallo-hover] { {$declarations} }\n"
                    . self::coverFocusRule($selector, $declarations);
            }
            $other .= ClassNames::selector(ClassNames::reset($hover)) . " { }\n";
        }
        return "@media (hover: hover) {\n{$pointer}}\n{$other}";
    }

    /**
     * A block covered by a link (`.thallo-block-link`: a Rich text block made a link) cannot take
     * focus; its cover does. So its hover look shows on the cover's keyboard focus too. A rule of
     * its own: a browser without :has() drops only this one, never the focus and forced branches.
     */
    private static function coverFocusRule(string $selector, string $declarations): string
    {
        return "{$selector}:has(> .thallo-block-link:focus-visible) { {$declarations} }\n";
    }

    /**
     * Span is never a single-class rule (container-layout spec §3.7): every rule pairs the
     * parent's track state with the child's span state AT THE SAME BREAKPOINT, so each breakpoint
     * has exactly one matching rule of equal specificity and a later one always wins — clamped to
     * unclamped, unclamped to clamped, and reset alike. `auto` and `reset` are the default track
     * state: the theme sets no `grid-template-columns`, so one track. `theme` (a target whose theme
     * does set tracks) pairs the same way: its track count is unknown, so a span clamps.
     */
    private static function spanRules(string $bp): string
    {
        $out = '';
        // `theme` tracks are the theme's own, their count unknown here: spans clamp as to one track.
        $tracks = self::TRACKS + ['auto' => 1, 'theme' => 1, 'reset' => 1];
        $spans = array_merge(StyleSchema::property('layout.span')?->choices ?? [], ['reset']);
        foreach ($tracks as $cols => $count) {
            // PHP turns numeric array keys into ints; the class value is a string.
            $cols = (string) $cols;
            $parent = ClassNames::selector(ClassNames::for('layout.columns', $cols, $bp));
            foreach ($spans as $span) {
                $child = ClassNames::selector(ClassNames::for('layout.span', $span, $bp));
                $declaration = match (true) {
                    $span === 'reset' => 'grid-column: revert-layer;',
                    $span === 'full' => 'grid-column: 1 / -1;',
                    (int) $span > $count => 'grid-column: 1 / -1;',
                    default => 'grid-column: span ' . (int) $span . ';',
                };
                // The stage wraps every block root in a display:contents annotation element, so
                // the child combinator has to reach through it as well.
                $out .= $parent . ' > ' . $child . ",\n"
                    . $parent . ' > .thallo-preview-block > ' . $child
                    . ' { ' . $declaration . " }\n";
            }
        }
        return $out;
    }

    /**
     * What makes the entrance utilities DO something (they only name a starting state): the
     * stagger of a container's children, and ONE rule that hides and animates every entrance.
     * It applies only where three things hold: the visitor has not asked for reduced motion; the
     * page's script has said it is running (`html[data-thallo-motion]`, which it sets only once
     * its observer exists — so without JavaScript, or if it fails, nothing is ever hidden); and
     * the block has not entered yet.
     */
    private static function motionRules(): string
    {
        $out = "@property --t-enter-stagger { syntax: '<time>'; inherits: false; initial-value: 0ms; }\n";
        foreach (self::STAGGER_STEPS as $name => $step) {
            $parent = ClassNames::selector(ClassNames::for('motion.stagger', $name));
            for ($k = 2; $k <= self::STAGGER_CAP; $k++) {
                // A <script> among the children is not a child that enters: it is not counted.
                $nth = $k === self::STAGGER_CAP ? "n+{$k}" : (string) $k;
                // The stage wraps every block root in a display:contents annotation element, which
                // takes the child's place: the delay reaches through it, as a span does.
                $place = ":nth-child({$nth} of :not(script))";
                $out .= "{$parent} > {$place},\n{$parent} > .thallo-preview-block{$place} > *"
                    . ' { --t-enter-stagger: ' . (($k - 1) * $step) . "ms; }\n";
            }
        }
        $entrances = ':is(' . implode(', ', array_map(
            static fn (string $name): string => ClassNames::selector(ClassNames::for('motion.entrance', $name)),
            array_keys(self::ENTRANCES),
        )) . ')';
        // Ken Burns: the image or video that is the frame's DIRECT child drifts, or the image of a
        // <picture> that is (the <picture> itself may have no box to move) — never one deeper inside
        // (a container's content is not its background). Where a drift starts and ends is only a
        // pair of values, so it stands outside the reduced-motion query: the editor's Play
        // replays a drift by hand and reads them.
        $media = static fn (string $frame): string => "{$frame} > :is(img, video), {$frame} > picture > img";
        foreach (self::KEN_BURNS as $name => [$from, $to]) {
            $out .= $media(ClassNames::selector(ClassNames::for('motion.ken_burns', $name)))
                . " { --t-kb-from: {$from}; --t-kb-to: {$to}; }\n";
        }
        $out .= "@media (prefers-reduced-motion: no-preference) {\n";
        $out .= "html[data-thallo-motion] {$entrances}:not([data-thallo-entered]) { opacity: 0; "
            . "transform: var(--t-enter-transform, none); }\n";
        $out .= "html[data-thallo-motion] {$entrances} { transition: opacity var(--t-enter-duration, 600ms) "
            . 'ease-out, transform var(--t-enter-duration, 600ms) cubic-bezier(0.2, 0.7, 0.2, 1); '
            . "transition-delay: calc(var(--t-enter-delay, 0ms) + var(--t-enter-stagger, 0ms)); }\n";
        $frames = ':is(' . implode(', ', array_map(
            static fn (string $name): string => ClassNames::selector(ClassNames::for('motion.ken_burns', $name)),
            array_keys(self::KEN_BURNS),
        )) . ')';
        // One drift there and back, then it rests; it holds still under the pointer or keyboard
        // focus. Motion that runs on its own for longer than five seconds must be stoppable
        // (WCAG 2.2.2), and a background that never settles is the one visitors cannot stop.
        $out .= $media($frames) . " { animation: t-kenburns 20s ease-in-out 2 alternate both; "
            . "transform-origin: center; }\n";
        $out .= $media("{$frames}:is(:hover, :focus-within)") . " { animation-play-state: paused; }\n";
        $out .= "@keyframes t-kenburns { from { transform: var(--t-kb-from); } "
            . "to { transform: var(--t-kb-to); } }\n";
        return $out . "}\n";
    }

    /** @return list<string> */
    private static function valuesFor(string $path, ?string $domain, ?array $choices): array
    {
        // A span only ever appears paired with a track count (spanRules), never alone.
        if ($path === 'layout.span') {
            return [];
        }
        if ($domain !== null) {
            return array_map(static fn (string $name): string => "{$domain}.{$name}", Vocabulary::names($domain));
        }
        // `auto` is the default track state the emitter writes when a container declares none;
        // `theme` the same for a target whose theme gives it tracks of its own.
        if ($path === 'layout.columns') {
            return array_merge($choices ?? [], ['auto', 'theme']);
        }
        return $choices ?? [];
    }

    private static function declarations(string $path, string $value): string
    {
        if ($path === 'width') {
            // `width` means "fill the available space, up to this maximum" (spec §11.4): it asks
            // for the width as well as limiting it. A block box fills its container unasked, but a
            // flex item whose inline margins are `auto` (Placement) shrinks to its content, so
            // inside a flex column a placed child would be as wide as its text. In a flex row this
            // is the item's starting size under `flex-basis: auto`. It renders as `auto` did in
            // block flow only under border-box sizing, which is the theme's to provide.
            return $value === 'width.full'
                ? 'max-width: none; width: 100%;'
                : 'max-width: var(' . self::variable($value) . '); width: 100%;';
        }
        // The content width also carries the gutter's default, so an absent gutter resolves to
        // the width's own default on this element and never to an ancestor's (spec §3.4).
        if ($path === 'layout.content_width') {
            $max = $value === 'width.full' ? 'none' : 'var(' . self::variable($value) . ')';
            $gutter = $value === 'width.full' ? '0px' : 'var(' . self::variable('spacing.lg') . ')';
            return "max-width: {$max}; margin-inline: auto; --thallo-default-gutter: {$gutter};";
        }
        if ($path === 'layout.columns') {
            if ($value === 'auto') {
                return 'grid-template-columns: none;';
            }
            // The theme's own tracks: nothing declared, so they stand (type layouts plan C2).
            if ($value === 'theme') {
                return '';
            }
            $parts = array_map(
                static fn (string $part): string => 'minmax(0, ' . $part . 'fr)',
                explode('-', $value),
            );
            return count($parts) === 1 && self::TRACKS[$value] > 1
                ? 'grid-template-columns: repeat(' . self::TRACKS[$value] . ', minmax(0, 1fr));'
                : 'grid-template-columns: ' . implode(' ', $parts) . ';';
        }
        // Min height never writes `display`: managed visibility is the one authority over it
        // (spec §3.5). The theme's container rule reads --thallo-root-layout.
        if ($path === 'layout.min_height') {
            $height = ['auto' => 'auto', 'half' => '50vh', 'screen' => '100vh'][$value];
            $layout = $value === 'auto' ? 'block' : 'flex';
            return "min-height: {$height}; --thallo-root-layout: {$layout};";
        }
        if ($path === 'motion.entrance') {
            return isset(self::ENTRANCES[$value]) ? '--t-enter-transform: ' . self::ENTRANCES[$value] . ';' : '';
        }
        if (isset(self::MOTION_TIMES[$path])) {
            [$variable, $times] = self::MOTION_TIMES[$path];
            return "{$variable}: {$times[$value]}ms;";
        }
        if ($path === 'motion.repeat' || $path === 'motion.stagger') {
            return '';
        }
        // The class lands on the FRAME, which clips; motionRules() moves the picture inside it.
        if ($path === 'motion.ken_burns') {
            return isset(self::KEN_BURNS[$value]) ? 'overflow: clip;' : '';
        }
        // A set of sides or corners (`top-bottom`, `tl-bl`): the width or radius stays on those, and
        // the others are taken back to none. `all` is what the width or radius declares already.
        if (($path === 'border.sides' || $path === 'corners') && $value === 'all') {
            return '';
        }
        if ($path === 'border.sides') {
            $others = array_diff(StyleSchema::SIDES, explode('-', $value));
            return implode(' ', array_map(static fn (string $side): string => "border-{$side}-width: 0;", $others));
        }
        if ($path === 'corners') {
            $others = array_diff(StyleSchema::CORNERS, explode('-', $value));
            return implode(' ', array_map(
                static fn (string $corner): string => self::CORNER_PROPERTY[$corner] . ': 0;',
                $others,
            ));
        }
        // The colour the element shows is the one chosen for it, else the one the theme names for
        // it (--t-surface-default), else none — so an opacity alone changes nothing a theme did
        // not paint.
        if ($path === 'colors.surface_opacity') {
            return 'background: color-mix(in srgb, var(--t-surface, var(--t-surface-default, transparent)) '
                . $value . '%, transparent);';
        }
        if ($path === 'backdrop.blur') {
            $blur = self::BLUR[$value];
            return "backdrop-filter: {$blur}; -webkit-backdrop-filter: {$blur};";
        }
        // A text colour names itself in an inherited variable as well as setting it, so a white or
        // black background further in keeps the colour chosen around it (fixedSurfaceRules()).
        if ($path === 'colors.text') {
            $colour = 'var(' . self::variable($value) . ')';
            return "--t-text: {$colour}; color: {$colour};";
        }
        // A background names its colour as well as painting it: the opacity utility mixes from it.
        if ($path === 'colors.surface') {
            $colour = 'var(' . self::colourVariable($path, $value) . ')';
            return "--t-surface: {$colour}; background: {$colour};";
        }
        if (isset(self::TOKEN_PROPERTY[$path])) {
            return self::TOKEN_PROPERTY[$path] . ': var(' . self::colourVariable($path, $value) . ');';
        }
        // Every variable a choice sets (a tone sets its colour and the overlay's switch).
        $declarations = [];
        foreach (self::CHOICE_DECLARATIONS[$path] ?? [] as $property => $map) {
            $declarations[] = "{$property}: {$map[$value]};";
        }
        if ($declarations !== []) {
            return implode(' ', $declarations);
        }
        throw new \LogicException("no declaration for {$path}");
    }

    /** @return list<string> the CSS properties a managed property writes */
    private static function cssProperties(string $path): array
    {
        if ($path === 'width') {
            return ['max-width', 'width'];
        }
        if ($path === 'layout.content_width') {
            return ['max-width', 'margin-inline', '--thallo-default-gutter'];
        }
        if ($path === 'layout.columns') {
            return ['grid-template-columns'];
        }
        if ($path === 'layout.min_height') {
            return ['min-height', '--thallo-root-layout'];
        }
        if ($path === 'layout.span') {
            return ['grid-column'];
        }
        if ($path === 'backdrop.blur') {
            return ['backdrop-filter', '-webkit-backdrop-filter'];
        }
        if (isset(self::MOTION_TIMES[$path])) {
            return [self::MOTION_TIMES[$path][0]];
        }
        if ($path === 'motion.ken_burns') {
            return ['overflow'];
        }
        if (isset(self::TOKEN_PROPERTY[$path])) {
            return [self::TOKEN_PROPERTY[$path]];
        }
        return array_keys(self::CHOICE_DECLARATIONS[$path]);
    }
}
