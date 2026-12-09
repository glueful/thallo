<?php

declare(strict_types=1);

namespace Thallo\Contracts\Style;

/**
 * A custom length (custom style values spec §1): `{type: literal, number, unit}`. The one rule set
 * for writes (the settings validator) and reads (the renderer), so a stored value that would not
 * be accepted today — another property's unit, out of bounds, a path that never took one — is
 * never drawn.
 */
final class LiteralValue
{
    /**
     * @return array{0: array{type: string, number: int|float, unit: string}|null, 1: string|null}
     *         the normalised value and null, or null and why not
     */
    public static function check(string $path, mixed $value): array
    {
        $units = StyleSchema::literalUnits($path);
        if ($units === null) {
            return [null, 'does not take a custom value'];
        }
        if (!is_array($value) || ($value['type'] ?? null) !== 'literal') {
            return [null, 'must be a custom value {type: "literal", number, unit}'];
        }
        $extra = array_diff(array_keys($value), ['type', 'number', 'unit']);
        if ($extra !== []) {
            return [null, 'a custom value has only type, number and unit'];
        }
        $number = $value['number'] ?? null;
        if (!is_int($number) && !is_float($number)) {
            return [null, 'a custom value\'s number must be a number'];
        }
        if (!is_finite((float) $number)) {
            return [null, 'a custom value\'s number must be finite'];
        }
        $unit = $value['unit'] ?? null;
        if (!is_string($unit) || !isset($units[$unit])) {
            return [null, sprintf('a custom value takes one of: %s', implode(', ', array_keys($units)))];
        }
        $rounded = round((float) $number, 3);
        ['min' => $min, 'max' => $max] = $units[$unit];
        if ($rounded < $min || $rounded > $max) {
            return [null, sprintf('must be between %s and %s %s', self::format($min), self::format($max), $unit)];
        }
        return [['type' => 'literal', 'number' => self::compact($rounded), 'unit' => $unit], null];
    }

    /** CSS text for a normalised literal: `420px`, `4.5rem`, `0.125em`, never exponent notation. */
    public static function css(array $literal): string
    {
        return self::format((float) $literal['number']) . $literal['unit'];
    }

    /** A whole number stored as an int, `-0` as `0`. */
    private static function compact(float $number): int|float
    {
        if ($number == 0.0) {
            return 0;
        }
        return floor($number) === $number && abs($number) < PHP_INT_MAX ? (int) $number : $number;
    }

    private static function format(float $number): string
    {
        if ($number == 0.0) {
            return '0';
        }
        return rtrim(rtrim(number_format($number, 3, '.', ''), '0'), '.');
    }
}
