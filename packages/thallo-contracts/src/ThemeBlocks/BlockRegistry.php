<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

interface BlockRegistry
{
    /**
     * Read only. Pass restore for an older version, restoreDeclined for a deliberate re-selection.
     * Keep the entire result for write(), including its comparison mark.
     * The published-page counts in lacking are advisory. The writer does not refresh or compare them.
     * @return array{plans:list<BlockPlan>,conflicts:list<BlockConflict>,lacking:array<string,int>,
     *     mark:string,needsWrite:bool,restoreDeclined:bool,restore:bool}
     */
    public function plan(string $theme, ThemeParts $parts, bool $restoreDeclined, bool $restore = false): array;

    /** In the caller's transaction. @throws BlocksChangedMeanwhile */
    public function write(string $theme, ThemeParts $parts, array $plan): void;

    /** Includes blocks the owner deleted. */
    public function knows(string $theme): bool;

    /**
     * @param list<array<string,mixed>> $fields
     * @return list<array<string,mixed>> Fields with the defaults the site would store.
     * @throws \InvalidArgumentException
     */
    public function assertFields(array $fields): array;

    /**
     * Built-in and installed pack names, including switched-off packs. Given a theme, those it already brought to
     * this workspace are left out: a pack that came later with the name leaves the stored block as it is, and the
     * theme keeps its other blocks (the doctor names the clash).
     *
     * @return list<string>
     */
    public function reservedSlugs(?string $theme = null): array;

    /**
     * Validate each page against one snapshot of the types another site would have.
     * @param array<string,BlockDefinition> $blocks
     * Pass the blocks, missing capability ids and whether any of those packs are uninstalled.
     * @return \Closure(array,list<string>,bool): array<string,string> Errors by field path, as for a draft save.
     */
    public function pageValidator(array $blocks): \Closure;
}
