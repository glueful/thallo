<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Render\Templates\TemplateLimits;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Themes\Check\TemplateLayers;

/**
 * Which blocks a theme draws, with the active packs and the default theme below it: those that
 * {@see \Thallo\Render\RenderContextExtension::blocks()} would find a template for. Whether the template
 * works is {@see \Thallo\Render\Themes\Check\ThemeCheck}'s business.
 */
final class BlockTemplates
{
    private ?TemplateLinter $lint = null;

    /**
     * @param list<string> $contributedTemplateDirs the active packs' templates folders, in order
     * @param string $defaultThemeDir the shipped default theme's folder
     * @param \Closure(): TemplateLinter $linter says which edits the site draws; built only where that matters
     * @param bool $areRendered whether the site renders edits at all (RENDER_DB_TEMPLATES)
     */
    public function __construct(
        private readonly array $contributedTemplateDirs,
        private readonly string $defaultThemeDir,
        private readonly \Closure $linter,
        private readonly bool $areRendered = true,
    ) {
    }

    /**
     * The blocks a theme's own folder has templates for, whether or not there is a block type of that name. What is
     * below every theme is not among them.
     *
     * @param ?string $themeDir as for {@see of()}
     * @return list<string> none for a folder that cannot be listed
     */
    public function named(?string $themeDir): array
    {
        $dir = "{$themeDir}/templates/blocks";
        $files = $themeDir !== null && is_dir($dir) && is_readable($dir) ? scandir($dir) : false;
        return $files === false ? [] : self::blocksOf(array_values(array_filter(
            $files,
            static fn (string $file): bool => is_file("{$dir}/{$file}"),
        )));
    }

    /**
     * @param list<string> $files names in the folder `blocks`
     * @return list<string> the blocks that blocks() would draw with them
     */
    public static function blocksOf(array $files): array
    {
        return array_values(array_filter(
            array_map(static fn (string $file): string => basename($file, '.twig'), preg_grep('/\.twig\z/', $files)),
            self::isDrawnByName(...),
        ));
    }

    /** blocks() draws no other; one starting with `_` is a part that others include. */
    private static function isDrawnByName(string $slug): bool
    {
        return preg_match('/\A[a-z][a-z0-9_-]*\z/', $slug) === 1;
    }

    /**
     * Those of the blocks that the theme itself has a template for, as the site would draw it and its zip can
     * hold it: see {@see ownTemplate()}. What the packs and the default theme have is not counted: it does not go
     * with the theme.
     *
     * @param array<string,string> $overrides path => source, the edits of the workspace
     * @param list<string> $slugs
     * @return list<string> sorted
     */
    public function ownOf(string $themeDir, array $overrides, array $slugs): array
    {
        $drawn = array_values(array_filter(
            $slugs,
            fn (string $slug): bool => $this->ownTemplate($themeDir, $overrides, $slug) !== null,
        ));
        sort($drawn, SORT_STRING);
        return $drawn;
    }

    /**
     * The template `blocks/{slug}.twig` the site draws for the theme, as it goes into the theme's zip: an edit the
     * site draws, which passes the limits and the policy, else the theme's own file. A refused edit is not drawn:
     * the site falls through to the file, and so does this. A file reached through a link is not the theme's own,
     * because a zip holds no link.
     *
     * @param array<string,string> $overrides path => source, the edits of the workspace
     * @return ?array{source: string, isEdit: bool} null where the theme has none of its own
     */
    public function ownTemplate(string $themeDir, array $overrides, string $slug): ?array
    {
        if (!self::isDrawnByName($slug)) {
            return null;
        }
        $path = "blocks/{$slug}.twig";
        if ($this->areRendered && isset($overrides[$path])) {
            $source = $overrides[$path];
            if (
                TemplateLimits::problems($source) === []
                && ($this->lint ??= ($this->linter)())->lintPolicy($source, $path) === []
            ) {
                return ['source' => $source, 'isEdit' => true];
            }
        }
        $root = realpath($themeDir);
        $file = "{$themeDir}/templates/{$path}";
        $source = $root !== false && !is_link($file) && realpath($file) === "{$root}/templates/{$path}"
            && is_file($file) ? @file_get_contents($file) : false;
        return is_string($source) ? ['source' => $source, 'isEdit' => false] : null;
    }

    /**
     * Asked by name, as the site asks: a folder may be open to that and not to a list of what is in it.
     *
     * @param ?string $themeDir the folder that holds theme.json; null = the default theme itself
     * @param array<string,string> $overrides path => source
     * @param list<string> $slugs the blocks it is about
     * @param bool $ifInDoubt what counts for an edit over a size limit, with no file of its name: the site may
     *        draw it or refuse it, and reading it here to find out could end PHP
     * @return list<string> those of them that have a template, sorted
     */
    public function of(?string $themeDir, array $overrides, array $slugs, bool $ifInDoubt = false): array
    {
        $files = new TemplateLayers(
            $themeDir === null ? null : $themeDir . '/templates',
            $this->contributedTemplateDirs,
            $this->defaultThemeDir . '/templates',
        );
        $edited = $files->withOverrides($this->areRendered ? $overrides : []);
        $linter = null;
        $drawn = [];
        foreach ($slugs as $slug) {
            if (!self::isDrawnByName($slug)) {
                continue;
            }
            $path = "blocks/{$slug}.twig";
            $isDrawn = $files->exists($path);
            // Only where there is no file: with one, the block has a template whatever becomes of the edit.
            if (!$isDrawn && $edited->exists($path)) {
                $source = $overrides[$path];
                $isDrawn = TemplateLimits::problems($source) !== []
                    ? $ifInDoubt
                    : ($linter ??= ($this->linter)())->lintPolicy($source, $path) === [];
            }
            if ($isDrawn) {
                $drawn[] = $slug;
            }
        }
        sort($drawn, SORT_STRING);
        return $drawn;
    }
}
