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
        /** @var array<string,string> workspace uuid => its name, for those with a choice */
        public array $workspaces = [],
    ) {
    }

    /**
     * What the change does to the blocks, for the review: by block, across the workspaces. Where several
     * workspaces have the theme, a notice or a count says which.
     *
     * @return array{
     *   added: list<array{slug:string,label:string}>,
     *   changed: list<array{slug:string,label:string,notices:list<string>}>,
     *   conflicts: list<array{workspace:string,block:string,field:?string,why:string}>,
     *   lacking: list<array{slug:string,label:string,pages:int,workspace:?string}>,
     *   migrated_away: list<array{slug:string,label:string,field:string}>
     * }
     */
    public function review(): array
    {
        $added = $changed = $lacking = $away = [];
        $isSeveral = count($this->choices) > 1;
        foreach ($this->choices as $uuid => $choice) {
            $name = $this->workspaces[$uuid] ?? 'This site';
            $labels = [];
            foreach ($choice->result['plans'] ?? [] as $plan) {
                $slug = $plan->stored->slug;
                $label = $labels[$slug] = $plan->stored->label;
                if ($plan->created) {
                    $added[$slug] = ['slug' => $slug, 'label' => $label];
                    continue;
                }
                if ($plan->changes || $plan->notices !== []) {
                    $changed[$slug] ??= ['slug' => $slug, 'label' => $label, 'notices' => []];
                    foreach ($plan->notices as $notice) {
                        $changed[$slug]['notices'][] = $isSeveral ? "{$name}: {$notice}" : $notice;
                    }
                }
                foreach ($plan->migratedAway as $field) {
                    $away["{$slug}.{$field}"] = ['slug' => $slug, 'label' => $label, 'field' => $field];
                }
            }
            foreach ($choice->result['lacking'] ?? [] as $slug => $pages) {
                if ($pages > 0) {
                    $lacking[] = [
                        'slug' => $slug,
                        'label' => $labels[$slug] ?? $slug,
                        'pages' => $pages,
                        'workspace' => $isSeveral ? $name : null,
                    ];
                }
            }
        }
        foreach ($changed as &$block) {
            $block['notices'] = array_values(array_unique($block['notices']));
        }
        unset($block);
        return [
            'added' => array_values($added),
            'changed' => array_values($changed),
            'conflicts' => $this->conflicts,
            'lacking' => $lacking,
            'migrated_away' => array_values($away),
        ];
    }

    /** Whether the theme brings blocks to anybody, or would but cannot. */
    public function hasBlocks(): bool
    {
        return $this->choices !== [] || $this->conflicts !== [];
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
        // What it does to the blocks is in {@see review()}.
        return [
            ...array_map(
                static fn (string $name): string => "{$name} is not active. Its blocks will not change.",
                $this->skipped,
            ),
            ...($this->liveDuplicate ? [ThemeGoingLive::DUPLICATE] : []),
        ];
    }
}
