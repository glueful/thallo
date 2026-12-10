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
    /** What each literal path is called in a refusal, so an API or import error says which size. */
    private const NAMES = [
        'layout.min_height' => 'minimum height',
        'width' => 'width',
        'layout.content_width' => 'content width',
        'spacing.padding.top' => 'top padding',
        'spacing.padding.right' => 'right padding',
        'spacing.padding.bottom' => 'bottom padding',
        'spacing.padding.left' => 'left padding',
        'spacing.margin.top' => 'top margin',
        'spacing.margin.bottom' => 'bottom margin',
        'layout.gap.column' => 'column gap',
        'layout.gap.row' => 'row gap',
        'radius' => 'corner radius',
        'typography.size' => 'font size',
        'typography.line_height' => 'line height',
        'typography.letter_spacing' => 'letter spacing',
        'marker.size' => 'marker size',
        'gradient.from_opacity' => 'from opacity',
        'gradient.to_opacity' => 'fade-to opacity',
        'gradient.direction' => 'gradient angle',
        'gradient.from_stop' => 'blend start',
        'gradient.to_stop' => 'blend end',
        'overlay.direction' => 'overlay angle',
        'overlay.fade_end' => 'overlay fade end',
        'overlay.opacity' => 'overlay opacity',
        'overlay.to_opacity' => 'overlay fade-to opacity',
        'overlay.fade_start' => 'overlay fade start',
    ];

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
            $allowed = implode(', ', array_map(
                static fn (int|string $u): string => $u === '' ? 'a plain number' : (string) $u,
                array_keys($units),
            ));
            return [null, sprintf('a custom %s takes one of: %s', self::name($path), $allowed)];
        }
        $rounded = round((float) $number, 3);
        ['min' => $min, 'max' => $max] = $units[$unit];
        if ($rounded < $min || $rounded > $max) {
            return [null, rtrim(sprintf(
                'a custom %s must be between %s and %s %s',
                self::name($path),
                self::format($min),
                self::format($max),
                $unit,
            ))];
        }
        return [['type' => 'literal', 'number' => self::compact($rounded), 'unit' => $unit], null];
    }

    /** CSS text for a normalised literal: `420px`, `4.5rem`, `0.125em`, `1.4`, never exponent notation. */
    public static function css(array $literal): string
    {
        return self::format((float) $literal['number']) . $literal['unit'];
    }

    private static function name(string $path): string
    {
        return self::NAMES[$path] ?? 'value';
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
