<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use Glueful\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Core\Tests\Support\ThemeStoreFolder;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeCleanup;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\WaitingVersion;
use Thallo\Render\Themes\Store\WaitingVersions;

/**
 * The settled record and the separate note for a version waiting on its database transaction.
 * Both are replaced atomically. A record that cannot be read is an error.
 */
final class ThemeRecordsTest extends TestCase
{
    use ChildProcesses;
    use ThemeStoreFolder;

    private const A = 'aaaaaaaaaaaaaaaa';
    private const B = 'bbbbbbbbbbbbbbbb';
    private const C = 'cccccccccccccccc';

    private function records(): ThemeRecords
    {
        return new ThemeRecords($this->themes);
    }

    public static function changes(): iterable
    {
        foreach (['install', 'replace', 'restore', 'hand-copied', 'missing current'] as $what) {
            yield $what => [$what];
        }
    }

    #[DataProvider('changes')]
    public function testAnOlderThalloServesWhatItServedBefore(string $what): void
    {
        // beta.122 from git, with only the namespace changed to load both readers together.
        require_once dirname(__DIR__, 2) . '/fixtures/theme-beta122/ThemeRecord.php.fixture';
        require_once dirname(__DIR__, 2) . '/fixtures/theme-beta122/ThemeRecords.php.fixture';
        $legacy = new \ThalloControlledBeta122\ThemeRecords($this->themes);
        $a = ThemeRecord::installed('aurora', self::A);
        $b = $a->replacedBy(self::B);
        [$old, $new] = match ($what) {
            'install' => [null, $a],
            'replace' => [$a, $b],
            'restore' => [$b, $b->restored()],
            'hand-copied' => [null, ThemeRecord::installed('aurora', ThemeRecord::FOLDER)->replacedBy(self::A)],
            'missing current' => [$b, $b->replacedBy(self::C, true)],
        };
        $records = $this->records();
        if ($old !== null) {
            $records->write($old);
        }
        $before = $legacy->read('aurora');
        $note = WaitingVersion::fromRecord($new, $what !== 'restore');
        $note = $records->note($note);
        self::assertSame($old?->revision, $note->baseRevision);
        self::assertEquals($before, $legacy->read('aurora'));
        self::assertSame($old === null ? [] : ['aurora'], $legacy->names());
        self::assertSame(['aurora'], $records->waitingNames());
        $read = $records->waiting('Aurora');
        self::assertEquals($note, $read);
        $after = ThemeRecord::withWaiting($old, $read);
        self::assertSame($new->revision, $after->revision);
        self::assertSame($new->revisions, $after->revisions);
        self::assertSame($new->previous, $after->previous);
        self::assertSame(array_keys($new->retired), array_keys($after->retired));
        self::assertEquals($after, ThemeRecord::withWaiting($after, $read));
    }

    public function testNoWaitingChangesCostNoExtraDatabaseQueriesUnderTheLock(): void
    {
        $this->records()->write(ThemeRecord::installed('aurora', self::A));
        $lock = $this->createMock(ThemeChangeLock::class);
        $lock->expects(self::never())->method('assertHeld'); // Asks pg_locks on every call.
        $db = $this->createMock(Connection::class);
        $db->expects(self::never())->method('newPdo');
        self::assertSame([], (new WaitingVersions($this->themes, $db, $lock))->settle());
    }

    public function testNoRowReturnedByTheDatabaseIsNotProofOfRollback(): void
    {
        $statement = $this->createStub(\PDOStatement::class);
        $statement->method('execute')->willReturn(false);
        $statement->method('fetchColumn')->willReturn(false);
        $pdo = $this->createStub(\PDO::class);
        $pdo->method('prepare')->willReturn($statement);
        $db = $this->createStub(Connection::class);
        $db->method('hasActiveTransaction')->willReturn(true);
        $waiting = new WaitingVersions(
            $this->themes,
            $db,
            $this->createStub(ThemeChangeLock::class),
            static fn () => $pdo,
        );
        self::assertNull($waiting->isConfirmed(str_repeat('a', 32)));
    }

    public function testCleanupLeavesAWaitingFolderEvenWhenOldEnoughToDrop(): void
    {
        $waiting = $this->version('aurora', self::A);
        $other = $this->version('birch', self::B);
        $next = ThemeRecord::installed('aurora', self::A);
        $this->records()->note(WaitingVersion::fromRecord($next, true));
        $cleanup = new ThemeCleanup(
            $this->themes,
            $this->base . '/twig',
            new ThemeIncoming($this->themes),
            $this->createStub(ThemeChangeLock::class),
        );
        $cleanup->run(time() + 7200);
        self::assertDirectoryExists($waiting);
        self::assertDirectoryDoesNotExist($other);
    }

    public function testANewRecordNamesItsVersionAndOneRevision(): void
    {
        $record = ThemeRecord::installed('aurora', self::A);
        self::assertSame(['aurora', self::A, null], [$record->name, $record->current, $record->previous]);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{16}\z/', $record->revision);
        self::assertSame([$record->revision => self::A], $record->revisions);
        self::assertSame([], $record->retired);
        self::assertFalse($record->deleted);
    }

    public function testReplacingRetiresTheOneBeforeThePrevious(): void
    {
        $before = time();
        $second = ThemeRecord::installed('aurora', self::A)->replacedBy(self::B);
        self::assertSame([self::B, self::A, []], [$second->current, $second->previous, $second->retired]);
        $third = $second->replacedBy(self::C);
        self::assertSame([self::C, self::B], [$third->current, $third->previous]);
        self::assertSame([self::A], array_keys($third->retired));
        self::assertGreaterThanOrEqual($before, $third->retired[self::A]);
        self::assertSame([self::A, self::B, self::C], array_values($third->revisions));
        self::assertSame(self::B, $second->current, 'a record is never changed in place');
    }

    public function testRestoreSwapsAndDrawsANewRevision(): void
    {
        $replaced = ThemeRecord::installed('aurora', self::A)->replacedBy(self::B);
        $restored = $replaced->restored();
        self::assertSame([self::A, self::B], [$restored->current, $restored->previous]);
        self::assertArrayNotHasKey($restored->revision, $replaced->revisions);
        self::assertSame(self::A, $restored->revisions[$restored->revision]);
    }

    public function testRestoringTwiceNeverReusesARevision(): void
    {
        $record = ThemeRecord::installed('aurora', self::A)->replacedBy(self::B);
        $seen = [$record->revision];
        for ($i = 0; $i < 6; $i++) {
            $record = $record->restored();
            self::assertNotContains($record->revision, $seen);
            $seen[] = $record->revision;
        }
        self::assertCount(8, $record->revisions);
    }

    public function testRepeatedRestoresNeverPutCurrentOrPreviousOnTheRetiredList(): void
    {
        $record = ThemeRecord::installed('aurora', self::A)->replacedBy(self::B)->replacedBy(self::C);
        for ($i = 0; $i < 5; $i++) {
            $record = $record->restored();
            self::assertSame([self::A], array_keys($record->retired));
        }
    }

    /** A retired list that is wrong, however it came about, is put right by a restore. */
    public function testARestoreTakesBothVersionsOffTheRetiredList(): void
    {
        $record = ThemeRecord::installed('aurora', self::A)->replacedBy(self::B);
        $this->put('aurora', ['retired' => [self::A => 5, self::B => 6, self::C => 7]] + $this->data($record));
        $read = $this->records()->read('aurora');
        self::assertNotNull($read);
        self::assertSame([self::C => 7], $read->restored()->retired);
    }

    public function testTheFolderIsNeverRetired(): void
    {
        $record = ThemeRecord::installed('aurora', ThemeRecord::FOLDER)->replacedBy(self::A);
        self::assertSame(ThemeRecord::FOLDER, $record->previous);
        $second = $record->replacedBy(self::B);
        self::assertSame([], $second->retired);
        self::assertContains(ThemeRecord::FOLDER, $second->revisions, 'it is still on disk');
    }

    public function testWhenTheFolderWasFirstReplacedIsKept(): void
    {
        self::assertNull(ThemeRecord::installed('aurora', self::A)->replacedBy(self::B)->folderReplaced);
        $record = ThemeRecord::installed('aurora', ThemeRecord::FOLDER);
        self::assertNull($record->folderReplaced);
        $first = $record->replacedBy(self::A);
        self::assertEqualsWithDelta(time(), $first->folderReplaced, 2);
        $json = $first->toArray();
        $first = ThemeRecord::fromArray(
            ['folder_replaced' => 1000, 'revisions' => (array) $json['revisions'], 'retired' => []] + $json,
        );
        $later = $first->restored()->replacedBy(self::B)->restored()->restored();
        self::assertSame(1000, $later->folderReplaced);
        self::assertSame(1000, $later->without(self::A)->folderReplaced);
    }

    public function testEveryRevisionOfAKeptVersionIsKnown(): void
    {
        $one = ThemeRecord::installed('aurora', self::A);
        $two = $one->replacedBy(self::B);
        $three = $two->restored();
        $four = $three->restored();
        self::assertSame(
            [
                $one->revision => self::A,
                $two->revision => self::B,
                $three->revision => self::A,
                $four->revision => self::B,
            ],
            $four->revisions,
        );
    }

    public function testDroppingAVersionDropsItsRevisionsAndNeverCurrentOrPrevious(): void
    {
        $record = ThemeRecord::installed('aurora', self::A)->replacedBy(self::B)->restored()->restored()
            ->replacedBy(self::C);
        self::assertSame([self::A], array_keys($record->retired));
        $without = $record->without(self::A);
        self::assertSame([], $without->retired);
        self::assertSame([self::B, self::B, self::C], array_values($without->revisions));
        self::assertSame($record->revision, $without->revision, 'what is served has not changed');
        foreach ([self::B, self::C] as $kept) {
            try {
                $record->without($kept);
                self::fail('a version in use was dropped');
            } catch (\LogicException) {
            }
        }
    }

    public function testADeletedRecordServesNothingAndKeepsNoVersion(): void
    {
        $record = ThemeRecord::installed('aurora', self::A)->replacedBy(self::B);
        $deleted = $record->markDeleted();
        self::assertTrue($deleted->deleted);
        self::assertSame([null, null], [$deleted->current, $deleted->previous]);
        self::assertNotSame($record->revision, $deleted->revision);
        self::assertSame([self::B], array_values($deleted->without(self::A)->revisions));
        $this->expectException(\LogicException::class);
        $deleted->replacedBy(self::C);
    }

    public function testAVersionIsNeverInstalledTwiceAndNothingIsRestoredFromNothing(): void
    {
        $record = ThemeRecord::installed('aurora', self::A);
        foreach ([fn () => $record->replacedBy(self::A), fn () => $record->restored()] as $wrong) {
            try {
                $wrong();
                self::fail('accepted');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function unsafe(): iterable
    {
        yield 'a name that climbs' => ['../x', self::A];
        yield 'the shipped theme' => ['default', self::A];
        yield 'capitals' => ['Aurora', self::A];
        yield 'a version that climbs' => ['aurora', '../../../../etc'];
        yield 'a version with a line break' => ['aurora', self::A . "\n"];
    }

    #[DataProvider('unsafe')]
    public function testANameOrVersionThatIsNoPathSegmentIsRefused(string $name, string $version): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ThemeRecord::installed($name, $version);
    }

    public function testWhatIsWrittenIsWhatIsRead(): void
    {
        $records = $this->records();
        self::assertNull($records->read('aurora'));
        self::assertSame([], $records->names());
        $umask = umask(0077);
        try {
            foreach (
                [
                    ThemeRecord::installed('aurora', self::A),
                    ThemeRecord::installed('aurora', ThemeRecord::FOLDER)->replacedBy(self::A)->replacedBy(self::B),
                    ThemeRecord::installed('aurora', self::A)->replacedBy(self::B)->replacedBy(self::C),
                    ThemeRecord::installed('aurora', self::A)->markDeleted(),
                    ThemeRecord::installed('aurora', self::A)
                        ->markDeleted(['name' => 'Aurora', 'link' => null])->without(self::A),
                    ThemeRecord::installed('aurora', ThemeRecord::FOLDER)
                        ->markDeleted(['name' => 'aurora', 'link' => str_repeat('a', 64)]),
                ] as $record
            ) {
                $records->write($record);
                self::assertEquals($record, $records->read('aurora'));
            }
        } finally {
            umask($umask);
        }
        $file = $this->themes . '/.installed/aurora.json';
        clearstatcache();
        self::assertSame(0644, fileperms($file) & 0777, 'the web user reads what a terminal user wrote');
        self::assertSame(0755, fileperms(dirname($file)) & 0777, 'and can open the folder it is in');
        self::assertSame(['aurora.json'], array_values(array_diff(scandir(dirname($file)) ?: [], ['.', '..'])));
    }

    public function testNamesAreTheRecordsAndNothingElse(): void
    {
        $records = $this->records();
        $records->write(ThemeRecord::installed('birch', self::A));
        $records->write(ThemeRecord::installed('aurora', self::A));
        $this->version('cedar', self::A);
        foreach (['.aurora.json.tmp-1-abc', 'notes.txt', 'default.json'] as $other) {
            $this->file('themes/.installed/' . $other);
        }
        self::assertSame(['aurora', 'birch'], $records->names());
        $records->remove('aurora');
        $records->remove('aurora');
        self::assertNull($records->read('aurora'));
        self::assertSame(['birch'], $records->names());
    }

    public function testAWriteThatFailsLeavesTheOldRecord(): void
    {
        $record = ThemeRecord::installed('aurora', self::A);
        $this->records()->write($record);
        $this->forbid($this->themes . '/.installed', 0555, is_writable(...));
        try {
            $this->records()->write($record->replacedBy(self::B));
            self::fail('it said nothing');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('aurora.json', $e->getMessage());
        }
        self::assertEquals($record, $this->records()->read('aurora'));
        self::assertSame(['aurora.json'], array_values(array_diff(
            scandir($this->themes . '/.installed') ?: [],
            ['.', '..'],
        )));
    }

    /** A disk that takes no more bytes, stood in for by a process that may write none. */
    public function testAWriteThatDoesNotFitLeavesTheOldRecord(): void
    {
        $record = ThemeRecord::installed('aurora', self::A);
        $this->records()->write($record);
        $child = dirname(__DIR__, 2) . '/fixtures/theme_store_child.php';
        $php = [PHP_BINARY, $child, 'once', $this->themes, 'aurora', self::B];
        exec(
            'trap "" XFSZ; ulimit -f 0; ' . implode(' ', array_map(escapeshellarg(...), $php)) . ' 2>&1',
            $said,
        );
        self::assertSame(["Cannot write {$this->themes}/.installed/aurora.json."], $said);
        self::assertEquals($record, $this->records()->read('aurora'));
        self::assertSame(['aurora.json'], array_values(array_diff(
            scandir($this->themes . '/.installed') ?: [],
            ['.', '..'],
        )));
    }

    /** The rename itself refused: something that is not a file has the record's name. */
    public function testARenameThatFailsLeavesNothingBehind(): void
    {
        mkdir($this->themes . '/.installed/aurora.json', 0755, true);
        try {
            $this->records()->write(ThemeRecord::installed('aurora', self::A));
            self::fail('it said nothing');
        } catch (\RuntimeException) {
        }
        self::assertSame(['aurora.json'], array_values(array_diff(
            scandir($this->themes . '/.installed') ?: [],
            ['.', '..'],
        )));
    }

    /** @return iterable<string, array{array<string,mixed>|string}> */
    public static function broken(): iterable
    {
        yield 'empty' => [''];
        yield 'half a file' => ['{"name":"aurora","cur'];
        yield 'not an object' => ['"aurora"'];
        yield 'a missing key' => [['retired' => null]];
        yield 'another theme' => [['name' => 'birch']];
        yield 'a version that climbs' => [['current' => '../../..', 'revisions' => ['1111111111111111' => '../../..']]];
        yield 'a previous that is no version' => [['previous' => 'x']];
        yield 'a revision that is none' => [['revision' => 'x']];
        yield 'a revision it does not list' => [['revisions' => ['2222222222222222' => self::A]]];
        yield 'a current that is not what its revision names' => [['current' => self::B]];
        yield 'revisions that are no versions' => [['revisions' => ['1111111111111111' => self::A, 'x' => self::A]]];
        yield 'a retired folder' => [['retired' => ['folder' => 1]]];
        yield 'a retired time that is none' => [['retired' => [self::B => 'yesterday']]];
        yield 'deleted that is neither' => [['deleted' => 'no']];
        yield 'a previous no revision names' => [['previous' => self::B]];
        yield 'a previous that is the current' => [['previous' => self::A]];
        yield 'deleted with a current' => [['deleted' => true]];
        yield 'deleted with a previous' => [['deleted' => true, 'current' => null, 'previous' => self::A]];
        yield 'a time of the folder that is none' => [['folder_replaced' => 'yesterday']];
        $gone = ['deleted' => true, 'current' => null];
        yield 'the folder of one that is not deleted' => [['deleted_folder' => ['name' => 'aurora', 'link' => null]]];
        yield 'the folder of another' => [$gone + ['deleted_folder' => ['name' => 'birch', 'link' => null]]];
        yield 'a folder that climbs' => [$gone + ['deleted_folder' => ['name' => '../aurora', 'link' => null]]];
        yield 'a folder nobody can tell' => [$gone + ['deleted_folder' => ['name' => 'aurora', 'link' => 'x']]];
        yield 'half a folder' => [$gone + ['deleted_folder' => ['name' => 'aurora']]];
        yield 'nothing current' => [['current' => null]];
    }

    /** @param array<string,mixed>|string $wrong */
    #[DataProvider('broken')]
    public function testABrokenRecordIsLoud(array|string $wrong): void
    {
        $good = [
            'name' => 'aurora', 'current' => self::A, 'previous' => null, 'revision' => '1111111111111111',
            'revisions' => ['1111111111111111' => self::A], 'retired' => [], 'deleted' => false,
            'folder_replaced' => null, 'deleted_folder' => null,
        ];
        $this->put('aurora', $good);
        self::assertNotNull($this->records()->read('aurora'), 'the record these are made from is whole');
        $this->put('aurora', is_string($wrong) ? $wrong : $wrong + $good);

        $this->expectException(ThemeConfigError::class);
        $this->expectExceptionMessage($this->themes . '/.installed/aurora.json');
        $this->records()->read('aurora');
    }

    public function testARecordThatCannotBeReadIsLoud(): void
    {
        $this->records()->write(ThemeRecord::installed('aurora', self::A));
        $this->forbid($this->themes . '/.installed/aurora.json', 0, is_readable(...));
        $this->expectException(ThemeConfigError::class);
        $this->expectExceptionMessage('aurora.json');
        $this->records()->read('aurora');
    }

    /** @return iterable<string, array{string}> */
    public static function unusable(): iterable
    {
        yield 'a link to storage that is not mounted' => ['dangling'];
        yield 'a file' => ['file'];
        yield 'a folder with no rights' => ['closed'];
        yield 'a folder that can be entered and not listed' => ['unlisted'];
    }

    /** Nothing can be seen in it, which must not read as "there is no record". */
    #[DataProvider('unusable')]
    public function testAnUnusableRecordsFolderIsLoud(string $how): void
    {
        $this->spoilRecordsFolder($how);
        foreach ([fn () => $this->records()->read('aurora'), fn () => $this->records()->names()] as $ask) {
            try {
                $ask();
                self::fail('it read as no record');
            } catch (ThemeConfigError $e) {
                self::assertStringContainsString($this->themes . '/.installed', $e->getMessage());
            }
        }
    }

    public function testARecordsFolderThatIsALinkToOneWorks(): void
    {
        mkdir($this->base . '/shared');
        symlink($this->base . '/shared', $this->themes . '/.installed');
        $record = ThemeRecord::installed('aurora', self::A);
        $this->records()->write($record);
        self::assertEquals($record, $this->records()->read('aurora'));
        self::assertSame(['aurora'], $this->records()->names());
    }

    public function testEveryFolderAWriteMakesCanBeOpenedByTheWebUser(): void
    {
        rmdir($this->themes);
        $umask = umask(0077);
        try {
            $this->records()->write(ThemeRecord::installed('aurora', self::A));
            self::assertSame(0077, umask(), 'the process keeps its own umask');
        } finally {
            umask($umask);
        }
        clearstatcache();
        foreach ([$this->themes, $this->themes . '/.installed'] as $dir) {
            self::assertSame(0755, fileperms($dir) & 0777, $dir);
        }
    }

    /** An id of sixteen digits is an integer as an array key. */
    public function testIdsMadeOfDigitsSurvive(): void
    {
        $version = '1234567890123456';
        $record = ThemeRecord::installed('aurora', $version)->replacedBy(self::B)->replacedBy(self::C);
        $this->records()->write($record);
        $read = $this->records()->read('aurora');
        self::assertEquals($record, $read);
        self::assertSame([], $read?->without($version)->retired);
    }

    public function testAReaderSeesTheOldRecordOrTheNewNeverHalfOfOne(): void
    {
        $child = $this->startChild('theme_store_child.php', ['write', $this->themes, 'aurora', self::A, self::B]);
        try {
            $child->waitFor('writing');
            $seen = [];
            for ($i = 0; $i < 3000; $i++) {
                $record = $this->records()->read('aurora');
                self::assertNotNull($record);
                $seen[$record->current] = true;
            }
            self::assertCount(2, $seen, 'it was replaced while it was read');
        } finally {
            $child->signal('stop');
            $said = $child->finish();
        }
        self::assertSame("writing\n", $said);
    }

    /** @param array<string,mixed>|string $data */
    private function put(string $name, array|string $data): void
    {
        $this->file("themes/.installed/{$name}.json", is_string($data) ? $data : (string) json_encode($data));
    }

    /** @return array<string,mixed> */
    private function data(ThemeRecord $record): array
    {
        $this->records()->write($record);
        $json = (string) file_get_contents("{$this->themes}/.installed/{$record->name}.json");
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
