<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/**
 * What a change would hide has not been confirmed, or is not what was confirmed. It is thrown in the middle of
 * a transaction, so it only carries what was found; {@see ContentLossSearch::keep()} stores that afterwards.
 */
final class ContentWouldDisappear extends \RuntimeException
{
    /**
     * @param string $about the change that was tried, which need not be the one the search was for
     * @param array<string,object> $states workspace => how far it has been searched; for keep() alone
     */
    public function __construct(
        public readonly string $user,
        public readonly string $about,
        public readonly array $states,
    ) {
        parent::__construct('Content would disappear, and nobody has confirmed it.');
    }
}
