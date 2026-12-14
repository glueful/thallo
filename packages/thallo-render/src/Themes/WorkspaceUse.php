<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

/** A workspace, and what one theme is to it ({@see ThemeUsage}). */
final class WorkspaceUse
{
    /**
     * @param ?string $uuid null on a site without workspaces, as is the name
     * @param bool $active false while nobody can visit it: suspended, or in the trash
     * @param bool $chose its stored setting names the theme, whether or not the theme works
     * @param bool $live its pages render with the theme now, or would if it were active
     * @param string $choice its stored setting as it is; '' = none
     */
    public function __construct(
        public readonly ?string $uuid,
        public readonly ?string $name,
        public readonly bool $active,
        public readonly bool $chose,
        public readonly bool $live,
        public readonly string $choice = '',
    ) {
    }
}
