<?php

declare(strict_types=1);

namespace Thallo\Render\Style;

use Thallo\Contracts\Style\LiteralValue;
use Thallo\Contracts\Style\StyleSchema;

/**
 * Draws an element's gradient from all of its style sources at once (gradient backgrounds spec).
 * One element can carry several sources — a parent block's part beneath it, its own target, the
 * targets drawn on it after that (Navigation's current page link is the item's section plus the
 * current page's) — and each reports the gradient settings it states, undrawn. They combine per
 * setting, the highest source that states one winning, a reset included; only then is it decided
 * whether a gradient draws, in which direction, and whether Background Opacity steps aside.
 */
final class GradientComposer
{
    /** The variables the drawing rule reads, besides the angle. */
    private const VARIABLE_PATHS = [
        'gradient.from_opacity', 'gradient.to_opacity', 'gradient.from_stop', 'gradient.to_stop',
    ];

    /**
     * The sources' classes and variables, lowest source first, with the gradient drawn on top.
     * Attributes are not combined: the caller decides which source's attributes the element takes.
     *
     * @param list<ElementStyle> $sources
     */
    public static function compose(array $sources): ElementStyle
    {
        $classes = [];
        $variables = [];
        $opacity = [];
        $settings = [];
        foreach ($sources as $source) {
            $classes = [...$classes, ...$source->classes];
            $variables = [...$variables, ...$source->variables];
            $opacity = [...$opacity, ...$source->opacityClasses];
            foreach ($source->gradient as $path => $value) {
                $settings[$path] = $value;
            }
        }
        $to = $settings['gradient.to'] ?? null;
        if (!is_array($to) || !is_string($to['value'] ?? null)) {
            return new ElementStyle($classes, $variables);
        }
        // Drawing the gradient: Background Opacity's class steps aside, whichever source set it.
        $classes = array_values(array_filter(
            $classes,
            static fn (string $class): bool => !in_array($class, $opacity, true),
        ));
        $classes[] = ClassNames::for('gradient.to', $to['value']);
        $direction = $settings['gradient.direction'] ?? null;
        if (($direction['type'] ?? null) === 'literal') {
            $classes[] = ClassNames::for('gradient.direction', 'custom');
            $variables[StyleCompiler::customVariable('gradient.direction', 'base')] = LiteralValue::css($direction);
        } else {
            $choice = $direction['value'] ?? null;
            $choices = StyleSchema::property('gradient.direction')?->choices ?? [];
            $classes[] = ClassNames::for('gradient.direction', in_array($choice, $choices, true) ? $choice : 'down');
        }
        foreach (self::VARIABLE_PATHS as $path) {
            $value = $settings[$path] ?? null;
            if (($value['type'] ?? null) === 'literal') {
                $variables[StyleCompiler::customVariable($path, 'base')] = LiteralValue::css($value);
            }
        }
        return new ElementStyle($classes, $variables);
    }
}
