<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * A theme's folder as a whole. The folder itself may be reached through a link, as a hand-copied
 * theme may be. A link inside it is refused, unless the caller says the folder is a hand-copied one,
 * which may hold them. What a Delete writes in a folder ({@see DeletedFolder}) is never one of its files.
 */
final class ThemeFiles
{
    /**
     * What the files are: each one's path, size and contents. Not their times or rights, nor a folder
     * with nothing in it.
     *
     * @param bool $links count each link as its path and target, and a linked file's contents too; a
     *        linked folder is not entered. False refuses a link.
     * @param array<string,string> $instead path => contents it is taken to have, whatever is in the file
     * @throws \RuntimeException for a link, or anything that cannot be read
     */
    public static function fingerprint(string $dir, bool $links = false, array $instead = []): string
    {
        $dir = rtrim($dir, '/');
        ['files' => $files, 'links' => $linked] = self::contents($dir, $links);
        $entries = [];
        foreach ($files as $path) {
            $entries[$path] = isset($instead[$path])
                ? self::entry(strlen($instead[$path]), hash('sha256', $instead[$path]))
                : self::fileEntry($dir . '/' . $path);
        }
        foreach ($linked as $path) {
            $entries[$path] = self::linkEntry($dir . '/' . $path);
        }
        return self::of($entries);
    }

    /**
     * What a theme's entry in themes/ is: of a folder its files, as {@see fingerprint()} with `$links` has
     * them, and of a link only where it leads, since what is there is not the theme's.
     *
     * @throws \RuntimeException
     */
    public static function identity(string $path): string
    {
        if (!is_link($path)) {
            return self::fingerprint($path, true);
        }
        $target = @readlink($path);
        if ($target === false) {
            throw new \RuntimeException("Cannot read {$path}.");
        }
        return hash('sha256', "link\0{$target}");
    }

    /**
     * What {@see fingerprint()} with `$links` says of it, and what that says of a copy made by {@see copy()}
     * with `$links`. Both come from one reading, so where the first is as expected, the second is true.
     *
     * @return array{string, string}
     * @throws \RuntimeException for a broken link, or anything that cannot be read
     */
    public static function fingerprints(string $dir): array
    {
        $dir = rtrim($dir, '/');
        ['files' => $files, 'links' => $linked] = self::contents($dir, true);
        $own = $copy = [];
        foreach ($files as $path) {
            $own[$path] = $copy[$path] = self::fileEntry($dir . '/' . $path);
        }
        foreach ($linked as $path) {
            $full = $dir . '/' . $path;
            $contents = is_dir($full) ? null : self::fileEntry($full);
            $own[$path] = self::linkEntry($full, $contents);
            if ($contents !== null) {
                $copy[$path] = $contents;
            }
        }
        return [self::of($own), self::of($copy)];
    }

    /**
     * The links in it that lead to a folder: a copy has an empty one in the place of each.
     *
     * @return list<string>
     * @throws \RuntimeException
     */
    public static function linkedFolders(string $dir): array
    {
        $dir = rtrim($dir, '/');
        $isFolder = static fn (string $path): bool => is_dir($dir . '/' . $path);
        return array_values(array_filter(self::contents($dir, true)['links'], $isFolder));
    }

    /**
     * Gives these rights to it and everything in it.
     *
     * @param ?int $group the one to give it to; null: as it is
     * @throws \RuntimeException
     */
    public static function give(string $dir, int $folder, int $file, ?int $group): void
    {
        $dir = rtrim($dir, '/');
        ['folders' => $folders, 'files' => $files] = self::contents($dir, false);
        foreach ([['', ...$folders], $files] as $i => $paths) {
            foreach ($paths as $path) {
                $full = rtrim("{$dir}/{$path}", '/');
                if (!ThemeRights::give($full, $i === 0 ? $folder : $file, $group)) {
                    throw new \RuntimeException("Cannot set the rights of {$full}.");
                }
            }
        }
    }

    /**
     * Copies it to a folder that does not exist yet. One that fails leaves nothing there.
     *
     * @param bool $links copy a linked file by its contents and a linked folder as an empty one, so the
     *        copy holds no link; a broken one fails. False refuses a link.
     * @throws \RuntimeException for a link, or anything that cannot be read or written
     */
    public static function copy(string $from, string $to, bool $links = false): void
    {
        $to = rtrim($to, '/');
        if (!is_dir(dirname($to))) {
            @mkdir(dirname($to), 0755, true);
        }
        if (!@mkdir($to, 0755)) {
            throw new \RuntimeException("Cannot create {$to}.");
        }
        self::copyInto($from, $to, $links);
    }

    /**
     * As {@see copy()}, to an empty folder that is there. What it makes has the rights and the group that
     * anything made there has: those come from the umask, and from the folder where that hands some on.
     *
     * @throws \RuntimeException the folder is gone as well then
     */
    public static function copyInto(string $from, string $to, bool $links = false): void
    {
        $from = rtrim($from, '/');
        $to = rtrim($to, '/');
        try {
            self::copyAll($from, $to, $links);
        } catch (\RuntimeException $e) {
            try {
                self::remove($to);
            } catch (\RuntimeException) {
                // What stopped the copy is what matters; the rest is for cleanup.
            }
            throw $e;
        }
    }

    private static function copyAll(string $from, string $to, bool $links): void
    {
        ['folders' => $folders, 'files' => $files, 'links' => $linked] = self::contents($from, $links);
        foreach ($linked as $path) {
            is_dir($from . '/' . $path) ? $folders[] = $path : $files[] = $path;
        }
        foreach ($folders as $path) {
            if (!@mkdir($to . '/' . $path, 0755)) {
                throw new \RuntimeException("Cannot create {$to}/{$path}.");
            }
        }
        foreach ($files as $path) {
            if (!is_file($from . '/' . $path) || !@copy($from . '/' . $path, $to . '/' . $path)) {
                throw new \RuntimeException("Cannot copy {$from}/{$path} to {$to}/{$path}.");
            }
        }
    }

    /**
     * A new folder in the system's temporary one, for nobody else. Whoever makes it removes it; PHP does so too
     * when it ends, also at a fatal error or its time limit.
     *
     * @throws \RuntimeException
     */
    public static function temporary(string $name): string
    {
        $folder = rtrim(sys_get_temp_dir(), '/') . "/thallo-{$name}-" . bin2hex(random_bytes(8));
        ThemeIncoming::makeFolder($folder);
        register_shutdown_function(self::removeTemporary(...), $folder);
        return $folder;
    }

    public static function removeTemporary(string $folder): void
    {
        try {
            self::remove($folder);
        } catch (\RuntimeException) {
            // The system clears its own temporary folder.
        }
    }

    /**
     * Removes it and everything in it; a link goes, and what it points to stays. Goes on past what it
     * cannot remove.
     *
     * The administrator of the server could remove anything, and whoever may write to the folder could put a
     * link in the place of one in it meanwhile. So there each folder is entered, and compared with what was
     * looked at, before anything in it goes.
     *
     * @param list<string> $last what is removed from the folder itself at the end, in this order, and only where
     *        nothing else is left; in small letters
     * @throws \RuntimeException naming the first thing left behind
     */
    public static function remove(string $dir, array $last = []): void
    {
        clearstatcache(true);
        $path = rtrim($dir, '/');
        $isRoot = function_exists('posix_geteuid') && posix_geteuid() === 0;
        $left = $isRoot ? self::removeFromInside($path, $last) : self::removeAll($path, $last);
        if ($left !== null) {
            throw new \RuntimeException("Cannot remove {$left}.");
        }
    }

    /** @param list<string> $last */
    private static function removeFromInside(string $path, array $last): ?string
    {
        $from = getcwd();
        if (!@chdir(dirname($path))) {
            return @lstat($path) === false ? null : $path;
        }
        try {
            $left = self::removeHere(basename($path), $last);
            return $left === null ? null : dirname($path) . "/{$left}";
        } finally {
            $from === false ?: @chdir($from);
        }
    }

    /**
     * @param string $name of something in the folder that the process is in
     * @param list<string> $last
     * @return ?string the first path that could not be removed, from there
     * @throws \RuntimeException when a folder was moved meanwhile
     */
    private static function removeHere(string $name, array $last = []): ?string
    {
        clearstatcache(true);
        $is = @lstat("./{$name}");
        if ($is === false) {
            return null;
        }
        if (($is['mode'] & 0170000) !== 0040000) {
            return @unlink("./{$name}") ? null : $name;
        }
        $here = self::whereabouts();
        $isEntered = @chdir("./{$name}");
        if (!$isEntered) {
            return $name;
        }
        $left = null;
        if (self::whereabouts() === [$is['dev'], $is['ino']]) {
            foreach (self::inOrder(@scandir('.') ?: [], $last) as $entry) {
                if ($left !== null && in_array(strtolower($entry), $last, true)) {
                    break;
                }
                $stuck = self::removeHere($entry);
                $left ??= $stuck === null ? null : "{$name}/{$stuck}";
            }
            if (@chdir('..') && self::whereabouts() === $here) {
                return @rmdir("./{$name}") ? $left : $left ?? $name;
            }
        }
        throw new \RuntimeException("{$name} was moved while it was removed.");
    }

    /** @return ?array{int, int} what the folder that the process is in is on the disk */
    private static function whereabouts(): ?array
    {
        clearstatcache(true);
        $is = @stat('.');
        return $is === false ? null : [$is['dev'], $is['ino']];
    }

    /**
     * @param list<string> $last
     * @return ?string the first path that could not be removed
     */
    private static function removeAll(string $path, array $last = []): ?string
    {
        if (is_link($path) || !is_dir($path)) {
            return @unlink($path) || (!is_link($path) && !file_exists($path)) ? null : $path;
        }
        $left = null;
        foreach (self::inOrder(@scandir($path) ?: [], $last) as $entry) {
            if ($left !== null && in_array(strtolower($entry), $last, true)) {
                break;
            }
            $stuck = self::removeAll($path . '/' . $entry);
            $left ??= $stuck;
        }
        return @rmdir($path) ? $left : $left ?? $path;
    }

    /**
     * @param list<string> $entries of a folder
     * @param list<string> $last
     * @return list<string>
     */
    private static function inOrder(array $entries, array $last): array
    {
        $entries = array_values(array_diff($entries, ['.', '..']));
        $place = static fn (string $entry): int => (int) array_search(strtolower($entry), ['', ...$last], true);
        usort($entries, static fn (string $a, string $b): int => $place($a) <=> $place($b));
        return $entries;
    }

    /** @param array<string,string> $entries path => what is there */
    private static function of(array $entries): string
    {
        ksort($entries, SORT_STRING);
        $all = hash_init('sha256');
        foreach ($entries as $path => $entry) {
            hash_update($all, "{$path}\0{$entry}\n");
        }
        return hash_final($all);
    }

    private static function entry(int $size, string $hash): string
    {
        return "{$size}\0{$hash}";
    }

    /** Its size and contents. */
    private static function fileEntry(string $file): string
    {
        $handle = @fopen($file, 'r');
        if ($handle === false) {
            throw new \RuntimeException("Cannot read {$file}.");
        }
        $hash = hash_init('sha256');
        $size = @hash_update_stream($hash, $handle);
        $whole = fstat($handle);
        fclose($handle);
        if ($whole === false || $whole['size'] !== $size) {
            throw new \RuntimeException("Cannot read {$file}.");
        }
        return self::entry($size, hash_final($hash));
    }

    /**
     * Where it points, and what is there when that is a file. A file's entry starts with a number, so
     * the two are never alike; the target is hashed because it may hold a line break.
     */
    private static function linkEntry(string $link, ?string $contents = null): string
    {
        $target = @readlink($link);
        if ($target === false) {
            throw new \RuntimeException("Cannot read {$link}.");
        }
        $contents ??= is_file($link) ? self::fileEntry($link) : null;
        return "link\0" . hash('sha256', $target) . ($contents === null ? '' : "\0{$contents}");
    }

    /**
     * Relative paths, each folder before what is in it.
     *
     * @return array{folders: list<string>, files: list<string>, links: list<string>}
     */
    private static function contents(string $dir, bool $links): array
    {
        clearstatcache(true);
        $found = ['folders' => [], 'files' => [], 'links' => []];
        $waiting = [''];
        while ($waiting !== []) {
            $folder = array_shift($waiting);
            $entries = @scandir($dir . '/' . $folder);
            if ($entries === false) {
                throw new \RuntimeException('Cannot read ' . rtrim($dir . '/' . $folder, '/') . '.');
            }
            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $folder . $entry;
                $full = $dir . '/' . $path;
                if ($path === DeletedFolder::MARK) {
                    continue;
                }
                if (is_link($full)) {
                    if ($links) {
                        $found['links'][] = $path;
                        continue;
                    }
                    throw new \RuntimeException("{$full} is a link, which a theme may not hold.");
                }
                if (is_dir($full)) {
                    $found['folders'][] = $path;
                    $waiting[] = $path . '/';
                } elseif (is_file($full)) {
                    $found['files'][] = $path;
                } else {
                    throw new \RuntimeException("{$full} is neither a file nor a folder.");
                }
            }
        }
        return $found;
    }
}
