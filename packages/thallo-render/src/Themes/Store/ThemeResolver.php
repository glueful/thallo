<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

use Thallo\Render\ThemeConfigError;

/**
 * The one place that turns a theme's name into a folder.
 *
 * `default` is the pack's. A theme with a record is what the record names, in any case of its name,
 * and hides a hand-copied folder of that name. Any other is themes/{name}/, as it always was: the
 * name as it was given, a path or a link followed, but never by way of .installed or an .incoming folder. A
 * path that is the folder of a theme with a record is that theme, whatever its spelling.
 *
 * The themes found are remembered until {@see forget()}, so a request or a job uses one version to its
 * end, and a lease on each installed version keeps cleanup away from it for as long.
 */
final class ThemeResolver
{
    private readonly string $themesDir;
    private readonly string $packThemesDir;
    private readonly ThemeRecords $records;
    private int $unit = 0;

    /** @var array<string,string> path as given => the name whose record it would have */
    private array $paths = [];
    /** @var array<string,ResolvedTheme|null|false> lower-cased name => its theme; false: it has no record */
    private array $recorded = [];
    /** @var array<string,ResolvedTheme> name as given, with no record => its folder */
    private array $folders = [];
    /** @var array<string,?ResolvedTheme> */
    private array $revisions = [];
    /** @var array<string,ThemeLease> version folder => the lease on it */
    private array $leases = [];
    /** @var ?list<string> */
    private ?array $names = null;

    /** @var array<string,?ThemeRecord> A waiting change is decided once, also when an asset is asked for first. */
    private array $views = [];

    /** @param ?\Closure(string): ?bool $isConfirmed */
    public function __construct(
        string $themesDir,
        string $packThemesDir,
        private readonly ?\Closure $isConfirmed = null,
    ) {
        $this->themesDir = rtrim($themesDir, '/');
        $this->packThemesDir = rtrim($packThemesDir, '/');
        $this->records = new ThemeRecords($this->themesDir);
    }

    /**
     * @return ?ResolvedTheme null: no such theme, or a deleted one
     * @throws ThemeConfigError when its record is broken, or names a version that is not on disk
     */
    public function resolve(string $name): ?ResolvedTheme
    {
        if ($name === 'default') {
            $dir = $this->packThemesDir . '/default';
            return is_dir($dir) ? new ResolvedTheme('default', $dir, null, null, 'pack') : null;
        }
        $key = $this->recordName($name);
        if (!array_key_exists($key, $this->recorded)) {
            $this->recorded[$key] = $this->fromRecord($key, null);
        }
        if ($this->recorded[$key] !== false) {
            return $this->recorded[$key];
        }
        // That there is none is not remembered: the request may be the one that makes it.
        return $this->folders[$name] ??= $this->fromFolder($name);
    }

    /**
     * The version that was served under this revision, while it is kept: the current, the previous or
     * a retired one.
     *
     * @return ?ResolvedTheme null when the record does not know the revision, or there is no record
     */
    public function resolveRevision(string $name, string $revision): ?ResolvedTheme
    {
        if (!ThemeRecord::isId($revision)) {
            return null;
        }
        $name = $this->recordName($name);
        $current = $this->recorded[$name] ?? null;
        if ($current instanceof ResolvedTheme && $current->revision === $revision) {
            return $current;
        }
        $key = $name . '@' . $revision;
        if (!array_key_exists($key, $this->revisions)) {
            $this->revisions[$key] = $this->fromRecord($name, $revision) ?: null;
        }
        return $this->revisions[$key];
    }

    /**
     * The version that the theme would go back to.
     *
     * @return ?ResolvedTheme null when its record names none, or it is no longer on the disk
     * @throws ThemeConfigError when its record is broken
     */
    public function previous(string $name): ?ResolvedTheme
    {
        $record = $this->view($this->recordName($name));
        $revision = $record?->previous === null ? null : $record->revisionOf($record->previous);
        return $revision === null ? null : $this->resolveRevision($record->name, $revision);
    }

    /**
     * The version that the theme could go back to if its current one was replaced now: the current one. Only
     * where its folder has certainly gone, and that of the one before is certainly there, it is the one before.
     * One that cannot be read or is broken has not gone: it is mended sooner or later.
     */
    public function previousAfterReplacing(ThemeRecord $record): ?string
    {
        return $record->previous !== null
            && $this->isCurrentGone($record)
            && $this->isOnDisk($record->name, $record->previous) === true
            ? $record->previous
            : $record->current;
    }

    /** Whether the version served now has certainly gone from the disk, so that nobody can go back to it. */
    public function isCurrentGone(ThemeRecord $record): bool
    {
        return $this->isOnDisk($record->name, (string) $record->current) === false;
    }

    /**
     * Looked for from themes/ down, so that it has gone as well where a folder above it has: a change makes
     * that one again, and has to find the same answer then.
     *
     * @return ?bool null: it cannot be told, since one of the folders above it cannot be listed
     */
    private function isOnDisk(string $name, string $version): ?bool
    {
        $isFolder = $version === ThemeRecord::FOLDER;
        $dir = $this->themesDir;
        foreach ($isFolder ? [$name] : ['.installed', $name, $version] as $step) {
            $entries = @scandir($dir);
            if ($entries === false) {
                return null;
            }
            $isListed = in_array($step, $isFolder ? array_map(strtolower(...), $entries) : $entries, true);
            // A disk may take a name in any case, and somebody have renamed the folder.
            if (!$isListed && @lstat("{$dir}/{$step}") === false) {
                return false;
            }
            $dir .= '/' . $step;
        }
        return true;
    }

    /**
     * The hand-copied folder that an installed version has taken the place of. Until then it was served with
     * no revision, and for a while pages made from it are still open or kept somewhere.
     *
     * @param ?int $within only where that was less than so many seconds ago
     */
    public function replacedFolder(string $name, ?int $within = null): ?string
    {
        try {
            $record = $this->view($this->recordName($name));
        } catch (ThemeConfigError) {
            return null;
        }
        return $record === null || $record->deleted || $record->current === ThemeRecord::FOLDER
            || $record->folderReplaced === null
            || ($within !== null && abs(time() - $record->folderReplaced) >= $within)
            ? null
            : $this->folderInAnyCase($record->name);
    }

    /**
     * Every theme there is: the pack's first, then the site's. One whose record is broken is among
     * them, and resolving it says so. One with a folder in themes/ goes by the folder's spelling, as
     * the choices and overrides saved before it had a record do.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return $this->names ??= ['default', ...$this->siteNames()];
    }

    /** Whether themes/ has a hand-copied folder of this name, used or not. */
    public function hasFolder(string $name): bool
    {
        return is_dir("{$this->themesDir}/{$name}");
    }

    /** Whether a hand-copied folder of this name is hidden, or would be: a deleted theme has a record too. */
    public function hasRecord(string $name): bool
    {
        return $this->view($name) !== null;
    }

    /**
     * Whether a choice or a RENDER_THEME, as it was given, would be the theme of this name: in any case
     * of it, by a path to its folder, and whether or not the theme is there.
     */
    public function means(string $given, string $name): bool
    {
        if ($given === 'default' || $name === 'default') {
            return $given === $name;
        }
        $name = strtolower($name);
        return str_contains($given, '/')
            ? $this->themeAt($given, [$name]) === $name
            : strtolower($given) === $name;
    }

    /**
     * Whether what is served under a name now comes out of the hand-copied folder of another, by a link:
     * the folder itself, which such a link goes on serving when a record hides it from its own theme.
     * Without the folder the link leads nowhere. Where the folder is itself a link, this is about that
     * link: what it leads to is there without it.
     */
    public function isServedThrough(string $given, string $name): bool
    {
        $folder = $name === 'default' ? null : $this->folderInAnyCase(strtolower($name));
        if ($folder === null) {
            return false;
        }
        try {
            $served = $this->resolve($given);
        } catch (ThemeConfigError) {
            return false;
        }
        $entry = self::identity($folder, false);
        return $served?->source === 'folder'
            && $this->passes($served->dir, static fn (string $step): bool => self::identity($step, false) === $entry);
    }

    /** Drops what it remembers and its leases, and starts a new unit of work. */
    public function forget(): void
    {
        foreach ($this->leases as $lease) {
            $lease->release();
        }
        $this->views = $this->paths = $this->recorded = $this->folders = $this->revisions = $this->leases = [];
        $this->names = null;
        $this->unit++;
        clearstatcache(true);
    }

    /** Changes with every forget(), for whoever remembers something worked out from an answer. */
    public function unit(): int
    {
        return $this->unit;
    }

    /** Where an installed version is kept, whether or not it is there. */
    public function versionDir(string $name, string $version): string
    {
        return $this->records->versionDir($name, $version);
    }

    /**
     * Whether this is an installed version with nothing at templates/: it is then a theme without templates
     * of its own. An install makes the folder, and git, which keeps no empty one, loses it in a deploy. A
     * folder in themes/ without it is a theme that somebody has not finished.
     */
    public static function hasNoTemplates(string $dir): bool
    {
        $dir = rtrim($dir, '/');
        $templates = $dir . '/templates';
        return ThemeRecord::isId(basename($dir))
            && ThemeRecord::isName(basename(dirname($dir)))
            && basename(dirname($dir, 2)) === '.installed'
            && !file_exists($templates) && !is_link($templates);
    }

    /** @return list<string> Waiting first, since settlement removes the note last. */
    private function recordNames(): array
    {
        return array_unique([...$this->records->waitingNames(), ...$this->records->names()]);
    }

    private function view(string $name): ?ThemeRecord
    {
        $name = strtolower($name);
        if (array_key_exists($name, $this->views)) {
            return $this->views[$name];
        }
        $note = $this->records->waiting($name);
        if ($note === null) {
            return $this->records->read($name);
        }
        // If the row has already gone, the record read after this query already includes the change.
        $confirmed = $this->isConfirmed !== null && ($this->isConfirmed)($note->id) === true;
        $record = $this->records->read($name);
        return $this->views[$name] = $confirmed ? ThemeRecord::withWaiting($record, $note) : $record;
    }

    /** @return list<string> For the doctor, including themes that are not currently selected. */
    public function waitingWarnings(): array
    {
        $warnings = [];
        foreach ($this->records->waitingNames() as $name) {
            try {
                $note = $this->records->waiting($name);
                if ($note === null) {
                    continue;
                }
                $record = $this->view($name);
                if ($record?->revision === $note->revision && $this->isCurrentGone($record)) {
                    $warnings[] = "Theme {$name} is missing its confirmed version {$note->version}.";
                } elseif (time() - $note->since >= 900) {
                    // The schedule settles one every five minutes: this one it could not.
                    $warnings[] = "Theme {$name} version {$note->version} has been waiting for more than 15 minutes.";
                }
            } catch (ThemeConfigError $e) {
                $warnings[] = $e->getMessage();
            }
        }
        return $warnings;
    }

    /** The name a record would have for what is asked for; no record is found by a path that has none. */
    private function recordName(string $name): string
    {
        return str_contains($name, '/')
            ? $this->paths[$name] ??= $this->themeAt($name, $this->recordNames())
            : strtolower($name);
    }

    /**
     * Which of these names a path is the folder of in themes/, there or not; else the path itself.
     *
     * @param list<string> $names
     */
    private function themeAt(string $path, array $names): string
    {
        if ($names === []) {
            return $path;
        }
        $dir = (string) preg_replace('~(?:/+\.?)+\z~', '', $this->themesDir . '/' . $path);
        $entry = strtolower(basename($dir));
        if ($entry !== '..' && self::isSameFolder(dirname($dir), $this->themesDir)) {
            return in_array($entry, $names, true) ? $entry : $path;
        }
        foreach ($names as $name) {
            $folder = $this->folderInAnyCase($name);
            // Where a link in themes/ leads is a folder of its own.
            if ($folder !== null && !is_link($folder) && self::isSameFolder($dir, $folder)) {
                return $name;
            }
        }
        return $path;
    }

    private static function isSameFolder(string $a, string $b): bool
    {
        // By spelling too: themes/ itself may not be there yet.
        if (preg_replace('~(?:/\.)+(?=/|\z)~', '', $a) === $b) {
            return true;
        }
        $a = self::identity($a);
        return $a !== null && $a === self::identity($b);
    }

    /**
     * @param bool $follow false = of a link, the link itself
     * @return ?array{int, int} what a path is on the disk; null when nothing is there
     */
    private static function identity(string $path, bool $follow = true): ?array
    {
        $stat = $follow ? @stat($path) : @lstat($path);
        return $stat === false ? null : [$stat['dev'], $stat['ino']];
    }

    /**
     * @param ?string $revision null = the one served now
     * @return ResolvedTheme|null|false false: the theme has no record
     */
    private function fromRecord(string $name, ?string $revision): ResolvedTheme|null|false
    {
        $record = $this->view($name);
        while (true) {
            if ($record === null) {
                return false;
            }
            $asked = $revision ?? $record->revision;
            $version = $record->revisions[$asked] ?? null;
            if ($record->deleted || $version === null) {
                return null;
            }
            if ($version === ThemeRecord::FOLDER) {
                $dir = $this->folderInAnyCase($name);
                return $dir === null ? null : new ResolvedTheme($name, $dir, $asked, null, 'folder');
            }

            // Cleanup takes a version out of the record and then off the disk, and may have done so
            // since the record was read. With the lease held, a record that still names the version
            // means it stays.
            $dir = $this->versionDir($name, $version);
            $lease = isset($this->leases[$dir]) ? null : ThemeLease::hold($dir);
            clearstatcache(true, $dir);
            $isThere = is_dir($dir);
            try {
                // A reader may have waited on a lease while cleanup dropped this version.
                $note = $this->records->waiting($name);
                $record = $this->records->read($name);
                if ($note?->revision === $asked && $note->version === $version) {
                    $record = $this->views[$name] ?? $record;
                }
            } catch (ThemeConfigError $e) {
                $lease?->release();
                throw $e;
            }
            $isNamed = $record !== null && !$record->deleted && ($record->revisions[$asked] ?? null) === $version;
            if ($isNamed && $isThere) {
                if ($lease !== null) {
                    $this->leases[$dir] = $lease;
                }
                return new ResolvedTheme($name, $dir, $asked, $version, 'installed');
            }
            $lease?->release();
            if ($isNamed && $revision === null) {
                $file = "{$this->themesDir}/.installed/{$name}.json";
                throw new ThemeConfigError("The theme record {$file} names version {$version}, which is not on disk.");
            }
            if ($isNamed) {
                return null;
            }
        }
    }

    private function fromFolder(string $name): ?ResolvedTheme
    {
        // Not held to a naming rule: RENDER_THEME may be any path, such as ../shared. A name chosen in
        // the admin is, by RenderThemeValidator.
        $dir = $this->themesDir . '/' . $name;
        // Not true here: that would also empty PHP's memory of where every file is, which lasts from one
        // request to the next.
        clearstatcache();
        return is_dir($dir) && !$this->passesTheStore($dir)
            ? new ResolvedTheme($name, $dir, null, null, 'folder')
            : null;
    }

    /**
     * Whether the way to a folder leads through .installed or one of the .incoming folders, also when it
     * leads out again.
     * Only a record opens a version, and nothing opens an upload.
     */
    private function passesTheStore(string $dir): bool
    {
        $themes = self::identity($this->themesDir);
        $installed = self::identity($this->themesDir . '/.installed');
        // Of those that wait there is one for each system user, and never a link. A disk may take a name in
        // any case.
        $isClosed = static fn (string $step): bool =>
            ($installed !== null && self::identity($step) === $installed)
            || (stripos(basename($step), '.incoming-') === 0 && self::identity(dirname($step)) === $themes);
        return $this->passes($dir, $isClosed);
    }

    /**
     * Whether the way to a folder has a step that is the one looked for. Each step is followed as the
     * system does, links included, so it can be compared by what it is on the disk, not by its spelling.
     *
     * @param \Closure(string): bool $isIt
     */
    private function passes(string $dir, \Closure $isIt): bool
    {
        $at = '';
        $links = 0;
        $steps = explode('/', str_starts_with($dir, '/') ? $dir : getcwd() . '/' . $dir);
        while ($steps !== []) {
            $step = array_shift($steps);
            if ($step === '' || $step === '.') {
                continue;
            }
            if ($step === '..') {
                $at = rtrim(dirname($at), '/');
                continue;
            }
            $next = $at . '/' . $step;
            if ($isIt($next)) {
                return true;
            }
            $target = is_link($next) ? (string) readlink($next) : null;
            if ($target === null) {
                $at = $next;
                continue;
            }
            if (++$links > 40) {
                return true;
            }
            $at = str_starts_with($target, '/') ? '' : $at;
            array_unshift($steps, ...explode('/', $target));
        }
        return false;
    }

    /** The hand-copied folder a record stands for: its name may have been given in capitals. */
    private function folderInAnyCase(string $name): ?string
    {
        $found = $this->folderNames();
        foreach ([$name, ...$found] as $folder) {
            if (in_array($folder, $found, true) && strtolower($folder) === $name) {
                return $this->themesDir . '/' . $folder;
            }
        }
        return null;
    }

    /** @return list<string> */
    private function siteNames(): array
    {
        $recorded = $this->recordNames();
        $names = [];
        foreach ($this->folderNames() as $folder) {
            $isRecorded = in_array(strtolower($folder), $recorded, true);
            if ($folder !== 'default' && !$isRecorded && $this->fromFolder($folder) !== null) {
                $names[] = $folder;
            }
        }
        foreach ($recorded as $name) {
            $folder = $this->folderInAnyCase($name);
            $listed = $folder === null ? $name : basename($folder);
            try {
                $record = $this->view($name);
            } catch (ThemeConfigError) {
                $names[] = $listed;
                continue;
            }
            if ($record === null && $folder !== null && $this->fromFolder($listed) !== null) {
                $names[] = $listed;
            }
            $isGone = $record === null || $record->deleted
                || ($record->current === ThemeRecord::FOLDER && $folder === null);
            if (!$isGone) {
                $names[] = $listed;
            }
        }
        sort($names);
        return $names;
    }

    /** @return list<string> the folders in themes/, links to one included, nothing hidden */
    private function folderNames(): array
    {
        clearstatcache();
        $names = [];
        foreach (is_dir($this->themesDir) ? (scandir($this->themesDir) ?: []) : [] as $entry) {
            if ($entry[0] !== '.' && is_dir($this->themesDir . '/' . $entry)) {
                $names[] = $entry;
            }
        }
        return $names;
    }
}
