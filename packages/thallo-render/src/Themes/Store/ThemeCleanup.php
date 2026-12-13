<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

use Psr\Log\LoggerInterface;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Render\ThemeConfigError;

/**
 * Removes what theme changes leave behind: what waited in .incoming for an hour, versions that were
 * retired an hour ago, version folders that no record names, what is left of a theme that was being
 * deleted, and the compiled templates of revisions that are gone.
 *
 * It runs inside the lock on theme changes, so no version can be on its way into a record meanwhile.
 * A version goes only while its lease is held alone, from before the record is written without it until
 * its folder and its lease file are gone: a reader who waits for the lease then reads the record again.
 * Killed at any step, it leaves something that no record names, for the next time.
 *
 * Never removed: a version that a record names as current or previous, the versions of a theme whose
 * record cannot be read, a hand-copied folder, and anything Thallo would not have put there. A link goes,
 * and what it leads to stays.
 */
final class ThemeCleanup
{
    /** How long a retired version stays, for pages that still name its files. */
    public const KEPT = 3600;

    /** @see ThemeRecords::write() */
    private const TEMPORARY = '/\A\.[a-z0-9][a-z0-9_-]*\.json\.tmp-\d+-[0-9a-f]+\z/';

    private readonly string $dir;
    private readonly ThemeRecords $records;

    /** @param string $twigCacheDir where each revision's compiled templates have a folder, `{theme}@{revision}` */
    public function __construct(
        private readonly string $themesDir,
        private readonly string $twigCacheDir,
        private readonly ThemeIncoming $incoming,
        private readonly ThemeChangeLock $lock,
        private readonly ?LoggerInterface $logger = null,
    ) {
        $this->dir = rtrim($themesDir, '/') . '/.installed';
        $this->records = new ThemeRecords($themesDir);
    }

    /**
     * Only inside {@see ThemeChangeLock::exclusive()}. What cannot be removed is logged and left for the
     * next time.
     *
     * @throws ThemeChangeLockLost
     */
    public function run(?int $now = null): void
    {
        $now ??= time();
        $this->incoming->sweep($now);
        clearstatcache(true);
        if (!is_dir($this->dir)) {
            return;
        }
        try {
            $names = $this->names();
        } catch (ThemeConfigError $e) {
            $this->log($e);
            return;
        }
        $this->removeTemporaryRecords($now);
        foreach ($names as $name) {
            try {
                $this->clear($name, $now);
            } catch (ThemeChangeLockLost $e) {
                throw $e;
            } catch (\RuntimeException $e) {
                $this->log($e);
            }
        }
        $this->removeCompiledTemplates();
    }

    /** @return list<string> every theme with a record, or with a folder for its versions */
    private function names(): array
    {
        $names = $this->records->names();
        foreach (@scandir($this->dir) ?: [] as $entry) {
            if (!ThemeRecord::isName($entry) || !is_dir("{$this->dir}/{$entry}")) {
                continue;
            }
            if (is_link("{$this->dir}/{$entry}")) {
                $this->logger?->warning(
                    "[Thallo] {$this->dir}/{$entry} is a link, so old versions in it are not cleared away.",
                );
                $names = array_diff($names, [$entry]);
            } else {
                $names[] = $entry;
            }
        }
        return array_values(array_unique($names));
    }

    private function clear(string $name, int $now): void
    {
        $record = $this->records->read($name); // one that cannot be read keeps all of its versions
        // A retired one may have been removed by hand: then only the record still has it.
        $retired = array_map(strval(...), array_keys($record->retired ?? []));
        foreach (array_unique([...$this->versionsOf($name), ...$retired]) as $version) {
            if (self::mayGo($record, $version, $now)) {
                $record = $this->drop($name, $record, $version);
            }
        }
        // As long as the hand-copied folder is there the record hides it: without one it would be a theme again.
        if ($record?->deleted && !$this->hasFolder($name)) {
            $this->lock->assertHeld();
            $this->records->remove($name);
            $record = null;
        }
        if ($record === null) {
            @rmdir("{$this->dir}/{$name}"); // empty, or it stays
        }
    }

    /** @return list<string> by their folders and their lease files: either may be all that is left of one */
    private function versionsOf(string $name): array
    {
        $versions = [];
        foreach (@scandir("{$this->dir}/{$name}") ?: [] as $entry) {
            $version = basename($entry, '.lease');
            if (ThemeRecord::isId($version) && !in_array($version, $versions, true)) {
                $versions[] = $version;
            }
        }
        return $versions;
    }

    private static function mayGo(?ThemeRecord $record, string $version, int $now): bool
    {
        if ($record === null) {
            return true;
        }
        if ($version === $record->current || $version === $record->previous) {
            return false;
        }
        $retired = $record->retired[$version] ?? null;
        return match (true) {
            $record->deleted => true,
            $retired !== null => $now - $retired >= self::KEPT,
            default => !in_array($version, $record->revisions, true),
        };
    }

    /** @return ?ThemeRecord the record as it is then */
    private function drop(string $name, ?ThemeRecord $record, string $version): ?ThemeRecord
    {
        $dir = "{$this->dir}/{$name}/{$version}";
        // Before the lease and not after it: a reader may be waiting for that.
        $this->lock->assertHeld();
        $lease = ThemeLease::takeAlone($dir);
        if ($lease === null) {
            return $record; // somebody reads it
        }
        try {
            $isNamed = $record !== null
                && (in_array($version, $record->revisions, true) || isset($record->retired[$version]));
            if ($isNamed) {
                $without = $record->without($version);
                $this->records->write($without);
                $record = $without;
            }
            ThemeFiles::remove($dir);
            ThemeFiles::remove(ThemeLease::file($dir));
        } catch (\RuntimeException $e) {
            $this->log($e);
        } finally {
            $lease->release();
        }
        return $record;
    }

    /** Whether themes/ has anything of this name, in any case. */
    private function hasFolder(string $name): bool
    {
        $entries = @scandir($this->themesDir);
        return $entries === false || in_array($name, array_map(strtolower(...), $entries), true);
    }

    /** Left by a process that was killed while it wrote a record. */
    private function removeTemporaryRecords(int $now): void
    {
        foreach (@scandir($this->dir) ?: [] as $entry) {
            $file = "{$this->dir}/{$entry}";
            if (
                preg_match(self::TEMPORARY, $entry) === 1
                && $now - (@lstat($file)['ctime'] ?? $now) >= self::KEPT
                && !@unlink($file)
            ) {
                $this->logger?->warning("[Thallo] The temporary theme record {$file} cannot be removed.");
            }
        }
    }

    /**
     * By what the records say now, not by what was removed, so that it makes up for a run that was killed.
     * While a version is there that no record names, somebody still reads it under a revision that nobody
     * knows any more, and may be compiling its templates: the theme's all stay until it has gone.
     *
     * The stylesheets built from a theme are not kept by revision but by what is in them, and another
     * theme, or a page in a browser, may have the same: they stay.
     */
    private function removeCompiledTemplates(): void
    {
        $known = [];
        foreach (is_dir($this->twigCacheDir) ? (@scandir($this->twigCacheDir) ?: []) : [] as $entry) {
            $parts = explode('@', $entry);
            if (count($parts) !== 2 || !ThemeRecord::isName($parts[0]) || !ThemeRecord::isId($parts[1])) {
                continue;
            }
            [$name, $revision] = $parts;
            try {
                // `:` so that a name made of digits stays a text
                $known[":{$name}"] ??= $this->revisionsInUse($name);
                if ($known[":{$name}"] !== true && !isset($known[":{$name}"][$revision])) {
                    ThemeFiles::remove("{$this->twigCacheDir}/{$entry}");
                }
            } catch (\RuntimeException $e) {
                $this->log($e);
            }
        }
    }

    /** @return array<string,string>|true those the record knows; true when there may be others */
    private function revisionsInUse(string $name): array|true
    {
        $revisions = $this->records->read($name)->revisions ?? [];
        return array_diff($this->versionsOf($name), $revisions) === [] ? $revisions : true;
    }

    private function log(\Throwable $e): void
    {
        $this->logger?->warning("[Thallo] Something of an old theme stays for now: {$e->getMessage()}");
    }
}
