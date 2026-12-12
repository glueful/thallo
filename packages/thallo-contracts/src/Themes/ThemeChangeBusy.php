<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/** The lock on theme changes was not free in time. Nothing was done. */
final class ThemeChangeBusy extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Another theme change is running. Try again in a moment.');
    }
}
