<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Glueful\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Thallo\Contracts\Content\LiveContentBusy;
use Thallo\Contracts\Content\LiveContentLost;
use Thallo\Contracts\Themes\ContentLossSearch;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Core\Content\Live\PgLiveContentLock;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeReview;

/** A change to the files of a theme that visitors see is made only once its owner confirmed what it hides. */
final class LiveThemeLossTest extends AppTestCase
{
    use HidingThemes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aSiteWithACard();
    }

    protected function tearDown(): void
    {
        Connection::rollBackAbandonedTransactions();
        $this->removeHidingThemes();
        parent::tearDown();
    }

    #[DataProvider('actions')]
    public function testNothingIsReplacedWithoutTheTick(string $action): void
    {
        $name = $this->readyFor($action);
        $review = $this->reviewOfHiding($action, $name);
        $shown = $review->toArray()['disappears'];
        self::assertSame([true, 100, true, 1, [], 1], [$shown['complete'], $shown['progress'], $shown['asks'],
            $shown['totals']['seen'], $shown['rows'], $shown['rows_hidden']]);
        self::assertSame(['lostcard' => 'Card'], (array) $shown['blocks']);

        $was = $this->stateOf($name);
        $refused = $this->refusal(ThemeChangeRefused::WOULD_HIDE, fn () => $this->confirm($review, null));

        self::assertSame($was, $this->stateOf($name));
        self::assertSame(['Card'], $refused->list);
        self::assertStringContainsString('in 1 place,', $refused->getMessage());
        self::assertSame($review->search, $refused->loss?->search, 'the same list, which was not looked for again');
        // What is confirmed has to be it, and not just anything.
        $this->refusal(ThemeChangeRefused::WOULD_HIDE, fn () => $this->confirm($review, 'nothing00000'));
        self::assertSame($was, $this->stateOf($name));

        $made = $this->confirm($review, $review->search);
        self::assertSame([$name, null], [$made->name, $made->notice]);
        $now = $this->stateOf($name);
        self::assertSame($action === 'restore' ? 'older' : 'new', $now['home']);
        self::assertSame([], $now['copies']);
        self::assertFalse($this->connection()->hasActiveTransaction());
    }

    #[DataProvider('actions')]
    public function testAPagePublishedSinceTheReviewAsksAgain(string $action): void
    {
        $name = $this->readyFor($action);
        $review = $this->reviewOfHiding($action, $name);
        $this->region('header', [self::card()]);
        $was = $this->stateOf($name);

        $refused = $this->refusal(
            ThemeChangeRefused::WOULD_HIDE,
            fn () => $this->confirm($review, $review->search),
        );

        self::assertSame($was, $this->stateOf($name));
        self::assertSame([true, 2], [$refused->loss?->complete, $refused->loss?->totals['seen']]);
        self::assertNotSame($review->search, $refused->loss->search);
        $new = $this->services()->reviews()->again($review, $refused->loss);
        self::assertSame($refused->loss->search, $new->search, 'the new review goes on with what was found');
        $this->confirm($new, $refused->loss->search);
        self::assertNotSame($was, $this->stateOf($name));
    }

    public function testAnotherChangeIsNotConfirmedWithIt(): void
    {
        $name = $this->readyFor('replace');
        $first = $this->reviewOfHiding('replace', $name);
        $other = $this->replaceReview($name, 'something else');
        $again = $this->services()->reviews()->again($first);
        $was = $this->stateOf($name);
        $this->refusal(ThemeChangeRefused::WOULD_HIDE, fn () => $this->confirm($other, $first->search));
        self::assertSame($was, $this->stateOf($name));
        $this->confirm($again, $first->search); // the very same change
        self::assertSame('new', $this->homeOf($name));
    }

    /** The block is there for nobody: nothing is asked, whether the review has found that out or not. */
    public function testContentThatNobodySeesAsksNothing(): void
    {
        $name = $this->readyFor('replace');
        $this->region('footer', []);
        $this->draft([self::card()]);
        $review = $this->reviewOfHiding('replace', $name);
        self::assertSame([false, 1], [$review->disappears?->asks, $review->disappears?->totals['drafts']]);
        $this->confirm($review, null);
        self::assertSame('new', $this->homeOf($name));

        // Where the review has not got to the end of it, the change does, without the lock on theme changes.
        $this->putBack($name);
        $asked = [];
        $lock = $this->container()->get(ThemeChangeLock::class);
        $slow = $this->services()->hidden($this->searching(static function (string $what) use (&$asked, $lock): ?float {
            try {
                $lock->assertHeld();
                $asked[] = "{$what}, locked";
            } catch (\Throwable) {
                $asked[] = $what;
            }
            return $what === 'start' ? 0.0 : null;
        }));
        $upload = $this->upload(['templates/index.twig' => 'newer']);
        $review = $this->services()->reviews(hidden: $slow)->replace($upload, self::ADA, $name);
        self::assertFalse($review->disappears?->complete);
        $this->confirm($review, null, ['hidden' => $slow]);
        self::assertSame(['start', 'find, locked', 'resume', 'assertConfirmed, locked'], $asked);
        self::assertSame('newer', $this->homeOf($name));
    }

    public function testTheSearchARefusalNamesCanBeContinued(): void
    {
        $this->draft([self::card()]);
        $name = $this->readyFor('replace');
        $slow = $this->services()->hidden($this->searching(static fn (): float => 0.0));
        $upload = $this->upload(['templates/index.twig' => 'new']);
        $review = $this->services()->reviews(hidden: $slow)->replace($upload, self::ADA, $name);
        $refused = $this->refusal(
            ThemeChangeRefused::WOULD_HIDE,
            fn () => $this->confirm($review, $review->search, ['hidden' => $slow]),
        );
        self::assertFalse($refused->loss?->complete);
        self::assertStringContainsString('still looking', $refused->getMessage());
        $searches = $this->container()->get(ContentLossSearch::class);
        $loss = $searches->resume($refused->loss->search, self::ADA);
        self::assertTrue($loss?->complete);
        $this->confirm($this->services()->reviews()->again($review, $refused->loss), $loss->search);
        self::assertSame('new', $this->homeOf($name));
    }

    /** What the theme would hide changes after the checks, and then after the last look at the review. */
    public function testOtherBlocksThanWereReviewedAreAChangedReview(): void
    {
        $name = $this->readyFor('replace');
        $review = $this->reviewOfHiding('replace', $name);
        $was = $this->stateOf($name);
        // The site now has an edit that draws the block, whatever its theme has.
        $edit = fn () => $this->edit($name, 'blocks/lostcard.twig', 'card');
        $real = new PgLiveContentLock($this->connection());
        $live = new LosesItsConnection($real, $this->connection(), 'never', static fn () => null, $edit);
        $moments = [
            ['step' => static fn (string $step) => $step !== 'placed' ?: $edit()],
            ['hidden' => $this->services()->hidden(live: $live)],
        ];
        foreach ($moments as $with) {
            $refused = $this->refusal(
                ThemeChangeRefused::CHANGED,
                fn () => $this->confirm($review, $review->search, $with),
            );
            self::assertNull($refused->loss);
            self::assertSame($was, $this->stateOf($name));
            $this->connection()->table('render_templates')->where(['theme' => $name])->update(['active' => 0]);
            // The edit is in the review too, so it takes another one.
            $review = $this->services()->reviews()->again($review);
        }
        $edit();
        $new = $this->services()->reviews()->again($review);
        self::assertNull($new->disappears);
        $this->confirm($new, null);
        self::assertSame('new', $this->homeOf($name));
    }

    /** @return array<string,array{string, string}> */
    public static function losses(): array
    {
        $all = [];
        foreach (array_keys(self::actions()) as $action) {
            foreach (['before the check', 'after it', 'right after the write', 'at the commit'] as $when) {
                $all["{$action}, {$when}"] = [$action, $when];
            }
        }
        return $all;
    }

    #[DataProvider('losses')]
    public function testALostConnectionMakesOneChangeOrNone(string $action, string $when): void
    {
        $name = $this->readyFor($action);
        $review = $this->reviewOfHiding($action, $name);
        $was = $this->stateOf($name);
        $log = new class extends AbstractLogger {
            /** @var list<string> */
            public array $said = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->said[] = "{$level}: {$message}";
            }
        };
        $isMade = fn (): bool => match ($action) {
            'duplicate' => is_dir($this->themeDir($name)),
            default => @file_get_contents("{$this->themesDir()}/.installed/{$name}.json") !== $was['record'],
        };
        $writes = 0;
        $live = new LosesItsConnection(
            new PgLiveContentLock($this->connection()),
            $this->connection(),
            $when,
            static function () use (&$writes, $isMade): void {
                $writes += $isMade() ? 1 : 0;
            },
        );
        $with = ['hidden' => $this->services()->hidden(live: $live, logger: $log)];

        $isDone = in_array($when, ['right after the write', 'at the commit'], true);
        try {
            $made = $this->confirm($review, $review->search, $with);
            self::assertTrue($isDone, 'it said that it was done');
            self::assertStringContainsString('look at your latest pages', (string) $made->notice);
            self::assertCount(1, $log->said);
            self::assertStringContainsString("The theme {$name} was changed", $log->said[0]);
            self::assertSame(1, $writes);
            $now = $this->stateOf($name);
            self::assertSame($action === 'restore' ? 'older' : 'new', $now['home']);
            if ($action !== 'duplicate') {
                self::assertSame($made->revision, $this->recordOf($name)?->revision);
                self::assertCount(1, $now['versions'], 'the files that its record names are there');
            }
        } catch (LiveContentLost) {
            self::assertFalse($isDone, 'it said that nothing was changed');
            self::assertSame([0, []], [$writes, $log->said]);
            self::assertSame($was, $this->stateOf($name));
            $this->confirm($review, $review->search); // and can be tried again
        }
        self::assertFalse($this->connection()->hasActiveTransaction());
        self::assertSame('free', (new PgLiveContentLock($this->connection(), 0.0))
            ->whileNobodyWrites(static fn (): string => 'free'));
    }

    public function testADeadlockInTheCheckRefusesAndWritesNothing(): void
    {
        $name = $this->readyFor('replace');
        $review = $this->reviewOfHiding('replace', $name);
        $was = $this->stateOf($name);
        $times = 0;
        $searches = $this->searching(function (string $what) use (&$times): void {
            if ($what === 'assertConfirmed') {
                $times++;
                $this->connection()->getPDO()->exec(
                    "DO $$ BEGIN RAISE EXCEPTION 'deadlock detected' USING ERRCODE = '40P01'; END $$",
                );
            }
        });
        try {
            $this->confirm($review, $review->search, ['hidden' => $this->services()->hidden($searches)]);
            self::fail('it was made');
        } catch (LiveContentLost) {
        }
        self::assertSame(1, $times, 'it is not run again');
        self::assertSame($was, $this->stateOf($name));
        self::assertFalse($this->connection()->hasActiveTransaction());
        $this->confirm($review, $review->search);
        self::assertSame('new', $this->homeOf($name));
    }

    public function testWhileSomebodyPublishesNothingIsChanged(): void
    {
        $name = $this->readyFor('replace');
        $review = $this->reviewOfHiding('replace', $name);
        $was = $this->stateOf($name);
        $somebody = new Connection();
        $impatient = $this->services()->hidden(live: new PgLiveContentLock($this->connection(), 0.1));
        $somebody->getPDO()->beginTransaction();
        $somebody->getPDO()->query("SELECT pg_advisory_xact_lock_shared("
            . (crc32('thallo:live-content') & 0x7FFFFFFF) . ')');
        try {
            $this->confirm($review, $review->search, ['hidden' => $impatient]);
            self::fail('it was made');
        } catch (LiveContentBusy) {
            self::assertSame($was, $this->stateOf($name));
        } finally {
            $somebody->getPDO()->rollBack();
        }
    }

    /** Nobody who publishes waits for a change that hides nothing, and nothing is looked for. */
    public function testAChangeThatHidesNothingTakesNoLockAndLooksForNothing(): void
    {
        $name = $this->readyFor('replace');
        $hidden = $this->services()->hidden(
            $this->searching(static fn (string $what) => self::fail("it was asked to {$what}")),
            new LosesItsConnection(null, $this->connection(), 'never', static fn () => null),
        );
        $upload = $this->upload(self::CARD + ['templates/index.twig' => 'new']);
        $review = $this->services()->reviews(hidden: $hidden)->replace($upload, self::ADA, $name);
        self::assertNull($review->disappears);
        $this->confirm($review, null, ['hidden' => $hidden]);
        self::assertSame('new', $this->homeOf($name));
    }

    public function testAReplacementThatLosesNothingReviewsAsBefore(): void
    {
        $name = $this->readyFor('replace');
        $upload = $this->upload(self::CARD + ['templates/index.twig' => 'new']);
        $shown = $this->services()->reviews()->replace($upload, self::ADA, $name)->toArray();
        self::assertSame(
            ['token', 'action', 'destination', 'source', 'taken', 'installable', 'check', 'left_out', 'notices',
                'in_use', 'conflicts', 'more', 'card', 'overridden', 'uses', 'reserved', 'goes_live_on', 'screenshot',
                'keeps_current', 'disappears'],
            array_keys($shown),
        );
        self::assertNull($shown['disappears']);
        self::assertSame([], $shown['notices']);
    }

    /** Where the server cannot keep other changes out, only a copy that nobody gets is made. */
    public function testACopyMadeWithoutTheLockHidesNothing(): void
    {
        $noLock = new class implements ThemeChangeLock {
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
        $name = $this->readyFor('duplicate');
        $review = $this->reviewOfHiding('duplicate', $name);
        foreach ([null, $review->search] as $hideBlocks) {
            $this->refusal(
                ThemeChangeRefused::LIVE,
                fn () => $this->confirm($review, $hideBlocks, ['lock' => $noLock]),
            );
            self::assertDirectoryDoesNotExist($this->themeDir($name));
        }
        $free = $this->reviewOfHiding('duplicate', $this->free());
        self::assertNull($free->disappears);
        $this->confirm($free, null, ['lock' => $noLock]);
        self::assertDirectoryExists($this->themeDir($free->destination));
    }

    /** The copy of a linked folder is an empty one, so it draws none of the blocks that the link leads to. */
    public function testACopyOfALinkedFolderOfBlocksIsAsked(): void
    {
        $name = $this->readyFor('duplicate');
        $source = $this->theme(['templates/index.twig' => 'new']);
        $elsewhere = $this->theme(self::CARD);
        symlink("{$this->themeDir($elsewhere)}/templates/blocks", "{$this->themeDir($source)}/templates/blocks");
        $review = $this->services()->reviews()->duplicate($source, self::ADA, $name);
        self::assertSame(['lostcard' => 'Card'], $review->disappears?->blocks);
    }

    public function testDeletingAThemeInUseIsRefusedAndAsksNothing(): void
    {
        $name = $this->readyFor('replace');
        $review = $this->services()->reviews()->delete($name, self::ADA);
        self::assertNull($review->toArray()['disappears']);
        $this->refusal(
            ThemeChangeRefused::IN_USE,
            fn () => $this->services()->changes()->delete($review->token, self::ADA),
        );
        self::assertSame('old', $this->homeOf($name));
    }
}
