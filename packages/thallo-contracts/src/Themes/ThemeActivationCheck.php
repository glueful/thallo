<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/** Whether a theme works with the template edits of the workspace that is about to use it. */
interface ThemeActivationCheck
{
    /**
     * @param string $theme a theme's name; '' = the one RENDER_THEME names
     * @return list<string> why this workspace cannot serve it; empty when it can
     */
    public function problems(string $theme): array;
}
