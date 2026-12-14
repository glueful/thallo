<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\Themes\ThemeActivationCheck;
use Thallo\Render\Templates\TemplateLimits;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Check\CheckTime;
use Thallo\Render\Themes\Check\CheckTookTooLong;
use Thallo\Render\Themes\Check\TemplateGraph;
use Thallo\Render\Themes\Check\TemplateLayers;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * A theme's files with the templates edited in the Theme editor on top, as the site renders them: an
 * edit may need a partial that the files do not have. Only what the edits add is reported; what is
 * wrong without them is {@see \Thallo\Render\Themes\Check\ThemeCheck}'s.
 */
final class OverrideCheck implements ThemeActivationCheck
{
    /**
     * @param \Closure(): TemplateGraph $graph built only where there are edits to check
     * @param list<string> $contributedTemplateDirs the active packs' templates folders, in order
     * @param string $defaultThemeDir the shipped default theme's folder
     * @param \Closure(): string $workspace the uuid of the one in context; '' on a single site
     * @param bool $areRendered whether the site renders edits at all (RENDER_DB_TEMPLATES)
     * @param array<string,string> $switchedOff templates folder => the installed pack that is off
     * @param ?TemplateLinter $linter says which edits the site draws; null = all of them
     */
    public function __construct(
        private readonly ThemeUsage $usage,
        private readonly ThemeResolver $themes,
        private readonly \Closure $graph,
        private readonly array $contributedTemplateDirs,
        private readonly string $defaultThemeDir,
        private readonly \Closure $workspace,
        private readonly bool $areRendered = true,
        private readonly array $switchedOff = [],
        private readonly ?TemplateLinter $linter = null,
    ) {
    }

    public function inEffect(string $choice): string
    {
        return $this->usage->inEffect($choice);
    }

    /**
     * The edits that count are the ones saved under the name the theme will have on the site, to the
     * letter. A theme that is not there, or whose record is broken, has nothing to check them with.
     */
    public function problems(string $theme): array
    {
        $name = $this->usage->inEffect($theme);
        $edits = $this->drawn($this->templates(
            fn (): array => $this->usage->overrideSources($name, ($this->workspace)(), $name),
        ));
        try {
            $dir = $edits === [] ? null : $this->themes->resolve($name)?->dir;
        } catch (ThemeConfigError) {
            $dir = null;
        }
        if ($dir === null) {
            return [];
        }
        $layers = $this->layers($dir, $name);
        $without = null;
        return array_map(
            static fn (ThemeProblem $problem): string => "\"{$problem->file}\" (line {$problem->line}) "
                . ($problem->missing !== null
                    ? "needs \"{$problem->missing}\", which the theme does not have"
                    : rtrim($problem->message, '.')),
            array_values(array_filter(
                $this->added(($this->graph)(), $layers, $edits, $without),
                static fn (ThemeProblem $problem): bool => $problem->refuses,
            )),
        );
    }

    /**
     * The files that a change to a theme will put under its name, with the edits of every workspace that
     * has some for it.
     *
     * With a limit, the workspaces that end on the theme come first, because only what is found there can
     * refuse the change. One of them that there is no time for refuses it as well: nobody can say that it
     * works. Any other is one warning: choosing the theme there checks its edits again.
     *
     * @param string $dir the folder that holds theme.json
     * @param list<WorkspaceEffect> $effects what the change does ({@see ThemeUsage::effects()})
     * @param ?CheckTime $time null = no limit
     * @return list<OverrideConflict>
     */
    public function against(string $dir, string $name, array $effects, ?CheckTime $time = null): array
    {
        $endsOnIt = [];
        foreach ($effects as $effect) {
            if ($effect->after === $name) {
                $endsOnIt[(string) $effect->workspace->uuid] = true;
            }
        }
        $workspaces = $this->usage->overriding($name);
        usort($workspaces, static fn (WorkspaceUse $a, WorkspaceUse $b): int
            => isset($endsOnIt[(string) $b->uuid]) <=> isset($endsOnIt[(string) $a->uuid]));
        $layers = $this->layers($dir, $name);
        $graph = null;
        $without = null;
        $conflicts = [];
        foreach ($workspaces as $workspace) {
            $uuid = (string) $workspace->uuid;
            $edits = $this->templates(fn (): array => $this->usage->overrideSources($name, $uuid));
            if ($edits === []) {
                continue;
            }
            try {
                $drawn = $this->drawn($edits, $time);
                if ($drawn === []) {
                    continue;
                }
                $graph ??= ($this->graph)()->remembering();
                $problems = $this->added($graph, $layers, $drawn, $without, $time);
            } catch (CheckTookTooLong) {
                $problems = [new ThemeProblem(
                    (string) array_key_first($edits),
                    1,
                    isset($endsOnIt[$uuid])
                        ? 'could not be checked, nor could every other edit here, because the check ran out of '
                            . 'time. The theme would go live with them at once.'
                        : 'was not checked, nor was any other edit here, because the check ran out of time. '
                            . 'They are checked when the theme is chosen.',
                    isset($endsOnIt[$uuid]),
                )];
            }
            foreach ($problems as $problem) {
                $conflicts[] = new OverrideConflict(
                    $workspace,
                    $problem,
                    $problem->refuses && isset($endsOnIt[$uuid]),
                );
            }
        }
        return $conflicts;
    }

    /**
     * Those the site renders: custom.css is kept with the templates and is not one.
     *
     * @param \Closure(): array<string,string> $read path => source
     * @return array<string,string>
     */
    private function templates(\Closure $read): array
    {
        if (!$this->areRendered) {
            return [];
        }
        $isTemplate = static fn (string $path): bool => str_ends_with($path, '.twig');
        return array_filter($read(), $isTemplate, ARRAY_FILTER_USE_KEY);
    }

    /**
     * Without those that the template rules refuse by now: the site draws the theme's own file in place of
     * such an edit, or has no such template ({@see \Thallo\Render\Templates\DatabaseTemplateLoader}). One
     * over a limit is not read, which could end PHP, and counts as drawn.
     *
     * @param array<string,string> $edits path => source
     * @return array<string,string>
     * @throws CheckTookTooLong
     */
    private function drawn(array $edits, ?CheckTime $time = null): array
    {
        $drawn = [];
        foreach ($edits as $path => $source) {
            $time?->look();
            $isDrawn = $this->linter === null
                || TemplateLimits::problems($source) !== []
                || $this->linter->lintPolicy($source, (string) $path) === [];
            if ($isDrawn) {
                $drawn[$path] = $source;
            }
        }
        return $drawn;
    }

    private function layers(string $dir, string $name): TemplateLayers
    {
        return new TemplateLayers(
            $name === 'default' ? null : $dir . '/templates',
            $this->contributedTemplateDirs,
            $this->defaultThemeDir . '/templates',
            switchedOff: $this->switchedOff,
        );
    }

    /**
     * @param array<string,string> $edits path => source
     * @param ?array<string,ThemeProblem> $without what is wrong without any; null = not looked at yet
     * @return list<ThemeProblem> what is wrong with them and not without them
     */
    private function added(
        TemplateGraph $graph,
        TemplateLayers $layers,
        array $edits,
        ?array &$without,
        ?CheckTime $time = null,
    ): array {
        $with = self::wrongIn($graph, $layers->withOverrides($edits), $time);
        if ($with === []) {
            return []; // mostly so, and reading every template takes a moment
        }
        $without ??= self::wrongIn($graph, $layers, $time);
        // A fault that was only a notice without them is theirs, but not a circle that is there anyway,
        // whatever they do to the templates that keep it from being drawn.
        return array_values(array_filter(
            $with,
            static fn (ThemeProblem $problem, string $key): bool
                => $problem->ifDrawn === null && (!isset($without[$key])
                    || ($problem->refuses && !$without[$key]->refuses && $without[$key]->ifDrawn === null)),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * By file and message, not by line: an edit of a file that has the fault already only moves it.
     *
     * @return array<string,ThemeProblem> those that stop a page, and of the notices only what a
     *         switched-off pack would supply and a circle that nothing draws, by what it would say if drawn
     */
    private static function wrongIn(TemplateGraph $graph, TemplateLayers $layers, ?CheckTime $time): array
    {
        $problems = [];
        foreach ($graph->problems($layers, $time) as $problem) {
            if ($problem->refuses || $problem->pack !== null || $problem->ifDrawn !== null) {
                $key = "{$problem->file}:" . ($problem->ifDrawn ?? $problem->message);
                if (!isset($problems[$key]) || ($problem->refuses && !$problems[$key]->refuses)) {
                    $problems[$key] = $problem;
                }
            }
        }
        return $problems;
    }
}
