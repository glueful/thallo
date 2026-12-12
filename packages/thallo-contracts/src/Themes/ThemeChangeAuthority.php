<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

use Symfony\Component\HttpFoundation\Request;

/**
 * Whether the user may change the theme files, which every workspace shares. Asked on top of the
 * route's own permission.
 */
interface ThemeChangeAuthority
{
    public function allows(Request $request): bool;
}
