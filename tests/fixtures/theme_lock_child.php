<?php

/**
 * A second process for the theme lock's tests.
 *
 *   hold  <exclusive|shared>    takes the lock and keeps it until it is told to go on, or killed
 *   turns <file> <how many>     says it is ready and waits to be told to go; then takes it that many
 *                               times, and prints how often the file, which each holder makes and
 *                               removes, was already there
 */

declare(strict_types=1);

use Glueful\Database\Connection;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeLock;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

foreach (getenv() as $key => $value) {
    $_ENV[$key] ??= $value;
}

$nowhere = sys_get_temp_dir() . '/thallo-no-themes-here';
$lock = new ThemeLock(new Connection(), new ThemeResolver($nowhere, $nowhere));
[, $mode, $argument] = $argv;

if ($mode === 'hold') {
    $lock->$argument(static function (): void {
        echo "held\n";
        fgets(STDIN);
    });
    echo "released\n";
    exit;
}

echo "ready\n";
fgets(STDIN);
$crossed = 0;
for ($turn = 0; $turn < (int) $argv[3]; $turn++) {
    $lock->exclusive(static function () use ($argument, &$crossed): void {
        $mine = @fopen($argument, 'x');
        $crossed += $mine === false ? 1 : 0;
        usleep(20_000);
        @unlink($argument);
    });
}
echo "{$turn} turns, {$crossed} crossed\n";
