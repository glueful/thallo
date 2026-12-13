<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/**
 * Who may use what Thallo makes in themes/, whatever the umask is. The site and a terminal may run as two
 * users who share themes/ through its group: where that may write to themes/, it may write to each folder
 * made in it as well, so that neither user shuts the other out. Nobody else gets a right from that.
 *
 * Each thing goes by the folder it is made in, so what themes/ says holds all the way down. A folder that
 * a group may write to also hands that group on (setgid).
 *
 * Where everybody may write to a folder, and may also put another thing in the place of one that is there,
 * closing what is in it keeps nobody out but the site's other user. So there what waits ({@see CLOSED}) is
 * for everybody as well. What is installed is not: that keeps the rights it has anywhere.
 *
 * What a mount does not let anybody change stays as it is, where that is good enough for this user.
 */
final class ThemeRights
{
    /** Of a folder: for its owner alone, or open to whoever reads the site's files. */
    public const CLOSED = 0700;
    public const OPEN = 0755;

    private const GROUP = 02070;

    /**
     * @param ?int $rights without those of the group; null: as the folder it is made in
     * @throws \RuntimeException also when it is there already
     */
    public static function makeFolder(string $dir, ?int $rights = null): void
    {
        [$rights, $group] = self::ofFolderIn(dirname($dir), $rights);
        // Right from its first moment. Changing it later would take a group's setgid from a user who is
        // not in that group.
        $umask = umask(0777 & ~$rights);
        $made = @mkdir($dir, $rights & 0777);
        umask($umask);
        if (!$made || !self::give($dir, $rights, $group)) {
            throw new \RuntimeException("Cannot create {$dir}.");
        }
    }

    /**
     * The folder, made if it is not there. One of this user's that is closed to those who may write to the
     * folder it is in, as it was made before they could or by hand, is opened to them; never what a link
     * leads to, which may be anything of this user's.
     *
     * @return bool whether it was made just now
     * @throws \RuntimeException
     */
    public static function haveFolder(string $dir, int $rights): bool
    {
        clearstatcache(true, $dir);
        if (!is_dir($dir)) {
            try {
                self::makeFolder($dir, $rights);
                return true;
            } catch (\RuntimeException $e) {
                clearstatcache(true, $dir);
                return is_dir($dir) ? false : throw $e; // another made it in the meantime
            }
        }
        [$rights, $group] = self::ofFolderIn(dirname($dir), $rights);
        $is = @lstat($dir);
        $isOwn = $is !== false && function_exists('posix_geteuid') && $is['uid'] === posix_geteuid();
        // With neither, it has what its owner gave it.
        if ($isOwn && ($group !== null || ($rights & 0002) !== 0)) {
            $isOpen = ($group ?? $is['gid']) === $is['gid'] && ($is['mode'] & $rights & 0777) === ($rights & 0777);
            $isOpen || self::give($dir, ($is['mode'] & 07777) | $rights, $group);
        }
        return false;
    }

    /**
     * @param ?int $rights as {@see makeFolder()} has them
     * @return array{int, ?int} all of its rights, and the group it has to have for them
     */
    private static function ofFolderIn(string $parent, ?int $rights): array
    {
        [$in, $group] = self::of($parent);
        if ($rights !== self::OPEN && self::isForEverybody($in)) {
            return [0777 | ($in & 02000), null];
        }
        return [($rights ?? (0700 | ($in & 0055))) | ($group === null ? 0 : self::GROUP), $group];
    }

    /** With a sticky bit nobody can move or remove what is another's, so there closing something helps. */
    private static function isForEverybody(int $rights): bool
    {
        return ($rights & 01002) === 0002;
    }

    /** To a file that this user has just made. @return bool false: it cannot even be read */
    public static function giveFile(string $file, ?int $rights = null): bool
    {
        [$in, $group] = self::of(dirname($file));
        return match (true) {
            $rights !== null => self::give($file, $rights, null),
            self::isForEverybody($in) => self::give($file, 0666, null),
            default => self::give($file, 0600 | ($in & 0044) | ($group === null ? 0 : 0060), $group),
        };
    }

    /**
     * Whether it has these rights now, or cannot get them and can be used all the same.
     *
     * @param ?int $group the one they are for; without it they are not given to another. null: as it is
     */
    public static function give(string $path, int $rights, ?int $group): bool
    {
        clearstatcache(true, $path);
        $is = @lstat($path);
        if ($is === false || is_link($path)) {
            return false;
        }
        if ($group !== null && $is['gid'] !== $group && !self::giveTo($path, $group)) {
            $rights &= ($rights & 0007) === 0 ? 05700 : 05755;
        }
        if (($is['mode'] & 07777) === $rights || @chmod($path, $rights)) {
            return true;
        }
        return is_readable($path) && (!is_dir($path) || is_executable($path));
    }

    /**
     * The rights of a folder, and its group where that may write there.
     *
     * @return array{int, ?int}
     */
    public static function of(string $dir): array
    {
        clearstatcache(true, $dir);
        $is = @stat($dir);
        return $is === false ? [0, null] : [$is['mode'] & 07777, ($is['mode'] & 0020) !== 0 ? $is['gid'] : null];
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

    private static function giveTo(string $path, int $group): bool
    {
        return function_exists('lchgrp') && @lchgrp($path, $group);
    }
}
