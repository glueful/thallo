<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Glueful\Events\EventService;
use Psr\Log\LoggerInterface;
use Thallo\Contracts\Settings\ThemeChanged;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Contracts\Themes\ThemeFilesChanged;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Check\CheckTime;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeCleanup;
use Thallo\Render\Themes\Store\ThemeCopy;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeLease;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\Store\ThemeRights;

/**
 * Makes the change that an owner has reviewed and confirmed ({@see ThemeReviews}).
 *
 * The files are copied before the lock on theme changes is taken. Everything that the change depends on is
 * then read under it: the review's facts, the copy against the files that were reviewed, who uses the
 * name, and the checks. One rename is the change itself, of the theme's record for an installed theme and
 * of the folder for a copy. Until then the site is as it was, whatever goes wrong, and from then on the
 * change stands, whatever goes wrong after it.
 */
final class ThemeChanges
{
    /** Who confirms from a terminal, in place of a user's uuid. */
    public const TERMINAL = 'cli';

    /** PHP's own limit, where it is lower: both checks may take their full time, and copying comes on top. */
    private const SECONDS_OF_PHP = 120;

    /** The most names or problems that a message itself has; the list has them all. */
    private const MOST_IN_MESSAGE = 5;
    private const MOST_IN_LIST = 500;

    private readonly string $themesDir;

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
    }

    /**
     * Installs the reviewed upload.
     *
     * @param string $token the review's
     * @param string $userUuid whose review it is; {@see TERMINAL} there
     * @param bool $live whether it may be live at once where its name is chosen already
     * @throws ThemeChangeRefused
     * @throws \Thallo\Contracts\Themes\ThemeChangeBusy
     * @throws ThemeChangeLockUnavailable
     * @throws \Thallo\Contracts\Themes\ThemeChangeLockLost
     */
    public function install(string $token, string $userUuid, bool $live): ResolvedTheme
    {
        $review = $this->find($token, $userUuid, 'install');
        $from = fn (): ?string => $this->uploads->dir((string) $review->upload, $review->userUuid);
        $copy = $this->copy($review, $from);
        try {
            return $this->lock->exclusive(fn (): ResolvedTheme => $this->installNow($review, $copy, $from, $live));
        } finally {
            $copy->remove();
            $this->incoming->tidy();
        }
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
     * @throws ThemeChangeRefused
     * @throws \Thallo\Contracts\Themes\ThemeChangeBusy
     * @throws \Thallo\Contracts\Themes\ThemeChangeLockLost
     */
    public function duplicate(string $token, string $userUuid, bool $live): ResolvedTheme
    {
        $review = $this->find($token, $userUuid, 'duplicate');
        $from = fn (): ?string => $this->sourceOf($review);
        $copy = $this->copy($review, $from);
        try {
            return $this->lock->exclusive(fn (): ResolvedTheme => $this->duplicateNow($review, $copy, $from, $live));
        } catch (ThemeChangeLockUnavailable) {
            return $this->duplicateWithoutTheLock($review, $copy, $from);
        } finally {
            $copy->remove();
            $this->incoming->tidy();
        }
    }

    /** @param \Closure(): ?string $from */
    private function installNow(ThemeReview $review, ThemeCopy $copy, \Closure $from, bool $live): ResolvedTheme
    {
        $this->clearAway();
        $effects = $this->compare($review, $copy, $from, $live);
        $time = new CheckTime($this->seconds);
        $problems = $this->check->check($copy->dir, $review->destination, $time)->problems;
        $this->refuseProblems($review, $copy, $problems);
        $this->refuseConflicts($review, $copy, $effects, $time);
        $this->refuseUnlessInstallable($review);
        // It is this copy that was checked.
        $this->refuseUnlessTrue($review, $copy, $from);
        $this->step('checked');
        $theme = $this->putInstalled($review, $copy);
        $this->step('recorded');
        $this->finish($review, $theme, 'installed', $effects);
        return $theme;
    }

    /**
     * The check is the one for a theme that the site has already: only what would keep it from being used
     * stops it ({@see ThemeReviews::duplicate()}). So it is the source that is checked, which has the files
     * that were reviewed. The copy may have less, an empty folder for a linked one, and has to work only
     * where visitors get it at once.
     *
     * @param \Closure(): ?string $from
     */
    private function duplicateNow(ThemeReview $review, ThemeCopy $copy, \Closure $from, bool $live): ResolvedTheme
    {
        $this->clearAway();
        $effects = $this->compare($review, $copy, $from, $live);
        $this->checkSource($review, $copy, $from, $effects);
        $this->refuseUnlessInstallable($review);
        $this->step('checked');
        $theme = $this->putFolder($review, $copy, $this->lock->assertHeld(...));
        $this->step('placed');
        $this->finish($review, $theme, 'duplicated', $effects);
        return $theme;
    }

    /** @param \Closure(): ?string $from */
    private function duplicateWithoutTheLock(ThemeReview $review, ThemeCopy $copy, \Closure $from): ResolvedTheme
    {
        try {
            $this->checkSource($review, $copy, $from, []);
            // Last, so that as little as possible can change between this and the rename.
            $this->themes->forget();
            $this->compare($review, $copy, $from, false);
            $this->refuseUnlessInstallable($review);
            $this->step('checked');
            $theme = $this->putFolder($review, $copy, static fn () => null);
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
        $this->finish($review, $theme, 'duplicated', []);
        $this->themes->forget();
        return $theme;
    }

    private function find(string $token, string $userUuid, string $action): ThemeReview
    {
        self::takeTime();
        return $this->reviews->find($token, $userUuid, $action) ?? throw new ThemeChangeRefused(
            ThemeChangeRefused::CHANGED,
            'This review is no longer valid: it was used already, or it is more than an hour old. If you have just '
                . 'confirmed it, the theme may be there: look for it first. If it is not, start again.',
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
     * @param \Closure(): ?string $from
     * @return list<WorkspaceEffect> where the theme is live from now on
     * @throws ThemeChangeRefused
     */
    private function compare(ThemeReview $review, ThemeCopy $copy, \Closure $from, bool $live): array
    {
        $name = $review->destination;
        $why = $this->reviews->changedSince($review);
        if ($why !== null) {
            $this->refuseIfDoneAlready($review, $copy);
            throw $this->changed($review, $why);
        }
        $this->refuseUnlessTrue($review, $copy, $from);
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
            $this->refuseIfInUse($review, $effects);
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
    private function refuseIfDoneAlready(ThemeReview $review, ThemeCopy $copy): void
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

    /** Whether the name was free at the review, and now has a theme with the very files of this copy. */
    private function isDoneAlready(ThemeReview $review, ThemeCopy $copy): bool
    {
        $was = $review->binding()['there'];
        if ($was['revision'] !== 'absent' || $was['folders'] !== []) {
            return false;
        }
        try {
            $theme = $this->themes->resolve($review->destination);
        } catch (ThemeConfigError) {
            return false;
        }
        return $theme !== null && $copy->isSameAs($theme->dir);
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
            $this->refuseProblems($review, $copy, [...$stops, ...$unread]);
        }
        $this->refuseConflicts($review, $copy, $effects, new CheckTime($this->seconds));
    }

    /** @param list<ThemeProblem> $problems */
    private function refuseProblems(ThemeReview $review, ThemeCopy $copy, array $problems): void
    {
        $list = [];
        foreach (array_slice($problems, 0, self::MOST_IN_LIST) as $problem) {
            $list[] = $this->saidOf($copy, $problem);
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
    private function refuseConflicts(ThemeReview $review, ThemeCopy $copy, array $effects, CheckTime $time): void
    {
        $name = $review->destination;
        $list = [];
        foreach ($effects === [] ? [] : $this->overrides->against($copy->dir, $name, $effects, $time) as $conflict) {
            if ($conflict->refuses && count($list) < self::MOST_IN_LIST) {
                $list[] = $this->saidOf($copy, $conflict->problem) . ' (in ' . self::called($conflict->workspace) . ')';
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

    private function saidOf(ThemeCopy $copy, ThemeProblem $problem): string
    {
        return ThemeText::plain(
            "{$problem->file}, line {$problem->line}: {$problem->message}",
            [$copy->dir, $this->themesDir],
        );
    }

    /**
     * The version's folder first, with a lease on it that keeps every cleanup away, and then the record
     * that names it. Without the record it is nothing, and is cleared away in time.
     */
    private function putInstalled(ThemeReview $review, ThemeCopy $copy): ResolvedTheme
    {
        $name = $review->destination;
        $version = ThemeRecord::newId();
        $dir = $this->themes->versionDir($name, $version);
        $lease = null;
        try {
            $records = new ThemeRecords($this->themesDir);
            $records->makeFolder();
            if (ThemeRights::haveFolder(dirname($dir))) {
                ThemeRights::handOver(dirname($dir), $this->themesDir);
            }
            $file = ThemeLease::file($dir);
            if (@file_put_contents($file, '') === false || !ThemeRights::give($file, 0644)) {
                throw new \RuntimeException("Cannot write {$file}.");
            }
            ThemeRights::handOver($file, $this->themesDir);
            $lease = ThemeLease::hold($dir);
            $this->step('leased');
            $this->putVersion($copy, $dir);
            $this->step('placed');
            $record = ThemeRecord::installed($name, $version);
            $this->lock->assertHeld();
            $records->write($record);
        } catch (\Throwable $e) {
            foreach ([$dir, ThemeLease::file($dir)] as $left) {
                try {
                    ThemeFiles::remove($left);
                } catch (\RuntimeException) {
                    // Why it stopped is what matters; no record names the rest, so it goes in time.
                }
            }
            @rmdir(dirname($dir));
            throw $this->orUnwritable($review, $e);
        } finally {
            $lease?->release();
        }
        return new ResolvedTheme($name, $dir, $record->revision, $version, 'installed');
    }

    /**
     * Where .installed is on another disk it is copied, which no reader can see.
     */
    private function putVersion(ThemeCopy $copy, string $dir): void
    {
        ThemeRights::giveVersion($copy->dir, dirname($dir));
        ThemeRights::handOver($copy->dir, $this->themesDir);
        try {
            $copy->moveTo($dir);
            return;
        } catch (\RuntimeException) {
            ThemeFiles::copy($copy->dir, $dir);
            ThemeRights::giveVersion($dir, dirname($dir));
        }
        if (!$copy->isSameAs($dir)) {
            throw new \RuntimeException("{$dir} is not what was copied to it.");
        }
        ThemeRights::handOver($dir, $this->themesDir);
    }

    /** @param \Closure(): mixed $assertHeld */
    private function putFolder(ThemeReview $review, ThemeCopy $copy, \Closure $assertHeld): ResolvedTheme
    {
        $name = $review->destination;
        $dir = $this->themesDir . '/' . $name;
        $assertHeld();
        try {
            ThemeRights::handOver($copy->dir, $this->themesDir);
            $copy->moveTo($dir);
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
        return new ResolvedTheme($name, $dir, null, null, 'folder');
    }

    /**
     * The change is made. Each of these is worth doing without the others, and none can undo it or make it
     * look as if it had failed.
     *
     * @param 'installed'|'duplicated' $action
     * @param list<WorkspaceEffect> $effects
     */
    private function finish(ThemeReview $review, ResolvedTheme $theme, string $action, array $effects): void
    {
        $name = $review->destination;
        $user = $review->userUuid === self::TERMINAL ? null : $review->userUuid;
        $liveOn = array_map(static fn (WorkspaceEffect $effect): string => (string) $effect->workspace->uuid, $effects);
        $this->themes->forget(); // for whoever asks, in what follows
        $rest = [
            'kept' => fn () => $this->confirmations?->keep($review, $theme),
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
                $this->logger?->error("[Thallo] The theme {$name} was {$action}, but not everything after it was "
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
        $this->logger?->error("[Thallo] The theme {$review->destination} could not be written: {$e->getMessage()}");
        $name = $review->upload === null ? null : $review->destination;
        $isCommand = $review->userUuid === self::TERMINAL;
        return ThemeChangeRefused::unwritable($this->themesDir, $e, $isCommand, $name, $review, $otherwise);
    }

    private function step(string $done): void
    {
        $this->step === null ?: ($this->step)($done);
    }
}
