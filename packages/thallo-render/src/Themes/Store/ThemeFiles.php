<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * A theme's folder as a whole. The folder itself may be reached through a link, as a hand-copied
 * theme may be. A link inside it is refused, unless the caller says the folder is a hand-copied one,
 * which may hold them.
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
     * The fingerprint that a copy of it has, made by {@see copy()} with `$links`.
     *
     * @throws \RuntimeException for a broken link, or anything that cannot be read
     */
    public static function fingerprintOfCopy(string $dir): string
    {
        $dir = rtrim($dir, '/');
        ['files' => $files, 'links' => $linked] = self::contents($dir, true);
        $entries = [];
        foreach ([...$files, ...$linked] as $path) {
            if (!is_dir($dir . '/' . $path)) {
                $entries[$path] = self::fileEntry($dir . '/' . $path);
            }
        }
        return self::of($entries);
    }

    /**
     * Gives it, and everything in it, the rights that the web user needs, whatever the umask was: each
     * folder can be opened and each file read by everybody, and written by its owner.
     *
     * @param bool $group leave a file's group the right to write where it has that
     * @throws \RuntimeException
     */
    public static function letEverybodyRead(string $dir, bool $group = false): void
    {
        $dir = rtrim($dir, '/');
        ['folders' => $folders, 'files' => $files] = self::contents($dir, false);
        foreach (['', ...$folders] as $path) {
            $folder = rtrim("{$dir}/{$path}", '/');
            // A folder may hand its group on to what is made in it: that stays.
            $rights = 0755 | ((int) @fileperms($folder) & 02000);
            if (!@chmod($folder, $rights)) {
                throw new \RuntimeException("Cannot set the rights of {$folder}.");
            }
        }
        foreach ($files as $path) {
            $file = "{$dir}/{$path}";
            if (!@chmod($file, 0644 | ($group ? (int) @fileperms($file) & 0020 : 0))) {
                throw new \RuntimeException("Cannot set the rights of {$file}.");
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
        $from = rtrim($from, '/');
        $to = rtrim($to, '/');
        ['folders' => $folders, 'files' => $files, 'links' => $linked] = self::contents($from, $links);
        foreach ($linked as $path) {
            is_dir($from . '/' . $path) ? $folders[] = $path : $files[] = $path;
        }
        if (!@mkdir($to, 0755, true)) {
            throw new \RuntimeException("Cannot create {$to}.");
        }
        try {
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
        } catch (\RuntimeException $e) {
            try {
                self::remove($to);
            } catch (\RuntimeException) {
                // What stopped the copy is what matters; the rest is for cleanup.
            }
            throw $e;
        }
    }

    /**
     * Removes it and everything in it; a link goes, and what it points to stays. Goes on past what it
     * cannot remove.
     *
     * @throws \RuntimeException naming the first thing left behind
     */
    public static function remove(string $dir): void
    {
        clearstatcache(true);
        $left = self::removeAll(rtrim($dir, '/'));
        if ($left !== null) {
            throw new \RuntimeException("Cannot remove {$left}.");
        }
    }

    /** @return ?string the first path that could not be removed */
    private static function removeAll(string $path): ?string
    {
        if (is_link($path) || !is_dir($path)) {
            return @unlink($path) || (!is_link($path) && !file_exists($path)) ? null : $path;
        }
        $left = null;
        foreach (@scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $stuck = self::removeAll($path . '/' . $entry);
                $left ??= $stuck;
            }
        }
        return @rmdir($path) ? $left : $left ?? $path;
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
    private static function linkEntry(string $link): string
    {
        $target = @readlink($link);
        if ($target === false) {
            throw new \RuntimeException("Cannot read {$link}.");
        }
        return "link\0" . hash('sha256', $target) . (is_file($link) ? "\0" . self::fileEntry($link) : '');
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
