<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Thallo\Render\Templates\TemplatePolicy;
use Thallo\Render\Twig\RenderDepthExtension;

/**
 * What is wrong with how the site's templates need each other: one that names a template no layer
 * has, one whose target cannot be known, and a circle. A pack's and the default's templates are
 * read too, because a theme's file can break one of them.
 *
 * A circle refuses when it is certain never to end: every step always runs, and none is in a block
 * that another step, an `extends` or an `embed`, may replace. Any other circle is a notice.
 */
final class TemplateGraph
{
    public function __construct(private readonly TemplateDependencies $dependencies)
    {
    }

    /** @return list<ThemeProblem> by file, then line */
    public function problems(TemplateLayers $layers): array
    {
        $problems = [];
        // Which templates lead to which, by line: every step, then the two sets that are certain.
        // Steps that always run make a certain circle when none is in a block, or none replaces one.
        $steps = [];
        $outsideBlocks = [];
        $replacingNothing = [];
        $queue = $layers->names();
        for ($i = 0; $i < count($queue); $i++) {
            $name = $queue[$i];
            if (isset($steps[$name])) {
                continue;
            }
            $steps[$name] = [];
            $template = $layers->get($name);
            // The shortcode block picks its template by name, by design.
            if ($template === null || isset(TemplatePolicy::DISK_ONLY_TEMPLATES[$name])) {
                continue;
            }
            foreach ($this->dependencies->of($template['source'], $name) as $needs) {
                ['kind' => $kind, 'target' => $target, 'line' => $line] = $needs;
                if ($target === null) {
                    if (in_array($template['layer'], ['theme', 'override'], true)) {
                        $message = "{$kind} target must be a constant string.";
                        $problems["{$name}:{$line}:{$message}"] = new ThemeProblem($name, $line, $message);
                    }
                    continue;
                }
                if ($layers->get($target) === null) {
                    if (!$needs['optional']) {
                        $message = "{$kind} target \"{$target}\" does not exist.";
                        $problems["{$name}:{$line}:{$message}"] = new ThemeProblem($name, $line, $message);
                    }
                    continue;
                }
                $queue[] = $target;
                // An import draws nothing, so a circle of them ends by itself.
                if ($kind === 'import') {
                    continue;
                }
                $steps[$name][$target] ??= $line;
                if ($needs['conditional']) {
                    continue;
                }
                if (!$needs['inBlock']) {
                    $outsideBlocks[$name][$target] ??= $line;
                }
                if ($kind !== 'extends' && $kind !== 'embed') {
                    $replacingNothing[$name][$target] ??= $line;
                }
            }
        }
        $problems = [...array_values($problems), ...self::circles($steps, [$outsideBlocks, $replacingNothing])];
        usort($problems, static fn (ThemeProblem $a, ThemeProblem $b): int
            => [$a->file, $a->line] <=> [$b->file, $b->line]);
        return $problems;
    }

    /**
     * The shortest circle through each step, so every step that goes round is in one, without
     * listing every way round a tangle.
     *
     * @param array<string, array<string, int>> $steps from => to => line
     * @param list<array<string, array<string, int>>> $certain a circle within one of these never ends
     * @return list<ThemeProblem>
     */
    private static function circles(array $steps, array $certain): array
    {
        $circles = [];
        // Looked for in the certain sets too: a shorter way round that may end must not hide one that never does.
        foreach ([...$certain, $steps] as $set) {
            foreach ($set as $from => $targets) {
                foreach (array_keys($targets) as $to) {
                    $circle = self::path($set, (string) $to, (string) $from);
                    if ($circle === null) {
                        continue;
                    }
                    // Start at the first by name, so the same circle found from another step is the same.
                    $sorted = $circle;
                    sort($sorted, SORT_STRING);
                    $start = (int) array_search($sorted[0], $circle, true);
                    $circle = [...array_slice($circle, $start), ...array_slice($circle, 0, $start), $sorted[0]];
                    $circles[implode(' > ', $circle)] ??= self::problem($circle, $steps, $certain);
                }
            }
        }
        return array_values($circles);
    }

    /**
     * @param non-empty-list<string> $circle ends with the template it starts with
     * @param array<string, array<string, int>> $steps
     * @param list<array<string, array<string, int>>> $certain
     */
    private static function problem(array $circle, array $steps, array $certain): ThemeProblem
    {
        $round = implode(' > ', $circle);
        foreach ($certain as $set) {
            if (self::holds($set, $circle)) {
                return new ThemeProblem($circle[0], $set[$circle[0]][$circle[1]], "never ends: {$round}.");
            }
        }
        return new ThemeProblem(
            $circle[0],
            $steps[$circle[0]][$circle[1]],
            'draws itself again; the renderer stops it at ' . RenderDepthExtension::LIMIT . " levels: {$round}.",
            refuses: false,
        );
    }

    /**
     * @param array<string, array<string, int>> $steps
     * @param non-empty-list<string> $circle
     */
    private static function holds(array $steps, array $circle): bool
    {
        for ($i = 1; $i < count($circle); $i++) {
            if (!isset($steps[$circle[$i - 1]][$circle[$i]])) {
                return false;
            }
        }
        return true;
    }

    /**
     * The shortest way from one template to another, both included.
     *
     * @param array<string, array<string, int>> $steps
     * @return non-empty-list<string>|null
     */
    private static function path(array $steps, string $from, string $to): ?array
    {
        $cameFrom = [$from => null];
        $queue = [$from];
        for ($i = 0; $i < count($queue); $i++) {
            if ($queue[$i] === $to) {
                $path = [];
                for ($at = $to; $at !== null; $at = $cameFrom[$at]) {
                    array_unshift($path, $at);
                }
                return $path;
            }
            foreach (array_map('strval', array_keys($steps[$queue[$i]] ?? [])) as $next) {
                if (!array_key_exists($next, $cameFrom)) {
                    $cameFrom[$next] = $queue[$i];
                    $queue[] = $next;
                }
            }
        }
        return null;
    }
}
