<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Render\Themes\Check\ThemeProblem;

/** What a workspace's edits in the Theme editor break in a theme ({@see OverrideCheck}). */
final class OverrideConflict
{
    /**
     * @param ThemeProblem $problem its file as the Theme editor names it, from the templates folder on
     * @param bool $refuses the workspace's pages will render with the theme and break; false = a warning
     */
    public function __construct(
        public readonly WorkspaceUse $workspace,
        public readonly ThemeProblem $problem,
        public readonly bool $refuses,
    ) {
    }
}
