<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * A copy of a theme's files in themes/.incoming, with its own name in its theme.json, for an operation to
 * look at and then put in its place in one step. Making one takes as long as the theme is large, so it is
 * made before the lock on theme changes is taken, and compared under it ({@see isTrueTo()}).
 */
final class ThemeCopy
{
    private const MANIFEST = 'theme.json';

    /** @param \Closure(string): string $manifest the original's theme.json => the copy's */
    private function __construct(
        public readonly string $dir,
        private readonly \Closure $manifest,
        private readonly bool $links,
    ) {
    }

    /**
     * Of an upload, which holds no links.
     *
     * @throws \InvalidArgumentException when its theme.json cannot be given the name
     * @throws \RuntimeException when the disk does not take it, or the original cannot be read
     */
    public static function ofUpload(ThemeIncoming $incoming, string $from, string $name): self
    {
        $manifest = static fn (string $json): string => ThemeManifest::named($json, $name);
        return self::make($incoming, $from, $manifest, false);
    }

    /**
     * Of a theme that the site has. Of a link in it, the copy gets what it leads to: a file's contents, and
     * of a folder the folder alone, as Duplicate always did.
     *
     * @param string $source the name it was asked for by
     * @throws \InvalidArgumentException when its theme.json cannot be given the name
     * @throws \RuntimeException when the disk does not take it, or the original cannot be read
     */
    public static function ofTheme(ThemeIncoming $incoming, string $from, string $source, string $name): self
    {
        $manifest = static fn (string $json): string => ThemeManifest::copied($json, $name, $source);
        return self::make($incoming, $from, $manifest, true);
    }

    /** @param \Closure(string): string $manifest */
    private static function make(ThemeIncoming $incoming, string $from, \Closure $manifest, bool $links): self
    {
        $incoming->make();
        $copy = new self($incoming->path() . '/' . ThemeRecord::newId(), $manifest, $links);
        try {
            ThemeFiles::copy($from, $copy->dir, $links);
            $file = $copy->dir . '/' . self::MANIFEST;
            $json = $manifest((string) @file_get_contents($file));
            if (@file_put_contents($file, $json) !== strlen($json)) {
                throw new \RuntimeException("Cannot write {$file}.");
            }
            // A version is never written again. A folder in themes/ is for whoever edits it, so a server
            // whose users share a group keeps that.
            ThemeFiles::letEverybodyRead($copy->dir, $links);
        } catch (\Throwable $e) {
            $copy->remove();
            throw $e;
        }
        return $copy;
    }

    /**
     * Whether it has the files of the original as they are now, and nothing else, but for the name in its
     * theme.json. Both are read from the disk.
     *
     * @param ?string $files the original's fingerprint, where that is known already
     */
    public function isTrueTo(string $original, ?string $files = null): bool
    {
        $json = @file_get_contents($original . '/' . self::MANIFEST);
        if ($json === false) {
            return false;
        }
        try {
            $files ??= $this->links ? ThemeFiles::fingerprintOfCopy($original) : ThemeFiles::fingerprint($original);
            return ThemeFiles::fingerprint($this->dir, instead: [self::MANIFEST => $json]) === $files
                && @file_get_contents($this->dir . '/' . self::MANIFEST) === ($this->manifest)($json);
        } catch (\RuntimeException | \InvalidArgumentException) {
            return false;
        }
    }

    /** Whether a theme that is in its place already has the very files of this copy. */
    public function isSameAs(string $dir): bool
    {
        try {
            return ThemeFiles::fingerprint($this->dir) === ThemeFiles::fingerprint($dir);
        } catch (\RuntimeException) {
            return false;
        }
    }

    /**
     * Puts it in its place with one rename, so it is there whole or not at all.
     *
     * @throws \RuntimeException when there is something already, or the disk does not take it
     */
    public function moveTo(string $to): void
    {
        clearstatcache(true);
        // An empty folder would be replaced without a word.
        if (file_exists($to) || is_link($to) || !@rename($this->dir, $to)) {
            throw new \RuntimeException("Cannot move {$this->dir} to {$to}.");
        }
    }

    /** What is left of it; nothing once it has been moved. What cannot be removed is for the next sweep. */
    public function remove(): void
    {
        try {
            ThemeIncoming::remove($this->dir);
        } catch (\RuntimeException) {
        }
    }
}
