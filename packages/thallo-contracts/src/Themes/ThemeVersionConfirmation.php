<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/** The doctor's read-only view of the decision about a waiting version. */
interface ThemeVersionConfirmation
{
    /** Null when the database cannot answer. */
    public function isConfirmed(string $id): ?bool;
}
