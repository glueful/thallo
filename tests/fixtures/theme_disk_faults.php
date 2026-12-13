<?php

/**
 * The disk as a child process is to find it, for what no test can have of a real one everywhere. PHP looks
 * for a function in the namespace of whoever calls it first. `$themeDisk` says what is different:
 *
 *   no-chmod   rights cannot be changed, as on a mount that belongs to another user
 *   no-move    a folder cannot be renamed to where it goes, as on another disk
 *   reads      nothing; each file that is opened by its name in $themeDiskCounts is printed
 */

namespace Thallo\Render\Themes\Store {
    function chmod(string $path, int $rights): bool
    {
        return $GLOBALS['themeDisk'] !== 'no-chmod' && \chmod($path, $rights);
    }

    function rename(string $from, string $to): bool
    {
        return !($GLOBALS['themeDisk'] === 'no-move' && is_dir($from)) && \rename($from, $to);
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
