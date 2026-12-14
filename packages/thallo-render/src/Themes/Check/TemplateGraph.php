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
 *
 * One more may end: a circle of includes that nothing draws, because every template that leads to it
 * replaces the blocks its includes are in ({@see isOnlyReplaced()}).
 */
final class TemplateGraph
{
    /** The most names a circle is written with. */
    private const NAMED = 8;

    /** The most blocks and needs that are remembered, so that a hostile theme does not take the memory. */
    private const MOST_REMEMBERED = 20_000;

    /** @var ?array<string, array{list<mixed>, ?array<string, mixed>}> by name and contents; null = none is kept */
    private ?array $read = null;

    private int $remembered = 0;

    public function __construct(private readonly TemplateDependencies $dependencies)
    {
    }

    /**
     * One that keeps what it finds in each template, for asking about one theme many times, under other
     * edits each time: taking the templates apart is nearly all of the work. It is for that alone, and
     * not to be kept.
     */
    public function remembering(): self
    {
        $graph = new self($this->dependencies);
        $graph->read = [];
        return $graph;
    }

    /**
     * @return list<ThemeProblem> by file, then line
     * @throws CheckTookTooLong
     */
    public function problems(TemplateLayers $layers, ?CheckTime $time = null): array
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
        // The same steps the other way round, with the block each is in and what it replaces.
        $into = [];
        $blocksOf = [];
        $queue = $layers->names();
        for ($i = 0; $i < count($queue); $i++) {
            $name = $queue[$i];
            if (isset($steps[$name]) || !$layers->exists($name)) {
                continue;
            }
            $time?->look();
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
            [$ofTemplate, $outline] = $this->read($template['source'], $name, $layers->hasSwitchedOffPacks());
            if ($outline !== null) {
                $outlines[$name] = $outline;
            }
            foreach ($ofTemplate as $needs) {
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
                // Each embed replaces blocks of its own; the rest of the template does so once for all.
                $into[$target]["{$kind} {$needs['embed']} {$name}"] = [$name, $kind, $needs['replaces']];
                $blocksOf[$name][$target][$needs['block'] ?? ''] = true;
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
        $time?->look();
        // The certain ones first, each set on its own, so that none is hidden by one that may end.
        $named = [];
        $mayEnd = [];
        foreach (TemplateCircles::groups($replacingNothing) as $group) {
            if (self::isOnlyReplaced($group, $into, $blocksOf, $layers)) {
                $mayEnd += array_fill_keys($group, true);
            }
        }
        $sets = [
            [$outsideBlocks, true, false],
            [array_diff_key($replacingNothing, $mayEnd), true, false],
            [array_intersect_key($replacingNothing, $mayEnd), false, true],
            [$steps, false, false],
        ];
        foreach ($sets as [$set, $refuses, $notDrawn]) {
            foreach (TemplateCircles::in($set, $named) as $circle) {
                $named += array_fill_keys($circle, true);
                $line = $set[$circle[0]][$circle[1] ?? $circle[0]];
                $problems[] = self::circle($circle, $line, $refuses, $notDrawn);
            }
        }
        $problems = array_values($problems);
        usort($problems, static fn (ThemeProblem $a, ThemeProblem $b): int
            => [$a->file, $a->line] <=> [$b->file, $b->line]);
        return $problems;
    }

    /**
     * What a template needs, and its outline ({@see DrawnTemplates::outline()}) if that is asked for;
     * nothing, and null, for one that does not parse. The template itself is let go: it can be large, and
     * two may be more than PHP has.
     *
     * @return array{list<mixed>, ?array<string, mixed>}
     */
    private function read(string $source, string $name, bool $outlined): array
    {
        $key = $this->read === null ? '' : "{$outlined}\0{$name}\0" . hash('xxh128', $source);
        if (isset($this->read[$key])) {
            return $this->read[$key];
        }
        $module = $this->dependencies->parse($source, $name);
        $read = $module === null
            ? [[], null]
            : [$this->dependencies->of($module), $outlined ? DrawnTemplates::outline($module, $name) : null];
        if ($this->read !== null && $this->remembered < self::MOST_REMEMBERED) {
            $this->remembered += 1 + count($read[0]) + count($read[1]['sections'] ?? []);
            $this->read[$key] = $read;
        }
        return $read;
    }

    /**
     * Whether some template leads to a group that all lead to each other, and each that does replaces
     * every block that leads on inside the group. One that leaves such a block counts only for the
     * templates that replace it in turn, if nothing else draws it. A group with a template that the site
     * may draw by its name is never one ({@see TemplateLayers::mayBeDrawn()}).
     *
     * @param non-empty-list<string> $group
     * @param array<string, array<array{string, string, array<string, true>}>> $into target => from, kind, replaces
     * @param array<string, array<string, array<string, true>>> $blocksOf from => target => the blocks its
     *        steps are in, '' for none
     */
    private static function isOnlyReplaced(array $group, array $into, array $blocksOf, TemplateLayers $layers): bool
    {
        $members = array_fill_keys($group, true);
        $reached = false;
        foreach ($group as $member) {
            if ($layers->mayBeDrawn($member)) {
                return false;
            }
            $blocks = [];
            foreach (array_intersect_key($blocksOf[$member] ?? [], $members) as $inBlocks) {
                $blocks += $inBlocks;
            }
            $seen = [$member => true];
            $queue = [$member];
            for ($i = 0; $i < count($queue); $i++) {
                $leads = 0;
                foreach ($into[$queue[$i]] ?? [] as [$from, $kind, $replaces]) {
                    if (isset($members[$from])) {
                        continue;
                    }
                    $leads++;
                    $reached = true;
                    if (!in_array($kind, ['extends', 'embed', 'use'], true)) {
                        return false;
                    }
                    if (self::holdsAll($replaces, $blocks)) {
                        continue;
                    }
                    // Only a template can be replaced in turn, not what it embeds.
                    if ($kind !== 'extends' || $layers->mayBeDrawn($from)) {
                        return false;
                    }
                    if (!isset($seen[$from])) {
                        $seen[$from] = true;
                        $queue[] = $from;
                    }
                }
                if ($i > 0 && $leads === 0) {
                    return false;
                }
            }
        }
        return $reached;
    }

    /**
     * @param array<string, true> $set
     * @param array<string, true> $names
     */
    private static function holdsAll(array $set, array $names): bool
    {
        foreach ($names as $name => $true) {
            if (!isset($set[$name])) {
                return false;
            }
        }
        return true;
    }

    /** @param non-empty-list<string> $circle */
    private static function circle(array $circle, int $line, bool $refuses, bool $notDrawn): ThemeProblem
    {
        $names = array_map(self::file(...), [...$circle, $circle[0]]);
        if (count($names) > self::NAMED) {
            $names = [...array_slice($names, 0, 4), '...', ...array_slice($names, -3)];
        }
        $round = implode(' > ', $names);
        $never = "never ends: {$round}.";
        return new ThemeProblem(
            $names[0],
            $line,
            $refuses
                ? $never
                : 'draws itself again; the renderer stops it at ' . RenderDepthExtension::LIMIT . " levels: {$round}.",
            $refuses,
            ifDrawn: $notDrawn ? $never : null,
        );
    }

    /** The file itself: one under an override goes by `./a.twig` ({@see TemplateLayers::canonical()}). */
    private static function file(string $name): string
    {
        return str_starts_with($name, './') ? substr($name, 2) : $name;
    }
}
