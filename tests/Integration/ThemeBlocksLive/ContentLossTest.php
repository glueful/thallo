<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Glueful\Application;
use Glueful\Cache\CacheStore;
use Glueful\Database\Exceptions\DeadlockException;
use Glueful\Helpers\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Contracts\Content\LiveContentBusy;
use Thallo\Contracts\Content\LiveContentLock;
use Thallo\Contracts\Themes\ContentLoss;
use Thallo\Contracts\Themes\ContentLossSearch;
use Thallo\Contracts\Themes\ContentWouldDisappear;
use Thallo\Contracts\Themes\ThemeBlockLoss;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Loss\BlockPlaceSearch;
use Thallo\Core\Content\Blocks\Loss\DbContentLossSearch;
use Thallo\Core\Content\Blocks\Loss\LossWorkspaces;
use Thallo\Core\Content\Blocks\Loss\SearchRepository;
use Thallo\Core\Content\Enums\ScheduleAction;
use Thallo\Core\Content\Http\Controllers\ContentLossController;
use Thallo\Core\Content\Repositories\RouteRepository;
use Thallo\Core\Content\Repositories\ScheduleRepository;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\CountingPdoStatement;
use Thallo\Core\Tests\Support\Rbac\SignsInWithApiKeys;

/** A theme that would hide what visitors see is not stored until its owner has confirmed the whole list. */
final class ContentLossTest extends AppTestCase
{
    use ChangesOfTheme;
    use SignsInWithApiKeys;

    private const CONTENT = ['entries', 'entry_drafts', 'entry_versions', 'entry_publications', 'entry_schedules',
        'regions', 'layouts', 'saved_sections'];
    private const UNSAFE = 'Nothing was changed. To change a theme safely, Thallo needs a second connection to the '
        . 'database for a moment, and the database did not give it one. Try again. If this happens every time, ask '
        . 'your host to let the site have at least two database connections open at once.';

    /** @var array<string,mixed> the container's own definitions of what a test replaced */
    private array $replaced = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->themesToChoose();
        $this->speak(['en', 'fr']);
    }

    protected function tearDown(): void
    {
        $this->container()->load($this->replaced);
        $this->signEveryoneOut();
        $this->removeThemes();
        $this->speak([]);
        CountingPdoStatement::$sql = null;
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        $this->container()->get(SettingsStore::class)->clearCache();
        parent::tearDown();
    }

    /** @return array<string,array{string}> */
    public static function places(): array
    {
        $places = ['a published page', 'a layout', 'the header', 'the footer', 'a scheduled draft'];
        return array_combine($places, array_map(static fn (string $place): array => [$place], $places));
    }

    /** Nested, and in the second language where a place has languages. */
    #[DataProvider('places')]
    public function testEachPlaceAloneAsks(string $place): void
    {
        $blocks = [self::nested()];
        $expected = match ($place) {
            'a published page' => (function () use ($blocks): array {
                $entry = $this->inFrench($blocks);
                $this->publisher()->publish($entry, 'fr', self::USER);
                $this->repo()->discardDraft($entry, 'fr');
                return ['entry_published', $entry, 'fr', null];
            })(),
            'a layout' => (function () use ($blocks): array {
                $this->layout('pfrep', $blocks);
                return ['layout', 'entry:pfrep', null, null];
            })(),
            'the header' => (function () use ($blocks): array {
                $this->region('header', $blocks);
                return ['region', 'header', null, null];
            })(),
            'the footer' => (function () use ($blocks): array {
                $this->region('footer', $blocks);
                return ['region', 'footer', null, null];
            })(),
            'a scheduled draft' => (function () use ($blocks): array {
                $entry = $this->inFrench($blocks);
                $this->container()->get(ScheduleRepository::class)
                    ->schedule($entry, 'fr', ScheduleAction::Publish, '2030-01-01T09:30:00Z', self::USER);
                return ['entry_draft', $entry, 'fr', '2030-01-01T09:30:00Z'];
            })(),
        };
        $before = $this->stored();

        $loss = self::loss($this->save(['theme' => $this->hides]));

        self::assertSame([true, 100, true], [$loss['complete'], $loss['progress'], $loss['asks']]);
        self::assertSame(['lostcard' => 'Card'], $loss['blocks']);
        self::assertSame(['seen' => 1, 'drafts' => 0, 'saved_sections' => 0], $loss['totals']);
        self::assertCount(1, $loss['rows']);
        $row = $loss['rows'][0];
        self::assertSame(
            [...$expected, ['Card'], true],
            [$row['source'], $row['id'], $row['locale'], $row['scheduled_for'], $row['blocks'], $row['seen']],
        );
        self::assertSame($before, $this->stored());

        self::assertSame(200, $this->confirm($loss)->getStatusCode());
        self::assertSame($this->hides, $this->stored()['theme']);
    }

    /** An open page of an older version has no list to show: the message has to say what to do. */
    public function testTheMessageHelpsAPageThatDoesNotShowTheList(): void
    {
        $this->region('footer', [self::card()]);
        $said = static fn (Response $answer): string => json_decode((string) $answer->getContent(), true)['message'];

        self::assertSame(
            'This theme does not show some of the blocks on your site. Nothing was saved yet. Reload this page if '
                . 'you do not see the list of them.',
            $said($this->save(['theme' => $this->hides])),
        );
        self::assertStringNotContainsString('Reload', $said($this->save(
            ['theme' => $this->hides],
            $this->settingsApi(['contentLoss' => $this->slow()]),
        )), 'there is no list yet');
    }

    /** It could be deleted while a layout, the footer or a saved section held it, and the site still draws it. */
    public function testABlockWhoseTypeWasDeletedIsAskedAbout(): void
    {
        $this->region('footer', [self::nested()]);
        $delete = fn (string $type) => $this->connection()->table('block_types')->where('slug', '=', $type)->delete();
        $delete('lostcard');

        $loss = self::loss($this->save(['theme' => $this->hides]));
        self::assertSame([['lostcard' => 'lostcard'], 1], [$loss['blocks'], $loss['totals']['seen']]);
        self::assertSame(['lostcard'], $loss['rows'][0]['blocks']);

        // Not even the type of the block it is in is known.
        $delete('lostnest');
        self::assertSame(1, self::loss($this->save(['theme' => $this->hides]))['totals']['seen']);
        $this->region('footer', []);
        self::assertSame(200, $this->save(['theme' => $this->hides])->getStatusCode(), 'no content has it');
    }

    /** The new code is there, and the table is not yet. */
    public function testBeforeTheMigrationsTheAnswerSaysToFinishTheUpdate(): void
    {
        $ada = $this->signIn('loss-update', ['content.manage', 'content.view']);
        $this->region('footer', [self::card()]);
        $sql = $this->connection()->getPDO();
        $sql->exec('ALTER TABLE block_searches RENAME TO block_searches_later');
        try {
            $answers = [
                $this->save(['theme' => $this->hides]),
                $this->save(['theme' => $this->hides, 'hide_blocks' => 'another00000']),
                $this->send($ada, 'GET', '/content-loss/another00000'),
                $this->send($ada, 'POST', '/content-loss/another00000/continue'),
            ];
            $free = $this->save(['theme' => $this->draws, 'site_name' => 'Nothing is hidden']);
        } finally {
            $sql->exec('ALTER TABLE block_searches_later RENAME TO block_searches');
        }
        foreach ($answers as $answer) {
            self::assertSame(409, $answer->getStatusCode(), (string) $answer->getContent());
            self::assertStringStartsWith(
                'Finish the update first: run the migrations. The command is "php glueful migrate:run"',
                json_decode((string) $answer->getContent(), true)['message'],
            );
        }
        self::assertSame(200, $free->getStatusCode());
        self::assertSame($this->draws, $this->stored()['theme']);
    }

    /** PHP would end in the middle of it, and the owner get an error that says nothing. */
    public function testAListThatIsTooLongForPhpIsRefusedInWords(): void
    {
        $this->region('footer', [self::card()]);
        $small = new DbContentLossSearch(
            $this->connection(),
            $this->container()->get(BlockPlaceSearch::class),
            $this->container()->get(SearchRepository::class),
            $this->container()->get(LossWorkspaces::class),
            1, // Below any allocation, even if the search frees cached rows.
        );

        $answer = $this->save(['theme' => $this->hides], $this->settingsApi(['contentLoss' => $small]));

        self::assertSame(409, $answer->getStatusCode());
        $message = json_decode((string) $answer->getContent(), true)['message'];
        self::assertStringContainsString("Ask your host to raise PHP's memory_limit.", $message);
        self::assertStringContainsString('php -d memory_limit=-1 glueful render:theme:replace', $message);
        self::assertSame($this->draws, $this->stored()['theme']);
    }

    public function testADraftOrASavedSectionIsListedAndNotAskedAbout(): void
    {
        $seen = $this->publishedWith([self::card()]);
        $this->repo()->discardDraft($seen, 'en');
        $draft = $this->draft([self::card()]);
        $section = $this->section(self::card());

        $loss = self::loss($this->save(['theme' => $this->hides]));
        self::assertSame(['seen' => 1, 'drafts' => 1, 'saved_sections' => 1], $loss['totals']);
        self::assertSame(
            [['entry_published', $seen, true], ['entry_draft', $draft, false], ['saved_section', $section, false]],
            array_map(static fn (array $row): array => [$row['source'], $row['id'], $row['seen']], $loss['rows']),
        );

        $this->publisher()->unpublish($seen, 'en');
        self::assertSame(200, $this->save(['theme' => $this->hides])->getStatusCode(), 'nobody sees the rest');
        self::assertSame($this->hides, $this->stored()['theme']);
    }

    public function testARefusedSaveStoresNothingAtAll(): void
    {
        $this->region('footer', [self::card()]);
        $everything = fn (): array => [
            'theme' => $this->hides, 'site_name' => 'New name', 'site_logo' => 'logo00000001',
            'theme_accent' => 'violet', 'default_locale' => 'fr',
            'theme_brand_colors' => $this->brandList([[null, 'Gold', '#8a6a2a']]),
        ];
        $before = [$this->stored(), $this->languages()];

        $loss = self::loss($this->save($everything()));
        self::assertSame($before, [$this->stored(), $this->languages()]);

        // And refused in the middle, when the colour and the language are written already.
        $this->region('header', [self::card()]);
        $now = self::loss($this->save($everything() + ['hide_blocks' => $loss['search']]));
        self::assertSame($before, [$this->stored(), $this->languages()]);
        self::assertSame(2, $now['totals']['seen']);

        self::assertSame(200, $this->save($everything() + ['hide_blocks' => $now['search']])->getStatusCode());
        $stored = $this->stored();
        self::assertSame(
            [$this->hides, 'New name', 'logo00000001', 'violet'],
            [$stored['theme'], $stored['site_name'], $stored['site_logo'], $stored['theme_accent']],
        );
        self::assertStringContainsString('#8a6a2a', $stored['theme_brand_colors']);
        self::assertSame('fr', $this->languages());
    }

    /** @return array<string,array{string}> */
    public static function moments(): array
    {
        return ['before the transaction' => ['before'], 'inside it' => ['inside']];
    }

    #[DataProvider('moments')]
    public function testTheWholeWayOverHttp(string $refusedAt): void
    {
        $owner = $this->signIn('loss-owner', ['content.manage', 'content.view']);
        $this->region('footer', [self::card()]);
        $this->publishedWith([self::card()], 'About us');
        $settings = [
            'theme' => $this->hides, 'site_logo' => 'logo00000001', 'default_locale' => 'fr',
            'theme_brand_colors' => $this->brandList([[null, 'Gold', '#8a6a2a']]),
        ];
        $before = [$this->stored(), $this->languages()];
        $confirmed = null;
        $meanwhile = 0;
        if ($refusedAt === 'inside') {
            $list = self::loss($this->send($owner, 'PUT', '/settings/general', $settings));
            self::assertTrue($list['complete']);
            $confirmed = $list['search'];
        }
        $this->slowly(function (string $step) use ($refusedAt, &$meanwhile): void {
            if ($step === 'found' && $refusedAt === 'inside' && $meanwhile++ === 0) {
                // All that the search remembers is stale now, so it has to look through everything again.
                $this->connection()->table('block_types')->where(['slug' => 'lostnest'])
                    ->update(['schema' => json_encode([['name' => 'within', 'type' => 'blocks']])]);
            }
        });

        $loss = self::loss($this->send($owner, 'PUT', '/settings/general', $settings + ['hide_blocks' => $confirmed]));
        self::assertSame($refusedAt === 'inside' ? 1 : 0, $meanwhile);
        self::assertNotSame($confirmed, $loss['search']);
        self::assertFalse($loss['complete']);
        self::assertSame($before, [$this->stored(), $this->languages()]);

        $steps = 0;
        while (!$loss['complete']) {
            self::assertLessThan(20, $steps++);
            $answer = $this->send($owner, 'POST', "/content-loss/{$loss['search']}/continue");
            self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
            $next = json_decode((string) $answer->getContent(), true)['data']['loss'];
            self::assertSame($loss['search'], $next['search']);
            self::assertGreaterThanOrEqual($loss['progress'], $next['progress']);
            $loss = $next;
        }
        self::assertGreaterThan(2, $steps);
        self::assertSame(2, $loss['totals']['seen']);
        self::assertTrue($loss['asks']);
        $titles = array_column($loss['rows'], 'title');
        self::assertContains('About us', $titles);

        $settings['hide_blocks'] = $loss['search'];
        $saved = $this->send($owner, 'PUT', '/settings/general', $settings);
        self::assertSame(200, $saved->getStatusCode(), (string) $saved->getContent());
        $stored = $this->stored();
        self::assertSame([$this->hides, 'logo00000001'], [$stored['theme'], $stored['site_logo']]);
        self::assertStringContainsString('#8a6a2a', $stored['theme_brand_colors']);
        self::assertSame('fr', $this->languages());
    }

    public function testAnImportThatAddsTheBlockUnderTheSameVersionAsksAgain(): void
    {
        $this->region('footer', [self::card()]);
        $entry = $this->publishedWith([]);
        $version = $this->publishedVersionUuid($entry);
        $loss = self::loss($this->save(['theme' => $this->hides]));
        self::assertSame(1, $loss['totals']['seen']);

        $this->import('entry_version', [
            'uuid' => $version, 'entry_uuid' => $entry, 'locale' => 'en',
            'fields' => ['title' => 'Imported', 'body' => [self::card()]],
        ]);
        self::assertSame($version, $this->publishedVersionUuid($entry));

        $now = self::loss($this->confirm($loss));
        self::assertNotSame($loss['search'], $now['search']);
        self::assertSame([$entry, 'footer'], array_column($now['rows'], 'id'));
        self::assertSame($this->draws, $this->stored()['theme']);
        self::assertSame(200, $this->confirm($now)->getStatusCode());
    }

    public function testADraftScheduledAfterTheListAsksAgain(): void
    {
        $this->region('footer', [self::card()]);
        $draft = $this->draft([self::card()]);
        $loss = self::loss($this->save(['theme' => $this->hides]));
        self::assertSame(['seen' => 1, 'drafts' => 1, 'saved_sections' => 0], $loss['totals']);

        $this->schedule($draft);

        $now = self::loss($this->confirm($loss));
        self::assertSame(['seen' => 2, 'drafts' => 0, 'saved_sections' => 0], $now['totals']);
        self::assertSame(200, $this->confirm($now)->getStatusCode());
    }

    /** What nobody sees may come and go: it was never asked about. */
    public function testWhatVisitorsDoNotSeeMayChangeMeanwhile(): void
    {
        $this->region('footer', [self::card()]);
        $loss = self::loss($this->save(['theme' => $this->hides]));
        $this->draft([self::card()]);
        $this->section(self::card());
        $this->publishedWith([], 'Without the block');

        self::assertSame(200, $this->confirm($loss)->getStatusCode());
    }

    public function testTheAnswerToAnotherThemeOrUserOrAnHourOldDoesNotCount(): void
    {
        $this->region('footer', [self::card()]);
        $other = $this->theme(self::NEST);
        $loss = self::loss($this->save(['theme' => $this->hides]));
        $isNew = function (Response $answer) use ($loss): void {
            $now = self::loss($answer);
            self::assertNotSame($loss['search'], $now['search']);
            self::assertSame($this->draws, $this->stored()['theme']);
        };

        $isNew($this->save(['theme' => $other, 'hide_blocks' => $loss['search']]));
        $isNew($this->save(['theme' => $this->hides, 'hide_blocks' => $loss['search']], user: 'user00000002'));
        $isNew($this->save(['theme' => $this->hides, 'hide_blocks' => 'nothing00000']));
        $this->age($loss['search'], 3601);
        $isNew($this->confirm($loss));

        // Under the lock the server compares them again, whatever the caller did.
        $lost = ['' => ['lostcard']];
        $searches = $this->searches();
        $id = $searches->start(self::USER, 'a theme', $lost)->search;
        $searches->assertConfirmed($id, true, self::USER, 'a theme', $lost);
        foreach (
            [
                [$id, true, 'user00000002', 'a theme', $lost],
                [$id, true, self::USER, 'another theme', $lost],
                [$id, true, self::USER, 'a theme', ['' => ['lostcard', 'lostnest']]],
                [$id, false, self::USER, 'a theme', $lost],
            ] as $wrong
        ) {
            try {
                $searches->assertConfirmed(...$wrong);
                self::fail((string) json_encode($wrong));
            } catch (ContentWouldDisappear $e) {
                self::assertSame([$wrong[2], $wrong[3]], [$e->user, $e->about]);
            }
        }
    }

    /** A block that keeps its inner blocks elsewhere makes other content count, though nothing was written to it. */
    public function testAChangedBlockTypeMakesTheSearchStartAgain(): void
    {
        $this->region('footer', [self::nested()]);
        $loss = self::loss($this->save(['theme' => $this->hides]));
        $this->connection()->table('block_types')->where(['slug' => 'lostnest'])
            ->update(['label' => 'Another name']);
        self::assertSame(
            $loss['search'],
            $this->searches()->resume($loss['search'], self::USER)?->search,
            'a label changes nothing',
        );
        $this->connection()->table('block_types')->where(['slug' => 'lostnest'])
            ->update(['schema' => json_encode([['name' => 'other', 'type' => 'blocks']])]);

        $again = $this->searches()->resume($loss['search'], self::USER);
        self::assertNotSame($loss['search'], $again?->search);
        self::assertTrue($again->complete);
        self::assertFalse($again->asks, 'nothing is found in the field that went');
        self::assertTrue($this->searches()->find($loss['search'], self::USER)?->asks, 'the list shown stays as it was');
        self::assertSame(200, $this->confirm($loss)->getStatusCode(), 'and there is nothing left to ask');
    }

    public function testAnIncompleteSearchIsNoConfirmation(): void
    {
        $this->region('footer', [self::card()]);
        $this->publishedWith([self::card()]);
        $slow = $this->settingsApi(['contentLoss' => $this->slow()]);
        $loss = self::loss($this->save(['theme' => $this->hides], $slow));
        self::assertFalse($loss['complete']);
        self::assertLessThan(100, $loss['progress']);

        // Finished while the save waits, it has a list that nobody has seen yet.
        $now = self::loss($this->confirm($loss));
        self::assertTrue($now['complete']);
        self::assertSame($this->draws, $this->stored()['theme']);
        self::assertSame(200, $this->confirm($now)->getStatusCode());

        $searches = $this->slow();
        $id = $searches->start(self::USER, 'a theme', ['' => ['lostcard']])->search;
        $this->expectException(ContentWouldDisappear::class);
        $searches->assertConfirmed($id, true, self::USER, 'a theme', ['' => ['lostcard']]);
    }

    public function testOneMorePageBeyondTheFirstFiftyAsksAgain(): void
    {
        for ($i = 0; $i < 52; $i++) {
            $this->publishedWith([self::card()], "Page {$i}");
        }
        $loss = self::loss($this->save(['theme' => $this->hides]));
        self::assertSame(52, $loss['totals']['seen']);
        self::assertCount(50, $loss['rows']);
        $rest = $this->searches()->find($loss['search'], self::USER, 50, 50);
        self::assertCount(50, $rest->rows);
        $all = [...array_column($loss['rows'], 'source'), ...array_column($rest->rows, 'source')];
        self::assertSame([...array_fill(0, 52, 'entry_published'), ...array_fill(0, 48, 'entry_draft')], $all);

        $this->publishedWith([self::card()], 'One more');
        $now = self::loss($this->confirm($loss));
        self::assertSame(53, $now['totals']['seen']);
        self::assertSame($this->draws, $this->stored()['theme']);

        // The order is the same however it was searched, so that the next fifty follow the first.
        $again = $this->searches()->start(self::USER, 'again', ['' => ['lostcard']]);
        self::assertSame(array_column($now['rows'], 'id'), array_column($again->rows, 'id'));
    }

    /** Under the lock everybody who publishes waits, so a long look is made before the next one. */
    public function testMoreThanTwoHundredChangesAreNotReadUnderTheLock(): void
    {
        $this->region('footer', [self::card()]);
        $searches = $this->searches();
        $lost = ['' => ['lostcard']];
        $id = $searches->start(self::USER, 'a theme', $lost)->search;
        $add = function (int $from, int $count): void {
            $rows = [];
            for ($i = $from; $i < $from + $count; $i++) {
                $rows[] = ['id' => sprintf('many%08d', $i), 'name' => 'Many', 'category' => 'Saved',
                    'block' => json_encode(self::card())];
            }
            $this->connection()->table('saved_sections')->insertBatch($rows);
        };
        $add(0, 200);
        $searches->assertConfirmed($id, true, self::USER, 'a theme', $lost);
        $add(200, 1);
        $this->watch();
        try {
            $searches->assertConfirmed($id, true, self::USER, 'a theme', $lost);
            self::fail('it read more than two hundred');
        } catch (ContentWouldDisappear $e) {
            self::assertSame([], $this->readsOfContent());
            self::assertSame(202, $searches->keep($e)->totals['saved_sections'] + 1);
        }
    }

    public function testThereAndBackGivesTheSameBytesAndTouchesNoContentRow(): void
    {
        $entry = $this->publishedWith([self::card('Read me')], 'About us');
        $this->container()->get(RouteRepository::class)->assign($entry, $this->replaceType, 'en', 'about-us');
        $this->region('footer', [self::nested()]);
        $this->section(self::card());
        $this->schedule($this->draft([self::card()]));
        $rows = $this->rows();
        $bytes = fn (): string => $this->page($entry);
        $first = $bytes();
        self::assertStringContainsString('card', $first);

        self::assertSame(200, $this->confirm(self::loss($this->save(['theme' => $this->hides])))->getStatusCode());
        self::assertNotSame($first, $bytes());
        self::assertSame(200, $this->save(['theme' => $this->draws])->getStatusCode(), 'nothing is lost that way');

        self::assertSame($first, $bytes());
        self::assertSame($rows, $this->rows());
    }

    public function testNothingLostReadsNoContent(): void
    {
        $this->region('footer', [self::card()]);
        $this->publishedWith([self::card()]);
        $other = $this->theme(['templates/blocks/lostcard.twig' => 'another card'] + self::NEST);
        $this->save(['theme' => $other]);
        $this->save(['theme' => $this->draws]); // both are compiled and known now

        $counted = function (string $theme, array $without = []): array {
            $api = $this->settingsApi(array_fill_keys($without, null));
            $this->watch();
            self::assertSame(200, $this->save(['theme' => $theme, 'site_name' => 'Name'], $api)->getStatusCode());
            return $this->watched();
        };
        $before = $counted($other, ['blockLoss', 'contentLoss', 'liveContent']);
        $counted($this->draws);
        $after = $counted($other);

        self::assertSame([], $this->readsOfContent($after));
        $new = $after;
        foreach ($before as $sql) {
            $at = array_search($sql, $new, true);
            $at === false || array_splice($new, (int) $at, 1);
        }
        $lock = preg_grep('/pg_advisory_xact_lock_shared|pg_locks/', $new);
        self::assertCount(1, preg_grep('/pg_advisory_xact_lock_shared/', $new));
        // What is left is the comparison of the block templates: the choices, the block types, which have an edit.
        foreach (array_diff($new, $lock) as $sql) {
            self::assertMatchesRegularExpression(
                '/\b(thallo_system_flags|settings|block_types|render_templates)\b/',
                $sql,
            );
        }

        // Without a choice of another theme, nothing at all is different.
        $same = fn (array $without): int => count($counted($other, $without));
        self::assertSame($same(['blockLoss', 'contentLoss', 'liveContent']), $same([]));
        self::assertSame(0, $this->connection()->table('block_searches')->count());
    }

    public function testWithoutALockAnOrdinaryThemeIsStillSaved(): void
    {
        $this->region('footer', [self::card()]);
        $other = $this->theme(['templates/blocks/lostcard.twig' => 'another card'] + self::NEST);
        $api = $this->settingsApi(['themeLock' => $this->noLock()]);
        $this->watch();

        self::assertSame(200, $this->save(['theme' => $other], $api)->getStatusCode());

        self::assertSame($other, $this->stored()['theme']);
        self::assertCount(1, preg_grep('/pg_advisory_xact_lock_shared/', $this->watched()));
    }

    public function testWithoutALockALossIsRefused(): void
    {
        $this->region('footer', [self::card()]);
        $confirmed = self::loss($this->save(['theme' => $this->hides]))['search'];
        $api = $this->settingsApi(['themeLock' => $this->noLock()]);
        $before = $this->stored();

        foreach ([null, $confirmed] as $tick) {
            $answer = $this->save(
                ['theme' => $this->hides, 'site_name' => 'New name', 'hide_blocks' => $tick],
                $api,
            );
            self::assertSame(409, $answer->getStatusCode());
            self::assertSame(self::UNSAFE, json_decode((string) $answer->getContent(), true)['message']);
            self::assertSame($before, $this->stored());
        }
        self::assertSame(200, $this->save(['site_name' => 'New name'], $api)->getStatusCode());
    }

    /** A theme can have templates for blocks that no content has, and was chosen on such a host before. */
    public function testWithoutALockABlockThatNoContentHasRefusesNothing(): void
    {
        $api = $this->settingsApi(['themeLock' => $this->noLock()]);
        $section = $this->section(self::card());

        self::assertSame(200, $this->save(['theme' => $this->hides], $api)->getStatusCode(), $section);

        self::assertSame($this->hides, $this->stored()['theme']);
    }

    public function testWhileSomebodyPublishesItIsBusyAndSavesNothing(): void
    {
        $this->region('footer', [self::card()]);
        $loss = self::loss($this->save(['theme' => $this->hides]));
        $api = $this->settingsApi(['liveContent' => new class implements LiveContentLock {
            public function whileWriting(callable $write): mixed
            {
                return $write();
            }

            public function whileNobodyWrites(callable $work): mixed
            {
                throw new LiveContentBusy();
            }

            public function changeFilesWhileNobodyWrites(
                callable $check,
                callable $change,
                ?callable $wasLost = null,
            ): mixed {
                throw new \LogicException();
            }
        }]);
        $before = $this->stored();

        $answer = $this->save(
            ['theme' => $this->hides, 'site_name' => 'New name', 'hide_blocks' => $loss['search'],
                'theme_brand_colors' => $this->brandList([[null, 'Gold', '#8a6a2a']])],
            $api,
        );

        self::assertSame(409, $answer->getStatusCode());
        self::assertSame(
            'Content is being published just now. Nothing was saved; try again.',
            json_decode((string) $answer->getContent(), true)['message'],
        );
        self::assertSame($before, $this->stored());
    }

    /** Waiting for whoever publishes takes seconds, and a brand colour's writers would wait all that time. */
    public function testThePaletteRowIsTakenOnlyWhereThisSaveNeedsIt(): void
    {
        $this->region('footer', [self::card()]);
        $loss = self::loss($this->save(['theme' => $this->hides]));
        $this->watch();
        self::assertSame(200, $this->confirm($loss)->getStatusCode());
        $sql = $this->watched();
        self::assertSame([], array_values(preg_grep('/UPDATE\s+"?palette_state/i', $sql)));

        $this->choose($this->draws);
        $loss = self::loss($this->save(['theme' => $this->hides]));
        $brand = $this->brandList([[null, 'Gold', '#8a6a2a']]);
        $this->watch();
        self::assertSame(200, $this->confirm($loss, ['theme_brand_colors' => $brand])->getStatusCode());
        $sql = $this->watched();
        $palette = array_key_first(preg_grep('/UPDATE\s+"?palette_state/i', $sql));
        $live = array_key_first(preg_grep('/pg_try_advisory_xact_lock/', $sql, 0));
        self::assertNotNull($palette);
        // The lock on theme changes has a connection of its own, so this is the one on live content.
        self::assertLessThan($live, $palette);
    }

    public function testTitlesNeedContentView(): void
    {
        $entry = $this->publishedWith([self::card()], 'Very secret');
        $this->region('footer', [self::card()]);
        $this->layout('pfrep', [self::card()]);
        $section = $this->section(self::card());
        $scheduled = $this->inFrench([self::card()]);
        $this->container()->get(ScheduleRepository::class)
            ->schedule($scheduled, 'fr', ScheduleAction::Publish, '2030-01-01T09:30:00Z', self::USER);
        $owner = $this->signIn('loss-viewer', ['content.manage', 'content.view']);
        $blind = $this->signIn('loss-blind', ['content.manage']);
        $this->connection()->table('entry_routes')->where('id', '>', 0)->delete();

        $hidden = $this->send($blind, 'PUT', '/settings/general', ['theme' => $this->hides]);
        $loss = self::loss($hidden);
        $answers = [
            $hidden,
            $this->send($blind, 'POST', "/content-loss/{$loss['search']}/continue"),
            $this->send($blind, 'GET', "/content-loss/{$loss['search']}"),
            $this->send($blind, 'GET', "/content-loss/{$loss['search']}?offset=4&limit=1"),
        ];
        foreach ($answers as $answer) {
            $said = str_replace('\/', '/', (string) $answer->getContent());
            $words = ['secret', 'Section', 'Footer', 'footer', 'Page', '/content/', '/layouts/', '/regions', 'pfrep',
                '"en"', '"fr"', '2030-01-01', 'source', 'locale', 'scheduled_for', $entry, $scheduled, $section];
            foreach ($words as $word) {
                self::assertStringNotContainsString($word, $said);
            }
            self::assertStringContainsString('"rows":[]', $said);
            self::assertStringContainsString('"rows_hidden":6', $said);
            self::assertStringContainsString('"blocks":{"lostcard":"Card"}', $said);
        }
        self::assertSame(['seen' => 4, 'drafts' => 1, 'saved_sections' => 1], $loss['totals']);

        $seen = self::loss($this->send($owner, 'PUT', '/settings/general', ['theme' => $this->hides]));
        self::assertSame(0, $seen['rows_hidden']);
        self::assertSame([
            ['Very secret', "/content/pfrep/{$entry}?locale=en"],
            [$seen['rows'][1]['title'], '/layouts/entry/pfrep'],
            ['Footer', '/regions'],
            ['Page', "/content/pfrep/{$scheduled}?locale=fr"],
            ['Very secret', "/content/pfrep/{$entry}?locale=en"],
            ['Section', null],
        ], array_map(static fn (array $row): array => [$row['title'], $row['link']], $seen['rows']));
        self::assertNotNull($seen['rows'][1]['title']);
        $stored = (string) json_encode($this->row('block_searches', ['uuid' => $seen['search']]));
        self::assertStringNotContainsString('secret', $stored);
    }

    public function testTheRoutesAreForWhoeverStartedTheSearch(): void
    {
        $this->publishedWith([self::card()]);
        $this->region('footer', [self::card()]);
        $owner = $this->signIn('loss-owner', ['content.manage', 'content.view']);
        $other = $this->signIn('loss-other', ['content.manage']);
        $themes = $this->signIn('loss-themes', ['templates.manage']);
        $author = $this->signIn('loss-author', ['content.view', 'content.edit']);
        $loss = self::loss($this->send($owner, 'PUT', '/settings/general', ['theme' => $this->hides]));
        $of = fn (array $who, string $search): array => [
            $this->send($who, 'GET', "/content-loss/{$search}"),
            $this->send($who, 'POST', "/content-loss/{$search}/continue"),
        ];

        $page = $this->send($owner, 'GET', "/content-loss/{$loss['search']}?offset=1&limit=1");
        $read = json_decode((string) $page->getContent(), true)['data']['loss'];
        self::assertSame([$loss['rows'][1]], $read['rows']);
        self::assertSame($loss['totals'], $read['totals']);
        foreach (['offset=-4&limit=0', 'offset=x&limit=99999', 'offset=999'] as $odd) {
            $answer = $this->send($owner, 'GET', "/content-loss/{$loss['search']}?{$odd}");
            self::assertSame(200, $answer->getStatusCode(), $odd);
        }

        $notFound = null;
        $this->age($loss['search'], 10);
        $refused = [...$of($other, $loss['search']), ...$of($owner, 'nothing00000'), ...$of($themes, $loss['search'])];
        $this->age($loss['search'], 3601);
        foreach ([...$refused, ...$of($owner, $loss['search'])] as $answer) {
            self::assertSame(404, $answer->getStatusCode());
            $body = json_decode((string) $answer->getContent(), true);
            unset($body['error']['timestamp'], $body['error']['request_id']);
            $notFound ??= $body;
            self::assertSame($notFound, $body);
        }
        foreach ($of($author, $loss['search']) as $answer) {
            self::assertSame(403, $answer->getStatusCode());
        }
    }

    public function testWhatARefusalFoundIsStoredOnlyAfterItsTransaction(): void
    {
        $this->region('footer', [self::card()]);
        $searches = $this->searches();
        $lost = ['' => ['lostcard']];
        $id = $searches->start(self::USER, 'a theme', $lost)->search;
        $this->region('header', [self::card()]);
        $refusal = null;
        $this->watch();
        try {
            $searches->assertConfirmed($id, true, self::USER, 'a theme', $lost);
        } catch (ContentWouldDisappear $refusal) {
        }
        self::assertSame([], array_values(preg_grep('/^\s*(INSERT|UPDATE|DELETE)/i', $this->watched())));
        self::assertNotNull($refusal);
        $kept = $searches->keep($refusal);
        self::assertTrue($kept->complete);
        self::assertSame(2, $kept->totals['seen']);
        $searches->assertConfirmed($kept->search, true, self::USER, 'a theme', $lost);

        $this->expectException(\LogicException::class);
        $this->connection()->transaction(static fn (): ContentLoss => $searches->keep($refusal));
    }

    /** Two windows go on with one search: the slower one must not put back what it read before. */
    public function testASlowerStepDoesNotUndoAFasterOne(): void
    {
        $this->region('footer', [self::card()]);
        $this->region('header', [self::card()]);
        $id = $this->slow()->start(self::USER, 'a theme', ['' => ['lostcard']])->search;
        $searches = $this->container()->get(SearchRepository::class);
        $read = $searches->find($id, self::USER);

        self::assertTrue($this->searches()->resume($id, self::USER)?->complete);
        self::assertFalse($searches->save($id, self::USER, $read['states'], $read['revision']));
        self::assertTrue($this->searches()->find($id, self::USER)?->complete);
    }

    /** @return array<string,array{bool}> */
    public static function locks(): array
    {
        return ['with the lock on theme changes' => [true], 'on a host without it' => [false]];
    }

    /** What is lost is worked out before the transaction too, and then nothing was. */
    #[DataProvider('locks')]
    public function testABlockThatComesBetweenIsFoundAsTheThemeIsStored(bool $isLocked): void
    {
        $from = $this->theme(['templates/blocks/lostcard.twig' => 'card', 'templates/blocks/latecard.twig' => 'late']
            + self::NEST);
        $this->choose($from);
        $before = [$this->stored(), $this->languages()];
        $steps = [];
        $api = $this->settingsApi([
            'step' => function (string $step) use (&$steps): void {
                $steps[] = $step;
                if ($steps === ['found']) {
                    $this->container()->get(BlockTypeRepository::class)->create(['slug' => 'latecard',
                        'label' => 'Late', 'schema' => [['name' => 'title', 'type' => 'string']]]);
                    $this->publishedWith([['type' => 'latecard'] + self::card()]);
                }
            },
        ] + ($isLocked ? [] : ['themeLock' => $this->noLock()]));
        $settings = [
            'theme' => $this->draws, 'site_name' => 'New name', 'default_locale' => 'fr',
            'theme_brand_colors' => $this->brandList([[null, 'Gold', '#8a6a2a']]),
        ];

        $answer = $this->save($settings, $api);

        self::assertSame(['found'], $steps);
        self::assertSame(409, $answer->getStatusCode(), (string) $answer->getContent());
        self::assertSame($before, [$this->stored(), $this->languages()]);
        if (!$isLocked) {
            self::assertSame(self::UNSAFE, json_decode((string) $answer->getContent(), true)['message']);
            return;
        }
        $loss = self::loss($answer);
        self::assertSame([true, true], [$loss['complete'], $loss['asks']]);
        self::assertSame(['latecard' => 'Late'], $loss['blocks']);
        self::assertSame(1, $loss['totals']['seen']);
        $confirmed = $this->save($settings + ['hide_blocks' => $loss['search']]);
        self::assertSame(200, $confirmed->getStatusCode());
        self::assertSame($this->draws, $this->stored()['theme']);
    }

    /** A search takes seconds, and whoever changes a theme meanwhile would be told that it is busy. */
    public function testNobodyWaitsForASearch(): void
    {
        $this->draft([self::card()]);
        $lock = $this->watchedLock();
        $asked = [];
        $told = function (string $what) use ($lock, &$asked): void {
            $asked[] = $what;
            self::assertSame($what === 'assertConfirmed', $lock->isHeld, $what);
        };
        $with = ['themeLock' => $lock, 'contentLoss' => $this->slow(5.0, $told)];

        // Nobody sees the draft: the save goes on with what was found, and takes the lock again for it.
        self::assertSame(200, $this->save(['theme' => $this->hides], $this->settingsApi($with))->getStatusCode());
        self::assertSame([['start', 'assertConfirmed'], 2], [$asked, $lock->taken]);
        self::assertSame($this->hides, $this->stored()['theme']);

        // Something to ask about: it is not taken again.
        $this->choose($this->draws);
        $this->region('footer', [self::card()]);
        [$asked, $lock->taken] = [[], 0];
        $slow = $this->settingsApi(['contentLoss' => $this->slow(0.0, $told)] + $with);
        $loss = self::loss($this->save(['theme' => $this->hides], $slow));
        self::assertFalse($loss['complete']);
        $loss = self::loss($this->confirm($loss, api: $this->settingsApi($with)));
        self::assertTrue($loss['complete']);
        self::assertSame([['start', 'resume'], 2], [$asked, $lock->taken]);

        // Refused as it is stored, and looked through after that.
        $this->region('header', [self::card()]);
        [$asked, $lock->taken] = [[], 0];
        $loss = self::loss($this->confirm($loss, api: $this->settingsApi($with)));
        self::assertSame([['assertConfirmed', 'keep'], 1], [$asked, $lock->taken]);
        self::assertSame(2, $loss['totals']['seen']);
    }

    /**
     * Others may write while nothing seems to be lost, so a search that was made for this very save confirms
     * nothing either.
     */
    public function testASearchCountsOnlyWhereNobodyElseWrites(): void
    {
        $this->draft([self::card()]);
        $real = $this->container()->get(ThemeBlockLoss::class);
        $losses = [$real->onChoosing($this->hides), [], ['lostcard']];
        $loss = new class ($losses) implements ThemeBlockLoss {
            /** @param list<list<string>> $losses */
            public function __construct(public array $losses)
            {
            }

            public function onChoosing(string $theme): array
            {
                return array_shift($this->losses) ?? throw new \LogicException('asked once too often');
            }
        };

        $answer = $this->save(['theme' => $this->hides], $this->settingsApi(['blockLoss' => $loss]));

        self::assertSame([true, false], [self::loss($answer)['complete'], self::loss($answer)['asks']]);
        self::assertSame([], $loss->losses);
        self::assertSame($this->draws, $this->stored()['theme']);
    }

    /** Each time it is about to store the theme, what it goes by has changed: it does not try for ever. */
    public function testThereIsOneSecondRoundAndNoThird(): void
    {
        $this->draft([self::card()]);
        $lock = $this->watchedLock();
        $times = 0;
        $api = $this->settingsApi(['themeLock' => $lock, 'step' => function (string $step) use (&$times): void {
            if ($step === 'found') {
                $fields = [['name' => 'inner', 'type' => 'blocks'], ['name' => 'f' . $times++, 'type' => 'string']];
                $this->connection()->table('block_types')->where(['slug' => 'lostnest'])
                    ->update(['schema' => json_encode($fields)]);
            }
        }]);

        $loss = self::loss($this->save(['theme' => $this->hides], $api));

        self::assertSame([1, 2], [$times, $lock->taken]);
        self::assertSame([true, false], [$loss['complete'], $loss['asks']]);
        self::assertSame($this->draws, $this->stored()['theme']);
        self::assertSame(200, $this->confirm($loss)->getStatusCode());
    }

    /** @return array<string,array{string}> */
    public static function retries(): array
    {
        return ['nothing is lost' => ['nothing'], 'it is confirmed' => ['confirmed'],
            'it changes before the second run' => ['changed']];
    }

    /** A deadlock makes the database run the transaction again, after the theme was written in it. */
    #[DataProvider('retries')]
    public function testATransactionThatRunsTwiceLooksTwice(string $case): void
    {
        $this->region('footer', [self::card()]);
        $theme = $case === 'nothing'
            ? $this->theme(['templates/blocks/lostcard.twig' => 'another card'] + self::NEST)
            : $this->hides;
        $confirmed = $case === 'nothing' ? null : self::loss($this->save(['theme' => $theme]))['search'];
        $steps = [];
        $checks = 0;
        $api = $this->settingsApi([
            'contentLoss' => $this->slow(5.0, static function (string $what) use (&$checks): void {
                $checks += $what === 'assertConfirmed' ? 1 : 0;
            }),
            'step' => function (string $step) use (&$steps, $case, $theme): void {
                $steps[] = $step;
                if ($step !== 'stored' || count(array_keys($steps, 'stored', true)) > 1) {
                    return;
                }
                self::assertSame($theme, $this->stored()['theme']);
                if ($case === 'changed') {
                    // Another connection, and without the lock: it has to be there when the second run begins.
                    $this->elsewhere()->exec("UPDATE regions SET slug = slug WHERE slug = 'footer'");
                }
                throw DeadlockException::fromPdo(new \PDOException('deadlock detected'), 'pgsql');
            },
        ]);
        $settings = ['theme' => $theme, 'hide_blocks' => $confirmed,
            'theme_brand_colors' => $this->brandList([[null, 'Gold', '#8a6a2a']])];

        $answer = $this->save($settings, $api);

        self::assertSame(['nothing' => 0, 'confirmed' => 2, 'changed' => 2][$case], $checks);
        if ($case === 'changed') {
            self::assertSame(['found', 'looked', 'stored'], $steps);
            self::assertNotSame($confirmed, self::loss($answer)['search']);
            self::assertSame(['theme' => $this->draws], $this->stored());
            return;
        }
        self::assertSame(['found', 'looked', 'stored', 'looked', 'stored'], $steps);
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
        self::assertSame($theme, json_decode((string) $answer->getContent(), true)['data']['settings']['theme']);
        self::assertSame(1, $this->connection()->table('settings')->where(['key' => 'theme'])->count());
        self::assertSame($theme, $this->stored()['theme']);
        self::assertSame(1, substr_count($this->stored()['theme_brand_colors'], '"name"'));
    }

    /** @param array<string,mixed> $loss */
    private function confirm(array $loss, array $settings = [], ?GeneralSettingsController $api = null): Response
    {
        return $this->save(['theme' => $this->hides, 'hide_blocks' => $loss['search']] + $settings, $api);
    }

    private function elsewhere(): \PDO
    {
        $config = (array) config($this->appContext(), 'database.pgsql');
        return new \PDO(
            "pgsql:host={$config['host']};port={$config['port']};dbname={$config['db']}",
            (string) $config['user'],
            (string) $config['pass'],
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION],
        );
    }

    /** The site's own lock on theme changes, which says whether it is held and counts how often it was taken. */
    private function watchedLock(): ThemeChangeLock
    {
        return new class ($this->container()->get(ThemeChangeLock::class)) implements ThemeChangeLock {
            public bool $isHeld = false;
            public int $taken = 0;

            public function __construct(private readonly ThemeChangeLock $lock)
            {
            }

            public function exclusive(callable $work): mixed
            {
                $this->taken++;
                return $this->lock->exclusive(function () use ($work): mixed {
                    $this->isHeld = true;
                    try {
                        return $work();
                    } finally {
                        $this->isHeld = false;
                    }
                });
            }

            public function shared(callable $work): mixed
            {
                return $this->lock->shared($work);
            }

            public function assertHeld(): void
            {
                $this->lock->assertHeld();
            }
        };
    }

    private function searches(): ContentLossSearch
    {
        return $this->container()->get(ContentLossSearch::class);
    }

    /**
     * One that takes a step at a time, however long it is given.
     *
     * @param float $seconds how long it is really given
     * @param ?\Closure(string): void $told what it is asked to do, before it does it
     */
    private function slow(float $seconds = 0.0, ?\Closure $told = null): ContentLossSearch
    {
        return new class ($this->searches(), $seconds, $told) implements ContentLossSearch {
            public function __construct(
                private readonly ContentLossSearch $searches,
                private readonly float $seconds,
                private readonly ?\Closure $told,
            ) {
            }

            private function tell(string $what): void
            {
                $this->told === null || ($this->told)($what);
            }

            public function start(string $user, string $about, array $lost, float $seconds = 5.0): ContentLoss
            {
                $this->tell('start');
                return $this->searches->start($user, $about, $lost, $this->seconds);
            }

            public function resume(string $search, string $user, float $seconds = 5.0): ?ContentLoss
            {
                $this->tell('resume');
                return $this->searches->resume($search, $user, $this->seconds);
            }

            public function find(
                string $search,
                string $user,
                int $offset = 0,
                int $limit = self::ROWS,
            ): ?ContentLoss {
                return $this->searches->find($search, $user, $offset, $limit);
            }

            public function assertConfirmed(
                string $search,
                bool $isConfirmed,
                string $user,
                string $about,
                array $lost,
            ): void {
                $this->tell('assertConfirmed');
                $this->searches->assertConfirmed($search, $isConfirmed, $user, $about, $lost);
            }

            public function keep(ContentWouldDisappear $refusal, float $seconds = 5.0): ContentLoss
            {
                $this->tell('keep');
                return $this->searches->keep($refusal, $this->seconds);
            }
        };
    }

    /**
     * The same for what the container gives to the next requests.
     *
     * @param \Closure(string): void $step told what the save does
     */
    private function slowly(\Closure $step): void
    {
        $slow = $this->slow();
        $settings = $this->settingsApi(['contentLoss' => $slow, 'step' => $step]);
        $api = ContentLossController::class;
        $definitions = (new \ReflectionProperty($this->container(), 'definitions'))->getValue($this->container());
        foreach ([ContentLossSearch::class, GeneralSettingsController::class, $api] as $id) {
            $this->replaced[$id] = $definitions[$id];
        }
        $this->container()->load([
            ContentLossSearch::class => static fn (): ContentLossSearch => $slow,
            GeneralSettingsController::class => static fn (): GeneralSettingsController => $settings,
            $api => $definitions[$api], // made again, with it
        ]);
    }

    private function noLock(): ThemeChangeLock
    {
        return new class implements ThemeChangeLock {
            public function exclusive(callable $work): mixed
            {
                throw new ThemeChangeLockUnavailable();
            }

            public function shared(callable $work): mixed
            {
                throw new ThemeChangeLockUnavailable();
            }

            public function assertHeld(): void
            {
                throw new \LogicException();
            }
        };
    }

    /**
     * @param array{uuid: string, headers: array<string,string>} $who
     * @param array<string,mixed> $body
     */
    private function send(array $who, string $method, string $path, array $body = []): Response
    {
        $this->container()->get(SettingsStore::class)->clearCache();
        $request = Request::create(
            "/v1/admin{$path}",
            $method,
            server: $who['headers'] + ['CONTENT_TYPE' => 'application/json'],
            content: $method === 'GET' ? null : (string) json_encode((object) $body),
        );
        $app = new Application($this->appContext());
        $answer = $app->handle($request);
        $app->terminate($request, $answer);
        return $answer;
    }

    /** The public page of the entry, as a visitor gets it now. */
    private function page(string $entry): string
    {
        $this->container()->get(SettingsStore::class)->clearCache();
        $this->connection()->table('settings')->where(['key' => 'homepage_entry'])->delete();
        $this->connection()->table('settings')->insert(['key' => 'homepage_entry', 'value' => $entry]);
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        $answer = (new Application($this->appContext()))->handle(Request::create('/'));
        self::assertSame(200, $answer->getStatusCode());
        return (string) $answer->getContent();
    }

    /** @param list<string> $languages the first is the default */
    private function speak(array $languages): void
    {
        $this->connection()->table('i18n_locales')->whereIn('code', ['en', 'fr'])->forceDelete();
        foreach ($languages as $at => $code) {
            $this->connection()->table('i18n_locales')->insert([
                'uuid' => Utils::generateNanoID(), 'code' => $code, 'name' => strtoupper($code),
                'enabled' => true, 'is_default' => $at === 0, 'fallback_locale' => $at === 0 ? null : $languages[0],
                'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }
    }

    private function languages(): string
    {
        return (string) $this->connection()->table('i18n_locales')->where(['is_default' => true])->first()['code'];
    }

    /** @return array<string,list<array<string,mixed>>> every content row, and which transaction wrote it */
    private function rows(): array
    {
        $rows = [];
        foreach (self::CONTENT as $table) {
            $rows[$table] = $this->connection()->getPDO()
                ->query("SELECT t.*, t.xmin, t.ctid FROM {$table} t ORDER BY t.ctid")->fetchAll(\PDO::FETCH_ASSOC);
        }
        return $rows;
    }

    private function watch(): void
    {
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        CountingPdoStatement::$sql = [];
    }

    /** @return list<string> the statements since {@see watch()} */
    private function watched(): array
    {
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        $sql = CountingPdoStatement::$sql ?? [];
        CountingPdoStatement::$sql = null;
        return $sql;
    }

    /**
     * @param ?list<string> $sql null = since {@see watch()}
     * @return list<string> those that read what is in a document
     */
    private function readsOfContent(?array $sql = null): array
    {
        return array_values(preg_grep('/\b(fields|blocks|block) AS content\b/', $sql ?? $this->watched()));
    }
}
