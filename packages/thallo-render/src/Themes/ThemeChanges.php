<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Glueful\Events\EventService;
use Psr\Log\LoggerInterface;
use Thallo\Contracts\Settings\ThemeChanged;
use Thallo\Contracts\ThemeBlocks\ThemeChoicePlan;
use Thallo\Contracts\Themes\ContentLoss;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Contracts\Themes\ThemeFilesChanged;
use Thallo\Contracts\Themes\WorkspaceOutOfReach;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Check\CheckTime;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\Store\DeletedFolder;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeCleanup;
use Thallo\Render\Themes\Store\ThemeCopy;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeFilesNeeded;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeLog;
use Thallo\Render\Themes\Store\ThemePlacement;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\Store\ThemeRights;

/**
 * Makes the change that an owner has reviewed and confirmed ({@see ThemeReviews}).
 *
 * The files are copied before the lock on theme changes is taken. Everything that the change depends on is
 * then read under it: the review's facts, the copy against the files that were reviewed, who uses the
 * name, and the checks. Where blocks change, the database commit makes the waiting version live.
 * Otherwise one rename is the change itself: of the folder for a copy, and of the theme's record
 * for all else. Restore copies nothing, its record only names the previous version again. Delete's record says
 * that the theme is deleted, and what goes after it is {@see ThemeCleanup::finishDeleting()}'s. Until then the
 * site is as it was, whatever goes wrong, and from then on the change stands, whatever goes wrong after it.
 *
 * Where visitors would lose content, that rename is made while nobody can publish any, and only if the owner has
 * confirmed all of it ({@see HiddenContent}).
 */
final class ThemeChanges
{
    /** Who confirms from a terminal, in place of a user's uuid. */
    public const TERMINAL = 'cli';

    /** PHP's own limit, where it is lower: both checks may take their full time, and copying comes on top. */
    private const SECONDS_OF_PHP = 120;

    /** What was done, for the event and the log. */
    private const DONE = [
        'install' => 'installed',
        'duplicate' => 'duplicated',
        'replace' => 'replaced',
        'restore' => 'restored',
        'delete' => 'deleted',
    ];

    /** The most names or problems that a message itself has; the list has them all. */
    private const MOST_IN_MESSAGE = 5;
    private const MOST_IN_LIST = 500;

    private readonly string $themesDir;
    private readonly ThemePlacement $placement;

    /** @var (\Closure(string): void)|null */
    private readonly ?\Closure $step;

    /**
     * @param float $seconds how long the checks under the lock may take together
     * @param ?callable(string): void $step is told the name of each step when it is done, for tests
     */
    public function __construct(
        string $themesDir,
        private readonly ThemeIncoming $incoming,
        private readonly ThemeUploads $uploads,
        private readonly ThemeReviews $reviews,
        private readonly ThemeResolver $themes,
        private readonly ThemeUsage $usage,
        private readonly ThemeCheck $check,
        private readonly OverrideCheck $overrides,
        private readonly ThemeCleanup $cleanup,
        private readonly ThemeChangeLock $lock,
        private readonly EventService $events,
        private readonly ?LoggerInterface $logger = null,
        private readonly float $seconds = 20.0,
        ?callable $step = null,
        private readonly ?ThemeConfirmations $confirmations = null,
    ) {
        $this->themesDir = rtrim($themesDir, '/');
        $this->step = $step === null ? null : $step(...);
        $this->placement = new ThemePlacement($this->themesDir, $themes, $lock, $this->step(...));
    }

    /**
     * Installs the reviewed upload.
     *
     * @param string $token the review's
     * @param string $userUuid whose review it is; {@see TERMINAL} there
     * @param bool $live whether it may be live at once where its name is chosen already
     * @param ?string $hideBlocks the search whose list of content was confirmed, where visitors would lose some
     * @throws ThemeChangeRefused
     * @throws \Thallo\Contracts\Themes\ThemeChangeBusy
     * @throws ThemeChangeLockUnavailable
     * @throws \Thallo\Contracts\Themes\ThemeChangeLockLost
     * @throws \Thallo\Contracts\Content\LiveContentBusy
     * @throws \Thallo\Contracts\Content\LiveContentLost
     */
    public function install(string $token, string $userUuid, bool $live, ?string $hideBlocks = null): ResolvedTheme
    {
        return $this->useUpload('install', $token, $userUuid, $live, $hideBlocks);
    }

    /**
     * Puts the reviewed upload in the place of a theme that is there. The version served until now stays, to
     * go back to, and a hand-copied folder stays for good.
     *
     * @param string $token the review's
     * @param string $userUuid whose review it is; {@see TERMINAL} there
     * @param bool $live whether visitors may get it at once, where the theme is live or would be once it works
     * @param ?string $hideBlocks the search whose list of content was confirmed, where visitors would lose some
     * @throws ThemeChangeRefused
     * @throws \Thallo\Contracts\Themes\ThemeChangeBusy
     * @throws ThemeChangeLockUnavailable
     * @throws \Thallo\Contracts\Themes\ThemeChangeLockLost
     * @throws \Thallo\Contracts\Content\LiveContentBusy
     * @throws \Thallo\Contracts\Content\LiveContentLost
     */
    public function replace(string $token, string $userUuid, bool $live, ?string $hideBlocks = null): ResolvedTheme
    {
        return $this->useUpload('replace', $token, $userUuid, $live, $hideBlocks);
    }

    /**
     * Goes back to the previous version of a theme. The one served until now is then the previous one, so
     * doing it again undoes it.
     *
     * @param string $token the review's
     * @param string $userUuid whose review it is; {@see TERMINAL} there
     * @param bool $live whether visitors may get it at once, where the theme is live or would be once it works
     * @param ?string $hideBlocks the search whose list of content was confirmed, where visitors would lose some
     * @throws ThemeChangeRefused
     * @throws \Thallo\Contracts\Themes\ThemeChangeBusy
     * @throws ThemeChangeLockUnavailable
     * @throws \Thallo\Contracts\Themes\ThemeChangeLockLost
     * @throws \Thallo\Contracts\Content\LiveContentBusy
     * @throws \Thallo\Contracts\Content\LiveContentLost
     */
    public function restore(string $token, string $userUuid, bool $live, ?string $hideBlocks = null): ResolvedTheme
    {
        $review = $this->find($token, $userUuid, 'restore');
        $this->step('found');
        try {
            return $this->withWhatItHides($review, fn (?ContentLoss $found): ResolvedTheme
                => $this->lock->exclusive(fn () => $this->restoreNow($review, $live, $hideBlocks, $found)));
        } finally {
            $this->incoming->tidy();
        }
    }

    /**
     * Deletes a theme for good, with every version of it and its hand-copied folder. One that anybody shows is
     * refused, and so is one that another theme has a part of itself in. Its edits in the Theme editor are
     * switched off in every workspace, and their versions stay.
     *
     * From the moment its record says so the theme is gone for everybody. What cannot be done after that is
     * done by the next change of a theme.
     *
     * @param string $token the review's
     * @param string $userUuid whose review it is; {@see TERMINAL} there
     * @return ?string for the owner: that some of its files are on the server still, and why; null: none are
     * @throws ThemeChangeRefused
     * @throws \Thallo\Contracts\Themes\ThemeChangeBusy
     * @throws ThemeChangeLockUnavailable
     * @throws \Thallo\Contracts\Themes\ThemeChangeLockLost
     */
    public function delete(string $token, string $userUuid): ?string
    {
        $review = $this->find($token, $userUuid, 'delete');
        $this->step('found');
        try {
            return $this->lock->exclusive(fn (): ?string => $this->deleteNow($review));
        } finally {
            $this->incoming->tidy();
        }
    }

    /** @param 'install'|'replace' $action */
    private function useUpload(
        string $action,
        string $token,
        string $userUuid,
        bool $live,
        ?string $hideBlocks,
    ): ResolvedTheme {
        $review = $this->find($token, $userUuid, $action);
        $from = fn (): ?string => $this->uploads->dir((string) $review->upload, $review->userUuid);
        return $this->withWhatItHides($review, function (?ContentLoss $found) use (
            $review,
            $from,
            $live,
            $hideBlocks,
        ): ResolvedTheme {
            $copy = $this->copy($review, $from);
            try {
                return $this->lock->exclusive(
                    fn (): ResolvedTheme => $this->useUploadNow($review, $copy, $from, $live, $hideBlocks, $found),
                );
            } finally {
                $copy->remove();
                $this->incoming->tidy();
            }
        });
    }

    /**
     * Copies the reviewed theme to themes/{name}/.
     *
     * Where the database cannot give the lock at all, such as at a host's limit on connections, it is made
     * without it, as it always was there; but only where nobody uses the name, since nobody could then be
     * kept from changing what was confirmed. Two at once still make one theme: neither replaces what is
     * there.
     *
     * @param string $token the review's
     * @param string $userUuid whose review it is; {@see TERMINAL} there
     * @param bool $live whether it may be live at once where its name is chosen already
     * @param ?string $hideBlocks the search whose list of content was confirmed, where visitors would lose some
     * @throws ThemeChangeRefused
     * @throws \Thallo\Contracts\Themes\ThemeChangeBusy
     * @throws \Thallo\Contracts\Themes\ThemeChangeLockLost
     * @throws \Thallo\Contracts\Content\LiveContentBusy
     * @throws \Thallo\Contracts\Content\LiveContentLost
     */
    public function duplicate(string $token, string $userUuid, bool $live, ?string $hideBlocks = null): ResolvedTheme
    {
        $review = $this->find($token, $userUuid, 'duplicate');
        $from = fn (): ?string => $this->sourceOf($review);
        return $this->withWhatItHides($review, function (?ContentLoss $found) use (
            $review,
            $from,
            $live,
            $hideBlocks,
        ): ResolvedTheme {
            $copy = $this->copy($review, $from);
            try {
                return $this->lock->exclusive(
                    fn (): ResolvedTheme => $this->duplicateNow($review, $copy, $from, $live, $hideBlocks, $found),
                );
            } catch (ThemeChangeLockUnavailable) {
                return $this->duplicateWithoutTheLock($review, $copy, $from);
            } finally {
                $copy->remove();
                $this->incoming->tidy();
            }
        });
    }

    /**
     * Makes the change, and looks for the content that visitors would lose where that is not known: after the lock
     * on theme changes was released, since it takes seconds. Where it finds nothing that visitors see, the change
     * is made all over again, once.
     *
     * @param \Closure(?ContentLoss): ResolvedTheme $change gets what was found for this very confirmation
     * @throws ThemeChangeRefused
     */
    private function withWhatItHides(ThemeReview $review, \Closure $change): ResolvedTheme
    {
        $found = null;
        while (true) {
            try {
                try {
                    return $change($found);
                } catch (ContentToLookFor $e) {
                    $loss = ($e->search)();
                }
            } catch (WorkspaceOutOfReach) {
                throw $this->changed($review, 'A workspace that uses this theme has changed since you opened this '
                    . 'review.');
            }
            if ($found !== null || !$loss->complete || $loss->asks) {
                throw $this->wouldHide($review, $loss);
            }
            $found = $loss;
        }
    }

    private function wouldHide(ThemeReview $review, ContentLoss $loss): ThemeChangeRefused
    {
        $blocks = array_values($loss->blocks);
        $seen = $loss->totals['seen'];
        $message = match (true) {
            !$loss->complete => 'Thallo is still looking for content that this theme would hide. Nothing was changed '
                . 'yet.',
            $loss->asks => 'Visitors would lose content in ' . $seen . ($seen === 1 ? ' place' : ' places')
                . ', because this theme does not show these blocks: ' . self::listed($blocks) . '. Nothing was changed '
                . 'yet.',
            default => 'Content was changed meanwhile, so nothing was changed. Try again.',
        };
        return new ThemeChangeRefused(ThemeChangeRefused::WOULD_HIDE, $message, $blocks, $review, loss: $loss);
    }

    /**
     * Makes the change, which is one rename, if what it takes from visitors is still what was confirmed.
     *
     * @param ?ConfirmedLoss $confirmed null: visitors lose nothing, and nobody who publishes has to wait
     * @param \Closure(): mixed $change
     * @return ?string what its owner should know of it
     */
    private function commit(
        ThemeReview $review,
        ?ConfirmedLoss $confirmed,
        \Closure $change,
        ?ThemeGoingLivePlan $blocks = null,
        ?\Closure $note = null,
    ): ?string {
        $isAsReviewed = function () use ($review): void {
            if (!$this->reviews->losesTheSame($review)) {
                throw $this->changed($review, 'The blocks that visitors would no longer see are not the ones they were '
                    . 'when you opened this review.');
            }
        };
        if ($blocks?->needsDatabase()) {
            $check = function () use ($review, $confirmed, $isAsReviewed): void {
                if ($confirmed !== null) {
                    $this->reviews->hidden->assertConfirmed($review, $confirmed);
                }
                $isAsReviewed();
            };
            return $this->reviews->goingLive->commit($blocks, $review, $confirmed, $note, $check, $this->step(...));
        }
        if ($confirmed === null) {
            $isAsReviewed();
            $this->lock->assertHeld();
            $change();
            return null;
        }
        $mayWrite = function () use ($isAsReviewed): void {
            $this->step('confirmed');
            $isAsReviewed();
            $this->lock->assertHeld();
        };
        return $this->reviews->hidden?->change($review, $confirmed, $mayWrite, $change);
    }

    /** @param list<WorkspaceEffect> $effects */
    private function blocksOf(ThemeReview $review, string $dir, array $effects): ThemeGoingLivePlan
    {
        $plan = $this->reviews->goingLive?->plan($review->destination, $dir, $effects, $review->action)
            ?? new ThemeGoingLivePlan();
        if ($plan->liveDuplicate) {
            throw $this->refused($review, ThemeChangeRefused::LIVE, ThemeGoingLive::DUPLICATE);
        }
        if ($plan->conflicts !== []) {
            $list = array_map(ThemeChoicePlan::explain(...), $plan->conflicts);
            throw $this->refused($review, ThemeChangeRefused::CONFLICT, implode(' ', $list), $list);
        }
        if (($review->binding()['block_marks'] ?? []) !== $plan->marks()) {
            throw $this->changed($review, 'The blocks changed since you opened this review.');
        }
        return $plan;
    }

    /** @param \Closure(): ?string $from */
    private function useUploadNow(
        ThemeReview $review,
        ThemeCopy $copy,
        \Closure $from,
        bool $live,
        ?string $hideBlocks,
        ?ContentLoss $found,
    ): ResolvedTheme {
        $this->clearAway();
        $effects = $this->compare($review, $copy, $from, $live);
        $time = new CheckTime($this->seconds);
        $problems = $this->check->check($copy->dir, $review->destination, $time)->problems;
        $this->refuseProblems($review, $copy->dir, $problems);
        $this->refuseConflicts($review, $copy->dir, $effects, $time);
        $blocks = $this->blocksOf($review, $copy->dir, $effects);
        $this->refuseUnlessInstallable($review);
        // It is this copy that was checked.
        $this->refuseUnlessTrue($review, $copy, $from);
        $confirmed = $this->reviews->hidden?->confirmed($review, $hideBlocks, $found);
        $this->step('checked');
        $theme = $this->putInstalled($review, $copy, $confirmed, $blocks);
        $this->step('recorded');
        $this->finish($review, $theme, $effects);
        return $theme;
    }

    /**
     * An installed version is held to what an upload is. A hand-copied folder only has to load, as it did
     * before it was replaced ({@see ThemeReviews::restore()}).
     */
    private function restoreNow(
        ThemeReview $review,
        bool $live,
        ?string $hideBlocks,
        ?ContentLoss $found,
    ): ResolvedTheme {
        $this->clearAway();
        $effects = $this->compare($review, null, null, $live);
        $name = $review->destination;
        $previous = $this->themes->previous($name)
            ?? throw $this->changed($review, "The previous version of \"{$name}\" is no longer there.");
        $time = new CheckTime($this->seconds);
        $this->refuseProblems($review, $previous->dir, $previous->source === 'folder'
            ? array_merge(...array_values($this->check->stops($previous->dir, $name)))
            : $this->check->check($previous->dir, $name, $time)->problems);
        $this->refuseConflicts($review, $previous->dir, $effects, $time);
        // A hand-copied version can come back without the parts the review left out.
        $omitted = false;
        if ($previous->source === 'folder' && is_dir($previous->dir . '/blocks')) {
            $checked = $this->check->check($previous->dir, $name, $time);
            if ($checked->tookTooLong) {
                throw $this->changed($review, 'Could not check the theme blocks in time.');
            }
            $omitted = $checked->partsOmitted;
        }
        $blocks = $this->blocksOf($review, $previous->dir, $omitted ? [] : $effects);
        $this->refuseUnlessInstallable($review);
        $confirmed = $this->reviews->hidden?->confirmed($review, $hideBlocks, $found);
        $this->step('checked');
        $record = $this->recordAsReviewed($review)->restored();
        try {
            $notice = $this->commit(
                $review,
                $confirmed,
                fn () => (new ThemeRecords($this->themesDir))->write($record),
                $blocks,
                fn () => $this->placement->note($record, false),
            );
        } catch (\RuntimeException $e) {
            throw $this->orUnwritable($review, $e);
        }
        $this->step('recorded');
        // Not asked of the resolver: nothing may fail any more.
        $theme = new ResolvedTheme(
            $previous->name,
            $previous->dir,
            $record->revision,
            $previous->version,
            $previous->source,
            $notice,
        );
        $this->finish($review, $theme, $effects);
        return $theme;
    }

    /** @return ?string {@see delete()} */
    private function deleteNow(ThemeReview $review): ?string
    {
        $this->clearAway();
        $name = $review->destination;
        $why = $this->reviews->changedSince($review);
        if ($why !== null) {
            throw $this->isDeleted($name)
                ? $this->refused(
                    $review,
                    ThemeChangeRefused::TAKEN,
                    "\"{$name}\" is deleted already. There is nothing left to do.",
                )
                : $this->changed($review, $why);
        }
        // As it says of the same facts that were just read again.
        $inUse = $review->toArray()['in_use'];
        if ($inUse !== []) {
            $more = count($inUse) - self::MOST_IN_MESSAGE;
            throw $this->refused(
                $review,
                ThemeChangeRefused::IN_USE,
                "\"{$name}\" is in use, so it was not deleted. "
                    . implode(' ', array_slice($inUse, 0, self::MOST_IN_MESSAGE))
                    . ($more > 0 ? " And {$more} more." : ''),
                $inUse,
            );
        }
        $folder = null;
        foreach (array_keys(ThemeReviewFacts::foldersIn($review->binding())) as $entry) {
            $folder = (string) $entry;
            $stays = ThemeRights::whyNotRemovable("{$this->themesDir}/{$entry}");
            if ($stays !== null) {
                $isCommand = $review->userUuid === self::TERMINAL;
                throw ThemeChangeRefused::notRemovable($this->themesDir, $stays, $isCommand, $review);
            }
        }
        $this->step('checked');
        $record = $this->recordAsReviewed($review);
        $this->lock->assertHeld();
        $own = $folder === null ? null : new DeletedFolder($this->themesDir, $folder);
        $link = null;
        try {
            $link = $own?->link();
            $record = $record->markDeleted($folder === null ? null : ['name' => $folder, 'link' => $link]);
            $link !== null ?: $own?->mark($record->revision);
            $this->step('named');
            $this->lock->assertHeld();
            (new ThemeRecords($this->themesDir))->write($record);
        } catch (\RuntimeException $e) {
            $link !== null ?: $own?->unmark();
            throw $this->orUnwritable($review, $e);
        }
        $this->step('recorded');
        // What was read for an inactive workspace that chose it holds a lease on its version.
        $this->themes->forget();
        try {
            $this->cleanup->finishDeleting($name, $this->step(...));
            $left = !$this->cleanup->hasFilesOf($name) ? null
                : 'Some of its files are still on the server: a page or a job is reading them, or they cannot be '
                    . 'removed. A later change of a theme tries again.';
        } catch (\Throwable $e) {
            ThemeLog::error($this->logger, "The theme {$name} was deleted, and what is left of it is removed at the "
                . "next change of a theme: {$e->getMessage()}");
            $left = ($e instanceof ThemeFilesNeeded
                ? 'Its files are still on the server, because others may need them by now. '
                    . implode(' ', array_slice($e->by, 0, self::MOST_IN_MESSAGE)) . ' Once that has changed, the next '
                    . 'change of a theme removes them.'
                : 'Not everything of it could be cleared away on the server yet. The next change of a theme tries '
                    . 'again.') . ' Until then no other theme can have its name.';
        }
        $this->finish($review, null, [], $left);
        return $left;
    }

    /** Gone, or deleted and still being cleared away. Its folder may have capitals in its name. */
    private function isDeleted(string $name): bool
    {
        try {
            return !in_array($name, array_map(strtolower(...), $this->themes->names()), true);
        } catch (ThemeConfigError) {
            return false;
        }
    }

    /**
     * The check is the one for a theme that the site has already: only what would keep it from being used
     * stops it ({@see ThemeReviews::duplicate()}). So it is the source that is checked, which has the files
     * that were reviewed. The copy may have less, an empty folder for a linked one, and has to work only
     * where visitors get it at once.
     *
     * @param \Closure(): ?string $from
     */
    private function duplicateNow(
        ThemeReview $review,
        ThemeCopy $copy,
        \Closure $from,
        bool $live,
        ?string $hideBlocks,
        ?ContentLoss $found,
    ): ResolvedTheme {
        $this->clearAway();
        $effects = $this->compare($review, $copy, $from, $live);
        $this->checkSource($review, $copy, $from, $effects);
        $this->blocksOf($review, $copy->dir, $effects);
        $this->refuseUnlessInstallable($review);
        $confirmed = $this->reviews->hidden?->confirmed($review, $hideBlocks, $found);
        $this->step('checked');
        $theme = $this->putFolder(
            $review,
            $copy,
            fn (\Closure $change): ?string => $this->commit($review, $confirmed, $change),
        );
        $this->step('placed');
        $this->finish($review, $theme, $effects);
        return $theme;
    }

    /**
     * It is refused wherever anybody would get the copy, so visitors can lose nothing by it.
     *
     * @param \Closure(): ?string $from
     */
    private function duplicateWithoutTheLock(ThemeReview $review, ThemeCopy $copy, \Closure $from): ResolvedTheme
    {
        try {
            $this->checkSource($review, $copy, $from, []);
            // Last, so that as little as possible can change between this and the rename.
            $this->themes->forget();
            $this->compare($review, $copy, $from, false);
            $this->refuseUnlessInstallable($review);
            $this->step('checked');
            $theme = $this->putFolder($review, $copy, static fn (\Closure $change): ?string => $change());
        } catch (ThemeChangeRefused $e) {
            // Neither of these has to do with the lock, and another name would not help.
            if ($e->reason === ThemeChangeRefused::UNWRITABLE || $this->isDoneAlready($review, $copy)) {
                throw $e;
            }
            throw new ThemeChangeRefused(
                $e->reason,
                $e->getMessage() . ' The server could also not keep other theme changes out just now, so try '
                    . 'another name, or try again later.',
                $e->list,
                $review,
                $e,
            );
        }
        $this->step('placed');
        $this->finish($review, $theme, []);
        $this->themes->forget();
        return $theme;
    }

    private function find(string $token, string $userUuid, string $action): ThemeReview
    {
        self::takeTime();
        return $this->reviews->find($token, $userUuid, $action) ?? throw new ThemeChangeRefused(
            ThemeChangeRefused::CHANGED,
            'This review is no longer valid: it was used already, or it is more than an hour old. If you have just '
                . match ($action) {
                    'delete' => 'confirmed it, the theme may be gone already: look for it first. If it is still '
                        . 'there, start again.',
                    'replace', 'restore' => 'confirmed it, the theme may have changed already: look at it first. If '
                        . 'it has not, start again.',
                    default => 'confirmed it, the theme may be there: look for it first. If it is not, start again.',
                },
        );
    }

    /** Where PHP would stop it sooner; where that may not be set, it stays. */
    public static function takeTime(): void
    {
        $limit = (int) ini_get('max_execution_time');
        if ($limit > 0 && $limit < self::SECONDS_OF_PHP && function_exists('set_time_limit')) {
            @set_time_limit(self::SECONDS_OF_PHP);
        }
    }

    /**
     * @param \Closure(): ?string $from
     * @throws ThemeChangeRefused
     */
    private function copy(ThemeReview $review, \Closure $from): ThemeCopy
    {
        $this->themes->forget();
        $dir = $from() ?? throw $this->gone($review);
        try {
            $copy = $review->upload !== null
                ? ThemeCopy::ofUpload($this->incoming, $dir, $review->destination)
                : ThemeCopy::ofTheme($this->incoming, $dir, (string) $review->source, $review->destination);
        } catch (\InvalidArgumentException $e) {
            throw $this->refused($review, ThemeChangeRefused::PROBLEMS, $e->getMessage(), previous: $e);
        } catch (\RuntimeException $e) {
            $from() ?? throw $this->gone($review);
            $this->refuseUnlessReadable($review, $dir);
            throw $this->unwritable($review, $e);
        }
        try {
            $this->step('copied');
        } catch (\Throwable $e) {
            $copy->remove();
            throw $e;
        }
        return $copy;
    }

    /** What was to be copied is not there, or no more: the same confirmation, sent twice, may have taken it. */
    private function gone(ThemeReview $review): ThemeChangeRefused
    {
        $this->find($review->token, $review->userUuid, $review->action);
        return $this->changed($review, $review->upload !== null
            ? 'The upload is no longer there. Upload the theme again.'
            : "\"{$review->source}\" is no longer there, or cannot be read.");
    }

    /** A copy that failed may have failed over what is to be copied: a link that leads nowhere, say. */
    private function refuseUnlessReadable(ThemeReview $review, string $dir): void
    {
        try {
            ThemeFiles::fingerprints($dir);
        } catch (\RuntimeException $e) {
            $why = ThemeText::plain($e->getMessage(), [$dir]);
            throw $this->refused(
                $review,
                ThemeChangeRefused::PROBLEMS,
                'Not all of the theme can be copied: ' . $why,
                [$why],
                $e,
            );
        }
    }

    /** What earlier changes left, so that a name they had is free. */
    private function clearAway(): void
    {
        $this->step('locked');
        $this->cleanup->run();
        $this->step('cleaned');
    }

    /**
     * Everything that was confirmed, as it is now.
     *
     * @param ?ThemeCopy $copy null where nothing is copied, and then so is the next
     * @param ?\Closure(): ?string $from
     * @return list<WorkspaceEffect> where the theme is live from now on
     * @throws ThemeChangeRefused
     */
    private function compare(ThemeReview $review, ?ThemeCopy $copy, ?\Closure $from, bool $live): array
    {
        $name = $review->destination;
        $why = $this->reviews->changedSince($review);
        if ($why !== null) {
            $this->refuseIfDoneAlready($review, $copy);
            throw $this->changed($review, $why);
        }
        if ($copy !== null && $from !== null) {
            $this->refuseUnlessTrue($review, $copy, $from);
        }
        // As it says of the same facts that were just read again.
        $taken = $review->toArray()['taken'];
        if ($taken !== null) {
            throw $this->refused($review, ThemeChangeRefused::TAKEN, $taken);
        }
        if ($review->source !== null && $this->hasRecord($name)) {
            throw $this->refused(
                $review,
                ThemeChangeRefused::TAKEN,
                "\"{$name}\" was deleted and is still being cleared away. Choose another name.",
            );
        }
        $effects = $this->usage->effects($name, true);
        if (!$live) {
            self::isNew($review)
                ? $this->refuseIfInUse($review, $effects)
                : $this->refuseIfLive($review, $effects);
        }
        return $effects;
    }

    /** @param \Closure(): ?string $from */
    private function refuseUnlessTrue(ThemeReview $review, ThemeCopy $copy, \Closure $from): void
    {
        $dir = $from();
        $files = $review->binding()[$review->upload !== null ? 'upload' : 'source']['files'];
        if ($dir === null || !$copy->isTrueTo($dir, $files)) {
            throw $this->changed($review, 'The files of the theme were changed while they were being copied.');
        }
    }

    /**
     * Somebody who sends a confirmation again, because the answer to the first never came, has their theme.
     */
    private function refuseIfDoneAlready(ThemeReview $review, ?ThemeCopy $copy): void
    {
        if ($this->isDoneAlready($review, $copy)) {
            $this->reviews->used($review);
            try {
                $this->letUploadGo($review);
            } catch (\RuntimeException) {
                // It goes when its hour is over.
            }
            throw $this->refused(
                $review,
                ThemeChangeRefused::TAKEN,
                "\"{$review->destination}\" is there already, with exactly the files you reviewed. "
                    . 'There is nothing left to do.',
            );
        }
    }

    /**
     * Whether the name was free at the review, or had another version, and now has a theme with the very files
     * of this copy. Without a copy it is those of the previous version that was reviewed.
     */
    private function isDoneAlready(ThemeReview $review, ?ThemeCopy $copy): bool
    {
        ['there' => $was, 'source' => $source] = $review->binding();
        if (self::isNew($review) && ($was['revision'] !== 'absent' || $was['folders'] !== [])) {
            return false;
        }
        try {
            $theme = $this->themes->resolve($review->destination);
            if ($theme === null || (!self::isNew($review) && ($theme->revision ?? 'absent') === $was['revision'])) {
                return false;
            }
            return $copy !== null
                ? $copy->isSameAs($theme->dir)
                : ($theme->version ?? ThemeRecord::FOLDER) === $source['name']
                    && ThemeFiles::fingerprint($theme->dir, true) === $source['files'];
        } catch (ThemeConfigError | \RuntimeException) {
            return false;
        }
    }

    /** Whether it makes a theme. The others change one that is there. */
    private static function isNew(ThemeReview $review): bool
    {
        return $review->action === 'install' || $review->action === 'duplicate';
    }

    private function hasRecord(string $name): bool
    {
        try {
            return $this->themes->hasRecord($name);
        } catch (ThemeConfigError) {
            return true;
        }
    }

    /**
     * Nobody makes a theme live by giving it a name. One that only a workspace uses which is not active now
     * counts as well: it would come back on it.
     *
     * @param list<WorkspaceEffect> $effects
     */
    private function refuseIfInUse(ThemeReview $review, array $effects): void
    {
        $name = $review->destination;
        $users = [];
        foreach ($this->usage->of($name) as $use) {
            if ($use->chose) {
                $users[(string) $use->uuid] = $use;
            }
        }
        $isRenderTheme = $this->usage->isRenderTheme($name);
        if ($users === [] && !$isRenderTheme && $effects === []) {
            return;
        }
        $said = $users === [] ? [] : ['it is the chosen theme of ' . self::listed(array_map(
            self::called(...),
            array_values($users),
        ))];
        if ($isRenderTheme) {
            $said[] = 'RENDER_THEME names it on the server';
        }
        foreach ($effects as $effect) {
            $users[(string) $effect->workspace->uuid] ??= $effect->workspace;
        }
        throw $this->refused(
            $review,
            ThemeChangeRefused::LIVE,
            "\"{$name}\" is in use: " . implode(', and ', $said)
                . '. The new theme would be live there at once. Choose another name.',
            array_map(self::called(...), array_values($users)),
        );
    }

    /**
     * Where the theme is live, or is again once it works, visitors get the other version at once.
     *
     * @param list<WorkspaceEffect> $effects
     */
    private function refuseIfLive(ThemeReview $review, array $effects): void
    {
        if ($effects === []) {
            return;
        }
        $where = array_map(static fn (WorkspaceEffect $effect): string => self::called($effect->workspace), $effects);
        throw $this->refused(
            $review,
            ThemeChangeRefused::LIVE,
            'This would change at once what visitors see on ' . self::listed($where)
                . ', and that was not confirmed. Nothing was changed.',
            $where,
        );
    }

    private static function called(WorkspaceUse $use): string
    {
        $name = $use->name === null ? 'this site' : '"' . ThemeText::plain($use->name) . '"';
        return $use->active ? $name : "{$name} (not active now)";
    }

    /** @param list<string> $names */
    private static function listed(array $names): string
    {
        $more = count($names) - self::MOST_IN_MESSAGE;
        return implode(', ', array_slice($names, 0, self::MOST_IN_MESSAGE)) . ($more > 0 ? " and {$more} more" : '');
    }

    /**
     * @param \Closure(): ?string $from
     * @param list<WorkspaceEffect> $effects
     */
    private function checkSource(ThemeReview $review, ThemeCopy $copy, \Closure $from, array $effects): void
    {
        // Nothing was ever asked of the shipped one. One that is gone by now is refused as changed.
        $source = $review->source === 'default' ? null : $from();
        $checks = [
            ...($source === null ? [] : [$this->check->stops($source, $review->source)]),
            ...($effects === [] ? [] : [$this->check->stops($copy->dir, $review->destination)]),
        ];
        foreach ($checks as ['stops' => $stops, 'unread' => $unread]) {
            $this->refuseProblems($review, $copy->dir, [...$stops, ...$unread]);
        }
        $this->refuseConflicts($review, $copy->dir, $effects, new CheckTime($this->seconds));
    }

    /** @param list<ThemeProblem> $problems */
    private function refuseProblems(ThemeReview $review, string $dir, array $problems): void
    {
        $list = [];
        foreach (array_slice($problems, 0, self::MOST_IN_LIST) as $problem) {
            $list[] = $this->saidOf($dir, $problem);
        }
        if ($list !== []) {
            throw $this->refused(
                $review,
                ThemeChangeRefused::PROBLEMS,
                "The theme has problems, so nothing was changed. The first: {$list[0]}",
                $list,
            );
        }
    }

    /**
     * Only an edit in a workspace that ends on the theme can refuse it, so with none there is nothing to
     * look for. One that there is no time for refuses it too.
     *
     * @param list<WorkspaceEffect> $effects
     */
    private function refuseConflicts(ThemeReview $review, string $dir, array $effects, CheckTime $time): void
    {
        $name = $review->destination;
        $list = [];
        foreach ($effects === [] ? [] : $this->overrides->against($dir, $name, $effects, $time) as $conflict) {
            if ($conflict->refuses && count($list) < self::MOST_IN_LIST) {
                $list[] = $this->saidOf($dir, $conflict->problem) . ' (in ' . self::called($conflict->workspace) . ')';
            }
        }
        if ($list !== []) {
            throw $this->refused(
                $review,
                ThemeChangeRefused::CONFLICT,
                "What was changed for \"{$name}\" in the Theme editor does not work with this theme, so nothing was "
                    . "changed. The first: {$list[0]}",
                $list,
            );
        }
    }

    /** What stood in its way at the review was confirmed by nobody, also where nothing is found now. */
    private function refuseUnlessInstallable(ThemeReview $review): void
    {
        if (!$review->installable()) {
            throw $this->changed($review, 'The theme could not be used when you opened this review.');
        }
    }

    private function saidOf(string $dir, ThemeProblem $problem): string
    {
        return ThemeText::plain(
            "{$problem->file}, line {$problem->line}: {$problem->message}",
            [$dir, $this->themesDir],
        );
    }

    private function putInstalled(
        ThemeReview $review,
        ThemeCopy $copy,
        ?ConfirmedLoss $confirmed,
        ThemeGoingLivePlan $blocks,
    ): ResolvedTheme {
        $name = $review->destination;
        $record = fn (string $version): ThemeRecord => $review->action === 'install'
            ? ThemeRecord::installed($name, $version)
            : $this->replacedBy($review, $version);
        try {
            return $this->placement->put(
                $copy,
                $name,
                $record,
                fn (\Closure $write, \Closure $note): ?string =>
                    $this->commit($review, $confirmed, $write, $blocks, $note),
            );
        } catch (\Throwable $e) {
            throw $this->orUnwritable($review, $e);
        }
    }

    /** What can be gone back to is what the review said, which {@see recordAsReviewed()} has just compared. */
    private function replacedBy(ThemeReview $review, string $version): ThemeRecord
    {
        $record = $this->recordAsReviewed($review);
        $previous = $review->binding()['previous']
            ?? throw $this->changed($review, 'What could be gone back to afterwards could not be read.');
        return $record->replacedBy($version, $previous !== $record->current);
    }

    /**
     * Right before it is replaced: whoever has a shell waits for no lock, and the checks take a while.
     *
     * @return ThemeRecord for a hand-copied theme, one that has only its folder
     */
    private function recordAsReviewed(ThemeReview $review): ThemeRecord
    {
        $why = $this->reviews->changedSince($review);
        if ($why !== null) {
            throw $this->changed($review, $why);
        }
        $name = $review->destination;
        return (new ThemeRecords($this->themesDir))->read($name) ?? ThemeRecord::installed($name, ThemeRecord::FOLDER);
    }

    /** @param \Closure(\Closure(): void): ?string $commit calls what it is given, which puts the folder there */
    private function putFolder(ThemeReview $review, ThemeCopy $copy, \Closure $commit): ResolvedTheme
    {
        $name = $review->destination;
        $dir = $this->themesDir . '/' . $name;
        $orRefuse = function (\Closure $do) use ($review, $name, $dir): void {
            try {
                $do();
            } catch (\RuntimeException $e) {
                clearstatcache(true);
                throw file_exists($dir) || is_link($dir)
                    ? $this->refused(
                        $review,
                        ThemeChangeRefused::TAKEN,
                        "Something called \"{$name}\" has just been put in the themes folder. Choose another name.",
                        previous: $e,
                    )
                    : $this->unwritable(
                        $review,
                        $e,
                        'The finished copy could not be moved to the folder "themes" on the server, so nothing was '
                            . 'changed. Something else may have moved or removed it at that moment. Try again.',
                    );
            }
        };
        $orRefuse(fn () => ThemeRights::handOver($copy->dir, $this->themesDir));
        $notice = $commit(static fn () => $orRefuse(static fn () => $copy->moveTo($dir)));
        return new ResolvedTheme($name, $dir, null, null, 'folder', $notice);
    }

    /**
     * The change is made. Each of these is worth doing without the others, and none can undo it or make it
     * look as if it had failed.
     *
     * @param ?ResolvedTheme $theme what was made; null: it is deleted
     * @param list<WorkspaceEffect> $effects
     * @param ?string $left what {@see delete()} answers
     */
    private function finish(
        ThemeReview $review,
        ?ResolvedTheme $theme,
        array $effects,
        ?string $left = null,
    ): void {
        $action = self::DONE[$review->action];
        $name = $review->destination;
        $user = $review->userUuid === self::TERMINAL ? null : $review->userUuid;
        $liveOn = array_map(static fn (WorkspaceEffect $effect): string => (string) $effect->workspace->uuid, $effects);
        $this->themes->forget(); // for whoever asks, in what follows
        $rest = [
            'kept' => fn () => $theme === null
                ? $this->confirmations?->keepDeleted($review, $left)
                : $this->confirmations?->keep($review, $theme),
            'used' => fn () => $this->reviews->used($review),
            'let go' => fn () => $this->letUploadGo($review),
            // Pages are kept by the theme they were made with, so none of these is ever served for the new
            // one. It is for a theme that had this name before, and to leave nothing behind.
            'told' => fn () => $effects === [] ? null : $this->events->dispatch(new ThemeChanged($name)),
            'noted' => fn () => $this->events->dispatch(
                new ThemeFilesChanged($action, $name, $user, $review->source, $liveOn),
            ),
        ];
        foreach ($rest as $step => $do) {
            try {
                $do();
                $this->step($step);
            } catch (\Throwable $e) {
                ThemeLog::error($this->logger, "The theme {$name} was {$action}, but not everything after it was "
                    . "done: {$e->getMessage()}");
            }
        }
    }

    /**
     * It is installed, so its upload goes: after a deploy that gives everything to another user nobody would
     * clear it away. Where it is reviewed under another name as well, the last to be installed takes it.
     */
    private function letUploadGo(ThemeReview $review): void
    {
        if ($review->upload !== null && !$this->reviews->needUpload($review->upload)) {
            $this->uploads->discard($review->upload, $review->userUuid);
        }
    }

    /** The folder of the theme to copy; null when it is gone, or its record is broken. */
    private function sourceOf(ThemeReview $review): ?string
    {
        try {
            return $this->themes->resolve((string) $review->source)?->dir;
        } catch (ThemeConfigError) {
            return null;
        }
    }

    private function changed(ThemeReview $review, string $why): ThemeChangeRefused
    {
        return $this->refused($review, ThemeChangeRefused::CHANGED, "{$why} Nothing was changed.");
    }

    /**
     * @param ThemeChangeRefused::* $reason
     * @param list<string> $list
     */
    private function refused(
        ThemeReview $review,
        string $reason,
        string $message,
        array $list = [],
        ?\Throwable $previous = null,
    ): ThemeChangeRefused {
        return new ThemeChangeRefused($reason, $message, $list, $review, $previous);
    }

    /** A disk's fault in the owner's words; whatever else it is stays what it is. */
    private function orUnwritable(ThemeReview $review, \Throwable $e): \Throwable
    {
        return $e::class === \RuntimeException::class ? $this->unwritable($review, $e) : $e;
    }

    private function unwritable(ThemeReview $review, \Throwable $e, ?string $otherwise = null): ThemeChangeRefused
    {
        ThemeLog::error($this->logger, "The theme {$review->destination} could not be written: {$e->getMessage()}");
        $name = $review->action === 'duplicate' ? null : $review->destination;
        $isCommand = $review->userUuid === self::TERMINAL;
        return ThemeChangeRefused::unwritable($this->themesDir, $e, $isCommand, $name, $review, $otherwise);
    }

    private function step(string $done): void
    {
        $this->step === null ?: ($this->step)($done);
    }
}
