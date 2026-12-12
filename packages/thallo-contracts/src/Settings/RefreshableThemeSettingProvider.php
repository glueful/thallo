<?php

declare(strict_types=1);

namespace Thallo\Contracts\Settings;

/**
 * A provider that remembers the stored settings. A queue worker outlives many changes of them, so
 * what renders there asks for a fresh reading once per job; a web request never needs to.
 */
interface RefreshableThemeSettingProvider extends ThemeSettingProvider
{
    /** The next reading is of what is stored then. */
    public function refresh(): void;
}
