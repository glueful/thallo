<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/** Which blocks the theme in effect in a workspace has no template for. */
interface UndrawnBlocks
{
    /**
     * @return list<array{uuid: string, name: string, active: bool}> every workspace; not active = suspended or in
     *         the trash. A site without workspaces is one with the uuid ''
     */
    public function workspaces(): array;

    /**
     * By their templates alone: whether any content has such a block is not looked at. An edit in the Theme editor
     * that only the site itself can judge counts as a template.
     *
     * @param string $workspace its uuid; '' on a single site
     * @param list<string> $slugs any blocks, whether or not there is a block type for them
     * @return ?list<string> those of them that are not drawn there, sorted; null where the theme in effect cannot be
     *         read, so that it cannot be told
     */
    public function among(string $workspace, array $slugs): ?array;
}
