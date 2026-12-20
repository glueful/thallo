<?php

declare(strict_types=1);

namespace Thallo\Render\Http\Controllers;

use Symfony\Component\HttpFoundation\Response;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Check\ThemePartsCheck;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeFolderOnDisk;
use Thallo\Render\Themes\ThemeGallery;

/**
 * `GET /_thallo/theme-page-preview/{theme}/{page}`: the picture on a starter page's card in the Templates
 * library. Public, because an `<img>` carries neither the admin's token nor the workspace it edits, and the
 * address names the theme for the same reason: `/theme-assets` serves the theme of the workspace the address
 * belongs to. It is the one file the page names as its `preview`, of a theme the gallery offers; the request
 * names no path.
 */
final class ThemePagePreviewController
{
    public function __construct(
        private readonly ThemeGallery $gallery,
        private readonly ThemeResolver $themes,
        private readonly ThemePartsReader $reader,
    ) {
    }

    #[\Glueful\Routing\Attributes\ApiOperation(
        summary: 'The picture of a theme\'s starter page in the Templates library (an image, not an API endpoint)',
        tags: ['Default'],
    )]
    public function serve(string $theme, string $page): Response
    {
        try {
            $dir = $this->gallery->card($theme) === null ? null : $this->themes->resolve($theme)?->dir;
        } catch (ThemeConfigError) {
            $dir = null;
        }
        // The page's own file alone: a request from anybody never reads the rest of the theme.
        $file = $dir === null ? null : (new ThemeFolderOnDisk($theme, $dir, $this->reader))->previewFile($page);
        if ($file === null) {
            // Not kept: the theme or its page may be there a moment later.
            return new Response('Not Found', 404, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }
        return new Response((string) file_get_contents($file), 200, [
            'Content-Type' => ThemePartsCheck::PICTURES[strtolower(pathinfo($file, PATHINFO_EXTENSION))],
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
