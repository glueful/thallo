<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

use Glueful\Cache\CacheStore;
use Thallo\Contracts\Style\BlockTemplateLayering;
use Thallo\Contracts\Style\BlockTemplateTargetCheck;
use Thallo\Contracts\Style\ShippedTemplateCheck;
use Thallo\Contracts\Style\StyleTargets;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Render\ThemeLocator;

/**
 * The renderer's answer to {@see BlockTemplateTargetCheck}: finds the template the active theme
 * renders the block with — its DB override first, else the theme's own file — and runs the
 * style-target lint over it with the PROSPECTIVE targets.
 *
 * What a template offers custom values on is kept per source: the block-type list asks it of every
 * type on every load, and parsing each template costs milliseconds. The key is the template's
 * source, the targets it is judged against and the code that judges it, so a saved template, an
 * edited declaration or an upgrade is a new key, never a stale answer.
 */
final class BlockTemplateTargetChecker implements BlockTemplateTargetCheck, BlockTemplateLayering, ShippedTemplateCheck
{
    /**
     * @param (\Closure(): ThemeLocator)|null $locateNow the theme active when it is called — a
     *        conversion asks in each workspace's context in turn, so the request's locator (built
     *        once, for whichever workspace came first) never answers {@see isShippedTemplate()}
     */
    public function __construct(
        private readonly TemplateLinter $linter,
        private readonly ThemeLocator $theme,
        private readonly ?TemplateRepository $templates = null,
        /** @var CacheStore<mixed>|null */
        private readonly ?CacheStore $cache = null,
        private readonly ?\Closure $locateNow = null,
    ) {
    }

    public function isShippedTemplate(string $blockSlug): bool
    {
        $name = 'blocks/' . $blockSlug . '.twig';
        $shipped = dirname(__DIR__, 2) . '/themes/default/templates/' . $name;
        if (!is_file($shipped)) {
            return false;
        }
        $theme = $this->locateNow !== null ? ($this->locateNow)() : $this->theme;
        $paths = $theme->activePaths();
        if ($this->templates?->findCurrentSource($paths['name'], $name) !== null) {
            return false; // an override is unverified, whatever it says
        }
        $same = false;
        foreach ($paths['templates'] as $dir) {
            $file = $dir . '/' . $name;
            if (is_file($file)) {
                $same = (string) file_get_contents($file) === (string) file_get_contents($shipped);
                break;
            }
        }
        return $same && !$this->modifiersRestyled($blockSlug, $paths);
    }

    /**
     * Whether the active theme's own stylesheets, or the site's custom CSS, style the block's
     * `--modifier` classes: the shipped template then draws through CSS the shipped theme does
     * not, so what it draws is not the shipped look either.
     *
     * @param array{templates: list<string>, assets: string, name: string} $paths
     */
    private function modifiersRestyled(string $blockSlug, array $paths): bool
    {
        $needle = 'thallo-block-' . $blockSlug . '--';
        $custom = $this->templates?->findCurrentSource($paths['name'], 'custom.css');
        if ($custom !== null && str_contains((string) $custom['source'], $needle)) {
            return true;
        }
        $assets = $paths['assets'];
        if ($assets === dirname(__DIR__, 2) . '/themes/default/assets' || !is_dir($assets)) {
            return false;
        }
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($assets, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($files as $file) {
            if (
                $file->isFile() && strtolower($file->getExtension()) === 'css'
                && str_contains((string) file_get_contents($file->getPathname()), $needle)
            ) {
                return true;
            }
        }
        return false;
    }

    private const TTL = 86400;

    private static ?string $codeVersion = null;

    public function problems(string $blockSlug, StyleTargets $targets): array
    {
        $name = 'blocks/' . $blockSlug . '.twig';
        $source = $this->sourceOf($name);
        if ($source === null) {
            return [];
        }
        return array_map(
            static fn (array $violation): string => $violation['message'],
            $this->linter->lintTargets($source, $name, $targets),
        );
    }

    public function customTargets(string $blockSlug, StyleTargets $targets, array $childSlugs = []): array
    {
        $name = 'blocks/' . $blockSlug . '.twig';
        $source = $this->sourceOf($name);
        $own = $source === null
            ? ['supported' => [], 'unsupported' => []]
            : $this->remember(
                'own',
                $name,
                $source,
                serialize($targets),
                fn (): array => $this->linter->customValueTargets($source, $name, $targets),
            );
        // A part the children draw: each child template that renders it decides (spec §3.4.1).
        $drawn = [];
        foreach (array_unique($childSlugs) as $child) {
            $childName = 'blocks/' . $child . '.twig';
            $childSource = $this->sourceOf($childName);
            if ($childSource === null) {
                continue;
            }
            $verdicts = $this->remember(
                'parent',
                $childName,
                $childSource,
                '',
                fn (): array => $this->linter->parentCustomValueParts($childSource, $childName),
            );
            foreach ($verdicts as $verdict => $parts) {
                foreach ($parts as $part) {
                    $drawn[$part][] = $verdict;
                }
            }
        }
        $out = $own;
        foreach ($targets->parts() as $part) {
            if (
                !isset($drawn[$part]) || !$targets->drawnByChildren($part)
                || !TemplateLinter::holdsCustomPath($targets, $part)
            ) {
                continue;
            }
            $out[in_array('unsupported', $drawn[$part], true) ? 'unsupported' : 'supported'][] = $part;
        }
        return $out;
    }

    public function drawnOver(string $blockSlug): array
    {
        $name = 'blocks/' . $blockSlug . '.twig';
        $source = $this->sourceOf($name);
        if ($source === null) {
            return [];
        }
        /** @var array{over: array<string, list<list<string>>>} $kept */
        $kept = $this->remember(
            'over',
            $name,
            $source,
            '',
            fn (): array => ['over' => $this->linter->drawnOver($source, $name)],
            ['over'],
        );
        return $kept['over'];
    }

    /**
     * @template T of array
     * @param \Closure(): T $work
     * @param list<string> $keys the arrays a cached answer must hold to be taken
     * @return T
     */
    private function remember(
        string $kind,
        string $name,
        string $source,
        string $targets,
        \Closure $work,
        array $keys = ['supported', 'unsupported'],
    ): array {
        if ($this->cache === null) {
            return $work();
        }
        $key = 'thallo:template-custom:' . $kind . ':'
            . hash('sha256', self::codeVersion() . "\0" . $name . "\0" . $targets . "\0" . $source);
        try {
            $hit = $this->cache->get($key);
        } catch (\Throwable) {
            return $work();
        }
        if (is_array($hit) && array_filter($keys, static fn (string $k): bool => !is_array($hit[$k] ?? null)) === []) {
            /** @var T $hit */
            return $hit;
        }
        $verdict = $work();
        try {
            $this->cache->set($key, $verdict, self::TTL);
        } catch (\Throwable) {
            // The answer stands without the cache; the next load works it out again.
        }
        return $verdict;
    }

    /** The judging code's version: the files whose rules decide a verdict, so an upgrade re-judges. */
    private static function codeVersion(): string
    {
        if (self::$codeVersion !== null) {
            return self::$codeVersion;
        }
        $stamp = (string) StyleSchema::VERSION;
        foreach ([TemplateLinter::class, StyleCalls::class, StyleTargets::class, StyleSchema::class] as $class) {
            $file = (string) (new \ReflectionClass($class))->getFileName();
            $stamp .= '|' . $file . (is_file($file) ? ':' . filemtime($file) . ':' . filesize($file) : '');
        }
        return self::$codeVersion = hash('sha256', $stamp);
    }

    private function sourceOf(string $name): ?string
    {
        $paths = $this->theme->activePaths();
        $row = $this->templates?->findCurrentSource($paths['name'], $name);
        if ($row !== null) {
            return (string) $row['source'];
        }
        foreach ($paths['templates'] as $dir) {
            $file = $dir . '/' . $name;
            if (is_file($file)) {
                return (string) file_get_contents($file);
            }
        }
        return null;
    }
}
