<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

use Thallo\Render\ThemeConfigError;

/**
 * The one place that turns a theme's name into a folder.
 *
 * `default` is the pack's. A theme with a record is what the record names, in any case of its name,
 * and hides a hand-copied folder of that name. Any other is themes/{name}/, as it always was: the
 * name as it was given, a link followed.
 *
 * The answers are remembered until {@see forget()}, so a request or a job uses one version to its
 * end, and a lease on each installed version keeps cleanup away from it for as long.
 */
final class ThemeResolver
{
    private readonly string $themesDir;
    private readonly string $packThemesDir;
    private readonly ThemeRecords $records;
    private int $unit = 0;

    /** @var array<string,ResolvedTheme|null|false> lower-cased name => its theme; false: it has no record */
    private array $recorded = [];
    /** @var array<string,?ResolvedTheme> name as given, with no record => its folder */
    private array $folders = [];
    /** @var array<string,?ResolvedTheme> */
    private array $revisions = [];
    /** @var array<string,ThemeLease> version folder => the lease on it */
    private array $leases = [];
    /** @var ?list<string> */
    private ?array $names = null;

    public function __construct(string $themesDir, string $packThemesDir)
    {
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
        $key = strtolower($name);
        if (!array_key_exists($key, $this->recorded)) {
            $this->recorded[$key] = $this->fromRecord($key, null);
        }
        if ($this->recorded[$key] !== false) {
            return $this->recorded[$key];
        }
        if (!array_key_exists($name, $this->folders)) {
            $this->folders[$name] = $this->fromFolder($name);
        }
        return $this->folders[$name];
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
        $key = strtolower($name);
        $current = $this->recorded[$key] ?? null;
        if ($current instanceof ResolvedTheme && $current->revision === $revision) {
            return $current;
        }
        $key .= '@' . $revision;
        if (!array_key_exists($key, $this->revisions)) {
            $this->revisions[$key] = $this->fromRecord(strtolower($name), $revision) ?: null;
        }
        return $this->revisions[$key];
    }

    /**
     * Every theme there is: the pack's first, then the site's. One whose record is broken is among
     * them, and resolving it says so.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return $this->names ??= ['default', ...$this->siteNames()];
    }

    /** Drops what it remembers and its leases, and starts a new unit of work. */
    public function forget(): void
    {
        foreach ($this->leases as $lease) {
            $lease->release();
        }
        $this->recorded = $this->folders = $this->revisions = $this->leases = [];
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
        $name = strtolower($name);
        if (!ThemeRecord::isName($name) || !ThemeRecord::isId($version)) {
            throw new \InvalidArgumentException("'{$name}' and '{$version}' do not name an installed version.");
        }
        return "{$this->themesDir}/.installed/{$name}/{$version}";
    }

    /**
     * @param ?string $revision null = the one served now
     * @return ResolvedTheme|null|false false: the theme has no record
     */
    private function fromRecord(string $name, ?string $revision): ResolvedTheme|null|false
    {
        $record = $this->records->read($name);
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
                $record = $this->records->read($name);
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
        // Any path RENDER_THEME may hold today, but nothing hidden, and no second way to write a
        // name that would pass by its record.
        if (preg_match('#\A[^./\\\\\0][^/\\\\\0]*(?:/[^./\\\\\0][^/\\\\\0]*)*\z#', $name) !== 1) {
            return null;
        }
        $dir = $this->themesDir . '/' . $name;
        clearstatcache(true, $dir);
        return is_dir($dir) ? new ResolvedTheme($name, $dir, null, null, 'folder') : null;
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
        $recorded = $this->records->names();
        $names = [];
        foreach ($this->folderNames() as $folder) {
            if ($folder !== 'default' && !in_array(strtolower($folder), $recorded, true)) {
                $names[] = $folder;
            }
        }
        foreach ($recorded as $name) {
            try {
                $record = $this->records->read($name);
            } catch (ThemeConfigError) {
                $names[] = $name;
                continue;
            }
            $isGone = $record === null || $record->deleted
                || ($record->current === ThemeRecord::FOLDER && $this->folderInAnyCase($name) === null);
            if (!$isGone) {
                $names[] = $name;
            }
        }
        sort($names);
        return $names;
    }

    /** @return list<string> the folders in themes/, links to one included, nothing hidden */
    private function folderNames(): array
    {
        clearstatcache(true);
        $names = [];
        foreach (is_dir($this->themesDir) ? (scandir($this->themesDir) ?: []) : [] as $entry) {
            if ($entry[0] !== '.' && is_dir($this->themesDir . '/' . $entry)) {
                $names[] = $entry;
            }
        }
        return $names;
    }
}
