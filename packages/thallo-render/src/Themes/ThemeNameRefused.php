<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

/** A name that no new theme may have. Another one may do, and each way in says how to give it. */
final class ThemeNameRefused extends \InvalidArgumentException
{
}
