<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/** The comparison point travels with the plan. A null baseline means the site made the block. */
readonly class BlockShape
{
    /**
     * @param array<string,string> $setBy Part name to the last theme that set it.
     * @param array<string,array{stored:mixed,byThemes:mixed}> $inactiveDefaults Defaults while a field is optional.
     */
    public function __construct(
        public BlockDefinition $stored,
        public ?BlockDefinition $byThemes,
        public array $setBy = [],
        public array $inactiveDefaults = [],
    ) {
    }
}
