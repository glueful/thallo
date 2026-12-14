<?php

/**
 * A second process for the tests of the lock on live content.
 *
 *   writer    holds it as a writer does, until it is told to go on
 *   change    holds it as a change of theme does, until it is told to go on
 *   moment    does that for half a second, and stores a setting as it does
 *   waiting   says it is asking, then waits for it as a change of theme does
 */

declare(strict_types=1);

use Glueful\Database\Connection;
use Thallo\Core\Content\Live\PgLiveContentLock;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

foreach (getenv() as $key => $value) {
    $_ENV[$key] ??= $value;
}

$lock = new PgLiveContentLock(new Connection(), 60.0);
$hold = static function (): void {
    echo "held\n";
    fgets(STDIN);
};

if ($argv[1] === 'writer') {
    $lock->whileWriting($hold);
} elseif ($argv[1] === 'moment') {
    $db = new Connection();
    (new PgLiveContentLock($db))->whileNobodyWrites(static function () use ($db): void {
        echo "held\n";
        usleep(500_000);
        $db->getPDO()->exec("INSERT INTO settings (key, value) VALUES ('live_content_child', 'stored')");
    });
} else {
    echo $argv[1] === 'waiting' ? "asking\n" : '';
    $lock->whileNobodyWrites($hold);
}
echo "released\n";
