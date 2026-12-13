<?php

/**
 * The disk as a child process is to find it, for what no test can have of a real one everywhere. PHP looks
 * for a function in the namespace of whoever calls it first. `$themeDisk` says what is different:
 *
 *   no-chmod   rights cannot be changed, as on a mount that belongs to another user
 *   no-move    a folder cannot be renamed to where it goes, as on another disk
 *   altered    so too, and what is copied there instead is not what it was
 *   no-copy    no file can be copied
 *   full       so too, and there is no room left
 *   others     each user's first folder for what waits belongs to somebody else
 *   one-owner  everything belongs to one user, whoever makes it, and this process is another
 *   no-posix   PHP cannot say who the user is
 *   no-group   nothing belongs to the group of themes/, and nothing can be given to it
 *   an-hour-later  the versions and the copies that were there when the process began are an hour older
 *   blinks     the record cannot be read at the moment a review asks what Restore would go back to
 *   dies       the process is killed at the fourth file that it removes below themes/
 *   stuck      no folder can be renamed to be taken away
 *   stuck, dies  both
 *   arrives    a theme is put into an empty folder at the moment that is to go
 *   reads      nothing; each file that is opened by its name in $themeDiskCounts is printed
 */

namespace Thallo\Render\Themes\Store {
    function chmod(string $path, int $rights): bool
    {
        return $GLOBALS['themeDisk'] !== 'no-chmod' && \chmod($path, $rights);
    }

    function rename(string $from, string $to): bool
    {
        $isElsewhere = in_array($GLOBALS['themeDisk'], ['no-move', 'altered'], true)
            && is_dir($from) && !str_contains($to, '/.incoming');
        $isStuck = str_starts_with($GLOBALS['themeDisk'], 'stuck') && str_contains($to, '-deleted-');
        !str_contains($to, '-deleted-') ?: themeArrivesIn($from);
        return !$isElsewhere && !$isStuck && \rename($from, $to);
    }

    function rmdir(string $dir): bool
    {
        themeArrivesIn($dir);
        return \rmdir($dir);
    }

    function themeArrivesIn(string $dir): void
    {
        $isEmpty = preg_match('~/themes/[a-z0-9]+\z~', $dir) === 1 && \scandir($dir) === ['.', '..'];
        if ($isEmpty && $GLOBALS['themeDisk'] === 'arrives') {
            file_put_contents("{$dir}/theme.json", 'new');
        }
    }

    function unlink(string $file): bool
    {
        static $count = 0;
        $isCounted = str_ends_with($GLOBALS['themeDisk'], 'dies') && preg_match('~/(assets|templates)/~', $file) === 1;
        if ($isCounted && ++$count === 4) {
            posix_kill(getmypid(), SIGKILL);
        }
        return \unlink($file);
    }

    function copy(string $from, string $to): bool
    {
        if (in_array($GLOBALS['themeDisk'], ['no-copy', 'full'], true)) {
            return false;
        }
        $done = \copy($from, $to);
        if ($GLOBALS['themeDisk'] === 'altered' && str_contains($to, '/.installed/')) {
            file_put_contents($to, 'x', FILE_APPEND);
        }
        return $done;
    }

    /** @return array<int|string,int>|false */
    function lstat(string $path): array|false
    {
        $is = \lstat($path);
        $isTheirs = preg_match('~/\.incoming-\d+(/reviews)?\z~', $path) === 1;
        if ($is !== false && $isTheirs && $GLOBALS['themeDisk'] === 'others') {
            $is['uid'] = 4711;
        }
        $isLeft = $is !== false && $is['ctime'] <= $_SERVER['REQUEST_TIME']
            && preg_match('~/\.installed/.|/\.incoming-\d+/[0-9a-f]{16}(/|\z)~', $path) === 1;
        if ($isLeft && $GLOBALS['themeDisk'] === 'an-hour-later') {
            $is['ctime'] -= 3600;
        }
        if ($is !== false && $GLOBALS['themeDisk'] === 'no-group') {
            $is['gid'] = 4711;
        }
        return $is;
    }

    function lchgrp(string $path, int $group): bool
    {
        return $GLOBALS['themeDisk'] !== 'no-group' && \lchgrp($path, $group);
    }

    function posix_geteuid(): int
    {
        return $GLOBALS['themeDisk'] === 'one-owner' ? 4712 : \posix_geteuid();
    }

    function function_exists(string $name): bool
    {
        return !($GLOBALS['themeDisk'] === 'no-posix' && str_starts_with($name, 'posix_')) && \function_exists($name);
    }

    function file_get_contents(string $file): string|false
    {
        $isAsked = $GLOBALS['themeDisk'] === 'blinks' && str_ends_with($file, '.json')
            && in_array('previousThen', array_column(debug_backtrace(), 'function'), true);
        return $isAsked ? false : \file_get_contents($file);
    }

    /** @return resource|false */
    function fopen(string $file, string $mode)
    {
        if ($GLOBALS['themeDisk'] === 'reads' && str_ends_with($file, '/counted.txt')) {
            echo 'read ' . basename(dirname($file, 2)) . "\n";
        }
        return \fopen($file, $mode);
    }
}

namespace Thallo\Render\Themes {
    function disk_free_space(string $dir): float|false
    {
        return $GLOBALS['themeDisk'] === 'full' ? 0.0 : \disk_free_space($dir);
    }

    function chmod(string $path, int $rights): bool
    {
        return $GLOBALS['themeDisk'] !== 'no-chmod' && \chmod($path, $rights);
    }
}

namespace Thallo\Render\Themes\Archive {
    function chmod(string $path, int $rights): bool
    {
        return $GLOBALS['themeDisk'] !== 'no-chmod' && \chmod($path, $rights);
    }
}
