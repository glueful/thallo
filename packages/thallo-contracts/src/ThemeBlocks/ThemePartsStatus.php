<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

interface ThemePartsStatus
{
    /** What was left out of a theme that the site can still use. */
    public function partsWarning(string $dir, string $name, ?string $revision = null): ?string;
}
