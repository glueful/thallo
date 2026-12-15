<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\ThemeBlocks\ThemeChoicePlan;

/** Review information and the exact inputs to the writes, keyed by workspace ('' for a single site). */
final readonly class ThemeGoingLivePlan
{
    /** @param array<string,ThemeChoicePlan> $choices */
    public function __construct(
        public array $choices = [],
        public array $conflicts = [],
        public array $notices = [],
        public array $lacking = [],
        public array $skipped = [],
        public bool $liveDuplicate = false,
    ) {
    }

    public function needsDatabase(): bool
    {
        foreach ($this->choices as $choice) {
            if ($choice->result['needsWrite']) {
                return true;
            }
        }
        return false;
    }

    /** The page counts are advice. A publish on its own does not change the block definitions. */
    public function marks(): array
    {
        $marks = array_map(static fn (ThemeChoicePlan $p): string => $p->result['mark'], $this->choices);
        ksort($marks);
        return $marks;
    }

    public function messages(): array
    {
        return [
            ...$this->notices,
            ...array_map(ThemeChoicePlan::explain(...), $this->conflicts),
            ...array_map(
                static fn (string $name): string => "{$name} is not active. Its blocks will not change.",
                $this->skipped,
            ),
            ...($this->liveDuplicate ? [ThemeGoingLive::DUPLICATE] : []),
        ];
    }
}
