<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Scheduling;

use Glueful\Events\Scheduler\ScheduledJobFailed;
use Glueful\Scheduler\JobScheduler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Thallo\Core\Content\Scheduling\SchedulerOutcomeRecorder;
use Thallo\Core\Content\Scheduling\SchedulerOutcomeStore;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * The scheduler-outcome store and recorder (scheduler failures design, "Recording") against the
 * real test database: one row per task id, serialized writes that never lose an update, and a
 * recorder that skips ambiguous ids and never fails a tick.
 *
 * The concurrency cases prove real contention rather than hope for it: a `hold` child takes the
 * row in an open transaction and waits; a `record` child is then observed waiting on a lock in
 * pg_stat_activity before the hold is released.
 */
final class SchedulerOutcomeStoreTest extends AppTestCase
{
    private const TABLE = 'thallo_scheduler_task_outcomes';
    private const JOB = 'mem:outcome-race';

    /** @var list<string> */
    private array $signalDirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearOutcomes();
    }

    protected function tearDown(): void
    {
        $this->clearOutcomes();
        foreach ($this->signalDirs as $dir) {
            foreach ((array) glob($dir . '/*') as $file) {
                @unlink((string) $file);
            }
            @rmdir($dir);
        }
        parent::tearDown();
    }

    public function testRecordsAFailureThenClearsOnLaterSuccess(): void
    {
        $store = $this->store();
        $store->record('db:nightly', 'nightly', 'database', [
            'ok' => false,
            'finished_us' => 100,
            'error' => "it\n  broke",
            'exception_class' => \RuntimeException::class,
            'phase' => 'run',
            'release_error' => null,
        ]);

        $row = $store->all()['db:nightly'];
        self::assertTrue($row['failing']);
        self::assertSame('it broke', $row['last_error']);
        self::assertSame(100, $row['last_failure_us']);
        self::assertNull($row['last_success_us']);
        self::assertSame('nightly', $row['name']);
        self::assertSame('database', $row['source']);
        self::assertSame('run', $row['last_failure_phase']);
        self::assertSame(\RuntimeException::class, $row['last_exception_class']);

        $store->record('db:nightly', 'nightly', 'database', ['ok' => true, 'finished_us' => 101]);

        $row = $store->all()['db:nightly'];
        self::assertFalse($row['failing']);
        self::assertSame(101, $row['last_success_us']);
        self::assertSame('it broke', $row['last_error']);
    }

    public function testConcurrentRecordWaitsOnAnExistingRow(): void
    {
        // A failure at 100 holds the row; a success at 200 waits, then lands: the task is OK.
        $this->seedRow();
        $this->race(holdOk: false, holdT: 100, recordOk: true, recordT: 200);
        $row = $this->onlyRow();
        self::assertSame(100, $row['last_failure_us']);
        self::assertSame(200, $row['last_success_us']);
        self::assertFalse($row['failing']);

        // Times swapped: the later failure wins the verdict whichever lands second.
        $this->clearOutcomes();
        $this->seedRow();
        $this->race(holdOk: false, holdT: 200, recordOk: true, recordT: 100);
        $row = $this->onlyRow();
        self::assertSame(200, $row['last_failure_us']);
        self::assertSame(100, $row['last_success_us']);
        self::assertTrue($row['failing']);
        self::assertSame('boom', $row['last_error']);
    }

    public function testConcurrentFirstRecordCreatesOneRow(): void
    {
        // No row: hold's insert-if-missing creates it inside its open transaction, and record's
        // insert-if-missing waits on that uncommitted key.
        $this->race(holdOk: false, holdT: 100, recordOk: true, recordT: 200);

        $row = $this->onlyRow();
        self::assertSame(100, $row['last_failure_us']);
        self::assertSame(200, $row['last_success_us']);
        self::assertSame('boom', $row['last_error']);
        self::assertFalse($row['failing']);
    }

    public function testRecorderIgnoresAmbiguousEvents(): void
    {
        $this->container()->get(EventDispatcherInterface::class)->dispatch(new ScheduledJobFailed(
            'mem:twin',
            'twin',
            '* * * * *',
            true,
            new \DateTimeImmutable(),
            new \DateTimeImmutable(),
            1.0,
            ScheduledJobFailed::PHASE_RUN,
            'boom',
            \RuntimeException::class,
            null,
        ));

        self::assertSame([], $this->store()->all());
    }

    public function testRecorderDispatchedThroughTheContainerRecordsAFailure(): void
    {
        $this->container()->get(EventDispatcherInterface::class)->dispatch(new ScheduledJobFailed(
            'db:nightly',
            'nightly',
            '* * * * *',
            false,
            new \DateTimeImmutable('@100'),
            new \DateTimeImmutable('2026-12-08 10:00:00.123456 UTC'),
            1.0,
            ScheduledJobFailed::PHASE_ACQUIRE,
            'no lock',
            \RuntimeException::class,
            null,
        ));

        $row = $this->store()->all()['db:nightly'] ?? null;
        self::assertNotNull($row);
        self::assertSame('database', $row['source']);
        self::assertSame('acquire', $row['last_failure_phase']);
        self::assertSame(
            (int) (new \DateTimeImmutable('2026-12-08 10:00:00.123456 UTC'))->format('Uu'),
            $row['last_failure_us'],
        );
    }

    public function testRecorderSwallowsAStoreFailure(): void
    {
        $throwingStore = new class ($this->connection()) extends SchedulerOutcomeStore {
            public function record(string $jobId, string $name, string $source, array $outcome): void
            {
                throw new \RuntimeException('store down');
            }
        };
        $dispatcher = new class (new SchedulerOutcomeRecorder($throwingStore)) implements EventDispatcherInterface {
            public ?\Throwable $escaped = null;
            public int $dispatched = 0;

            public function __construct(private readonly SchedulerOutcomeRecorder $recorder)
            {
            }

            public function dispatch(object $event): object
            {
                $this->dispatched++;
                try {
                    ($this->recorder)($event);
                } catch (\Throwable $e) {
                    $this->escaped = $e;
                }

                return $event;
            }
        };

        $scheduler = $this->scheduler($dispatcher);
        $scheduler->register('* * * * *', static function (): never {
            throw new \RuntimeException('task broke');
        }, 'outcome-broken');

        $results = $scheduler->runDueJobs();

        self::assertCount(1, $results);
        self::assertFalse($results[0]['ok']);
        self::assertSame('task broke', $results[0]['error']);
        self::assertSame(1, $dispatcher->dispatched);
        self::assertNull($dispatcher->escaped, 'the recorder must swallow a store failure');
    }

    public function testRealTickRecordsBothOutcomes(): void
    {
        $scheduler = $this->scheduler(null);
        $scheduler->register('* * * * *', static function (): never {
            throw new \RuntimeException('boom');
        }, 'outcome-failing');
        $scheduler->register('* * * * *', static fn (): string => 'done', 'outcome-passing');

        $scheduler->runDueJobs();

        $all = $this->store()->all();
        self::assertArrayHasKey('mem:outcome-failing', $all);
        self::assertArrayHasKey('mem:outcome-passing', $all);
        self::assertTrue($all['mem:outcome-failing']['failing']);
        self::assertSame('boom', $all['mem:outcome-failing']['last_error']);
        self::assertSame('config', $all['mem:outcome-failing']['source']);
        self::assertFalse($all['mem:outcome-passing']['failing']);
        self::assertNotNull($all['mem:outcome-passing']['last_success_us']);
    }

    // ------------------------------------------------------------------
    // helpers
    // ------------------------------------------------------------------

    private function store(): SchedulerOutcomeStore
    {
        return $this->container()->get(SchedulerOutcomeStore::class);
    }

    /**
     * A real JobScheduler on the app context with only the jobs a test registers: the config and
     * stored jobs are not loaded, so a due config job never runs inside a test.
     */
    private function scheduler(?EventDispatcherInterface $events): JobScheduler
    {
        return new class (null, $this->appContext(), $events) extends JobScheduler {
            public function loadCoreJobsFromConfig(): void
            {
            }

            protected function loadJobsFromDatabase(): void
            {
            }
        };
    }

    private function clearOutcomes(): void
    {
        $this->connection()->table(self::TABLE)->where('job_id', '!=', '')->delete();
    }

    private function seedRow(): void
    {
        $this->connection()->table(self::TABLE)->insert([
            'job_id' => self::JOB,
            'name' => 'outcome-race',
            'source' => 'config',
            'failing' => false,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /** @return array<string, mixed> */
    private function onlyRow(): array
    {
        $rows = $this->connection()->table(self::TABLE)->where('job_id', '=', self::JOB)->get();
        self::assertCount(1, $rows);

        return $this->store()->all()[self::JOB];
    }

    /**
     * Run the hold/record pair: hold takes the row and waits; record is observed waiting on a
     * lock (and not done); then hold is released and both must exit 0 with record done.
     */
    private function race(bool $holdOk, int $holdT, bool $recordOk, int $recordT): void
    {
        $dir = sys_get_temp_dir() . '/thallo-outcome-race-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($dir));
        $this->signalDirs[] = $dir;

        $hold = $this->launch('hold', $holdOk, $holdT, $dir);
        $record = null;
        try {
            self::assertTrue(
                $this->waitFor(static fn (): bool => is_file($dir . '/hold.locked'), 5.0),
                'the hold child never took the row: ' . $this->childOutput($dir, 'hold'),
            );

            $record = $this->launch('record', $recordOk, $recordT, $dir);
            self::assertTrue(
                // The file exists before its content is in it.
                $this->waitFor(static fn (): bool => @file_get_contents($dir . '/record.pid') > '', 5.0),
                'the record child never reported its backend pid: ' . $this->childOutput($dir, 'record'),
            );
            $pid = (int) file_get_contents($dir . '/record.pid');
            self::assertGreaterThan(0, $pid);

            self::assertTrue(
                $this->waitFor(fn (): bool => $this->waitEventType($pid) === 'Lock', 5.0),
                'the record child was never seen waiting on a lock',
            );
            self::assertFileDoesNotExist($dir . '/record.done');
        } finally {
            touch($dir . '/go');
            $holdExit = $this->finish($hold);
            $recordExit = $record === null ? null : $this->finish($record);
        }

        self::assertSame(0, $holdExit, 'hold child failed: ' . $this->childOutput($dir, 'hold'));
        self::assertSame(0, $recordExit, 'record child failed: ' . $this->childOutput($dir, 'record'));
        self::assertFileExists($dir . '/record.done');
    }

    /** @return resource */
    private function launch(string $mode, bool $ok, int $t, string $dir)
    {
        $process = proc_open(
            [
                PHP_BINARY,
                __DIR__ . '/fixtures/record-outcome.php',
                $mode,
                self::JOB,
                $ok ? '1' : '0',
                (string) $t,
                'boom',
                $dir,
            ],
            [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', $dir . '/' . $mode . '.out', 'w'],
                2 => ['file', $dir . '/' . $mode . '.err', 'w'],
            ],
            $pipes,
        );
        self::assertIsResource($process);

        return $process;
    }

    /** @param resource $process */
    private function finish($process): ?int
    {
        $deadline = microtime(true) + 30.0;
        while (microtime(true) < $deadline) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                proc_close($process);

                return $status['exitcode'];
            }
            usleep(20_000);
        }
        proc_terminate($process, 9);
        proc_close($process);

        return null;
    }

    private function waitFor(\Closure $condition, float $seconds): bool
    {
        $deadline = microtime(true) + $seconds;
        while (microtime(true) < $deadline) {
            if ($condition()) {
                return true;
            }
            usleep(10_000);
        }

        return $condition();
    }

    private function waitEventType(int $pid): ?string
    {
        $row = $this->connection()->query()->executeRawFirst(
            'SELECT wait_event_type FROM pg_stat_activity WHERE pid = ?',
            [$pid],
        );

        return $row === null ? null : ($row['wait_event_type'] ?? null);
    }

    private function childOutput(string $dir, string $mode): string
    {
        $read = static fn (string $file): string => is_file($file) ? (string) file_get_contents($file) : '';

        return trim($read($dir . '/' . $mode . '.out') . ' ' . $read($dir . '/' . $mode . '.err'));
    }
}
