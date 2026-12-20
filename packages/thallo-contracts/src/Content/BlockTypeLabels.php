<?php

declare(strict_types=1);

namespace Thallo\Contracts\Content;

/** What the workspace calls its block types. */
interface BlockTypeLabels
{
    /** @return ?string null where there is no such block type (any more) */
    public function labelOf(string $slug): ?string;
}
