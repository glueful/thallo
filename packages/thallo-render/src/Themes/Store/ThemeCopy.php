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

    /** @var ?array{string, string} of a theme that may hold links: what it was, and what a copy of that is */
    private ?array $copied = null;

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
            // Whether or not it changed meanwhile: what counts is whether this is what was reviewed.
            $copy->copied = $links ? ThemeFiles::fingerprints($from) : null;
        } catch (\Throwable $e) {
            $copy->remove();
            throw $e;
        }
        return $copy;
    }

    /**
     * Whether it has the files that the original has by this fingerprint, and nothing else, but for the name
     * in its theme.json. That the original still has them is for the caller to know: of its files only the
     * theme.json is read here.
     *
     * @param ?string $files of a theme that may hold links, the one that counts them
     */
    public function isTrueTo(string $original, ?string $files): bool
    {
        $json = @file_get_contents($original . '/' . self::MANIFEST);
        if ($this->copied !== null) {
            $files = $files === $this->copied[0] ? $this->copied[1] : null;
        }
        if ($json === false || $files === null) {
            return false;
        }
        try {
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
     * Gives it the rights that it has in its place, before it gets there: everybody can read it, whatever
     * the umask is.
     *
     * A version is never written again, and whoever may change the folder it is in may clear it away. A
     * folder in themes/ is for whoever edits it. It has the rights and the group it would have if it had
     * been made there, so a server whose users share a group by their umask keeps that.
     *
     * @param string $in the folder it goes to
     * @throws \RuntimeException
     */
    public function makeReadable(string $in): void
    {
        [$rights, $group] = ThemeRights::of($in);
        if (!$this->links) {
            ThemeFiles::give($this->dir, 0755 | ($group === null ? 0 : 02020), 0644, $group);
            return;
        }
        $handsOn = ($rights & 02000) !== 0;
        // Elsewhere than on Linux a new folder always has the group of the one it is in, as this has.
        $group = match (true) {
            PHP_OS_FAMILY !== 'Linux' => null,
            $handsOn => @filegroup($in) ?: null,
            default => function_exists('posix_getegid') ? posix_getegid() : null,
        };
        ThemeFiles::give($this->dir, 0755 | ($handsOn ? 02000 : 0), 0644 | (~umask() & 0020), $group);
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
