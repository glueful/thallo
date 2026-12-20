<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

final readonly class ThemeParts
{
    /**
     * @param array<string,BlockDefinition> $blocks
     * @param array<string,StarterPage> $pages
     * @param list<array{file:string,message:string}> $problems
     */
    public function __construct(
        public array $blocks,
        public array $pages,
        public array $problems,
        public string $digest,
    ) {
    }
}
