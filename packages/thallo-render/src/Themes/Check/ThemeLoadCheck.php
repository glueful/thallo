<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Glueful\Cache\CacheStore;
use Thallo\Contracts\Style\Vocabulary;
use Thallo\Render\Style\StyleCompiler;
use Thallo\Render\Style\ThemeCssLint;
use Thallo\Render\Style\ThemeStylesheetArtifact;
use Thallo\Render\Style\ThemeVocabulary;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\ThemeSettingsBlock;

/**
 * What would stop the site loading a theme, from its folder alone: its theme.json, its stylesheets
 * and the style settings compiled from it. A pack's stylesheets are not the theme's fault and are
 * left out.
 *
 * The answer is remembered until a file changes, because the live theme is asked about on every
 * request. A cache that fails only costs the memory.
 */
final class ThemeLoadCheck
{
    private const TTL = 86400;

    private static ?string $codeVersion = null;

    /** @param CacheStore<mixed>|null $cache null = worked out each time */
    public function __construct(private readonly ?CacheStore $cache = null)
    {
    }

    /** @return list<ThemeProblem> every one refuses the theme; files are relative to its folder */
    public function problems(string $dir): array
    {
        $dir = rtrim($dir, '/');
        $templates = is_dir($dir . '/templates') ? [] : [new ThemeProblem('templates', 1, 'is missing.')];
        $file = $dir . '/theme.json';
        if (!is_file($file)) {
            return [...$templates, self::manifest('is missing.')];
        }
        if (!is_readable($file)) {
            return [...$templates, self::manifest('cannot be read.')];
        }
        $source = (string) file_get_contents($file);
        $json = json_decode($source, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [...$templates, self::manifest('is not valid JSON: ' . json_last_error_msg() . '.')];
        }
        if (!is_array($json) || ($json !== [] && array_is_list($json))) {
            return [...$templates, self::manifest('must be a JSON object.')];
        }
        return [...$templates, ...$this->remembered($dir, $json)];
    }

    /**
     * @param array<string,mixed> $json
     * @return list<ThemeProblem>
     */
    private function remembered(string $dir, array $json): array
    {
        if ($this->cache === null) {
            return self::examine($dir, $json);
        }
        $stamp = [self::codeVersion(), $dir];
        foreach (['theme.json', ...self::stylesheets($json)] as $file) {
            $path = $dir . '/' . $file;
            clearstatcache(true, $path);
            $stamp[] = $file . ':' . (is_file($path) && is_readable($path)
                ? filemtime($path) . ':' . filesize($path)
                : 'none');
        }
        $key = 'theme:loads:' . hash('sha256', implode("\0", $stamp));
        try {
            $hit = $this->cache->get($key);
            if (is_array($hit)) {
                return array_values(array_map(
                    static fn (array $p): ThemeProblem => new ThemeProblem($p['file'], $p['line'], $p['message']),
                    $hit,
                ));
            }
        } catch (\Throwable) {
            return self::examine($dir, $json);
        }
        $problems = self::examine($dir, $json);
        try {
            $this->cache->set($key, array_map(
                static fn (ThemeProblem $p): array => $p->toArray(),
                $problems,
            ), self::TTL);
        } catch (\Throwable) {
            // The answer stands without the cache; the next request works it out again.
        }
        return $problems;
    }

    /**
     * The settings block and the vocabulary each report the first thing wrong in them; the
     * stylesheets report everything.
     *
     * @param array<string,mixed> $json
     * @return list<ThemeProblem>
     */
    private static function examine(string $dir, array $json): array
    {
        $problems = [];
        if (!is_string($json['name'] ?? null) || $json['name'] === '') {
            $problems[] = self::manifest('`name` must be a non-empty string.');
        }
        try {
            ThemeSettingsBlock::validate($json['settings'] ?? [], basename($dir));
        } catch (ThemeConfigError $e) {
            $problems[] = self::manifest($e->getMessage());
        }
        $styles = [];
        $sheets = array_filter(
            self::stylesheets($json),
            static fn (string $sheet): bool => is_file($dir . '/' . $sheet),
        );
        foreach ($sheets as $sheet) {
            if (!is_readable($dir . '/' . $sheet)) {
                $styles[] = new ThemeProblem($sheet, 1, 'cannot be read.');
                continue;
            }
            foreach (ThemeCssLint::problems((string) file_get_contents($dir . '/' . $sheet)) as $found) {
                $styles[] = new ThemeProblem($sheet, $found['line'], $found['message']);
            }
        }
        try {
            $vocabulary = ThemeVocabulary::fromThemeJson($json, $dir);
            StyleCompiler::compile($vocabulary);
            if ($styles === []) {
                ThemeStylesheetArtifact::build(array_map(
                    static fn (string $sheet): string => $dir . '/' . $sheet,
                    $vocabulary->stylesheets(),
                ));
            }
        } catch (\Throwable $e) {
            // Whatever stops one of these here stops it on the site.
            $problems[] = self::manifest($e->getMessage());
        }
        return [...$problems, ...$styles];
    }

    /**
     * The listed stylesheets that are paths inside the theme, whether or not they are there.
     *
     * @param array<string,mixed> $json
     * @return list<string>
     */
    private static function stylesheets(array $json): array
    {
        $listed = is_array($json['stylesheets'] ?? null) ? $json['stylesheets'] : [];
        return array_values(array_unique(array_filter(
            $listed,
            static fn (mixed $sheet): bool => is_string($sheet) && $sheet !== ''
                && !str_contains($sheet, '..') && !str_starts_with($sheet, '/') && !str_contains($sheet, "\0"),
        )));
    }

    private static function manifest(string $message): ThemeProblem
    {
        return new ThemeProblem('theme.json', 1, $message);
    }

    /** The files whose rules decide the answer, so an upgrade asks again. */
    private static function codeVersion(): string
    {
        if (self::$codeVersion !== null) {
            return self::$codeVersion;
        }
        $stamp = '';
        $rules = [
            self::class, ThemeSettingsBlock::class, ThemeVocabulary::class, Vocabulary::class,
            ThemeCssLint::class, ThemeStylesheetArtifact::class, StyleCompiler::class,
        ];
        foreach ($rules as $class) {
            $file = (string) (new \ReflectionClass($class))->getFileName();
            $stamp .= '|' . $file . (is_file($file) ? ':' . filemtime($file) . ':' . filesize($file) : '');
        }
        return self::$codeVersion = hash('sha256', $stamp);
    }
}
