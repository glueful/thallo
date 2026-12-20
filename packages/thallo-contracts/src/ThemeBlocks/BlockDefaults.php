<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

interface BlockDefaults
{
    /**
     * Fill the copy being served, including children a parent template reads directly.
     * @param null|callable(string):void $onUse Receives each type that supplied a value.
     */
    public function fill(string $type, array $data, int $depth = 1, ?callable $onUse = null): array;

    /** @param list<string> $types */
    public function fingerprint(array $types): string;

    /** Empty for a workspace with no defaults. */
    public function cacheMark(): string;

    /** Rotate the mark after a schema commit. */
    public function changed(): void;
}
