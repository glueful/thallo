<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

/** The search through the content that a change goes by ({@see HiddenContent}). */
final readonly class ConfirmedLoss
{
    /** @param bool $byOwner whether its owner confirmed the list; otherwise nothing in it may have to be asked */
    public function __construct(public string $search, public bool $byOwner)
    {
    }
}
