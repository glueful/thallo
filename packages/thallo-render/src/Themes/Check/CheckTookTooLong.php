<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

/** A check that had a limit ({@see CheckTime}) and is not complete. */
final class CheckTookTooLong extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The theme takes too long to check.');
    }
}
