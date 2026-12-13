<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * Who may use what is installed, themes/.installed, whatever the umask is. The site reads all of it. The
 * site and a terminal may run as two users who share themes/ through its group: where that may write to
 * themes/, it may write to each folder in here as well, so that neither user shuts the other out. Nobody
 * else gets a right from that.
 *
 * With a sticky bit on themes/ each user there only changes what is their own, so nothing is shared.
 *
 * Each folder goes by the one it is in, and hands its group on (setgid). What a mount does not let anybody
 * change stays as it is, where that is good enough for this user.
 */
final class ThemeRights
{
    private const OPEN = 0755;
    private const SHARED = 02775;

    /**
     * Makes the folder if it is not there. One of this user's that is closed to the group it should be shared
     * with, as it was made before there was one or by hand, is opened to it; where that cannot be done it
     * stays as it is. Never what a link leads to, which may be anything of this user's.
     *
     * @return bool whether it was made just now
     * @throws \RuntimeException
     */
    public static function haveFolder(string $dir): bool
    {
        $group = self::groupFor(dirname($dir));
        $rights = $group === null ? self::OPEN : self::SHARED;
        clearstatcache(true, $dir);
        if (!is_dir($dir)) {
            // Right from its first moment. Changing it later would take a group's setgid from a user who is
            // not in that group.
            $umask = umask(0777 & ~$rights);
            $made = @mkdir($dir, $rights & 0777);
            umask($umask);
            clearstatcache(true, $dir);
            if ($made ? !self::give($dir, $rights, $group) : !is_dir($dir)) {
                throw new \RuntimeException("Cannot create {$dir}.");
            }
            return $made; // or another made it in the meantime
        }
        $is = @lstat($dir);
        if ($group !== null && $is !== false && !is_link($dir) && $is['uid'] === ThemeIncoming::user()) {
            $isTheirs = $is['gid'] === $group || self::giveTo($dir, $group);
            if ($isTheirs && ($is['mode'] & 0070) !== 0070) {
                @chmod($dir, ($is['mode'] & 07777) | self::SHARED);
            }
        }
        return false;
    }

    /**
     * As haveFolder(). Where a command runs as the administrator of the server, a folder that this makes
     * goes to whoever has themes/: that folder alone, which is empty. It is made and given away from inside
     * the folder it is in, and looked at once more when it was entered, so that nothing else can take its
     * place. Where that folder is the administrator's, as one that a link leads to may be, nothing is given.
     *
     * @throws \RuntimeException
     */
    public static function haveFolderOfTheSite(string $dir, string $themesDir): void
    {
        $owner = self::newOwner($themesDir);
        $from = getcwd();
        if ($owner === null || $from === false || !@chdir(dirname($dir))) {
            self::haveFolder($dir);
            return;
        }
        try {
            $name = './' . basename($dir);
            $made = self::haveFolder($name);
            $is = @lstat($name);
            $in = @stat('.');
            if (
                $made && $is !== false && $is['uid'] === 0 && $in !== false && $in['uid'] !== 0
                && @chdir($name) && self::identity('.') === [$is['dev'], $is['ino']] && @scandir('.') === ['.', '..']
            ) {
                @chown('.', $owner['uid']);
                @chgrp('.', $owner['gid']);
            }
        } catch (\RuntimeException) {
            throw new \RuntimeException("Cannot create {$dir}.");
        } finally {
            chdir($from);
        }
    }

    /**
     * Gives a version the rights it has in its place. It is never written again, but whoever may change the
     * folder it is in may clear it away.
     *
     * @param string $in the folder it goes to
     * @throws \RuntimeException
     */
    public static function giveVersion(string $version, string $in): void
    {
        $group = self::groupFor($in);
        ThemeFiles::give($version, $group === null ? self::OPEN : self::SHARED, 0644, $group);
    }

    /**
     * What would keep this user from removing a folder, or a link, with everything in it: of each folder on the
     * way down, whether things may be taken out of it. Asking changes nothing.
     *
     * @return ?array{string, 'closed'|'sticky'|'mount'} the first thing that stays, and why: the folder is
     *         closed to this user, a folder only lets an owner take their own things out, or something else is
     *         mounted there. null: nothing that it can tell
     */
    public static function whyNotRemovable(string $path): ?array
    {
        clearstatcache(true);
        $waiting = [dirname($path) => [basename($path)]];
        while ($waiting !== []) {
            $dir = (string) array_key_first($waiting);
            $entries = $waiting[$dir];
            unset($waiting[$dir]);
            if ($entries === []) {
                continue; // an empty one goes by the folder it is in
            }
            $in = @stat($dir);
            if ($in === false || !is_writable($dir) || !is_executable($dir)) {
                return [$dir, 'closed'];
            }
            $isSticky = ($in['mode'] & 01000) !== 0 && !in_array(ThemeIncoming::user(), [0, $in['uid']], true);
            foreach ($entries as $entry) {
                $full = "{$dir}/{$entry}";
                $is = @lstat($full);
                if ($is === false) {
                    continue;
                }
                if ($isSticky && $is['uid'] !== ThemeIncoming::user()) {
                    return [$full, 'sticky'];
                }
                if (is_link($full) || !is_dir($full)) {
                    continue;
                }
                if ($is['dev'] !== $in['dev']) {
                    return [$full, 'mount'];
                }
                $inside = @scandir($full);
                if ($inside === false) {
                    return [$full, 'closed'];
                }
                $waiting[$full] = array_values(array_diff($inside, ['.', '..']));
            }
        }
        return null;
    }

    /**
     * To something that this user has just made.
     *
     * @param ?int $group the one they are for; without it they are not given to another. null: as it is
     * @return bool whether it has these rights now, or cannot get them and can be used all the same
     */
    public static function give(string $path, int $rights, ?int $group = null): bool
    {
        clearstatcache(true, $path);
        $is = @lstat($path);
        if ($is === false || is_link($path)) {
            return false;
        }
        if ($group !== null && $is['gid'] !== $group && !self::giveTo($path, $group)) {
            $rights &= 0755;
        }
        if (($is['mode'] & 07777) === $rights || @chmod($path, $rights)) {
            return true;
        }
        return is_readable($path) && (!is_dir($path) || is_executable($path));
    }

    /**
     * Where a command runs as the administrator of the server, what it made just now goes to whoever has
     * themes/, with everything in it, so that the site can replace and delete it.
     *
     * Whoever has themes/ could put something else in its place meanwhile, and must get nothing by that. So
     * every folder is entered, and only then looked at and left by what it is on the disk, and not by a path;
     * and neither a link, nor what it leads to, nor a file that is not the administrator's or that has a
     * second name, is given away.
     *
     * @throws \RuntimeException when a folder was moved while it was handed over
     */
    public static function handOver(string $path, string $themesDir): void
    {
        $owner = self::newOwner($themesDir);
        $from = getcwd();
        if ($owner === null || $from === false || !@chdir(dirname($path))) {
            return;
        }
        try {
            self::handOverHere(basename($path), $owner['uid'], $owner['gid']);
        } finally {
            chdir($from);
        }
    }

    /** @param string $name of something in the folder that the process is in */
    private static function handOverHere(string $name, int $user, int $group): void
    {
        clearstatcache(true);
        $is = @lstat($name);
        if ($is === false || $is['uid'] !== 0 || is_link($name) || (!is_dir($name) && $is['nlink'] > 1)) {
            return;
        }
        if (is_dir($name)) {
            $here = self::identity('.');
            if (!@chdir($name) || self::identity('.') !== [$is['dev'], $is['ino']]) {
                throw new \RuntimeException("{$name} was moved while it was handed over.");
            }
            foreach (@scandir('.') ?: [] as $entry) {
                $entry === '.' || $entry === '..' ?: self::handOverHere($entry, $user, $group);
            }
            if (!@chdir('..') || self::identity('.') !== $here) {
                throw new \RuntimeException("{$name} was moved while it was handed over.");
            }
        }
        // Last, so that nobody else could change what is in it until now.
        @lchown($name, $user);
        self::giveTo($name, $group);
    }

    /** @return ?array{uid: int, gid: int} who has themes/; null: this user gives nothing away */
    private static function newOwner(string $themesDir): ?array
    {
        $isRoot = function_exists('posix_geteuid') && posix_geteuid() === 0 && function_exists('lchown');
        $is = $isRoot ? @stat($themesDir) : false;
        return $is === false ? null : ['uid' => $is['uid'], 'gid' => $is['gid']];
    }

    /** @return ?array{int, int} */
    private static function identity(string $dir): ?array
    {
        clearstatcache(true);
        $is = @stat($dir);
        return $is === false ? null : [$is['dev'], $is['ino']];
    }

    /** @return ?int the group that what is made in this folder is shared with; null: none */
    private static function groupFor(string $dir): ?int
    {
        clearstatcache(true, $dir);
        $is = @stat($dir);
        return $is !== false && ($is['mode'] & 01020) === 0020 ? $is['gid'] : null;
    }

    private static function giveTo(string $path, int $group): bool
    {
        return function_exists('lchgrp') && @lchgrp($path, $group);
    }
}
