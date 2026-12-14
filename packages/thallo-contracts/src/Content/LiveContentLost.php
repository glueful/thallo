<?php

declare(strict_types=1);

namespace Thallo\Contracts\Content;

/** The lock on live content went away before the change it was held for, which has not been made. */
final class LiveContentLost extends \RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(
            'The connection that kept content from being published was lost. Nothing was changed. Try again.',
            0,
            $previous,
        );
    }
}
