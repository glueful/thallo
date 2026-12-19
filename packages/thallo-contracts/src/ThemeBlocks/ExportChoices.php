<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/** What may be put into a theme's zip, as one request may see it. */
final class ExportChoices
{
    /**
     * @param list<array{uuid: string, title: ?string, locale: string, draft: bool}> $pages built from blocks, as
     *        published, or as the draft where the page never was published in that language
     * @param list<array{slug: string, label: string}> $blocks the site's own, never Thallo's or an extension's
     * @param int $more how many pages are not in the list
     * @param bool $mayChoose whether the request may put content into a zip at all; false: no step to choose in
     */
    public function __construct(
        public readonly array $pages,
        public readonly array $blocks,
        public readonly int $more = 0,
        public readonly bool $mayChoose = true,
    ) {
    }

    /** For a request that may not read the workspace's content. */
    public static function none(): self
    {
        return new self([], [], 0, false);
    }
}
