<?php

declare(strict_types=1);

namespace Thallo\Render;

use Thallo\Render\Templates\DatabaseTemplateLoader;
use Thallo\Render\Templates\RenderTemplateLoader;
use Thallo\Render\Twig\RenderDepthExtension;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Builds the render Twig environment: active-theme-first loader (per-template fallback
 * to the pack default), autoescape html, filesystem compile cache with auto_reload
 * (recompiles on template mtime change — zero-friction theme development). A theme with a record
 * has a cache of its own for each revision: an older version's files are not newer than the compiled.
 */
final class TwigFactory
{
    public function __construct(
        private readonly ThemeLocator $themes,
        private readonly RenderContextExtension $extension,
        private readonly string $cacheDir,
        // DB-edited templates (spec §3): when present, overrides load DB-first through
        // the pack composite. Null = pure filesystem, byte-identical to pre-feature.
        private readonly ?DatabaseTemplateLoader $dbTemplates = null,
    ) {
    }

    public function environment(): Environment
    {
        $paths = $this->themes->activePaths();
        $fs = new FilesystemLoader($paths['templates']);
        $twig = new Environment(
            $this->dbTemplates === null ? $fs : new RenderTemplateLoader($this->dbTemplates, $fs),
            [
                'autoescape' => 'html',
                'cache' => rtrim($this->cacheDir, '/') . '/' . $this->themes->cacheName(),
                'auto_reload' => true,
                'strict_variables' => false,
            ],
        );
        // Layered delivery (visual builder spec §2.3): the extension names this environment's
        // theme artifact; the render re-binds per request (preview themes included).
        $this->extension->bindTheme($this->themes);
        $twig->addExtension($this->extension);
        $twig->addExtension(new RenderDepthExtension());
        return $twig;
    }
}
