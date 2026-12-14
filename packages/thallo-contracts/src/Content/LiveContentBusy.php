<?php

declare(strict_types=1);

namespace Thallo\Contracts\Content;

/** Content was being published for as long as a change of theme may wait. Nothing was done. */
final class LiveContentBusy extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Content is being published just now. Try again in a moment.');
    }
}
