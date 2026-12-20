<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\ThemeBlocks\ThemeFolder;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Render\Themes\Archive\ThemeArchiveRules;
use Thallo\Render\Themes\Check\ThemePartsCheck;
use Thallo\Render\Themes\Parts\PartFile;
use Thallo\Render\Themes\Parts\PartLimits;

/** One look at a theme's folder: its parts read at most once, its pictures found inside its `assets/`. */
final class ThemeFolderOnDisk implements ThemeFolder
{
    public const PREVIEW_ROUTE = '/_thallo/theme-page-preview';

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

    public function previewUrl(string $page): ?string
    {
        $file = $this->previewFile($page);
        if ($file === null) {
            return null;
        }
        // Its time tells a browser that a new version has another picture.
        return self::PREVIEW_ROUTE . '/' . rawurlencode($this->name) . '/' . rawurlencode($page)
            . '?v=' . (int) filemtime($file);
    }

    /**
     * The picture of a page's card, if the page names one in `assets/` that may be served as a picture. A public
     * request asks this, so it reads that page's file alone, and only as far as its `preview`.
     */
    public function previewFile(string $page): ?string
    {
        $path = $this->parts?->pages[$page]->preview ?? self::previewIn($this->dir, $page);
        $file = $path === null ? null : $this->asset($path);
        return $file !== null && isset(ThemePartsCheck::PICTURES[strtolower(pathinfo($file, PATHINFO_EXTENSION))])
            ? $file
            : null;
    }

    private static function previewIn(string $dir, string $page): ?string
    {
        $file = "{$dir}/pages/{$page}.json";
        if (
            ThemeArchiveRules::refusal("pages/{$page}.json") !== null || is_link("{$dir}/pages") || is_link($file)
            || !is_file($file) || (int) @filesize($file) > (new PartLimits())->bytes
        ) {
            return null;
        }
        $json = json_decode((string) @file_get_contents($file), false, 64);
        $preview = $json instanceof \stdClass && ($json->format ?? null) === 1 ? ($json->preview ?? null) : null;
        return is_string($preview) ? $preview : null;
    }
}
