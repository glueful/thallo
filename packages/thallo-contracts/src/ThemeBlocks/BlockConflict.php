<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

final readonly class BlockConflict
{
    public function __construct(
        public string $block,
        public ?string $field,
        public string $why,
        public bool $ownerCanMigrate,
    ) {
    }
}
