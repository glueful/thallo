<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/** The settings save owns both the theme lock and the transaction. */
interface ThemeBlocksOfChoice
{
    public const UNSAFE = 'The theme cannot be changed safely just now. Try again.';

    public function concerns(string $theme): bool;

    public function plan(string $theme, bool $restoreDeclined = true): ThemeChoicePlan;

    public function write(ThemeChoicePlan $plan): void;

    /** Changes when the theme's block files may have: read from the folder alone, never the database. */
    public function digest(string $theme): string;
}
