<?php

declare(strict_types=1);

namespace Thallo\Render\Style;

use Thallo\Contracts\Style\LiteralValue;
use Thallo\Contracts\Style\StyleSchema;

/**
 * Custom style values spec §3.4.2, §4: a custom length is taken out of a cascade layer before the
 * cascade resolves — every one where the element cannot carry its variable, an invalid one
 * anywhere — so the layer behaves as if it never set the property and the next layer down, or the
 * theme, shows through. The palette's unavailable brand colours work the same way.
 */
final class LiteralAvailability
{
    /**
     * The style record without the literals at one property path that may not be drawn.
     *
     * @param array<string,mixed> $style
     * @param bool $keepValid true where the element carries its variables: a literal that passes
     *        today's rules for the path stays; false removes every literal
     * @return array<string,mixed>
     */
    public static function strip(array $style, string $path, bool $keepValid): array
    {
        $parts = explode('.', $path);
        $last = (string) array_pop($parts);
        $node = &$style;
        foreach ($parts as $part) {
            if (!isset($node[$part]) || !is_array($node[$part])) {
                return $style;
            }
            $node = &$node[$part];
        }
        if (!isset($node[$last]) || !is_array($node[$last])) {
            return $style;
        }
        if (isset($node[$last]['type'])) {
            if (self::drop($node[$last], $path, $keepValid)) {
                unset($node[$last]);
            }
            return $style;
        }
        foreach (StyleSchema::BREAKPOINTS as $bp) {
            $value = $node[$last][$bp] ?? null;
            if (is_array($value) && self::drop($value, $path, $keepValid)) {
                unset($node[$last][$bp]);
            }
        }
        return $style;
    }

    /** @param array<string,mixed> $typed */
    private static function drop(array $typed, string $path, bool $keepValid): bool
    {
        if (($typed['type'] ?? null) !== 'literal') {
            return false;
        }
        return !$keepValid || LiteralValue::check($path, $typed)[0] === null;
    }
}
