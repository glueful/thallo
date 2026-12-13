<?php

/**
 * Uses a themes folder on a disk, or with a PHP, that no test can have for real. It prints what came of it.
 *
 *   wait <themes folder> <disk>       makes the folder for what waits and prints its name, or why not
 *   install <themes folder> <disk>    writes a record into .installed
 */

declare(strict_types=1);

use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\ThemeChangeRefused;

[, $do, $themes, $themeDisk] = $argv;
require dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/theme_disk_faults.php';

try {
    if ($do === 'install') {
        (new ThemeRecords($themes))->write(ThemeRecord::installed('aurora', ThemeRecord::newId()));
        echo "written\n";
        exit;
    }
    $incoming = new ThemeIncoming($themes);
    $incoming->make();
    echo basename($incoming->path()), $incoming->isUsable() ? '' : ' cannot be used', "\n";
} catch (\RuntimeException $e) {
    echo ThemeChangeRefused::unwritable($themes, $e, false)->getMessage(), "\n";
}
