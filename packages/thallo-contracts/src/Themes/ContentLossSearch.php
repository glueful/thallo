<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/**
 * Looks for the content that a change would hide, and knows whether its owner has confirmed the whole list.
 *
 * A search is its user's, lives an hour and goes on over several requests. Its id stands for one list: once it
 * is complete it never changes, and one that is no longer true starts again under another id. So always go on
 * with the id of the last answer.
 *
 * `$about` says what the change is, in words that are the same each time. It is compared here, so that the id
 * alone confirms nothing. `$lost` is workspace => block types, where '' is the workspace of the request.
 *
 * Only a workspace that is active, and that this request may work in, can be searched. For another one
 * {@see start()}, {@see assertConfirmed()} and {@see keep()} throw {@see WorkspaceOutOfReach}.
 *
 * Every method throws {@see ContentLossUnavailable} where the server has to be put right first.
 */
interface ContentLossSearch
{
    /** The most places that one answer has rows for, unless {@see find()} is asked for more. */
    public const ROWS = 50;

    /**
     * Stored at once, and then gone on with for that long.
     *
     * @param array<string,list<string>> $lost
     * @throws WorkspaceOutOfReach
     */
    public function start(string $user, string $about, array $lost, float $seconds = 5.0): ContentLoss;

    /**
     * @return ?ContentLoss null for one that is unknown, too old or another user's, or has a workspace that this
     *         request cannot reach
     */
    public function resume(string $search, string $user, float $seconds = 5.0): ?ContentLoss;

    /**
     * As it was last stored: this does not go on with it.
     *
     * @return ?ContentLoss null where {@see resume()} answers null
     */
    public function find(string $search, string $user, int $offset = 0, int $limit = self::ROWS): ?ContentLoss;

    /**
     * For the transaction of the change, under the exclusive lock on live content. It only reads: it compares
     * everything there is with what was searched, and reads again what has changed, 200 documents at most. It
     * can be repeated with its transaction.
     *
     * @param bool $isConfirmed whether the owner saw the list and confirmed it; without, a complete search
     *        that asks nothing is enough
     * @param array<string,list<string>> $lost
     * @throws ContentWouldDisappear when the search is not complete, is for another change or user, or is no
     *         longer true; nothing is stored
     * @throws WorkspaceOutOfReach
     */
    public function assertConfirmed(
        string $search,
        bool $isConfirmed,
        string $user,
        string $about,
        array $lost,
    ): void;

    /**
     * Once the refused transaction has ended: stores what the refusal found as a new search, goes on with it
     * for that long, and answers what to show.
     *
     * @throws \LogicException inside a transaction, whose end could take the search away again
     * @throws WorkspaceOutOfReach
     */
    public function keep(ContentWouldDisappear $refusal, float $seconds = 5.0): ContentLoss;
}
