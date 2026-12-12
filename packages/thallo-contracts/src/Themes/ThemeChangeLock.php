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
     * @throws ThemeChangeBusy when others hold it for too long; the work has not run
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
     * @throws \LogicException inside a transaction
     */
    public function shared(callable $work): mixed;
}
