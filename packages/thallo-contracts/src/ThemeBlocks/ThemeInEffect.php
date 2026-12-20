<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/**
 * The theme the site draws the asking workspace with. Worked out on every {@see now()}, never stored: a theme
 * change in another request shows at the next ask.
 */
interface ThemeInEffect
{
    /** One look at it, for one answer; null for the default theme and for one whose record cannot be read. */
    public function now(): ?ThemeFolder;
}
