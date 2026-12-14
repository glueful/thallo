<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

interface BlockDefaults
{
    /** Apply defaults only to the copy being served. */
    public function fill(string $type, array $data): array;

    /** @param list<string> $types */
    public function fingerprint(array $types): string;

    /** Empty for a workspace with no defaults. */
    public function cacheMark(): string;

    /** Rotate the mark after a schema commit. */
    public function changed(): void;
}
