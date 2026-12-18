<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/**
 * The theme in effect for the workspace that asks, as its files have it. Worked out on every ask, never
 * stored: a theme change in another request shows at once.
 */
interface ThemeInEffect
{
    /** Its name; null for the default theme and for one whose record cannot be read. */
    public function name(): ?string;

    /** Its block and page files; null where {@see name()} is null. A bad file is in the problems. */
    public function parts(): ?ThemeParts;

    /** The file of a picture in its `assets/`, by the path a page names; null where there is none. */
    public function asset(string $path): ?string;

    /** Where a browser of this workspace fetches that picture; null where there is none. */
    public function assetUrl(string $path): ?string;
}
