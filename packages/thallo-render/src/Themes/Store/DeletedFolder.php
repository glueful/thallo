<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * The hand-copied folder of a theme that is being deleted, as the one that it is. Whatever becomes of its files
 * until it is removed, it stays the deleted one; and another that has its name by then is a later theme, also
 * with the very same files. So neither its files can say which one it is, nor its number on the disk, which
 * the next folder may get.
 *
 * What says so is a hidden file in the folder, with the id that the theme's record has once it is deleted. It is
 * written just before the record. Without that record it means nothing: it is no part of the theme
 * ({@see ThemeFiles}), and the next Delete writes its own.
 *
 * Of a link, nothing is written to where it leads. There it goes by the link's own target, number and time.
 */
final class DeletedFolder
{
    public const MARK = '.thallo-deleted';

    private readonly string $path;

    /** @param string $entry its name in themes/ */
    public function __construct(string $themesDir, string $entry)
    {
        $this->path = rtrim($themesDir, '/') . '/' . $entry;
    }

    /**
     * @param string $id the revision of the record that is written next
     * @throws \RuntimeException
     */
    public function mark(string $id): void
    {
        $file = $this->file();
        clearstatcache(true);
        if (is_link($this->path) || !is_dir($this->path)) {
            throw new \RuntimeException("{$this->path} is no folder.");
        }
        // Never into a file that is there, which could be a link to another.
        @unlink($file);
        $handle = @fopen($file, 'x');
        if ($handle === false) {
            throw new \RuntimeException("Cannot create {$file}.");
        }
        $written = @fwrite($handle, $id) === strlen($id) && fflush($handle) && @fsync($handle);
        fclose($handle);
        // Whoever finishes the Delete may be another user.
        if (!$written || !ThemeRights::give($file, 0644)) {
            @unlink($file);
            throw new \RuntimeException("Cannot write {$file}.");
        }
    }

    /** The theme is not deleted after all. */
    public function unmark(): void
    {
        is_link($this->path) ?: @unlink($this->file());
    }

    /**
     * @return ?string which link it is; null: it is none
     * @throws \RuntimeException
     */
    public function link(): ?string
    {
        clearstatcache(true);
        if (!is_link($this->path)) {
            return null;
        }
        $target = @readlink($this->path);
        $is = @lstat($this->path);
        if ($target === false || $is === false) {
            throw new \RuntimeException("Cannot read {$this->path}.");
        }
        return hash('sha256', "{$is['ino']}\0{$is['mtime']}\0{$target}");
    }

    /**
     * Whether what is there now is what was deleted. An empty folder counts as such: it may be all that is left
     * of it ({@see remove()}), and is no theme. It goes only by {@see removeEmpty()}.
     *
     * @param string $id {@see mark()}
     * @param ?string $link what {@see link()} said then
     * @throws \RuntimeException when nobody can tell
     */
    public function isStillThere(string $id, ?string $link): bool
    {
        clearstatcache(true);
        if ($link !== null || is_link($this->path) || !is_dir($this->path)) {
            return $link !== null && $this->link() === $link;
        }
        return $this->isMarked($id) || $this->isEmpty();
    }

    /**
     * Whether the folder has what says that it is the one that was deleted.
     *
     * @param string $id {@see mark()}
     * @throws \RuntimeException when nobody can tell
     */
    public function isMarked(string $id): bool
    {
        clearstatcache(true);
        if (is_dir($this->path) && !is_executable($this->path)) {
            throw new \RuntimeException("Cannot read {$this->path}.");
        }
        $file = $this->file();
        if (is_link($file) || !is_file($file)) {
            return false;
        }
        $says = @file_get_contents($file);
        return $says === false ? throw new \RuntimeException("Cannot read {$file}.") : $says === $id;
    }

    /**
     * Removes it only while nothing is in it. What arrives there at any moment before makes it a later theme, and
     * keeps it.
     *
     * @throws \RuntimeException it is empty, and cannot be removed
     */
    public function removeEmpty(): void
    {
        if (!@rmdir($this->path) && $this->isEmpty()) {
            throw new \RuntimeException("Cannot remove {$this->path}.");
        }
    }

    /**
     * Removes it where it is. What makes it a theme goes after everything else, and then what says that it is
     * the deleted one: ended at any moment, what is left is known as that, or is no theme.
     *
     * @throws \RuntimeException naming the first thing left behind
     */
    public function remove(): void
    {
        ThemeFiles::remove($this->path, ['theme.json', self::MARK]);
    }

    private function isEmpty(): bool
    {
        return @scandir($this->path) === ['.', '..'];
    }

    private function file(): string
    {
        return $this->path . '/' . self::MARK;
    }
}
