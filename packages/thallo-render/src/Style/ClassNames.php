<?php

declare(strict_types=1);

namespace Thallo\Render\Style;

/**
 * The one place a managed setting becomes a class name (visual builder spec §2.4). Utility
 * classes are the compiler's delivery mechanism, never the stored model: documents carry
 * typed settings and only this class knows `t-pt-lg`. Breakpoint variants are prefixed
 * (`md:t-pt-lg`, escaped `md\:t-pt-lg` in CSS); a reset is `t-pt-reset`.
 */
final class ClassNames
{
    /** property path => class stem */
    public const STEMS = [
        'spacing.padding.top' => 'pt',
        'spacing.padding.right' => 'pr',
        'spacing.padding.bottom' => 'pb',
        'spacing.padding.left' => 'pl',
        'spacing.margin.top' => 'mt',
        'spacing.margin.bottom' => 'mb',
        'width' => 'w',
        'alignment.text' => 'text',
        'alignment.content' => 'content',
        'alignment.self' => 'self',
        'typography.size' => 'size',
        'typography.weight' => 'weight',
        'visibility' => 'vis',
        'shadow' => 'shadow',
        'radius' => 'radius',
        'colors.surface' => 'bg',
        'colors.text' => 'fg',
        'colors.border' => 'bc',
        'border.width' => 'bw',
        'border.style' => 'bs',
        // Layout (container-layout spec §3.2).
        'layout.display' => 'display',
        'layout.direction' => 'dir',
        'layout.wrap' => 'wrap',
        'layout.align_items' => 'items',
        'layout.columns' => 'cols',
        'layout.gap.column' => 'gapx',
        'layout.gap.row' => 'gapy',
        'layout.content_width' => 'cw',
        'layout.gutter' => 'gutter',
        'layout.min_height' => 'minh',
        'layout.overflow' => 'overflow',
        'layout.span' => 'span',
        'layout.basis' => 'basis',
        'layout.grow' => 'grow',
        'layout.shrink' => 'shrink',
        'layout.align_self' => 'aself',
        'marker.radius' => 'mradius',
        'marker.shadow' => 'mshadow',
        'tabs.bar_radius' => 'barradius',
        'tabs.tab_radius' => 'tabradius',
        'aside.padding.top' => 'apadt',
        'aside.padding.right' => 'apadr',
        'aside.padding.bottom' => 'apadb',
        'aside.padding.left' => 'apadl',
        'aside.surface' => 'abg',
        'logos.height' => 'logoh',
        'logos.max_width' => 'logow',
        'typography.style' => 'fstyle',
        'footer.divider_color' => 'fdivc',
        'footer.divider_width' => 'fdivw',
        'footer.divider_style' => 'fdivs',
        'border.sides' => 'bsides',
        'corners' => 'corners',
        'colors.surface_opacity' => 'bgo',
        // Settings version 26 (gradient backgrounds spec): Fade to and the direction carry classes;
        // the opacities and stops are variables only, their stems naming them.
        'gradient.to' => 'gto',
        'gradient.from_opacity' => 'gfop',
        'gradient.to_opacity' => 'gtop',
        'gradient.direction' => 'gdir',
        'gradient.from_stop' => 'gfs',
        'gradient.to_stop' => 'gts',
        'backdrop.blur' => 'blur',
        'typography.line_height' => 'leading',
        // The typeface (block typeface spec §3.3): `t-font-serif`, `t-font-<id>`, `t-font-reset`.
        'typography.family' => 'font',
        'typography.letter_spacing' => 'tracking',
        'typography.transform' => 'case',
        'typography.decoration' => 'decor',
        'motion.entrance' => 'enter',
        'motion.duration' => 'enterdur',
        'motion.delay' => 'enterdelay',
        'motion.repeat' => 'enterrepeat',
        'motion.stagger' => 'stagger',
        'motion.ken_burns' => 'kenburns',
        // The element's opacity, and the hover state (hover state spec §4.1): `t-hover-bg-accent`.
        'opacity' => 'opacity',
        'hover.colors.text' => 'hover-fg',
        'hover.colors.surface' => 'hover-bg',
        'hover.colors.border' => 'hover-bc',
        'hover.opacity' => 'hover-opacity',
        'hover.typography.weight' => 'hover-weight',
        'hover.typography.decoration' => 'hover-decor',
        // A Feature's marker and the space after it (settings version 16).
        'marker.color' => 'mcolor',
        'marker.background' => 'mbg',
        'marker.size' => 'msize',
        'feature.gap' => 'fgap',
        // Where a Feature's marker sits against its text (settings version 17).
        'feature.align' => 'falign',
        // The room inside a Feature's marker (settings version 20).
        'marker.padding' => 'mpad',
        // Where an item sits in its row, which side of it takes the row's free space, and a menu
        // button's icon size (settings version 21).
        'layout.order' => 'order',
        'layout.push' => 'push',
        'menu_button.size' => 'mbsize',
        'overlay.tone' => 'ovtone',
        'overlay.opacity' => 'ovopacity',
        'overlay.color' => 'ovcolor',
        'overlay.fade' => 'ovfade',
        'overlay.direction' => 'ovdir',
        'overlay.fade_end' => 'ovend',
        'overlay.to' => 'ovto',
        'overlay.to_opacity' => 'ovtoopacity',
        'overlay.fade_start' => 'ovstart',
    ];

    /**
     * `spacing.lg` → `lg`; a choice value stays itself, except that a fraction becomes a class-safe
     * name: `layout.basis` `1/3` → `1-3`.
     */
    public static function valueName(string $value): string
    {
        $pos = strrpos($value, '.');
        $name = $pos === false ? $value : substr($value, $pos + 1);
        return str_replace('/', '-', $name);
    }

    /** The class for a property, a token or choice value, and a breakpoint. */
    public static function for(string $property, string $value, string $breakpoint = 'base'): string
    {
        $stem = self::STEMS[$property] ?? throw new \InvalidArgumentException("unknown managed property {$property}");
        $class = 't-' . $stem . '-' . self::valueName($value);
        return $breakpoint === 'base' ? $class : $breakpoint . ':' . $class;
    }

    /** A typeface's utility: `t-font-serif`, `t-font-<library id>` (never a display name). */
    public static function forFont(string $id): string
    {
        return 't-font-' . $id;
    }

    public static function reset(string $property, string $breakpoint = 'base'): string
    {
        return self::for($property, 'reset', $breakpoint);
    }

    /** The CSS selector for a class (the breakpoint colon escaped). */
    public static function selector(string $class): string
    {
        return '.' . str_replace(':', '\\:', $class);
    }
}
