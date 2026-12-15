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

    /** @return list<string> Built-in and installed pack names, including switched-off packs. */
    public function reservedSlugs(): array;

    /**
     * Validate each page against one snapshot of the types another site would have.
     * @param array<string,BlockDefinition> $blocks
     * Pass the blocks, missing capability ids and whether any of those packs are uninstalled.
     * @return \Closure(array,list<string>,bool): array<string,string> Errors by field path, as for a draft save.
     */
    public function pageValidator(array $blocks): \Closure;
}
