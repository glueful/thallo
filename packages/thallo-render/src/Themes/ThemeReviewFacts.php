<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Check\ThemePartsCheck;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeLinks;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * What a review is made from, as it is at this moment, and what of it is not as it was. It reads files and
 * tables and checks no theme.
 */
final class ThemeReviewFacts
{
    /** @param string $themesDir with no slash at its end */
    public function __construct(
        private readonly string $themesDir,
        private readonly ThemeUploads $uploads,
        private readonly ThemeResolver $themes,
        private readonly ThemeUsage $usage,
        private readonly ?HiddenContent $hidden = null,
        private readonly ?ThemePartsCheck $parts = null,
    ) {
    }

    /**
     * What a confirmation is tied to, and what of it is shown.
     *
     * @return array{
     *   binding: array<string,mixed>, effects: list<WorkspaceEffect>, uses: list<WorkspaceUse>,
     *   overrides: array<string,array<string,string>>, overriding: list<WorkspaceUse>
     * }
     */
    public function of(
        string $action,
        string $userUuid,
        int $created,
        string $name,
        ?string $upload,
        ?string $source,
    ): array {
        $effects = $this->usage->effects($name, $action !== 'delete');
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
                'source' => match (true) {
                    $action === 'restore' => $this->previousNow($name),
                    $source === null => null,
                    default => $this->sourceNow($source),
                },
                ...$this->keptNow($action, $name),
                'there' => $this->thereNow($name, $action),
                'render_theme' => $this->usage->isRenderTheme($name),
                'workspaces' => $bound,
                'loses' => $this->losesNow($action, $userUuid, $name, $upload, $source, $effects),
            ],
            'effects' => $effects,
            'uses' => $uses,
            'overrides' => $overrides,
            'overriding' => $overriding,
        ];
    }

    /**
     * Whether what the review was made from has changed. Only under the lock on theme changes: it goes by
     * what {@see ThemeResolver} has read since the lock was taken.
     *
     * @return ?string null: it is as reviewed. Otherwise why not, for the owner.
     */
    public function changedSince(ThemeReview $review): ?string
    {
        $facts = $this->of(
            $review->action,
            $review->userUuid,
            $review->created,
            $review->destination,
            $review->upload,
            $review->source,
        );
        $was = $review->binding();
        // A page reviewed without a pack may fail validation now that the pack is available.
        foreach ($was['page_needs'] ?? [] as $id => $enabled) {
            if ($this->parts?->enabled((string) $id) !== $enabled) {
                return "The availability of {$id} changed. Review the starter pages again.";
            }
        }
        // The block marks are compared against the checked copy in ThemeChanges, before placing it.
        unset($was['page_needs'], $was['block_marks']);
        $is = self::asStored($facts['binding']);
        return $was === $is ? null : $this->difference($review, $was, $is, $facts['uses']);
    }

    /**
     * Whether it would take the same blocks from the same workspaces as when it was reviewed, and no more is
     * asked: this is for the moment in which nobody can publish anything.
     */
    public function losesTheSame(ThemeReview $review): bool
    {
        if ($this->hidden === null) {
            return true;
        }
        $loses = $this->losesNow(
            $review->action,
            $review->userUuid,
            $review->destination,
            $review->upload,
            $review->source,
            $this->usage->effects($review->destination, $review->action !== 'delete'),
        );
        return $review->binding()['loses'] === self::asStored(['loses' => $loses])['loses'];
    }

    /**
     * @param list<WorkspaceEffect> $effects
     * @return array{visitors: array<string,list<string>>, inactive: array<string,list<string>>}
     */
    private function losesNow(
        string $action,
        string $userUuid,
        string $name,
        ?string $upload,
        ?string $source,
        array $effects,
    ): array {
        if ($this->hidden === null || $effects === []) {
            return ['visitors' => [], 'inactive' => []];
        }
        return $this->hidden->blocks($action, $name, match (true) {
            $action === 'delete' => null,
            $upload !== null => $this->uploads->dir($upload, $userUuid),
            $source !== null => $this->sourceOf($source)?->dir,
            default => $this->previousDir($name),
        }, $effects);
    }

    private function previousDir(string $name): ?string
    {
        try {
            return $this->themes->previous($name)?->dir;
        } catch (ThemeConfigError) {
            return null;
        }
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

    /**
     * What a theme would go back to: a version by its id, or the hand-copied folder.
     *
     * @return array{name: string, revision: null, files: ?string} no name: there is none; no files: it is gone,
     *         or cannot be read
     */
    private function previousNow(string $name): array
    {
        try {
            $previous = (new ThemeRecords($this->themesDir))->read($name)?->previous;
            $dir = $this->themes->previous($name)?->dir;
        } catch (ThemeConfigError) {
            $previous = $dir = null;
        }
        return ['name' => $previous ?? '', 'revision' => null, 'files' => $dir === null ? null : self::filesOf($dir)];
    }

    /**
     * What becomes of the version served now when the theme is replaced or put back.
     *
     * @return array{previous: ?string, keeps_current: ?bool} the version that Restore would go back to once the
     *         theme is replaced; and whether the one of now is kept, for Restore to bring back. Null where that
     *         means nothing for the action, or nobody can say
     */
    private function keptNow(string $action, string $name): array
    {
        $kept = ['previous' => null, 'keeps_current' => null];
        if ($action !== 'replace' && $action !== 'restore') {
            return $kept;
        }
        try {
            $record = (new ThemeRecords($this->themesDir))->read($name);
        } catch (ThemeConfigError) {
            return $kept;
        }
        if ($record?->deleted === true) {
            return $kept;
        }
        $record ??= ThemeRecord::installed($name, ThemeRecord::FOLDER);
        return [
            'previous' => $action === 'replace' ? $this->themes->previousAfterReplacing($record) : null,
            'keeps_current' => !$this->themes->isCurrentGone($record),
        ];
    }

    /**
     * Where the theme's current version is gone from the server, what that means for who replaces it or puts the
     * one before it back.
     *
     * @param array<string,mixed> $binding
     */
    public function noticeOfCurrent(string $name, array $binding): ?string
    {
        if ($binding['keeps_current'] !== false) {
            return null;
        }
        $gone = "The version of \"{$name}\" that was in use is no longer on the server, so it cannot be had back";
        if ($binding['action'] === 'restore') {
            return "{$gone}, and this cannot be undone.";
        }
        if ($binding['previous'] === (new ThemeRecords($this->themesDir))->read($name)?->current) {
            return "{$gone}. After this, there is no version to go back to.";
        }
        $dir = $this->themes->previous($name)?->dir;
        $version = $dir === null ? null : ThemeCard::fromDir($name, $dir)->toArray()['version'];
        return "{$gone}. After this, \"Restore previous\" goes back to the one before it"
            . ($version === null ? '.' : ", version {$version}.");
    }

    /**
     * What keeps the theme from being deleted: whoever shows it would lose it. A workspace that is not active
     * now does not, and is told of by {@see noticesOfDeleting()}.
     *
     * @param array<string,mixed> $binding
     * @param list<WorkspaceUse> $uses
     * @return list<string> a sentence for each
     */
    public function inUse(array $binding, array $uses): array
    {
        $said = [];
        foreach ($uses as $use) {
            if ($use->active) {
                $where = $use->name === null ? 'this site' : "\"{$use->name}\"";
                $said[] = $use->chose ? "It is the chosen theme of {$where}." : "{$where} shows it to visitors.";
            }
        }
        if ($binding['render_theme']) {
            $said[] = 'RENDER_THEME names it on the server.';
        }
        return array_map(ucfirst(...), [...$said, ...$binding['there']['links']]);
    }

    /**
     * What goes with a theme that is deleted, and what comes of it later.
     *
     * @param array<string,mixed> $binding
     * @param list<WorkspaceEffect> $effects
     * @param int $most how many workspaces it names
     * @return list<string>
     */
    public function noticesOfDeleting(array $binding, array $effects, int $most): array
    {
        $said = [];
        foreach (self::foldersIn($binding) as $folder => $is) {
            $said[] = is_link("{$this->themesDir}/{$folder}")
                ? "\"themes/{$folder}\" on the server is a link. Only the link is deleted, and what it leads to stays."
                : "The folder \"themes/{$folder}\" on the server is deleted too, with everything in it.";
        }
        $inactive = array_filter($effects, static fn (WorkspaceEffect $effect): bool => !$effect->workspace->active);
        foreach (array_slice($inactive, 0, $most) as $effect) {
            $blocks = $this->blocksOf($binding, (string) $effect->workspace->uuid);
            $said[] = "\"{$effect->workspace->name}\" is not active now and uses this theme. Once it is active "
                . 'again, its visitors will see "' . basename($effect->after) . '"'
                . ($blocks === '' ? '.' : ", which does not show these blocks: {$blocks}.");
        }
        return $said;
    }

    /**
     * What a workspace that nobody can visit now would lose: it asks for nothing, and cannot be searched.
     *
     * @param array<string,mixed> $binding
     * @param list<WorkspaceEffect> $effects
     * @param int $most how many workspaces it names
     * @return list<string>
     */
    public function noticesOfBlocks(array $binding, array $effects, int $most): array
    {
        $said = [];
        $losing = array_filter($effects, static fn (WorkspaceEffect $effect): bool
            => isset($binding['loses']['inactive'][(string) $effect->workspace->uuid]));
        foreach (array_slice($losing, 0, $most) as $effect) {
            $blocks = $this->blocksOf($binding, (string) $effect->workspace->uuid);
            $said[] = "\"{$effect->workspace->name}\" is not active now and uses this theme. Once it is active "
                . "again, its visitors will no longer see these blocks: {$blocks}.";
        }
        return $said;
    }

    /**
     * @param array<string,mixed> $binding
     * @return string the names of the blocks that this workspace loses, where it is not active now
     */
    private function blocksOf(array $binding, string $workspace): string
    {
        $lost = $binding['loses']['inactive'][$workspace] ?? [];
        return $lost === [] ? '' : implode(', ', $this->usage->blockLabels($workspace, $lost));
    }

    /**
     * Of what has the theme's name in themes/, the folders, and the links to one.
     *
     * @param array<string,mixed> $binding
     * @return array<string,string> name => what it is
     */
    public static function foldersIn(array $binding): array
    {
        return array_filter($binding['there']['folders'], static fn (string $is): bool => $is !== 'no folder');
    }

    /**
     * Why there is nothing that could be replaced, put back or deleted.
     *
     * @param array<string,mixed> $binding
     * @return ?string null: there is
     */
    public function whyNotThere(string $action, string $name, array $binding): ?string
    {
        $revision = $binding['there']['revision'];
        if ($revision === 'broken') {
            return "The file \"themes/.installed/{$name}.json\" on the server, which says what versions \"{$name}\" "
                . 'has, cannot be read. Put it back from a backup first.';
        }
        $folders = array_keys(self::foldersIn($binding));
        if ($revision === 'absent') {
            // Nor is one that was deleted and is still being cleared away.
            $isThere = fn (int|string $folder): bool => $this->sourceOf((string) $folder) !== null;
            if (array_filter($folders, $isThere) === []) {
                return "There is no theme called \"{$name}\".";
            }
            if (count($folders) > 1 && $action !== 'delete') {
                return "The themes folder has \"{$folders[0]}\" and \"{$folders[1]}\", which differ only in capitals. "
                    . 'A theme that is replaced would hide both. Rename one of them first.';
            }
        }
        if ($action === 'delete') {
            return match (true) {
                count($folders) > 1 => "The themes folder has \"{$folders[0]}\" and \"{$folders[1]}\", which differ "
                    . 'only in capitals, and nobody can tell which one is meant. Rename one of them first.',
                $folders !== [] && $binding['there']['folders'][$folders[0]] === 'unreadable'
                    => $this->whyNotDeletable((string) $folders[0]),
                default => null,
            };
        }
        return match (true) {
            $action !== 'restore' || $binding['source']['files'] !== null => null,
            $binding['source']['name'] === '' => "\"{$name}\" has no previous version to go back to.",
            default => "The previous version of \"{$name}\" is not on the server any more, or cannot be read.",
        };
    }

    /** By its plain name, as a theme is chosen. */
    public function sourceOf(string $name): ?ResolvedTheme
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

    public function whyNotReadable(string $source): string
    {
        $dir = $this->sourceOf($source)?->dir;
        try {
            $dir === null ?: ThemeFiles::fingerprint($dir, true);
        } catch (\RuntimeException $e) {
            return "\"{$source}\" cannot be copied: " . ThemeText::plain($e->getMessage(), [$dir, $this->themesDir]);
        }
        return 'The theme to copy is not there, or cannot be read.';
    }

    /** Nobody could say whether it is still what was reviewed. */
    private function whyNotDeletable(string $folder): string
    {
        $why = 'It was changed just now.';
        try {
            ThemeFiles::identity("{$this->themesDir}/{$folder}");
        } catch (\RuntimeException $e) {
            $why = ThemeText::plain($e->getMessage(), ["{$this->themesDir}/{$folder}", $this->themesDir]);
        }
        return "The folder \"themes/{$folder}\" on the server cannot be read, so \"{$folder}\" cannot be "
            . "deleted: {$why}";
    }

    /**
     * What has the name now, and what would stand in the way of a folder of that name.
     *
     * `links` has, of a copy, the links in themes/ that would lead to it, and of a deletion what it would take
     * from other themes ({@see ThemeLinks}).
     *
     * @return array{revision: string, folders: array<string,string>, links: list<string>} the revision is
     *         `absent` without a record, and `broken` when that cannot be read. A deleted theme's is absent:
     *         whoever changes a theme next clears it away first.
     */
    private function thereNow(string $name, string $action): array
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
                // Also a link that leads nowhere now, as to a disk that is away: it goes with the theme, or the
                // theme would be back with the disk.
                $isEntry = is_dir($path) || ($action === 'delete' && is_link($path) && !file_exists($path));
                $folders[$entry] = $isEntry
                    ? self::filesOf($path, $action === 'delete') ?? 'unreadable'
                    : 'no folder';
            } elseif ($action === 'duplicate' && $this->leadsTo($path, $name)) {
                $leading[] = mb_scrub($entry, 'UTF-8');
            }
        }
        if ($action === 'delete') {
            $leading = (new ThemeLinks($this->themesDir))->into($name, $this->usage->renderTheme);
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

    /**
     * @param bool $asEntry of a link the link itself, and not what it leads to
     * @return ?string a folder's fingerprint, links included; null when it cannot be read
     */
    private static function filesOf(string $dir, bool $asEntry = false): ?string
    {
        try {
            return $asEntry ? ThemeFiles::identity($dir) : ThemeFiles::fingerprint($dir, true);
        } catch (\RuntimeException) {
            return null;
        }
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
        if ($review->source !== null && $was['source'] !== $is['source']) {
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
                $is['there']['revision'] === 'broken'
                    => "The record that the server keeps of \"{$name}\" cannot be read any more.",
                !$had && $has => "Someone else made a theme called \"{$name}\" after you opened this review.",
                $had && !$has => "\"{$name}\" was deleted after you opened this review.",
                $was['there']['revision'] !== $is['there']['revision']
                    => "\"{$name}\" was replaced by someone else after you opened this review.",
                $was['there']['folders'] !== $is['there']['folders']
                    => "The files of \"{$name}\" were changed after you opened this review.",
                $review->action === 'delete' => 'What other themes have in the folder of "' . $name
                    . '" was changed after you opened this review.',
                default => "The links in the themes folder that lead to \"{$name}\" were changed after you opened "
                    . 'this review.',
            };
        }
        if ($was['source'] !== $is['source']) {
            return "The previous version of \"{$name}\" is no longer there, or was changed after you opened this "
                . 'review.';
        }
        if ([$was['previous'], $was['keeps_current']] !== [$is['previous'], $is['keeps_current']]) {
            return "The version of \"{$name}\" that you could go back to afterwards is not the one it was when you "
                . 'opened this review: its files were removed from the server, or put back.';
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
                $review->action === 'delete' && $one === null => "{$where} now uses \"{$name}\" as its theme.",
                $review->action === 'delete' && $other === null
                    => "{$where} no longer uses \"{$name}\" as its theme.",
                $one !== null && $other !== null && ['overrides' => 0] + $one === ['overrides' => 0] + $other
                    => "The Theme editor's changes to \"{$name}\" in {$edits} are not the ones you reviewed.",
                ($other['after'] ?? null) === $name && ($one['after'] ?? null) !== $name
                    => "{$where} would now use \"{$name}\" as its theme.",
                ($one['after'] ?? null) === $name && ($other['after'] ?? null) !== $name
                    => "{$where} would no longer use \"{$name}\" as its theme.",
                default => "{$where} has changed its theme, or whether it is active, after you opened this review.",
            };
        }
        if ($was['loses'] !== $is['loses']) {
            return 'The blocks that visitors would no longer see are not the ones they were when you opened this '
                . 'review.';
        }
        return 'Something that this review was made from has changed.';
    }

    /**
     * @param array<string,mixed> $binding
     * @return array<string,mixed> as it is once it has been stored
     */
    private static function asStored(array $binding): array
    {
        return json_decode(ThemeReviewStore::encode($binding), true, 64, JSON_THROW_ON_ERROR);
    }
}
