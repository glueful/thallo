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
     * Where a command runs as the administrator of the server, a folder it made just now goes to whoever
     * has themes/. Never what a link leads to, so that nobody else's files can be given away.
     */
    public static function handOver(string $dir, string $themesDir): void
    {
        $owner = function_exists('posix_geteuid') && posix_geteuid() === 0 ? @stat($themesDir) : false;
        if ($owner !== false && function_exists('lchown')) {
            @lchown($dir, $owner['uid']);
            self::giveTo($dir, $owner['gid']);
        }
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
