<?php

declare(strict_types=1);

namespace Thallo\Contracts\Settings;

/**
 * The site's colour mode (Appearance › Design › Colour mode): `system` follows each visitor's device
 * and lets the visitor switch, `light` and `dark` fix the site to one mode. A provider answers the
 * effective value: the stored choice, else the install's default (THALLO_COLOR_MODE_ENABLED).
 * Separate from ThemeAppearanceProvider so an implementation written before it keeps working.
 */
interface ColorModeSetting
{
    public const SYSTEM = 'system';
    public const LIGHT = 'light';
    public const DARK = 'dark';
    public const ALL = [self::SYSTEM, self::LIGHT, self::DARK];

    /** system | light | dark */
    public function colorMode(): string;
}
