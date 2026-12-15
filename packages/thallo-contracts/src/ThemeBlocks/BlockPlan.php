<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

final readonly class BlockPlan
{
    /** @param list<string> $notices */
    public function __construct(
        public BlockDefinition $stored,
        public BlockShape $shape,
        public array $notices,
        public bool $changes,
    ) {
    }
}
