<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Contracts\Themes\ThemeBlockLoss;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * Compares the block templates a workspace has before and after a change of theme, or of a theme's files.
 * It reads files, the choice, the block types and the template edits, and never content. The edits are read
 * only for blocks that no file draws afterwards, because this runs at every save of the theme.
 *
 * A block whose type was deleted can still be in the content, and is drawn as long as there is a template. So a
 * template that goes counts also where no block type has its name.
 *
 * A theme is compared under the name the site has for it, to the letter: its edits are found by that.
 */
final class TemplateBlockLoss implements ThemeBlockLoss
{
    /** How many workspaces' edits are in memory at once: an edit can be large. */
    private const WORKSPACES = 50;

    /** @param \Closure(): string $workspace the uuid of the one in context; '' on a single site */
    public function __construct(
        private readonly ThemeUsage $usage,
        private readonly ThemeResolver $themes,
        private readonly BlockTemplates $templates,
        private readonly \Closure $workspace,
        /** For the fields of inner blocks that a new version of a theme drops; without, none are looked for. */
        private readonly ?ThemePartsReader $parts = null,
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
        $beforeDir = $this->dirOf($before);
        $afterDir = $this->dirOf($after);
        $slugs = array_values(array_unique([
            ...$this->usage->blockTypes($workspace)[$workspace] ?? [],
            ...$this->templates->named($beforeDir),
            ...$this->usage->editedBlocks([$before], [$workspace])[$workspace][$before] ?? [],
        ]));
        $gone = array_values(array_diff($slugs, $this->templates->of($afterDir, [], $slugs)));
        $edits = $this->usage->blockEdits([$before, $after], $gone, [$workspace])[$workspace] ?? [];
        return $this->lost($gone, $edits, [$before, $beforeDir], [$after, $afterDir]);
    }

    /**
     * Asked before the change, while the theme still has the files it had.
     *
     * @param string $name the theme that changes
     * @param ?string $dirAfter the folder that holds its theme.json afterwards; null = it is gone or does not
     *        work, and the workspace gets what is served instead
     * @param list<WorkspaceEffect> $effects what the change does ({@see ThemeUsage::effects()})
     * @param bool $hasBlocks false = the theme does not get the templates of blocks that this folder has
     * @return array<string,list<string>> workspace uuid ('' on a single site) => the slugs of the blocks that it
     *         draws now and would not then, sorted; only the workspaces that lose any. One without a block type
     *         is left out where the workspace is not active: nobody can look whether it is used there. Where the
     *         theme stays and its new files no longer declare a field of inner blocks of one of its blocks,
     *         `slug.field` stands for the blocks in that field (spec: "counts like a lost template")
     */
    public function onChange(string $name, ?string $dirAfter, array $effects, bool $hasBlocks = true): array
    {
        $slugs = $effects === [] ? [] : $this->usage->blockTypes();
        $changes = $named = [];
        foreach ($effects as $effect) {
            $choice = $effect->workspace->choice;
            // The effect has the changing theme by the name it was asked about, not by the workspace's.
            $before = $this->usage->inEffect($choice);
            $after = $this->usage->inEffect($choice, $name, $dirAfter !== null);
            $afterDir = match (true) {
                $dirAfter === null || !$this->themes->means($after, $name) => $this->dirOf($after),
                $hasBlocks => $dirAfter,
                default => null, // what is below every theme, as for the default one
            };
            $changes[(string) $effect->workspace->uuid] = [[$before, $this->dirOf($before)], [$after, $afterDir]];
        }
        $active = [];
        foreach ($effects as $effect) {
            $effect->workspace->active && $active[] = (string) $effect->workspace->uuid;
        }
        $edited = $this->usage->editedBlocks(
            array_values(array_unique(array_map(static fn (string $of): string => $changes[$of][0][0], $active))),
            $active,
        );
        foreach ($active as $workspace) {
            [$before, $beforeDir] = $changes[$workspace][0];
            $named[(string) $beforeDir] ??= $this->templates->named($beforeDir);
            $slugs[$workspace] = array_values(array_unique([
                ...$slugs[$workspace] ?? [],
                ...$named[(string) $beforeDir],
                ...$edited[$workspace][$before] ?? [],
            ]));
        }
        $every = array_values(array_unique(array_merge(...array_values($slugs))));
        $drawnByFiles = $gone = [];
        foreach ($changes as $workspace => [$before, [$after, $afterDir]]) {
            $drawnByFiles[(string) $afterDir] ??= $this->templates->of($afterDir, [], $every);
            $undrawn = array_values(array_diff($slugs[$workspace] ?? [], $drawnByFiles[(string) $afterDir]));
            if ($undrawn !== []) {
                $gone[$workspace] = [$undrawn, $before, [$after, $afterDir]];
            }
        }
        $lost = $this->droppedFields($name, $changes, $active, $gone, $edited);
        // Many at once: there may be hundreds of workspaces, and everybody who publishes may be waiting.
        foreach (array_chunk($gone, self::WORKSPACES, true) as $some) {
            $themes = [...array_column(array_column($some, 1), 0), ...array_column(array_column($some, 2), 0)];
            $edits = $this->usage->blockEdits(
                array_values(array_unique($themes)),
                array_values(array_unique(array_merge(...array_column($some, 0)))),
                array_map('strval', array_keys($some)),
            );
            foreach ($some as $workspace => [$undrawn, $before, $after]) {
                $missing = $this->lost($undrawn, $edits[$workspace] ?? [], $before, $after);
                if ($missing !== []) {
                    $lost[$workspace] = array_values(array_unique([...$missing, ...$lost[$workspace] ?? []]));
                    sort($lost[$workspace]);
                }
            }
        }
        return $lost;
    }

    /**
     * The fields of inner blocks that the theme's blocks have now and its new files no longer declare, where the
     * workspace keeps the theme and the block is still drawn by the theme's file. A block the workspace edited
     * in the Theme editor keeps its edit, which draws what it drew. Only active workspaces are looked at, as
     * for the edits: nobody can look what an inactive one holds.
     *
     * @param array<string,array{array{string,?string},array{string,?string}}> $changes
     * @param list<string> $active
     * @param array<string,array{list<string>,mixed,mixed}> $gone
     * @param array<string,array<string,list<string>>> $edited workspace => theme => the blocks it edited
     * @return array<string,list<string>> workspace => `slug.field`, sorted
     */
    private function droppedFields(string $name, array $changes, array $active, array $gone, array $edited): array
    {
        if ($this->parts === null) {
            return [];
        }
        $dropped = $found = [];
        foreach ($active as $workspace) {
            [[$before, $beforeDir], [$after, $afterDir]] = $changes[$workspace];
            if (
                $beforeDir === null || $afterDir === null || $beforeDir === $afterDir
                || !$this->themes->means($before, $name) || !$this->themes->means($after, $name)
            ) {
                continue;
            }
            $dropped[$beforeDir . "\0" . $afterDir] ??= $this->dropped($beforeDir, $afterDir);
            $skip = [...$gone[$workspace][0] ?? [], ...$edited[$workspace][$before] ?? []];
            $fields = array_values(array_filter(
                $dropped[$beforeDir . "\0" . $afterDir],
                static fn (string $field): bool => !in_array(strstr($field, '.', true), $skip, true),
            ));
            if ($fields !== []) {
                $found[$workspace] = $fields;
            }
        }
        return $found;
    }

    /**
     * Where nobody can say whether the new files keep a field, as for a template, it is asked about: a block
     * file of the new version that cannot be read keeps none of its fields of inner blocks.
     *
     * @return list<string> `slug.field`, sorted
     */
    private function dropped(string $beforeDir, string $afterDir): array
    {
        try {
            $before = $this->parts?->read($beforeDir)->blocks ?? [];
        } catch (\Throwable) {
            return []; // nothing to compare with: what the site has now cannot be said
        }
        try {
            $parts = $this->parts?->read($afterDir);
            $after = $parts->blocks ?? [];
            $unread = array_column($parts->problems ?? [], 'file');
        } catch (\Throwable) {
            [$after, $unread] = [[], null]; // null: no file of it could be read
        }
        $dropped = [];
        foreach ($before as $slug => $block) {
            if (!isset($after[$slug]) && $unread !== null && !in_array("blocks/{$slug}.json", $unread, true)) {
                continue; // a block it no longer brings keeps what it is; its template says what is drawn
            }
            $kept = isset($after[$slug]) ? array_column($after[$slug]->fields, 'type', 'name') : [];
            foreach ($block->fields as $field) {
                if (($field['type'] ?? null) === 'blocks' && !isset($kept[$field['name']])) {
                    $dropped[] = "{$slug}.{$field['name']}";
                }
            }
        }
        sort($dropped);
        return $dropped;
    }

    /**
     * @param list<string> $slugs blocks that no file draws afterwards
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
