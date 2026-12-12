<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\Themes\ThemeActivationCheck;
use Thallo\Render\ThemeConfigError;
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
        $edits = $this->templates(
            fn (): array => $this->usage->overrideSources($name, ($this->workspace)(), $name),
        );
        try {
            $dir = $edits === [] ? null : $this->themes->resolve($name)?->dir;
        } catch (ThemeConfigError) {
            $dir = null;
        }
        if ($dir === null) {
            return [];
        }
        $layers = $this->layers($dir, $name);
        return array_map(
            static fn (ThemeProblem $problem): string => "\"{$problem->file}\" (line {$problem->line}) "
                . ($problem->missing !== null
                    ? "needs \"{$problem->missing}\", which the theme does not have"
                    : rtrim($problem->message, '.')),
            array_values(array_filter(
                $this->added($layers, $edits),
                static fn (ThemeProblem $problem): bool => $problem->refuses,
            )),
        );
    }

    /**
     * The files that a change to a theme will put under its name, with the edits of every workspace that
     * has some for it.
     *
     * @param string $dir the folder that holds theme.json
     * @param list<WorkspaceEffect> $effects what the change does ({@see ThemeUsage::effects()})
     * @return list<OverrideConflict>
     */
    public function against(string $dir, string $name, array $effects): array
    {
        $endsOnIt = [];
        foreach ($effects as $effect) {
            if ($effect->after === $name) {
                $endsOnIt[(string) $effect->workspace->uuid] = true;
            }
        }
        $layers = $this->layers($dir, $name);
        $conflicts = [];
        foreach ($this->usage->overriding($name) as $workspace) {
            $uuid = (string) $workspace->uuid;
            $edits = $this->templates(fn (): array => $this->usage->overrideSources($name, $uuid));
            foreach ($edits === [] ? [] : $this->added($layers, $edits) as $problem) {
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
     * @return list<ThemeProblem> what is wrong with them and not without them
     */
    private function added(TemplateLayers $layers, array $edits): array
    {
        $with = $this->wrongIn($layers->withOverrides($edits));
        // Reading every template takes a moment, and mostly there is nothing to take away from.
        $without = $with === [] ? [] : $this->wrongIn($layers);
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
    private function wrongIn(TemplateLayers $layers): array
    {
        $problems = [];
        foreach (($this->graph)()->problems($layers) as $problem) {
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
