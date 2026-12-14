<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\Themes\UndrawnBlocks;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeResolver;

/** Asks for the templates as the site does: the theme's files, the Theme editor, the active packs, the default theme. */
final class ThemeUndrawnBlocks implements UndrawnBlocks
{
    public function __construct(
        private readonly ThemeUsage $usage,
        private readonly ThemeResolver $themes,
        private readonly BlockTemplates $templates,
    ) {
    }

    public function workspaces(): array
    {
        return array_map(static fn (array $workspace): array => [
            'uuid' => (string) $workspace['uuid'],
            'name' => (string) $workspace['name'],
            'active' => $workspace['active'],
        ], $this->usage->workspaces());
    }

    public function among(string $workspace, array $slugs): array
    {
        $theme = $this->usage->inEffect($this->usage->choiceOf($workspace));
        try {
            $dir = $theme === 'default' ? null : $this->themes->resolve($theme)?->dir;
        } catch (ThemeConfigError) {
            return []; // its record is broken, the site says so on every page, and what it has is not known
        }
        $slugs = array_values(array_diff($slugs, $this->templates->of($dir, [], $slugs)));
        $edits = $this->usage->blockEdits([$theme], $slugs, $workspace)[$workspace][$theme] ?? [];
        $slugs = array_values(array_diff($slugs, $this->templates->of($dir, $edits, $slugs, true)));
        sort($slugs, SORT_STRING);
        return $slugs;
    }
}
