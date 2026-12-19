<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/**
 * The content chosen for a theme's zip, as it was read, what it was read from, and the files made of it for the
 * zip: nothing in them is of this site but what may go.
 */
final class ExportedContent
{
    /**
     * @param list<array{uuid: string, locale: string, name: string, label: string, title: ?string, draft: bool,
     *        blocks: list<array<string,mixed>>}> $pages each as published, or its draft, in the order chosen
     * @param array<string, array<string,mixed>> $blocks slug => the block type as the site has it: those chosen,
     *        and those a page or another block uses, which go with it
     * @param array<string,string> $sources what each was read from => the sha256 of what was read: a page's
     *        version or draft, a block's definition, a picture's bytes. Read again, a change shows as another
     *        sha256.
     * @param array<string,string> $files the files made for the zip, by their path in the theme
     *        (`pages/{name}.json`, `blocks/{slug}.json`) => what is in them
     * @param array<string,array{uuid: string, size: int, sha256: string, bytes: \Closure(): ?string}> $pictures
     *        by their path in the theme (`assets/img/…`) => the picture: its file's id, its size and sha256 as
     *        read, and its bytes, read again when the zip is written
     * @param list<array{file: string, place: string, kind: string, what: string, becomes: string}> $notes what
     *        became of each thing of this site that a file depended on
     * @param array<string,list<string>> $usedBy slug => the files that use the block, which therefore goes too
     */
    public function __construct(
        public readonly array $pages,
        public readonly array $blocks,
        public readonly array $sources,
        public readonly array $files = [],
        public readonly array $pictures = [],
        public readonly array $notes = [],
        public readonly array $usedBy = [],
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
