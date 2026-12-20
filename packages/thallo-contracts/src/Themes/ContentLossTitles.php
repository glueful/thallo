<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

use Symfony\Component\HttpFoundation\Request;

/** Which places a user may be told of, what they are called and where they are edited. */
interface ContentLossTitles
{
    /**
     * Worked out for this request and never to be stored: the next one may be somebody else's.
     *
     * @return ContentLoss the same, without any row of a workspace in which the user may not view content. The
     *         rows that stay have a `title` and a `link`, which is a path in the admin, and null for a saved
     *         section, which has no page of its own. One of another workspace has that one's name, and no link:
     *         the admin would open it in the workspace it is in
     */
    public function for(ContentLoss $loss, Request $request): ContentLoss;

    /** For whoever sits at the server's own terminal, and can read all of it anyway: every row is as above. */
    public function forTerminal(ContentLoss $loss): ContentLoss;
}
