<?php

declare(strict_types=1);

return [
    // NOTE: enable/disable is NOT configured here. The switch is Extensions › Capabilities in the
    // admin; until it is flipped there, the app's optional config/thallo.php 'capabilities' map
    // ('thallo.render' => false) sets the default.

    // Active theme name: an app-level themes/{name}/ directory, falling back to the
    // pack-embedded default theme. This env value is read at boot, so changing it requires an
    // app restart / config-cache rebuild. It is the fallback: a theme chosen on the admin's
    // Appearance page (Site › Appearance → Theme) overrides it and is read per request
    // (ActiveThemeSource), so that choice needs no restart.
    'theme' => env('RENDER_THEME', 'default'),

    // Entry uuid rendered at `/` (through index.twig) — the DEPLOY DEFAULT: the
    // Settings › General homepage (settings row, editable in the admin)
    // overrides this while it resolves to published public content. Empty =
    // standalone index.twig. A set-but-unresolvable ENV value is a LOUD 500
    // config error (never a themed 404); a broken DB override logs + falls back.
    'homepage_entry' => env('RENDER_HOMEPAGE_ENTRY', ''),

    // First-PATH-SEGMENT prefixes the catch-all must never render ('v1' reserves /v1 and
    // /v1/... but NOT /v1abc). Reserved hits return the framework's standard JSON 404.
    // Where the admin is, for the preview bar's "Edit"/"Design" links, when it is hosted elsewhere
    // (e.g. https://admin.example.com). Empty = this site's own admin, at BASE_URL/admin.
    'admin_url' => env('RENDER_ADMIN_URL', ''),

    // 'api-docs' is the framework's API reference (API_DOCS_PATH default); '/docs' is NOT
    // reserved — it is the site's own documentation.
    'reserved_prefixes' => ['v1', 'admin', 'extensions', 'theme-assets', 'api-docs'],

    // Exact reserved paths ('sitemap.xml' does not reserve /sitemap-history).
    'reserved_exact' => ['sitemap.xml', 'robots.txt'],

    // Full-page render cache (spec sub-project 3). false = exactly the uncached
    // behavior (set in dev while theming).
    'cache_enabled' => env('RENDER_CACHE_ENABLED', true),

    // Safety-net TTL per cached page (seconds); surrogate tags do the real
    // invalidation. On non-tag cache drivers this TTL is the ONLY freshness bound.
    'cache_ttl' => (int) env('RENDER_CACHE_TTL', 3600),

    // Seconds before the CDN purge that follows a change in the features in use is repeated. A
    // response rendered under the old state can still reach the CDN after the first purge; this
    // is a retry window, not a staleness bound (rendered pages are sent max-age=0,
    // must-revalidate).
    'availability_edge_grace' => (int) env('RENDER_AVAILABILITY_EDGE_GRACE', 300),

    // Content types with rendered listing pages at /{type} (and term archives at
    // /{type}/{field}/{term}) — comma-separated slugs. EMPTY (the default) keeps the
    // whole listing/archive grammar dormant. Types must also be publicly deliverable.
    'listing_types' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('RENDER_LISTING_TYPES', '')),
    ))),

    // Items per rendered listing/archive page (path-based pagination: /{type}/page/2).
    'listing_per_page' => (int) env('RENDER_LISTING_PER_PAGE', 10),

    // DB-edited templates (spec 2026-07-03 §7): admin-authored overrides layered over
    // the filesystem theme. false = ops kill-switch — pure filesystem loading
    // (pre-feature behavior) and the template admin routes are not registered.
    'db_templates' => env('RENDER_DB_TEMPLATES', true),

    // Canvas fragment swaps (visual builder spec §3.5): an accepted apply answers the affected
    // roots' markup so the stage swaps them instead of refreshing. Ships disabled: activation
    // requires the measured apply-to-paint gate on thallo.dev (plan A6.3). Off = the apply
    // answers `fragments: null` and the stage refreshes from accepted state, as before.
    'fragments' => [
        'enabled' => (bool) env('RENDER_FRAGMENTS_ENABLED', false),
    ],

    // Site custom CSS (custom-css spec §2): save-time size cap for the DB-backed
    // custom.css, in bytes. Encoding + size are the ONLY gates — CSS is never
    // syntax-validated (a broken rule loses in the browser; it cannot 500 the site).
    'custom_css' => [
        'max_bytes' => (int) env('CUSTOM_CSS_MAX_BYTES', 262144),
    ],

    // What an uploaded theme may be: its zip, its files once unpacked (counted as they are read),
    // and how many of them. PHP's own upload limit may be lower than the first.
    'themes' => [
        'max_zip_bytes' => 20971520,
        'max_unpacked_bytes' => 52428800,
        'max_files' => 2000,
        // Block and page definitions also count towards the totals above.
        'max_block_files' => 100,
        'max_page_files' => 50,
        'max_part_bytes' => 262144,
        'max_blocks_per_page' => 500,
    ],
];
