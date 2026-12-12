<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Archive;

use Thallo\Render\Http\Controllers\RenderController;
use Thallo\Render\Templates\TemplatePolicy;
use Thallo\Render\Themes\ThemeCard;

/**
 * Which files a theme's zip may hold, by path alone, for an upload and a download alike. A path is
 * relative to the theme's folder, with `/` between its parts.
 */
final class ThemeArchiveRules
{
    /** Short enough for any disk, wherever the site keeps its themes. */
    private const MAX_LENGTH = 200;
    private const MAX_FOLDERS = 12;

    private const DOCUMENTS = ['md', 'txt'];
    private const DOCUMENT_NAMES = ['LICENSE', 'LICENCE', 'COPYING', 'NOTICE', 'OFL'];

    /** A server may run a file by any of its extensions, not only the last. */
    private const PHP = '/\.(?:php\d*|phps|phtml|pht|phar)(?:\.|\z)/i';

    /** @return ?string why a file may not be in a theme, to follow its name; null when it may */
    public static function refusal(string $path): ?string
    {
        return self::badPath($path) ?? self::badName($path) ?? self::badPlace($path);
    }

    /** Whether a file is left out without a word: hidden files, and what macOS adds for itself. */
    public static function passedOver(string $path): bool
    {
        foreach (explode('/', $path) as $part) {
            if ($part === '__MACOSX' || str_starts_with($part, '.')) {
                return true;
            }
        }
        return false;
    }

    /** Whether it is a template that only the default theme's copy of is ever used; left out, and said so. */
    public static function diskOnly(string $path): bool
    {
        $path = strtolower($path); // as a disk that ignores capitals would find it
        return str_starts_with($path, 'templates/')
            && isset(TemplatePolicy::DISK_ONLY_TEMPLATES[substr($path, strlen('templates/'))]);
    }

    /** @return ?string why a path is none that stays in its folder, whatever the file is */
    public static function badPath(string $path): ?string
    {
        $parts = explode('/', $path);
        if (in_array('..', $parts, true) || preg_match('~\A(?:/|[a-z]:)~i', $path) === 1) {
            return 'leads out of the theme\'s folder.';
        }
        foreach ($parts as $part) {
            // Some disks drop dots and spaces at the end of a name, which makes `.. ` climb as well.
            if (trim($part, '. ') === '') {
                return 'has an empty part in its path.';
            }
        }
        return null;
    }

    private static function badName(string $path): ?string
    {
        if (strlen($path) > self::MAX_LENGTH || substr_count($path, '/') > self::MAX_FOLDERS) {
            return 'has a path that is too long or has too many folders. It may have ' . self::MAX_LENGTH
                . ' characters and ' . self::MAX_FOLDERS . ' folders at most.';
        }
        if (preg_match('~\A[A-Za-z0-9._/-]+\z~', $path) !== 1) {
            return 'has a character in its name that is not allowed. Use only letters without accents, '
                . 'numbers, dots, hyphens and underscores.';
        }
        return preg_match(self::PHP, basename($path)) === 1 ? 'is a PHP file. A theme may not hold PHP.' : null;
    }

    private static function badPlace(string $path): ?string
    {
        if (str_starts_with($path, 'templates/')) {
            return str_ends_with($path, '.twig')
                ? null
                : 'is not a template. The templates folder may hold only .twig files.';
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $document = in_array($extension, self::DOCUMENTS, true)
            || in_array(basename($path), self::DOCUMENT_NAMES, true);
        if (str_starts_with($path, 'assets/')) {
            return $document || isset(RenderController::ASSET_MIME[$extension])
                ? null
                : 'is not a kind of file a theme may hold. The assets folder may hold styles, scripts, '
                    . 'images, fonts and text.';
        }
        // The screenshot's name is the theme's to choose, in theme.json.
        $atTop = $path === 'theme.json' || $document || isset(ThemeCard::SCREENSHOT_TYPES[$extension]);
        return $atTop && !str_contains($path, '/')
            ? null
            : 'is not part of a theme. A theme is a theme.json, a templates folder, an assets folder, a '
                . 'screenshot and its documentation.';
    }
}
