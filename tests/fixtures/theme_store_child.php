<?php

/**
 * A second process for the theme store's tests.
 *
 *   hold  <version dir>               takes a lease and keeps it until it is told to go on, or killed
 *   alone <version dir> <ms> [<pid>]  holds the lease file exclusively for a moment, as a probe does, and
 *                                     meanwhile keeps interrupting that process
 *   remove <version dir> <ms>         the same, and then removes the version and the file, as cleanup does
 *   read  <themes dir> <name>         keeps resolving the theme and reading its file; prints how often it was lost
 *   drop  <themes dir> <name> <a> <b> takes a's lease alone, and once a reader waits, names b and removes a
 *   once  <themes dir> <name> <a>     writes one record, and prints why it could not
 *   write <themes dir> <name> <a> <b> keeps replacing the record, one version then the other
 */

declare(strict_types=1);

use Thallo\Render\Themes\Store\ThemeLease;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

[, $mode, $path] = $argv;

if ($mode === 'hold') {
    $lease = ThemeLease::hold($path);
    echo $lease === null ? "none\n" : "held\n";
    fgets(STDIN);
    exit;
}

if ($mode === 'alone' || $mode === 'remove') {
    $handle = fopen($path . '.lease', 'r');
    flock($handle, LOCK_EX);
    echo "alone\n";
    for ($ms = 0; $ms < (int) $argv[3]; $ms += 20) {
        usleep(20_000);
        if (isset($argv[4])) {
            posix_kill((int) $argv[4], SIGALRM);
        }
    }
    if ($mode === 'remove') {
        exec('rm -rf ' . escapeshellarg($path));
        unlink($path . '.lease');
    }
    exit;
}

if ($mode === 'read') {
    $resolver = new ThemeResolver($path, $path);
    $reads = $lost = 0;
    echo "reading\n";
    stream_set_blocking(STDIN, false);
    while (fgets(STDIN) === false && !feof(STDIN)) {
        $theme = $resolver->resolve($argv[3]);
        if ($theme !== null) {
            // Twice, some time apart: the folder has to last as long as the lease on it.
            // Now and then that is several changes later.
            foreach ([0, $reads % 4 === 0 ? 30_000 : 300] as $wait) {
                usleep($wait);
                $lost += @file_get_contents($theme->dir . '/theme.json') === $theme->version ? 0 : 1;
            }
            $reads++;
        }
        $resolver->forget();
        usleep(random_int(0, 300));
    }
    echo "{$reads} reads, {$lost} lost\n";
    exit;
}

$records = new ThemeRecords($path);

if ($mode === 'drop') {
    $dir = "{$path}/.installed/{$argv[3]}/{$argv[4]}";
    $handle = fopen($dir . '.lease', 'r');
    flock($handle, LOCK_EX);
    echo "alone\n";
    usleep(300_000); // the reader reads the old record and waits for the lease
    $records->write(ThemeRecord::installed($argv[3], $argv[5]));
    exec('rm -rf ' . escapeshellarg($dir) . ' ' . escapeshellarg($dir . '.lease'));
    exit;
}

if ($mode === 'once') {
    try {
        $records->write(ThemeRecord::installed($argv[3], $argv[4]));
        echo "written\n";
    } catch (RuntimeException $e) {
        echo $e->getMessage(), "\n";
    }
    exit;
}

$made = [ThemeRecord::installed($argv[3], $argv[4]), ThemeRecord::installed($argv[3], $argv[5])];
stream_set_blocking(STDIN, false);
for ($i = 0; fgets(STDIN) === false && !feof(STDIN); $i++) {
    $records->write($made[$i % 2]);
    if ($i === 0) {
        echo "writing\n";
    }
}
