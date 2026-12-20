<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/**
 * The lock on theme changes could not be asked for: it needs a database connection of its own, and the
 * database gave none or refused the lock's statements. Nothing was done.
 */
final class ThemeChangeLockUnavailable extends \RuntimeException
{
    /** For the owner, who may have to pass it on: trying again helps only where others had the connections. */
    public const MESSAGE = 'Nothing was changed. To change a theme safely, Thallo needs a second connection to the '
        . 'database for a moment, and the database did not give it one. Try again. If this happens every time, ask '
        . 'your host to let the site have at least two database connections open at once.';

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(self::MESSAGE, 0, $previous);
    }
}
