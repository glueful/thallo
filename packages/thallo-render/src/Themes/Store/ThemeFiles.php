<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * A theme's folder as a whole. The folder itself may be reached through a link, as a hand-copied
 * theme may be; a link inside it is never followed.
 */
final class ThemeFiles
{
    /**
     * What the files are: each one's path, size and contents. Not their times or rights, nor a folder
     * with nothing in it.
     *
     * @throws \RuntimeException for a link, or anything that cannot be read
     */
    public static function fingerprint(string $dir): string
    {
        $dir = rtrim($dir, '/');
        $files = self::contents($dir)['files'];
        sort($files, SORT_STRING);
        $all = hash_init('sha256');
        foreach ($files as $path) {
            $handle = @fopen($dir . '/' . $path, 'r');
            if ($handle === false) {
                throw new \RuntimeException("Cannot read {$dir}/{$path}.");
            }
            $one = hash_init('sha256');
            $size = @hash_update_stream($one, $handle);
            $whole = fstat($handle);
            fclose($handle);
            if ($whole === false || $whole['size'] !== $size) {
                throw new \RuntimeException("Cannot read {$dir}/{$path}.");
            }
            hash_update($all, "{$path}\0{$size}\0" . hash_final($one) . "\n");
        }
        return hash_final($all);
    }

    /**
     * Copies it to a folder that does not exist yet. One that fails leaves nothing there.
     *
     * @throws \RuntimeException for a link, or anything that cannot be read or written
     */
    public static function copy(string $from, string $to): void
    {
        $from = rtrim($from, '/');
        $to = rtrim($to, '/');
        ['folders' => $folders, 'files' => $files] = self::contents($from);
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
                if (!@copy($from . '/' . $path, $to . '/' . $path)) {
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

    /** @return array{folders: list<string>, files: list<string>} relative paths, each folder before what is in it */
    private static function contents(string $dir): array
    {
        clearstatcache(true);
        $found = ['folders' => [], 'files' => []];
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
