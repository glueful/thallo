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
     * Asked by name, as the site asks: a folder may be open to that and not to a list of what is in it.
     *
     * @param ?string $themeDir the folder that holds theme.json; null = the default theme itself
     * @param array<string,string> $overrides path => source
     * @param list<string> $slugs the block types it is about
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
            // blocks() draws no other; one starting with `_` is a part that others include.
            if (preg_match('/\A[a-z][a-z0-9_-]*\z/', $slug) !== 1) {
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
