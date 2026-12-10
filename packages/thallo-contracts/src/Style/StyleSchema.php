<?php

declare(strict_types=1);

namespace Thallo\Contracts\Style;

/**
 * The style contract (spec §1.3–1.5), data only: every managed property with its kinds,
 * responsiveness and vocabulary domain, the advanced properties, and the breakpoint contract.
 * Thallo owns this table; block types declare which paths they support (StyleCapabilities).
 */
final class StyleSchema
{
    /** The settings representation version, stamped on documents as `_schema.settings`. */
    public const VERSION = 29;

    /**
     * Paths that were once properties and are no longer. A stored value at one is dropped when a
     * document is next saved rather than refused, and has no effect when it renders.
     * `aside.padding` was one value for all four sides (1.0.0-beta.56 and 57); it is a side each.
     */
    public const RETIRED = ['aside.padding'];

    /**
     * Hover path => the resting path it changes (hover state spec §2.1). A hover path takes its
     * resting path's kinds and vocabulary, and exists on a target only beside it (StyleCapabilities,
     * StyleTargets).
     */
    public const HOVER = [
        'hover.colors.text' => 'colors.text',
        'hover.colors.surface' => 'colors.surface',
        'hover.colors.border' => 'colors.border',
        'hover.opacity' => 'opacity',
        // Settings version 19: a link's weight and the line under it, bolder or underlined on hover.
        'hover.typography.weight' => 'typography.weight',
        'hover.typography.decoration' => 'typography.decoration',
    ];

    /**
     * Companion path => the path it modifies (its anchor). A companion exists exactly where its
     * anchor does: declaring the anchor offers it, it lands on the anchor's target, and declared
     * alone it is nothing (StyleCapabilities, StyleTargets). Which corners the Corners size rounds;
     * and (settings version 26, gradient backgrounds spec) the gradient's six settings, which ride
     * on Background wherever it is offered.
     */
    public const ANCHORED = [
        'corners' => 'radius',
        'gradient.to' => 'colors.surface',
        'gradient.from_opacity' => 'colors.surface',
        'gradient.to_opacity' => 'colors.surface',
        'gradient.direction' => 'colors.surface',
        'gradient.from_stop' => 'colors.surface',
        'gradient.to_stop' => 'colors.surface',
    ];

    /**
     * Settings version 26 (gradient backgrounds spec): a two-colour gradient from Background to
     * Fade to, in table order. None of them is per screen size. Drawn only through
     * `style_element()`, and only on a block: page styles and frames refuse the whole group.
     */
    public const GRADIENT_PATHS = [
        'gradient.to', 'gradient.from_opacity', 'gradient.to_opacity',
        'gradient.direction', 'gradient.from_stop', 'gradient.to_stop',
    ];

    /** The sides a border is drawn on, and the corners a radius rounds, clockwise from the top. */
    public const SIDES = ['top', 'right', 'bottom', 'left'];
    public const CORNERS = ['tl', 'tr', 'br', 'bl'];

    /** Platform breakpoints: `md` from 768px, `lg` from 1024px. */
    public const BREAKPOINTS = ['base', 'md', 'lg'];

    public const BREAKPOINT_MIN_WIDTH = ['base' => 0, 'md' => 768, 'lg' => 1024];

    /**
     * Settings version 24 (custom style values spec §1–2): the paths that take a typed length,
     * `{type: literal, number, unit}`, beside their presets, on a block's style only. Per path, not
     * per token domain: `aside.padding.*`, `marker.*`, `tabs.*`, `layout.gutter` and `feature.gap`
     * share a domain with some of these and still refuse it.
     */
    public const LITERAL_PATHS = [
        'layout.min_height', 'width', 'layout.content_width',
        'spacing.padding.top', 'spacing.padding.right', 'spacing.padding.bottom', 'spacing.padding.left',
        'spacing.margin.top', 'spacing.margin.bottom', 'layout.gap.column', 'layout.gap.row', 'radius',
        // Settings version 25 (custom type values): the lettering's size, line height and spacing,
        // and a Feature marker's size.
        'typography.size', 'typography.line_height', 'typography.letter_spacing', 'marker.size',
        // Settings version 26 (gradient backgrounds): the two colours' opacities, the angle and the
        // blend's two stops. Fade to is a colour, not a literal.
        'gradient.from_opacity', 'gradient.to_opacity', 'gradient.direction', 'gradient.from_stop', 'gradient.to_stop',
        // Settings version 27 (overlay fade): the overlay's fade angle and where it reaches clear.
        'overlay.direction', 'overlay.fade_end',
        // Settings version 28 (overlay control, Part 1): the overlay's opacity, 0–100%.
        'overlay.opacity',
        // Settings version 29 (overlay control, Part 2): Fade to's opacity and where the fade starts.
        'overlay.to_opacity', 'overlay.fade_start',
    ];

    /**
     * Each family's units and inclusive bounds (spec §2). No `%` on min-height (it resolves against
     * a height that is usually auto) nor on spacing and gaps (they resolve against the width, or an
     * axis that is usually indefinite); `em` only where it follows the element's own type.
     */
    private const LITERAL_UNITS = [
        'min_height' => ['px' => [0, 4000], 'rem' => [0, 250], 'vh' => [0, 100], 'svh' => [0, 100], 'dvh' => [0, 100]],
        'width' => ['px' => [1, 4000], 'rem' => [1, 250], '%' => [1, 100], 'vw' => [1, 100]],
        'space' => ['px' => [0, 1000], 'rem' => [0, 60], 'em' => [0, 60]],
        'margin' => ['px' => [-1000, 1000], 'rem' => [-60, 60], 'em' => [-60, 60]],
        'radius' => ['px' => [0, 1000], 'rem' => [0, 60], '%' => [0, 50]],
        // No `%` on type: on a size it is `em` by another name, on a line height it stops following a
        // child's size, and browsers support it unevenly on letter spacing. `''` is a line height
        // without a unit — a factor of the text's size, as the presets are — and is listed first.
        'font_size' => ['px' => [1, 400], 'rem' => [0.1, 25], 'em' => [0.1, 25]],
        'line_height' => ['' => [0.5, 5], 'px' => [1, 400], 'rem' => [0.1, 25]],
        'letter_spacing' => ['em' => [-0.5, 1], 'px' => [-20, 40]],
        // A gradient's opacities and stops, and its angle.
        'percent' => ['%' => [0, 100]],
        'angle' => ['deg' => [0, 360]],
    ];

    /** @var array<string, PropertyDefinition>|null */
    private static ?array $properties = null;

    /** @var array<string, PropertyDefinition>|null */
    private static ?array $advanced = null;

    /** @return array<string, PropertyDefinition> keyed by path, in table order */
    public static function properties(): array
    {
        if (self::$properties !== null) {
            return self::$properties;
        }
        $token = [ValueKind::Token, ValueKind::Reset];
        $choice = [ValueKind::Choice, ValueKind::Reset];
        $defs = [];
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $defs[] = new PropertyDefinition("spacing.padding.{$side}", 'spacing', $token, true, 'spacing');
        }
        foreach (['top', 'bottom'] as $side) {
            $defs[] = new PropertyDefinition("spacing.margin.{$side}", 'spacing', $token, true, 'spacing');
        }
        $defs[] = new PropertyDefinition('width', 'width', $token, true, 'width');
        foreach (['text', 'content', 'self'] as $kind) {
            // alignment.content distributes a container's children, so it carries the
            // distribution keywords too (container-layout spec §3.2); text and self place one box.
            $defs[] = new PropertyDefinition(
                "alignment.{$kind}",
                'alignment',
                $choice,
                true,
                null,
                $kind === 'content'
                    ? ['start', 'center', 'end', 'between', 'around', 'evenly']
                    : ['start', 'center', 'end'],
            );
        }
        $defs[] = new PropertyDefinition('typography.size', 'typography', $token, true, 'typography.size');
        $defs[] = new PropertyDefinition(
            'typography.weight',
            'typography',
            $choice,
            true,
            null,
            ['regular', 'medium', 'semibold', 'bold'],
        );
        $defs[] = new PropertyDefinition('visibility', 'visibility', $choice, true, null, ['visible', 'hidden']);
        $defs[] = new PropertyDefinition('shadow', 'shadow', $token, true, 'shadow');
        $defs[] = new PropertyDefinition('radius', 'radius', $token, false, 'radius');
        foreach (['surface', 'text', 'border'] as $part) {
            $defs[] = new PropertyDefinition("colors.{$part}", 'colors', $token, false, 'color');
        }
        $defs[] = new PropertyDefinition('border.width', 'border', $choice, false, null, ['none', 'thin', 'thick']);
        $defs[] = new PropertyDefinition('border.style', 'border', $choice, false, null, ['solid', 'dashed']);

        // Layout (container-layout spec §3.2). Parent properties live on a container's `inner`
        // target, the band properties on its `root`; `layout.item` is the group a block declares
        // to size itself inside its parent's flex or grid layout. Two modes (spec §11.1): a
        // container's children are always block-level boxes, so the theme's default — a flex
        // column — is the stack block flow was, and spacing has one source in both (§3.8).
        $defs[] = new PropertyDefinition('layout.display', 'layout', $choice, true, null, [
            'flex', 'grid',
        ]);
        $defs[] = new PropertyDefinition('layout.direction', 'layout', $choice, true, null, [
            'row', 'column', 'row-reverse', 'column-reverse',
        ]);
        $defs[] = new PropertyDefinition('layout.wrap', 'layout', $choice, true, null, ['nowrap', 'wrap']);
        $defs[] = new PropertyDefinition('layout.align_items', 'layout', $choice, true, null, [
            'start', 'center', 'end', 'stretch', 'baseline',
        ]);
        $defs[] = new PropertyDefinition('layout.columns', 'layout', $choice, true, null, [
            '1', '2', '3', '4', '6', '12', '1-2', '2-1', '1-3', '3-1', '1-2-1', '1-1-2', '2-1-1',
        ]);
        $defs[] = new PropertyDefinition('layout.gap.column', 'layout', $token, true, 'spacing');
        $defs[] = new PropertyDefinition('layout.gap.row', 'layout', $token, true, 'spacing');
        $defs[] = new PropertyDefinition('layout.content_width', 'layout', $token, true, 'width');
        $defs[] = new PropertyDefinition('layout.gutter', 'layout', $token, true, 'spacing');
        $defs[] = new PropertyDefinition('layout.min_height', 'layout', $choice, true, null, [
            'auto', 'half', 'screen',
        ]);
        // One value for every width: an overflow that changed with the viewport would hide content
        // at one size and not another.
        $defs[] = new PropertyDefinition('layout.overflow', 'layout', $choice, false, null, [
            'visible', 'hidden', 'auto',
        ]);
        $defs[] = new PropertyDefinition('layout.span', 'layout.item', $choice, true, null, [
            '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', 'full',
        ]);
        $defs[] = new PropertyDefinition('layout.basis', 'layout.item', $choice, true, null, [
            'auto', '1/4', '1/3', '1/2', '2/3', '3/4', 'full',
        ]);
        $defs[] = new PropertyDefinition('layout.grow', 'layout.item', $choice, true, null, ['0', '1']);
        $defs[] = new PropertyDefinition('layout.shrink', 'layout.item', $choice, true, null, ['0', '1']);
        $defs[] = new PropertyDefinition('layout.align_self', 'layout.item', $choice, true, null, [
            'start', 'center', 'end', 'stretch',
        ]);

        // A block's marker — a feature's icon chip or number badge — has corners and a shadow of
        // its own. They are their own paths because `radius` and `shadow` are the card's, and one
        // path holds one value; they mirror those two in kind, domain and responsiveness, so the
        // Style tab draws the same controls and a theme's tokens mean the same thing on both.
        $defs[] = new PropertyDefinition('marker.radius', 'marker', $token, false, 'radius');
        $defs[] = new PropertyDefinition('marker.shadow', 'marker', $token, true, 'shadow');

        // A tabs block's strip: the bar's corners, and the tab's — the pill behind the active label.
        // Their own paths for the same reason: `radius` is the panels area's. Both mirror `radius`.
        $defs[] = new PropertyDefinition('tabs.bar_radius', 'tabs', $token, false, 'radius');
        $defs[] = new PropertyDefinition('tabs.tab_radius', 'tabs', $token, false, 'radius');

        // Which sides the border is drawn on. In the `border` group, so a block that declares a
        // border has it; last in the table, because its utility must follow the width's (it takes
        // three of the width's four sides away, at equal specificity).
        // Any set of them (settings version 18): `all`, or one, two or three named clockwise.
        $defs[] = new PropertyDefinition('border.sides', 'border', $choice, false, null, self::sets(self::SIDES));
        // Settings version 18: which corners the Corners size rounds, the others square. In the
        // `radius` group and anchored to `radius` (ANCHORED), so wherever Corners is, so is this;
        // after it in the table, because its utility must follow the radius's.
        $defs[] = new PropertyDefinition('corners', 'radius', $choice, false, null, self::sets(self::CORNERS));

        // The backdrop pair, a group of its own that a block or region opts into: how much of the
        // background colour shows (a percentage; the rest is see-through), and how much of what
        // lies behind the element is blurred. The opacity is the surface colour's, hence its path.
        $defs[] = new PropertyDefinition('colors.surface_opacity', 'backdrop', $choice, false, null, [
            '100', '90', '80', '70', '60', '50',
        ]);
        $defs[] = new PropertyDefinition('backdrop.blur', 'backdrop', $choice, false, null, [
            'none', 'sm', 'md', 'lg',
        ]);

        // Settings version 26 (gradient backgrounds spec): Background fading to a second colour.
        // Anchored to `colors.surface` (ANCHORED), so offered wherever Background is. After the
        // Background and opacity rows in the table, because the drawing rule must follow their
        // utilities. The opacities and stops are literal-only (LITERAL_PATHS adds the kind).
        $defs[] = new PropertyDefinition('gradient.to', 'gradient', $token, false, 'color');
        $defs[] = new PropertyDefinition('gradient.from_opacity', 'gradient', [ValueKind::Reset], false);
        $defs[] = new PropertyDefinition('gradient.to_opacity', 'gradient', [ValueKind::Reset], false);
        $defs[] = new PropertyDefinition('gradient.direction', 'gradient', $choice, false, null, [
            'up', 'down', 'across', 'diagonal', 'radial',
        ]);
        $defs[] = new PropertyDefinition('gradient.from_stop', 'gradient', [ValueKind::Reset], false);
        $defs[] = new PropertyDefinition('gradient.to_stop', 'gradient', [ValueKind::Reset], false);

        // The third typography property: how far apart a text's lines sit. In the group, so every
        // block that declares typography gains it on the target it already names; responsive, as
        // size is — a heading set large on a desktop wants tighter lines there.
        $defs[] = new PropertyDefinition('typography.line_height', 'typography', $choice, true, null, [
            'tight', 'snug', 'normal', 'relaxed', 'loose',
        ]);
        // The fourth (block typeface spec §1, settings version 11): the typeface, a font ID — a
        // reserved built-in or a font library family — validated by shape, so content keeps an ID
        // whose family is removed or from another site. One value for every width this release; a
        // later responsive version reads a plain value as `base`.
        $defs[] = new PropertyDefinition('typography.family', 'typography', [ValueKind::Font, ValueKind::Reset], false);
        // Settings version 12: how far apart a text's letters sit, its casing, and the line drawn under
        // or through it — three independent settings (uppercase does not bring tracking with it), each
        // one value for every width. `none` is an explicit value, not a reset: it takes away casing or
        // a line the theme gives the element itself.
        $defs[] = new PropertyDefinition('typography.letter_spacing', 'typography', $choice, false, null, [
            'tight', 'normal', 'wide', 'wider',
        ]);
        $defs[] = new PropertyDefinition('typography.transform', 'typography', $choice, false, null, [
            'none', 'uppercase', 'lowercase', 'capitalize',
        ]);
        $defs[] = new PropertyDefinition('typography.decoration', 'typography', $choice, false, null, [
            'none', 'underline', 'line-through',
        ]);

        // Motion: how a block ENTERS as it scrolls into view. `motion` is a group any block may
        // declare — the entrance, how long it takes, how long it waits, whether it replays each
        // time. `motion.children` is the arranger's alone (a container's content area): stagger
        // spaces out the entrances of ITS CHILDREN. None is responsive: an entrance is one event,
        // not a layout.
        $defs[] = new PropertyDefinition('motion.entrance', 'motion', $choice, false, null, [
            'none', 'fade', 'fade-up', 'fade-down', 'slide-left', 'slide-right', 'zoom-in',
        ]);
        $defs[] = new PropertyDefinition('motion.duration', 'motion', $choice, false, null, [
            'fast', 'normal', 'slow',
        ]);
        $defs[] = new PropertyDefinition('motion.delay', 'motion', $choice, false, null, [
            'none', 'short', 'medium', 'long',
        ]);
        $defs[] = new PropertyDefinition('motion.repeat', 'motion', $choice, false, null, ['once', 'always']);
        $defs[] = new PropertyDefinition('motion.stagger', 'motion.children', $choice, false, null, [
            'none', 'short', 'medium', 'long',
        ]);
        // Ken Burns: a picture drifting slowly and continuously inside its frame. Not an entrance;
        // the group of a block that HAS a picture in a frame, and it lands on the frame.
        $defs[] = new PropertyDefinition('motion.ken_burns', 'motion.media', $choice, false, null, [
            'none', 'zoom-in', 'zoom-out', 'pan-left', 'pan-right',
        ]);
        // A hero's aside — the blocks in its media column — as a panel of its own: padded and filled.
        // Their own paths because `spacing` and `colors.surface` are the band's; the aside's corners
        // and shadow are the block's `radius` and `shadow`, which already land on the media box.
        // The padding is a side each, as the block's own is, so the Style tab draws the same box.
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            $defs[] = new PropertyDefinition("aside.padding.{$side}", 'aside', $token, true, 'spacing');
        }
        $defs[] = new PropertyDefinition('aside.surface', 'aside', $token, false, 'color');

        // Settings version 13: how tall a Logos block draws its logos, and how wide one may get — a
        // wide wordmark then scales down whole. Per width, each logo keeping its own proportions;
        // the block's own group, as a tab strip's corners are.
        $defs[] = new PropertyDefinition('logos.height', 'logos', $choice, true, null, ['sm', 'md', 'lg', 'xl']);
        $defs[] = new PropertyDefinition('logos.max_width', 'logos', $choice, true, null, ['sm', 'md', 'lg', 'xl']);

        // Settings version 14: a text's style, upright or italic — one value for every width, in
        // Typography, so every target and part that has Typography has it. `normal` is a value: it
        // takes the italic off text the theme sets italic.
        $defs[] = new PropertyDefinition('typography.style', 'typography', $choice, false, null, ['normal', 'italic']);
        // The Footer block's divider: the line under its top section. Its own paths, because a
        // border setting would draw all four sides of that section; these style its bottom edge.
        $defs[] = new PropertyDefinition('footer.divider_color', 'footer', $token, false, 'color');
        $defs[] = new PropertyDefinition('footer.divider_width', 'footer', $choice, false, null, [
            'none', 'thin', 'medium', 'thick',
        ]);
        $defs[] = new PropertyDefinition('footer.divider_style', 'footer', $choice, false, null, [
            'solid', 'dashed', 'dotted',
        ]);

        // Settings version 15 (hover state spec §2): the element's opacity — the whole element, text
        // and icon included, unlike the backdrop's surface opacity — and the hover state: the hover
        // version of each colour and of opacity, under `hover.`, each mirroring its resting path. One
        // value for every width: hover is a pointer state.
        $defs[] = new PropertyDefinition('opacity', 'opacity', $choice, false, null, [
            '100', '90', '80', '70', '60', '50',
        ]);
        $byPath = [];
        foreach ($defs as $def) {
            $byPath[$def->path] = $def;
        }
        foreach (self::HOVER as $hover => $resting) {
            $base = $byPath[$resting];
            $byPath[$hover] = new PropertyDefinition(
                $hover,
                'hover',
                $base->kinds,
                false,
                $base->tokenDomain,
                $base->choices,
            );
        }
        // Settings version 16: a Feature's marker — the icon chip or number badge — takes its own
        // colour, background and size beside its corners and shadow (their own paths, because
        // `colors` is the card's), and the space between the marker and the text is the block's own.
        $token = [ValueKind::Token, ValueKind::Reset];
        foreach (
            [
            new PropertyDefinition('marker.color', 'marker', $token, false, 'color'),
            new PropertyDefinition('marker.background', 'marker', $token, false, 'color'),
            new PropertyDefinition('marker.size', 'marker', $token, true, 'typography.size'),
            new PropertyDefinition('feature.gap', 'feature', $token, true, 'spacing'),
            ] as $def
        ) {
            $byPath[$def->path] = $def;
        }
        // Settings version 17: where a Feature's marker sits against its text — top, middle or bottom
        // beside it, left, centre or right above it.
        $byPath['feature.align'] = new PropertyDefinition(
            'feature.align',
            'feature',
            [ValueKind::Choice, ValueKind::Reset],
            true,
            null,
            ['start', 'center', 'end'],
        );
        // Settings version 20: the room inside a Feature's marker, one value for all four sides of
        // the icon chip or number badge (the `spacing` scale, like the gap beside it).
        $byPath['marker.padding'] = new PropertyDefinition('marker.padding', 'marker', $token, true, 'spacing');
        // Settings version 21: where an item sits in its row — moved to the front or the back at one
        // size and not another, a header's menu button before the logo on phones — and which side of
        // it the row's free space goes to, pushing it and what follows it to the far end.
        $choice = [ValueKind::Choice, ValueKind::Reset];
        $byPath['layout.order'] = new PropertyDefinition('layout.order', 'layout.item', $choice, true, null, [
            'first', 'default', 'last',
        ]);
        $byPath['layout.push'] = new PropertyDefinition('layout.push', 'layout.item', $choice, true, null, [
            'none', 'before', 'after', 'both',
        ]);
        // A Navigation block's menu button: the size of its icon. The button only shows on phones, so
        // one value serves every width.
        $byPath['menu_button.size'] = new PropertyDefinition('menu_button.size', 'menu_button', $choice, false, null, [
            'sm', 'md', 'lg',
        ]);
        // Settings version 22: a Container's overlay over its background image or video, per width,
        // so text over a photo can have it on a phone and not on a wide screen. The block's Overlay
        // field is still read, as the value every width starts from.
        $byPath['overlay.tone'] = new PropertyDefinition('overlay.tone', 'overlay', $choice, true, null, [
            'none', 'light', 'dark', 'color',
        ]);
        $byPath['overlay.opacity'] = new PropertyDefinition('overlay.opacity', 'overlay', $choice, true, null, [
            '25', '50', '75',
        ]);
        // Settings version 23: the colour an overlay set to Colour takes, any colour of the palette,
        // Brand colours included. One colour serves every width, as every colour setting does; the
        // tone above decides per width whether it shows.
        $byPath['overlay.color'] = new PropertyDefinition('overlay.color', 'overlay', $token, false, 'color');
        // Settings version 27 (overlay fade spec): the overlay fades from its colour to clear, per
        // width — a linear fade, its direction (the gradient picker's, less radial, or an angle) and
        // where it reaches clear (a preset or a percentage). Off by default: a flat overlay.
        $byPath['overlay.fade'] = new PropertyDefinition('overlay.fade', 'overlay', $choice, true, null, [
            'none', 'linear',
        ]);
        $byPath['overlay.direction'] = new PropertyDefinition('overlay.direction', 'overlay', $choice, true, null, [
            'up', 'down', 'across', 'diagonal',
        ]);
        $byPath['overlay.fade_end'] = new PropertyDefinition('overlay.fade_end', 'overlay', $choice, true, null, [
            '50', '75', '100',
        ]);
        // Settings version 29 (overlay control spec, Part 2): a fade runs from the overlay's colour
        // (From) to Fade to — a palette colour, one for every width, or Clear (color.transparent) —
        // at its own opacity, and holds From solid until Fade starts at.
        $byPath['overlay.to'] = new PropertyDefinition('overlay.to', 'overlay', $token, false, 'color');
        $byPath['overlay.to_opacity'] = new PropertyDefinition('overlay.to_opacity', 'overlay', $choice, true, null, [
            '25', '50', '75', '100',
        ]);
        $byPath['overlay.fade_start'] = new PropertyDefinition('overlay.fade_start', 'overlay', $choice, true, null, [
            '0', '25', '50',
        ]);
        foreach (self::LITERAL_PATHS as $path) {
            $def = $byPath[$path];
            $byPath[$path] = new PropertyDefinition(
                $def->path,
                $def->group,
                [...$def->kinds, ValueKind::Literal],
                $def->responsive,
                $def->tokenDomain,
                $def->choices,
            );
        }
        return self::$properties = $byPath;
    }

    /**
     * A path's custom-length units and their inclusive bounds, or null for a path that takes none.
     *
     * @return array<string, array{min: float, max: float}>|null
     */
    public static function literalUnits(string $path): ?array
    {
        if (!in_array($path, self::LITERAL_PATHS, true)) {
            return null;
        }
        $family = match (true) {
            $path === 'layout.min_height' => 'min_height',
            $path === 'width', $path === 'layout.content_width' => 'width',
            str_starts_with($path, 'spacing.margin.') => 'margin',
            $path === 'radius' => 'radius',
            $path === 'typography.size', $path === 'marker.size' => 'font_size',
            $path === 'typography.line_height' => 'line_height',
            $path === 'typography.letter_spacing' => 'letter_spacing',
            $path === 'gradient.direction', $path === 'overlay.direction' => 'angle',
            $path === 'overlay.fade_end', $path === 'overlay.opacity',
            $path === 'overlay.to_opacity', $path === 'overlay.fade_start' => 'percent',
            str_starts_with($path, 'gradient.') => 'percent',
            default => 'space',
        };
        $units = [];
        foreach (self::LITERAL_UNITS[$family] as $unit => [$min, $max]) {
            $units[$unit] = ['min' => (float) $min, 'max' => (float) $max];
        }
        return $units;
    }

    /**
     * `all`, then every proper non-empty subset of `$members` — the singles first, then the pairs,
     * then the threes — each its members in `$members`' order joined by `-`. So the old single
     * values keep their names, and a set has exactly one.
     *
     * @param list<string> $members
     * @return list<string>
     */
    public static function sets(array $members): array
    {
        $bySize = [];
        $count = count($members);
        for ($mask = 1; $mask < (1 << $count) - 1; $mask++) {
            $set = [];
            foreach ($members as $i => $member) {
                if ($mask & (1 << $i)) {
                    $set[] = $member;
                }
            }
            $bySize[count($set)][] = $set;
        }
        ksort($bySize);
        $out = ['all'];
        foreach ($bySize as $sets) {
            usort($sets, static function (array $a, array $b) use ($members): int {
                foreach ($a as $i => $member) {
                    $order = array_search($member, $members, true) <=> array_search($b[$i], $members, true);
                    if ($order !== 0) {
                        return $order;
                    }
                }
                return 0;
            });
            foreach ($sets as $set) {
                $out[] = implode('-', $set);
            }
        }
        return $out;
    }

    /** The path a companion modifies (ANCHORED), or null for any other path. */
    public static function anchorOf(string $path): ?string
    {
        return self::ANCHORED[$path] ?? null;
    }

    /** The resting path a hover path changes, or null for any other path. */
    public static function restingPathOf(string $path): ?string
    {
        return self::HOVER[$path] ?? null;
    }

    /**
     * @param list<string> $paths
     * @return list<string> the same paths, in table order
     */
    public static function ordered(array $paths): array
    {
        $set = array_flip($paths);
        return array_values(array_filter(
            array_keys(self::properties()),
            static fn (string $path): bool => isset($set[$path]),
        ));
    }

    /** @return array<string, PropertyDefinition> the `settings.advanced` properties (spec §1.4) */
    public static function advanced(): array
    {
        return self::$advanced ??= [
            'anchor' => new PropertyDefinition('anchor', 'advanced', [ValueKind::Identifier], false),
            'css_classes' => new PropertyDefinition('css_classes', 'advanced', [ValueKind::Identifier], false),
            'attributes' => new PropertyDefinition('attributes', 'advanced', [ValueKind::Identifier], false),
            'accessibility.label' => new PropertyDefinition(
                'accessibility.label',
                'advanced',
                [ValueKind::Identifier],
                false,
            ),
        ];
    }

    /** @return list<string> the style groups in table order */
    public static function groups(): array
    {
        $groups = [];
        foreach (self::properties() as $def) {
            $groups[$def->group] = true;
        }
        return array_keys($groups);
    }

    public static function property(string $path): ?PropertyDefinition
    {
        return self::properties()[$path] ?? null;
    }

    /** @return list<string> */
    public static function pathsInGroup(string $group): array
    {
        $paths = [];
        foreach (self::properties() as $def) {
            if ($def->group === $group) {
                $paths[] = $def->path;
            }
        }
        return $paths;
    }
}
