<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

use Psr\Log\LoggerInterface;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\OverrideSwitch;

/**
 * Removes what theme changes leave behind: what this system user had waiting for an hour
 * ({@see ThemeIncoming}), versions that were retired an hour ago, version folders that no record has named
 * for an hour, what is left of a theme that was being deleted, and the compiled templates of revisions that
 * are gone. Deleting a theme ends here too: once its record says so, {@see finishDeleting()} does the rest,
 * and where that was killed, the next run does it.
 *
 * It runs inside the lock on theme changes, so no version can be on its way into a record meanwhile.
 * A version goes only while its lease is held alone, from before the record is written without it until
 * its folder and its lease file are gone: a reader who waits for the lease then reads the record again.
 * Killed at any step, it leaves something that no record names, for a later time.
 *
 * A version waits for its record for a while: an install makes it first, and a backup that is copied back
 * may well do so too. So one that no record names stays until nothing in it has been written for an hour
 * ({@see isNew()}).
 *
 * Never removed: a version that a record names as current or previous, the versions of a theme whose
 * record cannot be read, a hand-copied folder other than the very one that a deleted theme had, and anything
 * Thallo would not have put there. A link goes, and what it leads to stays.
 */
final class ThemeCleanup
{
    /** How long a retired version stays, for pages that still name its files, and one that has no record. */
    public const KEPT = 3600;

    /** How far the clock may be behind what is on the disk, for that to count as just written. */
    private const SET_BACK = 60;

    /** @see ThemeRecords::write() */
    private const TEMPORARY = '/\A\.[a-z0-9][a-z0-9_-]*(?:\.waiting)?\.json\.tmp-\d+-[0-9a-f]+\z/';

    private readonly string $dir;
    private readonly ThemeRecords $records;

    /**
     * @param string $twigCacheDir where each revision's compiled templates have a folder, `{theme}@{revision}`
     * @param string $renderTheme what RENDER_THEME says, which may need the folder of a deleted theme
     */
    public function __construct(
        private readonly string $themesDir,
        private readonly string $twigCacheDir,
        private readonly ThemeIncoming $incoming,
        private readonly ThemeChangeLock $lock,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?OverrideSwitch $overrides = null,
        private readonly string $renderTheme = 'default',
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
            $this->removeTakenAway();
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
            } catch (ThemeChangeLockLost | \LogicException $e) {
                throw $e;
            } catch (\Exception $e) {
                $this->log($e); // also where the database does not let the edits of a deleted one be switched off
            }
        }
        $this->removeTakenAway();
        $this->removeCompiledTemplates();
    }

    /**
     * What is left to do for a theme whose record says that it is deleted: its edits are switched off in every
     * workspace, its folder is taken out of themes/, its versions go, then its record, and at last the files of
     * the folder. Each can be done again, and where one fails the record stays for the next time, and the name
     * taken. A version that somebody reads, or that cannot be removed, keeps neither: without a record it goes
     * like any that no record names, and is in nobody's way until then.
     *
     * Where another theme needs the folder or a version by now, which somebody may have put there since, all of
     * it stays until that has changed.
     *
     * A folder that is not the one the theme had ({@see DeletedFolder}) is a later theme, which somebody has put
     * there since: it stays.
     *
     * Only inside {@see ThemeChangeLock::exclusive()}.
     *
     * @param ?\Closure(string): void $step is told the name of each step when it is done
     * @throws ThemeFilesNeeded by whom
     * @throws \Exception it is not done, and the theme is gone for everybody all the same
     */
    public function finishDeleting(string $name, ?\Closure $step = null): void
    {
        if ($this->records->waiting($name) !== null) {
            return;
        }
        $step ??= static fn (string $done) => null;
        $record = $this->records->read($name);
        if ($record?->deleted !== true) {
            return;
        }
        $this->lock->assertHeld();
        $this->overrides?->off($name);
        $step('switched off');
        $isThere = $this->isFolderThere($record);
        // Where a link has the versions elsewhere, they stay there.
        $versions = is_link("{$this->dir}/{$name}") ? [] : $this->versionsOf($name);
        if ($isThere || $versions !== []) {
            $needed = (new ThemeLinks($this->themesDir))->into($name, $this->renderTheme, $isThere);
            if ($needed !== []) {
                throw new ThemeFilesNeeded($name, $needed);
            }
        }
        !$isThere ?: $this->takeFolderAway($record);
        $step('taken away');
        $record->deletedFolder === null ?: $this->removeCompiledTemplatesOf($name);
        foreach ($versions as $version) {
            $this->drop($name, $record, $version);
        }
        @rmdir("{$this->dir}/{$name}"); // empty, or it stays
        $step('versions gone');
        $this->lock->assertHeld();
        $this->records->remove($name);
        $step('record gone');
        $this->removeTakenAway();
        $step('files gone');
    }

    /** Whether files of a theme that was deleted are on the disk still, a version that somebody reads, say. */
    public function hasFilesOf(string $name): bool
    {
        clearstatcache(true);
        return @lstat("{$this->dir}/{$name}") !== false
            || in_array($name, array_column($this->incoming->takenAway(), 1), true);
    }

    /**
     * Whether the folder that the theme had is in themes/ still.
     *
     * @throws \RuntimeException nobody can tell
     */
    private function isFolderThere(ThemeRecord $record): bool
    {
        $folder = $record->deletedFolder;
        if ($folder === null || in_array([$record->revision, $record->name], $this->incoming->takenAway(), true)) {
            return false;
        }
        $isThere = (new DeletedFolder($this->themesDir, $folder['name']))
            ->isStillThere($record->revision, $folder['link']);
        $path = rtrim($this->themesDir, '/') . '/' . $folder['name'];
        if (!$isThere && @lstat($path) !== false) {
            ThemeLog::warning($this->logger, "{$path} is another than the one that was deleted, so it stays.");
        }
        return $isThere;
    }

    /**
     * In one step, and where the disk does not do that, such as that of an image in a container, file by file:
     * the theme is gone for everybody already, and its name is not to stay taken for that.
     *
     * @throws \RuntimeException some of it is still there
     */
    private function takeFolderAway(ThemeRecord $record): void
    {
        ['name' => $name, 'link' => $link] = $record->deletedFolder ?? ['name' => $record->name, 'link' => null];
        $folder = new DeletedFolder($this->themesDir, $name);
        $this->lock->assertHeld();
        if ($link === null && !$folder->isMarked($record->revision)) {
            $folder->removeEmpty(); // nothing else is taken that does not say whose it is
            return;
        }
        try {
            $this->incoming->takeAway($name, $record->revision);
        } catch (\RuntimeException) {
            $folder->remove();
        }
    }

    /** As long as the record is there they say that the folder was taken away, so they go after it. */
    private function removeTakenAway(): void
    {
        try {
            $taken = $this->incoming->takenAway();
        } catch (\RuntimeException $e) {
            $this->log($e);
            return;
        }
        foreach ($taken as $path => [$id, $name]) {
            try {
                $record = $this->records->read($name);
                if ($record?->deleted !== true || $record->revision !== $id) {
                    ThemeFiles::remove($path);
                }
            } catch (\RuntimeException $e) {
                $this->log($e);
            }
        }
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
                ThemeLog::warning(
                    $this->logger,
                    "{$this->dir}/{$entry} is a link, so old versions in it are not cleared away.",
                );
            }
            $names[] = $entry;
        }
        return array_values(array_unique($names));
    }

    private function clear(string $name, int $now): void
    {
        if ($this->records->waiting($name) !== null) {
            return;
        }
        $record = $this->records->read($name); // one that cannot be read keeps all of its versions
        if ($record?->deleted) {
            $this->finishDeleting($name);
            return;
        }
        if (is_link("{$this->dir}/{$name}")) {
            return;
        }
        // A retired one may have been removed by hand: then only the record still has it.
        $hasRemoved = false;
        $retired = array_map(strval(...), array_keys($record->retired ?? []));
        foreach (array_unique([...$this->versionsOf($name), ...$retired]) as $version) {
            if ($this->mayGo($name, $record, $version, $now)) {
                $record = $this->drop($name, $record, $version);
                $hasRemoved = true;
            }
        }
        // Empty, or it stays. One that was empty before may be the first thing of a copy.
        $dir = "{$this->dir}/{$name}";
        if ($record === null && ($hasRemoved || (@scandir($dir) === ['.', '..'] && !self::isNew($dir, $now)))) {
            @rmdir($dir);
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

    private function mayGo(string $name, ?ThemeRecord $record, string $version, int $now): bool
    {
        $dir = "{$this->dir}/{$name}/{$version}";
        if ($record === null) {
            return !self::isNew($dir, $now);
        }
        if ($version === $record->current || $version === $record->previous) {
            return false;
        }
        $retired = $record->retired[$version] ?? null;
        return match (true) {
            $retired !== null => $now - $retired >= self::KEPT,
            default => !in_array($version, $record->revisions, true) && !self::isNew($dir, $now),
        };
    }

    /**
     * Whether anything of a folder, or its lease file, was put there in the last hour, by the time the
     * system itself keeps (ctime), which a copy cannot bring along. Everything in it counts, because a
     * folder's own time stands still while files are written further down.
     *
     * A time still to come was set before the clock was put back, and says nothing of how old the thing
     * is. It gets the time of now, as a change of its rights to the ones it has does, and its hour starts
     * again: so it neither goes too early nor stays until the clock is where it was.
     */
    private static function isNew(string $dir, int $now): bool
    {
        $isNew = false;
        $waiting = [$dir, ThemeLease::file($dir)];
        while ($waiting !== []) {
            $path = array_pop($waiting);
            $about = @lstat($path);
            if ($about === false) {
                continue;
            }
            $isLink = is_link($path);
            if ($about['ctime'] - $now > self::SET_BACK) {
                // Of a link, the link's own.
                $isLink ? @lchown($path, $about['uid']) : @chmod($path, $about['mode'] & 07777);
            }
            $isNew = $isNew || $now - $about['ctime'] < self::KEPT;
            foreach (!$isLink && is_dir($path) ? (@scandir($path) ?: []) : [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $waiting[] = "{$path}/{$entry}";
                }
            }
        }
        return $isNew;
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
            // That of a deleted theme gives nobody a version, and goes as a whole.
            $isNamed = $record !== null && !$record->deleted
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
                ThemeLog::warning($this->logger, "The temporary theme record {$file} cannot be removed.");
            }
        }
    }

    /**
     * By what the records say now, not by what was removed, so that it makes up for a run that was killed.
     * While a version is there that no record names, somebody may still read it under a revision that
     * nobody knows any more, and compile its templates: the theme's all stay until it has gone.
     *
     * Those of a hand-copied theme are kept under its name alone ({@see removeCompiledTemplatesOf()}).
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

    /**
     * Of a hand-copied theme that is deleted. Twig goes by the time of a file, and those of a later theme of
     * that name may be older than what was compiled for this one.
     */
    private function removeCompiledTemplatesOf(string $name): void
    {
        foreach (is_dir($this->twigCacheDir) ? (@scandir($this->twigCacheDir) ?: []) : [] as $entry) {
            try {
                strtolower($entry) !== $name ?: ThemeFiles::remove("{$this->twigCacheDir}/{$entry}");
            } catch (\RuntimeException $e) {
                $this->log($e);
            }
        }
    }

    /** @return array<string,string>|true those the record knows; true when there may be others */
    private function revisionsInUse(string $name): array|true
    {
        if ($this->records->waiting($name) !== null) {
            return true;
        }
        $revisions = $this->records->read($name)->revisions ?? [];
        return array_diff($this->versionsOf($name), $revisions) === [] ? $revisions : true;
    }

    private function log(\Throwable $e): void
    {
        ThemeLog::warning($this->logger, "Something of an old theme stays for now: {$e->getMessage()}");
    }
}
