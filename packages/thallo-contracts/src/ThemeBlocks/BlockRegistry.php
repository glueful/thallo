<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

interface BlockRegistry
{
    /** @param list<array<string,mixed>> $fields @throws \InvalidArgumentException */
    public function assertFields(array $fields): void;
}
