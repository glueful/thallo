<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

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
     * @param ?string $themeDir the folder that holds theme.json; null = the default theme itself
     * @param array<string,string> $overrides path => source
     * @return list<string> their slugs, sorted
     */
    public function of(?string $themeDir, array $overrides): array
    {
        $files = new TemplateLayers(
            $themeDir === null ? null : $themeDir . '/templates',
            $this->contributedTemplateDirs,
            $this->defaultThemeDir . '/templates',
        );
        $slugs = [];
        foreach ($files->namesIn('blocks') as $name) {
            // A disk may take a name in any case.
            $slug = self::slug(strtolower($name));
            if ($slug !== null && $files->exists("blocks/{$slug}.twig")) {
                $slugs[$slug] = true;
            }
        }
        $edited = $files->withOverrides($this->areRendered ? $overrides : []);
        foreach ($overrides as $path => $source) {
            $slug = self::slug((string) $path);
            // Only where there is no file: with one, the block has a template whatever becomes of the edit.
            if (
                $slug !== null && !isset($slugs[$slug]) && $edited->exists($path)
                && ($this->linter)()->isDrawn($source, $path)
            ) {
                $slugs[$slug] = true;
            }
        }
        ksort($slugs, SORT_STRING);
        return array_keys($slugs);
    }

    /** As blocks() takes them; a name starting with `_` is a part that others include. */
    private static function slug(string $template): ?string
    {
        return preg_match('~\Ablocks/([a-z][a-z0-9_-]*)\.twig\z~', $template, $m) === 1 ? $m[1] : null;
    }
}
