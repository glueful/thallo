<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Check\CheckTime;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeCheckResult;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * Makes and keeps what an owner is shown before a theme is installed or duplicated. Each review is a
 * file of its own, written once where things wait ({@see ThemeIncoming::reviews()}): looking again makes
 * another, so a confirmation approves only what its own dialog showed.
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

    /** How a stored review starts ({@see ThemeReview::toStored()}): whose it is, and since when. */
    private const HEAD = '/\A\{"token":"[0-9a-f]{32}","user":("(?:[^"\\\\]|\\\\.)*"),"created":(\d{1,12}),/';

    /** The most rows of one list that are shown. */
    private const MOST_ROWS = 500;

    private readonly string $themesDir;

    /** @param float $seconds how long the checks of one review may take together */
    public function __construct(
        string $themesDir,
        private readonly ThemeIncoming $incoming,
        private readonly ThemeUploads $uploads,
        private readonly ThemeResolver $themes,
        private readonly ThemeUsage $usage,
        private readonly ThemeCheck $check,
        private readonly OverrideCheck $overrides,
        private readonly float $seconds = 20.0,
    ) {
        $this->themesDir = rtrim($themesDir, '/');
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
     * A new review of the same request, with a new token. It throws what the first one could. It runs a
     * whole check and calls {@see ThemeResolver::forget()}, which lets go of the leases, so it is called
     * after the lock on theme changes is released.
     */
    public function again(ThemeReview $review): ThemeReview
    {
        return match ($review->action) {
            'install' => $this->install((string) $review->upload, $review->userUuid, $review->destination),
            'duplicate' => $this->duplicate((string) $review->source, $review->userUuid, $review->destination),
            default => throw new \LogicException("A review of '{$review->action}' cannot be made again."),
        };
    }

    /**
     * The stored review; null when unknown, used, expired, another user's or for another action. This alone
     * does not stop a second use, since two requests may both find it: {@see changedSince()} under the lock
     * does.
     */
    public function find(string $token, string $userUuid, string $action): ?ThemeReview
    {
        $file = $this->file($token);
        $json = $file === null || $userUuid === '' || !$this->incoming->isUsable() ? false : @file_get_contents($file);
        if ($json === false) {
            return null;
        }
        try {
            $review = ThemeReview::fromStored(json_decode($json, true, 64, JSON_THROW_ON_ERROR));
        } catch (\JsonException | \TypeError) {
            return null;
        }
        $isIt = $review->token === $token && $review->userUuid === $userUuid && $review->action === $action
            && !ThemeIncoming::isOver($review->created, time());
        return $isIt ? $review : null;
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
        if (ThemeIncoming::isOver($review->created, time())) {
            return 'This review is more than an hour old.';
        }
        clearstatcache(true);
        if (!is_file((string) $this->file($review->token))) {
            return 'This review was already used, or newer ones have taken its place.';
        }
        $facts = $this->facts(
            $review->action,
            $review->userUuid,
            $review->created,
            $review->destination,
            $review->upload,
            $review->source,
        );
        $was = $review->binding();
        $is = self::asStored($facts['binding']);
        return $was === $is ? null : $this->difference($review, $was, $is, $facts['uses']);
    }

    /** Its token is spent. Under the lock, after the change it was for is made. */
    public function used(ThemeReview $review): void
    {
        $file = $this->file($review->token);
        if ($file !== null) {
            // If it stays, the change itself keeps it from being used again: the destination is not as it was.
            @unlink($file);
            $this->incoming->tidy();
        }
    }

    /** Whether a review of this upload can still be confirmed, whoever's it is. */
    public function needUpload(string $id): bool
    {
        foreach (@scandir($this->incoming->reviews()) ?: [] as $entry) {
            $head = (string) @file_get_contents("{$this->incoming->reviews()}/{$entry}", false, null, 0, 1024);
            if (preg_match(self::HEAD, $head, $found) !== 1 || !str_contains($head, "\"upload\":\"{$id}\"")) {
                continue;
            }
            $user = (string) json_decode($found[1]);
            if ($this->find(basename($entry, '.json'), $user, 'install')?->installable() === true) {
                return true;
            }
        }
        return false;
    }

    private function review(
        string $action,
        string $userUuid,
        string $name,
        ?string $upload = null,
        ?string $source = null,
    ): ThemeReview {
        self::refuseUnlessName($name);
        if ($userUuid === '') {
            throw new \InvalidArgumentException('A review belongs to a user.');
        }
        $time = new CheckTime($this->seconds);
        $created = time();
        $this->themes->forget();
        $facts = $this->facts($action, $userUuid, $created, $name, $upload, $source);
        ['binding' => $binding, 'effects' => $effects, 'uses' => $uses] = $facts;
        // The resolver goes on with the version that it found for the facts.
        $dir = match (true) {
            $upload !== null => isset($binding['upload']['files']) ? $this->uploads->dir($upload, $userUuid) : null,
            default => isset($binding['source']['files']) ? $this->sourceOf((string) $source)?->dir : null,
        } ?? throw new \InvalidArgumentException($upload !== null
            ? 'The upload is no longer there. Upload the theme again.'
            : $this->whyNotReadable((string) $source));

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
        if ($source !== null) {
            // A theme that is here already is copied whenever it was before there were reviews: the rest of
            // the check is for what comes from outside. Nothing was ever asked of the shipped one.
            $stopping = $source === 'default'
                ? ['stops' => [], 'unread' => []]
                : $this->check->stops($dir, $source);
            $stops = [...$stopping['stops'], ...$stopping['unread']];
            $check = $check->tookTooLong ? ThemeCheckResult::tookTooLong(...$stopping) : $check;
        } else {
            $stops = $check->problems;
        }
        $taken = $this->taken($action, $name, $binding['there']);
        $refused = array_filter($conflicts, static fn (OverrideConflict $conflict): bool => $conflict->refuses);
        $card = ThemeCard::fromDir($source ?? $name, $dir);

        $shown = [
            'taken' => $taken,
            'installable' => $taken === null && $stops === [] && $refused === [],
            'card' => array_diff_key($card->toArray(), ['screenshot_url' => true]),
            'check' => self::shortened($check->toArray()),
            'left_out' => $upload === null ? [] : $this->uploads->leftOut($upload, $userUuid),
            'notices' => array_map(
                static fn (string $folder): string => "\"{$folder}\" is a link to a folder. The copy gets that "
                    . 'folder with nothing in it.',
                $source === null ? [] : array_slice(ThemeFiles::linkedFolders($dir), 0, self::MOST_ROWS),
            ),
            'conflicts' => self::rows($conflicts, static fn (OverrideConflict $conflict): array => [
                'workspace' => self::workspace($conflict->workspace),
                'file' => $conflict->problem->file,
                'line' => $conflict->problem->line,
                'message' => $conflict->problem->message,
                'refuses' => $conflict->refuses,
            ]),
            'overridden' => self::rows($facts['overriding'], static function (WorkspaceUse $use) use ($facts): array {
                $files = array_map(strval(...), array_keys($facts['overrides'][(string) $use->uuid] ?? []));
                return [
                    'workspace' => self::workspace($use),
                    'files' => array_slice($files, 0, self::MOST_ROWS),
                    'more' => max(0, count($files) - self::MOST_ROWS),
                ];
            }),
            'more' => array_filter([
                'conflicts' => max(0, count($conflicts) - self::MOST_ROWS),
                'overridden' => max(0, count($facts['overriding']) - self::MOST_ROWS),
            ]),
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
        return $this->keep(new ThemeReview(
            $token,
            $userUuid,
            $created,
            $action,
            $name,
            $upload,
            $source,
            $effects,
            $shown,
            $binding,
        ));
    }

    /**
     * What a confirmation is tied to, and what of it is shown.
     *
     * @return array{
     *   binding: array<string,mixed>, effects: list<WorkspaceEffect>, uses: list<WorkspaceUse>,
     *   overrides: array<string,array<string,string>>, overriding: list<WorkspaceUse>
     * }
     */
    private function facts(
        string $action,
        string $userUuid,
        int $created,
        string $name,
        ?string $upload,
        ?string $source,
    ): array {
        $effects = $this->usage->effects($name, true);
        $uses = $this->usage->of($name);
        $overrides = $this->usage->overrides($name);
        $overriding = $this->usage->overriding($name);
        $workspaces = [];
        foreach ($uses as $use) {
            $inEffect = $this->usage->inEffect($use->choice);
            $workspaces[(string) $use->uuid] = [$use, $inEffect, $inEffect];
        }
        foreach ($effects as $effect) {
            $workspaces[(string) $effect->workspace->uuid] = [$effect->workspace, $effect->before, $effect->after];
        }
        ksort($workspaces, SORT_STRING);
        $bound = [];
        foreach ($workspaces as $uuid => [$use, $before, $after]) {
            $edits = $overrides[$uuid] ?? [];
            ksort($edits, SORT_STRING);
            $bound[] = [
                'uuid' => (string) $uuid,
                'active' => $use->active,
                'choice' => $use->choice,
                'before' => $before,
                'after' => $after,
                'overrides' => $edits,
            ];
        }
        return [
            'binding' => [
                'user' => $userUuid,
                'created' => $created,
                'action' => $action,
                'destination' => $name,
                'upload' => $upload === null ? null : $this->uploadNow($upload, $userUuid),
                'source' => $source === null ? null : $this->sourceNow($source),
                'there' => $this->thereNow($name, $action === 'duplicate'),
                'render_theme' => $this->usage->isRenderTheme($name),
                'workspaces' => $bound,
            ],
            'effects' => $effects,
            'uses' => $uses,
            'overrides' => $overrides,
            'overriding' => $overriding,
        ];
    }

    /** @return array{id: string, files: ?string} no files: it is gone, or what is there is no upload's */
    private function uploadNow(string $id, string $userUuid): array
    {
        $dir = $this->uploads->dir($id, $userUuid);
        try {
            return ['id' => $id, 'files' => $dir === null ? null : ThemeFiles::fingerprint($dir)];
        } catch (\RuntimeException) {
            return ['id' => $id, 'files' => null];
        }
    }

    /** @return array{name: string, revision: ?string, files: ?string} no files: it is gone, or cannot be read */
    private function sourceNow(string $name): array
    {
        $theme = $this->sourceOf($name);
        return [
            'name' => $name,
            'revision' => $theme?->revision,
            'files' => $theme === null ? null : self::filesOf($theme->dir),
        ];
    }

    /** By its plain name, as a theme is chosen. */
    private function sourceOf(string $name): ?ResolvedTheme
    {
        if (preg_match('/\A[a-z0-9][a-z0-9_-]*\z/i', $name) !== 1) {
            return null;
        }
        try {
            return $this->themes->resolve($name);
        } catch (ThemeConfigError) {
            return null;
        }
    }

    private function whyNotReadable(string $source): string
    {
        $dir = $this->sourceOf($source)?->dir;
        try {
            $dir === null ?: ThemeFiles::fingerprint($dir, true);
        } catch (\RuntimeException $e) {
            return "\"{$source}\" cannot be copied: " . ThemeText::plain($e->getMessage(), [$dir, $this->themesDir]);
        }
        return 'The theme to copy is not there, or cannot be read.';
    }

    /**
     * What has the name now, and what would stand in the way of a folder of that name.
     *
     * @param bool $links whether a link in themes/ that leads to the name counts
     * @return array{revision: string, folders: array<string,string>, links: list<string>} the revision is
     *         `absent` without a record, and `broken` when that cannot be read. A deleted theme's is absent:
     *         whoever changes a theme next clears it away first.
     */
    private function thereNow(string $name, bool $links): array
    {
        try {
            $record = (new ThemeRecords($this->themesDir))->read($name);
            $revision = $record === null || $record->deleted ? 'absent' : $record->revision;
        } catch (ThemeConfigError) {
            $revision = 'broken';
        }
        $folders = $leading = [];
        foreach (@scandir($this->themesDir) ?: [] as $entry) {
            $path = "{$this->themesDir}/{$entry}";
            if (strtolower($entry) === $name) {
                $folders[$entry] = is_dir($path) ? self::filesOf($path) ?? 'unreadable' : 'no folder';
            } elseif ($links && $this->leadsTo($path, $name)) {
                $leading[] = mb_scrub($entry, 'UTF-8');
            }
        }
        return ['revision' => $revision, 'folders' => $folders, 'links' => $leading];
    }

    /** Whether it is a link that leads nowhere now, and to the theme of this name once there is one. */
    private function leadsTo(string $path, string $name): bool
    {
        if (!is_link($path) || file_exists($path)) {
            return false;
        }
        for ($step = 0; $step < 40 && is_link($path); $step++) {
            $target = rtrim((string) readlink($path), '/');
            $path = str_starts_with($target, '/') ? $target : dirname($path) . '/' . $target;
        }
        return strtolower(basename($path)) === $name
            && realpath(dirname($path)) === realpath($this->themesDir);
    }

    /** @return ?string a folder's fingerprint, links included; null when it cannot be read */
    private static function filesOf(string $dir): ?string
    {
        try {
            return ThemeFiles::fingerprint($dir, true);
        } catch (\RuntimeException) {
            return null;
        }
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
     * The first thing that is not as it was, in the order of what matters to the owner.
     *
     * @param array<string,mixed> $was
     * @param array<string,mixed> $is
     * @param list<WorkspaceUse> $uses those that use the theme now
     */
    private function difference(ThemeReview $review, array $was, array $is, array $uses): string
    {
        if ($was['upload'] !== $is['upload']) {
            return $this->uploads->dir((string) $review->upload, $review->userUuid) === null
                ? 'The upload is no longer there. Upload the theme again.'
                : 'The files of the upload are not the ones you reviewed. Upload the theme again.';
        }
        if ($was['source'] !== $is['source']) {
            return match (true) {
                $is['source']['files'] === null
                    => "\"{$review->source}\" is no longer there, or cannot be read.",
                $was['source']['revision'] !== $is['source']['revision']
                    => "\"{$review->source}\" was replaced by someone else after you opened this review.",
                default => "The files of \"{$review->source}\" were changed after you opened this review.",
            };
        }
        $name = $review->destination;
        if ($was['there'] !== $is['there']) {
            $had = $was['there']['revision'] !== 'absent' || $was['there']['folders'] !== [];
            $has = $is['there']['revision'] !== 'absent' || $is['there']['folders'] !== [];
            return match (true) {
                !$had && $has => "Someone else made a theme called \"{$name}\" after you opened this review.",
                $had && !$has => "\"{$name}\" was deleted after you opened this review.",
                $was['there']['revision'] !== $is['there']['revision']
                    => "\"{$name}\" was replaced by someone else after you opened this review.",
                $was['there']['folders'] !== $is['there']['folders']
                    => "The files of \"{$name}\" were changed after you opened this review.",
                default => "The links in the themes folder that lead to \"{$name}\" were changed after you opened "
                    . 'this review.',
            };
        }
        $before = array_column($was['workspaces'], null, 'uuid');
        $after = array_column($is['workspaces'], null, 'uuid');
        $names = [];
        $shown = $review->toArray();
        foreach ([...$shown['uses'], ...array_column($shown['goes_live_on'], 'workspace')] as $workspace) {
            $names[(string) $workspace['uuid']] = $workspace['name'];
        }
        foreach ($uses as $use) {
            $names[(string) $use->uuid] = $use->name === null ? null : ThemeText::plain($use->name);
        }
        foreach ($before + $after as $uuid => $either) {
            $one = $before[$uuid] ?? null;
            $other = $after[$uuid] ?? null;
            if ($one === $other) {
                continue;
            }
            $where = isset($names[$uuid]) ? "\"{$names[$uuid]}\"" : ($uuid === '' ? 'The site' : 'A workspace');
            $edits = ($uuid === '' ? 'this site' : lcfirst($where));
            return match (true) {
                $one !== null && $other !== null && ['overrides' => 0] + $one === ['overrides' => 0] + $other
                    => "The Theme editor's changes to \"{$name}\" in {$edits} are not the ones you reviewed.",
                ($other['after'] ?? null) === $name && ($one['after'] ?? null) !== $name
                    => "{$where} would now use \"{$name}\" as its theme.",
                ($one['after'] ?? null) === $name && ($other['after'] ?? null) !== $name
                    => "{$where} would no longer use \"{$name}\" as its theme.",
                default => "{$where} has changed its theme, or whether it is active, after you opened this review.",
            };
        }
        return 'Something that this review was made from has changed.';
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

    private function keep(ThemeReview $review): ThemeReview
    {
        $this->incoming->sweep();
        $this->makeRoom($review->userUuid);
        $stored = self::encode($review->toStored());
        [$file, $handle] = $this->incoming->in(static function (string $dir) use ($review): ?array {
            $file = "{$dir}/reviews/{$review->token}.json";
            $handle = @fopen($file, 'x');
            return $handle === false ? null : [$file, $handle];
        });
        $written = ThemeIncoming::close($file) && @fwrite($handle, $stored) === strlen($stored);
        if (!fclose($handle) || !$written) {
            @unlink($file);
            throw new \RuntimeException("Cannot write {$file}.");
        }
        // As whoever finds it will have it.
        return ThemeReview::fromStored(json_decode($stored, true, 64, JSON_THROW_ON_ERROR));
    }

    /** For one more of this user. */
    private function makeRoom(string $userUuid): void
    {
        $kept = [];
        foreach (@scandir($this->incoming->reviews()) ?: [] as $entry) {
            $path = $this->incoming->reviews() . '/' . $entry;
            if (!str_ends_with($entry, '.json') || $this->file(basename($entry, '.json')) === null) {
                continue;
            }
            $isOne = preg_match(self::HEAD, (string) @file_get_contents($path, false, null, 0, 1024), $head) === 1;
            // One that does not say whose it is can be found by nobody. They count together, and go first.
            $kept[$isOne ? $head[1] : ''][$path] = $isOne ? (int) $head[2] : 0;
        }
        array_walk($kept, static fn (array &$theirs) => asort($theirs));
        $own = self::encode([$userUuid]);
        $own = substr($own, 1, -1);
        while (count($kept[$own] ?? []) >= self::MOST_PER_USER) {
            @unlink((string) array_key_first($kept[$own]));
            array_shift($kept[$own]);
        }
        for ($all = array_sum(array_map(count(...), $kept)); $all >= self::MOST; $all--) {
            $most = array_search(max(array_map(count(...), $kept)), array_map(count(...), $kept), true);
            @unlink((string) array_key_first($kept[$most]));
            array_shift($kept[$most]);
        }
    }

    /** @return ?string null for what is no token */
    private function file(string $token): ?string
    {
        return preg_match('/\A[0-9a-f]{32}\z/', $token) === 1
            ? "{$this->incoming->reviews()}/{$token}.json"
            : null;
    }

    /**
     * @param array<string,mixed> $binding
     * @return array<string,mixed> as it is once it has been stored
     */
    private static function asStored(array $binding): array
    {
        return json_decode(self::encode($binding), true, 64, JSON_THROW_ON_ERROR);
    }

    /** @param array<string,mixed> $value */
    private static function encode(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private static function refuseUnlessName(string $name): void
    {
        if ($name === 'default') {
            throw new \InvalidArgumentException('"default" is Thallo\'s own theme. Choose another name.');
        }
        if (!ThemeRecord::isName($name) || strlen($name) > 200) {
            throw new \InvalidArgumentException(
                'A theme\'s name may have small letters, numbers, dashes and underscores. It starts with a letter '
                    . 'or a number, and has 200 characters at most.',
            );
        }
    }
}
