<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Support;

use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockLost;

/** The lock on theme changes as whoever holds it sees it, until it is said to be lost. */
final class HeldThemeLock implements ThemeChangeLock
{
    /** @param ?int $lostAfter how many more times it is held; null: always */
    public function __construct(public ?int $lostAfter = null)
    {
    }

    public function exclusive(callable $work): mixed
    {
        return $work();
    }

    public function shared(callable $work): mixed
    {
        return $work();
    }

    public function assertHeld(): void
    {
        if ($this->lostAfter !== null && $this->lostAfter-- <= 0) {
            throw new ThemeChangeLockLost();
        }
    }
}
