<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/** The files of the theme in effect, as one look at them found it. Keep it no longer than one answer. */
interface ThemeFolder
{
    public function name(): string;

    /** Its block and page files, read once. A bad file is in the problems. */
    public function parts(): ThemeParts;

    /** The file of a picture in its `assets/`, by the path a page names; null where there is none. */
    public function asset(string $path): ?string;

    /**
     * Where a browser fetches the picture of a page's card, by the page's name; null where it has none. The
     * address names the theme, because a picture carries no workspace and the admin may edit another one.
     */
    public function previewUrl(string $page): ?string;
}
