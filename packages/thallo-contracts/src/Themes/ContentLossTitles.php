<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

use Symfony\Component\HttpFoundation\Request;

/** What a place is called, and where it is edited, for those who may read content in its workspace. */
interface ContentLossTitles
{
    /**
     * Worked out for this request and never to be stored: the next one may be somebody else's.
     *
     * @return ContentLoss the same, with `title` and `link` in the rows of every workspace in which the user
     *         may view content; elsewhere they are null. `link` is a path in the admin, and null for a saved
     *         section, which has no page of its own
     */
    public function for(ContentLoss $loss, Request $request): ContentLoss;
}
