<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

final readonly class BlockPlan
{
    /**
     * @param list<string> $notices
     * @param bool $created the block is not there yet, and the theme brings it
     * @param list<string> $migratedAway fields this theme declares that the site migrated away: left out
     */
    public function __construct(
        public BlockDefinition $stored,
        public BlockShape $shape,
        public array $notices,
        public bool $changes,
        public bool $created = false,
        public array $migratedAway = [],
    ) {
    }
}
