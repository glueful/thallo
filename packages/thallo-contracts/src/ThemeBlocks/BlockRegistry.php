<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

interface BlockRegistry
{
    /**
     * @param list<array<string,mixed>> $fields
     * @return list<array<string,mixed>> Fields with the defaults the site would store.
     * @throws \InvalidArgumentException
     */
    public function assertFields(array $fields): array;
}
