<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

use Thallo\Contracts\Themes\ThemeChangeLock;

/** Makes a copy of a theme's files a version of an installed theme. Only under the lock on theme changes. */
final class ThemePlacement
{
    /**
     * @param string $themesDir with no slash at its end
     * @param \Closure(string): void $step is told the name of each step when it is done
     */
    public function __construct(
        private readonly string $themesDir,
        private readonly ThemeResolver $themes,
        private readonly ThemeChangeLock $lock,
        private readonly \Closure $step,
    ) {
    }

    /**
     * The version's folder first, with a lease on it that keeps every cleanup away, and then the record
     * that names it. Without the record it is nothing, and is cleared away in time.
     *
     * @param \Closure(string): ThemeRecord $record the theme's record once it has this version
     * @throws \Throwable nothing was changed then
     */
    public function put(ThemeCopy $copy, string $name, \Closure $record): ResolvedTheme
    {
        $version = ThemeRecord::newId();
        $dir = $this->themes->versionDir($name, $version);
        $lease = null;
        try {
            $records = new ThemeRecords($this->themesDir);
            $records->makeFolder();
            ThemeRights::haveFolderOfTheSite(dirname($dir), $this->themesDir);
            $file = ThemeLease::file($dir);
            if (@file_put_contents($file, '') === false || !ThemeRights::give($file, 0644)) {
                throw new \RuntimeException("Cannot write {$file}.");
            }
            ThemeRights::handOver($file, $this->themesDir);
            $lease = ThemeLease::hold($dir);
            ($this->step)('leased');
            $this->move($copy, $dir);
            ($this->step)('placed');
            $new = $record($version);
            $this->lock->assertHeld();
            $records->write($new);
        } catch (\Throwable $e) {
            foreach ([$dir, ThemeLease::file($dir)] as $left) {
                try {
                    ThemeFiles::remove($left);
                } catch (\RuntimeException) {
                    // Why it stopped is what matters; no record names the rest, so it goes in time.
                }
            }
            @rmdir(dirname($dir));
            throw $e;
        } finally {
            $lease?->release();
        }
        return new ResolvedTheme($name, $dir, $new->revision, $version, 'installed');
    }

    /**
     * Where .installed is on another disk it is copied, which no reader can see.
     */
    private function move(ThemeCopy $copy, string $dir): void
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
}
