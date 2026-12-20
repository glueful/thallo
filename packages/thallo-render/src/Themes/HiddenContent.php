<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Psr\Log\LoggerInterface;
use Thallo\Contracts\Content\LiveContentLock;
use Thallo\Contracts\Themes\ContentLoss;
use Thallo\Contracts\Themes\ContentLossSearch;
use Thallo\Contracts\Themes\ContentLossTitles;
use Thallo\Contracts\Themes\ContentWouldDisappear;
use Thallo\Render\Themes\Store\ThemeLog;

/**
 * What a change to a theme's files would take from visitors: which blocks, where they are used, and whether
 * its owner has confirmed the whole list.
 *
 * Nobody can visit a workspace that is not active, and nobody can search it. So it asks for nothing, and its
 * owner is only told ({@see ThemeReviewFacts::noticesOfBlocks()}).
 *
 * No search runs under the lock on theme changes: it takes seconds, and whoever changes a theme meanwhile would be
 * told that it is busy. What has to be looked for is thrown instead ({@see ContentToLookFor}).
 */
final class HiddenContent
{
    /** A review also checks the theme, so it goes on with a search for less long than a request of its own. */
    private const SECONDS_OF_A_REVIEW = 3.0;

    /** Of the places that a terminal is shown, read at a time. */
    private const ROWS = 200;

    private const MAY_BE_HIDDEN = 'The connection that kept content from being published meanwhile was lost in that '
        . 'moment. If a page was published just then, it may have blocks that this theme does not show, so look at '
        . 'your latest pages.';

    public function __construct(
        private readonly TemplateBlockLoss $templates,
        private readonly ContentLossSearch $searches,
        private readonly ContentLossTitles $titles,
        private readonly LiveContentLock $live,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /** For a waiting version, the check belongs in the transaction that writes the blocks. */
    public function assertConfirmed(ThemeReview $review, ConfirmedLoss $confirmed): void
    {
        $binding = $review->binding();
        try {
            $this->searches->assertConfirmed(
                $confirmed->search,
                $confirmed->byOwner,
                $review->userUuid,
                self::about($binding),
                $binding['loses']['visitors'],
            );
        } catch (ContentWouldDisappear $refusal) {
            throw new ContentToLookFor(fn (): ContentLoss => $this->searches->keep($refusal));
        }
    }

    /**
     * The blocks that each workspace draws now and would not after the change, by their templates alone.
     *
     * @param string $action what is done to the theme
     * @param string $name the theme that changes
     * @param ?string $dir the folder with the files it gets; null: it is deleted, or they are gone
     * @param list<WorkspaceEffect> $effects what the change does
     * @return array{visitors: array<string,list<string>>, inactive: array<string,list<string>>} workspace uuid ('' on
     *         a single site) => slugs; the second has the workspaces that are not active now
     */
    public function blocks(string $action, string $name, ?string $dir, array $effects): array
    {
        $isActive = static fn (WorkspaceEffect $effect): bool => $effect->workspace->active;
        $inactive = array_filter($effects, static fn (WorkspaceEffect $effect): bool => !$isActive($effect));
        if ($action === 'delete') {
            // One that visitors see is not deleted, so it never takes anything from them.
            return ['visitors' => [], 'inactive' => $this->templates->onChange($name, null, array_values($inactive))];
        }
        // A copy has an empty folder in the place of a linked one.
        $hasBlocks = $action !== 'duplicate' || !is_link("{$dir}/templates") && !is_link("{$dir}/templates/blocks");
        $lost = $dir === null ? [] : $this->templates->onChange($name, $dir, $effects, $hasBlocks);
        $resting = [];
        foreach ($inactive as $effect) {
            $resting[(string) $effect->workspace->uuid] = true;
        }
        return ['visitors' => array_diff_key($lost, $resting), 'inactive' => array_intersect_key($lost, $resting)];
    }

    /**
     * For a review: looks for what would be lost, for a few seconds.
     *
     * @param array<string,mixed> $binding the review's ({@see ThemeReview::binding()})
     * @param ?ContentLoss $found a search that was made a moment ago; it is taken where it is for the same change
     * @return ?ContentLoss null where visitors lose no block. It need not be complete
     * @throws \Thallo\Contracts\Themes\WorkspaceOutOfReach
     */
    public function lookFor(array $binding, ?ContentLoss $found = null): ?ContentLoss
    {
        $lost = $binding['loses']['visitors'];
        if ($lost === []) {
            return null;
        }
        $about = self::about($binding);
        return $found?->about === $about
            ? $found
            : $this->searches->start($binding['user'], $about, $lost, self::SECONDS_OF_A_REVIEW);
    }

    /**
     * Under the lock on theme changes, once the review is known to be as things are: the search to go by.
     *
     * @param ?string $hideBlocks the search whose list the owner has confirmed
     * @param ?ContentLoss $found what was found for this very confirmation, with nothing in it to ask about
     * @return ?ConfirmedLoss null where visitors lose no block
     * @throws ContentToLookFor where nothing complete is known, or what is has not been confirmed
     * @throws \Thallo\Contracts\Themes\WorkspaceOutOfReach by what that looks for
     */
    public function confirmed(ThemeReview $review, ?string $hideBlocks, ?ContentLoss $found): ?ConfirmedLoss
    {
        $binding = $review->binding();
        $lost = $binding['loses']['visitors'];
        if ($lost === []) {
            return null;
        }
        if ($found !== null) {
            return new ConfirmedLoss($found->search, false);
        }
        $user = $review->userUuid;
        $about = self::about($binding);
        // Without a confirmation, the review's own search may have found that there is nothing to ask.
        $search = $hideBlocks ?? $review->search;
        $known = $search === null ? null : $this->searches->find($search, $user);
        $known = $known?->about === $about ? $known : null;
        if ($known?->complete !== true || ($hideBlocks === null && $known->asks)) {
            throw new ContentToLookFor(fn (): ContentLoss
                => ($known === null ? null : $this->searches->resume($known->search, $user))
                    ?? $this->searches->start($user, $about, $lost));
        }
        return new ConfirmedLoss($known->search, $hideBlocks !== null);
    }

    /**
     * Makes the change while nobody publishes anything, if what was confirmed is still all there is. Every
     * publish on the server waits meanwhile, so the change is one rename.
     *
     * @param \Closure(): void $mayWrite the last thing before the change, after the look at the content: it throws
     *        where the workspaces or their blocks are not the ones that were reviewed
     * @param \Closure(): mixed $change
     * @return ?string for the owner, where the change was made and something may have been published in that moment
     * @throws ContentToLookFor
     * @throws \Thallo\Contracts\Themes\WorkspaceOutOfReach
     * @throws \Thallo\Contracts\Content\LiveContentBusy
     * @throws \Thallo\Contracts\Content\LiveContentLost
     */
    public function change(
        ThemeReview $review,
        ConfirmedLoss $confirmed,
        \Closure $mayWrite,
        \Closure $change,
    ): ?string {
        $wasLost = $isMade = false;
        try {
            $this->live->changeFilesWhileNobodyWrites(
                function () use ($review, $confirmed, $mayWrite): void {
                    $this->assertConfirmed($review, $confirmed);
                    $mayWrite();
                },
                static function () use ($change, &$isMade): void {
                    $change();
                    $isMade = true;
                },
                static function () use (&$wasLost): void {
                    $wasLost = true;
                },
            );
        } catch (\Throwable $e) {
            if (!$isMade) {
                throw $e;
            }
            // It stands: whoever was told that it failed would clear away the files that visitors get by now.
            $wasLost = true;
        }
        if ($wasLost) {
            ThemeLog::warning($this->logger, "The theme {$review->destination} was changed, and the lock that kept "
                . 'content from being published meanwhile was lost. What was published in that moment may have '
                . 'blocks that the theme does not show.');
        }
        return $wasLost ? self::MAY_BE_HIDDEN : null;
    }

    /**
     * For a terminal, which has no other request to go on with: to the end, whatever it takes.
     *
     * @param \Closure(int): void $progress is told how far it has come, 0–100, each time it goes on
     * @return ?ContentLoss null where the search is not there any more
     */
    public function toTheEnd(ContentLoss $loss, string $user, \Closure $progress): ?ContentLoss
    {
        while ($loss !== null && !$loss->complete) {
            $progress($loss->progress);
            $loss = $this->searches->resume($loss->search, $user);
        }
        return $loss;
    }

    /**
     * For a terminal: every place of a complete search, in every workspace.
     *
     * @return \Generator<int, array<string,mixed>> as the rows of {@see ContentLoss} are, with their titles; fewer
     *         than its totals say where some cannot be read any more
     */
    public function places(ContentLoss $loss, string $user): \Generator
    {
        $all = array_sum($loss->totals);
        for ($at = 0; $at < $all; $at += self::ROWS) {
            // Gone where it is more than an hour old or a workspace changed: {@see ThemeReviews::placesHidden()}.
            $page = $this->searches->find($loss->search, $user, $at, self::ROWS);
            yield from $page === null ? [] : $this->titles->forTerminal($page)->rows;
        }
    }

    /**
     * What is confirmed, so that it counts for nothing else: the theme, the files it gets and the blocks. A new
     * review of the same change goes on with the same search.
     *
     * @param array<string,mixed> $binding
     */
    private static function about(array $binding): string
    {
        $files = $binding['upload'] ?? $binding['source'];
        return json_encode([
            'change the files of a theme',
            $binding['action'],
            $binding['destination'],
            $files['files'] ?? null,
            $binding['loses']['visitors'],
        ], JSON_THROW_ON_ERROR);
    }
}
