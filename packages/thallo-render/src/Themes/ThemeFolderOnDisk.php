<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\ThemeBlocks\ThemeFolder;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Render\Themes\Parts\PartFile;

/** One look at a theme's folder: its parts read at most once, its pictures found inside its `assets/`. */
final class ThemeFolderOnDisk implements ThemeFolder
{
    private ?ThemeParts $parts = null;

    /** @var array<string,?string> */
    private array $assets = [];

    public function __construct(
        private readonly string $name,
        private readonly string $dir,
        private readonly ThemePartsReader $reader,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function parts(): ThemeParts
    {
        return $this->parts ??= $this->reader->read($this->dir);
    }

    public function asset(string $path): ?string
    {
        if (array_key_exists($path, $this->assets)) {
            return $this->assets[$path];
        }
        if (!PartFile::asset($path) || is_link("{$this->dir}/assets")) {
            return $this->assets[$path] = null;
        }
        $root = realpath("{$this->dir}/assets");
        $real = realpath("{$this->dir}/assets/{$path}");
        return $this->assets[$path] = $root !== false && $real !== false && str_starts_with($real, $root . '/')
            && is_file($real) && is_readable($real) ? $real : null;
    }

    public function assetUrl(string $path): ?string
    {
        if ($this->asset($path) === null) {
            return null;
        }
        // As asset() in a template has it: the theme's name tells a browser that a switch is new.
        $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
        return '/theme-assets/' . $encoded . '?t=' . rawurlencode($this->name);
    }
}
