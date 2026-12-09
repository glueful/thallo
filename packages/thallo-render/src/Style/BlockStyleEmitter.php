<?php

declare(strict_types=1);

namespace Thallo\Render\Style;

use Thallo\Contracts\Fonts\FontLibrarySnapshotView;
use Thallo\Contracts\Style\CascadeResolver;
use Thallo\Contracts\Style\FontStacks;
use Thallo\Contracts\Style\LiteralValue;
use Thallo\Contracts\Style\Palette;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Contracts\Style\StyleTargets;

/**
 * Turns a block's typed settings into what a template emits per target (visual builder spec
 * §2.5): the utility classes for every managed property the target owns, one per breakpoint the
 * cascade declares exactly (the compiled artifact is mobile-first, so an inherited value needs
 * no class), the author's own classes when the target owns `advanced.css_classes`, and only the
 * attributes the target owns. The resolver decides; this class only names classes.
 */
final class BlockStyleEmitter
{
    public function __construct(private readonly CascadeResolver $resolver = new CascadeResolver())
    {
    }

    /**
     * @param array<string,mixed> $settings the block's `settings`
     * @param list<array{id: string, style: array<string,mixed>}> $classDefinitions ordered style classes
     * @param FontLibrarySnapshotView|null $fonts the render's font library snapshot: how a winning
     *        typeface ID resolves (block typeface spec §3.3); without one, only built-ins resolve
     * @param Palette|null $palette the render's palette: a colour naming an unconfigured brand slot
     *        contributes nothing (custom palette spec §3.2); without one, nothing is filtered
     * @param bool $hover false leaves out the hover state: an element that is not a link this render
     *        (a Rich text block without one) has no look under the pointer, whatever is set
     * @return list<string>
     */
    public function classesFor(
        array $settings,
        StyleTargets $targets,
        string $target,
        array $classDefinitions = [],
        ?FontLibrarySnapshotView $fonts = null,
        ?Palette $palette = null,
        bool $hover = true,
    ): array {
        // No variables can reach this element: its custom lengths are not drawn (custom style values
        // spec §3.4.2), so the layer beneath shows through.
        return $this->emit($settings, $targets, $target, $classDefinitions, $fonts, $palette, $hover, false)
            ->classes;
    }

    /**
     * The element's classes, custom-length variables and attributes from one resolution (custom
     * style values spec §3.4): what `style_element()` writes. Parameters as {@see classesFor()}.
     *
     * @param array<string,mixed> $settings
     * @param list<array{id: string, style: array<string,mixed>}> $classDefinitions
     */
    public function elementFor(
        array $settings,
        StyleTargets $targets,
        string $target,
        array $classDefinitions = [],
        ?FontLibrarySnapshotView $fonts = null,
        ?Palette $palette = null,
        bool $hover = true,
    ): ElementStyle {
        $emitted = $this->emit($settings, $targets, $target, $classDefinitions, $fonts, $palette, $hover, true);
        return new ElementStyle(
            $emitted->classes,
            $emitted->variables,
            $this->attrsFor($settings, $targets, $target),
            $emitted->gradient,
            $emitted->opacityClasses,
        );
    }

    /** CSS for a stored custom length at a path, or null when today's rules for the path refuse it. */
    public static function serialise(string $path, array $literal): ?string
    {
        $clean = LiteralValue::check($path, $literal)[0];
        return $clean === null ? null : LiteralValue::css($clean);
    }

    /**
     * @param array<string,mixed> $settings
     * @param list<array{id: string, style: array<string,mixed>}> $classDefinitions
     * @param bool $literals whether the element carries custom-length variables
     */
    private function emit(
        array $settings,
        StyleTargets $targets,
        string $target,
        array $classDefinitions,
        ?FontLibrarySnapshotView $fonts,
        ?Palette $palette,
        bool $hover,
        bool $literals,
    ): ElementStyle {
        $classes = [];
        $variables = [];
        $gradient = [];
        $opacityClasses = [];
        if ($targets->isPart($target)) {
            // A part's own record and capabilities (a links block's links); the block's style
            // classes are the block's, and never reach a part.
            $parts = is_array($settings['parts'] ?? null) ? $settings['parts'] : [];
            $instance = is_array($parts[$target] ?? null) ? $parts[$target] : [];
            $paths = array_values(array_filter(
                array_keys(StyleSchema::properties()),
                static fn (string $path): bool => $targets->partCapabilities($target)->allows($path),
            ));
            $classDefinitions = [];
        } else {
            $instance = is_array($settings['style'] ?? null) ? $settings['style'] : [];
            $paths = $targets->stylePathsFor($target);
        }
        foreach ($paths as $path) {
            $def = StyleSchema::property($path);
            if ($def === null || (!$hover && StyleSchema::restingPathOf($path) !== null)) {
                continue;
            }
            // A gradient is drawn only through style_element() (gradient backgrounds spec): the
            // legacy helper draws none of it, so the ordinary Background shows.
            $isGradient = in_array($path, StyleSchema::GRADIENT_PATHS, true);
            if ($isGradient && !$literals) {
                continue;
            }
            // An unavailable brand colour is taken out of every layer first (custom palette spec §3.2),
            // so the next layer down shows through; by-value locals, so no other path sees it.
            if ($palette !== null && $def->tokenDomain === 'color') {
                $instance = PaletteAvailability::strip($instance, $path, $palette);
                foreach ($classDefinitions as $i => $class) {
                    $classDefinitions[$i]['style'] = PaletteAvailability::strip(
                        (array) ($class['style'] ?? []),
                        $path,
                        $palette,
                    );
                }
            }
            // A custom length is drawn only on an element that carries its variable, and only when
            // today's rules for the path accept it (custom style values spec §3.4.2, §4).
            // A path that never took one refuses it here too.
            $instance = LiteralAvailability::strip($instance, $path, $literals);
            foreach ($classDefinitions as $i => $class) {
                $classDefinitions[$i]['style'] = LiteralAvailability::strip(
                    (array) ($class['style'] ?? []),
                    $path,
                    $literals,
                );
            }
            $resolved = $this->resolver->resolve($path, $classDefinitions, $instance, $def);
            // A gradient setting is reported, not drawn: whether a gradient draws is decided once
            // the element's sources are combined (GradientComposer). None is per screen size.
            if ($isGradient) {
                $base = $resolved['base'] ?? null;
                if ($base !== null && $base->state !== 'theme-default') {
                    $gradient[$path] = $base->state === 'reset' ? null : $base->value;
                }
                continue;
            }
            $before = count($classes);
            // Layout is emitted RESOLVED: a class at every breakpoint the property resolves to a
            // value or a reset, not only where it is declared (container-layout spec §3.3). The
            // compiled rules for dormancy and for span pairing read the parent's mode and track
            // count at each breakpoint, so a breakpoint that inherited its state must still carry
            // a class. Every other property keeps exact-only emission: its cascade is the CSS
            // media order.
            $resolvedEmission = self::emitsResolved($path);
            foreach ($resolved as $breakpoint => $resolution) {
                if (!$resolution->exact && !($resolvedEmission && $resolution->state !== 'theme-default')) {
                    continue;
                }
                if (($resolution->value['type'] ?? null) === 'literal') {
                    $classes[] = ClassNames::for($path, 'custom', $breakpoint);
                    $variable = StyleCompiler::customVariable($path, $breakpoint);
                    $variables[$variable] = LiteralValue::css($resolution->value);
                    continue;
                }
                $value = (string) ($resolution->value['value'] ?? '');
                $classes[] = match (true) {
                    $resolution->state === 'reset' => ClassNames::reset($path, $breakpoint),
                    $path === 'typography.family' => self::fontClass($value, $fonts),
                    default => ClassNames::for($path, $value, $breakpoint),
                };
            }
            if ($path === 'colors.surface_opacity') {
                $opacityClasses = [...$opacityClasses, ...array_slice($classes, $before)];
            }
            // A container that declares no track count still needs a track class at every
            // breakpoint: a span pairs with it, and `auto` is the default track state (one track).
            // A target whose theme gives it tracks of its own (declared `defaults.columns`: the
            // Product list's adaptive grid, type layouts plan C2) takes `theme` instead, whose rule
            // declares nothing, so the theme's tracks are not overridden by `auto`'s `none`.
            if ($path === 'layout.columns') {
                $state = isset($targets->defaults($target)['columns']) ? 'theme' : 'auto';
                foreach ($resolved as $breakpoint => $resolution) {
                    if ($resolution->state === 'theme-default') {
                        $classes[] = ClassNames::for($path, $state, $breakpoint);
                    }
                }
            }
        }
        if (in_array('advanced.css_classes', $targets->advancedPathsFor($target), true)) {
            foreach ((array) ($settings['advanced']['css_classes'] ?? []) as $name) {
                if (is_string($name) && $name !== '') {
                    $classes[] = $name;
                }
            }
        }
        return new ElementStyle($classes, $variables, [], $gradient, $opacityClasses);
    }

    /**
     * The winning typeface's utility: a built-in or a current library family its own; an ID the
     * library does not hold as current — removed, purged, another workspace's — `t-font-inherit`,
     * so the target takes its parent's family and synthesis while the document keeps the ID.
     */
    private static function fontClass(string $id, ?FontLibrarySnapshotView $fonts): string
    {
        $resolution = $fonts?->resolution($id)
            ?? ($id === 'theme' || FontStacks::named($id) !== null ? 'builtin' : 'missing');
        return ClassNames::forFont($resolution === 'missing' ? 'inherit' : $id);
    }

    /** Which properties are emitted at every breakpoint they resolve (spec §3.3). */
    private static function emitsResolved(string $path): bool
    {
        $def = StyleSchema::property($path);
        return $def !== null && ($def->group === 'layout' || $def->group === 'layout.item'
            || $path === 'alignment.content');
    }

    /**
     * @param array<string,mixed> $settings
     * @return array<string, string> attribute name => raw value (unescaped), in emission order
     */
    public function attrsFor(array $settings, StyleTargets $targets, string $target): array
    {
        $attrs = [];
        $advanced = is_array($settings['advanced'] ?? null) ? $settings['advanced'] : [];
        foreach ($targets->advancedPathsFor($target) as $path) {
            switch ($path) {
                case 'advanced.anchor':
                    if (is_string($advanced['anchor'] ?? null) && $advanced['anchor'] !== '') {
                        $attrs['id'] = $advanced['anchor'];
                    }
                    break;
                case 'advanced.attributes':
                    foreach ((array) ($advanced['attributes'] ?? []) as $name => $value) {
                        if (is_string($name) && str_starts_with($name, 'data-') && is_scalar($value)) {
                            $attrs[$name] = (string) $value;
                        }
                    }
                    break;
                case 'advanced.accessibility.label':
                    $label = $advanced['accessibility']['label'] ?? null;
                    if (is_string($label) && $label !== '') {
                        $attrs['aria-label'] = $label;
                    }
                    break;
            }
        }
        return $attrs;
    }
}
