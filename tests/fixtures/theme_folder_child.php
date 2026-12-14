<?php

/**
 * Uses a themes folder on a disk, or with a PHP, that no test can have for real. It prints what came of it.
 *
 *   wait <themes folder> <disk>       makes the folder for what waits and prints its name, or why not
 *   install <themes folder> <disk>    writes a record into .installed
 *   sweep <themes folder> <disk>      clears away what is old, in two hours; prints what is logged
 *   busy <themes folder> <disk>       makes and removes 300 copies, each time with nothing left behind
 */

declare(strict_types=1);

use Psr\Log\AbstractLogger;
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
    $log = new class extends AbstractLogger {
        public function log($level, string|\Stringable $message, array $context = []): void
        {
            echo "{$level}: {$message}\n";
        }
    };
    $incoming = new ThemeIncoming($themes, $log);
    if ($do === 'sweep') {
        $incoming->sweep(time() + 7200);
        exit;
    }
    if ($do === 'busy') {
        $failed = 0;
        for ($i = 0; $i < 300; $i++) {
            try {
                $copy = $incoming->newCopy();
                is_dir($copy) && file_put_contents("{$copy}/a", 'a') === 1 ?: $failed++;
                unlink("{$copy}/a");
                rmdir($copy);
            } catch (\RuntimeException) {
                $failed++;
            }
            $incoming->tidy();
        }
        echo "{$i} made, {$failed} failed\n";
        exit;
    }
    $incoming->in(static fn (string $dir): string => $dir);
    echo basename($incoming->path()), $incoming->isUsable() ? '' : ' cannot be used', "\n";
} catch (\RuntimeException $e) {
    echo ThemeChangeRefused::unwritable($themes, $e, false)->getMessage(), "\n";
}
