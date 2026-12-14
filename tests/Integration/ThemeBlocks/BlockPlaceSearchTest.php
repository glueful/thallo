<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocks;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Loss\BlockPlaceSearch;
use Thallo\Core\Content\Blocks\Loss\SearchRepository;
use Thallo\Core\Content\Blocks\Loss\SearchState;
use Thallo\Core\Content\Blocks\Sources\EntryVersionsSource;
use Thallo\Core\Content\Layouts\LayoutRepository;
use Thallo\Core\Content\Layouts\LayoutWriteLock;
use Thallo\Core\Content\Patterns\SavedSectionRepository;
use Thallo\Core\Content\Regions\RegionRepository;
use Thallo\Core\Content\Repositories\ScheduleRepository;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\CountingPdoStatement;

/** Every place that given block types are used in, found in steps, and what was read there. */
final class BlockPlaceSearchTest extends AppTestCase
{
    use LiveContentWriters;

    private const TABLES = 'entries, entry_drafts, entry_versions, entry_publications, entry_schedules, regions,'
        . ' layouts, saved_sections';

    protected function setUp(): void
    {
        parent::setUp();
        $this->replaceWorld();
        $types = $this->container()->get(BlockTypeRepository::class);
        $types->create(['slug' => 'lostcard', 'label' => 'Card', 'schema' => [
            ['name' => 'title', 'type' => 'string'],
        ]]);
        $types->create(['slug' => 'lostnest', 'label' => 'Nest', 'schema' => [
            ['name' => 'inner', 'type' => 'blocks'],
        ]]);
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
        [$place, $id, $locale, $version, $seen] = match ($source) {
            'entry_published' => (function () use ($draft): array {
                $entry = $draft();
                $this->publisher()->publish($entry, 'fr', self::USER);
                $this->repo()->discardDraft($entry, 'fr');
                $version = (string) $this->row('entry_publications', ['entry_uuid' => $entry])['version_uuid'];
                return ["entry_published:{$entry}:fr", $entry, 'fr', $version, true];
            })(),
            'entry_draft' => (static function () use ($draft): array {
                $entry = $draft();
                return ["entry_draft:{$entry}:fr", $entry, 'fr', '1', false];
            })(),
            'layout' => (function () use ($blocks): array {
                $this->layout('pfrep:topic', $blocks);
                return ['layout:entry:pfrep:topic', 'entry:pfrep:topic', null, '1', true];
            })(),
            'region' => (function () use ($blocks): array {
                $this->region('footer', $blocks);
                $version = (string) $this->row('regions', ['slug' => 'footer'])['lock_version'];
                return ['region:footer', 'footer', null, $version, true];
            })(),
            'saved_section' => (function () use ($blocks): array {
                $id = $this->section($blocks[0]);
                return ["saved_section:{$id}", $id, null, '0', false];
            })(),
        };

        $state = $this->search('missing', 'lostcard');

        self::assertTrue($state->complete);
        self::assertSame(100, $state->progress);
        self::assertSame([$place => [
            'source' => $source, 'id' => $id, 'locale' => $locale, 'version' => $version,
            'blocks' => ['lostcard'], 'seen' => $seen, 'scheduled_for' => null,
        ]], $state->places);
        self::assertSame($this->finder()->marks(), $state->marks);
        self::assertSame([], $this->search('missing')->places);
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

        $places = $this->search('lostcard')->places;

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
        $before = $this->finder()->marks();
        self::assertSame([], array_diff($places, array_keys($before)));

        $make();

        $after = $this->finder()->marks();
        self::assertEqualsCanonicalizing($places, self::changed($before, $after));
        self::assertArrayHasKey("entry_draft:{$bystander}:en", $after);
        // What a search remembers is what is there once it has read those again.
        $state = $this->finder()->reread(new SearchState(['lostcard'], $before, [], '', true, 100), $places);
        ksort($after);
        $marks = $state->marks;
        ksort($marks);
        self::assertSame($after, $marks);
    }

    public function testWhatDidNotChangeKeepsItsMark(): void
    {
        $entry = $this->everywhere();
        $before = $this->finder()->marks();
        self::assertCount(5, $before);

        $this->connection()->getPDO()->exec('VACUUM (FREEZE) ' . self::TABLES);
        self::assertSame($before, $this->finder()->marks());

        $this->connection()->getPDO()->exec('VACUUM FULL entry_drafts');
        self::assertSame($before, $this->finder()->marks());

        $other = $this->draft([self::card()]);
        $this->publisher()->publish($other, 'en', self::USER);
        self::assertSame([], array_diff_assoc($before, $this->finder()->marks()));
        self::assertArrayHasKey("entry_published:{$entry}:en", $before);
    }

    public function testStepsOfNoTimeStillEndAndFindTheSameAsOne(): void
    {
        $this->everywhere();
        $this->everywhere('header');
        // More than are read from the database at once.
        $this->manySections(60);
        $whole = $this->search('lostcard');
        self::assertCount(69, $whole->marks);
        self::assertCount(69, $whole->places);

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
                self::assertCount(count($before->marks) + 1, $state->marks);
                self::assertSame((int) min(99, floor(100 * count($state->marks) / 69)), $state->progress);
            }
        }
        self::assertEquals($whole, $state);
        self::assertSame(array_keys($whole->places), array_keys($state->places));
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
        self::assertSame(["entry_draft:{$read}:en"], array_keys($state->marks));

        $this->repo()->discardDraft($read, 'en');
        $this->repo()->softDelete($next);
        $this->publisher()->publish($last, 'en', self::USER);
        $this->connection()->table('saved_sections')->where('id', '=', $gone)->delete();
        $new = $this->draft([self::card()]);
        while (!$state->complete) {
            $state = $this->finder()->go($state, 0.0);
        }

        $changed = self::changed($state->marks, $this->finder()->marks());
        self::assertEqualsCanonicalizing(["entry_draft:{$read}:en", "entry_published:{$last}:en"], $changed);
        $again = $this->finder()->reread($state, [...$changed, 'region:footer', 'nothing', 'nor:this', 'layout:x']);
        self::assertTrue($again->complete);
        self::assertEqualsCanonicalizing(
            ["entry_draft:{$last}:en", "entry_draft:{$new}:en", "entry_published:{$last}:en"],
            array_keys($again->places),
        );
        self::assertEquals($this->search('lostcard')->places, $again->places);
        self::assertEquals($this->finder()->marks(), $again->marks);
        self::assertSame($state, $this->finder()->reread($state, []));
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

        self::assertSame([], $state->places);
        self::assertSame(["entry_published:{$entry}:en", "entry_draft:{$entry}:en"], array_keys($state->marks));
    }

    public function testWithoutAContentTypeThatHasBlocksTheRestIsStillSearched(): void
    {
        $this->connection()->table('content_types')->where('uuid', '=', $this->replaceType)
            ->update(['status' => 'deleted']);
        $this->region('footer', [self::card()]);

        $state = $this->finder()->go(SearchState::for(['lostcard']), 0.0);

        self::assertSame(['region:footer'], array_keys($state->places));
        self::assertSame($state->marks, $this->finder()->marks());
        self::assertTrue($this->finder()->go($state, 0.0)->complete);
    }

    public function testMarksReadNoContent(): void
    {
        $this->everywhere();
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        CountingPdoStatement::$sql = [];

        self::assertCount(5, $this->finder()->marks());

        $statements = CountingPdoStatement::$sql;
        self::assertCount(6, $statements, 'the content types, and one for each source');
        foreach ($statements as $sql) {
            // Whether a layout was removed is asked without reading what is in it.
            $sql = (string) preg_replace('/"?blocks"? IS NOT NULL/i', '', $sql);
            self::assertDoesNotMatchRegularExpression('/\b(fields|blocks|block|settings)\b/i', $sql);
            str_contains($sql, 'content_types') || self::assertStringNotContainsString('*', $sql);
        }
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

    /**
     * @param array<string,string> $before
     * @param array<string,string> $after
     * @return list<string>
     */
    private static function changed(array $before, array $after): array
    {
        return array_keys(array_diff_assoc($before, $after) + array_diff_assoc($after, $before));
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

    /** @param list<array<string,mixed>> $body */
    private function draft(array $body): string
    {
        [$entry] = $this->entry();
        $this->saveBody($entry, $body);
        return $entry;
    }

    /**
     * An entry whose English draft has no block, so that only the French one counts.
     *
     * @param list<array<string,mixed>> $body
     */
    private function inFrench(array $body): string
    {
        $entry = $this->draft([]);
        $this->repo()->createLocaleDraft($entry, 'fr', 1, self::USER);
        $this->repo()->saveDraft($entry, 'fr', ['title' => 'Page', 'body' => $body], 1, 0, self::USER);
        return $entry;
    }

    /** @param list<array<string,mixed>> $blocks */
    private function layout(string $target, array $blocks): void
    {
        $this->container()->get(LayoutWriteLock::class)->within('entry', $target, fn () => $this->container()
            ->get(LayoutRepository::class)->saveExpected('entry', $target, $blocks, [], 0, self::USER));
    }

    /** @param list<array<string,mixed>> $blocks */
    private function region(string $slug, array $blocks): void
    {
        $this->container()->get(RegionRepository::class)->save($slug, $blocks, [], self::USER);
    }

    /** @param array<string,mixed> $block */
    private function section(array $block): string
    {
        return $this->container()->get(SavedSectionRepository::class)
            ->create('Section', 'Saved', null, $block, null, self::USER);
    }

    private function age(string $search, int $seconds): void
    {
        $this->connection()->table('block_searches')->where('uuid', '=', $search)
            ->update(['created_at' => gmdate('Y-m-d H:i:s', time() - $seconds)]);
    }

    /**
     * @param array<string,string> $where
     * @return array<string,mixed>|null
     */
    private function row(string $table, array $where): ?array
    {
        return $this->connection()->table($table)->where($where)->first();
    }

    /** @return array<string,mixed> */
    private static function card(string $title = 'Hi'): array
    {
        return ['id' => 'card00000001', 'type' => 'lostcard', 'data' => ['title' => $title], 'settings' => []];
    }

    /** @return array<string,mixed> */
    private static function nested(): array
    {
        $in = static fn (string $id, array $block): array
            => ['id' => $id, 'type' => 'lostnest', 'data' => ['inner' => [$block]], 'settings' => []];
        return $in('nest00000001', $in('nest00000002', self::card()));
    }
}
