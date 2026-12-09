<?php

declare(strict_types=1);

namespace Thallo\Render\Style;

/**
 * What one element carries from its style sources (custom style values spec §3.4): its utility
 * classes, the custom-length variables those classes read, and the attributes its target owns. One
 * resolution produces all three, so a `custom` class never arrives without its variable.
 */
final readonly class ElementStyle
{
    /**
     * @param list<string> $classes
     * @param array<string,string> $variables custom variable => CSS length, in emission order
     * @param array<string,string> $attributes
     * @param array<string, array<string,mixed>|null> $gradient the gradient settings this source
     *        states, undrawn (gradient backgrounds spec): path => its resolved value, or null for a
     *        reset; a path it says nothing about is absent. GradientComposer draws them once the
     *        element's sources are combined.
     * @param list<string> $opacityClasses the Background Opacity classes among `$classes`, which an
     *        active gradient takes away
     */
    public function __construct(
        public array $classes = [],
        public array $variables = [],
        public array $attributes = [],
        public array $gradient = [],
        public array $opacityClasses = [],
    ) {
    }

    /** The `style` attribute's value, `--t-custom-pt:12px;--t-custom-pt-md:2rem`; '' when none. */
    public function styleAttribute(): string
    {
        $out = [];
        foreach ($this->variables as $name => $value) {
            $out[] = $name . ':' . $value;
        }
        return implode(';', $out);
    }
}
