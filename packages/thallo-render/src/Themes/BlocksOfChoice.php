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
        // Everything the plan reads: its block and page files, theme.json, and every template (a block's
        // template, what it includes, and their total size are all checked).
        $files = [];
        $stat = static function (string $path, string $name) use (&$files): void {
            $found = @stat($path);
            if ($found !== false) {
                $files[$name] = [$found['size'], $found['mtime'], $found['ino']];
            }
        };
        $stat("{$folder->dir}/theme.json", 'theme.json');
        foreach (['blocks', 'pages'] as $sub) {
            foreach (glob("{$folder->dir}/{$sub}/*") ?: [] as $path) {
                $stat($path, $sub . '/' . basename($path));
            }
        }
        if (is_dir("{$folder->dir}/templates")) {
            $tree = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator("{$folder->dir}/templates", \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($tree as $path => $file) {
                if ($file instanceof \SplFileInfo && $file->isFile()) {
                    $stat((string) $path, substr((string) $path, strlen($folder->dir) + 1));
                }
            }
        }
        ksort($files);
        return hash('sha256', serialize([$theme, $folder->dir, $folder->revision, $folder->source, $files]));
    }

    public function write(ThemeChoicePlan $plan): void
    {
        if ($plan->result !== null) {
            $this->blocks->write($plan->theme, $plan->parts, $plan->result);
        }
    }
}
