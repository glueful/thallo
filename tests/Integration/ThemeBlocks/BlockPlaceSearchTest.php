<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocks;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Thallo\Core\Content\Blocks\Loss\BlockPlaceSearch;
use Thallo\Core\Content\Blocks\Loss\DocumentMarks;
use Thallo\Core\Content\Blocks\Loss\SearchRepository;
use Thallo\Core\Content\Blocks\Loss\SearchState;
use Thallo\Core\Content\Blocks\Sources\EntryVersionsSource;
use Thallo\Core\Content\Console\PrunePaletteHistoryCommand;
use Thallo\Core\Content\Layouts\LayoutWriteLock;
use Thallo\Core\Content\Patterns\SavedSectionRepository;
use Thallo\Core\Content\Repositories\ScheduleRepository;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\CountingPdoStatement;

/** Every place that given block types are used in, found in steps, and what was read there. */
final class BlockPlaceSearchTest extends AppTestCase
{
    use LostBlocks;

    private const TABLES = 'entries, entry_drafts, entry_versions, entry_publications, entry_schedules, regions,'
        . ' layouts, saved_sections';

    protected function setUp(): void
    {
        parent::setUp();
        $this->blocksToLose();
    }

    protected function tearDown(): void
    {
        CountingPdoStatement::$sql = null;
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        parent::tearDown();
    }

    /** @return array<string,array{string}> */
    public static function sources(): array
    {
        $sources = ['entry_published', 'entry_draft', 'layout', 'region', 'saved_section'];
        return array_combine($sources, array_map(static fn (string $source): array => [$source], $sources));
    }

    #[DataProvider('sources')]
    public function testItFindsABlockNestedThreeDeepInTheSecondLanguage(string $source): void
    {
        $blocks = [self::nested()];
        $draft = fn (): string => $this->inFrench($blocks);
        // Layouts, regions and saved sections are one for every language.
        [$place, $id, $locale, $seen] = match ($source) {
            'entry_published' => (function () use ($draft): array {
                $entry = $draft();
                $this->publisher()->publish($entry, 'fr', self::USER);
                $this->repo()->discardDraft($entry, 'fr');
                return ["entry_published:{$entry}:fr", $entry, 'fr', true];
            })(),
            'entry_draft' => (static function () use ($draft): array {
                $entry = $draft();
                return ["entry_draft:{$entry}:fr", $entry, 'fr', false];
            })(),
            'layout' => (function () use ($blocks): array {
                $this->layout('pfrep:topic', $blocks);
                return ['layout:entry:pfrep:topic', 'entry:pfrep:topic', null, true];
            })(),
            'region' => (function () use ($blocks): array {
                $this->region('footer', $blocks);
                return ['region:footer', 'footer', null, true];
            })(),
            'saved_section' => (function () use ($blocks): array {
                $id = $this->section($blocks[0]);
                return ["saved_section:{$id}", $id, null, false];
            })(),
        };

        $state = $this->search('missing', 'lostcard');

        self::assertTrue($state->complete);
        self::assertSame(100, $state->progress);
        self::assertSame([$place => [
            'source' => $source, 'id' => $id, 'locale' => $locale,
            'blocks' => ['lostcard'], 'seen' => $seen, 'scheduled_for' => null,
        ]], self::withoutMarks($state->places()));
        $this->assertNothingChanged($state);
        self::assertSame([], $this->search('missing')->places());
    }

    /** Its type is gone, or that of the block it is in: the site draws both as long as there are templates. */
    public function testItFindsABlockWhoseTypeWasDeleted(): void
    {
        $of = static fn (string $type, array $data): array
            => ['id' => substr("{$type}00000000", 0, 12), 'type' => $type, 'data' => $data, 'settings' => []];
        $gone = $of('lostgone', ['title' => 'Hi']);
        $top = $this->draft([$gone]);
        $nested = $this->draft([$of('lostnest', ['inner' => [$gone]])]);
        $within = $this->draft([$of('lostother', ['columns' => [$of('lostnest', ['inner' => [$gone]])]])]);
        // These only look a little like it.
        $this->draft([$of('lostother', ['type' => 'lostgone', 'one' => $gone, 'rows' => [['type' => 'lostgone']]])]);

        $places = $this->search('lostgone')->places();

        self::assertEqualsCanonicalizing(
            array_map(static fn (string $entry): string => "entry_draft:{$entry}:en", [$top, $nested, $within]),
            array_keys($places),
        );
        self::assertSame(['lostgone'], $places["entry_draft:{$within}:en"]['blocks']);
    }

    /** @return array<string,array{string, bool}> */
    public static function schedules(): array
    {
        return ['pending' => ['pending', true], 'processing' => ['processing', true], 'done' => ['done', false],
            'failed' => ['failed', false], 'canceled' => ['canceled', false]];
    }

    #[DataProvider('schedules')]
    public function testAScheduledDraftIsSeenAndAnotherIsNot(string $status, bool $isSeen): void
    {
        $entry = $this->draft([self::card()]);
        $other = $this->draft([self::card()]);
        $this->schedule($entry, '2030-01-01T09:30:00Z');
        $this->connection()->table('entry_schedules')->where('entry_uuid', '=', $entry)->update(['status' => $status]);
        // To be taken down, and the same page in another language, say nothing about this draft.
        $this->connection()->table('entry_schedules')->insertBatch([
            ['uuid' => 'takendown001', 'entry_uuid' => $other, 'locale' => 'en', 'action' => 'unpublish',
                'run_at' => '2030-01-01 00:00:00', 'status' => 'pending'],
            ['uuid' => 'infrench0001', 'entry_uuid' => $other, 'locale' => 'fr', 'action' => 'publish',
                'run_at' => '2030-01-01 00:00:00', 'status' => 'pending'],
        ]);

        $places = $this->search('lostcard')->places();

        self::assertSame($isSeen, $places["entry_draft:{$entry}:en"]['seen']);
        self::assertSame(
            $isSeen ? '2030-01-01T09:30:00Z' : null,
            $places["entry_draft:{$entry}:en"]['scheduled_for'],
        );
        self::assertFalse($places["entry_draft:{$other}:en"]['seen']);
        self::assertNull($places["entry_draft:{$other}:en"]['scheduled_for']);
    }

    /** @return array<string,array{string}> */
    public static function silent(): array
    {
        $changes = [
            'an import over the same version', 'a version rewritten in place', 'a draft scheduled',
            'a draft scheduled for another time', 'a draft unscheduled', 'a scheduled draft claimed',
            'a draft discarded and made again', 'the publication repointed', 'a page unpublished', 'a page trashed',
            'a page archived', 'a layout rewritten', 'a layout removed', 'a region rewritten', 'a section rewritten',
        ];
        return array_combine($changes, array_map(static fn (string $change): array => [$change], $changes));
    }

    #[DataProvider('silent')]
    public function testEachChangeGivesAnotherMark(string $change): void
    {
        $entry = $this->draft([self::card()]);
        $this->publisher()->publish($entry, 'en', self::USER);
        $old = $this->publishedVersionUuid($entry);
        $published = "entry_published:{$entry}:en";
        $draft = "entry_draft:{$entry}:en";
        $schedules = $this->container()->get(ScheduleRepository::class);
        $in = fn (string $table, array $where, array $set) => $this->connection()->table($table)
            ->where($where)->update($set);

        [$prepare, $make, $places] = match ($change) {
            'an import over the same version' => [null, fn () => $this->import('entry_version', [
                'uuid' => $old, 'entry_uuid' => $entry, 'locale' => 'en',
                'fields' => ['title' => 'Imported', 'body' => [self::card()]],
            ]), [$published]],
            'a version rewritten in place' => [null, fn () => $this->persist(EntryVersionsSource::class), [$published]],
            'a draft scheduled' => [null, fn () => $this->schedule($entry), [$draft]],
            'a draft scheduled for another time' => [
                fn () => $this->schedule($entry),
                fn () => $this->schedule($entry, '2031-01-01T00:00:00Z'),
                [$draft],
            ],
            'a draft unscheduled' => [
                fn () => $this->schedule($entry),
                fn () => self::assertTrue($schedules->cancel(
                    $entry,
                    (string) $this->row('entry_schedules', ['entry_uuid' => $entry])['uuid'],
                    self::USER,
                )),
                [$draft],
            ],
            'a scheduled draft claimed' => [
                fn () => $this->schedule($entry, '2020-01-01T00:00:00Z'),
                static fn () => self::assertCount(1, $schedules->claimDuePending(10, 'lock00000001')),
                [$draft],
            ],
            'a draft discarded and made again' => [
                function () use ($entry): void {
                    $this->repo()->discardDraft($entry, 'en');
                    $this->repo()->createLocaleDraft($entry, 'en', 1, self::USER);
                },
                function () use ($entry): void {
                    $lock = $this->lockOf($entry);
                    $this->repo()->discardDraft($entry, 'en');
                    $this->repo()->createLocaleDraft($entry, 'en', 1, self::USER);
                    self::assertSame($lock, $this->lockOf($entry));
                },
                [$draft],
            ],
            'the publication repointed' => [
                function () use ($entry): void {
                    $this->saveBody($entry, []);
                    $this->publisher()->publish($entry, 'en', self::USER);
                },
                fn () => $this->versions()->repoint($entry, 'en', $old),
                [$published],
            ],
            'a page unpublished' => [null, fn () => $this->publisher()->unpublish($entry, 'en'), [$published]],
            'a page trashed' => [null, fn () => $this->repo()->softDelete($entry), [$published, $draft]],
            'a page archived' => [
                null,
                static fn () => $in('entries', ['uuid' => $entry], ['status' => 'archived']),
                [$published, $draft],
            ],
            'a layout rewritten' => [
                fn () => $this->layout('pfrep', [self::card()]),
                fn () => $this->layouts()->persistBlocks('entry', 'pfrep', 1, []),
                ['layout:entry:pfrep'],
            ],
            'a layout removed' => [
                fn () => $this->layout('pfrep', [self::card()]),
                fn () => $this->container()->get(LayoutWriteLock::class)->within(
                    'entry',
                    'pfrep',
                    fn () => $this->layouts()->tombstone('entry', 'pfrep', 1, self::USER),
                ),
                ['layout:entry:pfrep'],
            ],
            'a region rewritten' => [
                fn () => $this->region('footer', [self::card()]),
                fn () => $this->region('footer', [self::card()]),
                ['region:footer'],
            ],
            'a section rewritten' => (function (): array {
                $id = $this->section(self::card());
                return [null, fn () => $this->container()->get(SavedSectionRepository::class)
                    ->replaceBlock($id, 0, self::card()), ["saved_section:{$id}"]];
            })(),
        };
        $prepare === null || $prepare();
        $bystander = $this->draft([self::card()]);
        $before = $this->search('lostcard');
        $this->assertNothingChanged($before);

        $make();

        $sources = array_values(array_unique(array_map(
            static fn (string $place): string => explode(':', $place)[0],
            $places,
        )));
        self::assertEqualsCanonicalizing($sources, $this->changedSources($before));
        // Only what has changed is read again, and then the search is what a new one would be.
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        [$state, $read] = $this->finder()->catchUp($before, $sources, 200);
        self::assertSame(count($places), $read);
        self::assertNull($this->finder()->catchUp($before, $sources, count($places) - 1), 'no more than may be read');
        self::assertSameSearch($this->search('lostcard'), $state);
        $place = "entry_draft:{$bystander}:en";
        self::assertSame($before->found[$place], $state->found[$place]);
    }

    public function testWhatDidNotChangeKeepsItsMark(): void
    {
        $this->everywhere();
        $state = $this->search('lostcard');
        self::assertSame(5, $state->read());
        $this->assertNothingChanged($state);

        $this->connection()->getPDO()->exec('VACUUM (FREEZE) ' . self::TABLES);
        $this->assertNothingChanged($state);

        $this->connection()->getPDO()->exec('VACUUM FULL entry_drafts');
        $this->assertNothingChanged($state);

        $other = $this->draft([self::card()]);
        $this->publisher()->publish($other, 'en', self::USER);
        [$again, $read] = $this->finder()->catchUp($state, $this->changedSources($state), 200);
        self::assertSame(2, $read);
        self::assertSame($state->places(), array_intersect_key($again->places(), $state->places()));
    }

    /** Two that swap what they were leave the sum of all as it was only if nobody looks at which is which. */
    public function testWhatTwoDocumentsWereIsNotMixedUp(): void
    {
        $half = static fn (string $of): string => substr(hash('sha256', $of, true), 0, 8);
        $marks = static fn (array $documents): string => DocumentMarks::digest(implode('', array_map(
            static fn (string $name, string $mark): string => $half($name) . $half("{$name} {$mark}"),
            array_keys($documents),
            $documents,
        )));
        self::assertSame($marks(['a' => '1', 'b' => '2']), $marks(['b' => '2', 'a' => '1']));
        self::assertNotSame($marks(['a' => '1', 'b' => '2']), $marks(['a' => '2', 'b' => '1']));
        self::assertNotSame($marks(['a' => '1']), $marks(['a' => '1', 'b' => '2']));
    }

    public function testStepsOfNoTimeStillEndAndFindTheSameAsOne(): void
    {
        $this->everywhere();
        $this->everywhere('header');
        // More than are read from the database at once.
        $this->manySections(60);
        $whole = $this->search('lostcard');
        self::assertSame(69, $whole->read());
        self::assertCount(69, $whole->places());

        $state = SearchState::for(['lostcard']);
        $steps = 0;
        while (!$state->complete) {
            self::assertLessThan(80, ++$steps, 'it does not end');
            $before = $state;
            // As a request stores it, and the next one reads it.
            $state = SearchState::fromArray(json_decode(
                json_encode($this->finder()->go($state, 0.0)->toArray(), JSON_THROW_ON_ERROR),
                true,
            ));
            self::assertGreaterThanOrEqual($before->progress, $state->progress);
            if (!$state->complete) {
                self::assertSame($before->read() + 1, $state->read());
                self::assertSame((int) min(99, floor(100 * $state->read() / 69)), $state->progress);
            }
        }
        self::assertEquals($whole, $state);
        self::assertSame(array_keys($whole->places()), array_keys($state->places()));
        self::assertEquals($whole, $this->finder()->go($state, 0.0), 'there is nothing left to do');
    }

    /** What comes or goes while it looks is found by comparing the marks, and read again. */
    public function testContentMayChangeBetweenTheSteps(): void
    {
        $read = $this->draft([self::card()]);
        $next = $this->draft([self::card()]);
        $last = $this->draft([self::card()]);
        $gone = $this->section(self::card());
        $state = $this->finder()->go(SearchState::for(['lostcard']), 0.0);
        self::assertSame([["entry_draft:{$read}:en"], 1], [array_keys($state->places()), $state->read()]);

        $this->repo()->discardDraft($read, 'en');
        $this->repo()->softDelete($next);
        $this->publisher()->publish($last, 'en', self::USER);
        $this->connection()->table('saved_sections')->where('id', '=', $gone)->delete();
        $new = $this->draft([self::card()]);
        while (!$state->complete) {
            $state = $this->finder()->go($state, 0.0);
        }

        $changed = $this->changedSources($state);
        self::assertEqualsCanonicalizing(['entry_draft', 'entry_published'], $changed);
        // The draft that is gone, and the page that came after its source was read.
        [$again, $count] = $this->finder()->catchUp($state, [...$changed, 'region', 'layout'], 200);
        self::assertSame(2, $count);
        self::assertTrue($again->complete);
        self::assertEqualsCanonicalizing(
            ["entry_draft:{$last}:en", "entry_draft:{$new}:en", "entry_published:{$last}:en"],
            array_keys($again->places()),
        );
        self::assertSameSearch($this->search('lostcard'), $again);
        $this->assertNothingChanged($again);
        self::assertSame([$state, 0], $this->finder()->catchUp($state, [], 0));
    }

    /** It is found twice by a search that is under way: first as it was, and later again. */
    public function testADraftMadeAgainDuringASearchIsThereOnce(): void
    {
        $entry = $this->draft([self::card()]);
        $this->draft([self::card()]);
        $state = $this->finder()->go(SearchState::for(['lostcard']), 0.0);
        $this->repo()->discardDraft($entry, 'en');
        $this->repo()->createLocaleDraft($entry, 'en', 1, self::USER);
        while (!$state->complete) {
            $state = $this->finder()->go($state, 0.0);
        }
        [$again] = $this->finder()->catchUp($state, $this->changedSources($state), 200);
        self::assertSameSearch($this->search('lostcard'), $again);
        $this->assertNothingChanged($again);
    }

    /** Fifty of them at once could take more memory than PHP may have. */
    public function testLargeDocumentsAreReadFewAtATime(): void
    {
        $text = static fn (int $bytes): array => ['id' => 'text00000001', 'type' => 'lostcard', 'settings' => [],
            'data' => ['title' => str_repeat('x', $bytes)]];
        foreach ([3_000_000, 3_000_000, 3_000_000, 9_000_000, 10, 10] as $bytes) {
            $this->draft([$text($bytes)]);
        }
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        CountingPdoStatement::$sql = [];

        $state = $this->search('lostcard');

        $reads = preg_grep('/d\.fields AS content/', CountingPdoStatement::$sql);
        self::assertCount(4, $reads, 'two, one, the one that is too large by itself, and the rest');
        self::assertCount(6, $state->places());
        $this->assertNothingChanged($state);

        // The same where they are read again.
        $this->connection()->getPDO()->exec('UPDATE entry_drafts SET lock_version = lock_version + 1');
        CountingPdoStatement::$sql = [];
        [$again, $read] = $this->finder()->catchUp($state, ['entry_draft'], 200);
        self::assertSame(6, $read);
        self::assertCount(4, preg_grep('/d\.fields AS content/', CountingPdoStatement::$sql));
        $this->assertNothingChanged($again);
    }

    public function testTrashedEntriesAndOldVersionsAreNotPlaces(): void
    {
        $trashed = $this->draft([self::card()]);
        $this->publisher()->publish($trashed, 'en', self::USER);
        $this->schedule($trashed);
        $this->repo()->softDelete($trashed);
        $entry = $this->draft([self::card()]);
        $this->publisher()->publish($entry, 'en', self::USER);
        $this->saveBody($entry, []);
        $this->publisher()->publish($entry, 'en', self::USER);

        $state = $this->search('lostcard');

        self::assertSame([[], 2], [$state->places(), $state->read()], "the page and the draft of {$entry}");
    }

    public function testWithoutAContentTypeThatHasBlocksTheRestIsStillSearched(): void
    {
        $this->connection()->table('content_types')->where('uuid', '=', $this->replaceType)
            ->update(['status' => 'deleted']);
        $this->region('footer', [self::card()]);

        $state = $this->finder()->go(SearchState::for(['lostcard']), 0.0);

        self::assertSame(['region:footer'], array_keys($state->places()));
        $this->assertNothingChanged($state);
        self::assertTrue($this->finder()->go($state, 0.0)->complete);
    }

    public function testWhetherAnythingChangedIsAskedWithoutReadingContent(): void
    {
        $this->everywhere();
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        CountingPdoStatement::$sql = [];

        self::assertCount(5, $this->finder()->digests([''])['']);

        $statements = CountingPdoStatement::$sql;
        self::assertCount(5, $statements, 'one for each source');
        foreach ($statements as $sql) {
            // Whether a layout was removed is asked without reading what is in it.
            $sql = (string) preg_replace('/"?blocks"? IS NOT NULL|@> \'.+?\'::jsonb/i', '', $sql);
            self::assertDoesNotMatchRegularExpression('/\b(fields|blocks|block|settings)\b/i', $sql);
            self::assertStringNotContainsString('*', str_replace('count(*)', '', $sql));
        }
    }

    public function testASourceThatVisitorsDoNotSeeIsRefusedInWords(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Visitors see nothing of 'saved_section'.");
        $this->finder()->typesSeenIn('saved_section');
    }

    public function testASearchIsItsUsersAndLivesForAnHour(): void
    {
        $this->draft([self::card()]);
        $searches = $this->container()->get(SearchRepository::class);
        $state = $this->finder()->go(SearchState::for(['lostcard']), 0.0);

        $id = $searches->create(self::USER, 'theme:aurora', ['' => $state, 'workspace001' => $state]);

        $found = $searches->find($id, self::USER);
        self::assertSame([$id, 'theme:aurora'], [$found['uuid'], $found['about']]);
        self::assertEquals(['' => $state, 'workspace001' => $state], $found['states']);
        self::assertNull($searches->find($id, 'user00000002'));
        self::assertNull($searches->find('nothing00000', self::USER));

        $done = $this->search('lostcard');
        self::assertFalse($searches->save($id, 'user00000002', ['' => $done]));
        self::assertTrue($searches->save($id, self::USER, ['' => $done]));
        self::assertEquals(['' => $done], $searches->find($id, self::USER)['states']);

        $this->age($id, SearchRepository::SECONDS - 60);
        self::assertNotNull($searches->find($id, self::USER));
        self::assertSame(0, $searches->expire());
        $this->age($id, SearchRepository::SECONDS + 1);
        self::assertNull($searches->find($id, self::USER));
        self::assertFalse($searches->save($id, self::USER, ['' => $done]), 'going on does not make it live again');

        // Nothing else has to clear them away.
        $searches->create(self::USER, 'theme:birch', []);
        self::assertNull($this->row('block_searches', ['uuid' => $id]));
    }

    /** Whoever never starts another search has the old ones cleared away by the nightly job. */
    public function testTheNightlyCleanUpDeletesOldSearches(): void
    {
        $searches = $this->container()->get(SearchRepository::class);
        $old = $searches->create(self::USER, 'theme:aurora', []);
        $new = $searches->create(self::USER, 'theme:birch', []);
        $this->age($old, SearchRepository::SECONDS + 1);

        $command = new CommandTester($this->container()->get(PrunePaletteHistoryCommand::class));
        self::assertSame(0, $command->execute([]));

        self::assertNull($this->row('block_searches', ['uuid' => $old]));
        self::assertNotNull($this->row('block_searches', ['uuid' => $new]));
        $sql = $this->connection()->getPDO();
        $sql->exec('ALTER TABLE block_searches RENAME TO block_searches_later');
        try {
            self::assertSame(0, $command->execute([]), 'before the migrations it does the rest');
        } finally {
            $sql->exec('ALTER TABLE block_searches_later RENAME TO block_searches');
        }
    }

    public function testASearchKeepsNoTitlesAndNoContent(): void
    {
        $this->saveBody($this->entry()[0], [self::card()], 'Very secret');
        $this->container()->get(SavedSectionRepository::class)
            ->create('Secret section', 'Saved', null, self::card('Secret text'), null, self::USER);
        $id = $this->container()->get(SearchRepository::class)
            ->create(self::USER, 'theme:aurora', ['' => $this->search('lostcard')]);

        $stored = (string) json_encode($this->row('block_searches', ['uuid' => $id]));
        self::assertStringContainsString('lostcard', $stored);
        self::assertStringNotContainsStringIgnoringCase('secret', $stored);
    }

    private function finder(): BlockPlaceSearch
    {
        return $this->container()->get(BlockPlaceSearch::class);
    }

    private function search(string ...$slugs): SearchState
    {
        return $this->finder()->go(SearchState::for(array_values($slugs)), 60.0);
    }

    /** @return list<string> the sources in which something is not as the search read it */
    private function changedSources(SearchState $state): array
    {
        return $state->changedSources($this->finder()->digests([''])[''] ?? []);
    }

    private function assertNothingChanged(SearchState $state): void
    {
        self::assertSame([], $this->changedSources($state));
    }

    /** In whatever order they were read. */
    private static function assertSameSearch(SearchState $expected, SearchState $actual): void
    {
        $sorted = static function (SearchState $state): array {
            $marks = [];
            foreach ($state->marks as $source => $packed) {
                $marks[$source] = str_split(bin2hex($packed), 32);
                sort($marks[$source]);
            }
            $places = $state->places();
            ksort($marks);
            ksort($places);
            return [$marks, $places, $state->complete, $state->schemas];
        };
        self::assertSame($sorted($expected), $sorted($actual));
    }

    /**
     * @param array<string,array<string,mixed>> $places
     * @return array<string,array<string,mixed>>
     */
    private static function withoutMarks(array $places): array
    {
        return array_map(static fn (array $place): array => array_diff_key($place, ['mark' => true]), $places);
    }

    /** One place of each kind with the block, the entry's draft and publication being two. */
    private function everywhere(string $region = 'footer'): string
    {
        $entry = $this->draft([self::card()]);
        $this->publisher()->publish($entry, 'en', self::USER);
        $region === 'footer' && $this->layout('pfrep', [self::card()]);
        $this->region($region, [self::card()]);
        $this->section(self::card());
        return $entry;
    }

    private function manySections(int $count): void
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = ['id' => sprintf('many%08d', $i), 'name' => 'Many', 'category' => 'Saved',
                'block' => json_encode(self::card())];
        }
        $this->connection()->table('saved_sections')->insertBatch($rows);
    }
}
