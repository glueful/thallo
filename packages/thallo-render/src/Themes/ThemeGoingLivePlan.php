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
        public array $skipped = [],
        public bool $liveDuplicate = false,
        /** @var array<string,string> workspace uuid => its name, for those with a choice */
        public array $workspaces = [],
    ) {
    }

    /**
     * What the change does to the blocks, for the review: by block, across the workspaces. Where the site has
     * workspaces, each row and notice says which; each list has at most $most rows, and `more` says how many
     * were left out of which.
     *
     * @return array{
     *   added: list<array{slug:string,label:string,workspace:?string}>,
     *   changed: list<array{slug:string,label:string,notices:list<string>}>,
     *   conflicts: list<array{workspace:string,block:string,field:?string,why:string}>,
     *   lacking: list<array{slug:string,label:string,pages:int,workspace:?string}>,
     *   migrated_away: list<array{slug:string,label:string,field:string,workspace:?string}>,
     *   more: array<string,int>
     * }
     */
    public function review(int $most = 500): array
    {
        $added = $changed = $lacking = $away = [];
        foreach ($this->choices as $uuid => $choice) {
            $uuid = (string) $uuid;
            $workspace = $uuid === '' ? null : ($this->workspaces[$uuid] ?? $uuid);
            $labels = [];
            foreach ($choice->result['plans'] ?? [] as $plan) {
                $slug = $plan->stored->slug;
                $label = $labels[$slug] = $plan->stored->label;
                if ($plan->created) {
                    $added[] = ['slug' => $slug, 'label' => $label, 'workspace' => $workspace];
                    continue;
                }
                if ($plan->changes || $plan->notices !== []) {
                    $changed[$slug] ??= ['slug' => $slug, 'label' => $label, 'notices' => []];
                    foreach ($plan->notices as $notice) {
                        $changed[$slug]['notices'][] = $workspace === null ? $notice : "{$workspace}: {$notice}";
                    }
                }
                foreach ($plan->migratedAway as $field) {
                    $away[] = ['slug' => $slug, 'label' => $label, 'field' => $field, 'workspace' => $workspace];
                }
            }
            foreach ($choice->result['lacking'] ?? [] as $slug => $pages) {
                if ($pages > 0) {
                    $lacking[] = [
                        'slug' => (string) $slug,
                        'label' => $labels[$slug] ?? (string) $slug,
                        'pages' => $pages,
                        'workspace' => $workspace,
                    ];
                }
            }
        }
        $more = [];
        $cap = static function (string $key, array $rows) use ($most, &$more): array {
            $rows = array_values($rows);
            if (count($rows) > $most) {
                $more[$key] = count($rows) - $most;
            }
            return array_slice($rows, 0, $most);
        };
        foreach ($changed as $slug => $block) {
            $notices = array_values(array_unique($block['notices']));
            $changed[$slug]['notices'] = array_slice($notices, 0, $most);
            if (count($notices) > $most) {
                $changed[$slug]['notices'][] = 'And ' . (count($notices) - $most) . ' more.';
            }
        }
        return [
            'added' => $cap('added', $added),
            'changed' => $cap('changed', $changed),
            'conflicts' => $cap('conflicts', $this->conflicts),
            'lacking' => $cap('lacking', $lacking),
            'migrated_away' => $cap('migrated_away', $away),
            'more' => $more,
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
