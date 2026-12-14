<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\Themes\ContentLossSearch;
use Thallo\Core\Content\Enums\ScheduleAction;
use Thallo\Core\Content\Enums\ScheduleStatus;
use Thallo\Core\Content\Palette\PaletteFence;
use Thallo\Core\Content\Repositories\ScheduleRepository;
use Thallo\Core\Content\Scheduling\ScheduleRunner;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcess;
use Thallo\Core\Tests\Support\ChildProcesses;

/**
 * Content that changes while a theme is being chosen in another process: before the last look the owner is
 * asked again, and after it the change waits until the new theme is there.
 */
final class ContentLossRaceTest extends AppTestCase
{
    use ChangesOfTheme;
    use ChildProcesses;

    private const CONTENT = ['entry_drafts', 'entry_versions', 'entry_publications', 'entry_schedules', 'regions',
        'layouts'];

    /** One for the whole class: what takes time is its start. */
    private static ?ChildProcess $child = null;
    private static int $saves = 0;

    private bool $isOver = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->themesToChoose();
        $this->configure(1, 'Gold', '#8a6a2a');
        $this->region('footer', [self::card()]); // so that there is always something to confirm
    }

    protected function tearDown(): void
    {
        if (!$this->isOver) {
            self::stopChild(); // it may hold a lock
        }
        $this->patience('0');
        $this->removeThemes();
        $this->container()->get(SettingsStore::class)->clearCache();
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        self::stopChild();
        parent::tearDownAfterClass();
    }

    /** @return array<string,array{string}> */
    public static function changes(): array
    {
        $names = ['publish', 'scheduled publish', 'rollback', 'repoint', 'layout save', 'region save', 'import',
            'save of a scheduled draft', 'overwriting a scheduled draft', 'discarding a scheduled draft', 'schedule'];
        return array_combine($names, array_map(static fn (string $name): array => [$name], $names));
    }

    #[DataProvider('changes')]
    public function testAWriterBeforeTheLookMakesItAskAgain(string $writer): void
    {
        $write = $this->change($writer);
        $before = $this->content();
        $search = $this->listed();
        $this->choosing($search, 'found');

        $write();
        self::assertNotSame($before, $this->content());

        $this->goOn();
        $new = $this->answered(409);
        self::assertNotSame($search, $new);
        self::assertSame($this->draws, $this->stored()['theme']);
        $kept = $this->container()->get(ContentLossSearch::class)->find($new, self::USER);
        self::assertTrue($kept?->complete);

        $this->choosing($new, '');
        $this->answered(200);
        self::assertSame($this->hides, $this->stored()['theme']);
        $this->isOver = true;
    }

    #[DataProvider('changes')]
    public function testAWriterAfterTheLookWaitsAndIsPublishedUnderTheNewTheme(string $writer): void
    {
        $write = $this->change($writer);
        $before = $this->content();
        $this->choosing($this->listed(), 'looked');

        $this->patience('100ms');
        $this->giveUp($write);
        self::assertSame($before, $this->content(), 'it wrote although the last look had been taken');
        self::assertSame($this->draws, $this->stored()['theme']);

        $this->goOn();
        $this->answered(200);
        $this->patience('0');
        self::assertSame($this->hides, $this->stored()['theme']);
        $write();
        self::assertNotSame($before, $this->content(), 'it waited for something else, or writes nothing');
        $this->isOver = true;
    }

    /** Its schedule is `processing`, and the page not published yet. */
    public function testASchedulerStoppedRightAfterItsClaimIsCounted(): void
    {
        $entry = $this->draft([self::card()]);
        $this->schedule($entry, '2020-01-01T00:00:00Z');
        $old = $this->listed();
        $schedules = $this->container()->get(ScheduleRepository::class);
        $this->choosing($old, 'found');

        $claimed = $schedules->claimDuePending(10, 'lock00000001');
        self::assertSame([$entry], array_column($claimed, 'entry_uuid'));

        $this->goOn();
        $search = $this->answered(409);
        $loss = $this->container()->get(ContentLossSearch::class)->find($search, self::USER);
        self::assertSame(['seen' => 2, 'drafts' => 0, 'saved_sections' => 0], $loss?->totals);

        $this->choosing($search, '');
        $this->answered(200);
        self::assertSame($this->hides, $this->stored()['theme']);
        $this->publisher()->publish($entry, 'en', self::USER);
        $schedules->markOutcome((int) $claimed[0]['id'], ScheduleStatus::Done, null, 'lock00000001');
        self::assertNotSame('', $this->publishedVersionUuid($entry));
        $this->isOver = true;
    }

    /** @return array<string,array{string}> */
    public static function orders(): array
    {
        return ['the draft first' => ['draft'], 'the schedule first' => ['schedule']];
    }

    /** Neither shows visitors a lost block alone; the second one does, and it comes after the look. */
    #[DataProvider('orders')]
    public function testADraftSaveAndAScheduleInEitherOrderNeverSlipThrough(string $first): void
    {
        $entry = $this->draft([]);
        $writes = [
            'draft' => fn () => $this->saveBody($entry, [self::card()]),
            'schedule' => fn () => $this->schedule($entry),
        ];
        $second = $first === 'draft' ? 'schedule' : 'draft';
        $search = $this->listed();
        $this->choosing($search, 'found');
        $writes[$first]();
        // Both before the look: it asks.
        $writes[$second]();
        $this->goOn();
        $search = $this->answered(409);

        $this->connection()->table('entry_schedules')->where('entry_uuid', '=', $entry)->delete();
        $this->saveBody($entry, []);
        $this->choosing($search, '');
        $search = $this->answered(409);
        $first === 'draft' ? $writes['draft']() : $writes['schedule']();
        $this->choosing($search, 'looked'); // the first alone is nothing to ask about
        $before = $this->content();
        $this->patience('100ms');
        $this->giveUp($writes[$second]);
        self::assertSame($before, $this->content());
        $this->goOn();
        $this->answered(200);
        $this->patience('0');
        $writes[$second]();
        self::assertNotSame($before, $this->content());
        $this->isOver = true;
    }

    /** The palette row comes before the lock on live content, for both of them. */
    public function testABrandColourPublishAndAThemeChangeDoNotDeadlock(): void
    {
        $entry = $this->draftNaming(self::GOLD);
        $brand = ['theme_brand_colors' => $this->brandList([[1, 'Gold', '#8a6a2b']])];
        $publish = fn () => $this->publisher()->publish($entry, 'en', self::USER);

        // The page first: the theme waits for the palette row, and then has nothing to wait for.
        $search = $this->listed();
        $this->container()->get(PaletteFence::class)->within(function () use ($publish, $search, $brand): void {
            $publish();
            $this->choosing($search, 'found', $brand);
            $this->goOn();
            usleep(300_000);
            self::assertSame($this->draws, $this->stored()['theme']);
        });
        $this->answered(200);

        // The theme first, once with the palette row and once without.
        foreach ([['theme_brand_colors' => $this->brandList([[1, 'Gold', '#8a6a2c']])], []] as $settings) {
            $this->choose($this->draws);
            $this->saveBody($entry, [self::heading(self::GOLD)], 'Again');
            $before = $this->content();
            $this->choosing($this->listed(), 'looked', $settings);
            $this->patience('100ms');
            $this->giveUp($publish);
            self::assertSame($before, $this->content());
            $this->goOn();
            $this->answered(200);
            $this->patience('0');
            $publish();
            self::assertNotSame($before, $this->content());
        }
        $this->isOver = true;
    }

    /** @return array<string,array{bool}> */
    public static function saves(): array
    {
        return ['the theme alone' => [false], 'with a brand colour' => [true]];
    }

    /** A brand colour's row is taken before the wait, and so would be what the save sees of the content. */
    #[DataProvider('saves')]
    public function testAHostThatKeepsItsSnapshotAsksAboutWhatWasPublishedDuringTheWait(bool $withColour): void
    {
        self::stopChild();
        putenv('PGOPTIONS=-c default_transaction_isolation=repeatable\\ read');
        try {
            $settings = $withColour ? ['theme_brand_colors' => $this->brandList([[1, 'Gold', '#8a6a2b']])] : [];
            $search = $this->listed();
            $this->connection()->transaction(function () use ($search, $settings): void {
                $this->region('header', [self::card()]);
                $this->choosing($search, 'found', $settings);
                $this->goOn();
                usleep(500_000);
            });
            $new = $this->answered(409);
        } finally {
            putenv('PGOPTIONS');
            self::stopChild();
        }
        $loss = $this->container()->get(ContentLossSearch::class)->find($new, self::USER);
        self::assertSame(2, $loss?->totals['seen']);
        self::assertSame($this->draws, $this->stored()['theme']);
        $this->isOver = true;
    }

    /** Stores what the change needs, and returns the change. All of them show visitors a block that goes. */
    private function change(string $name): \Closure
    {
        $card = ['title' => 'Page', 'body' => [self::card()]];
        $draft = fn (): string => $this->draft([self::card()]);
        return match ($name) {
            'publish' => (function () use ($draft): \Closure {
                $entry = $draft();
                return fn () => $this->publisher()->publish($entry, 'en', self::USER);
            })(),
            'scheduled publish' => (function () use ($draft): \Closure {
                $this->schedule($draft(), '2020-01-01T00:00:00Z');
                return function (): void {
                    // A run that cannot publish says so on the schedule, and the next one leaves it.
                    $this->connection()->table('entry_schedules')->where('id', '>', 0)
                        ->update(['status' => 'pending', 'failure_reason' => null]);
                    $this->container()->get(ScheduleRunner::class)->run();
                };
            })(),
            'rollback' => $this->withOldVersion(
                fn (string $entry, string $old) => $this->publisher()->rollback($entry, 'en', $old, self::USER),
            ),
            'repoint' => $this->withOldVersion(
                fn (string $entry, string $old) => $this->versions()->repoint($entry, 'en', $old),
            ),
            'layout save' => fn () => $this->layout('pfrep', [self::card()]),
            'region save' => fn () => $this->region('header', [self::card()]),
            'import' => (function () use ($card): \Closure {
                $entry = $this->publishedWith([]);
                return fn () => $this->import('entry_version', [
                    'uuid' => $this->publishedVersionUuid($entry), 'entry_uuid' => $entry, 'locale' => 'en',
                    'fields' => $card,
                ]);
            })(),
            'save of a scheduled draft' => $this->withScheduled(
                'en',
                fn (string $entry) => $this->saveBody($entry, [self::card('Changed')]),
            ),
            'overwriting a scheduled draft' => $this->withScheduled(
                'fr',
                fn (string $entry) => $this->repo()->createLocaleDraft($entry, 'fr', 1, self::USER, 'en', true),
            ),
            'discarding a scheduled draft' => $this->withScheduled(
                'fr',
                fn (string $entry) => $this->repo()->discardDraft($entry, 'fr'),
            ),
            'schedule' => (function () use ($draft): \Closure {
                $entry = $draft();
                return fn () => $this->schedule($entry);
            })(),
        };
    }

    /** @param \Closure $write takes the entry, and the version with the block that was published before */
    private function withOldVersion(\Closure $write): \Closure
    {
        $entry = $this->publishedWith([self::card()]);
        $old = $this->publishedVersionUuid($entry);
        $this->saveBody($entry, []);
        $this->publisher()->publish($entry, 'en', self::USER);
        return static fn () => $write($entry, $old);
    }

    private function withScheduled(string $locale, \Closure $write): \Closure
    {
        $entry = $this->draft([self::card()]);
        if ($locale !== 'en') {
            $this->repo()->createLocaleDraft($entry, $locale, 1, self::USER, 'en');
        }
        $this->container()->get(ScheduleRepository::class)
            ->schedule($entry, $locale, ScheduleAction::Publish, '2030-01-01T00:00:00Z', self::USER);
        return static fn () => $write($entry);
    }

    /** The search whose complete list the owner has seen. */
    private function listed(): string
    {
        $loss = self::loss($this->save(['theme' => $this->hides]));
        self::assertTrue($loss['complete']);
        return $loss['search'];
    }

    /**
     * Has the other process confirm it, and comes back when that has reached the step.
     *
     * @param array<string,mixed> $settings
     */
    private function choosing(string $search, string $step, array $settings = []): void
    {
        if (self::$child === null) {
            self::$child = $this->startChild('content_loss_child.php');
            self::$child->waitFor('ready');
            self::$saves = 0;
        }
        self::$saves++;
        self::$child->signal((string) json_encode([
            'stop' => $step,
            'settings' => ['theme' => $this->hides, 'hide_blocks' => $search] + $settings,
        ]));
        $step === '' || self::$child->waitFor(self::$saves . " {$step}");
    }

    private function goOn(): void
    {
        self::$child?->signal('go on');
    }

    /** @return string the search that a refusal names */
    private function answered(int $status): string
    {
        $said = explode(' ', self::$child->waitForMatch('/^' . self::$saves . ' answers (.+)$/m'));
        self::assertSame((string) $status, $said[0]);
        return $said[1] ?? '';
    }

    private static function stopChild(): void
    {
        self::$child?->kill();
        self::$child = null;
    }

    /**
     * How long this process waits before the database says no. Not `lock_timeout`: that is tried again, several
     * times.
     */
    private function patience(string $time): void
    {
        $this->connection()->getPDO()->exec("SET statement_timeout = '{$time}'");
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
            // What a scheduler notes about its own work is not content.
            $row = $table === 'entry_schedules' ? "concat_ws(' ', t.uuid, t.run_at)" : 't::text';
            $content[$table] = $this->connection()->getPDO()
                ->query("SELECT md5(string_agg({$row}, '|' ORDER BY {$row})) FROM {$table} t")->fetchColumn();
        }
        return $content;
    }
}
