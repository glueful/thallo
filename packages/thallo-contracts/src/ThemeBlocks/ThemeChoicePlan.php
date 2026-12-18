<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

final readonly class ThemeChoicePlan
{
    /** @param array|null $result The complete registry plan for this workspace, null for an ordinary theme. */
    public function __construct(public string $theme, public ?ThemeParts $parts = null, public ?array $result = null)
    {
    }

    /** @return list<array{workspace:string,block:string,field:?string,why:string}> */
    public function conflicts(string $workspace): array
    {
        $rows = [];
        foreach ($this->result['conflicts'] ?? [] as $conflict) {
            $rows[] = [
                'workspace' => $workspace,
                'block' => $conflict->block,
                'field' => $conflict->field,
                'why' => $conflict->why,
            ];
        }
        return $rows;
    }

    public static function explain(array $conflict): string
    {
        $field = $conflict['field'] === null ? '' : '.' . $conflict['field'];
        $what = "{$conflict['block']}{$field}.";
        // The update rules name the block and field at the start of why already.
        return str_starts_with($conflict['why'], $what)
            ? "{$conflict['workspace']} — {$conflict['why']}"
            : "{$conflict['workspace']} — {$what} {$conflict['why']}";
    }
}
