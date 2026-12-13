<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

/**
 * Text for an owner, made of what others wrote: a theme, or a workspace, may have anything in its name.
 */
final class ThemeText
{
    /** The most characters of one text that are shown. */
    private const LONGEST = 500;

    /** Signs that a reader does not see, or that change the order or the place of those around them. */
    private const UNSEEN = '/[\p{Cc}\p{Zl}\p{Zp}\x{061C}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}'
        . '\x{2060}-\x{206F}\x{FEFF}\x{FFF9}-\x{FFFB}\x{E0000}-\x{E007F}]+/u';

    /**
     * Every text in it on one line, not too long, and without what cannot be seen.
     *
     * @template T
     * @param T $shown
     * @param list<string> $folders places on the server's disk, left out where a text names one
     * @return T
     */
    public static function plain(mixed $shown, array $folders = []): mixed
    {
        return self::clean($shown, $folders === [] ? null : self::places($folders));
    }

    private static function clean(mixed $shown, ?string $places): mixed
    {
        if (is_array($shown)) {
            return array_map(static fn (mixed $value): mixed => self::clean($value, $places), $shown);
        }
        if (!is_string($shown)) {
            return $shown;
        }
        $text = $places === null ? $shown : (string) preg_replace($places, '', $shown);
        $text = trim((string) preg_replace([self::UNSEEN, '/ {2,}/'], ' ', mb_scrub($text, 'UTF-8')));
        return mb_strlen($text, 'UTF-8') > self::LONGEST
            ? mb_substr($text, 0, self::LONGEST - 1, 'UTF-8') . '…'
            : $text;
    }

    /** @param list<string> $folders */
    private static function places(array $folders): string
    {
        $paths = array_filter([...$folders, ...array_map(realpath(...), $folders)]);
        return '~(?<![\w.-])(?:' . implode('|', array_map(
            static fn (string $path): string => preg_quote($path, '~'),
            $paths,
        )) . ')(?:/|(?![\w.-]))~';
    }
}
