<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/** The lock on theme changes went away under the work, which then must not write. */
final class ThemeChangeLockLost extends \RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(
            'The connection that kept other theme changes out was lost. Nothing was changed. Try again.',
            0,
            $previous,
        );
    }
}
