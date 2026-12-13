<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Core\Tests\Support\ChildProcess;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Core\Tests\Support\HeldThemeLock;
use Thallo\Core\Tests\Support\ThemeStoreFolder;
use Thallo\Render\Themes\Store\DeletedFolder;
use Thallo\Render\Themes\Store\ThemeCleanup;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeLease;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;

/** What theme changes leave behind goes, and nothing that anybody reads or could still be served. */
final class ThemeCleanupTest extends TestCase
{
    use ChildProcesses;
    use ThemeStoreFolder {
        tearDown as private removeFolder;
    }

    private const A = 'aaaaaaaaaaaaaaaa';
    private const B = 'bbbbbbbbbbbbbbbb';
    private const C = 'cccccccccccccccc';
    private const D = 'dddddddddddddddd';

    /** @var list<ChildProcess> */
    private array $children = [];
    /** @var list<string> */
    private array $logged = [];

    protected function tearDown(): void
    {
        foreach ($this->children as $child) {
            $child->kill();
        }
        $this->removeFolder();
    }

    public function testItKeepsCurrentAndPreviousWhateverTheRetiredListSays(): void
    {
        $record = $this->threeVersions('aurora');
        $json = $record->toArray();
        // As no change of ours writes it.
        $json['retired'] = [self::A => 1, self::B => 1, self::C => 1];
        file_put_contents("{$this->themes}/.installed/aurora.json", json_encode($json));
        $this->clean();

        self::assertSame([self::B, self::B . '.lease', self::C, self::C . '.lease'], $this->installed('aurora'));
        $left = $this->records()->read('aurora');
        self::assertSame([self::C, self::B], [$left?->current, $left?->previous]);
        self::assertSame([self::B, self::C], array_values($left->revisions));
    }

    public function testARetiredVersionStaysForAnHour(): void
    {
        $record = $this->threeVersions('aurora');
        $retired = $record->retired[self::A];
        $this->clean($retired + 3599);
        self::assertContains(self::A, $this->installed('aurora'));
        $this->clean($retired - 7200);
        self::assertContains(self::A, $this->installed('aurora'), 'the clock was set back');
        $this->clean($retired + 3600);
        self::assertNotContains(self::A, $this->installed('aurora'));
        self::assertArrayNotHasKey(self::A, $this->records()->read('aurora')?->retired ?? [self::A => 1]);
    }

    public function testItRemovesAVersionNoRecordNames(): void
    {
        $this->threeVersions('aurora');
        $this->version('aurora', self::D);
        $this->version('borealis', self::A);
        $this->version('2026', self::A);
        $this->clean();

        self::assertNotContains(self::D, $this->installed('aurora'));
        self::assertNotContains(self::D . '.lease', $this->installed('aurora'));
        self::assertSame(['aurora', 'aurora.json'], self::entries("{$this->themes}/.installed"));
    }

    /** A backup that is put back has the versions there before the record, and so does an install. */
    public function testAVersionThatWaitsForItsRecordStays(): void
    {
        $this->version('aurora', self::A);
        mkdir("{$this->themes}/.installed/borealis");
        $this->clean(time());
        self::assertSame([self::A, self::A . '.lease'], $this->installed('aurora'));
        self::assertDirectoryExists("{$this->themes}/.installed/borealis", 'a copy has only begun');
        $this->clean();
        self::assertSame([], self::entries("{$this->themes}/.installed"));
    }

    /** The same of a theme that has others. */
    public function testAVersionBesideARecordThatDoesNotNameItYetStaysForAnHour(): void
    {
        $this->threeVersions('aurora');
        $this->version('aurora', self::D);
        $this->clean(time());
        self::assertContains(self::D, $this->installed('aurora'));
        $this->clean();
        self::assertNotContains(self::D, $this->installed('aurora'));
    }

    /** The folder's own time stands still while files deep in it are written. */
    public function testAVersionIsAsNewAsTheLastThingPutIntoIt(): void
    {
        $this->file('themes/.installed/aurora/' . self::A . '/templates/entry/a.twig');
        $dir = $this->dir('aurora', self::A);
        sleep(2);
        $this->file('themes/.installed/aurora/' . self::A . '/templates/entry/b.twig');
        clearstatcache();
        $first = (int) filectime($dir);
        self::assertGreaterThan($first, filectime("{$dir}/templates/entry/b.twig"));
        $this->clean($first + 3600);
        self::assertFileExists("{$dir}/templates/entry/a.twig");
        $this->clean();
        self::assertDirectoryDoesNotExist($dir);
    }

    /** Nobody can tell how old it is, so its hour starts now; left as it is, it would wait for the clock. */
    public function testAVersionFromBeforeTheClockWasSetBackIsNewFromNowOn(): void
    {
        $outside = $this->file('outside.txt');
        $this->version('aurora', self::A);
        $dir = $this->dir('aurora', self::A);
        $paths = [$dir, $this->file('themes/.installed/aurora/' . self::A . '/templates/a.twig'), "{$dir}/link"];
        symlink($outside, "{$dir}/link");
        chmod($paths[1], 0640);
        $times = static function () use ($paths, $outside): array {
            clearstatcache();
            return array_map(static fn (string $path): int => lstat($path)['ctime'], [...$paths, $outside]);
        };
        $before = $times();
        sleep(2);
        $this->clean(time() - 7200);
        $after = $times();
        self::assertSame(array_pop($before), array_pop($after), 'where a link leads is not touched');
        foreach ($before as $i => $was) {
            self::assertGreaterThan($was, $after[$i], $paths[$i]);
        }
        self::assertSame(0640, fileperms($paths[1]) & 0777);
        $this->clean();
        self::assertDirectoryDoesNotExist($dir);
    }

    public function testItLeavesAVersionAnotherProcessIsReadingAndTakesItLater(): void
    {
        $record = $this->threeVersions('aurora');
        $revision = (string) array_search(self::A, $record->revisions, true);
        $compiled = $this->compiled('aurora', $revision);
        $reader = $this->child('theme_store_child.php', ['hold', $this->dir('aurora', self::A)]);
        $reader->waitFor('held');
        $this->clean();
        self::assertContains(self::A, $this->installed('aurora'));
        self::assertEquals($record, $this->records()->read('aurora'));
        self::assertDirectoryExists($compiled);

        $reader->signal('done');
        $reader->finish();
        $this->clean();
        self::assertNotContains(self::A, $this->installed('aurora'));
        self::assertDirectoryDoesNotExist($compiled);
    }

    /** The folder, its record or a file in it may belong to another user of the server. */
    public function testItGoesOnPastAFileItCannotRemove(): void
    {
        $this->threeVersions('aurora');
        $this->threeVersions('borealis');
        $stuck = $this->dir('aurora', self::A);
        $this->forbid($stuck, 0500, is_writable(...));
        $this->clean();

        self::assertNotContains(self::A, $this->installed('borealis'));
        self::assertFileExists("{$stuck}/theme.json");
        self::assertNotSame([], $this->logged);
        chmod($stuck, 0755);
        $this->clean();
        self::assertSame([self::B, self::B . '.lease', self::C, self::C . '.lease'], $this->installed('aurora'));
    }

    public function testARecordThatCannotBeWrittenKeepsItsVersion(): void
    {
        $record = $this->threeVersions('aurora');
        $this->forbid("{$this->themes}/.installed", 0500, is_writable(...));
        $this->clean();
        self::assertContains(self::A, $this->installed('aurora'));
        self::assertEquals($record, $this->records()->read('aurora'));
        self::assertNotSame([], $this->logged);
    }

    public function testABrokenRecordKeepsEverythingOfItsTheme(): void
    {
        $record = $this->threeVersions('aurora');
        $this->threeVersions('borealis');
        $compiled = $this->compiled('aurora', $record->revision);
        $this->file('themes/.installed/aurora.json', '{');
        $before = $this->installed('aurora');
        $this->clean();

        self::assertSame($before, $this->installed('aurora'));
        self::assertDirectoryExists($compiled);
        self::assertNotContains(self::A, $this->installed('borealis'));
        self::assertNotSame([], $this->logged);
    }

    public function testADeletedThemeGoesAtOnceWithItsRecord(): void
    {
        $record = $this->threeVersions('aurora')->markDeleted();
        $this->records()->write($record);
        $this->clean(time());
        self::assertSame([], self::entries("{$this->themes}/.installed"));
    }

    /** It had none when it was deleted, so this one is somebody's new theme. */
    #[DataProvider('spellings')]
    public function testAFolderThatADeletedThemeDidNotHaveIsALaterTheme(string $folder): void
    {
        $this->records()->write($this->threeVersions('aurora')->markDeleted());
        $this->file("themes/{$folder}/theme.json");
        $this->clean();
        self::assertNull($this->records()->read('aurora'));
        self::assertSame([], self::entries("{$this->themes}/.installed"));
        self::assertFileExists("{$this->themes}/{$folder}/theme.json");
    }

    /** Left by a Delete that was killed, and nothing was ever installed here, or it is gone as well. */
    public function testTheFilesOfADeletedThemeGoAlsoWhereNothingIsInstalled(): void
    {
        $left = '.incoming-7-deleted-' . self::A . '-aurora';
        $this->file("themes/{$left}/theme.json");
        $this->file('themes/.incoming-7-deleted-x/theme.json');
        $this->clean();
        self::assertFileDoesNotExist("{$this->themes}/{$left}");
        self::assertFileExists("{$this->themes}/.incoming-7-deleted-x/theme.json", 'that is none of ours');
    }

    /** Until the record goes they say that the theme's own folder is out of themes/, and the next one is another. */
    public function testWhatWasTakenAwayStaysAsLongAsTheRecordSaysItIsDeleted(): void
    {
        $this->file('themes/aurora/theme.json');
        $record = $this->deletedFolder('aurora');
        $this->forbid("{$this->themes}/.installed", 0555, is_writable(...));
        $this->clean();
        self::assertFileDoesNotExist("{$this->themes}/aurora");
        $left = glob("{$this->themes}/.incoming-*-deleted-{$record->revision}-aurora") ?: [];
        self::assertCount(1, $left);
        exec('cp -R ' . escapeshellarg($left[0]) . ' ' . escapeshellarg("{$this->themes}/aurora"));
        chmod("{$this->themes}/.installed", 0755);
        $this->clean();
        self::assertNull($this->records()->read('aurora'));
        self::assertFileExists("{$this->themes}/aurora/theme.json");
        self::assertDirectoryDoesNotExist($left[0]);
    }

    /** A site may have them on another disk. What a link leads to is not for Thallo to remove. */
    public function testTheVersionsBehindALinkedFolderStay(): void
    {
        $this->records()->write($this->threeVersions('aurora')->markDeleted());
        rename("{$this->themes}/.installed/aurora", "{$this->base}/elsewhere");
        symlink("{$this->base}/elsewhere", "{$this->themes}/.installed/aurora");
        $was = self::entries("{$this->base}/elsewhere");
        $this->clean();
        self::assertNull($this->records()->read('aurora'));
        self::assertCount(6, $was);
        self::assertSame($was, self::entries("{$this->base}/elsewhere"));
        self::assertFileExists("{$this->base}/elsewhere/" . self::A . '/theme.json');
    }

    /** Copied from a theme whose own Delete was ended before its mark. */
    public function testAFolderWithTheMarkOfAnotherDeleteIsALaterTheme(): void
    {
        $this->file('themes/aurora/theme.json');
        $this->deletedFolder('aurora');
        (new DeletedFolder($this->themes, 'aurora'))->mark(self::A);
        $this->clean();
        self::assertNull($this->records()->read('aurora'));
        self::assertFileExists("{$this->themes}/aurora/theme.json");
    }

    /** It is of an earlier Delete of that name, and says nothing of this one. */
    public function testWhatAnotherDeleteTookAwayGoesWhileThisOneWaits(): void
    {
        $this->file('themes/aurora/templates/a.twig');
        $this->file('themes/birch/theme.json');
        symlink('../aurora/templates', "{$this->themes}/birch/templates");
        $this->deletedFolder('aurora');
        $left = "{$this->themes}/.incoming-7-deleted-" . self::A . '-aurora';
        mkdir($left);
        $this->clean();
        self::assertNotNull($this->records()->read('aurora'));
        self::assertFileExists("{$this->themes}/aurora/templates/a.twig");
        self::assertStringContainsString('"birch" has a link', implode($this->logged));
        self::assertDirectoryDoesNotExist($left);
    }

    /** @return iterable<string, array{string}> */
    public static function spellings(): iterable
    {
        yield 'the same' => ['aurora'];
        yield 'in capitals' => ['Aurora'];
    }

    /** @param \Closure(self, ThemeRecord): void $left what a cleanup ended at that step leaves */
    #[DataProvider('steps')]
    public function testOneThatWasEndedHalfWayIsFinishedByTheNext(\Closure $left): void
    {
        $record = $this->threeVersions('aurora');
        $compiled = $this->compiled('aurora', (string) array_search(self::A, $record->revisions, true));
        $left->call($this, $this, $record);
        // Also for whoever serves the theme in between.
        $themes = new ThemeResolver($this->themes, $this->themes);
        self::assertSame(self::C, $themes->resolve('aurora')?->version);
        $themes->forget();
        $this->clean();

        self::assertSame([self::B, self::B . '.lease', self::C, self::C . '.lease'], $this->installed('aurora'));
        self::assertNotContains(self::A, $this->records()->read('aurora')->revisions ?? [self::A]);
        self::assertDirectoryDoesNotExist($compiled);
        self::assertSame([], $this->logged);
    }

    /** @return iterable<string, array{\Closure}> */
    public static function steps(): iterable
    {
        yield 'before anything' => [function (self $test, ThemeRecord $record): void {
        }];
        yield 'while it wrote the record' => [function (self $test, ThemeRecord $record): void {
            $tmp = $test->file('themes/.installed/.aurora.json.tmp-12-abcdef', '{"na');
            $test->assertFileExists($tmp);
        }];
        yield 'the record is written' => [function (self $test, ThemeRecord $record): void {
            $test->records()->write($record->without(self::A));
        }];
        yield 'part of the folder is gone' => [function (self $test, ThemeRecord $record): void {
            $test->records()->write($record->without(self::A));
            unlink($test->dir('aurora', self::A) . '/theme.json');
        }];
        yield 'the folder is gone' => [function (self $test, ThemeRecord $record): void {
            $test->records()->write($record->without(self::A));
            exec('rm -rf ' . escapeshellarg($test->dir('aurora', self::A)));
        }];
        yield 'the lease file is gone' => [function (self $test, ThemeRecord $record): void {
            $test->records()->write($record->without(self::A));
            exec('rm -rf ' . escapeshellarg($test->dir('aurora', self::A)) . '*');
        }];
        yield 'somebody removed the folder by hand' => [function (self $test, ThemeRecord $record): void {
            exec('rm -rf ' . escapeshellarg($test->dir('aurora', self::A)) . '*');
        }];
    }

    /** With real processes, ended wherever they are. */
    public function testOneEndedAtAnyMomentLeavesNothingServedThatIsGone(): void
    {
        for ($round = 0; $round < 8; $round++) {
            $record = $this->manyVersions('aurora', 60);
            $child = $this->child('theme_cleanup_child.php', [$this->themes, $this->base . '/twig']);
            $child->waitFor('ready');
            $child->signal('go');
            usleep($round * 3000);
            $child->kill();

            $themes = new ThemeResolver($this->themes, $this->themes);
            $theme = $themes->resolve('aurora');
            self::assertSame($record->current, $theme?->version);
            self::assertFileExists("{$theme->dir}/theme.json");
            $themes->forget();
            $this->clean(time() + 7300);
            self::assertCount(4, $this->installed('aurora'), 'two versions, each with its lease file');
            exec('rm -rf ' . escapeshellarg("{$this->themes}/.installed"));
        }
        self::assertSame([], $this->logged);
    }

    /** As when the lock was lost to another while one went on. */
    public function testTwoAtOnceDoNoHarm(): void
    {
        $record = $this->manyVersions('aurora', 60);
        $children = [];
        for ($i = 0; $i < 2; $i++) {
            $children[$i] = $this->child('theme_cleanup_child.php', [$this->themes, $this->base . '/twig']);
            $children[$i]->waitFor('ready');
        }
        array_map(static fn (ChildProcess $child) => $child->signal('go'), $children);
        foreach ($children as $child) {
            self::assertSame("ready\ndone\n", $child->finish());
        }
        $this->clean();
        $left = $this->records()->read('aurora');
        self::assertSame([$record->current, $record->previous], [$left?->current, $left?->previous]);
        self::assertCount(4, $this->installed('aurora'));
    }

    /**
     * The lease is held from before the record is written until the folder has gone. It is asked for only
     * once the record no longer has the version: asked before, it would be in the cleanup's own way.
     */
    public function testTheLeaseIsHeldUntilTheFolderHasGone(): void
    {
        $this->threeVersions('aurora');
        $dir = $this->dir('aurora', self::A);
        for ($i = 0; $i < 3000; $i++) {
            $this->file('themes/.installed/aurora/' . self::A . "/assets/{$i}.txt");
        }
        $child = $this->child('theme_cleanup_child.php', [$this->themes, $this->base . '/twig']);
        $child->waitFor('ready');
        $child->signal('go');
        $held = 0;
        $until = microtime(true) + 20;
        while (is_dir($dir) && microtime(true) < $until) {
            clearstatcache(true);
            $isWhole = file_exists("{$dir}/theme.json") && count(@scandir("{$dir}/assets") ?: []) === 3002;
            // Read after the files: a record that still has the version had it when they were looked at.
            if (in_array(self::A, $this->records()->read('aurora')->revisions ?? [], true)) {
                self::assertTrue($isWhole, 'files went while the record still named the version');
                continue;
            }
            $isHeld = ThemeLease::heldByAnyone($dir);
            clearstatcache(true);
            if (is_dir($dir)) {
                self::assertTrue($isHeld, 'the lease was free while the folder was still there');
                $held++;
            }
        }
        $child->finish();
        self::assertDirectoryDoesNotExist($dir);
        self::assertGreaterThan(0, $held);
    }

    public function testItStopsWhenTheLockIsLost(): void
    {
        $this->threeVersions('aurora');
        $this->threeVersions('borealis');
        $lock = new HeldThemeLock(1);
        try {
            $this->clean(null, $lock);
            self::fail('It should have stopped.');
        } catch (ThemeChangeLockLost) {
        }
        self::assertNotContains(self::A, $this->installed('aurora'));
        self::assertContains(self::A, $this->installed('borealis'));
    }

    public function testALinkGoesAndWhatItLeadsToStays(): void
    {
        $outside = $this->file('outside/theme.json', 'kept');
        $this->threeVersions('aurora');
        symlink(dirname($outside), $this->dir('aurora', self::D));
        // A theme whose versions somebody keeps elsewhere is not cleared away.
        $this->file('elsewhere/' . self::A . '/theme.json', 'kept');
        symlink($this->base . '/elsewhere', "{$this->themes}/.installed/borealis");
        $this->clean();

        self::assertFalse(is_link($this->dir('aurora', self::D)));
        self::assertSame('kept', file_get_contents($outside));
        self::assertFileExists($this->base . '/elsewhere/' . self::A . '/theme.json');
    }

    public function testItTouchesNothingElse(): void
    {
        $record = $this->threeVersions('aurora');
        $kept = [
            $this->file('themes/aurora2/theme.json'),
            $this->file('themes/.hidden/theme.json'),
            $this->file('themes/.installed/README'),
            $this->file('themes/.installed/aurora/notes.txt'),
            $this->file('themes/.installed/aurora/backup/theme.json'),
            $this->file('themes/.installed/.keep.json'),
            $this->file('twig/aurora/a.php'),
            $this->file('twig/' . self::A . '/a.php'),
            $this->file("twig/aurora@{$record->revision}/a.php"),
            $this->file('twig/aurora@old/a.php'),
            $this->file('twig/default@' . self::A . '/a.php'),
            $this->file('style/theme-' . self::A . '.css'),
        ];
        $gone = [$this->file('twig/aurora@' . self::D . '/a.php'), $this->file('twig/gone@' . self::D . '/a.php')];
        $this->clean();
        foreach ($kept as $file) {
            self::assertFileExists($file);
        }
        foreach ($gone as $file) {
            self::assertFileDoesNotExist($file);
        }
    }

    /** Whoever still reads a version that no record names any more may be compiling its templates. */
    public function testCompiledTemplatesStayAsLongAsAVersionThatIsStillRead(): void
    {
        $record = $this->threeVersions('aurora');
        $compiled = $this->compiled('aurora', $record->revision);
        $this->records()->write($record->markDeleted());
        $lease = ThemeLease::hold($this->dir('aurora', self::C));
        $this->clean();
        self::assertSame([self::C, self::C . '.lease'], $this->installed('aurora'));
        self::assertDirectoryExists($compiled);
        $lease?->release();
        $this->clean();
        self::assertSame([], self::entries("{$this->themes}/.installed"));
        self::assertDirectoryDoesNotExist($compiled);
    }

    public function testATemporaryRecordGoesAfterAnHour(): void
    {
        $tmp = $this->file('themes/.installed/.aurora.json.tmp-12-abcdef', '{');
        $this->clean(time());
        self::assertFileExists($tmp);
        $this->clean();
        self::assertFileDoesNotExist($tmp);
    }

    public function testWhatWaitsGoesAfterAnHour(): void
    {
        $this->file('themes/' . self::incoming() . '/' . str_repeat('a', 32) . '/theme/theme.json');
        $this->file('themes/' . self::incoming() . '/' . self::A . '/theme.json');
        $this->file('themes/' . self::incoming() . '/reviews/' . str_repeat('a', 32) . '.json');
        $this->clean(time());
        self::assertCount(3, self::entries("{$this->themes}/" . self::incoming()));
        $this->clean();
        self::assertDirectoryDoesNotExist("{$this->themes}/" . self::incoming());
    }

    public function testWithNothingInstalledItMakesNothing(): void
    {
        $this->clean();
        self::assertSame([], self::entries($this->themes));
    }

    #[DataProvider('spoiled')]
    public function testARecordsFolderThatCannotBeReadIsLeftAlone(string $how): void
    {
        $this->spoilRecordsFolder($how);
        $this->clean();
        self::assertTrue(is_link("{$this->themes}/.installed") || file_exists("{$this->themes}/.installed"));
    }

    /** @return iterable<string, array{string}> */
    public static function spoiled(): iterable
    {
        yield 'it leads nowhere' => ['dangling'];
        yield 'it is a file' => ['file'];
        yield 'it is closed' => ['closed'];
        yield 'it cannot be listed' => ['unlisted'];
    }

    /** Every kind of change, over and over, while other processes serve the theme. */
    public function testNoReaderEverLosesItsVersion(): void
    {
        $id = $this->newVersion('aurora');
        $this->records()->write(ThemeRecord::installed('aurora', $id));
        $readers = [];
        for ($i = 0; $i < 4; $i++) {
            $readers[$i] = $this->child('theme_store_child.php', ['read', $this->themes, 'aurora']);
        }
        array_map(static fn (ChildProcess $reader) => $reader->waitFor('reading'), $readers);

        $until = microtime(true) + 4;
        for ($rounds = 0; microtime(true) < $until; $rounds++) {
            for ($i = 0; $i < 3; $i++) {
                $record = $this->records()->read('aurora');
                self::assertNotNull($record);
                $this->records()->write($record->replacedBy($this->newVersion('aurora')));
                $this->clean();
            }
            $this->records()->write($this->records()->read('aurora')?->restored() ?? self::fail('no record'));
            $this->clean();
            $this->records()->write($this->records()->read('aurora')?->markDeleted() ?? self::fail('no record'));
            $this->clean();
            $this->records()->write(ThemeRecord::installed('aurora', $this->newVersion('aurora')));
            $this->clean();
        }
        foreach ($readers as $reader) {
            $reader->signal('stop');
        }
        foreach ($readers as $reader) {
            $said = $reader->finish();
            self::assertMatchesRegularExpression('/^\d{2,} reads, 0 lost$/m', $said);
        }
        self::assertGreaterThan(5, $rounds);
        $this->clean();
        self::assertCount(2, $this->installed('aurora'), 'all that were let go of are gone');
        self::assertSame([], $this->logged);
    }

    private function clean(?int $now = null, ?HeldThemeLock $lock = null): void
    {
        $logger = new class (function (string $message): void {
            $this->logged[] = $message;
        }) extends AbstractLogger {
            public function __construct(private readonly \Closure $to)
            {
            }

            /** @param array<mixed> $context */
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                ($this->to)((string) $message);
            }
        };
        (new ThemeCleanup(
            $this->themes,
            $this->base . '/twig',
            new ThemeIncoming($this->themes, $logger),
            $lock ?? new HeldThemeLock(),
            $logger,
        ))->run($now ?? time() + 3700);
    }

    /** As a Delete leaves it once it is marked. */
    private function deletedFolder(string $name): ThemeRecord
    {
        $folder = ['name' => $name, 'link' => null];
        $record = ThemeRecord::installed($name, ThemeRecord::FOLDER)->markDeleted($folder);
        (new DeletedFolder($this->themes, $name))->mark($record->revision);
        $this->records()->write($record);
        return $record;
    }

    /** C is served, B was before it, and A is retired. */
    private function threeVersions(string $name): ThemeRecord
    {
        foreach ([self::A, self::B, self::C] as $version) {
            $this->version($name, $version);
        }
        $record = ThemeRecord::installed($name, self::A)->replacedBy(self::B)->replacedBy(self::C);
        $this->records()->write($record);
        return $record;
    }

    private function manyVersions(string $name, int $count): ThemeRecord
    {
        $record = ThemeRecord::installed($name, $this->newVersion($name));
        for ($i = 1; $i < $count; $i++) {
            $record = $record->replacedBy($this->newVersion($name));
        }
        $this->records()->write($record);
        return $record;
    }

    /** As an install makes it: the folder and its lease file, and only then a record that names it. */
    private function newVersion(string $name): string
    {
        $id = ThemeRecord::newId();
        $this->version($name, $id);
        file_put_contents($this->dir($name, $id) . '/theme.json', $id);
        return $id;
    }

    private function compiled(string $name, string $revision): string
    {
        return dirname($this->file("twig/{$name}@{$revision}/ab/abc.php"), 2);
    }

    private function dir(string $name, string $version): string
    {
        return "{$this->themes}/.installed/{$name}/{$version}";
    }

    private function records(): ThemeRecords
    {
        return new ThemeRecords($this->themes);
    }

    /** @param list<string> $args */
    private function child(string $fixture, array $args): ChildProcess
    {
        return $this->children[] = $this->startChild($fixture, $args);
    }

    /** @return list<string> */
    private function installed(string $name): array
    {
        return self::entries("{$this->themes}/.installed/{$name}");
    }

    /** @return list<string> */
    private static function entries(string $dir): array
    {
        clearstatcache();
        return is_dir($dir) ? array_values(array_diff(scandir($dir) ?: [], ['.', '..'])) : [];
    }
}
