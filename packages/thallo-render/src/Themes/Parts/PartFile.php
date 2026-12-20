<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Parts;

use InvalidArgumentException;
use stdClass;
use Thallo\Render\Themes\Archive\ThemeArchiveRules;

/** Common format 1 rules. Keep JSON objects distinct from lists until the shape is checked. */
abstract class PartFile
{
    protected static function header(stdClass $file, array $allowed): void
    {
        if (($file->format ?? null) !== 1) {
            throw new InvalidArgumentException(is_int($file->format ?? null) && $file->format > 1
                ? 'This file was made for a newer Thallo.'
                : 'Set format to 1.');
        }
        self::keys($file, ['format', 'label', 'description', 'category', ...$allowed]);
        self::label($file);
        foreach (['description', 'category', 'icon', 'preview'] as $key) {
            if (isset($file->$key) && !is_string($file->$key)) {
                throw new InvalidArgumentException("{$key} must be text.");
            }
        }
    }

    protected static function label(stdClass $value): void
    {
        if (!is_string($value->label ?? null) || trim($value->label) === '') {
            throw new InvalidArgumentException('Give it a label.');
        }
    }

    protected static function keys(stdClass $value, array $allowed): void
    {
        foreach ($value as $key => $_) {
            if (!in_array($key, $allowed, true)) {
                throw new InvalidArgumentException("Unknown key {$key}.");
            }
        }
    }

    protected static function strings(mixed $value, string $key): array
    {
        if (!is_array($value) || count(array_filter($value, 'is_string')) !== count($value)) {
            throw new InvalidArgumentException("{$key} must be a list of strings.");
        }
        return $value;
    }

    protected static function object(mixed $value, string $key): array
    {
        // The editor also writes empty data and settings as [].
        if (!$value instanceof stdClass && $value !== []) {
            throw new InvalidArgumentException("{$key} must be an object.");
        }
        return self::arrays($value);
    }

    protected static function arrays(mixed $value): mixed
    {
        return is_object($value) || is_array($value) ? array_map(self::arrays(...), (array) $value) : $value;
    }

    public static function asset(mixed $path): bool
    {
        return is_string($path) && ThemeArchiveRules::refusal('assets/' . $path) === null;
    }

    protected static function portable(array $paths, string $prefix = ''): void
    {
        if ($paths !== []) {
            throw new InvalidArgumentException("{$prefix}{$paths[0]} contains an id that belongs to one site.");
        }
    }
}
