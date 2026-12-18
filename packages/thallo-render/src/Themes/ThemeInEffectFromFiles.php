<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\ThemeBlocks\ThemeInEffect;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Parts\PartFile;
use Thallo\Render\Themes\Store\ThemeResolver;

/** The theme the site draws the asking workspace with, read from its folder on every ask. */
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

    public function name(): ?string
    {
        return $this->folder()[0] ?? null;
    }

    public function parts(): ?ThemeParts
    {
        $dir = $this->folder()[1] ?? null;
        return $dir === null ? null : $this->reader->read($dir);
    }

    public function asset(string $path): ?string
    {
        $dir = $this->folder()[1] ?? null;
        if ($dir === null || !PartFile::asset($path) || is_link("{$dir}/assets")) {
            return null;
        }
        $root = realpath("{$dir}/assets");
        $real = realpath("{$dir}/assets/{$path}");
        return $root !== false && $real !== false && str_starts_with($real, $root . '/')
            && is_file($real) && is_readable($real) ? $real : null;
    }

    public function assetUrl(string $path): ?string
    {
        $name = $this->name();
        if ($name === null || $this->asset($path) === null) {
            return null;
        }
        // As asset() in a template has it: the theme's name tells a browser that a switch is new.
        $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
        return '/theme-assets/' . $encoded . '?t=' . rawurlencode($name);
    }

    /** @return array{0:string,1:string}|null the name and folder; null for the default theme or a broken one */
    private function folder(): ?array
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
        return $dir === null ? null : [$theme, $dir];
    }
}
