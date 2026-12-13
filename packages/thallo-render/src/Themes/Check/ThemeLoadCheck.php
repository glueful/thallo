<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Glueful\Cache\CacheStore;
use Thallo\Contracts\Style\FontStacks;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Contracts\Style\Vocabulary;
use Thallo\Render\Style\StyleCompiler;
use Thallo\Render\Style\ThemeCssLint;
use Thallo\Render\Style\ThemeCssMentions;
use Thallo\Render\Style\ThemeStylesheetArtifact;
use Thallo\Render\Style\ThemeVocabulary;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeSettingsBlock;

/**
 * What would stop the site loading a theme, from its folder alone: its theme.json, its stylesheets
 * and the style settings compiled from it. A pack's stylesheets are not the theme's fault and are
 * left out.
 *
 * The site always needs the first. It needs the other two only when it builds the theme's styles:
 * on every page with the page cache on, whose key they are part of, and otherwise only where a
 * template asks for them. A stylesheet that is there and cannot be read stops nothing: the site
 * leaves it out until it can.
 *
 * The answer is remembered by what the files say, because the live theme is asked about on every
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

    /**
     * @param bool $styles false = leave out what is wrong in the stylesheets and the compiled styles
     * @param ?string $name what the messages call the theme; null = as its folder and theme.json do
     * @return list<ThemeProblem> every one refuses the theme; files are relative to its folder. What
     *         is wrong in the styles comes last.
     */
    public function problems(string $dir, bool $styles = true, ?string $name = null): array
    {
        $dir = rtrim($dir, '/');
        $isThere = is_dir($dir . '/templates') || ThemeResolver::hasNoTemplates($dir);
        $templates = $isThere ? [] : [new ThemeProblem('templates', 1, 'is missing.')];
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
        return [...$templates, ...$this->remembered($dir, $source, $json, $styles, $name)];
    }

    /** @return list<string> the stylesheets theme.json lists, inside the theme; none when it cannot be read */
    public static function stylesheetsOf(string $dir): array
    {
        $file = $dir . '/theme.json';
        $json = is_file($file) && is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        return is_array($json) ? self::stylesheets($json) : [];
    }

    /** @return list<ThemeProblem> the listed stylesheets that are there and cannot be read; none refuses it */
    public static function unreadable(string $dir): array
    {
        $unread = [];
        foreach (self::stylesheetsOf($dir) as $sheet) {
            if (is_file($dir . '/' . $sheet) && !is_readable($dir . '/' . $sheet)) {
                $unread[] = new ThemeProblem($sheet, 1, 'cannot be read.');
            }
        }
        return $unread;
    }

    /**
     * @param array<string,mixed> $json
     * @return list<ThemeProblem>
     */
    private function remembered(string $dir, string $source, array $json, bool $styles, ?string $name): array
    {
        if ($this->cache === null) {
            return self::examine($dir, $json, $styles, $name);
        }
        $stamp = [
            self::codeVersion(), $styles ? 'styles' : 'manifest', $dir, hash('sha256', $source),
            $name === null ? 'unnamed' : 'named ' . hash('sha256', $name),
        ];
        foreach (self::stylesheets($json) as $sheet) {
            // Their contents, not their times: two edits can share a second, and a deploy can set
            // every time alike.
            $path = $dir . '/' . $sheet;
            $readable = is_file($path) && is_readable($path);
            $stamp[] = match (true) {
                $readable => ($styles ? (string) hash_file('xxh128', $path) : 'there'),
                is_file($path) => 'unreadable',
                default => 'missing',
            };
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
            return self::examine($dir, $json, $styles, $name);
        }
        $problems = self::examine($dir, $json, $styles, $name);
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
    private static function examine(string $dir, array $json, bool $styles, ?string $name): array
    {
        $problems = [];
        if (!is_string($json['name'] ?? null) || $json['name'] === '') {
            $problems[] = self::manifest('`name` must be a non-empty string.');
        }
        try {
            ThemeSettingsBlock::validate($json['settings'] ?? [], $name ?? basename($dir));
        } catch (ThemeConfigError $e) {
            $problems[] = self::manifest($e->getMessage());
        }
        $vocabulary = null;
        try {
            $vocabulary = ThemeVocabulary::fromThemeJson($name === null ? $json : ['name' => $name] + $json, $dir);
        } catch (\Throwable $e) {
            // Whatever stops this here stops it on the site.
            $problems[] = self::manifest($e->getMessage());
        }
        return $styles ? [...$problems, ...self::styleProblems($dir, $json, $vocabulary)] : $problems;
    }

    /**
     * @param array<string,mixed> $json
     * @param ThemeVocabulary|null $vocabulary null when theme.json has no usable one
     * @return list<ThemeProblem>
     */
    private static function styleProblems(string $dir, array $json, ?ThemeVocabulary $vocabulary): array
    {
        $problems = [];
        $read = [];
        // Not kept, but read again where it is asked: together they can be large.
        $startsAfresh = ThemeCssMentions::noneRunsOn(
            $read,
            static fn (string $path): string => (string) file_get_contents($path),
        );
        foreach (self::stylesheets($json) as $sheet) {
            $path = $dir . '/' . $sheet;
            if (!is_file($path)) {
                continue;
            }
            $css = is_readable($path) ? file_get_contents($path) : false;
            if ($css === false) {
                continue; // see unreadable()
            }
            foreach (ThemeCssLint::problems($css, $startsAfresh) as $found) {
                $problems[] = new ThemeProblem($sheet, $found['line'], $found['message']);
            }
            $read[] = $path;
        }
        unset($css); // the build below reads them again
        if ($vocabulary === null) {
            return $problems;
        }
        try {
            StyleCompiler::compile($vocabulary);
            if ($problems === []) {
                ThemeStylesheetArtifact::build(array_map(
                    static fn (string $sheet): string => $dir . '/' . $sheet,
                    $vocabulary->stylesheets(),
                ));
            }
        } catch (\Throwable $e) {
            $problems[] = self::manifest($e->getMessage());
        }
        return $problems;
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
            StyleSchema::class, FontStacks::class, ThemeCssLint::class, ThemeCssMentions::class,
            CssReader::class, CssTokens::class,
            ThemeStylesheetArtifact::class, StyleCompiler::class,
        ];
        foreach ($rules as $class) {
            $file = (string) (new \ReflectionClass($class))->getFileName();
            $stamp .= '|' . $file . (is_file($file) ? ':' . filemtime($file) . ':' . filesize($file) : '');
        }
        return self::$codeVersion = hash('sha256', $stamp);
    }
}
