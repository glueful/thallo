<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\Themes\ContentLoss;
use Thallo\Contracts\Themes\WorkspaceOutOfReach;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\Themes\Check\CheckTime;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeCheckResult;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * Makes what an owner is shown before a theme is installed, duplicated, replaced, put back or deleted. Each review is
 * a file of its own, written once ({@see ThemeReviewStore}): looking again makes another, so a confirmation
 * approves only what its own dialog showed.
 *
 * A review is made while others may change the same things, and takes no lock. It is safe because its
 * binding is read first, all that it says about workspaces and names comes from that same reading, and
 * {@see changedSince()} reads all of it once more under the lock. Where the two agree, what was shown is
 * how things are, however the first reading fell between the changes of others. The check of the files
 * comes after their fingerprint, so a file changed since then no longer has it. So it is with the
 * conflicts, which are found in edits read again: one changed since then has another version.
 */
final class ThemeReviews
{
    /**
     * The most that are kept of one user, and of all; a further one takes the place of that user's oldest,
     * or of the oldest of whoever has the most. Nearly all are a few KB. A screenshot can add 2.7 MB, and
     * 500 rows in every list some more.
     */
    public const MOST_PER_USER = 10;
    public const MOST = 100;

    /** The most rows of one list that are shown. */
    private const MOST_ROWS = 500;

    private readonly string $themesDir;
    private readonly ThemeReviewStore $store;
    private readonly ThemeReviewFacts $facts;

    /**
     * @param float $seconds how long the checks of one review may take together
     * @param ?HiddenContent $hidden null: no review says what visitors would lose, and no change asks for it. It
     *        is the one for the changes too, so that both go by the same
     */
    public function __construct(
        string $themesDir,
        ThemeIncoming $incoming,
        private readonly ThemeUploads $uploads,
        private readonly ThemeResolver $themes,
        private readonly ThemeUsage $usage,
        private readonly ThemeCheck $check,
        private readonly OverrideCheck $overrides,
        private readonly float $seconds = 20.0,
        public readonly ?HiddenContent $hidden = null,
        public readonly ?ThemeGoingLive $goingLive = null,
    ) {
        $this->themesDir = rtrim($themesDir, '/');
        $this->store = new ThemeReviewStore($incoming);
        $this->facts = new ThemeReviewFacts($this->themesDir, $uploads, $themes, $usage, $hidden, $check->parts);
    }

    /**
     * Of installing an upload under a name.
     *
     * @throws \InvalidArgumentException with a message for the owner: the name cannot be one, or there is no
     *         such upload
     * @throws \RuntimeException when the disk fails
     */
    public function install(string $uploadId, string $userUuid, string $name): ThemeReview
    {
        return $this->review('install', $userUuid, $name, upload: $uploadId);
    }

    /**
     * Of copying a theme to themes/{name}/.
     *
     * @throws \InvalidArgumentException with a message for the owner: the name cannot be one, or there is no
     *         such theme
     * @throws \RuntimeException when the disk fails
     */
    public function duplicate(string $from, string $userUuid, string $name): ThemeReview
    {
        return $this->review('duplicate', $userUuid, $name, source: $from);
    }

    /**
     * Of putting an upload in the place of a theme that is there, hand-copied or installed. Whether it works
     * now does not matter.
     *
     * @param string $name in any case
     * @throws \InvalidArgumentException with a message for the owner: there is no such theme or upload, or it
     *         is one that cannot be replaced
     * @throws \RuntimeException when the disk fails
     */
    public function replace(string $uploadId, string $userUuid, string $name): ThemeReview
    {
        return $this->review('replace', $userUuid, strtolower($name), upload: $uploadId);
    }

    /**
     * Of going back to the version of a theme before its last replacement, or its last restore.
     *
     * @param string $name in any case
     * @throws \InvalidArgumentException with a message for the owner: there is no such theme, or nothing to go
     *         back to
     * @throws \RuntimeException when the disk fails
     */
    public function restore(string $name, string $userUuid): ThemeReview
    {
        return $this->review('restore', $userUuid, strtolower($name));
    }

    /**
     * Of deleting a theme for good, with every version of it and its hand-copied folder. Whether it works does
     * not matter. One that is in use has a review as well, which says by what.
     *
     * @param string $name in any case
     * @throws \InvalidArgumentException with a message for the owner: there is no such theme, or it is one that
     *         cannot be deleted
     * @throws \RuntimeException when the disk fails
     */
    public function delete(string $name, string $userUuid): ThemeReview
    {
        $name = strtolower($name);
        self::refuseUnlessName($name, 'deleted');
        [$created, $facts] = $this->factsOf('delete', $userUuid, $name);
        ['binding' => $binding, 'effects' => $effects, 'uses' => $uses] = $facts;
        $why = $this->facts->whyNotThere('delete', $name, $binding);
        if ($why !== null) {
            throw new \InvalidArgumentException($why);
        }
        $inUse = $this->facts->inUse($binding, $uses);
        $dir = $this->facts->sourceOf($name)->dir ?? "{$this->themesDir}/{$name}";
        return $this->keep($created, $facts, null, null, [], ThemeCard::fromDir($name, $dir), $dir, [
            'taken' => null,
            'installable' => $inUse === [],
            'check' => [],
            'left_out' => [],
            'notices' => $this->facts->noticesOfDeleting($binding, $effects, self::MOST_ROWS),
            'in_use' => $inUse,
            'conflicts' => [],
            'more' => [],
        ]);
    }

    /**
     * A new review of the same request, with a new token. It throws what the first one could. It runs a
     * whole check and calls {@see ThemeResolver::forget()}, which lets go of the leases, so it is called
     * after the lock on theme changes is released.
     *
     * @param ?ContentLoss $found what was just found for the old one, which need not be looked for again
     */
    public function again(ThemeReview $review, ?ContentLoss $found = null): ThemeReview
    {
        [$user, $name] = [$review->userUuid, $review->destination];
        return match ($review->action) {
            'install' => $this->review('install', $user, $name, upload: (string) $review->upload, found: $found),
            'duplicate' => $this->review('duplicate', $user, $name, source: (string) $review->source, found: $found),
            'replace' => $this->review('replace', $user, $name, upload: (string) $review->upload, found: $found),
            'restore' => $this->review('restore', $user, $name, found: $found),
            'delete' => $this->delete($name, $user),
            default => throw new \LogicException("A review of '{$review->action}' cannot be made again."),
        };
    }

    /**
     * For a terminal, which shows all of it at once: what the review found, looked for to the end.
     *
     * @param \Closure(int): void $progress is told how far it has come, 0–100, each time it goes on
     * @return ?ContentLoss null where visitors lose no block
     * @throws ThemeChangeRefused where the search is gone: the content or a workspace has changed
     */
    public function everythingHidden(ThemeReview $review, \Closure $progress): ?ContentLoss
    {
        if ($this->hidden === null || $review->disappears === null) {
            return null;
        }
        return $this->hidden->toTheEnd($review->disappears, $review->userUuid, $progress)
            ?? throw new ThemeChangeRefused(
                ThemeChangeRefused::CHANGED,
                'A workspace was changed while Thallo looked for the content that this theme would hide. Nothing was '
                    . 'changed. Start again.',
                review: $review,
            );
    }

    /**
     * For a terminal too: every place of it, in every workspace.
     *
     * @return \Generator<int, array<string,mixed>> as the rows of {@see ContentLoss} are, with their titles
     * @throws ThemeChangeRefused at its end, where a place is missing: nobody can confirm what they were not shown
     */
    public function placesHidden(ThemeReview $review, ContentLoss $loss): \Generator
    {
        $shown = 0;
        foreach ($this->hidden?->places($loss, $review->userUuid) ?? [] as $place) {
            $shown++;
            yield $place;
        }
        if ($shown !== array_sum($loss->totals)) {
            throw new ThemeChangeRefused(
                ThemeChangeRefused::CHANGED,
                'The content that this theme would hide could not be listed to its end: a workspace was changed '
                    . 'meanwhile, or it took more than an hour. Nothing was changed. Start again.',
                review: $review,
            );
        }
    }

    /**
     * The stored review; null when unknown, used, expired, another user's or for another action. This alone
     * does not stop a second use, since two requests may both find it: {@see changedSince()} under the lock
     * does.
     *
     * @param ?string $action null: for any
     */
    public function find(string $token, string $userUuid, ?string $action = null): ?ThemeReview
    {
        return $this->store->find($token, $userUuid, $action);
    }

    /**
     * Whether what the review was made from has changed. Only under the lock on theme changes: it goes by
     * what {@see ThemeResolver} has read since the lock was taken. It reads files and tables and checks no
     * theme.
     *
     * @return ?string null: it is as reviewed. Otherwise why not, for the owner.
     */
    public function changedSince(ThemeReview $review): ?string
    {
        return match (true) {
            ThemeIncoming::isOver($review->created, time()) => 'This review is more than an hour old.',
            !$this->store->has($review) => 'This review was already used, or newer ones have taken its place.',
            default => $this->facts->changedSince($review),
        };
    }

    /**
     * Whether it would still take the same blocks from the same workspaces. {@see changedSince()} has this in it;
     * alone, it is for the moment in which nobody can publish.
     */
    public function losesTheSame(ThemeReview $review): bool
    {
        return $this->facts->losesTheSame($review);
    }

    /** Its token is spent. Under the lock, after the change it was for is made. */
    public function used(ThemeReview $review): void
    {
        $this->store->used($review);
    }

    /** Whether a review of this upload can still be confirmed, whoever's it is. */
    public function needUpload(string $id): bool
    {
        return $this->store->needUpload($id);
    }

    /** @param ?ContentLoss $found {@see again()} */
    private function review(
        string $action,
        string $userUuid,
        string $name,
        ?string $upload = null,
        ?string $source = null,
        ?ContentLoss $found = null,
    ): ThemeReview {
        try {
            return $this->reviewNow($action, $userUuid, $name, $upload, $source, $found);
        } catch (WorkspaceOutOfReach) {
            // One was suspended just after it was read. It asks for nothing then, and the review says so.
        }
        try {
            return $this->reviewNow($action, $userUuid, $name, $upload, $source, null);
        } catch (WorkspaceOutOfReach $e) {
            throw new \InvalidArgumentException(
                'Another workspace uses this theme and would lose content, and an API key that belongs to one '
                    . 'workspace cannot look through the others. Nothing was changed. Use a key that belongs to no '
                    . 'workspace, the admin, or "php glueful render:theme:'
                    . ($action === 'duplicate' ? 'clone' : $action) . '" on the server.',
                previous: $e,
            );
        }
    }

    /** @throws WorkspaceOutOfReach */
    private function reviewNow(
        string $action,
        string $userUuid,
        string $name,
        ?string $upload,
        ?string $source,
        ?ContentLoss $found,
    ): ThemeReview {
        $isThere = $action === 'replace' || $action === 'restore';
        self::refuseUnlessName($name, $isThere ? 'replaced' : null);
        $time = new CheckTime($this->seconds);
        [$created, $facts] = $this->factsOf($action, $userUuid, $name, $upload, $source);
        ['binding' => $binding, 'effects' => $effects] = $facts;
        $why = $isThere ? $this->facts->whyNotThere($action, $name, $binding) : null;
        if ($why !== null) {
            throw new \InvalidArgumentException($why);
        }
        // The resolver goes on with the version that it found for the facts.
        $previous = $action === 'restore' ? $this->themes->previous($name) : null;
        $dir = match (true) {
            $upload !== null => isset($binding['upload']['files']) ? $this->uploads->dir($upload, $userUuid) : null,
            $previous !== null => $previous->dir,
            default => isset($binding['source']['files']) ? $this->facts->sourceOf((string) $source)?->dir : null,
        } ?? throw new \InvalidArgumentException($upload !== null
            ? 'The upload is no longer there. Upload the theme again.'
            : $this->facts->whyNotReadable((string) $source));
        $taken = $isThere ? null : $this->taken($action, $name, $binding['there']);
        // Before the check, which takes its time: a workspace that is out of reach has it all done again.
        $disappears = $taken === null ? $this->hidden?->lookFor($binding, $found) : null;

        try {
            $check = $this->check->check($dir, $source ?? $name, $time);
        } catch (\PDOException $e) {
            // It asks for the site's block types. Before there are any, a copy goes by what stops one, below.
            if ($source === null || !$this->usage->isBeforeSetup()) {
                throw $e;
            }
            $check = ThemeCheckResult::tookTooLong([], []);
        }
        // Out of time, one that refuses where the theme would go live: a Duplicate that is only slow to check
        // is copied all the same, but nobody puts edits on the live site that could not be checked.
        $conflicts = $this->overrides->against($dir, $name, $effects, $time);
        if ($source !== null || $previous?->source === 'folder') {
            // A theme that is here already is copied whenever it was before there were reviews, and a
            // hand-copied one comes back: the rest of the check is for what comes from outside. Nothing was
            // ever asked of the shipped one.
            $stopping = $source === 'default'
                ? ['stops' => [], 'unread' => []]
                : $this->check->stops($dir, $source ?? $name);
            $stops = [...$stopping['stops'], ...$stopping['unread']];
            $check = $check->tookTooLong ? ThemeCheckResult::tookTooLong(...$stopping) : $check;
        } else {
            $stops = $check->problems;
        }
        $refused = array_filter($conflicts, static fn (OverrideConflict $conflict): bool => $conflict->refuses);
        $blocks = $stops === [] && !$check->partsOmitted
            ? $this->goingLive?->plan($name, $dir, $effects, $action)
            : null;
        $blocks ??= new ThemeGoingLivePlan();
        if ($blocks->choices !== []) {
            $facts['binding']['block_marks'] = $blocks->marks();
        }
        $card = ThemeCard::fromDir($source ?? $name, $dir);
        if ($check->pageNeeds !== []) {
            $facts['binding']['page_needs'] = $check->pageNeeds;
        }

        return $this->keep($created, $facts, $upload, $source, $effects, $card, $dir, [
            'taken' => $taken,
            'installable' => $taken === null && $stops === [] && $refused === []
                && $blocks->conflicts === [] && !$blocks->liveDuplicate,
            ...($blocks->conflicts === [] ? [] : ['block_conflicts' => $blocks->conflicts]),
            ...($blocks->lacking === [] ? [] : ['lacking' => $blocks->lacking]),
            'check' => self::shortened($check->toArray()),
            'left_out' => $upload === null ? [] : $this->uploads->leftOut($upload, $userUuid),
            'notices' => array_values(array_filter([
                $this->facts->noticeOfCurrent($name, $binding),
                ...$blocks->messages(),
                ...array_map(
                    static fn (string $folder): string => "\"{$folder}\" is a link to a folder. The copy gets that "
                        . 'folder with nothing in it.',
                    $source === null ? [] : array_slice(ThemeFiles::linkedFolders($dir), 0, self::MOST_ROWS),
                ),
                ...$this->facts->noticesOfBlocks($binding, $effects, self::MOST_ROWS),
            ])),
            'in_use' => [],
            'conflicts' => self::rows($conflicts, static fn (OverrideConflict $conflict): array => [
                'workspace' => self::workspace($conflict->workspace),
                'file' => $conflict->problem->file,
                'line' => $conflict->problem->line,
                'message' => $conflict->problem->message,
                'refuses' => $conflict->refuses,
            ]),
            'more' => array_filter(['conflicts' => max(0, count($conflicts) - self::MOST_ROWS)]),
        ], $disappears);
    }

    /**
     * What a review is made from, as it is now.
     *
     * @return array{int, array<string,mixed>} when that was, and as {@see ThemeReviewFacts::of()} has it
     */
    private function factsOf(
        string $action,
        string $userUuid,
        string $name,
        ?string $upload = null,
        ?string $source = null,
    ): array {
        if ($userUuid === '') {
            throw new \InvalidArgumentException('A review belongs to a user.');
        }
        $created = time();
        $this->themes->forget();
        return [$created, $this->facts->of($action, $userUuid, $created, $name, $upload, $source)];
    }

    /**
     * @param array<string,mixed> $facts
     * @param list<WorkspaceEffect> $effects who ends on the theme
     * @param string $dir the folder that the card is of
     * @param array<string,mixed> $shown what is this action's own
     */
    private function keep(
        int $created,
        array $facts,
        ?string $upload,
        ?string $source,
        array $effects,
        ThemeCard $card,
        string $dir,
        array $shown,
        ?ContentLoss $disappears = null,
    ): ThemeReview {
        ['binding' => $binding, 'uses' => $uses] = $facts;
        $shown['more'] += array_filter(['overridden' => max(0, count($facts['overriding']) - self::MOST_ROWS)]);
        $shown += [
            'card' => array_diff_key($card->toArray(), ['screenshot_url' => true]),
            'overridden' => self::rows($facts['overriding'], static function (WorkspaceUse $use) use ($facts): array {
                $files = array_map(strval(...), array_keys($facts['overrides'][(string) $use->uuid] ?? []));
                return [
                    'workspace' => self::workspace($use),
                    'files' => array_slice($files, 0, self::MOST_ROWS),
                    'more' => max(0, count($files) - self::MOST_ROWS),
                ];
            }),
            'uses' => array_map(self::workspace(...), $uses),
            'reserved' => self::reserved($uses, $binding['render_theme']),
            'goes_live_on' => array_map(static fn (WorkspaceEffect $effect): array => [
                'workspace' => self::workspace($effect->workspace),
                // RENDER_THEME may be a path.
                'before' => basename($effect->before),
                'after' => $effect->after,
            ], $effects),
        ];
        $file = $card->screenshotFile();
        $shown = ThemeText::plain($shown, [$dir, $this->themesDir])
            + ['screenshot' => $file === null ? null : ThemeScreenshot::dataUri($file)];
        $token = bin2hex(random_bytes(16));
        $review = $this->store->keep(new ThemeReview(
            $token,
            $binding['user'],
            $created,
            $binding['action'],
            $binding['destination'],
            $upload,
            $source,
            $effects,
            $shown,
            $binding,
            $disappears?->search,
        ));
        return $review->with($disappears);
    }

    /** @param array{revision: string, folders: array<string,string>, links: list<string>} $there */
    private function taken(string $action, string $name, array $there): ?string
    {
        return match (true) {
            $there['revision'] === 'broken'
                => "There is a theme called \"{$name}\" whose record cannot be read. Choose another name.",
            $there['revision'] !== 'absent' || in_array(true, array_map(
                static fn (string $files): bool => $files !== 'no folder',
                $there['folders'],
            ), true) => "There is already a theme called \"{$name}\". Choose another name"
                . ($action === 'install' ? ', or use Replace on that theme\'s card.' : '.'),
            $there['folders'] !== []
                => "There is already something called \"{$name}\" in the themes folder. Choose another name.",
            $there['links'] !== [] => "The link \"{$there['links'][0]}\" in the themes folder leads to \"{$name}\", "
                . 'so it would start to serve the copy. Choose another name.',
            default => null,
        };
    }

    /**
     * @param list<WorkspaceUse> $uses
     * @return ?array{render_theme: bool, workspaces: list<array<string,mixed>>} who has named the theme, there
     *         or not; null when nobody has
     */
    private static function reserved(array $uses, bool $isRenderTheme): ?array
    {
        $chose = array_values(array_filter($uses, static fn (WorkspaceUse $use): bool => $use->chose));
        return $chose === [] && !$isRenderTheme
            ? null
            : ['render_theme' => $isRenderTheme, 'workspaces' => array_map(self::workspace(...), $chose)];
    }

    /** @return array{uuid: ?string, name: ?string, active: bool, chose: bool, live: bool} */
    private static function workspace(WorkspaceUse $use): array
    {
        return [
            'uuid' => $use->uuid,
            'name' => $use->name,
            'active' => $use->active,
            'chose' => $use->chose,
            'live' => $use->live,
        ];
    }

    /**
     * @template T
     * @param list<T> $found
     * @param \Closure(T): array<string,mixed> $row
     * @return list<array<string,mixed>>
     */
    private static function rows(array $found, \Closure $row): array
    {
        return array_map($row, array_slice($found, 0, self::MOST_ROWS));
    }

    /**
     * @param array<string,mixed> $check
     * @return array<string,mixed> `more`: list => how many rows are not in it
     */
    private static function shortened(array $check): array
    {
        $more = [];
        foreach ($check as $key => $rows) {
            if (is_array($rows) && array_is_list($rows) && count($rows) > self::MOST_ROWS) {
                $more[$key] = count($rows) - self::MOST_ROWS;
                $check[$key] = array_slice($rows, 0, self::MOST_ROWS);
            }
        }
        return $check + ['more' => $more];
    }

    /** @param ?string $done what cannot be done to the shipped theme; null: a name for a new one is asked for */
    private static function refuseUnlessName(string $name, ?string $done): void
    {
        $refusal = $done === null ? ThemeNameRefused::class : \InvalidArgumentException::class;
        if ($name === 'default') {
            throw new $refusal('"default" is Thallo\'s own theme'
                . ($done !== null ? ", which cannot be {$done}." : '. Choose another name.'));
        }
        // One that is there already may have a longer name: it was made before the limit, or copied by hand.
        $longest = $done === null ? TemplateRepository::LONGEST_THEME : 200;
        if (!ThemeRecord::isName($name) || strlen($name) > $longest) {
            throw new $refusal(
                'A theme\'s name may have small letters, numbers, dashes and underscores. It starts with a letter '
                    . "or a number, and has {$longest} characters at most.",
            );
        }
    }
}
