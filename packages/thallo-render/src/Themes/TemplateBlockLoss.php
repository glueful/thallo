<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\Themes\ThemeBlockLoss;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * Compares the block templates a workspace has before and after a change of theme, or of a theme's files.
 * It reads files, the choice, the block types and the template edits, and never content. The edits are read
 * only for blocks that no file draws afterwards, because this runs at every save of the theme.
 *
 * A theme is compared under the name the site has for it, to the letter: its edits are found by that.
 */
final class TemplateBlockLoss implements ThemeBlockLoss
{
    /** @param \Closure(): string $workspace the uuid of the one in context; '' on a single site */
    public function __construct(
        private readonly ThemeUsage $usage,
        private readonly ThemeResolver $themes,
        private readonly BlockTemplates $templates,
        private readonly \Closure $workspace,
    ) {
    }

    public function onChoosing(string $theme): array
    {
        $workspace = ($this->workspace)();
        $before = $this->usage->inEffect($this->usage->choiceOf($workspace));
        $after = $this->usage->inEffect($theme);
        if ($before === $after) {
            return [];
        }
        $slugs = $this->usage->blockTypes($workspace)[$workspace] ?? [];
        $afterDir = $this->dirOf($after);
        $gone = array_values(array_diff($slugs, $this->templates->of($afterDir, [], $slugs)));
        $edits = $this->usage->blockEdits([$before, $after], $gone, $workspace)[$workspace] ?? [];
        return $this->lost($gone, $edits, [$before, $this->dirOf($before)], [$after, $afterDir]);
    }

    /**
     * Asked before the change, while the theme still has the files it had.
     *
     * @param string $name the theme that changes
     * @param ?string $dirAfter the folder that holds its theme.json afterwards; null = it is gone or does not
     *        work, and the workspace gets what is served instead
     * @param list<WorkspaceEffect> $effects what the change does ({@see ThemeUsage::effects()})
     * @param bool $hasBlocks false = the theme does not get the templates of blocks that this folder has
     * @return array<string,list<string>> workspace uuid ('' on a single site) => the slugs of its block types
     *         that it draws now and would not then, sorted; only the workspaces that lose any
     */
    public function onChange(string $name, ?string $dirAfter, array $effects, bool $hasBlocks = true): array
    {
        $slugs = $effects === [] ? [] : $this->usage->blockTypes();
        $every = array_values(array_unique(array_merge(...array_values($slugs))));
        $drawnByFiles = [];
        $gone = [];
        foreach ($effects as $effect) {
            $workspace = (string) $effect->workspace->uuid;
            $choice = $effect->workspace->choice;
            // The effect has the changing theme by the name it was asked about, not by the workspace's.
            $before = $this->usage->inEffect($choice);
            $after = $this->usage->inEffect($choice, $name, $dirAfter !== null);
            $afterDir = match (true) {
                $dirAfter === null || !$this->themes->means($after, $name) => $this->dirOf($after),
                $hasBlocks => $dirAfter,
                default => null, // what is below every theme, as for the default one
            };
            $drawnByFiles[(string) $afterDir] ??= $this->templates->of($afterDir, [], $every);
            $undrawn = array_values(array_diff($slugs[$workspace] ?? [], $drawnByFiles[(string) $afterDir]));
            if ($undrawn !== []) {
                $gone[$workspace] = [$undrawn, [$before, $this->dirOf($before)], [$after, $afterDir]];
            }
        }
        // All of them at once: there may be hundreds of workspaces, and everybody who publishes may be waiting.
        $themes = [...array_column(array_column($gone, 1), 0), ...array_column(array_column($gone, 2), 0)];
        $edits = $this->usage->blockEdits(
            array_values(array_unique($themes)),
            array_values(array_unique(array_merge(...array_column($gone, 0)))),
        );
        $lost = [];
        foreach ($gone as $workspace => [$undrawn, $before, $after]) {
            $missing = $this->lost($undrawn, $edits[$workspace] ?? [], $before, $after);
            if ($missing !== []) {
                $lost[$workspace] = $missing;
            }
        }
        return $lost;
    }

    /**
     * @param list<string> $slugs block types that no file draws afterwards
     * @param array<string,array<string,string>> $edits the workspace's, theme => path => source
     * @param array{string, ?string} $before the theme's name and folder
     * @param array{string, ?string} $after
     * @return list<string>
     */
    private function lost(array $slugs, array $edits, array $before, array $after): array
    {
        // Where nobody can say whether a block has a template, it has one before and none after, so it is asked about.
        $slugs = $this->drawn($slugs, $edits, $before, true);
        return array_values(array_diff($slugs, $this->drawn($slugs, $edits, $after, false)));
    }

    /**
     * @param list<string> $slugs
     * @param array<string,array<string,string>> $edits {@see lost()}
     * @param array{string, ?string} $theme its name and folder
     * @return list<string> those of them that the workspace draws with it, sorted
     */
    private function drawn(array $slugs, array $edits, array $theme, bool $ifInDoubt): array
    {
        [$name, $dir] = $theme;
        return $slugs === [] ? [] : $this->templates->of($dir, $edits[$name] ?? [], $slugs, $ifInDoubt);
    }

    /** Null for the default theme, and for a RENDER_THEME whose record is broken: nobody knows what it has. */
    private function dirOf(string $name): ?string
    {
        try {
            return $name === 'default' ? null : $this->themes->resolve($name)?->dir;
        } catch (ThemeConfigError) {
            return null;
        }
    }
}
