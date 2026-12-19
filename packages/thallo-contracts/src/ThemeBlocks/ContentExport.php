<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

use Symfony\Component\HttpFoundation\Request;

/**
 * The workspace's own content that may go into a theme's zip: its pages and the blocks the site made. It is the
 * workspace's content, so it takes the right that opens it elsewhere in the admin, `content.view`, asked of the
 * request for every page and block, on every call. What may not be read is as if it were not there.
 */
interface ContentExport
{
    /** What may be chosen for this theme; nothing at all without the right. */
    public function choices(Request $request, string $theme): ExportChoices;

    /**
     * Everything chosen, as it is now, with what each was read from.
     *
     * @throws NothingToExport for a page or block that is not there, or may not be read by this request
     */
    public function read(Request $request, string $theme, ExportSelection $selection): ExportedContent;
}
