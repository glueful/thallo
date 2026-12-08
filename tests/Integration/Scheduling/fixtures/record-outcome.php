<?php

/**
 * Child process for SchedulerOutcomeStoreTest's concurrency cases: records one scheduled-task
 * outcome through the real SchedulerOutcomeStore in its own OS process, and so its own database
 * session, against the shared test database (already migrated by `composer test:migrate`).
 *
 * argv: <mode> <job_id> <ok 0|1> <t> <error> <signal_dir>
 *
 * Writes {signal_dir}/{mode}.pid (its pg_backend_pid()) first, then:
 * - hold:   inLockedRow() with a change that writes {signal_dir}/hold.locked, waits (10 ms polls,
 *           10 s cap) for {signal_dir}/go, then applies the outcome;
 * - record: record(), then writes {signal_dir}/record.done.
 *
 * Exits 0 on success, 1 with the error on stderr otherwise.
 */

declare(strict_types=1);

require __DIR__ . '/../../../../vendor/autoload.php';

use Glueful\Database\Connection;
use Glueful\Framework;
use Thallo\Core\Content\Scheduling\SchedulerOutcomes;
use Thallo\Core\Content\Scheduling\SchedulerOutcomeStore;

// The framework's env() reads $_ENV only: mirror the process env (CI's DB_PGSQL_*,
// DB_POOLING_ENABLED) before boot, as tests/fixtures/product_link_race_child.php does.
foreach (getenv() as $key => $value) {
    $_ENV[$key] ??= $value;
}

[, $mode, $jobId, $ok, $t, $error, $signalDir] = $argv;

try {
    $root = dirname(__DIR__, 4);
    $context = Framework::create($root)
        ->withConfigDir($root . '/config')
        ->withEnvironment('testing')
        ->boot()
        ->getContext();
    $container = $context->getContainer();

    $pid = $container->get(Connection::class)->query()->executeRawFirst('SELECT pg_backend_pid() AS pid');
    file_put_contents($signalDir . '/' . $mode . '.pid', (string) ($pid['pid'] ?? ''));

    $outcome = $ok === '1'
        ? ['ok' => true, 'finished_us' => (int) $t]
        : [
            'ok' => false,
            'finished_us' => (int) $t,
            'error' => $error,
            'exception_class' => \RuntimeException::class,
            'phase' => 'run',
            'release_error' => null,
        ];

    $store = $container->get(SchedulerOutcomeStore::class);

    switch ($mode) {
        case 'hold':
            $hold = static function (array $row) use ($signalDir, $outcome): array {
                file_put_contents($signalDir . '/hold.locked', '1');
                $deadline = microtime(true) + 10.0;
                while (!is_file($signalDir . '/go') && microtime(true) < $deadline) {
                    usleep(10_000);
                }

                return SchedulerOutcomes::apply($row, $outcome);
            };
            $store->inLockedRow($jobId, 'outcome-race', 'config', $hold);
            break;

        case 'record':
            $store->record($jobId, 'outcome-race', 'config', $outcome);
            file_put_contents($signalDir . '/record.done', '1');
            break;

        default:
            throw new \RuntimeException("Unknown mode: {$mode}");
    }
} catch (\Throwable $e) {
    fwrite(STDERR, $e::class . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    exit(1);
}

exit(0);
