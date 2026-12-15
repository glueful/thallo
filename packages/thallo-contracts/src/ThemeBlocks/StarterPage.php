<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

final readonly class StarterPage
{
    /**
     * @param list<string> $needs
     * @param list<array{at:list<string|int>,kind:string,label:string}> $placeholders
     * @param list<array<string,mixed>> $blocks
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $category,
        public string $description,
        public ?string $preview,
        public array $needs,
        public array $placeholders,
        public array $blocks,
    ) {
    }
}
