<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Thallo\Contracts\Themes\ThemeChangeBusy;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Core\Content\Palette\PaletteFence;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcess;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeLock;

/** One change to the themes at a time, whichever process makes it. */
final class ThemeLockTest extends AppTestCase
{
    use ChildProcesses;
    use InstalledThemes;

    /** @var list<ChildProcess> */
    private array $children = [];

    protected function tearDown(): void
    {
        foreach ($this->children as $child) {
            $child->kill();
        }
        $this->removeInstalledThemes();
        parent::tearDown();
    }

    public function testTwoProcessesNeverHoldItTogether(): void
    {
        $file = sys_get_temp_dir() . '/thallo-theme-lock-' . bin2hex(random_bytes(4));
        $children = [$this->child('turns', $file, '4'), $this->child('turns', $file, '4')];
        foreach ($children as $child) {
            $child->waitFor('ready');
        }
        foreach ($children as $child) {
            $child->signal('go');
        }
        foreach ($children as $child) {
            self::assertSame("ready\n4 turns, 0 crossed\n", $child->finish());
        }
    }

    public function testSharedHoldersCoexistAndBlockExclusive(): void
    {
        $this->holder('shared');

        self::assertSame('done', $this->lock(0.2)->shared(static fn (): string => 'done'));
        $this->expectException(ThemeChangeBusy::class);
        $this->lock(0.2)->exclusive(static fn () => self::fail('it is held'));
    }

    public function testAnExclusiveHolderBlocksSharedOnes(): void
    {
        $this->holder('exclusive');

        $this->expectException(ThemeChangeBusy::class);
        $this->lock(0.2)->shared(static fn () => self::fail('it is held'));
    }

    public function testItGivesUpAfterTheWait(): void
    {
        $holder = $this->holder('exclusive');
        $lock = $this->lock(1.0);

        $from = microtime(true);
        try {
            $lock->exclusive(static fn () => self::fail('it is held'));
            self::fail('it did not give up');
        } catch (ThemeChangeBusy $e) {
            self::assertSame('Another theme change is running. Try again in a moment.', $e->getMessage());
        }
        $waited = microtime(true) - $from;
        self::assertGreaterThanOrEqual(1.0, $waited);
        self::assertLessThan(8.0, $waited, 'it gave up for another reason');

        $holder->signal('go on');
        $holder->waitFor('released');
        self::assertSame('done', $lock->exclusive(static fn (): string => 'done'), 'and can be asked again');
    }

    public function testAKilledHolderReleasesIt(): void
    {
        $this->holder('exclusive')->kill();

        self::assertSame('done', $this->lock(2.0)->exclusive(static fn (): string => 'done'));
    }

    #[DataProvider('modes')]
    public function testItRefusesInsideATransaction(string $mode): void
    {
        $lock = $this->lock(0.2);
        $db = $this->connection();
        $refused = 0;
        $try = static function () use ($lock, $mode, &$refused): void {
            try {
                $lock->$mode(static fn () => self::fail('it ran inside a transaction'));
            } catch (\LogicException) {
                $refused++;
            }
        };
        $db->transaction($try);

        // TemplateRepository::save() begins its own on the handle itself.
        $db->getPDO()->beginTransaction();
        $try();
        $db->getPDO()->rollBack();

        self::assertSame(2, $refused);
    }

    /** @return array<string,array{string}> */
    public static function modes(): array
    {
        return ['exclusive' => ['exclusive'], 'shared' => ['shared']];
    }

    public function testThePaletteFenceRunsInsideIt(): void
    {
        $lock = $this->container()->get(ThemeChangeLock::class);
        $fence = $this->container()->get(PaletteFence::class);

        self::assertSame('saved', $lock->exclusive(
            static fn (): string => $fence->within(static fn (): string => 'saved'),
        ));
        $this->expectException(\LogicException::class);
        $fence->within(static fn () => $lock->exclusive(static fn () => self::fail('the wrong way round')));
    }

    public function testItIsReleasedWhenTheWorkFails(): void
    {
        try {
            $this->lock(0.2)->exclusive(static fn () => throw new \DomainException('the work failed'));
        } catch (\DomainException $e) {
            self::assertSame('the work failed', $e->getMessage());
        }
        // Each lock has a session of its own, so one still held would stand in this one's way.
        self::assertSame('done', $this->lock(0.2)->exclusive(static fn (): string => 'done'));
    }

    /** What the request learned before it waited is not what the work decides on. */
    #[DataProvider('modes')]
    public function testTheWorkStartsWithNothingRemembered(string $mode): void
    {
        $old = $this->installed();
        $themes = $this->container()->get(ThemeResolver::class);
        self::assertSame($old->revision, $themes->resolve($old->name)?->revision);
        $new = $this->replaced($old, []);
        $link = sys_get_temp_dir() . '/thallo-theme-lock-' . bin2hex(random_bytes(4));
        symlink($this->versionDir($old), $link);
        self::assertStringEndsWith((string) $old->current, (string) realpath($link));
        exec('ln -sfn ' . escapeshellarg($this->versionDir($new)) . ' ' . escapeshellarg($link));
        self::assertStringEndsWith((string) $old->current, (string) realpath($link), 'PHP remembers where it led');

        [$path, $revision] = $this->container()->get(ThemeChangeLock::class)
            ->$mode(static fn (): array => [(string) realpath($link), $themes->resolve($old->name)?->revision]);
        unlink($link);
        self::assertStringEndsWith((string) $new->current, $path);
        self::assertSame($new->revision, $revision);
    }

    public function testWhatTheWorkChangedIsSeenAfterIt(): void
    {
        $old = $this->installed();
        $themes = $this->container()->get(ThemeResolver::class);
        $new = $this->container()->get(ThemeChangeLock::class)->exclusive(function () use ($old, $themes): ThemeRecord {
            $themes->resolve($old->name);
            return $this->replaced($old, []);
        });

        self::assertSame($new->revision, $themes->resolve($old->name)?->revision);
    }

    public function testACallInsideItsOwnWorkRunsUnderTheLockAlreadyHeld(): void
    {
        $lock = $this->lock(0.2);
        $inner = static fn (): string => 'inner';

        self::assertSame(['inner', 'inner'], $lock->exclusive(
            static fn (): array => [$lock->exclusive($inner), $lock->shared($inner)],
        ));
        self::assertSame('inner', $lock->shared(static fn (): string => $lock->shared($inner)));
        $lock->exclusive(function () use ($lock, $inner): void {
            $lock->exclusive($inner);
            $this->assertItIsHeld('the inner call let go of it');
        });
    }

    /** Two holders that each waited for the other to let go would both wait in vain. */
    public function testASharedHolderCannotAskForItAlone(): void
    {
        $lock = $this->lock(0.2);

        $this->expectException(\LogicException::class);
        $lock->shared(static fn () => $lock->exclusive(static fn () => self::fail('it is only shared')));
    }

    public function testItOutlivesAReconnectOfTheWorksOwnConnection(): void
    {
        $this->lock(0.2)->exclusive(function (): void {
            $this->connection()->reconnect();
            $this->assertItIsHeld('the reconnect let go of it');
        });
    }

    /** The work is done by then, so its answer stands; what cannot be known is logged. */
    public function testALockLostDuringTheWorkIsLogged(): void
    {
        $log = $this->log();
        // The server may take a moment to end the session, and the lock goes only then.
        $lock = $this->lock(2.0, $log);

        self::assertSame('done', $lock->exclusive(function (): string {
            $this->endTheLocksSession();
            return 'done';
        }));
        self::assertCount(1, $log->lines);
        self::assertStringStartsWith('error: [Thallo] The lock on theme changes was lost', $log->lines[0]);
        self::assertSame('again', $lock->exclusive(static fn (): string => 'again'));
        self::assertCount(1, $log->lines);
    }

    public function testItTellsWhetherItIsStillHeld(): void
    {
        $lock = $this->lock(0.2);
        $refused = static function () use ($lock): bool {
            try {
                $lock->assertHeld();
                return false;
            } catch (\LogicException) {
                return true;
            }
        };

        self::assertTrue($refused(), 'not held');
        self::assertTrue($lock->shared($refused), 'held shared only');
        self::assertFalse($lock->exclusive($refused));
        self::assertFalse($lock->exclusive(static fn (): bool => $lock->exclusive($refused)), 'nested');
        self::assertFalse($lock->exclusive(static fn (): bool => $lock->shared($refused)), 'nested');
        self::assertFalse($lock->exclusive(static function () use ($lock, $refused): bool {
            $lock->exclusive(static fn (): string => 'inner');
            return $refused();
        }), 'after a nested call');
        self::assertFalse($lock->exclusive(
            fn (): bool => $this->connection()->transaction($refused),
        ), 'inside a transaction of the work');
        self::assertTrue($refused(), 'let go of');
    }

    public function testALockThatIsGoneStopsTheWorkBeforeItWrites(): void
    {
        $lock = $this->lock(2.0);
        $wrote = false;
        try {
            $lock->exclusive(function () use ($lock, &$wrote): void {
                $this->endTheLocksSession();
                $lock->assertHeld();
                $wrote = true;
            });
            self::fail('it did not say so');
        } catch (ThemeChangeLockLost $e) {
            self::assertStringContainsString('Nothing was changed', $e->getMessage());
        }
        self::assertFalse($wrote);
        $lock->exclusive(static fn () => $lock->assertHeld());
    }

    /** The host allows no more connections, say. The caller decides whether to go on without it. */
    public function testWithNoConnectionToHoldItTheWorkHasNotRun(): void
    {
        $log = $this->log();
        $lock = $this->lockOver(
            static fn (): \PDO => throw new \PDOException('FATAL: sorry, too many clients already'),
            $log,
        );

        foreach (['exclusive', 'shared'] as $mode) {
            try {
                $lock->$mode(static fn () => self::fail('it ran without the lock'));
                self::fail('it did not say so');
            } catch (ThemeChangeLockUnavailable $e) {
                self::assertInstanceOf(\PDOException::class, $e->getPrevious());
            }
        }
        self::assertCount(2, $log->lines);
        self::assertStringContainsString('too many clients', $log->lines[0]);
    }

    /** Something between here and the server may refuse what the lock asks for. */
    public function testALockThatCannotBeAskedForSaysSo(): void
    {
        $log = $this->log();
        $session = $this->createStub(\PDO::class);
        $session->method('query')->willThrowException(new \PDOException('not supported by the pooler'));
        try {
            $this->lockOver(static fn (): \PDO => $session, $log)
                ->exclusive(static fn () => self::fail('it ran without the lock'));
            self::fail('it did not say so');
        } catch (ThemeChangeLockUnavailable) {
            self::assertSame([
                'warning: [Thallo] The database did not answer for the lock on theme changes: '
                    . 'not supported by the pooler',
            ], $log->lines);
        }
    }

    /** PgBouncer in transaction mode gives each transaction, and each lone statement, any server it likes. */
    #[DataProvider('modes')]
    public function testNothingOfItStaysBehindAPooler(string $mode): void
    {
        $servers = [$this->connection()->newPdo(), $this->connection()->newPdo()];
        $log = $this->log();
        $lock = $this->lockOver(static fn (): \PDO => new TransactionPooler($servers), $log);

        $lock->$mode(function () use ($lock, $mode): void {
            $this->assertItIsHeld('it was not held', $mode);
            $mode === 'shared' ?: $lock->assertHeld();
        });

        self::assertSame([], $log->lines);
        self::assertSame('done', $this->lock(0.2)->exclusive(static fn (): string => 'done'));
        foreach ($servers as $server) {
            self::assertSame(0, $server->query('SELECT count(*) FROM pg_prepared_statements')->fetchColumn());
        }
    }

    /** One that kept its transaction open would keep a pooler's connection from everybody else. */
    public function testAWaiterHoldsNoTransactionWhileItSleeps(): void
    {
        $answer = function (bool $isFree): \PDOStatement {
            $statement = $this->createStub(\PDOStatement::class);
            $statement->method('fetchColumn')->willReturn($isFree);
            return $statement;
        };
        $session = $this->createStub(\PDO::class);
        $did = [];
        $note = static function (string $what) use (&$did): \Closure {
            return static function (string $sql = '') use (&$did, $what): bool {
                $did[] = $what . (str_contains($sql, 'ISOLATION') ? ' isolation' : '')
                    . (str_contains($sql, 'set_config') ? ' timeouts' : '');
                return true;
            };
        };
        $session->method('beginTransaction')->willReturnCallback($note('begin'));
        $session->method('rollBack')->willReturnCallback($note('roll back'));
        $session->method('commit')->willReturnCallback($note('commit'));
        $session->method('exec')->willReturnCallback(static function (string $sql) use ($note): int {
            $note('set')($sql);
            return 0;
        });
        $answers = [false, false, true, true];
        $session->method('query')->willReturnCallback(static function () use (&$did, &$answers, $answer) {
            $did[] = 'ask';
            return $answer(array_shift($answers));
        });

        $this->lockOver(static fn (): \PDO => $session, $this->log())->shared(static fn (): string => 'done');

        $try = ['begin', 'set isolation', 'set timeouts', 'ask'];
        self::assertSame([...$try, 'roll back', ...$try, 'roll back', ...$try, 'ask', 'commit'], $did);
    }

    public function testGivingUpEndsTheTransactionItWaitedIn(): void
    {
        $this->holder('exclusive');
        $session = $this->connection()->newPdo();
        try {
            $this->lockOver(static fn (): \PDO => $session, $this->log(), 0.1)
                ->shared(static fn () => self::fail('it is held'));
            self::fail('it did not give up');
        } catch (ThemeChangeBusy) {
            self::assertFalse($session->inTransaction());
        }
    }

    /** An upload may take longer than the host lets a transaction stand idle, or last at all. */
    public function testItOutlastsTheHostsLimitsOnAnOpenTransaction(): void
    {
        $session = $this->connection()->newPdo();
        $limits = $session->query(
            "SELECT name FROM pg_settings WHERE name IN ('idle_in_transaction_session_timeout', 'transaction_timeout')",
        )->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($limits as $limit) {
            $session->exec("SET {$limit} = 1000");
        }
        $lock = $this->lockOver(static fn (): \PDO => $session, $this->log());

        $lock->exclusive(static function () use ($lock): void {
            usleep(1_500_000);
            $lock->assertHeld();
        });
        foreach ($limits as $limit) {
            self::assertSame('1s', $session->query("SHOW {$limit}")->fetchColumn(), 'for this transaction only');
        }
    }

    /** One that did would keep the database from clearing out old rows for as long. */
    public function testWhileItIsHeldItKeepsNoOldSnapshot(): void
    {
        $session = $this->connection()->newPdo();
        $session->exec("SET default_transaction_isolation = 'repeatable read'");
        $pid = (int) $session->query('SELECT pg_backend_pid()')->fetchColumn();

        $seen = $this->lockOver(static fn (): \PDO => $session, $this->log())->exclusive(
            fn (): array => $this->connection()->getPDO()->query(
                "SELECT state, backend_xmin, backend_xid FROM pg_stat_activity WHERE pid = {$pid}",
            )->fetch(\PDO::FETCH_ASSOC),
        );
        self::assertSame(
            ['state' => 'idle in transaction', 'backend_xmin' => null, 'backend_xid' => null],
            $seen,
        );
    }

    /** Another is at work, so nobody may go on without it. */
    public function testAConnectionLostDuringTheWaitLeavesItBusy(): void
    {
        $taken = $this->createStub(\PDOStatement::class);
        $taken->method('fetchColumn')->willReturn(false);
        $session = $this->createMock(\PDO::class);
        $session->expects(self::exactly(2))->method('query')->willReturnOnConsecutiveCalls(
            $taken,
            self::throwException(new \PDOException('server closed the connection unexpectedly')),
        );

        $this->expectException(ThemeChangeBusy::class);
        $this->lockOver(static fn (): \PDO => $session, $this->log())
            ->shared(static fn () => self::fail('it ran without the lock'));
    }

    /** @param \Closure(): \PDO $connect */
    private function lockOver(\Closure $connect, AbstractLogger $log, float $wait = 2.0): ThemeLock
    {
        $db = new class ($connect, $this->appContext()) extends Connection {
            public function __construct(private readonly \Closure $connect, ApplicationContext $context)
            {
                parent::__construct([], $context);
            }

            public function newPdo(): \PDO
            {
                return ($this->connect)();
            }
        };
        return new ThemeLock($db, $this->container()->get(ThemeResolver::class), $log, $wait);
    }

    private function endTheLocksSession(): void
    {
        $ended = $this->connection()->getPDO()->prepare(
            "SELECT pg_terminate_backend(pid) FROM pg_locks WHERE locktype = 'advisory' AND objid = ? AND granted"
                . ' AND classid = 0 AND database = (SELECT oid FROM pg_database WHERE datname = current_database())'
        );
        $ended->execute([crc32('thallo:themes') & 0x7FFFFFFF]);
        self::assertSame([true], $ended->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** Nor does it say that the work failed, when it is done. */
    public function testALogThatCannotBeWrittenChangesNoAnswer(): void
    {
        $log = new class extends AbstractLogger {
            public int $asked = 0;

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->asked++;
                throw new \RuntimeException('no room');
            }
        };
        $done = $this->lock(2.0, $log)->exclusive(function (): string {
            $this->endTheLocksSession();
            return 'done';
        });
        self::assertSame('done', $done);
        try {
            $this->lockOver(static fn (): \PDO => throw new \PDOException('too many'), $log)
                ->shared(static fn () => null);
            self::fail('it ran without the lock');
        } catch (ThemeChangeLockUnavailable) {
        }
        self::assertSame(2, $log->asked);
    }

    /** One that keeps what it is told. */
    private function log(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = "{$level}: {$message}";
            }
        };
    }

    private function lock(float $wait, ?AbstractLogger $logger = null): ThemeLock
    {
        return new ThemeLock($this->connection(), $this->container()->get(ThemeResolver::class), $logger, $wait);
    }

    /** @param string $how 'shared' lets others share it, so only one that wants it alone can tell */
    private function assertItIsHeld(string $otherwise, string $how = 'exclusive'): void
    {
        $ask = $how === 'shared' ? 'exclusive' : 'shared';
        try {
            $this->lock(0.1)->$ask(static fn () => self::fail($otherwise));
        } catch (ThemeChangeBusy) {
            $this->addToAssertionCount(1);
        }
    }

    private function holder(string $mode): ChildProcess
    {
        $child = $this->child('hold', $mode);
        $child->waitFor('held');
        return $child;
    }

    private function child(string ...$args): ChildProcess
    {
        return $this->children[] = $this->startChild('theme_lock_child.php', array_values($args));
    }
}
