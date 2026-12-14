<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Render\Themes\Store\ThemeRecord;

/**
 * The revision in the URL of a theme's file: the one the page that links it was rendered with.
 *
 * It is in the path, `~{theme}/{revision}/{file}`, so that what the file itself links by a relative
 * address, a picture in a stylesheet or a module in a script, is asked for of the same version. The
 * gallery's screenshot links nothing and has it in its query, as `r`.
 */
final class AssetRevision
{
    /** What stands before a file's path, under whatever address the theme's files are served at. */
    public static function segment(string $theme, string $revision): string
    {
        return "~{$theme}/{$revision}";
    }

    /**
     * The parts of a path that has a segment's form. Whether it is one is for the theme's record to
     * say: a theme may have a folder of such a name.
     *
     * @return ?array{theme: string, revision: string, file: string}
     */
    public static function split(string $path): ?array
    {
        $isForm = preg_match('#\A~([^/]+)/([^/]+)/(.*)\z#s', $path, $m) === 1
            && ThemeRecord::isName($m[1])
            && ThemeRecord::isId($m[2]);
        return $isForm ? ['theme' => $m[1], 'revision' => $m[2], 'file' => $m[3]] : null;
    }

    /** The `r` of a query: null when there is none. One that cannot be a revision is found by nobody. */
    public static function ofQuery(Request $request): ?string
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
