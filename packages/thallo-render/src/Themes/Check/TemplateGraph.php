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
 * A template that a switched-off pack would supply is not missing, so needing it is a notice, unless a
 * page that the site draws all the same always needs it ({@see DrawnTemplates}). Another notice is
 * `block(name, other)` with a target that is not constant: the site takes it.
 *
 * A circle refuses when it is certain never to end: every step always runs, and none is in a block
 * that another step, an `extends`, an `embed` or a `use`, may replace. Any other circle is a notice.
 * Templates that all lead to each other get one circle, a certain one if they have it.
 */
final class TemplateGraph
{
    /** The most names a circle is written with. */
    private const NAMED = 8;

    public function __construct(private readonly TemplateDependencies $dependencies)
    {
    }

    /** @return list<ThemeProblem> by file, then line */
    public function problems(TemplateLayers $layers): array
    {
        $problems = [];
        $ofPacks = [];
        $outlines = [];
        $report = static function (
            string $name,
            int $line,
            string $message,
            ?string $missing = null,
            bool $refuses = true,
        ) use (&$problems): void {
            $problems["{$name}:{$line}:{$message}"]
                = new ThemeProblem(self::file($name), $line, $message, $refuses, $missing);
        };
        foreach ($layers->unreadableFolders() as $folder) {
            $report($folder, 1, 'cannot be read.');
        }
        // Which templates lead to which, by line: every step, then the two sets that are certain.
        // Steps that always run make a certain circle when none is in a block, or none replaces one.
        $steps = [];
        $outsideBlocks = [];
        $replacingNothing = [];
        $queue = $layers->names();
        for ($i = 0; $i < count($queue); $i++) {
            $name = $queue[$i];
            if (isset($steps[$name]) || !$layers->exists($name)) {
                continue;
            }
            $steps[$name] = [];
            $template = $layers->get($name);
            if ($template === null) {
                $report($name, 1, 'cannot be read.');
                continue;
            }
            // The shortcode block picks its template by name, by design.
            if (isset(TemplatePolicy::DISK_ONLY_TEMPLATES[$name])) {
                continue;
            }
            $module = $this->dependencies->parse($template['source'], $name);
            if ($module === null) {
                continue;
            }
            if ($layers->hasSwitchedOffPacks()) {
                $outlines[$name] = DrawnTemplates::outline($module, $name);
            }
            foreach ($this->dependencies->of($module) as $needs) {
                ['kind' => $kind, 'target' => $target, 'line' => $line] = $needs;
                $says = $kind === 'has block' ? 'block' : $kind;
                if ($target === null) {
                    if (!in_array($template['layer'], ['theme', 'override'], true)) {
                        continue;
                    }
                    $says === 'block'
                        ? $report(
                            $name,
                            $line,
                            'the template of block() is not a constant string, so it is not checked.',
                            refuses: false,
                        )
                        : $report($name, $line, "{$says} target must be a constant string.");
                    continue;
                }
                if (!$layers->exists($target)) {
                    if ($needs['optional']) {
                        continue;
                    }
                    $pack = $layers->switchedOffPackWith($target);
                    if ($pack !== null) {
                        $ofPacks[DrawnTemplates::key($name, $line, $target)] = [$name, $line, $target, $pack];
                    } else {
                        $report($name, $line, "{$says} target \"{$target}\" does not exist.", $target);
                    }
                    continue;
                }
                $target = $layers->canonical($target);
                $queue[] = $target;
                // These draw nothing, so a circle of them ends by itself.
                if ($kind === 'import' || $kind === 'has block') {
                    continue;
                }
                $steps[$name][$target] ??= $line;
                if ($needs['conditional']) {
                    continue;
                }
                if (!$needs['inBlock']) {
                    $outsideBlocks[$name][$target] ??= $line;
                }
                if ($kind === 'include') {
                    $replacingNothing[$name][$target] ??= $line;
                }
            }
        }
        $always = $ofPacks === []
            ? []
            : (new DrawnTemplates($layers, $outlines))->needsOfSwitchedOffPacks();
        foreach ($ofPacks as $key => [$name, $line, $target, $pack]) {
            $problems[$key] = new ThemeProblem(
                self::file($name),
                $line,
                "needs \"{$target}\" from {$pack}, which is switched off.",
                isset($always[$key]),
                pack: $pack,
            );
        }
        // The certain ones first, each set on its own, so that none is hidden by one that may end.
        $named = [];
        foreach ([[$outsideBlocks, true], [$replacingNothing, true], [$steps, false]] as [$set, $refuses]) {
            foreach (TemplateCircles::in($set, $named) as $circle) {
                $named += array_fill_keys($circle, true);
                $problems[] = self::circle($circle, $set[$circle[0]][$circle[1] ?? $circle[0]], $refuses);
            }
        }
        $problems = array_values($problems);
        usort($problems, static fn (ThemeProblem $a, ThemeProblem $b): int
            => [$a->file, $a->line] <=> [$b->file, $b->line]);
        return $problems;
    }

    /** @param non-empty-list<string> $circle */
    private static function circle(array $circle, int $line, bool $refuses): ThemeProblem
    {
        $names = array_map(self::file(...), [...$circle, $circle[0]]);
        if (count($names) > self::NAMED) {
            $names = [...array_slice($names, 0, 4), '...', ...array_slice($names, -3)];
        }
        $round = implode(' > ', $names);
        return new ThemeProblem(
            $names[0],
            $line,
            $refuses
                ? "never ends: {$round}."
                : 'draws itself again; the renderer stops it at ' . RenderDepthExtension::LIMIT . " levels: {$round}.",
            $refuses,
        );
    }

    /** The file itself: one under an override goes by `./a.twig` ({@see TemplateLayers::canonical()}). */
    private static function file(string $name): string
    {
        return str_starts_with($name, './') ? substr($name, 2) : $name;
    }
}
