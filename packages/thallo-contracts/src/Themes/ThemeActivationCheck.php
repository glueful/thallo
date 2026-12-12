<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/** Whether a theme works with the template edits of the workspace that is about to use it. */
interface ThemeActivationCheck
{
    /**
     * The theme the site serves while this is chosen, by the name it has there: RENDER_THEME, or
     * `default`, where the choice does not work.
     *
     * @param string $choice a theme's name; '' = none chosen
     */
    public function inEffect(string $choice): string;

    /**
     * Only what the edits are to blame for: a fault the theme has without them is not among these.
     *
     * @param string $theme a theme's name; '' = the one RENDER_THEME names
     * @return list<string> why this workspace cannot serve it, each with the template it is in; empty
     *         when it can
     */
    public function problems(string $theme): array;
}
