<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** The `r` in a theme file's URL: the revision the page that links it was rendered with. */
final class AssetRevision
{
    /** Null when the URL names none. One that cannot be a revision is returned as it is, and found by nobody. */
    public static function of(Request $request): ?string
    {
        $revision = $request->query->all()['r'] ?? '';
        return match (true) {
            $revision === '' => null,
            is_string($revision) => $revision,
            default => '[]',
        };
    }

    /** A revision nobody knows may be one this server has yet to see, so no cache keeps the answer. */
    public static function unkept(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
}
