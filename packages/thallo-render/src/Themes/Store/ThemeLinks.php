<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * Which other themes have something of theirs in a theme's folder, by a link: they would lose it with the
 * theme. A theme may be a link as a whole, or have one anywhere in it, such as its templates/, and a link may
 * lead to a folder that has another.
 *
 * Only what a site is served of a theme counts: its templates/ and assets/, its theme.json and the stylesheets
 * that names. What else is beside them, such as a node_modules, is nobody's loss.
 *
 * Each link is followed as the system does, step by step, and the steps are compared by what they are on the
 * disk. Where the theme is itself a link, that link is what is looked for: what it leads to stays.
 *
 * What cannot be read is never taken for nothing: it is in the list as well.
 */
final class ThemeLinks
{
    /** The most files and folders of one theme that are looked at. One that links to the whole server ends it. */
    private const MOST = 300_000;

    /** As the system has it: what takes more steps leads nowhere. */
    private const MOST_LINKS = 40;

    private readonly string $themesDir;

    /** @var array<string,true> what is looked for, by what it is on the disk */
    private array $sought = [];
    /** @var array<string,true> the folders of the theme at hand that were looked through */
    private array $seen = [];
    private int $looked = 0;
    /** @var list<string> its links that lead to what is looked for; '': itself */
    private array $found = [];
    /** Why nobody can tell about the rest of it; null: nothing is in the way. */
    private ?string $unclear = null;

    public function __construct(string $themesDir, private readonly int $most = self::MOST)
    {
        $this->themesDir = rtrim($themesDir, '/');
    }

    /**
     * @param string $name the theme's, in small letters
     * @param string $renderTheme what RENDER_THEME says: a theme, or a path from themes/ to one outside
     * @param bool $withFolder false: only its versions are looked for, and what has its name in themes/ is another
     * @return list<string> one sentence for the owner of each theme; none: no other needs it
     */
    public function into(string $name, string $renderTheme, bool $withFolder = true): array
    {
        clearstatcache(true);
        $this->sought = [];
        $themesDir = realpath($this->themesDir);
        $entries = $themesDir === false ? false : @scandir($themesDir);
        if ($themesDir === false || $entries === false) {
            return ['The themes folder on the server cannot be read, so nobody can tell which themes need this one.'];
        }
        $installed = realpath("{$themesDir}/.installed");
        $versions = $installed === false ? [] : @scandir($installed);
        if ($versions === false) {
            return ['The folder "themes/.installed" on the server cannot be read, so nobody can tell which themes '
                . 'need this one.'];
        }
        $others = [];
        foreach ([[$themesDir, $entries, false], [(string) $installed, $versions, true]] as [$dir, $all, $isStore]) {
            foreach ($all as $entry) {
                $path = "{$dir}/{$entry}";
                if (strtolower($entry) === $name && ($withFolder || $isStore)) {
                    $this->sought[(string) self::identity($path)] = true;
                } elseif ($entry[0] !== '.' && (is_link($path) || is_dir($path))) {
                    $theme = ':' . strtolower($entry); // `:` so that a name made of digits stays a text
                    $others[$theme][0] ??= "\"{$entry}\"";
                    $others[$theme][1][] = [$dir, $entry, $isStore];
                }
            }
        }
        if (!in_array($renderTheme, ['', 'default'], true) && !isset($others[':' . strtolower($renderTheme)])) {
            // Followed as it is given, also where it leads by this folder to another theme.
            $others[] = ['The theme that RENDER_THEME names on the server', [[$themesDir, $renderTheme, false]]];
        }
        return array_values(array_filter(array_map(
            fn (array $theme): ?string => $this->ofTheme($theme[0], $theme[1]),
            $others,
        )));
    }

    /**
     * @param string $theme what the owner knows it by
     * @param list<array{string, string, bool}> $places a folder with no link in it, the way from there, and
     *        whether that is to its versions, or else to the theme
     * @return ?string null: it needs nothing
     */
    private function ofTheme(string $theme, array $places): ?string
    {
        $this->seen = $this->found = [];
        $this->looked = 0;
        $this->unclear = null;
        foreach ($places as [$dir, $path, $isStore]) {
            $end = $this->end($dir, $path, '');
            if ($end === null || !$isStore) {
                $end === null ?: $this->lookThrough($end);
                continue;
            }
            $versions = @scandir($end);
            if ($versions === false) {
                $this->unclear ??= $this->cannotBeRead('');
            }
            foreach (array_filter($versions ?: [], ThemeRecord::isId(...)) as $version) {
                $version = $this->end($end, $version, '');
                $version === null ?: $this->lookThrough($version);
            }
        }
        if ($this->found === []) {
            return $this->unclear === null ? null : "{$theme} {$this->unclear} whether it needs this theme.";
        }
        $more = count($this->found) - 1;
        return $theme
            . ($this->found[0] === ''
                ? ' is a link that leads into its folder'
                : " has a link that leads into its folder (\"{$this->found[0]}\")")
            . ($more > 0 ? ", and {$more} more." : '.');
    }

    /** @param string $root of a theme, or of one version, with no link in it */
    private function lookThrough(string $root): void
    {
        $waiting = [];
        foreach (array_reverse(['templates', 'assets', 'theme.json', ...$this->stylesheetsIn($root)]) as $part) {
            $waiting[] = [$root, $part, $part];
        }
        while ($waiting !== [] && $this->looked <= $this->most) {
            [$dir, $path, $shown] = array_pop($waiting);
            $end = $this->end($dir, $path, $shown);
            if ($end === null || !@is_dir($end)) {
                continue;
            }
            $identity = (string) self::identity($end);
            if (isset($this->seen[$identity])) {
                continue;
            }
            $this->seen[$identity] = true;
            $entries = @scandir($end);
            if ($entries === false) {
                $this->unclear ??= $this->cannotBeRead($shown);
                continue;
            }
            $this->looked += count($entries) - 2;
            if ($this->looked > $this->most) {
                $this->unclear = "has, or links to, so many files (\"{$shown}\") that nobody can tell";
                return;
            }
            foreach (array_reverse($entries) as $entry) {
                $full = "{$end}/{$entry}";
                if ($entry !== '.' && $entry !== '..' && (is_link($full) || is_dir($full))) {
                    $waiting[] = [$end, $entry, "{$shown}/{$entry}"];
                }
            }
        }
    }

    /**
     * Those beside its assets/, which are looked through anyway.
     *
     * @return list<string>
     */
    private function stylesheetsIn(string $root): array
    {
        $json = @is_file("{$root}/theme.json") ? @file_get_contents("{$root}/theme.json") : '';
        if ($json === false) {
            $this->unclear ??= $this->cannotBeRead('theme.json');
            return [];
        }
        $all = json_decode($json, true);
        $listed = is_array($all) && is_array($all['stylesheets'] ?? null) ? $all['stylesheets'] : [];
        return array_values(array_filter($listed, static fn (mixed $path): bool => is_string($path)
            && $path !== '' && !str_contains($path, '..') && preg_match('~\A(/|assets/|templates/)~', $path) !== 1));
    }

    /**
     * As {@see follow()}, and keeps what it finds.
     *
     * @return ?string null: there is nothing to look through
     */
    private function end(string $dir, string $path, string $shown): ?string
    {
        $end = $this->follow($dir, $path);
        if ($end === true) {
            $this->found[] = $shown;
        } elseif ($end === null) {
            $this->unclear ??= $this->cannotBeRead($shown);
        }
        return is_string($end) ? $end : null;
    }

    private function cannotBeRead(string $shown): string
    {
        return 'has something that cannot be read' . ($shown === '' ? '' : " (\"{$shown}\")") . ', so nobody can tell';
    }

    /**
     * Goes the way to a file or a folder.
     *
     * @param string $at where it starts, with no link in it
     * @return string|bool|null where it ends, with no link in it; true: it passes what is looked for; false:
     *         there is nothing; null: a folder on the way does not say what is in it
     */
    private function follow(string $at, string $path): string|bool|null
    {
        $start = "{$at}/{$path}";
        $links = 0;
        $isHidden = false;
        $steps = explode('/', $path);
        while ($steps !== []) {
            $step = array_shift($steps);
            if ($step === '' || $step === '.') {
                continue;
            }
            if ($step === '..') {
                $at = rtrim(dirname($at), '/');
                continue;
            }
            $next = "{$at}/{$step}";
            $identity = self::identity($next);
            if ($identity === null && (string) ini_get('open_basedir') !== '') {
                // PHP may not look at it here, and goes through it all the same.
                $isHidden = true;
            } elseif ($identity === null) {
                return is_dir("{$at}/") && !is_executable("{$at}/") ? null : false;
            } elseif (isset($this->sought[$identity])) {
                return true;
            }
            if ($identity === null || !is_link($next)) {
                $at = $next;
                continue;
            }
            $target = @readlink($next);
            if ($target === false) {
                return null;
            }
            if (++$links > self::MOST_LINKS) {
                return false;
            }
            $at = str_starts_with($target, '/') ? '' : $at;
            array_unshift($steps, ...explode('/', $target));
        }
        if ($isHidden) {
            $end = @realpath($start);
            return $end === false ? false : ($end === $at ? $at : null);
        }
        return $at === '' ? '/' : $at;
    }

    /** @return ?string what is there on the disk, a link itself and not what it leads to; null: nothing is seen */
    private static function identity(string $path): ?string
    {
        $is = @lstat($path);
        return $is === false ? null : "{$is['dev']}:{$is['ino']}";
    }
}
