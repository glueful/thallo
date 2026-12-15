<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/**
 * One lock over every change to the themes on this site, from the admin and the terminal alike. It is
 * the outermost lock: it is never taken inside a transaction, and it outlasts those in the work.
 *
 * What the work decides on, it reads inside: anything read before may have changed during the wait.
 */
interface ThemeChangeLock
{
    /**
     * For whoever changes a theme, or which theme a workspace uses.
     *
     * @template T
     * @param callable():T $work
     * @return T
     * @throws ThemeChangeBlocked a previous change could not be settled and the work has not run
     * @throws ThemeChangeBusy when others hold it for too long; the work has not run
     * @throws ThemeChangeLockUnavailable when the database cannot give it; the work has not run
     * @throws \LogicException inside a transaction, or inside shared() work
     */
    public function exclusive(callable $work): mixed;

    /**
     * For whoever changes what exclusive work reads, such as a template edited in the admin. Others may
     * do so at the same time.
     *
     * @template T
     * @param callable():T $work
     * @return T
     * @throws ThemeChangeBusy when another holds it for too long; the work has not run
     * @throws ThemeChangeLockUnavailable when the database cannot give it; the work has not run
     * @throws \LogicException inside a transaction
     */
    public function shared(callable $work): mixed;

    /**
     * For exclusive work, immediately before the write that commits it: the lock can be lost while the
     * work runs, and another change may then be running too. The database is asked at every call.
     *
     * @throws ThemeChangeLockLost when it was lost
     * @throws \LogicException outside exclusive() work
     */
    public function assertHeld(): void;
}
