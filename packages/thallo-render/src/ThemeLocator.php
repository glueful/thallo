<?php

declare(strict_types=1);

namespace Thallo\Render;

use Thallo\Render\Style\ThemeVocabulary;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeSettingsBlock;

/**
 * Resolves the active theme's filesystem paths per the spec §4 ladder:
 *   0. ThemeResolver says which folder the name is; a broken record throws ThemeConfigError, like (2)
 *   1. app theme dir missing entirely → pack default (a warning is the caller's job)
 *   2. app theme present but invalid theme.json → ThemeConfigError (loud 500)
 *   3. pack default missing/invalid → RuntimeException (broken install, hard 500)
 *   4. per-TEMPLATE fallback happens in the Twig loader: activePaths() returns the app
 *      theme first, then any contributed template dirs, then the pack default last, so a
 *      theme may omit any template and a contribution may omit any template.
 * Resolution happens at construction. The container builds one per request, naming the theme
 * ActiveThemeSource resolves then (the Appearance page's choice, else RENDER_THEME, else
 * `default`), so a theme chosen in the admin applies on the next request; only a change to
 * RENDER_THEME itself waits for a restart, because it is read with the config at boot.
 *
 * Contributed template dirs (storefront-rendering spec §5.2) resolve BETWEEN the app theme
 * and the render default: the app theme overrides a contribution, and a contribution overrides
 * the render default. Zero contributions leaves the chain byte-identical to before the seam
 * existed.
 */
final class ThemeLocator
{
    /** @var array{templates: list<string>, assets: string, name: string} */
    private array $active;

    /** @var array<string,mixed> validated theme.json `settings` block (may be empty) */
    private array $settings = [];

    private ThemeVocabulary $vocabulary;

    private string $themeDir;

    /** Kept for as long as this is: it holds the lease on an installed version's folder. */
    private readonly ThemeResolver $resolver;

    /** Null when the shipped theme is served. */
    private ?ResolvedTheme $resolved;

    /** @param list<string> $contributedTemplateDirs absolute dirs, in registry order (spec §5.2) */
    public function __construct(
        string $themeName,
        string $appThemesDir,
        ?string $packThemesDir = null,
        array $contributedTemplateDirs = [],
        ?ThemeResolver $resolver = null,
    ) {
        $packThemesDir ??= dirname(__DIR__) . '/themes';
        $this->resolver = $resolver ?? new ThemeResolver($appThemesDir, $packThemesDir);
        $default = $packThemesDir . '/default';
        if (!is_dir($default . '/templates') || $this->readThemeJson($default) === null) {
            throw new \RuntimeException(
                'The thallo-render default theme is missing or invalid — broken install.',
            );
        }

        $this->resolved = $themeName === 'default' ? null : $this->resolver->resolve($themeName);
        $appTheme = $this->resolved?->dir;
        $templates = [];
        $assets = $default . '/assets';
        $name = 'default';
        $json = $this->readThemeJson($default);

        if ($appTheme !== null) {
            $appJson = $this->readThemeJson($appTheme);
            if ($appJson === null) {
                throw new ThemeConfigError(
                    "Theme \"{$themeName}\" has a missing or invalid theme.json ({$appTheme}/theme.json).",
                );
            }
            $templates[] = $appTheme . '/templates';
            $assets = $appTheme . '/assets';
            $name = $themeName;
            $json = $appJson;
        }
        foreach ($contributedTemplateDirs as $contributedDir) {
            $templates[] = $contributedDir;
        }
        $templates[] = $default . '/templates';

        $this->active = ['templates' => $templates, 'assets' => $assets, 'name' => $name];
        $this->settings = ThemeSettingsBlock::validate($json['settings'] ?? [], $name);
        // The vocabulary and stylesheet manifest (visual builder spec §2.2): a theme missing any
        // baseline name or listing a stylesheet that does not exist fails to load, loudly.
        $this->themeDir = $appTheme ?? $default;
        $this->vocabulary = ThemeVocabulary::fromThemeJson($json, $this->themeDir);
    }

    /** The active theme's vocabulary mapping and stylesheet manifest. */
    public function vocabulary(): ThemeVocabulary
    {
        return $this->vocabulary;
    }

    /** The active theme's directory (its theme.json, assets and templates live under it). */
    public function themeDir(): string
    {
        return $this->themeDir;
    }

    /** What the active theme is served under; null when no record names it. */
    public function revision(): ?string
    {
        return $this->resolved?->revision;
    }

    /**
     * What to keep things made from the theme's files under: its name, as ever, or the one its record
     * has and the revision, whichever way the name was spelled.
     */
    public function cacheName(): string
    {
        return $this->resolved?->revision === null
            ? $this->active['name']
            : "{$this->resolved->name}@{$this->resolved->revision}";
    }

    /**
     * The ACTIVE theme's validated `settings` block ({@see ThemeSettingsBlock}).
     *
     * @return array<string,mixed>
     */
    public function settings(): array
    {
        return $this->settings;
    }

    /** @return array{templates: list<string>, assets: string, name: string} */
    public function activePaths(): array
    {
        return $this->active;
    }

    /** @return array<string,mixed>|null null = missing or invalid */
    private function readThemeJson(string $themeDir): ?array
    {
        $file = $themeDir . '/theme.json';
        if (!is_file($file)) {
            return null;
        }
        $decoded = json_decode((string) file_get_contents($file), true);
        if (!is_array($decoded) || !is_string($decoded['name'] ?? null) || $decoded['name'] === '') {
            return null;
        }
        return $decoded;
    }
}
