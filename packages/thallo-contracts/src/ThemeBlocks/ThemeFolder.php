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

    /** Where a browser of this workspace fetches that picture; null where there is none. */
    public function assetUrl(string $path): ?string;
}
