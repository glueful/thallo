<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

interface ThemePartsReader
{
    /** A bad file is reported alongside the files that could be read. */
    public function read(string $dir): ThemeParts;
}
