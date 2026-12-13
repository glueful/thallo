<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

use Psr\Log\LoggerInterface;

/**
 * themes/.incoming-{number of the system user}, where everything waits that is not a theme yet: uploads,
 * the copies that operations work on, and reviews. Nothing in it has a URL, and {@see ThemeResolver} opens
 * nothing in it.
 *
 * The site and a terminal may run as two system users. Each has a folder of its own, which the other can
 * neither open nor be held up by, and needs nothing from: whoever reviews a change also confirms it. One
 * that is there under this user's name and is a link, or somebody else's, is not used. Where PHP cannot say
 * who the user is, the owner of a new file does. On Windows everybody has the number 0 and so the same
 * folder, and may do there what they may do in themes/.
 *
 * Each thing goes an hour after it was put there, by the time the system itself keeps of its last change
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
    private ?int $user = null;
    private ?bool $hasOwners = null;

    public function __construct(string $themesDir, private readonly ?LoggerInterface $logger = null)
    {
        $this->themesDir = rtrim($themesDir, '/');
    }

    /** Whether or not it is there, and can be used. */
    public function path(): string
    {
        return "{$this->themesDir}/.incoming-" . ($this->user ??= self::user());
    }

    public function reviews(): string
    {
        return $this->path() . '/reviews';
    }

    /** The number of the system user that this process makes files as. */
    public static function user(): int
    {
        if (function_exists('posix_geteuid')) {
            return posix_geteuid();
        }
        $file = @tmpfile();
        $about = $file === false ? false : fstat($file);
        // Only a guess: who has PHP's own script. A wrong one finds a folder that is not this user's.
        return $about === false ? (int) getmyuid() : $about['uid'];
    }

    /**
     * Makes the folder, and the one for reviews in it, where they are not there, and closes them to others.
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
            @mkdir($dir, 0700);
            if (!$this->isOwn($dir)) {
                throw new \RuntimeException("Cannot create {$dir}, or what is there is not this user's.");
            }
            // As after a `chmod -R` on themes/. What may not be changed on a mount is as closed as that is.
            $rights = (int) @fileperms($dir);
            ($rights & 0077) === 0 ?: @chmod($dir, $rights & 0700);
        }
    }

    /** Whether it is there as a folder of this user's own. */
    public function isUsable(): bool
    {
        return $this->isOwn($this->path());
    }

    /**
     * Makes a folder to copy a theme into, with the rights and the group of any folder that is made in
     * themes/: an access list or a group that themes/ hands on gets to it as it is now, not as it was when
     * this user's waiting folder was made.
     *
     * @return string in the waiting folder
     * @throws \RuntimeException
     */
    public function newCopy(): string
    {
        $this->make();
        $id = ThemeRecord::newId();
        $new = "{$this->path()}-{$id}";
        $dir = "{$this->path()}/{$id}";
        // Looked at again where only this user can change it: others may write to themes/ as well.
        if (!@mkdir($new, 0755) || !@rename($new, $dir) || !$this->isOwn($dir)) {
            @rmdir($new);
            throw new \RuntimeException("Cannot create {$dir}.");
        }
        return $dir;
    }

    /** A folder for nobody else. @throws \RuntimeException also when it is there already */
    public static function makeFolder(string $dir): void
    {
        if (!@mkdir($dir, 0700)) {
            throw new \RuntimeException("Cannot create {$dir}.");
        }
    }

    /** Closes a file that was just made to everybody else. @return bool false: it cannot even be read */
    public static function close(string $file): bool
    {
        return ThemeRights::give($file, 0600);
    }

    private function isOwn(string $dir): bool
    {
        clearstatcache(true, $dir);
        $is = @lstat($dir);
        return $is !== false && !is_link($dir) && is_dir($dir)
            && ($is['uid'] === ($this->user ??= self::user()) || !$this->hasOwners($is['uid']));
    }

    /**
     * Some disks give everything to one owner, whoever made it: a shared drive, or a folder of the host in a
     * container. There that one is no sign of somebody else.
     */
    private function hasOwners(int $owner): bool
    {
        if ($this->hasOwners === null) {
            $file = "{$this->path()}-" . ThemeRecord::newId();
            $made = @mkdir($file, 0700) ? @lstat($file) : false;
            @rmdir($file);
            $this->hasOwners = $made === false || $made['uid'] !== $owner;
        }
        return $this->hasOwners;
    }

    /**
     * Whether something stored then is no longer valid. One from the future is not either: the clock was
     * set back, and it would live for longer than it may.
     */
    public static function isOver(int $stored, int $now): bool
    {
        return $now - $stored >= self::LIFETIME || $stored - $now > self::SET_BACK;
    }

    /**
     * Removes what has been there for an hour. What cannot be removed is logged and passed over. Another
     * user's folder is theirs to sweep.
     */
    public function sweep(?int $now = null): void
    {
        $now ??= time();
        clearstatcache(true);
        if ($this->isUsable()) {
            $this->sweepFolder($this->path(), self::FOLDER, $now);
            $this->sweepFolder($this->reviews(), self::REVIEW, $now);
        }
        // Left by a process that was killed in newCopy(). There is never anything in one.
        $left = '/\A' . preg_quote(basename($this->path()), '/') . '-[0-9a-f]{16}\z/';
        foreach (preg_grep($left, @scandir($this->themesDir) ?: []) ?: [] as $entry) {
            $changed = @lstat("{$this->themesDir}/{$entry}")['ctime'] ?? $now;
            $now - $changed < self::LIFETIME ?: @rmdir("{$this->themesDir}/{$entry}");
        }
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
