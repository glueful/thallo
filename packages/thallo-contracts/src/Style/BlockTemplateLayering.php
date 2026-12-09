<?php

declare(strict_types=1);

namespace Thallo\Contracts\Style;

/**
 * Asks the renderer which of a block's targets each part is drawn over, on one element, in the
 * template the active theme renders it with (gradient backgrounds): the server composes the
 * part's settings over theirs, so the inspector shows a part's gradient as drawn. Optional, and
 * separate from {@see BlockTemplateTargetCheck} so an implementation of that stays whole.
 */
interface BlockTemplateLayering
{
    /**
     * @return array<string, list<list<string>>> part => one stack of the targets beneath it per
     *         distinct element, highest first; empty when the block has no template
     */
    public function drawnOver(string $blockSlug): array;
}
