<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\Themes\ContentLoss;

/**
 * A change would hide content, and it is not known or not confirmed which. It carries the search, to be run by
 * whoever has let go of the lock on theme changes. It does not leave {@see ThemeChanges}.
 */
final class ContentToLookFor extends \RuntimeException
{
    /** @param \Closure(): ContentLoss $search */
    public function __construct(public readonly \Closure $search)
    {
        parent::__construct('It has to be looked for first.');
    }
}
