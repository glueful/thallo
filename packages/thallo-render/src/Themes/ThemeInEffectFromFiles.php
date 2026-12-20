<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\ThemeBlocks\ThemeFolder;
use Thallo\Contracts\ThemeBlocks\ThemeInEffect;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeResolver;

/** The theme the site draws the asking workspace with, found in its folder on every ask. */
final class ThemeInEffectFromFiles implements ThemeInEffect
{
    /** @param \Closure(): string $workspace the uuid of the one in context; '' on a single site */
    public function __construct(
        private readonly ThemeUsage $usage,
        private readonly ThemeResolver $themes,
        private readonly ThemePartsReader $reader,
        private readonly \Closure $workspace,
    ) {
    }

    public function now(): ?ThemeFolder
    {
        $theme = $this->usage->inEffect($this->usage->choiceOf(($this->workspace)()));
        if ($theme === 'default') {
            return null;
        }
        try {
            $dir = $this->themes->resolve($theme)?->dir;
        } catch (ThemeConfigError) {
            return null; // its record is broken, and the site says so on every page
        }
        return $dir === null ? null : new ThemeFolderOnDisk($theme, $dir, $this->reader);
    }
}
