<?php

/**
 * Cleans a themes folder once, as if an hour and more had passed, for tests that run two at once or end
 * one in the middle. The lock on theme changes is taken to be held.
 *
 *   theme_cleanup_child.php <themes dir> <twig cache dir>
 */

declare(strict_types=1);

use Thallo\Core\Tests\Support\HeldThemeLock;
use Thallo\Render\Themes\Store\ThemeCleanup;
use Thallo\Render\Themes\Store\ThemeIncoming;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$cleanup = new ThemeCleanup($argv[1], $argv[2], new ThemeIncoming($argv[1]), new HeldThemeLock());
echo "ready\n";
fgets(STDIN);
$cleanup->run(time() + 3700);
echo "done\n";
