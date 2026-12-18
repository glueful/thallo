<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/**
 * Whether the theme in effect for the workspace that asks can draw a block: its own files, the Theme editor's
 * edits, the active packs' templates and the default theme's. Worked out on every ask, never stored.
 */
interface ThemeBlockOffer
{
    public function isDrawn(string $slug): bool;

    /**
     * @param list<string> $slugs
     * @return list<string> those of them that it draws; all of them where that cannot be told
     */
    public function drawnAmong(array $slugs): array;

    /** What the theme is called on the Appearance page; its name where it is not there any more. */
    public function themeLabel(string $theme): string;
}
