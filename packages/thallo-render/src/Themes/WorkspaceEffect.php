<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

/**
 * What a change to one theme does to a workspace ({@see ThemeUsage::effects()}): the theme in effect
 * before it and after it. The theme that changes goes by the name it was asked about under, any other
 * by the name the workspace or RENDER_THEME has for it.
 */
final class WorkspaceEffect
{
    public function __construct(
        public readonly WorkspaceUse $workspace,
        public readonly string $before,
        public readonly string $after,
    ) {
    }
}
