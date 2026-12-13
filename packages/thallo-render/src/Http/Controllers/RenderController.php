<?php

declare(strict_types=1);

namespace Thallo\Render\Http\Controllers;

use Thallo\Render\Regions\RegionSessionReader;
use Glueful\Bootstrap\ApplicationContext;
use Glueful\Http\Response as ApiResponse;
use Thallo\Contracts\Delivery\EntryTargetResolver;
use Thallo\Contracts\Settings\AdminUrlProvider;
use Thallo\Contracts\Delivery\FacetCountsReader;
use Thallo\Contracts\Delivery\HomepageEntryProvider;
use Thallo\Contracts\Delivery\PreviewSession;
use Thallo\Contracts\Delivery\PreviewSessionVerifier;
use Thallo\Contracts\Delivery\PublicRouteResolver;
use Thallo\Contracts\Delivery\SeoHeadResolver;
use Thallo\Render\Contribution\RenderContributionRegistry;
use Thallo\Render\HomepageConfigError;
use Thallo\Render\Http\Middleware\PreviewSessionMiddleware;
use Thallo\Render\Http\Middleware\RenderPageCache;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\RenderErrorCache;
use Thallo\Render\ReservedPaths;
use Thallo\Render\Templates\DatabaseTemplateLoader;
use Thallo\Render\Templates\RenderTemplateLoader;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\AssetRevision;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\SiteContext;
use Thallo\Render\TwigFactory;
use Thallo\Tenancy\Cache\TenantCacheSegment;
use Psr\Log\LoggerInterface;
use Thallo\Contracts\Schema\ContentTypeReader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use Thallo\Render\Style\PageStyle;
use Thallo\Render\Style\ThemeStylesheetArtifact;
use Thallo\Render\Style\CompiledStyleArtifacts;
use Thallo\Render\Style\ThemeStylesheetArtifacts;
use Thallo\Render\Cache\RenderCacheHints;

use function config;

/**
 * The render pipeline: reserved-path guard → PublicRouteResolver → template hierarchy →
 * HTML. Raw Symfony responses (never the JSON envelope) EXCEPT reserved paths, which get
 * the framework's standard JSON 404 (byte-compatible with a render-less install). Render
 * exceptions try error.twig once, then a plain-text 500 — never a render loop.
 */
final class RenderController
{
    /**
     * Canvas preview support assets, served by PHP under the proxied /_thallo/ prefix — never at
     * the site root, where a static-file rule (*.css/*.js from disk) answers 404.
     */
    public const PREVIEW_CSS_PATH = '/_thallo/preview.css';
    /**
     * A THEMED preview session's assets — the previewed theme's stylesheets, compiled artifacts
     * and fonts, scoped to the session's token — under the same proxied prefix, for the same
     * reason. They were at the root (`/_preview-assets/…`): `.css` and `.woff2` URLs outside the
     * prefixes docs/production.md has a host hand to PHP, so its static-file rule answered them
     * 404 and a themed preview loaded unstyled.
     */
    public const PREVIEW_ASSETS_PREFIX = '/_thallo/preview-assets';
    public const PREVIEW_BRIDGE_PATH = '/_thallo/preview-bridge.js';

    private ?Environment $twig = null;
    /** The unit of work $twig was built in; a worker's next job may have another theme. */
    private ?int $twigUnit = null;

    public function __construct(
        private readonly ApplicationContext $context,
        private readonly PublicRouteResolver $resolver,
        private readonly TwigFactory $twigFactory,
        private readonly RenderContextExtension $extension,
        private readonly ReservedPaths $reserved,
        private readonly RenderErrorCache $errors,
        private readonly LoggerInterface $logger,
        private readonly ?FacetCountsReader $facetReader = null,
        private readonly ?PreviewSessionVerifier $sessionVerifier = null,
        private readonly ?TemplateRepository $templates = null,
        private readonly ?TemplateLinter $templateLinter = null,
        private readonly ?ThemeLocator $themes = null,
        private readonly ?HomepageEntryProvider $homepage = null,
        /** Preview-bar status/live-path lookup; null = bar shows no status. */
        private readonly ?EntryTargetResolver $targets = null,
        /** Admin base URL (DB setting first); null = config-only fallback. */
        private readonly ?AdminUrlProvider $adminUrlProvider = null,
        private readonly ?TenantCacheSegment $tenantCache = null,
        /**
         * Fix C (Commerce-Slice-2 review): frozen contributed template dirs for the
         * PREVIEW-SESSION ThemeLocator {@see themedEnv()} builds — mirrors
         * RenderServiceProvider::makeThemeLocator()'s boot-theme identical wiring. Null only
         * in a test/minimal-wiring construction; a real boot always binds this (the registry
         * is bound shared and unconditionally — see RenderContributionRegistry's own
         * docblock), and a null value degrades to the pre-Fix-C behavior (no contributed
         * dirs in a themed preview) rather than throwing.
         */
        private readonly ?RenderContributionRegistry $contributions = null,
        /** Composed SEO head data (seo-head spec §3); null = no head tags. */
        private readonly ?SeoHeadResolver $seoHeadResolver = null,
        /** Layered delivery (visual builder spec §2.4): serves theme artifacts by hash. */
        private readonly ?ThemeStylesheetArtifacts $themeArtifacts = null,
        /** The compiled style artifact per theme (visual builder spec §2.4), served by hash. */
        private readonly ?CompiledStyleArtifacts $compiledArtifacts = null,
        /** Soft-bound: without it no field is known to be rich text, so every one stays escaped. */
        private readonly ?ContentTypeReader $contentTypes = null,
        /** The header & footer stage's session snapshots (regions-stage spec §4.4); null = no stage. */
        private ?\Thallo\Contracts\Delivery\RegionStageSnapshots $regionStage = null,
        /** Type layouts (spec §7.2); null = no layouts, every entry renders through the theme. */
        private readonly ?\Thallo\Contracts\Layouts\LayoutReader $layouts = null,
        /** The layout stage's session snapshots (type layouts spec §5.4); null = no stage. */
        private readonly ?\Thallo\Contracts\Layouts\LayoutStageSnapshots $layoutSnapshots = null,
        /** What each layout surface renders against (its frame, its placeholder sample). */
        private readonly ?\Thallo\Contracts\Layouts\LayoutSurfaceRegistry $layoutSurfaces = null,
        /** The workspace's fonts stylesheets (block typeface spec §3.4), served by hash. */
        private readonly ?\Thallo\Render\Style\FontsArtifacts $fontsArtifacts = null,
        /** The request's font library snapshot: a preview reads the current stylesheet from it. */
        private readonly ?\Thallo\Render\Style\RequestFontSnapshot $fontSnapshots = null,
        /** The workspace's colours stylesheets (custom palette spec §3.4), served by hash. */
        private readonly ?\Thallo\Render\Style\ColorsArtifacts $colorsArtifacts = null,
        /** Which folder a preview's theme is, and which one a revision in an asset's URL was. */
        private readonly ?ThemeResolver $themeResolver = null,
        /** Keeps which template edits pass the policy, for a themed preview. */
        private readonly ?\Glueful\Cache\CacheStore $templateAnswers = null,
    ) {
    }

    /** The layout stage's session reader while it renders, else null: {@see layoutStage()}. */
    private ?\Thallo\Contracts\Layouts\LayoutReader $layoutOverride = null;

    /**
     * The layout a page renders through (type layouts spec §7.2): an entry its type's, unless the
     * page opts out (`_presentation.use_layout: false`); a listing its type's listing layout; an
     * archive its field's archive layout. The homepage route never asks.
     *
     * @param array<string,mixed>|null $presentation the raw per-page _presentation (entries)
     * @return array<string,mixed>|null the layout, with its surface and target
     */
    private function layoutFor(string $surface, string $target, ?array $presentation): ?array
    {
        $reader = $this->layoutOverride ?? $this->layouts;
        if ($reader === null || $target === '' || ($presentation['use_layout'] ?? true) === false) {
            return null;
        }
        $layout = $reader->for($surface, $target);
        return $layout === null ? null : $layout + ['surface' => $surface, 'target' => $target];
    }

    /**
     * The entry's rich-text fields (`text` with format `rich`), which a template may render
     * through `safe_html`; every other text field is escaped.
     *
     * @return list<string>
     */
    private function richFields(string $typeSlug): array
    {
        $uuid = $typeSlug !== '' ? $this->contentTypes?->findUuidBySlug($typeSlug) : null;
        $schema = $uuid !== null ? $this->contentTypes?->schemaFor($uuid) : null;
        if ($schema === null) {
            return [];
        }
        $names = [];
        foreach ($schema->fields() as $field) {
            if ($field->type() === 'text' && $field->format() === 'rich') {
                $names[] = $field->name();
            }
        }

        return $names;
    }

    /** @return array<string,mixed>|null */
    private function seoHead(string $entryUuid, string $locale): ?array
    {
        // Soft-bound (seo-head spec §3): absent wiring degrades to no head tags.
        return $this->seoHeadResolver?->headFor($entryUuid, $locale);
    }

    /**
     * Preview-only block annotation intent (visual-canvas spec §2): ASSIGNED at
     * the top of every rendering entry point (home/page: session-present;
     * preview(): always true) and applied to the extension in render()'s reset
     * block — assignment-not-set means the shared singleton never leaks
     * annotation across requests.
     */
    /** Which subtree this render annotates for a stage: `none`, `entry` or `regions` (regions-stage §4.4). */
    private string $annotationScope = 'none';

    /**
     * Preview-context intent (surface split): TRUE for ANY preview render —
     * canvas or review. Drives the extension's SEO discipline (noindex-only
     * head) independently of annotation, which the review surface doesn't get.
     */
    private bool $previewContext = false;

    /**
     * The active preview session (theme-color-config spec §6): every entry point
     * ASSIGNS it (from the resolved session, or null for live renders) so render()'s
     * reset block can apply/clear the request-local appearance override without the
     * shared singleton leaking a previous request's preview skin.
     */
    private ?PreviewSession $appearanceSession = null;

    /** Normalized request path for the render context (nav-v2 spec §3). */
    private string $currentPath = '/';

    /** The address this request came in on (`https://example.com`), for links back into the admin. */
    private ?string $origin = null;

    /**
     * The homepage, with the render's cache hints carried on the request for the page cache
     * (product grid spec §3.2): render() has no request, so the action that owns it hands them on.
     */
    public function home(Request $request): Response
    {
        $response = $this->homeResponse($request);
        $request->attributes->set(RenderCacheHints::ATTRIBUTE, $this->extension->drainCacheHints());
        return $response;
    }

    /** A routed page, with the render's cache hints carried on the request (see {@see self::home()}). */
    public function page(Request $request, string $path): Response
    {
        $response = $this->pageResponse($request, $path);
        $request->attributes->set(RenderCacheHints::ATTRIBUTE, $this->extension->drainCacheHints());
        return $response;
    }

    private function homeResponse(Request $request): Response
    {
        $this->currentPath = RenderPageCache::normalizePath($request->getPathInfo());
        $this->origin = $request->getSchemeAndHttpHost();
        $session = $this->session($request);
        // Surface split: in-session navigation annotates only inside the design
        // canvas (companion cookie set by preview()?canvas=1) — a review-session
        // walk through the site renders clean, with live-page behaviors running.
        $this->annotationScope = $session !== null
            && $request->cookies->get('thallo_preview_canvas') === '1' ? 'entry' : 'none';
        $this->previewContext = $session !== null;
        $this->appearanceSession = $session;
        // Source-aware provider (homepage-setting spec §0): the DB site setting
        // wins while resolvable; otherwise the provider already fell back to
        // env — whatever arrives here keeps deploy-config semantics (an
        // unresolvable value is the LOUD 500 below).
        $homepageEntry = $this->homepage !== null
            ? $this->homepage->homepageEntry()
            : (string) config($this->context, 'render.homepage_entry', '');
        $locale = (string) config($this->context, 'i18n.default_locale', 'en');
        $entry = null;
        $typeSlug = '';

        $extra = $this->sessionExtra($session);
        if ($homepageEntry !== '') {
            // Locale stays null (working-copy-overlay P1 note): today's call
            // passes none, and the controller's $locale above is only the
            // no-entry template fallback — forwarding the config default would
            // change resolution for entries routed in a non-default locale.
            $result = $this->resolver->resolveEntry($homepageEntry, null, $session);
            if ($result['kind'] !== 'content') {
                return $this->homepageConfigFailure($homepageEntry);
            }
            $entry = $result['content'];
            $locale = (string) $result['locale'];
            $typeSlug = (string) ($result['type'] ?? '');
            $extra['presentation'] = $this->presentationContext(
                $typeSlug !== '' ? $typeSlug : null,
                $result['presentation'] ?? null,
            );
            // The entry-backed homepage renders index.twig directly (never through
            // renderEntry), so it threads its own seo context — headFor() gives the
            // homepage shape: canonical '/', og:type website (seo-head spec §2).
            $extra['seo'] = $this->seoHead($homepageEntry, $locale);
        }

        // Homepage ALWAYS renders index.twig (spec §4) — the entry, when configured,
        // arrives as context; routed pages use the entry hierarchy instead.
        [$env, $assetBase, $assetsDir, $previewTheme] = $this->themedEnv($session);
        $response = $this->render('index.twig', $locale, $entry, 200, $extra, $env, $assetBase, $assetsDir);
        if ($entry !== null) {
            $this->tagResponse($response, $entry, $typeSlug);
        }
        return $session !== null ? $this->sessionChrome($response) : $response;
    }

    private function pageResponse(Request $request, string $path): Response
    {
        $this->currentPath = RenderPageCache::normalizePath($request->getPathInfo());
        $this->origin = $request->getSchemeAndHttpHost();
        if ($this->reserved->isReserved($path)) {
            // Byte-compatible with the router's own 404 (shape + content type); API
            // clients under /v1 etc. never receive themed HTML.
            return ApiResponse::error('Not Found', 404);
        }

        $session = $this->session($request);
        // Surface split: in-session navigation annotates only inside the design
        // canvas (companion cookie set by preview()?canvas=1) — a review-session
        // walk through the site renders clean, with live-page behaviors running.
        $this->annotationScope = $session !== null
            && $request->cookies->get('thallo_preview_canvas') === '1' ? 'entry' : 'none';
        $this->previewContext = $session !== null;
        $this->appearanceSession = $session;
        $extra = $this->sessionExtra($session);
        [$env, $assetBase, $assetsDir, $previewTheme] = $this->themedEnv($session);
        $result = $this->resolver->resolvePath('/' . ltrim($path, '/'), $session);

        $response = match ($result['kind']) {
            'redirect' => new Response('', $result['redirect']['status'], [
                'Location' => $result['redirect']['location'],
            ]),
            // In-session 404/410 render FRESH with the chrome (preview-sessions spec
            // §3): session surfaces never read or fill the SHARED fixed bodies.
            'gone' => $session !== null
                ? $this->render('error.twig', $this->defaultLocale(), null, 410, $extra, $env, $assetBase, $assetsDir)
                : $this->errors->themed410(
                    fn (): Response => $this->render('error.twig', $this->defaultLocale(), null, 410),
                ),
            'content' => $this->renderEntry($result, $extra, $env, $assetBase, $assetsDir),
            'listing', 'archive' => $this->renderCollection(
                $result,
                '/' . ltrim($path, '/'),
                $extra,
                $env,
                $assetBase,
                $assetsDir,
                $previewTheme,
            ),
            'terms' => $this->renderTerms($result, $extra, $env, $assetBase, $assetsDir, $previewTheme),
            default => $session !== null
                ? $this->render('404.twig', $this->defaultLocale(), null, 404, $extra, $env, $assetBase, $assetsDir)
                : $this->errors->themed404(
                    fn (): Response => $this->render('404.twig', $this->defaultLocale(), null, 404),
                ),
        };

        return $session !== null ? $this->sessionChrome($response) : $response;
    }

    /** The verified preview session from the detection middleware, if any. */
    /**
     * The request's entry preview session, or null. A regions-stage session in the cookie is no
     * session here (regions-stage spec §4.7): ordinary pages render as a visitor sees them — no
     * draft, no annotation, no banner — whatever the canvas cookie says.
     */
    private function session(Request $request): ?PreviewSession
    {
        $session = $request->attributes->get(PreviewSessionMiddleware::ATTRIBUTE);
        return $session instanceof PreviewSession && $session->isEntry() ? $session : null;
    }

    /** @return array<string,mixed> banner context for in-session renders */
    private function sessionExtra(?PreviewSession $session): array
    {
        return $session === null
            ? []
            : ['preview' => true, 'preview_exit' => '/_preview/exit'];
    }

    /** Session/preview chrome (preview-sessions spec §3): no-store, noindex, no tags. */
    private function sessionChrome(Response $response): Response
    {
        $response->headers->remove('Cache-Tag');
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');
        // Preview-session render, entry point TWO (visual-canvas spec §2 P1):
        // cookie-backed session pages get the bridge like the direct token route.
        return $this->withPreviewBridge($response);
    }

    /**
     * Request-local Twig for a themed session (preview-sessions spec §5) — NEVER
     * assigned to the memoized boot environment. Vanished/broken themes fall back to
     * the boot theme (the content exists; a themed-preview 404 would be wrong) and log.
     *
     * @return array{0: ?Environment, 1: ?string, 2: ?string, 3: ?ThemeLocator}
     *         [env, assetBase, assetsDir, theme] — all null = boot
     */
    private function themedEnv(?PreviewSession $session): array
    {
        if ($session === null || $session->theme === null) {
            return [null, null, null, null];
        }
        $base = $this->context->getBasePath();
        try {
            // Fix C (Commerce-Slice-2 review): pass the SAME frozen contributed template
            // dirs makeThemeLocator() passes for the boot theme — without this, a
            // pack-contributed template (e.g. a shop block template) vanishes from a
            // non-default-theme preview even though it renders fine on a live page.
            $locator = new ThemeLocator(
                $session->theme,
                $base . '/themes',
                null,
                $this->contributions?->frozenTemplatePaths() ?? [],
                $this->themeResolver,
            );
            // DB overrides for the LOCATOR-RESOLVED theme (spec §3): a vanished theme
            // that fell back to `default` must not carry the vanished theme's overrides.
            $db = $this->templates !== null && $this->templateLinter !== null
                ? new DatabaseTemplateLoader(
                    $this->templates,
                    $this->templateLinter,
                    $locator->activePaths()['name'],
                    $this->tenantCache,
                    $this->context,
                )
                : null;
            $db?->logTo($this->logger);
            $db?->rememberIn($this->templateAnswers);
            $factory = new TwigFactory(
                $locator,
                $this->extension,
                $base . '/storage/cache/twig',
                $db,
            );
            return [
                $factory->environment(),
                self::PREVIEW_ASSETS_PREFIX . '/' . $session->token . $locator->assetSegment(),
                $locator->activePaths()['assets'],
                $locator,
            ];
        } catch (\Throwable $e) {
            $this->logger->warning('thallo-render: preview theme unavailable, boot theme used', [
                'theme' => $session->theme,
                'error' => $e->getMessage(),
            ]);
            return [null, null, null, null];
        }
    }

    /**
     * Preview-through-theme (preview spec §2–§3): a content render with different
     * headers and context — kind 'content' + preview flag, never a separate kind. The
     * fixed-key RenderErrorCache is NOT consulted for failures (a preview 404 renders
     * fresh; it must never serve or fill the shared body). Responses are no-store +
     * noindex and carry no Cache-Tag.
     */
    #[\Glueful\Routing\Attributes\ApiOperation(
        summary: 'Rendered draft preview (HTML, not an API endpoint)',
        // Tagged Default explicitly: the OpenAPI deny-list drops the render pack's
        // HTML routes by that tag, and the generator would otherwise path-derive an
        // unexcludable "' Preview'" tag from the /_preview segment.
        tags: ['Default'],
    )]
    public function preview(Request $request, string $token): Response
    {
        $this->currentPath = RenderPageCache::normalizePath($request->getPathInfo());
        $this->origin = $request->getSchemeAndHttpHost();
        // Preview-session render, entry point ONE (visual-canvas spec §2 P1): this
        // route does NOT pass PreviewSessionMiddleware — the canvas iframe's first
        // load lands here, so annotation keys off controller knowledge, not the
        // middleware attribute. Surface split: only the design CANVAS declares
        // itself (?canvas=1 on the stage iframe src) and gets annotated markup;
        // the plain token URL is the REVIEW surface, rendered clean so the theme
        // runtime behaves exactly as live (autoplay, arrows, lightboxes run).
        $canvas = $request->query->getBoolean('canvas');
        $this->annotationScope = $canvas ? 'entry' : 'none';
        $this->previewContext = true;
        // Verified up front: the session drives BOTH the cookie and the per-preview
        // theme (spec §5) — a themed token renders through a request-local environment.
        $session = $this->sessionVerifier?->verify($token);
        // The header & footer stage (regions-stage spec §4.4): a session of the other kind renders
        // a published page with the chrome from its snapshot — never the entry path below.
        if ($session !== null && $session->kind === PreviewSession::KIND_LAYOUT) {
            return $this->layoutStage($session, $canvas);
        }
        if ($session !== null && !$session->isEntry()) {
            return $this->regionsStage($session, $canvas);
        }
        $this->appearanceSession = $session;
        [$env, $assetBase, $assetsDir, $previewTheme] = $this->themedEnv($session);
        $result = $this->resolver->resolvePreview($token);

        if ($result['kind'] !== 'content') {
            $response = $this->render(
                '404.twig',
                $this->defaultLocale(),
                null,
                404,
                ['preview' => true],
                $env,
                $assetBase,
                $assetsDir,
                $previewTheme,
            );
        } else {
            $entry = $result['content'];
            $locale = (string) $result['locale'];
            $typeSlug = (string) ($result['type'] ?? '');
            $candidate = $typeSlug !== '' ? "entry/{$typeSlug}.twig" : '';
            $template = $candidate !== '' && ($env ?? $this->twig())->getLoader()->exists($candidate)
                ? $candidate
                : 'entry.twig';
            // The Design view shows the entry inside its layout (type layouts spec §6.3): the
            // layout inert around the body, which stays the entry's own root list.
            $layout = $this->layoutFor('entry', $typeSlug, $result['presentation'] ?? null);
            if ($layout !== null) {
                $template = 'layouts/entry.twig';
            }
            $response = $this->render($template, $locale, $entry, 200, [
                'layout' => $layout,
                'type' => $typeSlug,
                'type_listing' => is_array($result['type_listing'] ?? null) ? $result['type_listing'] : null,
                'preview' => true,
                'preview_bar' => $session !== null
                    ? $this->previewBar($session->entry, $typeSlug, $locale)
                    : null,
                'presentation' => $this->presentationContext(
                    $typeSlug !== '' ? $typeSlug : null,
                    $result['presentation'] ?? null,
                    $layout['settings'] ?? null,
                ),
                // The accepted working-copy pair (visual builder spec §3.5) on <main>, with the
                // generation of the style class snapshot this request renders from (spec §4.3).
                'preview_revision' => isset($result['preview_revision']) && is_array($result['preview_revision'])
                    ? $result['preview_revision'] + ['style_generation' => $this->extension->styleSnapshotGeneration()]
                    : null,
            ], $env, $assetBase, $assetsDir);
        }

        $response->headers->remove('Cache-Tag'); // no-store pages carry no surrogate tags
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        // Start the preview SESSION (preview-sessions spec §1) — only on a VERIFIED
        // token: the cookie is the token itself, dies with its TTL, Secure iff HTTPS.
        if ($session !== null && $result['kind'] === 'content') {
            $response->headers->setCookie(new \Symfony\Component\HttpFoundation\Cookie(
                'thallo_preview',
                $token,
                $session->expiresAt,
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                \Symfony\Component\HttpFoundation\Cookie::SAMESITE_LAX,
            ));
            // Companion canvas marker (surface split): in-session navigation
            // (home/page under the thallo_preview cookie) annotates only while
            // this cookie rides along — and a review load actively expires it,
            // so switching Design -> review in one browser drops the carriers.
            if ($canvas) {
                $response->headers->setCookie(new \Symfony\Component\HttpFoundation\Cookie(
                    'thallo_preview_canvas',
                    '1',
                    $session->expiresAt,
                    '/',
                    null,
                    $request->isSecure(),
                    true,
                    false,
                    \Symfony\Component\HttpFoundation\Cookie::SAMESITE_LAX,
                ));
            } else {
                $response->headers->clearCookie('thallo_preview_canvas', '/');
            }
        }
        return $this->withPreviewBridge($response);
    }

    /**
     * The header & footer stage (regions-stage spec §4.4): the session's snapshot read ONCE — its
     * working copy, else its baseline — served as the regions for this render and annotated; the
     * picked page's PUBLISHED version as the body, untagged; the placeholder body when there is no
     * page; the expired page when the session's records are gone. Never the live rows.
     */
    /**
     * The layout stage (type layouts spec §5.4): the session's layout — its working copy, else its
     * baseline — rendered in the surface's frame around a published sample, or around a placeholder
     * built in memory when there is none (or the sample has gone). In `layout` scope the layout's
     * own blocks are selectable and the sample's content is not.
     */
    private function layoutStage(PreviewSession $session, bool $canvas): Response
    {
        $this->annotationScope = $canvas ? 'layout' : 'none';
        $this->appearanceSession = null;
        $snapshot = $session->session !== null ? $this->layoutSnapshots?->snapshot($session->session) : null;
        if ($snapshot === null || $snapshot['retired']) {
            $response = $this->render('layout-session-ended.twig', $this->defaultLocale(), null, 200, [
                'retired' => $snapshot['retired'] ?? false,
            ]);
        } else {
            $this->layoutOverride = new \Thallo\Render\Layouts\LayoutSessionReader($snapshot, $this->layouts);
            try {
                $response = $this->layoutSample($snapshot, $canvas);
            } finally {
                $this->layoutOverride = null;
            }
        }
        $response->headers->remove('Cache-Tag');
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');
        return $this->withPreviewBridge($response);
    }

    /**
     * One render of the layout stage: the sample when it is still published and of the target type,
     * else the surface's placeholder (which writes nothing).
     *
     * @param array<string,mixed> $snapshot
     */
    private function layoutSample(array $snapshot, bool $canvas): Response
    {
        $target = (string) $snapshot['target'];
        $surface = $this->layoutSurfaces?->get((string) $snapshot['surface']);
        $layout = $snapshot['layout'] + [
            'lock_version' => $snapshot['lock_version'],
            'surface' => $snapshot['surface'],
            'target' => $target,
        ];
        $revision = $snapshot['epoch'] === null ? null : [
            'epoch' => $snapshot['epoch'],
            'revision' => $snapshot['revision'],
            'style_generation' => $this->extension->styleSnapshotGeneration(),
        ];
        if ($surface instanceof \Thallo\Contracts\Layouts\LayoutSampleContext) {
            return $this->layoutSampleOfSurface($surface, $snapshot, $layout, $revision, $canvas);
        }
        $result = is_string($snapshot['sample']) ? $this->resolver->resolveEntry($snapshot['sample']) : [];
        $published = ($result['kind'] ?? null) === 'content' && ($result['type'] ?? null) === $target;
        $extra = [
            'layout' => $layout,
            'type' => $target,
            'type_listing' => $published && is_array($result['type_listing'] ?? null) ? $result['type_listing'] : null,
            'presentation' => $this->presentationContext(
                $target,
                $published ? ($result['presentation'] ?? null) : null,
                $layout['settings'],
            ),
            'preview_revision' => $revision,
        ];
        if (!$published) {
            // The label names the surface's items ("Posts — single post"): the notice says what is missing.
            $items = mb_strtolower(explode(' — ', $surface?->label($target) ?? 'items')[0]);
            $extra['layout_placeholder'] = $canvas ? "No published {$items} yet — showing a placeholder" : null;
        }
        return $this->render(
            $surface?->frame() ?? 'layouts/entry.twig',
            $published ? (string) $result['locale'] : $this->defaultLocale(),
            $published ? $result['content'] : ($surface?->placeholder($target) ?? ['fields' => []]),
            200,
            $extra,
        );
    }

    /**
     * One render of the layout stage for a surface that builds its frame's variables itself (the
     * shop's product page, type layouts plan C1; a type's listing and archive pages, plan B): the
     * sample's, while it is still available, else the surface's placeholder. The frame's presentation
     * is the layout's Frame over the page's own default, as the live page composes it — the theme's
     * settings for listing and archive pages, a fixed default for the product page.
     *
     * @param array<string,mixed> $snapshot
     * @param array<string,mixed> $layout
     * @param array<string,mixed>|null $revision
     */
    private function layoutSampleOfSurface(
        \Thallo\Contracts\Layouts\LayoutSurface&\Thallo\Contracts\Layouts\LayoutSampleContext $surface,
        array $snapshot,
        array $layout,
        ?array $revision,
        bool $canvas,
    ): Response {
        $target = (string) $snapshot['target'];
        $vars = is_string($snapshot['sample']) ? $surface->sampleContext($target, $snapshot['sample']) : null;
        $extra = [];
        if ($vars === null) {
            $vars = $surface->placeholder($target);
            $items = mb_strtolower(explode(' — ', $surface->label($target))[0]);
            $extra['layout_placeholder'] = $canvas ? "No published {$items} yet — showing a placeholder" : null;
        }
        return $this->render($surface->frame(), $this->defaultLocale(), null, 200, [
            'layout' => $layout,
            'presentation' => in_array($surface->key(), ['listing', 'archive'], true)
                ? $this->presentationContext(null, null, $layout['settings'] ?? null)
                : \Thallo\Render\Layouts\FramePresentation::fixed(
                    $layout['settings'] ?? null,
                    $this->extension->palette(),
                ),
            'preview_revision' => $revision,
        ] + $extra + $vars);
    }

    private function regionsStage(PreviewSession $session, bool $canvas): Response
    {
        $this->annotationScope = $canvas ? 'regions' : 'none';
        $this->appearanceSession = null;
        $snapshot = $session->session !== null ? $this->regionStage?->snapshot($session->session) : null;
        if ($snapshot === null) {
            $response = $this->render('region-session-expired.twig', $this->defaultLocale(), null, 200);
        } else {
            $this->extension->setRegionReaderOverride(new RegionSessionReader($snapshot['regions']));
            try {
                $revision = $snapshot['epoch'] === null ? null : [
                    'epoch' => $snapshot['epoch'],
                    'revision' => $snapshot['revision'],
                    'style_generation' => $this->extension->styleSnapshotGeneration(),
                ];
                $result = $session->page !== null
                    ? $this->resolver->resolveEntry($session->page)
                    : ['kind' => 'not_found'];
                // A page unpublished since the session began: the homepage, as a new session
                // would pick (regions-stage spec §6.3); then the placeholder.
                $home = $this->homepage?->homepageEntry() ?? '';
                if (($result['kind'] ?? null) !== 'content' && $home !== '' && $home !== $session->page) {
                    $result = $this->resolver->resolveEntry($home);
                }
                $placeholder = fn (): Response => $this->render(
                    'region-stage.twig',
                    $this->defaultLocale(),
                    null,
                    200,
                    ['presentation' => $this->presentationContext(null, null), 'preview_revision' => $revision],
                );
                if (($result['kind'] ?? null) === 'content') {
                    $typeSlug = (string) ($result['type'] ?? '');
                    $candidate = $typeSlug !== '' ? "entry/{$typeSlug}.twig" : '';
                    $template = $candidate !== '' && $this->twig()->getLoader()->exists($candidate)
                        ? $candidate
                        : 'entry.twig';
                    // The page as the site serves it: through its type's layout when it has one
                    // (type layouts spec §7.2); on this stage the layout is as inert as the body.
                    $layout = $this->layoutFor('entry', $typeSlug, $result['presentation'] ?? null);
                    if ($layout !== null) {
                        $template = 'layouts/entry.twig';
                    }
                    $response = $this->render($template, (string) $result['locale'], $result['content'], 200, [
                        'layout' => $layout,
                        'type' => $typeSlug,
                        'type_listing' => is_array($result['type_listing'] ?? null) ? $result['type_listing'] : null,
                        'presentation' => $this->presentationContext(
                            $typeSlug !== '' ? $typeSlug : null,
                            $result['presentation'] ?? null,
                            $layout['settings'] ?? null,
                        ),
                        'preview_revision' => $revision,
                    ]);
                    // A page that fails to render still leaves the chrome editable: the placeholder
                    // body, with the revision the stage patches against.
                    if ($response->getStatusCode() >= 500) {
                        $response = $placeholder();
                    }
                } else {
                    $response = $placeholder();
                }
            } finally {
                $this->extension->setRegionReaderOverride(null);
            }
        }
        $response->headers->remove('Cache-Tag');
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');
        return $this->withPreviewBridge($response);
    }

    /**
     * Preview support stylesheet (visual-canvas spec §3): the layout-inert
     * annotation wrapper rule + canvas ring styles. Token-free static content.
     */
    #[\Glueful\Routing\Attributes\ApiOperation(
        summary: 'Preview support stylesheet (not an API endpoint)',
        tags: ['Default'],
    )]
    public function previewCss(): Response
    {
        return $this->previewSupportAsset('preview.css', 'text/css; charset=UTF-8');
    }

    /** The layer-order stylesheet (visual builder spec §2.3); `?v=` carries its content hash. */
    public const LAYERS_CSS_PATH = '/_thallo/layers.css';

    public function layersCss(): Response
    {
        $body = (string) file_get_contents(dirname(__DIR__, 3) . '/assets/style/layers.css');
        return new Response($body, 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /**
     * The canvas bridge script (visual-canvas spec §3): silent until a
     * nonce-carrying canvas-hello; token-free static content.
     */
    #[\Glueful\Routing\Attributes\ApiOperation(
        summary: 'Preview canvas bridge script (not an API endpoint)',
        tags: ['Default'],
    )]
    public function previewBridgeJs(): Response
    {
        return $this->previewSupportAsset('preview-bridge.js', 'application/javascript; charset=UTF-8');
    }

    /**
     * The site custom stylesheet (custom-css spec §3): the ACTIVE theme's
     * DB-backed custom.css row — DB-only, no filesystem fallback. The layout
     * links it as /_thallo/custom.css?v={version_uuid}, so the immutable year-long
     * cache is safe: every save changes the URL. Absent or empty → plain 404
     * (the layout emits no link in that state; a stale reference downgrades
     * gracefully to unstyled).
     */
    #[\Glueful\Routing\Attributes\ApiOperation(
        summary: 'Site custom stylesheet (not an API endpoint)',
        tags: ['Default'],
    )]
    public function customCss(): Response
    {
        $row = $this->templates?->findCurrentSource(
            $this->themes?->activePaths()['name'] ?? 'default',
            'custom.css',
        );
        if ($row === null || trim((string) $row['source']) === '') {
            return new Response('', 404, ['Content-Type' => 'text/css; charset=UTF-8']);
        }
        return new Response((string) $row['source'], 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    private function previewSupportAsset(string $file, string $contentType): Response
    {
        $path = dirname(__DIR__, 3) . '/assets/preview/' . $file;
        $body = is_file($path) ? (string) file_get_contents($path) : '';
        return new Response($body, 200, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Inject the canvas bridge into preview HTML (visual-canvas spec §3): applied
     * to BOTH preview response paths — the direct token entrypoint and cookie
     * sessions. Non-HTML responses (redirects, assets) pass through untouched;
     * missing </body> appends at end-of-document — NEVER fails the render.
     */
    private function withPreviewBridge(Response $response): Response
    {
        $type = (string) $response->headers->get('Content-Type', '');
        if (!str_contains($type, 'text/html')) {
            return $response;
        }
        // Version by mtime: the assets are served with max-age=86400, so without
        // a cache-busting query every bridge/CSS change ships a DAY late to any
        // browser that already previewed. Query strings don't affect routing.
        $assetDir = dirname(__DIR__, 3) . '/assets/preview/';
        $cssV = (int) @filemtime($assetDir . 'preview.css');
        $jsV = (int) @filemtime($assetDir . 'preview-bridge.js');
        $inject = '<link rel="stylesheet" href="' . self::PREVIEW_CSS_PATH . '?v=' . $cssV . '">'
            . '<script src="' . self::PREVIEW_BRIDGE_PATH . '?v=' . $jsV . '" defer></script>';
        $html = (string) $response->getContent();
        $response->setContent(
            str_contains($html, '</body>')
                ? (string) preg_replace('#</body>#', $inject . '</body>', $html, 1)
                : $html . $inject
        );
        return $response;
    }

    /** Ends the preview session (preview-sessions spec §1): clear the cookie, go home. */
    #[\Glueful\Routing\Attributes\ApiOperation(
        summary: 'End the preview session (HTML redirect, not an API endpoint)',
        // Tagged Default explicitly (like preview/previewAsset): the OpenAPI deny-list
        // drops the render pack's HTML routes by that tag; the generator would
        // otherwise path-derive an unexcludable tag from the /_preview segment.
        tags: ['Default'],
    )]
    /**
     * The preview bar's context (admin-bar feature): REAL publish status via
     * EntryTargetResolver plus deep links back into the admin's editor and
     * design views. Everything degrades: no session -> null (plain banner);
     * no admin to link to -> no edit links; no targets binding -> no status.
     *
     * @return array{status: ?string, live_path: ?string, editor_url: ?string,
     *   design_url: ?string}|null
     */
    private function previewBar(string $entryUuid, string $typeSlug, string $locale): array
    {
        $target = $this->targets?->resolve($entryUuid, $locale);
        // Core's provider knows the whole chain (the setting, the deploy's, the site's own
        // admin); without core there is only the deploy's.
        $adminUrl = rtrim(
            $this->adminUrlProvider !== null
                ? (string) $this->adminUrlProvider->adminUrl($this->origin)
                : (string) config($this->context, 'render.admin_url', ''),
            '/',
        );
        $canLink = $adminUrl !== '' && $typeSlug !== '';
        return [
            'status' => $target !== null ? (string) $target['status'] : null,
            'live_path' => $target !== null && is_string($target['path'] ?? null) ? $target['path'] : null,
            'editor_url' => $canLink
                ? "{$adminUrl}/content/{$typeSlug}/{$entryUuid}?locale={$locale}"
                : null,
            'design_url' => $canLink
                ? "{$adminUrl}/content/{$typeSlug}/{$entryUuid}/design/{$locale}"
                : null,
        ];
    }

    public function exit(): Response
    {
        $response = new Response('', 302, ['Location' => '/']);
        $response->headers->clearCookie('thallo_preview', '/');
        $response->headers->clearCookie('thallo_preview_canvas', '/');
        return $response;
    }

    /**
     * Token-scoped preview assets (preview-sessions spec §5): the token's SIGNED theme
     * is the only theme served; asset() path rules apply; no-store. Tagged Default so
     * the OpenAPI deny-list drops it like the other HTML-surface routes.
     */
    #[\Glueful\Routing\Attributes\ApiOperation(
        summary: 'Preview theme assets (not an API endpoint)',
        tags: ['Default'],
    )]
    /**
     * Live theme assets (theme-setting spec §3): resolved from the ACTIVE
     * theme's assets dir PER REQUEST — replaces the boot-time static mount so
     * a settings-driven theme switch applies without a restart. Explicit
     * extension→MIME map (content-sniffing answers text/plain for CSS/JS —
     * the 1.65.3 serveFrontend lesson). asset() emits ?t={theme}, so the
     * day-long cache never crosses a theme switch. A path under ~{theme}/{revision}/
     * is served from the version that had that revision, so a page rendered before
     * a theme was replaced goes on getting its files, and what those link.
     */
    #[\Glueful\Routing\Attributes\ApiOperation(
        summary: 'Theme asset (not an API endpoint)',
        tags: ['Default'],
    )]
    public function themeAsset(Request $request, string $path): Response
    {
        if (self::isUnsafePath($path)) {
            return ApiResponse::error('Not Found', 404);
        }
        $version = $this->versionIn($path);
        if ($version !== null) {
            if ($version['assets'] === null) {
                return AssetRevision::unkept(ApiResponse::error('Not Found', 404));
            }
            $path = $version['file'];
            if (self::isUnsafePath($path)) {
                return ApiResponse::error('Not Found', 404);
            }
        }
        // The layered theme artifact (visual builder spec §2.4): served by content hash,
        // immutable, from the artifact store rather than the theme's own files.
        $hash = ThemeStylesheetArtifact::hashFromFileName($path);
        $compiled = CompiledStyleArtifacts::hashFromFileName($path);
        $fonts = \Thallo\Render\Style\FontsArtifacts::hashFromFileName($path);
        $colors = \Thallo\Render\Style\ColorsArtifacts::hashFromFileName($path);
        if ($hash !== null || $compiled !== null || $fonts !== null || $colors !== null) {
            // The workspace's fonts and colours stylesheets (block typeface spec §3.4, custom palette
            // spec §3.4): their own directories, so a workspace only ever serves its own; an old hash
            // serves the bytes it was published with.
            $css = match (true) {
                $hash !== null => $this->themeArtifacts?->read($hash),
                $compiled !== null => $this->compiledArtifacts?->read($compiled),
                $colors !== null => $this->colorsArtifacts?->read($colors),
                default => $this->fontsArtifacts?->read((string) $fonts),
            };
            if ($css === null && $fonts !== null && $this->fontsArtifacts !== null) {
                // Not on this node yet (another server rendered the page, or the cache was cleared):
                // the current library's stylesheet is published on demand; any other hash stays 404.
                $this->extension->fontsStylesheetUrl();
                $css = $this->fontsArtifacts->read($fonts);
            }
            if ($css === null && $colors !== null && $this->colorsArtifacts !== null) {
                // Likewise the current palette's colours stylesheet.
                $this->extension->colorsStylesheetUrl();
                $css = $this->colorsArtifacts->read($colors);
            }
            return $css === null
                ? ApiResponse::error('Not Found', 404)
                : new Response($css, 200, [
                    'Content-Type' => 'text/css; charset=UTF-8',
                    'Cache-Control' => 'public, max-age=31536000, immutable',
                ]);
        }
        $assets = $version['assets'] ?? $this->themes?->activePaths()['assets'] ?? null;
        $file = $assets !== null ? $assets . '/' . $path : null;
        if ($version === null) {
            $file = $this->fileBeforeReplacing($request, $path, $file !== null && is_file($file)) ?? $file;
        }
        if ($file === null || !is_file($file)) {
            return ApiResponse::error('Not Found', 404);
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = self::ASSET_MIME[$ext] ?? 'application/octet-stream';
        return new Response((string) file_get_contents($file), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * What a page links that was made before its hand-copied theme was replaced. Such a page names no version,
     * only the theme and when the file was changed; what its files link has not even that, and is found only
     * where the theme that replaced it has no such file. It is for this site's own theme, and for a day: by
     * then no such page is open or kept any more.
     *
     * @return ?string null: it is of no such page, as far as can be told
     */
    private function fileBeforeReplacing(Request $request, string $path, bool $isThere): ?string
    {
        $active = $this->themes?->activePaths()['name'];
        $theme = $request->query->all()['t'] ?? ($isThere ? null : $active);
        if ($active === null || $theme !== $active || $this->themeResolver === null) {
            return null;
        }
        $folder = $this->themeResolver->replacedFolder($active, 86400);
        $file = $folder === null ? null : "{$folder}/assets/{$path}";
        return $file !== null && is_file($file)
            && (!$isThere || (string) filemtime($file) === ($request->query->all()['v'] ?? null))
            ? $file
            : null;
    }

    /** Whether a path could lead out of the folder it is looked for in, or is no path at all. */
    private static function isUnsafePath(string $path): bool
    {
        return $path === ''
            || str_starts_with($path, '/')
            || str_contains($path, '\\')
            || preg_match('#^[a-z][a-z0-9+.-]*://#i', $path) === 1
            || in_array('..', explode('/', $path), true);
    }

    /**
     * The version of a theme a path names ({@see AssetRevision}), and what is left of the path.
     *
     * @return ?array{theme: string, assets: ?string, file: string} null: it names none, and is a file's
     *         as it stands; no assets: the theme's record does not know the revision
     */
    private function versionIn(string $path): ?array
    {
        $asked = AssetRevision::split($path);
        if ($asked === null || $this->themeResolver === null) {
            return null;
        }
        try {
            if (!$this->themeResolver->hasRecord($asked['theme'])) {
                return null;
            }
            $dir = $this->themeResolver->resolveRevision($asked['theme'], $asked['revision'])?->dir;
        } catch (ThemeConfigError) {
            $dir = null;
        }
        return [
            'theme' => $asked['theme'],
            'assets' => $dir === null ? null : $dir . '/assets',
            'file' => $asked['file'],
        ];
    }

    /** Extension→MIME for theme assets (explicit — never content-sniffed). */
    public const ASSET_MIME = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'mjs' => 'application/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'map' => 'application/json; charset=UTF-8',
        'txt' => 'text/plain; charset=UTF-8',
    ];

    public function previewAsset(Request $request, string $token, string $path): Response
    {
        $session = $this->sessionVerifier?->verify($token);
        if ($session === null || $session->theme === null) {
            return ApiResponse::error('Not Found', 404);
        }
        if (self::isUnsafePath($path)) {
            return ApiResponse::error('Not Found', 404);
        }
        $version = $this->versionIn($path);
        if ($version !== null) {
            if ($version['assets'] === null || $version['theme'] !== strtolower($session->theme)) {
                return AssetRevision::unkept(ApiResponse::error('Not Found', 404));
            }
            $path = $version['file'];
            if (self::isUnsafePath($path)) {
                return ApiResponse::error('Not Found', 404);
            }
        }
        try {
            $locator = new ThemeLocator(
                $session->theme,
                $this->context->getBasePath() . '/themes',
                resolver: $this->themeResolver,
            );
            $assets = $locator->activePaths()['assets'];
        } catch (\Throwable) {
            return ApiResponse::error('Not Found', 404);
        }
        $hash = ThemeStylesheetArtifact::hashFromFileName($path);
        $compiled = CompiledStyleArtifacts::hashFromFileName($path);
        $fonts = \Thallo\Render\Style\FontsArtifacts::hashFromFileName($path);
        $colors = \Thallo\Render\Style\ColorsArtifacts::hashFromFileName($path);
        if ($hash !== null || $compiled !== null || $fonts !== null || $colors !== null) {
            // The preview theme's artifacts: built for the preview render, read back by hash.
            $css = null;
            if ($colors !== null) {
                // The colours stylesheet is the workspace's too: the published file, else the current
                // palette's (published as it is linked).
                $css = $this->colorsArtifacts?->read($colors);
                if ($css === null && $this->colorsArtifacts !== null) {
                    $this->extension->colorsStylesheetUrl();
                    $css = $this->colorsArtifacts->read($colors);
                }
            } elseif ($fonts !== null) {
                // The fonts stylesheet is the workspace's, not the theme's: the published file, or
                // the current snapshot's (published as it is read).
                $snapshot = $this->fontSnapshots?->current();
                $current = $snapshot !== null ? $this->fontsArtifacts?->forSnapshot($snapshot) : null;
                $css = $current !== null && $current['hash'] === $fonts
                    ? $current['css']
                    : $this->fontsArtifacts?->read($fonts);
            } elseif ($hash !== null) {
                $artifact = $this->themeArtifacts?->forTheme($locator);
                $css = $artifact !== null && $artifact->hash === $hash ? $artifact->css : null;
                if ($css === null && $version !== null) {
                    // Of a version that has been replaced since the page was rendered.
                    $css = $this->themeArtifacts?->read($hash);
                }
            } else {
                $artifact = $this->compiledArtifacts?->forTheme($locator);
                $css = $artifact !== null && $artifact['hash'] === $compiled ? $artifact['css'] : null;
                if ($css === null && $version !== null) {
                    $css = $this->compiledArtifacts?->read($compiled);
                }
            }
            if ($css === null) {
                return ApiResponse::error('Not Found', 404);
            }
            $response = new Response($css, 200, ['Content-Type' => 'text/css; charset=UTF-8']);
            $response->headers->set('Cache-Control', 'no-store');
            return $response;
        }
        $file = ($version['assets'] ?? $assets) . '/' . $path;
        if (!is_file($file)) {
            return ApiResponse::error('Not Found', 404);
        }
        $response = new BinaryFileResponse($file);
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }

    /**
     * @param array{locale: ?string, type: ?string, content: ?array} $result may also
     *        carry `cache_tags` (expansion-target surrogate tags) — merged into the
     *        response header, never into template context
     * @param array<string,mixed> $extra session banner context, when in a session
     * @param Environment|null $env request-local themed environment (themed sessions)
     */
    private function renderEntry(
        array $result,
        array $extra = [],
        ?Environment $env = null,
        ?string $assetBase = null,
        ?string $assetsDir = null,
    ): Response {
        $entry = $result['content'];
        $locale = (string) $result['locale'];
        // Template hierarchy: entry/{type-slug}.twig → entry.twig (the resolver's `type`
        // field carries the content-type slug for exactly this selection).
        $typeSlug = (string) ($result['type'] ?? '');
        $candidate = $typeSlug !== '' ? "entry/{$typeSlug}.twig" : '';

        $template = $candidate !== '' && ($env ?? $this->twig())->getLoader()->exists($candidate)
            ? $candidate
            : 'entry.twig';
        // A layout wins over the hierarchy while it exists (type layouts spec §7.2).
        $layout = $this->layoutFor('entry', $typeSlug, $result['presentation'] ?? null);
        if ($layout !== null) {
            $template = 'layouts/entry.twig';
            $extra['layout'] = $layout;
        }
        $extra['presentation'] = $this->presentationContext(
            $typeSlug !== '' ? $typeSlug : null,
            $result['presentation'] ?? null,
            $layout['settings'] ?? null,
        );
        // The entry's type, as listing and archive templates already get it: a template that
        // navigates its type (a docs sidebar, entry_tree(type)) need not be named after one.
        $extra['type'] = $typeSlug;
        // Where the type is browsed — its listing and archive paths, null unless it is listed —
        // so an entry template links to them (a post's "All posts", its category archives)
        // without ever emitting a link that 404s.
        $extra['type_listing'] = is_array($result['type_listing'] ?? null) ? $result['type_listing'] : null;
        $extra['rich_fields'] = $this->richFields($typeSlug);
        // seo-head spec §3: composed head data for the SAME entry identity the
        // cache tags below carry (tagResponse's uuid derivation) — entry renders
        // are the ONLY context that gains the `seo` key.
        $uuid = is_string($entry['uuid'] ?? null) ? $entry['uuid'] : '';
        $extra['seo'] = $uuid !== '' ? $this->seoHead($uuid, $locale) : null;
        // In-session chrome gets the admin bar for the entry BEING VIEWED —
        // browsing another page in-session offers "edit what you see".
        if (($extra['preview'] ?? false) === true && is_string($entry['entry_uuid'] ?? null)) {
            $extra['preview_bar'] = $this->previewBar((string) $entry['entry_uuid'], $typeSlug, $locale);
        }
        $response = $this->render($template, $locale, $entry, 200, $extra, $env, $assetBase, $assetsDir);
        $this->tagResponse($response, $entry ?? [], $typeSlug);
        $this->mergeCacheTags($response, array_values(array_map('strval', (array) ($result['cache_tags'] ?? []))));
        // Every entry page carries its type's layout tag, layout or not (spec §7.4): a first save
        // purges pages cached through the theme's template, a removal those cached through the layout.
        if ($typeSlug !== '') {
            $this->mergeCacheTags($response, ["thallo:layout:entry:{$typeSlug}"]);
        }
        return $response;
    }

    /**
     * Listing/archive pages (listing spec §4). Template family follows the kind
     * (listing/{type}.twig → listing.twig; archive/{type}.twig → archive.twig); the
     * context ships ready pagination paths so themes never build page URLs; the
     * Cache-Tag ALWAYS carries the broad thallo:type:{type} — page contents change when
     * one new entry publishes, so per-item tags alone cannot keep cached pages fresh.
     *
     * @param array<string,mixed> $result
     * @param array<string,mixed> $sessionExtra session banner context, when in a session
     * @param Environment|null $env request-local themed environment (themed sessions)
     */
    private function renderCollection(
        array $result,
        string $path,
        array $sessionExtra = [],
        ?Environment $env = null,
        ?string $assetBase = null,
        ?string $assetsDir = null,
    ): Response {
        $family = $result['kind'] === 'archive' ? 'archive' : 'listing';
        $typeSlug = (string) $result['type'];
        $locale = (string) $result['locale'];
        /** @var array<string,mixed> $listing */
        $listing = $result['listing'];

        $candidate = "{$family}/{$typeSlug}.twig";
        $template = ($env ?? $this->twig())->getLoader()->exists($candidate) ? $candidate : "{$family}.twig";
        // The page's layout (type layouts plan B): a listing's is its type's, an archive's its field's
        // (`{type}:{field}`). While one exists it wins over the theme's templates, the type's own
        // included (spec §7.2); the resolver has already decided the page exists.
        $target = $family === 'archive' ? $typeSlug . ':' . (string) ($result['field'] ?? '') : $typeSlug;
        $layout = $this->layoutFor($family, $target, null);

        $page = (int) $listing['page'];
        $totalPages = (int) $listing['total_pages'];
        // The base path strips a trailing /page/{n}; page 2's prev is the BARE base
        // (canonical — /page/1 301s).
        $base = $page > 1 ? (string) preg_replace('#/page/\d+$#', '', $path) : $path;
        $pagination = [
            'page' => $page,
            'per_page' => (int) $listing['per_page'],
            'total' => (int) $listing['total'],
            'total_pages' => $totalPages,
            'prev_path' => $page <= 1 ? null : ($page === 2 ? $base : $base . '/page/' . ($page - 1)),
            'next_path' => $page < $totalPages ? $base . '/page/' . ($page + 1) : null,
        ];

        $extra = $sessionExtra + [
            'items' => $listing['items'],
            'pagination' => $pagination,
            'type' => $typeSlug,
            // What a heading says: the type's name as the admin shows it, not its slug.
            'type_name' => (string) ($listing['type_name'] ?? $typeSlug),
        ];
        if ($result['kind'] === 'archive') {
            $extra['term'] = $result['term'];
            $extra['field'] = $result['field'];
        }
        if ($layout !== null) {
            $template = "layouts/{$family}.twig";
            $extra = $sessionExtra + \Thallo\Contracts\Layouts\CollectionPage::context($result, $path) + [
                'layout' => $layout,
                'presentation' => $this->presentationContext(null, null, $layout['settings'] ?? null),
            ];
        }

        $response = $this->render($template, $locale, null, 200, $extra, $env, $assetBase, $assetsDir);
        $this->tagCollection($response, $result);
        $this->mergeCacheTags($response, array_values(array_map('strval', (array) ($result['cache_tags'] ?? []))));
        // Every listing and archive page carries its surface tag, layout or not (spec §7.4): a first
        // save purges pages cached through the theme's template, a removal those cached through it.
        $this->mergeCacheTags($response, ["thallo:layout:{$family}:{$target}"]);
        return $response;
    }

    /**
     * Surrogate tags for a collection page: per-item entry tags + the BROAD type tag
     * (the correctness mechanism — see renderCollection); archives add the term's entry
     * tag and its type's tag so term edits and term-type events purge too.
     *
     * @param array<string,mixed> $result
     */
    private function tagCollection(Response $response, array $result): void
    {
        $typeSlug = (string) $result['type'];
        $tags = [];
        foreach ((array) ($result['listing']['items'] ?? []) as $item) {
            $uuid = is_string($item['uuid'] ?? null) ? $item['uuid'] : '';
            if ($uuid !== '') {
                $tags[] = 'thallo:entry:' . $uuid;
            }
        }
        $termUuid = is_string($result['term']['uuid'] ?? null) ? $result['term']['uuid'] : '';
        if ($termUuid !== '') {
            $tags[] = 'thallo:entry:' . $termUuid;
        }
        $tags[] = 'thallo:type:' . $typeSlug;
        $termType = is_string($result['term_type'] ?? null) ? $result['term_type'] : '';
        if ($termType !== '' && $termType !== $typeSlug) {
            $tags[] = 'thallo:type:' . $termType;
        }
        $this->mergeCacheTags($response, array_values(array_unique($tags)));
    }

    /**
     * Stamp the surrogate Cache-Tag header (same strings the delivery API emits and
     * InvalidateCacheTagsListener invalidates) so the page cache and the CDN can both
     * purge this page on entry/type events.
     *
     * @param array<string,mixed> $entry
     */
    private function tagResponse(Response $response, array $entry, string $typeSlug): void
    {
        $uuid = is_string($entry['uuid'] ?? null) ? $entry['uuid'] : '';
        if ($uuid === '' || $typeSlug === '') {
            return;
        }
        $this->mergeCacheTags($response, ["thallo:entry:{$uuid}", "thallo:type:{$typeSlug}"]);
    }

    /**
     * @param array<string,mixed>|null $entry
     * @param array<string,mixed> $extra additional template context (listing/archive pages)
     * @param Environment|null $twig request-local themed environment (preview sessions);
     *                               null = the memoized boot-theme environment
     * @param string|null $assetBase per-render asset() base (/_thallo/preview-assets/{token});
     *                               null = /theme-assets
     * @param string|null $assetsDir the themed session's activePaths()['assets'] dir
     *                               (font spec §3); null = the boot theme's own dir
     */
    /**
     * The composed presentation context (modern-default-theme spec §5a):
     * page override -> theme.json per-type setting -> theme.json default ->
     * built-ins (show_title: true, layout: centered). Templates consume ONLY
     * this variable — _presentation itself never reaches template context
     * (the shaper's schema allowlist already stripped it from entry.fields).
     * v1 note: settings come from the boot-active theme; themed preview
     * sessions inherit them.
     *
     * `style_classes` is the page's own style frame (PageStyle) as utility classes for <main>, over
     * the layout's Frame styles.
     *
     * A type layout's Frame sits between the page and the theme (type layouts spec §6.4): the page's
     * own setting wins where it sets one; the layout's wins over the theme's.
     *
     * @param array<string,mixed>|null $override the raw per-page _presentation
     * @param array<string,mixed>|null $frame the layout's Frame settings (width, header, footer)
     * @return array{show_title: bool, layout: string, header: string, footer: string, style_classes: string}
     */
    private function presentationContext(?string $typeSlug, ?array $override, ?array $frame = null): array
    {
        $settings = $this->themes?->settings() ?? [];
        $type = $typeSlug !== null && is_array($settings['types'][$typeSlug] ?? null)
            ? $settings['types'][$typeSlug]
            : [];
        $width = match ($frame['width'] ?? null) {
            'full' => 'full',
            'contained' => 'centered',
            default => null,
        };
        $layout = $override['layout'] ?? $width ?? $type['layout'] ?? $settings['layout'] ?? 'centered';
        // Chrome suppression (global-regions spec §7): anything but the exact
        // 'hidden' composes to 'default' — future variant values degrade safely.
        $header = $override['header'] ?? $frame['header'] ?? $type['header'] ?? $settings['header'] ?? 'default';
        $footer = $override['footer'] ?? $frame['footer'] ?? $type['footer'] ?? $settings['footer'] ?? 'default';
        return [
            'show_title' => (bool) ($override['show_title'] ?? $type['show_title'] ?? $settings['show_title'] ?? true),
            'layout' => $layout === 'full' ? 'full' : 'centered',
            'header' => $header === 'hidden' ? 'hidden' : 'default',
            'footer' => $footer === 'hidden' ? 'hidden' : 'default',
            'style_classes' => PageStyle::classes(
                self::composedStyle($frame['style'] ?? null, $override['style'] ?? null),
                null,
                $this->extension->palette(),
            ),
        ];
    }

    /**
     * The layout's Frame styles under the page's own: each value the page sets wins, the frame's
     * fill the rest. Null when neither sets any.
     *
     * @return array<string,mixed>|null
     */
    private static function composedStyle(mixed $frame, mixed $page): ?array
    {
        $frame = is_array($frame) ? $frame : [];
        $page = is_array($page) ? $page : [];
        $style = array_replace_recursive($frame, $page);
        return $style === [] ? null : $style;
    }

    private function render(
        string $template,
        string $locale,
        ?array $entry,
        int $status,
        array $extra = [],
        ?Environment $twig = null,
        ?string $assetBase = null,
        ?string $assetsDir = null,
        ?ThemeLocator $previewTheme = null,
    ): Response {
        // Reset the render-scoped state BEFORE every render (preview + DB-template
        // specs): the extension instance — and the boot environment's loader — are
        // process-shared; reset-before-render is what stops a failed render's
        // collected tags, a themed preview's asset context, or a stale template
        // override map leaking into the next response. Order is the spec pin (font
        // spec §3): resetPerRenderState() clears the asset context, so the reset
        // runs FIRST and THIS render's context is set after.
        $env = $twig ?? $this->twig();
        $loader = $env->getLoader();
        if ($loader instanceof RenderTemplateLoader) {
            $loader->resetForRender(); // reload the override map once per render (spec §3)
        }
        $this->extension->resetTags();
        $this->extension->resetPerRenderState();
        $this->extension->setAssetContext($assetBase, $assetsDir);
        // Layered delivery (visual builder spec §2.3): the artifact the head links belongs
        // to THIS render's theme — the preview session's locator, else the boot theme.
        $this->extension->bindTheme($previewTheme ?? $this->themes);
        // theme-color-config spec §6: a verified preview session's signed appearance
        // overrides the saved/default pair for THIS render only; null clears it so a
        // normal render falls back to the source. Reset-before-render discipline.
        $this->extension->setThemeAppearanceOverride(
            $this->appearanceSession?->accent,
            $this->appearanceSession?->neutral,
            $this->appearanceSession?->design,
            $this->extension->previewPalette($this->appearanceSession?->palette),
        );
        // Controller-scoped intent, applied per render: every entry point ASSIGNS
        // $annotationScope (non-`none` only for stage renders), so the shared singleton
        // can never leak annotation into a live response.
        $this->extension->setAnnotationScope($this->annotationScope);
        // After resetPerRenderState (which defaults it off): any-preview flag for
        // the SEO discipline — true for BOTH canvas and review surfaces.
        $this->extension->setPreviewContext($this->previewContext);
        $this->extension->setLocale($locale);
        $context = [
            'site' => SiteContext::build($this->context, $locale),
            // Normalized request path (nav-v2 spec §3): same normalizer as the
            // page-cache key, so cached bodies and this value agree per path.
            'current_path' => $this->currentPath,
        ];
        if ($entry !== null) {
            $context['entry'] = $entry;
        }
        $context += $extra;
        // A stage names what its head was rendered with (block typeface plan Task 11), with or
        // without a working copy yet, so the admin can tell when a change made elsewhere needs a
        // reload. Never on a live page.
        if ($this->annotationScope !== 'none') {
            $context['appearance_fingerprint'] = $this->extension->appearanceFingerprint();
        }
        // Every render carries a presentation context (spec §5a): entry-less
        // pages (listings, terms, errors) compose with no override.
        $context['presentation'] ??= $this->presentationContext(null, null);

        try {
            $html = $this->extension->finish($env->render($template, $context));
        } catch (\Throwable $e) {
            $this->logger->error('thallo-render: template render failed', [
                'template' => $template,
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);
            if ($template === 'error.twig') {
                return new Response('Internal Server Error', 500, ['Content-Type' => 'text/plain; charset=UTF-8']);
            }
            return $this->render('error.twig', $locale, null, 500, [], $twig, $assetBase, $assetsDir);
        }

        $response = new Response($html, $status, ['Content-Type' => 'text/html; charset=UTF-8']);
        // Drain on SUCCESS only: tags collected by facets() during this render join the
        // page's Cache-Tag, so facet sidebars purge event-driven like everything else.
        $this->mergeCacheTags($response, $this->extension->drainTags());
        return $response;
    }

    /**
     * Term index pages (term-index spec §2–§3): the resolver classified the path
     * (thin kind); THIS side fetches counts and dispatches on the FacetCountsReader
     * invariant — empty cache_tags means a gate failed (unknown/non-filterable field,
     * non-visible type) and a VALID facet always carries tags, even with zero items.
     * hrefs are built HERE (the reader stays counts + tags): the term's archive path
     * with the same default-locale collapse the other rendered hrefs use.
     *
     * @param array<string,mixed> $result
     * @param array<string,mixed> $sessionExtra session banner context, when in a session
     * @param Environment|null $env request-local themed environment (themed sessions)
     */
    private function renderTerms(
        array $result,
        array $sessionExtra = [],
        ?Environment $env = null,
        ?string $assetBase = null,
        ?string $assetsDir = null,
        ?ThemeLocator $previewTheme = null,
    ): Response {
        // In-session gate failures render FRESH (spec §3) — never the shared fixed body.
        $notFound = $sessionExtra !== []
            ? fn (): Response => $this->render(
                '404.twig',
                $this->defaultLocale(),
                null,
                404,
                $sessionExtra,
                $env,
                $assetBase,
                $assetsDir,
                $previewTheme,
            )
            : fn (): Response => $this->errors->themed404(
                fn (): Response => $this->render('404.twig', $this->defaultLocale(), null, 404),
            );
        if ($this->facetReader === null) {
            return $notFound();
        }
        $typeSlug = (string) $result['type'];
        $field = (string) $result['field'];
        $locale = (string) $result['locale'];

        $counts = $this->facetReader->counts($typeSlug, $field, $locale, 500);
        if ($counts['cache_tags'] === []) {
            return $notFound(); // the pinned invariant: empty tags ⇔ gate failure
        }

        $prefix = $locale === $this->defaultLocale() ? '' : '/' . rawurlencode($locale);
        $terms = [];
        foreach ($counts['items'] as $item) {
            $slug = $item['slug'];
            $item['href'] = $slug === null
                ? null
                : $prefix . '/' . rawurlencode($typeSlug) . '/' . rawurlencode($field)
                    . '/' . rawurlencode($slug);
            $terms[] = $item;
        }

        $candidate = "terms/{$typeSlug}.twig";
        $template = ($env ?? $this->twig())->getLoader()->exists($candidate) ? $candidate : 'terms.twig';
        $response = $this->render($template, $locale, null, 200, $sessionExtra + [
            'terms' => $terms,
            'type' => $typeSlug,
            'field' => $field,
        ], $env, $assetBase, $assetsDir);
        $this->mergeCacheTags($response, $counts['cache_tags']);
        return $response;
    }

    /**
     * Append-unique Cache-Tag merge: drained facet tags (set at render time) and the
     * caller-side taggers (tagResponse/tagCollection) must compose, so nobody may
     * blind-set the header.
     *
     * @param list<string> $tags
     */
    private function mergeCacheTags(Response $response, array $tags): void
    {
        if ($tags === []) {
            return;
        }
        $existing = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $response->headers->get('Cache-Tag', '')),
        )));
        $response->headers->set(
            'Cache-Tag',
            implode(', ', array_values(array_unique([...$existing, ...$tags]))),
        );
    }

    private function homepageConfigFailure(string $configured): Response
    {
        $error = new HomepageConfigError(
            "render.homepage_entry (\"{$configured}\") does not resolve to published, routed content.",
        );
        // Always logged; the message reaches the BODY only in debug mode (never leak in prod).
        $this->logger->error('thallo-render: ' . $error->getMessage());
        $debug = (bool) config($this->context, 'app.debug', false);
        return new Response(
            $debug ? $error->getMessage() : 'Internal Server Error',
            500,
            ['Content-Type' => 'text/plain; charset=UTF-8'],
        );
    }

    private function twig(): Environment
    {
        $unit = $this->themeResolver?->unit();
        if ($this->twig === null || $unit !== $this->twigUnit) {
            $this->twig = $this->twigFactory->environment();
            $this->twigUnit = $unit;
        }
        return $this->twig;
    }

    private function defaultLocale(): string
    {
        return (string) config($this->context, 'i18n.default_locale', 'en');
    }
}
