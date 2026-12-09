<?php

declare(strict_types=1);

namespace Thallo\Contracts\Style;

/**
 * Asks the renderer whether a block type's CURRENT template honours a style declaration it is
 * about to be given. A stored template that does not style a declared target refuses to load (the
 * template lint), so a declaration saved over such a template would break the block on every page
 * that uses it; whoever saves the declaration asks first and refuses with what to add.
 *
 * Optional: with no renderer bound nothing renders, and there is nothing to break.
 */
interface BlockTemplateTargetCheck
{
    /**
     * @return list<string> what the block's template would violate under `$targets`; empty when it
     *         honours them, or when the block has no template yet (the lint will hold the template
     *         to the declaration when it is written)
     */
    public function problems(string $blockSlug, StyleTargets $targets): array;

    /**
     * Which of the block's targets and parts the template the active theme renders it with can
     * carry custom lengths (custom style values spec §3.6): `supported` when every element drawing
     * one writes it through `style_element()`, `unsupported` when one does not. A part the block's
     * children draw is decided by `$childSlugs`' templates. Targets holding no custom-capable path,
     * and those nothing draws, are in neither list.
     *
     * @param list<string> $childSlugs the block types its blocks fields hold
     * @return array{supported: list<string>, unsupported: list<string>}
     */
    public function customTargets(string $blockSlug, StyleTargets $targets, array $childSlugs = []): array;
}
