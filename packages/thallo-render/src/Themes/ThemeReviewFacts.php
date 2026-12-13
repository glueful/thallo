<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeFiles;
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
                'source' => match (true) {
                    $action === 'restore' => $this->previousNow($name),
                    $source === null => null,
                    default => $this->sourceNow($source),
                },
                'previous' => $action === 'replace' ? $this->previousThen($name) : null,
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
        $is = self::asStored($facts['binding']);
        return $was === $is ? null : $this->difference($review, $was, $is, $facts['uses']);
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

    /** The version that Restore would go back to once the theme is replaced; null when nobody can say. */
    private function previousThen(string $name): ?string
    {
        try {
            $record = (new ThemeRecords($this->themesDir))->read($name);
            return $record?->deleted === true
                ? null
                : $this->themes->previousAfterReplacing($record ?? ThemeRecord::installed($name, ThemeRecord::FOLDER));
        } catch (ThemeConfigError) {
            return null;
        }
    }

    /**
     * Where the theme's current version is gone from the server, what that means for who replaces it.
     *
     * @param array<string,mixed> $binding
     */
    public function noticeOfPrevious(string $name, array $binding): ?string
    {
        $record = (new ThemeRecords($this->themesDir))->read($name);
        if ($record === null || $binding['previous'] === $record->current) {
            return null;
        }
        $dir = $this->themes->previous($name)?->dir;
        $version = $dir === null ? null : ThemeCard::fromDir($name, $dir)->toArray()['version'];
        return "The version of \"{$name}\" that was in use is no longer on the server, so it cannot be had back. "
            . 'After this, "Restore previous" goes back to the one before it'
            . ($version === null ? '.' : ", version {$version}.");
    }

    /**
     * Why there is nothing that could be replaced, or put back.
     *
     * @param array<string,mixed> $binding
     * @return ?string null: there is
     */
    public function whyNotThere(string $action, string $name, array $binding): ?string
    {
        ['revision' => $revision, 'folders' => $there] = $binding['there'];
        if ($revision === 'broken') {
            return "The file \"themes/.installed/{$name}.json\" on the server, which says what versions \"{$name}\" "
                . 'has, cannot be read. Put it back from a backup first.';
        }
        if ($revision === 'absent') {
            $folders = array_keys(array_filter($there, static fn (string $files): bool => $files !== 'no folder'));
            // Nor is one that was deleted and is still being cleared away.
            if ($folders === [] || $this->sourceOf((string) $folders[0]) === null) {
                return "There is no theme called \"{$name}\".";
            }
            if (count($folders) > 1) {
                return "The themes folder has \"{$folders[0]}\" and \"{$folders[1]}\", which differ only in capitals. "
                    . 'A theme that is replaced would hide both. Rename one of them first.';
            }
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
                default => "The links in the themes folder that lead to \"{$name}\" were changed after you opened "
                    . 'this review.',
            };
        }
        if ($was['source'] !== $is['source']) {
            return "The previous version of \"{$name}\" is no longer there, or was changed after you opened this "
                . 'review.';
        }
        if ($was['previous'] !== $is['previous']) {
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
     * @param array<string,mixed> $binding
     * @return array<string,mixed> as it is once it has been stored
     */
    private static function asStored(array $binding): array
    {
        return json_decode(ThemeReviewStore::encode($binding), true, 64, JSON_THROW_ON_ERROR);
    }
}
