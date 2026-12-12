<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

/**
 * Circles in a set of steps from template to template. The theme may be an upload nobody has
 * checked, so each search goes over every step a fixed number of times, and never recurses.
 *
 * @phpstan-type Steps array<string, array<string, int>> from => to => line
 */
final class TemplateCircles
{
    /**
     * One circle for each group of templates that all lead to each other: a shortest one through
     * the group's first template by name, which it starts with.
     *
     * @param Steps $steps
     * @param array<string, true> $skip a group that holds one of these is left out
     * @return list<non-empty-list<string>> each template once
     */
    public static function in(array $steps, array $skip = []): array
    {
        $circles = [];
        foreach (self::groups($steps) as $group) {
            $members = array_fill_keys($group, true);
            if (array_intersect_key($members, $skip) !== []) {
                continue;
            }
            sort($group, SORT_STRING);
            $circle = self::shortest($steps, $group[0], $members);
            if ($circle !== null) {
                $circles[] = $circle;
            }
        }
        return $circles;
    }

    /**
     * Kosaraju's algorithm: the order in which a walk finishes with each template, then a walk
     * against the steps, last finished first. What each second walk reaches is one group.
     *
     * @param Steps $steps
     * @return list<non-empty-list<string>>
     */
    private static function groups(array $steps): array
    {
        $to = [];
        $from = [];
        foreach ($steps as $name => $targets) {
            $to[$name] = array_map('strval', array_keys($targets));
            foreach ($to[$name] as $target) {
                $from[$target][] = (string) $name;
            }
        }

        $finished = [];
        $next = [];
        foreach (array_map('strval', array_keys($to)) as $root) {
            if (isset($next[$root])) {
                continue;
            }
            $next[$root] = 0;
            $stack = [$root];
            while ($stack !== []) {
                $at = $stack[count($stack) - 1];
                $target = $to[$at][$next[$at]] ?? null;
                if ($target === null) {
                    $finished[] = array_pop($stack);
                    continue;
                }
                $next[$at]++;
                if (!isset($next[$target])) {
                    $next[$target] = 0;
                    $stack[] = $target;
                }
            }
        }

        $groups = [];
        $taken = [];
        foreach (array_reverse($finished) as $root) {
            if (isset($taken[$root])) {
                continue;
            }
            $taken[$root] = true;
            $group = [$root];
            for ($i = 0; $i < count($group); $i++) {
                foreach ($from[$group[$i]] ?? [] as $source) {
                    if (!isset($taken[$source])) {
                        $taken[$source] = true;
                        $group[] = $source;
                    }
                }
            }
            $groups[] = $group;
        }
        return $groups;
    }

    /**
     * The shortest way from a template back to itself within its group; null when there is none,
     * which only a group of one can answer.
     *
     * @param Steps $steps
     * @param array<string, true> $members
     * @return non-empty-list<string>|null
     */
    private static function shortest(array $steps, string $start, array $members): ?array
    {
        $cameFrom = [$start => null];
        $queue = [$start];
        for ($i = 0; $i < count($queue); $i++) {
            foreach (array_map('strval', array_keys($steps[$queue[$i]] ?? [])) as $target) {
                if ($target === $start) {
                    $circle = [];
                    for ($at = $queue[$i]; $at !== null; $at = $cameFrom[$at]) {
                        $circle[] = $at;
                    }
                    return array_reverse($circle);
                }
                if (isset($members[$target]) && !array_key_exists($target, $cameFrom)) {
                    $cameFrom[$target] = $queue[$i];
                    $queue[] = $target;
                }
            }
        }
        return null;
    }
}
