<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/** Which blocks a workspace would no longer show if it chose another theme. */
interface ThemeBlockLoss
{
    /**
     * By their templates alone: whether any content has such a block is not looked at.
     *
     * @param string $theme a theme's name; '' = none chosen
     * @return list<string> the slugs of the blocks that this workspace draws now and would not with this choice,
     *         sorted; one whose block type was deleted too, because content can still have it
     */
    public function onChoosing(string $theme): array;
}
