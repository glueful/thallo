<?php

declare(strict_types=1);

namespace Thallo\Contracts\Content;

/**
 * One lock over everything that changes what visitors see, in every workspace: publishing, layouts, the
 * header and footer, imports, drafts that a schedule may publish. Writers share it. A change of theme that
 * could hide something holds it alone from its last look at the content to its commit, so that nothing is
 * published in between.
 *
 * In a transaction it comes after the palette row and before every lock on a document
 * (docs/internal/palette-lock-order.md).
 */
interface LiveContentLock
{
    /**
     * For a writer. Opens a transaction when none is open; held until the outermost one ends. Taken again
     * in it, it changes nothing.
     *
     * @template T
     * @param callable():T $write
     * @return T
     */
    public function whileWriting(callable $write): mixed;

    /**
     * For a change that is in the database. Opens a transaction when none is open; held until the outermost
     * one ends. That may run `$work` again after a deadlock, so it writes nothing but the database.
     *
     * @template T
     * @param callable():T $work
     * @return T
     * @throws LiveContentBusy when somebody is writing for too long; the work has not run
     * @throws \LogicException when this transaction already holds it as a writer, or cannot see what others
     *         commit while it waits: one that is not READ COMMITTED, and has read something before this
     */
    public function whileNobodyWrites(callable $work): mixed;

    /**
     * For a change that is a file. Held in a transaction of its own that writes nothing, and nothing is
     * ever repeated: `$check` runs once, the database is asked whether the lock is still held, and
     * `$change` runs at most once. If the lock is lost during or after it, the change stands: its answer
     * is returned, after `$wasLost` was called. Everybody who publishes waits meanwhile, so whatever can be
     * done before it is. The database ends one in which it is asked nothing for two minutes.
     *
     * No other connection of this process may have a transaction open that the framework knows of: where this
     * one is lost, the framework's way out rolls back all of them.
     *
     * @template T
     * @param callable():mixed $check the last look at the content; it throws to stop the change
     * @param callable():T $change
     * @param (callable():void)|null $wasLost
     * @return T
     * @throws LiveContentBusy when somebody is writing for too long; nothing has run
     * @throws LiveContentLost when the lock was lost before `$change`, which has not run
     * @throws \LogicException inside a transaction
     */
    public function changeFilesWhileNobodyWrites(
        callable $check,
        callable $change,
        ?callable $wasLost = null,
    ): mixed;
}
