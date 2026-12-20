<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/** A theme change could not proceed. Its message can be shown to the person who asked. */
class ThemeChangeBlocked extends \RuntimeException
{
}
