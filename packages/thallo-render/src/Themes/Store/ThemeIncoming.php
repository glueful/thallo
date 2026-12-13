<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

use Psr\Log\LoggerInterface;

/**
 * themes/.incoming, where everything waits that is not a theme yet: uploads, the copies that operations
 * work on, and reviews. Nothing in it has a URL, {@see ThemeResolver} opens nothing in it, and only those
 * who may change themes/ can look inside: the server's own user, and where they may write there the group,
 * or everybody ({@see ThemeRights}).
 *
 * Each goes an hour after it was put there, by the time the system itself keeps of its last change
 * (ctime): unlike the time of its contents nobody can set that back, so neither `touch` nor a restored
 * backup makes a new thing look old. How long something is valid is another question, which the time
 * stored in it answers ({@see isOver()}).
 */
final class ThemeIncoming
{
    public const LIFETIME = 3600;

    /** In an upload's folder: whose it is and since when. Written last, so without it there is no upload. */
    public const ABOUT = 'upload.json';

    /** How far the clock may have been set back since something was stored, for it to count as new. */
    private const SET_BACK = 60;

    /** An upload or a copy. Anything else in the folder is not Thallo's to remove. */
    private const FOLDER = '/\A(?:[0-9a-f]{16}|[0-9a-f]{32})\z/';
    private const REVIEW = '/\A[0-9a-f]{32}\.json\z/';

    private readonly string $themesDir;

    public function __construct(string $themesDir, private readonly ?LoggerInterface $logger = null)
    {
        $this->themesDir = rtrim($themesDir, '/');
    }

    /** Whether or not it is there. */
    public function path(): string
    {
        return $this->themesDir . '/.incoming';
    }

    public function reviews(): string
    {
        return $this->path() . '/reviews';
    }

    /**
     * Makes the folder, and the one for reviews in it, where they are not there.
     *
     * @throws \RuntimeException
     */
    public function make(): void
    {
        if (!is_dir($this->themesDir)) {
            // As ThemeRecords makes it: the web user opens it on every request.
            $umask = umask(0022);
            @mkdir($this->themesDir, 0755, true);
            umask($umask);
        }
        foreach ([$this->path(), $this->reviews()] as $dir) {
            if (ThemeRights::haveFolder($dir, ThemeRights::CLOSED)) {
                ThemeRights::handOver($dir, $this->themesDir);
            }
        }
    }

    /**
     * Whether something stored then is no longer valid. One from the future is not either: the clock was
     * set back, and it would live for longer than it may.
     */
    public static function isOver(int $stored, int $now): bool
    {
        return $now - $stored >= self::LIFETIME || $stored - $now > self::SET_BACK;
    }

    /** Removes what has been there for an hour. What cannot be removed is logged and passed over. */
    public function sweep(?int $now = null): void
    {
        $now ??= time();
        clearstatcache(true);
        $this->sweepFolder($this->path(), self::FOLDER, $now);
        $this->sweepFolder($this->reviews(), self::REVIEW, $now);
    }

    /** @param string $names what the things to remove are called */
    private function sweepFolder(string $dir, string $names, int $now): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $entries = @scandir($dir);
        if ($entries === false) {
            $this->logger?->warning("[Thallo] {$dir} cannot be read, so nothing old in it was removed.");
            return;
        }
        foreach ($entries as $entry) {
            if (preg_match($names, $entry) !== 1) {
                continue;
            }
            $path = "{$dir}/{$entry}";
            $changed = @lstat($path)['ctime'] ?? null;
            if ($changed === null || $now - $changed < self::LIFETIME) {
                continue;
            }
            try {
                self::remove($path);
            } catch (\RuntimeException $e) {
                $this->logger?->warning("[Thallo] An old theme upload or review stays: {$e->getMessage()}");
            }
        }
    }

    /**
     * Removes an upload, a copy or a review. An upload is no longer one from the first step on, however
     * many of its files are still there.
     *
     * @throws \RuntimeException naming what is left behind
     */
    public static function remove(string $path): void
    {
        if (!is_link($path)) {
            @unlink("{$path}/" . self::ABOUT);
        }
        ThemeFiles::remove($path);
    }
}
