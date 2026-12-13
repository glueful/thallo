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
 * neither open nor be held up by, and needs nothing from: whoever reviews a change also confirms it. Where
 * PHP cannot say who the user is, the owner of a new file does. On Windows everybody has the number 0 and so
 * the same folder, and may do there what they may do in themes/.
 *
 * Many a deploy gives the whole site to one user, this folder too. One that has become somebody else's, or is
 * a link, is passed over, and the next name is taken: .incoming-{number}-2, and so on. What waited in it is
 * gone for this user. So that such folders do not pile up, one is removed as soon as nothing is left in it,
 * and whoever was given one sweeps it as their own.
 *
 * The folder of a deleted theme is renamed to .incoming-{number}-deleted-{id}-{theme} before its files are
 * removed, so that nobody ever finds half of it under its name. It has nothing to do with what waits: whoever
 * changes a theme next removes what is left of it ({@see ThemeCleanup}).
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

    /** The most names that are tried. Each deploy can take one, if something waits just then. */
    public const MOST = 100;

    /** How often something is made again where the folder went in the meantime. */
    private const TRIES = 20;

    /** Of anybody. Not one that {@see emptyFolder()} makes: that has a word in the place of the last number. */
    private const WAITING = '/\A\.incoming-\d+(?:-\d{1,3})?\z/';
    private const NEW = '/\A\.incoming-\d+-new-[0-9a-f]{16}\z/';

    private const DELETED = '/\A\.incoming-\d+-deleted-([0-9a-f]{16})-([a-z0-9][a-z0-9_-]*)\z/';

    /** How far the clock may have been set back since something was stored, for it to count as new. */
    private const SET_BACK = 60;

    /** An upload or a copy. Anything else in the folder is not Thallo's to remove. */
    private const FOLDER = '/\A(?:[0-9a-f]{16}|[0-9a-f]{32})\z/';
    private const REVIEW = '/\A[0-9a-f]{32}\.json\z/';

    private readonly string $themesDir;
    private ?int $user = null;
    /** Who gets what this user makes in themes/; 0 or more, and -1 when that cannot be seen. */
    private ?int $owner = null;

    public function __construct(string $themesDir, private readonly ?LoggerInterface $logger = null)
    {
        $this->themesDir = rtrim($themesDir, '/');
    }

    /**
     * The folder that is in use, or else the first name that is free, where it will be. Where every name is
     * taken by something else, the first: {@see isUsable()}.
     */
    public function path(): string
    {
        $free = null;
        for ($i = 1; $i <= self::MOST; $i++) {
            $dir = $this->name() . ($i === 1 ? '' : "-{$i}");
            if ($this->isOwn($dir)) {
                return $dir;
            }
            $free ??= @lstat($dir) === false ? $dir : null;
        }
        return $free ?? $this->name();
    }

    /**
     * As {@see path()}, for whoever only wants to say something about it: whose a folder is goes by its number
     * alone, since finding out more makes a folder.
     */
    public function likelyPath(): string
    {
        for ($i = 1; $i <= self::MOST; $i++) {
            $dir = $this->name() . ($i === 1 ? '' : "-{$i}");
            $is = @lstat($dir);
            if ($is === false || (!is_link($dir) && is_dir($dir) && $is['uid'] === $this->user)) {
                return $dir;
            }
        }
        return $this->name();
    }

    private function name(): string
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
     * Makes something in the folder. Where it is not there, it is made first with the one for reviews in it,
     * and both are closed to others. While nothing is in it,
     * another process of this user may remove it, or a deploy give it away. Then it is all done again.
     *
     * @template T
     * @param \Closure(string): ?T $do gets the folder; null: it could not make it. It may be called again.
     * @return T
     * @throws \RuntimeException when it cannot be made
     */
    public function in(\Closure $do): mixed
    {
        for ($try = 1; $try <= self::TRIES; $try++) {
            $dir = $this->path();
            $made = $this->isMade($dir) ? $do($dir) : null;
            if ($made !== null) {
                return $made;
            }
            usleep(random_int(0, 1000));
        }
        throw new \RuntimeException("Cannot make anything in {$this->path()}.");
    }

    private function isMade(string $waiting): bool
    {
        if (!is_dir($this->themesDir)) {
            // As ThemeRecords makes it: the web user opens it on every request.
            $umask = umask(0022);
            @mkdir($this->themesDir, 0755, true);
            umask($umask);
        }
        foreach ([$waiting, "{$waiting}/reviews"] as $dir) {
            @mkdir($dir, 0700);
            if (!$this->isOwn($dir)) {
                return false;
            }
            // As after a `chmod -R` on themes/. What may not be changed on a mount is as closed as that is.
            $rights = (int) @fileperms($dir);
            ($rights & 0077) === 0 ?: @chmod($dir, $rights & 0700);
        }
        return true;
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
        return $this->in(function (string $waiting): ?string {
            $dir = $waiting . '/' . ThemeRecord::newId();
            $new = $this->emptyFolder(0755);
            // Looked at again where only this user can change it: others may write to themes/ as well.
            if ($new === null || !@rename($new, $dir) || !$this->isOwn($dir)) {
                $new === null ?: @rmdir($new);
                return null;
            }
            return $dir;
        });
    }

    /** In themes/, for a moment. @return ?string null: it cannot be made */
    private function emptyFolder(int $rights): ?string
    {
        $dir = $this->name() . '-new-' . ThemeRecord::newId();
        return @mkdir($dir, $rights) ? $dir : null;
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
            && ($is['uid'] === ($this->user ??= self::user()) || $is['uid'] === $this->owner());
    }

    /**
     * Some disks give everything to one owner, whoever made it: a shared drive, or a folder of the host in a
     * container. There that one is no sign of somebody else.
     */
    private function owner(): int
    {
        if ($this->owner === null) {
            $new = $this->emptyFolder(0700);
            $this->owner = $new === null ? -1 : @lstat($new)['uid'] ?? -1;
            $new === null ?: @rmdir($new);
        }
        return $this->owner;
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
     * Removes the folder that is in use where nothing is left in it, at the end of whatever used it. What
     * another process of this user makes there at that moment is made again ({@see in()}).
     */
    public function tidy(): void
    {
        if ($this->isUsable()) {
            $this->removeIfEmpty($this->path());
        }
    }

    /**
     * Removes what has been there for an hour, in every folder of this user's, also one that had another's
     * number and was given to them. What cannot be removed is logged and passed over. Of somebody else's only
     * an empty folder goes.
     */
    public function sweep(?int $now = null): void
    {
        $now ??= time();
        clearstatcache(true);
        $entries = @scandir($this->themesDir) ?: [];
        foreach (preg_grep(self::WAITING, $entries) ?: [] as $entry) {
            $dir = "{$this->themesDir}/{$entry}";
            if ($this->isOwn($dir)) {
                $this->sweepFolder($dir, self::FOLDER, $now);
                // It may have been somebody else's, who could put anything in it.
                !$this->isOwn("{$dir}/reviews") ?: $this->sweepFolder("{$dir}/reviews", self::REVIEW, $now);
            }
            is_link($dir) ?: $this->removeIfEmpty($dir);
        }
        // Left by a process that was killed in newCopy(). There is never anything in one.
        foreach (preg_grep(self::NEW, $entries) ?: [] as $entry) {
            $changed = @lstat("{$this->themesDir}/{$entry}")['ctime'] ?? $now;
            $now - $changed < self::LIFETIME ?: @rmdir("{$this->themesDir}/{$entry}");
        }
    }

    /**
     * Takes the folder of a deleted theme, or the link, out of themes/ in one step.
     *
     * @param string $entry its name there
     * @param string $id the revision of the theme's record that says so
     * @throws \RuntimeException it is where it was then
     */
    public function takeAway(string $entry, string $id): void
    {
        $from = "{$this->themesDir}/{$entry}";
        if (!@rename($from, $this->name() . "-deleted-{$id}-" . strtolower($entry))) {
            throw new \RuntimeException("Cannot move {$from}.");
        }
    }

    /**
     * What was taken away and is not removed yet, whoever did it.
     *
     * @return array<string,array{string, string}> path => the id and the theme's name
     * @throws \RuntimeException when nobody can tell
     */
    public function takenAway(): array
    {
        $entries = is_dir($this->themesDir) ? @scandir($this->themesDir) : [];
        if ($entries === false) {
            throw new \RuntimeException("Cannot read {$this->themesDir}.");
        }
        $taken = [];
        foreach ($entries as $entry) {
            if (preg_match(self::DELETED, $entry, $found) === 1) {
                $taken["{$this->themesDir}/{$entry}"] = [$found[1], $found[2]];
            }
        }
        return $taken;
    }

    private function removeIfEmpty(string $dir): void
    {
        if (array_diff(@scandir($dir) ?: [], ['.', '..', 'reviews']) === []) {
            @rmdir("{$dir}/reviews");
            @rmdir($dir);
        }
    }

    /** @param string $names what the things to remove are called */
    private function sweepFolder(string $dir, string $names, int $now): void
    {
        $entries = @scandir($dir);
        if ($entries === false) {
            ThemeLog::warning($this->logger, "{$dir} cannot be read, so nothing old in it was removed.");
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
                ThemeLog::warning($this->logger, "An old theme upload or review stays: {$e->getMessage()}");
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
