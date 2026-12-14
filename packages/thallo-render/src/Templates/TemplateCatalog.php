<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * The merged template listing (spec §6): pack-default files + app-theme files + active
 * DB rows, with per-path origin (db > theme > package > default — loader precedence). Also reads
 * a FILESYSTEM source (theme file first, pack default second) as the editor's
 * copy-from-disk starting point.
 */
final class TemplateCatalog
{
    private readonly ThemeResolver $themes;

    public function __construct(
        private readonly TemplateRepository $repo,
        string $appThemesDir,
        private readonly string $packThemesDir,
        /** @var list<array{contributor_id: string, dir: string}> registry order = precedence order */
        private readonly array $contributions = [],
        ?ThemeResolver $themes = null,
    ) {
        $this->themes = $themes ?? new ThemeResolver($appThemesDir, $packThemesDir);
    }

    /** The app theme's own folder; null for the pack's, and when there is no such theme. */
    private function appThemeDir(string $theme): ?string
    {
        return $theme === 'default' ? null : $this->themes->resolve($theme)?->dir;
    }

    /** @return list<array{path:string,origin:string,overridden:bool,updated_at:?string}> */
    public function list(string $theme): array
    {
        $files = [];
        foreach ($this->walk($this->packThemesDir . '/default/templates') as $p) {
            $files[$p] = 'default';
        }
        foreach (array_reverse($this->contributions) as $contribution) {
            foreach ($this->walk(rtrim($contribution['dir'], '/')) as $p) {
                $files[$p] = 'package';
            }
        }
        $themeRoot = $this->appThemeDir($theme);
        if ($themeRoot !== null) {
            foreach ($this->walk($themeRoot . '/templates') as $p) {
                $files[$p] = 'theme';
            }
        }
        $rows = $this->repo->listActive($theme);

        $paths = array_unique([...array_keys($files), ...array_keys($rows)]);
        sort($paths);
        $out = [];
        foreach ($paths as $p) {
            $out[] = [
                'path' => $p,
                'origin' => isset($rows[$p]) ? 'db' : $files[$p],
                'overridden' => isset($rows[$p]),
                'updated_at' => isset($rows[$p]) && $rows[$p] !== '' ? $rows[$p] : null,
            ];
        }
        return $out;
    }

    /** @return array{source:string,origin:string}|null filesystem read (db handled by caller) */
    public function readFile(string $theme, string $path): ?array
    {
        $themeRoot = $this->appThemeDir($theme);
        if ($themeRoot !== null) {
            $themeFile = $themeRoot . '/templates/' . $path;
            if (is_file($themeFile)) {
                return ['source' => (string) file_get_contents($themeFile), 'origin' => 'theme'];
            }
        }
        foreach ($this->contributions as $contribution) {
            $file = rtrim($contribution['dir'], '/') . '/' . $path;
            if (is_file($file)) {
                return ['source' => (string) file_get_contents($file), 'origin' => 'package'];
            }
        }
        $default = $this->packThemesDir . '/default/templates/' . $path;
        if (is_file($default)) {
            return ['source' => (string) file_get_contents($default), 'origin' => 'default'];
        }
        return null;
    }

    /**
     * READ-ONLY theme files for the admin browser (custom-css follow-up):
     * the theme's asset stylesheets/scripts and theme.json — viewable so
     * operators can find class names to override in custom.css, never
     * editable (no DB layer serves them; the save grammar rejects them).
     *
     * @return list<array{path:string,origin:string}>
     */
    public function listReadOnly(string $theme): array
    {
        $files = [];
        foreach ($this->walkAssets($this->packThemesDir . '/default') as $p) {
            $files[$p] = 'default';
        }
        if (is_file($this->packThemesDir . '/default/theme.json')) {
            $files['theme.json'] = 'default';
        }
        $themeRoot = $this->appThemeDir($theme);
        if ($themeRoot !== null) {
            foreach ($this->walkAssets($themeRoot) as $p) {
                $files[$p] = 'theme';
            }
            if (is_file($themeRoot . '/theme.json')) {
                $files['theme.json'] = 'theme';
            }
        }
        ksort($files);
        $out = [];
        foreach ($files as $path => $origin) {
            $out[] = ['path' => $path, 'origin' => $origin];
        }
        return $out;
    }

    /**
     * Read one read-only theme file (theme-root-relative path, already
     * grammar-validated by the caller): app theme first, pack default second
     * — the same ladder readFile() uses for templates.
     *
     * @return array{source:string,origin:string}|null
     */
    public function readReadOnlyFile(string $theme, string $path): ?array
    {
        $themeRoot = $this->appThemeDir($theme);
        if ($themeRoot !== null) {
            $themeFile = $themeRoot . '/' . $path;
            if (is_file($themeFile)) {
                return ['source' => (string) file_get_contents($themeFile), 'origin' => 'theme'];
            }
        }
        $default = $this->packThemesDir . '/default/' . $path;
        if (is_file($default)) {
            return ['source' => (string) file_get_contents($default), 'origin' => 'default'];
        }
        return null;
    }

    /** @return list<string> theme-root-relative assets/… paths (.css/.js) under $themeRoot */
    private function walkAssets(string $themeRoot): array
    {
        $dir = $themeRoot . '/assets';
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            $name = $file->getFilename();
            if ($file->isFile() && (str_ends_with($name, '.css') || str_ends_with($name, '.js'))) {
                $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($dir))), '/');
                $out[] = 'assets/' . $rel;
            }
        }
        sort($out);
        return $out;
    }

    /** @return list<string> theme-relative *.twig paths under $dir */
    private function walk(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.twig')) {
                $out[] = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($dir))), '/');
            }
        }
        sort($out);
        return $out;
    }
}
