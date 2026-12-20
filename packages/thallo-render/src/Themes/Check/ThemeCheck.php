<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Glueful\Cache\CacheStore;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\ThemePartsStatus;
use Thallo\Render\Templates\TemplateLimits;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplatePolicy;

/**
 * Everything wrong with a theme folder, found with the code the site runs: what would stop it
 * loading, what the template rules refuse, and templates that need each other in a way that cannot
 * work. Also what in it runs in a visitor's browser.
 *
 * Nothing the theme validator is built from may need this one (RenderServiceProvider).
 */
final class ThemeCheck implements ThemePartsStatus
{
    private const UNCHECKED = 'Could not check the blocks and starter pages.';
    private const TEMPLATES = 'templates/';
    private const FONTS = ['woff2', 'woff', 'ttf', 'otf'];

    /**
     * @param list<string> $contributedTemplateDirs the active packs' templates folders, in order
     * @param string $defaultThemeDir the shipped default theme's folder
     * @param bool $pageCache whether the site's page cache is on, and with it needs the theme's styles
     * @param array<string,string> $switchedOff templates folder => the installed pack that is off
     */
    public function __construct(
        private readonly ThemeLoadCheck $load,
        private readonly TemplateLinter $linter,
        private readonly TemplateGraph $graph,
        private readonly array $contributedTemplateDirs,
        private readonly string $defaultThemeDir,
        private readonly bool $pageCache = true,
        private readonly array $switchedOff = [],
        public readonly ?ThemePartsCheck $parts = null,
        private readonly ?CacheStore $cache = null,
        private readonly float $warningSeconds = 2.0,
    ) {
    }

    /**
     * @param string $dir the theme's folder, the one that holds theme.json
     * @param ?string $name what the messages call the theme; null = as its folder and theme.json do
     * @param ?CheckTime $time past it, that it takes too long is the one problem; null = no limit
     */
    public function check(string $dir, ?string $name = null, ?CheckTime $time = null): ThemeCheckResult
    {
        try {
            return $this->whole(rtrim($dir, '/'), $name, $time);
        } catch (CheckTookTooLong) {
            return ThemeCheckResult::tookTooLong();
        }
    }

    /**
     * Only what keeps the site from using a theme that is there, and so from copying it: those of a whole
     * check's `stops` and `unread`. It has no limit, as whatever asks whether a theme can be used has none.
     *
     * @return array{stops: list<ThemeProblem>, unread: list<ThemeProblem>}
     */
    public function stops(string $dir, ?string $name = null): array
    {
        return [
            'stops' => $this->load->problems($dir, $this->pageCache, $name),
            'unread' => ThemeLoadCheck::unreadable($dir),
        ];
    }

    public function partsWarning(string $dir, string $name, ?string $revision = null): ?string
    {
        if ($this->parts === null || (!file_exists($dir . '/blocks') && !file_exists($dir . '/pages'))) {
            return null;
        }
        $time = new CheckTime($this->warningSeconds);
        try {
            $key = $this->cache === null ? null : $this->warningKey($dir, $name, $revision, $time);
            if ($key !== null) {
                try {
                    $hit = $this->cache->get($key);
                    if (in_array($hit, ['ok', self::UNCHECKED, ThemeCheckResult::LEFT_OUT], true)) {
                        return $hit === 'ok' ? null : $hit;
                    }
                } catch (\Throwable) {
                    $key = null; // No cache. The same time limit still applies.
                }
            }
            $time->look();
            $result = $this->check($dir, $name, $time);
            $warning = match (true) {
                $result->tookTooLong => self::UNCHECKED,
                $result->partsOmitted => ThemeCheckResult::LEFT_OUT,
                default => null,
            };
        } catch (\Throwable) {
            return self::UNCHECKED;
        }
        if ($key !== null) {
            try {
                // Give an incomplete check another chance soon, without stalling every visit.
                $this->cache->set($key, $warning ?? 'ok', $result->tookTooLong ? 60 : 86400);
            } catch (\Throwable) {
                // The answer is still useful on this request.
            }
        }
        return $warning;
    }

    /** Only installed revisions are immutable. Copied themes can be edited between visits. */
    private function warningKey(string $dir, string $name, ?string $revision, CheckTime $time): string
    {
        $stamp = [$dir, $name, $revision, $this->parts->cacheInputs()];
        if ($revision === null) {
            clearstatcache();
            $stamp[] = $this->parts->digest($dir, $time);
            foreach (['templates', 'assets'] as $folder) {
                [$files, $closed] = self::files($dir, $folder, $time);
                $stamp[] = $closed;
                foreach ($files as $file) {
                    $time->look();
                    $path = $dir . '/' . $file;
                    $size = @filesize($path);
                    $stamp[$file] = $folder === 'templates' && $size <= TemplateLimits::MAX_BYTES
                        ? @hash_file('xxh128', $path)
                        : [$size, @filemtime($path), is_readable($path)];
                }
            }
        }
        return 'theme:parts:v1:' . hash('sha256', serialize($stamp));
    }

    /** @throws CheckTookTooLong */
    private function whole(string $dir, ?string $name, ?CheckTime $time): ThemeCheckResult
    {
        if ($time !== null && self::sizeOfStylesheets($dir) > CheckTime::MOST_STYLES) {
            throw new CheckTookTooLong();
        }
        [$assets, $closedAssets] = self::files($dir, 'assets', $time);
        [$inTemplates, , $links] = self::files($dir, 'templates', $time);
        $files = [...$assets, ...$inTemplates];
        $diskOnly = [];
        $templates = [];
        foreach ($files as $file) {
            if (str_starts_with($file, self::TEMPLATES) && str_ends_with($file, '.twig')) {
                $templates[] = $file;
            }
        }
        // By place and message: the linter and the graph both report a target that is not constant.
        [$parts, $found, $pageScripts, $needs] = $this->parts?->inspect($dir, $templates, $time, $name)
            ?? [null, [], [], []];
        $omit = array_filter($found, static fn (ThemeProblem $p): bool => $p->refuses) !== [];
        $definitions = [];
        foreach ($parts->blocks ?? [] as $slug => $block) {
            $definitions["templates/blocks/{$slug}.twig"] = $block;
        }
        $bytes = array_sum(array_map(static fn (string $file): int => (int) filesize($dir . '/' . $file), $templates));
        $tooMuch = TemplateLimits::ofTheme($bytes);
        if ($tooMuch !== null) {
            // Reading them all could take all of the server's memory, so none is read.
            $found[] = new ThemeProblem(rtrim(self::TEMPLATES, '/'), 1, $tooMuch);
        }
        foreach ($templates as $file) {
            $time?->look();
            $template = substr($file, strlen(self::TEMPLATES));
            if (isset(TemplatePolicy::DISK_ONLY_TEMPLATES[$template])) {
                $diskOnly[] = $file;
                continue;
            }
            if ($tooMuch !== null) {
                continue;
            }
            $path = $dir . '/' . $file;
            $violations = is_readable($path)
                ? $this->violations((string) file_get_contents($path), $template, $definitions[$file] ?? null)
                : [['line' => 1, 'message' => 'cannot be read.']];
            foreach ($violations as ['line' => $line, 'message' => $message]) {
                $found["{$file}:{$line}:{$message}"] = new ThemeProblem($file, $line, $message);
            }
        }
        foreach ($tooMuch === null ? $this->dependencies($dir, $time) : [] as $problem) {
            $found["{$problem->file}:{$problem->line}:{$problem->message}"] ??= $problem;
        }
        foreach ($found as $problem) {
            if ($problem->refuses && isset($definitions[$problem->file])) {
                $omit = true;
            }
        }
        $omit = $omit || ($tooMuch !== null && $definitions !== []);
        $labels = ['blocks' => [], 'pages' => []];
        if ($omit) {
            $found[] = new ThemeProblem('theme', 1, ThemeCheckResult::LEFT_OUT, false);
        } else {
            foreach ($definitions as $block) {
                $labels['blocks'][] = ['slug' => $block->slug, 'label' => $block->label];
            }
            foreach ($parts->pages ?? [] as $page) {
                $labels['pages'][] = [
                    'name' => $page->name,
                    'label' => $page->label,
                    'needs' => $this->parts?->named($page->needs) ?? [],
                ];
            }
        }
        $found = [...array_values($found), ...$links];
        usort($found, static fn (ThemeProblem $a, ThemeProblem $b): int
            => [$a->file, $a->line] <=> [$b->file, $b->line]);

        $extensions = array_count_values(array_map(self::extension(...), $files));
        $time?->look();
        $load = $this->load->problems($dir, name: $name);
        // The same list without its last part, the styles.
        $always = $this->pageCache ? count($load) : count($this->load->problems($dir, false, $name));
        $unread = ThemeLoadCheck::unreadable($dir);
        $scripts = ThemeScripts::in($dir, $files, $closedAssets, $time);
        $time?->look();
        return new ThemeCheckResult(
            [
                ...$load,
                ...$unread,
                ...array_values(array_filter($found, static fn (ThemeProblem $p): bool => $p->refuses)),
            ],
            array_values(array_filter($found, static fn (ThemeProblem $p): bool => !$p->refuses)),
            [...$scripts, ...$pageScripts],
            $diskOnly,
            [
                'templates' => count($templates),
                'stylesheets' => $extensions['css'] ?? 0,
                'fonts' => array_sum(array_intersect_key($extensions, array_flip(self::FONTS))),
            ],
            array_slice($load, 0, $always),
            array_slice($load, $always),
            self::styleWarnings($dir),
            $unread,
            parts: $labels,
            partsOmitted: $omit,
            pageNeeds: $needs,
        );
    }

    private static function sizeOfStylesheets(string $dir): int
    {
        return array_sum(array_map(
            static fn (string $sheet): int => (int) @filesize($dir . '/' . $sheet),
            ThemeLoadCheck::stylesheetsOf($dir),
        ));
    }

    /** @return list<array{line:int,message:string}> */
    private function violations(string $source, string $name, ?BlockDefinition $as): array
    {
        return TemplateLimits::problems($source) ?: $this->linter->lint($source, $name, $as);
    }

    /** @return list<ThemeProblem> in the stylesheets the site delivers as the theme's own */
    private static function styleWarnings(string $dir): array
    {
        $warnings = [];
        foreach (ThemeLoadCheck::stylesheetsOf($dir) as $sheet) {
            $file = $dir . '/' . $sheet;
            if (!is_file($file) || !is_readable($file)) {
                continue; // a problem already
            }
            $css = (string) file_get_contents($file);
            $inSheet = [...ManagedCssWarnings::in($css), ...StylesheetLinks::misplaced($dir, $sheet, $css)];
            usort($inSheet, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);
            foreach ($inSheet as $found) {
                $warnings[] = new ThemeProblem($sheet, $found['line'], $found['message'], false);
            }
        }
        return $warnings;
    }

    /** @return list<ThemeProblem> over the theme, the packs and the default theme, as the site looks */
    private function dependencies(string $dir, ?CheckTime $time): array
    {
        $isDefault = realpath($dir) === realpath($this->defaultThemeDir);
        $layers = new TemplateLayers(
            $isDefault ? null : $dir . '/templates',
            $this->contributedTemplateDirs,
            $this->defaultThemeDir . '/templates',
            switchedOff: $this->switchedOff,
        );
        $problems = [];
        foreach ($this->graph->problems($layers, $time) as $problem) {
            // The walk reads the files under the theme too, and the theme can break one of them.
            $whose = match ($layers->get($problem->file)['layer'] ?? null) {
                'package' => " (a pack's file)",
                'default' => $isDefault ? '' : " (the default theme's file)",
                default => '',
            };
            $problems[] = new ThemeProblem(
                $problem->file === '.' ? 'templates' : self::TEMPLATES . $problem->file,
                $problem->line,
                $problem->message . $whose,
                $problem->refuses,
            );
        }
        return $problems;
    }

    /**
     * What is below one of the theme's folders, each as `{folder}/…`, sorted: its files, the folders
     * that cannot be opened, and a notice for each link, because an upload refuses them.
     *
     * @return array{list<string>, list<string>, list<ThemeProblem>}
     */
    private static function files(string $dir, string $folder, ?CheckTime $time = null): array
    {
        $root = $dir . '/' . $folder;
        if (!is_dir($root)) {
            return [[], [], []];
        }
        if (!is_readable($root)) {
            return [[], [$folder], []];
        }
        $files = [];
        $closed = is_executable($root) ? [] : [$folder];
        $links = [];
        $entries = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
            \RecursiveIteratorIterator::CATCH_GET_CHILD,
        );
        foreach ($entries as $entry) {
            $time?->look();
            $path = str_replace('\\', '/', substr($entry->getPathname(), strlen($dir) + 1));
            if ($entry->isFile()) {
                $files[] = $path;
            } elseif ($entry->isDir() && !($entry->isReadable() && $entry->isExecutable())) {
                $closed[] = $path;
            }
            if ($entry->isLink()) {
                $links[] = new ThemeProblem($path, 1, match (true) {
                    $entry->isFile() => 'is a link. It works here, and an upload refuses links.',
                    $entry->isDir() => 'is a link to a folder. It works here, its templates are not checked, '
                        . 'and an upload refuses links.',
                    default => 'is a link to nothing, so the site passes it over.',
                }, false);
            }
        }
        sort($files, SORT_STRING);
        sort($closed, SORT_STRING);
        return [$files, $closed, $links];
    }

    private static function extension(string $file): string
    {
        return strtolower(pathinfo($file, PATHINFO_EXTENSION));
    }
}
