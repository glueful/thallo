<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

final class BlocksChangedMeanwhile extends \RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('These blocks have changed. Review the theme again.', 0, $previous);
    }
}
