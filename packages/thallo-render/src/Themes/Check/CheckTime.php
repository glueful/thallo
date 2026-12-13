<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

/**
 * How long a check may take, for one that a page waits for: a theme inside every limit can still take
 * minutes. It is looked at between one file and the next, and between one stage and the next, so a
 * check may run over by as long as one template takes, up to about ten seconds for the worst there is.
 * A stylesheet or a picture may be far larger than a template, so one that would take too long is not
 * begun.
 */
final class CheckTime
{
    /** The most bytes of all stylesheets together: each MB can take up to 1.6 seconds. */
    public const MOST_STYLES = 8 * 1024 * 1024;

    /** The most bytes of one file that is searched for scripts. */
    public const LARGEST_FILE = 5 * 1024 * 1024;

    private readonly float $until;

    public function __construct(float $seconds)
    {
        $this->until = hrtime(true) + $seconds * 1e9; // whatever is done to the clock
    }

    /** @throws CheckTookTooLong when there is none left */
    public function look(): void
    {
        if (hrtime(true) >= $this->until) {
            throw new CheckTookTooLong();
        }
    }
}
