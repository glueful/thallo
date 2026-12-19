<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/** The content chosen for a theme's zip, as it was read, and what it was read from. */
final class ExportedContent
{
    /**
     * @param list<array{uuid: string, locale: string, name: string, label: string, title: ?string, draft: bool,
     *        blocks: list<array<string,mixed>>}> $pages each as published, or its draft, in the order chosen
     * @param array<string, array<string,mixed>> $blocks slug => the block type as the site has it
     * @param array<string,string> $sources what each was read from => the sha256 of what was read: a page's
     *        version or draft, a block's definition. Read again, a change shows as another sha256.
     */
    public function __construct(
        public readonly array $pages,
        public readonly array $blocks,
        public readonly array $sources,
    ) {
    }

    /**
     * What is not as it was.
     *
     * @param array<string,string> $before the sources of an earlier read
     * @return list<string> the sources that changed, came or went, sorted
     */
    public function changedSince(array $before): array
    {
        $changed = array_keys(array_diff_assoc($this->sources, $before) + array_diff_assoc($before, $this->sources));
        sort($changed, SORT_STRING);
        return $changed;
    }
}
