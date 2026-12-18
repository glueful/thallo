<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ThemeBlocksOfChoice;
use Thallo\Contracts\ThemeBlocks\ThemeChoicePlan;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Contracts\Themes\ThemeChangeBlocked;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Check\CheckTime;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeResolver;

final readonly class BlocksOfChoice implements ThemeBlocksOfChoice
{
    public function __construct(
        private ThemeResolver $themes,
        private ThemePartsReader $reader,
        private BlockRegistry $blocks,
        private ThemeCheck $check,
    ) {
    }

    private function folder(string $theme): ?ResolvedTheme
    {
        try {
            return $this->themes->resolve($theme);
        } catch (ThemeConfigError) {
            // A broken record supplies no files. Stored blocks still require the lock.
            return null;
        }
    }

    public function concerns(string $theme): bool
    {
        $folder = $this->folder($theme);
        return ($folder !== null && $this->reader->read($folder->dir)->blocks !== [])
            || $this->blocks->knows($theme);
    }

    public function plan(string $theme, bool $restoreDeclined = true): ThemeChoicePlan
    {
        $folder = $this->folder($theme);
        if ($folder === null || !is_dir($folder->dir . '/blocks')) {
            return new ThemeChoicePlan($theme);
        }
        // A gallery timeout is not evidence that this theme brings no blocks.
        $check = $this->check->check($folder->dir, $theme, new CheckTime(20.0));
        if ($check->tookTooLong) {
            throw new ThemeChangeBlocked('Could not check the theme blocks in time. Try again.');
        }
        $parts = $this->reader->read($folder->dir);
        if ($check->partsOmitted || $parts->problems !== []) {
            if ($folder->source === 'installed') {
                throw new ThemeChangeBlocked('Check the theme’s block and starter page files before using it.');
            }
            return new ThemeChoicePlan($theme);
        }
        if ($parts->blocks === []) {
            return new ThemeChoicePlan($theme);
        }
        return new ThemeChoicePlan($theme, $parts, $this->blocks->plan($theme, $parts, $restoreDeclined));
    }

    public function digest(string $theme): string
    {
        $folder = $this->folder($theme);
        if ($folder === null) {
            return hash('sha256', serialize([$theme, null]));
        }
        clearstatcache();
        $files = [];
        foreach (['blocks', 'templates/blocks'] as $sub) {
            $dir = "{$folder->dir}/{$sub}";
            foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $file) {
                $stat = @stat("{$dir}/{$file}");
                if ($stat !== false && is_file("{$dir}/{$file}")) {
                    $files["{$sub}/{$file}"] = [$stat['size'], $stat['mtime'], $stat['ino']];
                }
            }
        }
        return hash('sha256', serialize([$theme, $folder->dir, $folder->revision, $folder->source, $files]));
    }

    public function write(ThemeChoicePlan $plan): void
    {
        if ($plan->result !== null) {
            $this->blocks->write($plan->theme, $plan->parts, $plan->result);
        }
    }
}
