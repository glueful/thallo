<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/**
 * The lock on theme changes could not be asked for: it needs a database connection of its own, and the
 * database gave none. Nothing was done.
 */
final class ThemeChangeLockUnavailable extends \RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(
            'The database has no connection free to keep other theme changes out. Nothing was changed. Try again.',
            0,
            $previous,
        );
    }
}
