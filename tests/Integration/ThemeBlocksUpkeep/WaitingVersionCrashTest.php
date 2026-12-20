<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksUpkeep;

use Glueful\Database\Exceptions\DeadlockException;
use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Core\Tests\Integration\Themes\InstalledThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Render\Themes\Store\ThemeCopy;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemePlacement;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\Store\WaitingVersion;
use Thallo\Render\Themes\Store\WaitingVersions;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeLock;

final class WaitingVersionCrashTest extends AppTestCase
{
    use ChildProcesses;
    use InstalledThemes;

    private ThemeRecords $records;
    private WaitingVersions $waiting;
    private ThemeChangeLock $lock;
    private ThemeResolver $themes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->records = new ThemeRecords($this->themesDir());
        $this->waiting = $this->container()->get(WaitingVersions::class);
        $this->lock = $this->container()->get(ThemeChangeLock::class);
        $this->themes = $this->container()->get(ThemeResolver::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->installed as $name) {
            @unlink("{$this->themesDir()}/.installed/{$name}.waiting.json");
        }
        $this->removeInstalledThemes();
        parent::tearDown();
    }

    public static function steps(): iterable
    {
        foreach (['moved', 'noted', 'locked', 'looked', 'written', 'committed', 'settled'] as $step) {
            yield $step => [$step, in_array($step, ['committed', 'settled'], true)];
        }
    }

    private function interrupt(string $name, string $step, string $source): void
    {
        $child = $this->startChild('waiting_version_child.php', [$name, $step, $source]);
        try {
            $child->waitFor($step);
        } finally {
            $child->kill();
        }
    }

    #[DataProvider('steps')]
    public function testKilledAtEachStepIsWholeAndTheNextChangeSettlesIt(string $step, bool $isNew): void
    {
        $old = $this->installed(['templates/index.twig' => 'old']);
        $name = $old->name;
        $source = $this->theme(['templates/index.twig' => 'new']);
        $this->interrupt($name, $step, $this->themeDir($source));
        $served = $this->themes->resolve($name);
        self::assertSame($isNew ? 'new' : 'old', file_get_contents($served->dir . '/templates/index.twig'));
        self::assertSame($isNew, $this->connection()->table('theme_blocks')->where('theme', '=', $name)->count() === 1);
        $this->lock->exclusive(function () use ($name, $served, $step): void {
            self::assertNull($this->records->waiting($name));
            self::assertSame($served->revision, $this->records->read($name)?->revision);
            self::assertSame(0, $this->connection()->table('theme_confirmations')->where('theme', '=', $name)->count());
            if (in_array($step, ['noted', 'locked', 'looked', 'written'], true)) {
                self::assertCount(1, glob($this->themesDir() . "/.installed/{$name}/*", GLOB_ONLYDIR));
            }
        });
    }

    public static function failedSteps(): iterable
    {
        foreach (['noted', 'locked', 'looked', 'written'] as $step) {
            yield $step => [$step];
        }
    }

    #[DataProvider('failedSteps')]
    public function testAFailedRestoreKeepsThePreviousVersionAndCanBeRepeated(string $step): void
    {
        $first = $this->installed();
        $second = $this->replaced($first, []);
        $name = $first->name;
        $this->interrupt($name, $step, 'restore');
        $this->lock->exclusive(function () use ($name, $first, $second): void {
            self::assertEquals($second, $this->records->read($name));
            self::assertDirectoryExists($this->versionDir($first));
            $note = WaitingVersion::fromRecord($second->restored(), false);
            $this->records->note($note);
            $this->confirm($note);
            self::assertSame([$name], $this->waiting->settle());
        });
        self::assertSame($first->current, $this->themes->resolve($name)->version);
    }

    private function confirm(WaitingVersion $note): void
    {
        $this->connection()->transaction(fn () => $this->waiting->confirm($note->id, $note->theme, $note->version));
    }

    public static function laterRecords(): iterable
    {
        foreach (['replace', 'restore', 'deleted', 'gone', 'first install', 'already settled'] as $case) {
            yield $case => [$case];
        }
    }

    #[DataProvider('laterRecords')]
    public function testALaterRecordWinsOverAConfirmedNote(string $case): void
    {
        $first = $this->installed();
        $name = $first->name;
        $old = $this->replaced($first, []);
        $next = $case === 'restore' ? $old->restored() : $old->replacedBy($this->version($name));
        if ($case === 'first install') {
            $this->records->remove($name);
            $next = ThemeRecord::installed($name, $next->current);
        }
        $note = WaitingVersion::fromRecord($next, $case !== 'restore');
        $this->records->note($note);
        $this->confirm($note);

        // An older release can change the record without seeing the note.
        $later = match ($case) {
            'deleted' => $old->markDeleted(),
            'gone' => null,
            'already settled' => $next->replacedBy($this->version($name)),
            default => $old->replacedBy($this->version($name)),
        };
        if ($later === null) {
            $this->records->remove($name);
        } else {
            $this->records->write($later);
        }
        $file = $this->themesDir() . "/.installed/{$name}.json";
        $inode = $later === null ? null : fileinode($file);
        $this->themes->forget();
        self::assertSame($later?->current, $this->themes->resolve($name)?->version);
        $revision = $this->themes->resolveRevision($name, $next->revision);
        self::assertSame($case === 'already settled' ? $next->current : null, $revision?->version);
        self::assertTrue($this->lock->exclusive(static fn () => true));
        self::assertNull($this->records->waiting($name));
        self::assertFalse($this->waiting->isConfirmed($note->id));
        self::assertEquals($later, $this->records->read($name));
        if ($later !== null) {
            clearstatcache(true, $file);
            self::assertSame($inode, fileinode($file), 'Even an identical write would replace the file.');
        }
    }

    public function testSettlingTwiceAtOnceIsOne(): void
    {
        $first = $this->installed();
        $next = $first->replacedBy($this->version($first->name));
        $note = WaitingVersion::fromRecord($next, true);
        $this->records->note($note);
        $this->confirm($note);
        $children = [];
        try {
            foreach ([1, 2] as $_) {
                $child = $this->startChild('waiting_version_child.php', [$first->name, 'ready', 'settle']);
                $children[] = $child;
                $child->waitFor('ready');
            }
            foreach ($children as $child) {
                $child->signal('go');
            }
            foreach ($children as $child) {
                self::assertStringEndsWith($next->revision, trim($child->finish()));
            }
        } finally {
            foreach ($children as $child) {
                $child->kill();
            }
        }
        self::assertSame($next->revisions, $this->records->read($first->name)->revisions);
        self::assertFalse($this->waiting->isConfirmed($note->id));
    }

    public static function outcomes(): iterable
    {
        yield 'committed' => [true];
        yield 'rolled back' => [false];
    }

    #[DataProvider('outcomes')]
    public function testACommitNobodyCanConfirmEndsAsTheDatabaseHasIt(bool $wasCommitted): void
    {
        $first = $this->installed();
        $source = $this->theme(['templates/index.twig' => 'new']);
        $copy = ThemeCopy::ofUpload(
            $this->container()->get(ThemeIncoming::class),
            $this->themeDir($source),
            $first->name,
        );
        $placement = new ThemePlacement($this->themesDir(), $this->themes, $this->lock, static fn () => null);
        try {
            $this->lock->exclusive(function () use ($wasCommitted, $placement, $copy, $first): void {
                $commit = function ($write, $note) use ($wasCommitted): void {
                    $change = $note();
                    $this->connection()->transaction(function () use ($change, $wasCommitted): void {
                        $this->waiting->confirm($change->id, $change->theme, $change->version);
                        if (!$wasCommitted) {
                            throw new \RuntimeException('answer lost');
                        }
                    });
                    throw new \RuntimeException('answer lost');
                };
                $placement->put($copy, $first->name, $first->replacedBy(...), $commit);
            });
            self::fail('The caller lost the answer.');
        } catch (\RuntimeException $e) {
            self::assertSame('answer lost', $e->getMessage());
        }
        $change = $this->records->waiting($first->name);
        $dir = $this->themes->versionDir($first->name, $change->version);
        self::assertDirectoryExists($dir);
        $this->lock->exclusive(static fn () => null);
        self::assertSame($wasCommitted, is_dir($dir));
        $expected = $wasCommitted ? $change->version : $first->current;
        self::assertSame($expected, $this->records->read($first->name)->current);
    }

    #[DataProvider('outcomes')]
    public function testAnInsertStillInFlightCannotBeMistakenForARollback(bool $commits): void
    {
        $first = $this->installed();
        $next = $first->replacedBy($this->version($first->name));
        $note = $this->records->note(WaitingVersion::fromRecord($next, true));
        $late = $this->connection()->newPdo();
        $late->beginTransaction();
        try {
            $late->prepare(
                'INSERT INTO theme_confirmations (uuid, theme, version, confirmed_at) VALUES (?, ?, ?, now())',
            )->execute([$note->id, $note->theme, $note->version]);
            // Visitors read the last committed version while the writer's fate is unknown.
            self::assertSame($first->current, $this->themes->resolve($note->theme)?->version);
            try {
                $this->lock->exclusive(static fn () => self::fail('Settlement discarded a pending change.'));
                self::fail('The change must wait.');
            } catch (ThemeChangeRefused $e) {
                self::assertStringContainsString('The database cannot say yet', $e->getMessage());
            }
            self::assertEquals($note, $this->records->waiting($note->theme));
            self::assertEquals($first, $this->records->read($note->theme));
            self::assertDirectoryExists($this->versionDir($next));
            if ($commits) {
                $late->commit();
            }
        } finally {
            if ($late->inTransaction()) {
                $late->rollBack();
            }
        }
        self::assertSame($commits, $this->waiting->isConfirmed($note->id));
        $this->lock->exclusive(static fn () => null);
        self::assertSame($commits, is_dir($this->versionDir($next)));
        self::assertSame(($commits ? $next : $first)->revision, $this->records->read($note->theme)->revision);
        self::assertNull($this->records->waiting($note->theme));
        self::assertFalse($this->waiting->isConfirmed($note->id));
    }

    public static function callers(): iterable
    {
        yield ['next change', true];
        yield ['scheduled run', false];
    }

    #[DataProvider('callers')]
    public function testADatabaseThatDoesNotAnswerSettlesNothing(string $who, bool $committed): void
    {
        $first = $this->installed();
        $next = $first->replacedBy($this->version($first->name));
        $note = WaitingVersion::fromRecord($next, true);
        $note = $this->records->note($note);
        if ($committed) {
            $this->confirm($note);
        }
        $lock = new ThemeLock($this->connection(), $this->themes, settle: function () use (&$unavailable): void {
            $unavailable->settle();
        });
        $unavailable = new WaitingVersions(
            $this->themesDir(),
            $this->connection(),
            $lock,
            static fn () => throw new \PDOException('offline'),
        );
        try {
            $lock->exclusive(static fn () => self::fail("{$who} proceeded without an answer"));
            self::fail('The change must wait.');
        } catch (ThemeChangeRefused $e) {
            self::assertSame(
                'The database cannot say yet whether the last change of this theme was made. Try again.',
                $e->getMessage(),
            );
        }
        self::assertEquals($note, $this->records->waiting($first->name));
        self::assertEquals($first, $this->records->read($first->name));
        self::assertDirectoryExists($this->versionDir($next));
        self::assertSame($committed, $this->waiting->isConfirmed($note->id));
        $this->lock->exclusive(static fn () => null);
        self::assertSame($committed ? $next->revision : $first->revision, $this->records->read($first->name)->revision);
    }

    public function testSettlementCannotDiscardACopyWhileItsTransactionIsOpen(): void
    {
        $first = $this->installed();
        $next = $first->replacedBy($this->version($first->name));
        $note = WaitingVersion::fromRecord($next, true);
        $this->lock->exclusive(function () use ($note): void {
            $note = $this->records->note($note);
            $this->connection()->transaction(function () use ($note): void {
                $this->waiting->confirm($note->id, $note->theme, $note->version);
                try {
                    $this->waiting->settle();
                    self::fail('An uncommitted confirmation looks like a rollback to a second connection.');
                } catch (\LogicException) {
                    self::assertEquals($note, $this->records->waiting($note->theme));
                }
            });
            self::assertSame([$note->theme], $this->waiting->settle());
        });
    }

    public function testADeadlockRepeatsTheTransactionAndMovesNoFile(): void
    {
        $first = $this->installed();
        $source = $this->theme([]);
        $copy = ThemeCopy::ofUpload(
            $this->container()->get(ThemeIncoming::class),
            $this->themeDir($source),
            $first->name,
        );
        $steps = [];
        $attempts = 0;
        $placement = new ThemePlacement($this->themesDir(), $this->themes, $this->lock, function ($at) use (&$steps) {
            $steps[] = $at;
        });
        $this->lock->exclusive(function () use ($placement, $copy, $first, &$attempts): void {
            $commit = function ($write, $note) use (&$attempts): ?string {
                $change = $note();
                $this->connection()->transaction(function () use ($change, &$attempts): void {
                    $this->waiting->confirm($change->id, $change->theme, $change->version);
                    if (++$attempts === 1) {
                        throw DeadlockException::fromPdo(new \PDOException('deadlock detected'), 'pgsql');
                    }
                });
                $this->waiting->settle();
                return null;
            };
            $placement->put($copy, $first->name, $first->replacedBy(...), $commit);
        });
        self::assertSame(2, $attempts);
        self::assertSame(1, count(array_keys($steps, 'placed', true)));
        self::assertSame($first->current, $this->records->read($first->name)->previous);
    }
}
