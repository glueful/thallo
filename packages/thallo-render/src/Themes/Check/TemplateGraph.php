<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Thallo\Render\Templates\TemplatePolicy;
use Thallo\Render\Twig\RenderDepthExtension;

/**
 * What is wrong with how the site's templates need each other: one that names a template no layer
 * has, one whose target cannot be known, and a circle. A pack's and the default's templates are
 * read too, because a theme's file can break one of them.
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
        $steps = [];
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
                        $problems[] = new ThemeProblem($name, $line, "{$kind} target must be a constant string.");
                    }
                    continue;
                }
                if ($layers->get($target) === null) {
                    if (!$needs['optional']) {
                        $problems[] = new ThemeProblem($name, $line, "{$kind} target \"{$target}\" does not exist.");
                    }
                    continue;
                }
                $queue[] = $target;
                // An import draws nothing, so a circle of them ends by itself.
                if ($kind === 'import') {
                    continue;
                }
                // Two steps to one template count as the one that always runs.
                $known = $steps[$name][$target] ?? null;
                if ($known === null || ($known['conditional'] && !$needs['conditional'])) {
                    $steps[$name][$target] = ['line' => $line, 'conditional' => $needs['conditional']];
                }
            }
        }
        $problems = [...$problems, ...self::circles($steps)];
        usort($problems, static fn (ThemeProblem $a, ThemeProblem $b): int
            => [$a->file, $a->line] <=> [$b->file, $b->line]);
        return $problems;
    }

    /**
     * The shortest circle through each step, so every step that goes round is in one, without
     * listing every way round a tangle.
     *
     * @param array<string, array<string, array{line:int,conditional:bool}>> $steps
     * @return list<ThemeProblem>
     */
    private static function circles(array $steps): array
    {
        $always = array_map(
            static fn (array $to): array => array_filter($to, static fn (array $step): bool => !$step['conditional']),
            $steps,
        );
        $circles = [];
        foreach ($steps as $from => $targets) {
            foreach ($targets as $to => $step) {
                $refuses = !$step['conditional'];
                $circle = self::path($refuses ? $always : $steps, (string) $to, (string) $from);
                if ($circle === null) {
                    continue;
                }
                // Start at the first by name, so the same circle found from another step is the same.
                $sorted = $circle;
                sort($sorted, SORT_STRING);
                $start = (int) array_search($sorted[0], $circle, true);
                $circle = [...array_slice($circle, $start), ...array_slice($circle, 0, $start)];
                $round = implode(' > ', [...$circle, $circle[0]]);
                $circles[$round] = new ThemeProblem(
                    $circle[0],
                    $steps[$circle[0]][$circle[1] ?? $circle[0]]['line'],
                    $refuses
                        ? "never ends: {$round}."
                        : 'draws itself again; the renderer stops it at ' . RenderDepthExtension::LIMIT
                            . " levels: {$round}.",
                    $refuses,
                );
            }
        }
        return array_values($circles);
    }

    /**
     * The shortest way from one template to another, both included.
     *
     * @param array<string, array<string, array{line:int,conditional:bool}>> $steps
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
