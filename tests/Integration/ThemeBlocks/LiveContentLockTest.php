<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocks;

use Glueful\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\Content\LiveContentBusy;
use Thallo\Contracts\Content\LiveContentLock;
use Thallo\Contracts\Content\LiveContentLost;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Core\Content\Blocks\Migration\BlockInstanceWalker;
use Thallo\Core\Content\Enums\ScheduleAction;
use Thallo\Core\Content\Live\PgLiveContentLock;
use Thallo\Core\Content\Localization\LocaleFieldSeeder;
use Thallo\Core\Content\Palette\PaletteFence;
use Thallo\Core\Content\Palette\PaletteNormalizer;
use Thallo\Core\Content\Pipeline\PublishEventEmitter;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Content\Repositories\EntryRepository;
use Thallo\Core\Content\Repositories\ScheduleRepository;
use Thallo\Core\Content\Style\Classes\StyleClassReferenceGuard;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcess;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Core\Tests\Support\CountingPdoStatement;
use Thallo\Core\Tests\Support\LockOrderDoc;

/** A change of theme that could hide something, and everything that changes what visitors see. */
final class LiveContentLockTest extends AppTestCase
{
    use ChildProcesses;
    use LiveContentWriters;

    private const CONTENT = ['entries', 'entry_drafts', 'entry_versions', 'entry_publications', 'entry_schedules',
        'regions', 'layouts'];

    /** @var list<ChildProcess> */
    private array $children = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->replaceWorld();
        $this->configure(1, 'Gold', '#8a6a2a');
    }

    protected function tearDown(): void
    {
        foreach ($this->children as $child) {
            $child->kill();
        }
        CountingPdoStatement::$sql = CountingPdoStatement::$before = null;
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        $this->patience('0');
        $this->connection()->getPDO()->exec('RESET default_transaction_isolation');
        $this->connection()->table('settings')->where(['key' => 'live_content_child'])->delete();
        parent::tearDown();
    }

    public function testWritersDoNotWaitForOneAnother(): void
    {
        $publish = $this->writer('Publish / publishStarter');
        $before = $this->content();
        $this->child('writer')->waitFor('held');
        // A change that waits for that writer is not in the way of the next one either.
        $this->child('waiting')->waitFor('asking');
        usleep(300_000);

        $this->patience('200ms');
        $publish();

        self::assertNotSame($before, $this->content());
    }

    #[DataProvider('writers')]
    public function testAnExclusiveHolderKeepsEveryWriterWaiting(string $writer): void
    {
        $write = $this->writer($writer);
        $before = $this->content();
        $holder = $this->child('change');
        $holder->waitFor('held');

        $this->patience('100ms');
        $this->giveUp($write);
        self::assertSame($before, $this->content(), 'it wrote while a change of theme was committing');

        $holder->signal('go on');
        $holder->waitFor('released');
        $write();
        self::assertNotSame($before, $this->content(), 'it waited for something else, or writes nothing');
    }

    /** So that a writer added to the document is added to the tests above and below. */
    public function testEveryWriterInTheInventoryIsTried(): void
    {
        $rows = LockOrderDoc::rows();
        $tried = array_map(static fn (string $name): string => explode('#', $name)[0], array_keys(self::writers()));
        $tried = array_intersect_key($rows, array_flip($tried));
        $yes = array_filter($rows, static fn (array $row): bool => $row['Live content'] === 'yes');
        self::assertGreaterThan(30, count($yes));
        foreach (array_keys(array_diff_key($yes, $tried)) as $name) {
            // A class that only stores is tried with the writer whose path leads to it.
            self::assertNotSame([], array_filter(
                $tried,
                static fn (array $row): bool => LockOrderDoc::isAbout($name, $row),
            ), "{$name} is not tried");
        }
    }

    public function testAWriterInTheMiddleMakesTheChangeBusyAfterTheWait(): void
    {
        $writer = $this->child('writer');
        $writer->waitFor('held');
        $before = $this->content();
        $lock = new PgLiveContentLock($this->connection(), 0.5);
        $ways = [
            fn () => $lock->whileNobodyWrites(fn () => $this->regionStyleNaming('footer', self::GOLD)),
            fn () => $lock->changeFilesWhileNobodyWrites(
                static fn () => self::fail('it looked'),
                static fn () => self::fail('it changed the files'),
            ),
        ];

        foreach ($ways as $way) {
            $from = microtime(true);
            try {
                $way();
                self::fail('it did not give up');
            } catch (LiveContentBusy $e) {
                self::assertSame('Content is being published just now. Try again in a moment.', $e->getMessage());
            }
            $waited = microtime(true) - $from;
            self::assertGreaterThanOrEqual(0.5, $waited);
            self::assertLessThan(5.0, $waited);
            self::assertFalse($this->connection()->hasActiveTransaction());
        }
        self::assertSame($before, $this->content());

        $writer->signal('go on');
        $writer->waitFor('released');
        self::assertSame('done', $lock->whileNobodyWrites(static fn (): string => 'done'), 'and can be asked again');
    }

    #[DataProvider('writers')]
    public function testItIsTakenAfterThePaletteRowAndBeforeDocumentLocks(string $writer): void
    {
        $write = $this->writer($writer);
        $sql = $this->statementsOf($write);

        $live = $this->first('/pg_advisory_xact_lock_shared/', $sql);
        self::assertNotNull($live, 'it does not take the lock');
        $documents = 'content_types|block_types|style_classes|' . implode('|', self::CONTENT);
        $document = $this->first(
            '/pg_advisory_xact_lock\(|^\s*(UPDATE|INSERT INTO|DELETE FROM)\s+"?(' . $documents . ')"?\s/i',
            $sql,
        );
        self::assertNotNull($document);
        self::assertLessThan($document, $live, implode("\n", $sql));

        $palette = $this->first('/^\s*UPDATE\s+"?palette_state"?\s/i', $sql);
        if ($this->isFenced($writer)) {
            self::assertNotNull($palette, 'it is fenced, and did not take the palette row');
        }
        if ($palette !== null) {
            self::assertLessThan($live, $palette, implode("\n", $sql));
        }
    }

    public function testADraftIsSavedWithOneStatementMoreThanBefore(): void
    {
        foreach ([self::GOLD, 'color.accent'] as $colour) {
            $count = fn (?LiveContentLock $live): int => count($this->statementsOf(function () use ($live, $colour) {
                $fields = ['title' => 'Changed', 'body' => [self::heading($colour)]];
                $this->entriesWith($live)->saveDraft($this->draft, 'en', $fields, 1, $this->version++, self::USER);
            }));
            $this->draft = $this->draftNaming('color.accent');
            $this->version = $this->lockOf($this->draft);
            $count(null); // what is read once per request

            self::assertSame($count(null) + 1, $count($this->live()), $colour);
        }
    }

    private string $draft = '';
    private int $version = 0;

    /** A draft without a schedule waits as well: it may be getting one at this very moment. */
    #[DataProvider('draftWritesAndWhichIsFirst')]
    public function testAScheduleAndADraftWriteInEitherOrderAreBothKeptOut(string $write, string $first): void
    {
        $entry = $this->draftNaming(self::GOLD);
        $this->repo()->createLocaleDraft($entry, 'fr', 1, self::USER, 'en');
        $both = [
            'draft' => match ($write) {
                'save' => fn () => $this->repo()->saveDraft($entry, 'fr', self::page('Changed'), 1, 0, self::USER),
                'overwrite' => fn () => $this->repo()->createLocaleDraft($entry, 'fr', 1, self::USER, 'en', true),
                'discard' => fn () => $this->repo()->discardDraft($entry, 'fr'),
            },
            'schedule' => fn () => $this->container()->get(ScheduleRepository::class)
                ->schedule($entry, 'fr', ScheduleAction::Publish, '2030-01-01T00:00:00Z', self::USER),
        ];
        $order = $first === 'draft' ? ['draft', 'schedule'] : ['schedule', 'draft'];
        $before = $this->content();
        $holder = $this->child('change');
        $holder->waitFor('held');
        $this->patience('100ms');

        foreach ($order as $one) {
            $this->giveUp($both[$one]);
            self::assertSame($before, $this->content(), $one);
        }

        $holder->signal('go on');
        $holder->waitFor('released');
        foreach ($order as $one) {
            $last = $this->content();
            $both[$one]();
            self::assertNotSame($last, $this->content(), $one);
        }
    }

    /** @return iterable<string,array{string,string}> */
    public static function draftWritesAndWhichIsFirst(): iterable
    {
        foreach (['save', 'overwrite', 'discard'] as $write) {
            yield "{$write}, the draft first" => [$write, 'draft'];
            yield "{$write}, the schedule first" => [$write, 'schedule'];
        }
    }

    #[DataProvider('failures')]
    public function testAFileChangeRunsOnceWhateverFails(string $when): void
    {
        $db = new Connection(); // a session of its own, to be ended
        $lock = new PgLiveContentLock($db, 2.0);
        $at = fn (string $moment) => $moment === $when ? $this->endSession($db) : null;
        $checked = $changed = $lost = 0;
        $check = function () use ($db, $when, $at, &$checked): void {
            $checked++;
            $at('before the check, which asks nothing');
            $at('before the check, which then fails');
            if ($when !== 'before the check, which asks nothing') {
                $db->table('entries')->count();
            }
            $at('after the check');
            if ($when === 'in the check, which gets a new connection') {
                $this->endSession($db);
                (new \ReflectionMethod($db, 'invalidate'))->invoke($db);
                $db->table('entries')->count();
            }
            if (str_starts_with($when, 'a deadlock in the check')) {
                try {
                    $db->getPDO()->exec("DO $$ BEGIN RAISE EXCEPTION 'deadlock' USING ERRCODE = '40P01'; END $$");
                } catch (\PDOException $e) {
                    str_ends_with($when, 'not told') ?: throw $e;
                }
            }
            if ($when === 'at the commit') {
                $this->endSessionAtCommit($db);
            }
        };
        $change = function () use ($at, &$changed): string {
            $changed++;
            $at('in the change');
            return 'changed';
        };

        $at('before it is taken');
        try {
            $answer = $lock->changeFilesWhileNobodyWrites($check, $change, static function () use (&$lost): void {
                $lost++;
            });
        } catch (LiveContentLost $e) {
            $answer = $e->getMessage();
        }

        $isAfter = in_array($when, ['never', 'in the change', 'at the commit'], true);
        self::assertSame($when === 'before it is taken' ? 0 : 1, $checked);
        self::assertSame($isAfter ? 1 : 0, $changed);
        self::assertSame($isAfter && $when !== 'never' ? 1 : 0, $lost);
        $refusal = 'The connection that kept content from being published was lost. Nothing was changed. Try again.';
        self::assertSame($isAfter ? 'changed' : $refusal, $answer);
        // The request goes on with the same connection, and others with the lock.
        self::assertFalse($db->hasActiveTransaction());
        self::assertSame(0, $db->table('entries')->count());
        self::assertSame('done', $lock->whileNobodyWrites(static fn (): string => 'done'));
    }

    /** @return array<string,array{string}> */
    public static function failures(): array
    {
        $when = ['never', 'before it is taken', 'before the check, which asks nothing',
            'before the check, which then fails', 'after the check', 'in the check, which gets a new connection',
            'a deadlock in the check', 'a deadlock in the check that is not told', 'in the change', 'at the commit'];
        return array_combine($when, array_map(static fn (string $one): array => [$one], $when));
    }

    public function testWhatTheCheckOrTheChangeThrowsComesThroughAndNothingRunsAgain(): void
    {
        foreach (['check', 'change'] as $who) {
            $ran = ['check' => 0, 'change' => 0, 'lost' => 0];
            $run = static function (string $one) use ($who, &$ran): \Closure {
                return static function () use ($one, $who, &$ran): void {
                    $ran[$one]++;
                    $one !== $who ?: throw new \DomainException("the {$one} said no");
                };
            };
            try {
                $this->live()->changeFilesWhileNobodyWrites($run('check'), $run('change'), $run('lost'));
                self::fail('it was kept back');
            } catch (\DomainException $e) {
                self::assertSame("the {$who} said no", $e->getMessage());
            }
            self::assertSame(['check' => 1, 'change' => $who === 'change' ? 1 : 0, 'lost' => 0], $ran);
            self::assertFalse($this->connection()->hasActiveTransaction());
        }
        $this->assertFree();
    }

    /** Cleaning up after a lost connection rolls back what the framework left open, and must spare that one. */
    public function testTheLockOnThemeChangesOutlivesALostConnection(): void
    {
        $themes = $this->container()->get(ThemeChangeLock::class);
        $db = new Connection();
        $themes->exclusive(function () use ($themes, $db): void {
            try {
                (new PgLiveContentLock($db))->changeFilesWhileNobodyWrites(
                    fn () => $this->endSession($db),
                    static fn () => self::fail('it changed the files'),
                );
                self::fail('it did not notice');
            } catch (LiveContentLost) {
            }
            $themes->assertHeld();
        });
        self::assertFalse($db->hasActiveTransaction());
    }

    /** It writes files, which a transaction that is rolled back later would not take back. */
    public function testAFileChangeIsRefusedInsideATransaction(): void
    {
        $this->expectException(\LogicException::class);
        $this->connection()->transaction(fn () => $this->live()->changeFilesWhileNobodyWrites(
            static fn () => self::fail('it looked'),
            static fn () => self::fail('it changed the files'),
        ));
    }

    /** Copying files may take longer than the host lets a transaction stand idle. */
    public function testAFileChangeOutlastsTheHostsLimitOnAnOpenTransaction(): void
    {
        $db = new Connection();
        $db->getPDO()->exec('SET idle_in_transaction_session_timeout = 200');
        $lost = false;
        (new PgLiveContentLock($db))->changeFilesWhileNobodyWrites(
            static fn () => usleep(400_000),
            static fn () => usleep(400_000),
            static function () use (&$lost): void {
                $lost = true;
            },
        );
        self::assertFalse($lost);
        self::assertSame(
            '200ms',
            $db->getPDO()->query('SHOW idle_in_transaction_session_timeout')->fetchColumn(),
            'and the limit is back',
        );
    }

    /** If the process hangs in it, nobody can publish until the database ends it. */
    public function testAFileChangeHasALimitOfItsOwn(): void
    {
        $said = [];
        $ask = function () use (&$said): void {
            $said[] = $this->connection()->getPDO()->query('SHOW idle_in_transaction_session_timeout')->fetchColumn();
        };
        $this->live()->changeFilesWhileNobodyWrites($ask, $ask);
        self::assertSame(['2min', '2min'], $said);
    }

    /** @return array<string,array{string, string}> */
    public static function hostsThatKeepTheirSnapshot(): array
    {
        $all = [];
        foreach (['repeatable read', 'serializable'] as $level) {
            foreach (['a file', 'the database', 'the database, in a transaction just opened'] as $change) {
                $all["{$level}, {$change}"] = [$level, $change];
            }
        }
        return $all;
    }

    /** A page is published while the change waits: the last look has to see it, whatever the host's default is. */
    #[DataProvider('hostsThatKeepTheirSnapshot')]
    public function testTheLastLookSeesWhatWasPublishedDuringTheWait(string $level, string $change): void
    {
        $publishes = $this->publishesDuringTheWait();
        $this->connection()->getPDO()->exec("SET default_transaction_isolation = '{$level}'");
        $look = fn (): array => [$this->published(), $this->isolation()];
        $live = $this->live();
        $seen = match ($change) {
            'a file' => (static function () use ($live, $look): array {
                $seen = [];
                $live->changeFilesWhileNobodyWrites(static function () use ($look, &$seen): void {
                    $seen = $look();
                }, static fn () => null);
                return $seen;
            })(),
            'the database' => $live->whileNobodyWrites($look),
            default => $this->connection()->transaction(static fn (): array => $live->whileNobodyWrites($look)),
        };
        self::assertFalse($publishes->inTransaction(), 'nothing was published during the wait');
        self::assertSame([1, 'read committed'], $seen);
        self::assertSame($level, $this->connection()->transaction($this->isolation(...)), 'the host has its own back');
    }

    /** Too late for another level: what was read before the wait is all it would ever see. */
    public function testAnOldSnapshotIsRefused(): void
    {
        $this->connection()->getPDO()->exec("SET default_transaction_isolation = 'repeatable read'");
        $work = static fn () => self::fail('it looked at an old snapshot');
        foreach ([false, true] as $isNested) {
            try {
                $this->connection()->transaction(function () use ($work, $isNested): void {
                    $this->published();
                    $ask = fn () => $this->live()->whileNobodyWrites($work);
                    $isNested ? $this->connection()->transaction($ask) : $ask();
                });
                self::fail('it was not refused');
            } catch (\LogicException $e) {
                self::assertStringContainsString('READ COMMITTED', $e->getMessage());
            }
            self::assertFalse($this->connection()->hasActiveTransaction());
            $this->assertFree();
        }
    }

    /** Whoever publishes keeps the host's level, and is not harmed by it: it writes after the wait as ever. */
    #[DataProvider('someWriters')]
    public function testAWriterOnAHostThatKeepsItsSnapshotWritesAfterTheWait(string $writer): void
    {
        $write = $this->writer($writer);
        $before = $this->content();
        $this->connection()->getPDO()->exec("SET default_transaction_isolation = 'repeatable read'");
        $this->child('moment')->waitFor('held');
        $from = microtime(true);
        $write();
        self::assertGreaterThan(0.2, microtime(true) - $from, 'it did not wait');
        self::assertNotSame($before, $this->content());
        self::assertSame(1, $this->published());
        $this->assertFree();
    }

    /** @return array<string,array{string}> */
    public static function someWriters(): array
    {
        $names = ['Publish / publishStarter', 'Editor draft save', 'Region save', 'Layout save'];
        return array_combine($names, array_map(static fn (string $name): array => [$name], $names));
    }

    public function testSharedThenExclusiveInOneTransactionIsALogicException(): void
    {
        $live = $this->live();
        $this->expectException(\LogicException::class);
        $live->whileWriting(static fn () => $live->whileNobodyWrites(static fn () => self::fail('it is only shared')));
    }

    /** The lock outlasts the work it was taken for, so what comes later in the transaction counts too. */
    public function testSharedWorkThatIsOverStillCounts(): void
    {
        $live = $this->live();
        $this->expectException(\LogicException::class);
        $this->connection()->transaction(static function () use ($live): void {
            $live->whileWriting(static fn () => null);
            $live->whileNobodyWrites(static fn () => self::fail('it is only shared'));
        });
    }

    public function testWhoeverHoldsItAloneMayWriteAndAskAgain(): void
    {
        $live = $this->live();
        $answer = $live->whileNobodyWrites(static fn (): array => [
            $live->whileWriting(static fn (): string => 'wrote'),
            $live->whileNobodyWrites(static fn (): string => 'asked again'),
        ]);
        self::assertSame(['wrote', 'asked again'], $answer);
        $this->assertFree();
    }

    /** PostgreSQL lets go of what was taken after a savepoint when it is rolled back to it. */
    public function testWhatARollbackLetGoOfIsTakenAgain(): void
    {
        $live = $this->live();
        $db = $this->connection();
        $rolledBack = static function (string $way) use ($db, $live): void {
            try {
                $db->transaction(static fn () => $live->$way(static fn () => throw new \DomainException()));
            } catch (\DomainException) {
            }
        };
        $db->transaction(function () use ($live, $rolledBack): void {
            $rolledBack('whileWriting');
            $this->assertFree();
            $live->whileNobodyWrites(fn () => $this->assertHeld('ExclusiveLock')); // and no LogicException
        });
        $db->transaction(function () use ($live, $rolledBack): void {
            $rolledBack('whileNobodyWrites');
            $this->assertFree();
            $live->whileWriting(fn () => $this->assertHeld('ShareLock'));
            $this->assertHeld('ShareLock'); // to the end of the transaction
        });
        $this->assertFree();
    }

    /** Another session that publishes something, and commits once this one has asked for the lock in vain. */
    private function publishesDuringTheWait(): \PDO
    {
        $other = (new Connection())->getPDO();
        $other->beginTransaction();
        $other->query('SELECT pg_advisory_xact_lock_shared(' . (crc32('thallo:live-content') & 0x7FFFFFFF) . ')');
        $other->exec("INSERT INTO settings (key, value) VALUES ('live_content_child', 'stored')");
        $asked = 0;
        CountingPdoStatement::$before = static function (string $sql) use ($other, &$asked): void {
            if (str_contains($sql, 'pg_try_advisory_xact_lock') && ++$asked === 2) {
                $other->commit();
            }
        };
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        return $other;
    }

    private function published(): int
    {
        return $this->connection()->getPDO()
            ->query("SELECT count(*) FROM settings WHERE key = 'live_content_child'")->fetchColumn();
    }

    private function isolation(): string
    {
        return $this->connection()->getPDO()->query('SHOW transaction_isolation')->fetchColumn();
    }

    private function live(): LiveContentLock
    {
        return $this->container()->get(LiveContentLock::class);
    }

    private function child(string $does): ChildProcess
    {
        return $this->children[] = $this->startChild('live_content_child.php', [$does]);
    }

    /** How long this process waits for a lock before the database says no. */
    private function patience(string $time): void
    {
        $this->connection()->getPDO()->exec("SET lock_timeout = '{$time}'");
    }

    /** Some writers throw when they cannot have the lock, others write it down and go on. */
    private function giveUp(\Closure $write): void
    {
        try {
            $write();
        } catch (\RuntimeException) {
        }
    }

    /** @return array<string,?string> what is stored, table by table */
    private function content(): array
    {
        $content = [];
        foreach (self::CONTENT as $table) {
            $content[$table] = $this->connection()->getPDO()
                ->query("SELECT md5(string_agg(t::text, '|' ORDER BY t::text)) FROM {$table} t")->fetchColumn();
        }
        return $content;
    }

    /** @return list<string> */
    private function statementsOf(\Closure $work): array
    {
        $pdo = $this->connection()->getPDO();
        $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        CountingPdoStatement::$sql = [];
        try {
            $work();
            return CountingPdoStatement::$sql;
        } finally {
            CountingPdoStatement::$sql = null;
            $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        }
    }

    /** @param list<string> $sql */
    private function first(string $pattern, array $sql): ?int
    {
        return array_key_first(preg_grep($pattern, $sql));
    }

    /** Whether the document says the writer takes the palette row. */
    private function isFenced(string $writer): bool
    {
        return str_starts_with(LockOrderDoc::rows()[explode('#', $writer)[0]]['Fenced'] ?? '', 'yes')
            && $writer !== 'Layout save#removal'; // it stores no colour
    }

    private function entriesWith(?LiveContentLock $live): EntryRepository
    {
        $get = fn (string $id): mixed => $this->container()->get($id);
        return new EntryRepository(
            $this->connection(),
            $this->appContext(),
            $get(ContentTypeRepository::class),
            $get(PublishEventEmitter::class),
            new LocaleFieldSeeder(),
            $get(StyleClassReferenceGuard::class),
            $get(BlockInstanceWalker::class),
            $get(PaletteFence::class),
            $get(PaletteNormalizer::class),
            $live,
        );
    }

    private function endSession(Connection $db): void
    {
        $pid = (int) $db->getPDO()->query('SELECT pg_backend_pid()')->fetchColumn();
        $pdo = $this->connection()->getPDO();
        $pdo->query("SELECT pg_terminate_backend({$pid})")->fetchColumn();
        $deadline = microtime(true) + 5;
        while ($pdo->query("SELECT count(*) FROM pg_stat_activity WHERE pid = {$pid}")->fetchColumn() !== 0) {
            self::assertLessThan($deadline, microtime(true), 'the session did not end');
            usleep(10_000);
        }
    }

    /** The server ends it when the transaction commits, and not before. */
    private function endSessionAtCommit(Connection $db): void
    {
        $db->getPDO()->exec(
            'CREATE TEMP TABLE last_words (n int) ON COMMIT DROP;'
            . ' CREATE FUNCTION pg_temp.end_session() RETURNS trigger LANGUAGE plpgsql AS'
            . ' $$ BEGIN PERFORM pg_terminate_backend(pg_backend_pid()); PERFORM pg_sleep(1); RETURN NULL; END $$;'
            . ' CREATE CONSTRAINT TRIGGER at_commit AFTER INSERT ON last_words DEFERRABLE INITIALLY DEFERRED'
            . ' FOR EACH ROW EXECUTE FUNCTION pg_temp.end_session();'
            . ' INSERT INTO last_words VALUES (1)',
        );
    }

    private function assertFree(): void
    {
        self::assertSame([], $this->held());
    }

    private function assertHeld(string $mode): void
    {
        self::assertSame([$mode], $this->held());
    }

    /** @return list<string> how the lock is held, by anybody */
    private function held(): array
    {
        $key = crc32('thallo:live-content') & 0x7FFFFFFF;
        return $this->connection()->getPDO()->query(
            "SELECT mode FROM pg_locks WHERE locktype = 'advisory' AND objsubid = 1 AND classid = 0 AND objid = {$key}"
                . ' AND database = (SELECT oid FROM pg_database WHERE datname = current_database()) AND granted',
        )->fetchAll(\PDO::FETCH_COLUMN);
    }
}
