<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * Which other themes have something of theirs in a theme's folder, by a link: they would lose it with the
 * theme. A theme may be a link as a whole, or have one anywhere in it, such as its templates/, and a link may
 * lead to a folder that has another.
 *
 * Each link is followed as the system does, step by step, and the steps are compared by what they are on the
 * disk. Where the theme is itself a link, that link is what is looked for: what it leads to stays.
 *
 * What cannot be read is never taken for nothing: it is in the list as well.
 */
final class ThemeLinks
{
    /** The most files and folders that are looked at. A theme that links to the whole server ends it. */
    private const MOST = 300_000;

    /** As the system has it: what takes more steps leads nowhere. */
    private const MOST_LINKS = 40;

    private readonly string $themesDir;

    /** @var array<string,true> what is looked for, by what it is on the disk */
    private array $sought = [];
    /** @var array<string,true> the folders that were looked through */
    private array $seen = [];
    private int $looked = 0;

    public function __construct(string $themesDir)
    {
        $this->themesDir = rtrim($themesDir, '/');
    }

    /**
     * @param string $name the theme's, in small letters
     * @param string $renderTheme what RENDER_THEME says: a theme, or a path from themes/ to one outside
     * @return list<string> one sentence for the owner of each; none: no other theme needs it
     */
    public function into(string $name, string $renderTheme): array
    {
        clearstatcache(true);
        $this->sought = $this->seen = [];
        $this->looked = 0;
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
        foreach ([[$themesDir, $entries], [(string) $installed, $versions]] as [$dir, $found]) {
            foreach ($found as $entry) {
                $path = "{$dir}/{$entry}";
                if (strtolower($entry) === $name) {
                    $this->sought[(string) self::identity($path)] = true;
                } elseif ($entry[0] !== '.' && (is_link($path) || is_dir($path))) {
                    $others[] = ["\"{$entry}\"", $dir, $entry];
                }
            }
        }
        if ($renderTheme !== '' && $renderTheme !== 'default') {
            // Followed as it is given, also where it leads by this folder to another theme.
            $others[] = ['The theme that RENDER_THEME names on the server', $themesDir, $renderTheme];
        }
        $said = [];
        foreach ($others as [$theme, $dir, $path]) {
            array_push($said, ...$this->ofTheme($theme, $dir, $path));
        }
        return array_values(array_unique($said));
    }

    /**
     * @param string $theme what the owner knows it by
     * @param string $dir with no link in it
     * @param string $path of the theme, from there
     * @return list<string>
     */
    private function ofTheme(string $theme, string $dir, string $path): array
    {
        $said = [];
        $waiting = [[$dir, $path, '']];
        while ($waiting !== []) {
            [$dir, $path, $shown] = array_pop($waiting);
            $where = $shown === '' ? '' : " (\"{$shown}\")";
            $end = $this->follow($dir, $path);
            if ($end === true) {
                $said[] = $shown === ''
                    ? "{$theme} is a link that leads into its folder."
                    : "{$theme} has a link that leads into its folder{$where}.";
                continue;
            }
            if ($end === null) {
                $said[] = "{$theme} has something that cannot be read{$where}, so nobody can tell whether it needs "
                    . 'this theme.';
                continue;
            }
            if ($end === false || !@is_dir($end)) {
                continue;
            }
            $identity = (string) self::identity($end);
            if (isset($this->seen[$identity])) {
                continue;
            }
            $this->seen[$identity] = true;
            $entries = @scandir($end);
            if ($entries === false) {
                $said[] = "{$theme} has a folder that cannot be read{$where}, so nobody can tell whether it needs "
                    . 'this theme.';
                continue;
            }
            $this->looked += count($entries);
            if ($this->looked > self::MOST) {
                $said[] = "{$theme} has, or links to, so many files{$where} that nobody can tell whether it needs "
                    . 'this theme.';
                return $said;
            }
            foreach ($entries as $entry) {
                $full = "{$end}/{$entry}";
                if ($entry !== '.' && $entry !== '..' && (is_link($full) || is_dir($full))) {
                    $waiting[] = [$end, $entry, ltrim("{$shown}/{$entry}", '/')];
                }
            }
        }
        return $said;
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
