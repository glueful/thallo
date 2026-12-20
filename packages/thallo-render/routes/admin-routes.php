<?php

declare(strict_types=1);

use Thallo\Render\Http\Controllers\StyleSchemaController;
use Thallo\Render\Http\Controllers\TemplatesAdminController;
use Thallo\Render\Http\Controllers\ThemesAdminController;
use Glueful\Routing\Router;

/** @var Router $router */

/*
 * DB-edited templates admin API. Triple-gated like the other packs:
 *   1. capability + kill-switch — this file loads only when thallo.render is enabled,
 *      and registers nothing unless the `render.db_templates` route switch is on (else 404).
 *   2. auth — group middleware.
 *   3. content_permission — templates.manage on every route.
 *
 * Route grammar (spec §6 + custom-css follow-up): {path} spans slashes, so VERSION
 * routes register FIRST and every {path} is constrained to end in a known extension
 * (.twig, plus .css/.js/.json for custom.css and the read-only theme files) — the
 * parser stays deterministic (…/entry/blog.twig/versions can never be swallowed as a
 * generic show, because "…/versions" ends in no allowed extension). The CONTROLLER
 * grammar stays the authorization gate: routes only parse.
 */
$router->whenEnabled('render.db_templates', function (Router $router): void {
    $router->group(
        [
            'prefix' => '/v1/admin/render',
            // admin_tenant_binding binds the operator's selected workspace so render_templates(_versions)
            // reads/writes scope to it (mirrors routes/admin.php); inert until full resolution.
            'middleware' => ['auth', 'tenant_profile:admin', 'tenant_bootstrap', 'admin_tenant_binding'],
        ],
        function (Router $router): void {
            $router->get('/templates/{path}/versions/{uuid}', [TemplatesAdminController::class, 'showVersion'])
                ->where('path', '.+\.(?:twig|css|js|json)')
                ->where('uuid', '[A-Za-z0-9_-]{12}')
                ->middleware('content_permission:templates.manage');
            $router->post('/templates/{path}/versions/{uuid}/restore', [TemplatesAdminController::class, 'restore'])
                ->where('path', '.+\.(?:twig|css|js|json)')
                ->where('uuid', '[A-Za-z0-9_-]{12}')
                ->middleware('content_permission:templates.manage');
            $router->get('/templates/{path}/versions', [TemplatesAdminController::class, 'versions'])
                ->where('path', '.+\.(?:twig|css|js|json)')
                ->middleware('content_permission:templates.manage');

            // Selectable themes (theme-setting spec §4): consumed by the Settings ->
            // General Theme card, so it carries the SETTINGS permission
            // (content.manage — mirror of routes/admin.php's settings/general),
            // not templates.manage.
            $router->get('/themes', [TemplatesAdminController::class, 'themes'])
                ->middleware('content_permission:content.manage');

            // The style schema (visual builder spec §3.4): what the inspector's controls are made of. Any
            // editor that picks styles reads it (custom palette spec §5.2) — the Typeface picker's rule.
            $router->get('/style-schema', [StyleSchemaController::class, 'show'])
                ->middleware('content_permission:content.edit,content.manage,templates.manage,styles.manage');

            // Uploading, installing, duplicating and downloading themes. Same operator trust tier as
            // template editing; the controller asks for more where a site has workspaces.
            $router->post('/themes/uploads', [ThemesAdminController::class, 'upload'])
                ->middleware('content_permission:templates.manage');
            $router->post('/themes/uploads/{id}/review', [ThemesAdminController::class, 'review'])
                ->where('id', '[0-9a-f]{32}')
                ->middleware('content_permission:templates.manage');
            $router->delete('/themes/uploads/{id}', [ThemesAdminController::class, 'discard'])
                ->where('id', '[0-9a-f]{32}')
                ->middleware('content_permission:templates.manage');
            $router->post('/themes/install', [ThemesAdminController::class, 'install'])
                ->middleware('content_permission:templates.manage');
            $router->post('/themes/duplicate/review', [ThemesAdminController::class, 'reviewDuplicate'])
                ->middleware('content_permission:templates.manage');
            $router->post('/themes', [ThemesAdminController::class, 'duplicate'])
                ->middleware('content_permission:templates.manage');
            $router->get('/themes/{name}/download', [ThemesAdminController::class, 'download'])
                ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
                ->middleware('content_permission:templates.manage');
            $router->get('/themes/{name}/download/check', [ThemesAdminController::class, 'checkDownload'])
                ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
                ->middleware('content_permission:templates.manage');
            // With the workspace's pages and blocks: the controller also asks for content.view, for each of them.
            $router->get('/themes/{name}/export/content', [ThemesAdminController::class, 'exportContent'])
                ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
                ->middleware('content_permission:templates.manage');
            $router->post('/themes/{name}/export/review', [ThemesAdminController::class, 'reviewExport'])
                ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
                ->middleware('content_permission:templates.manage');
            $router->post('/themes/{name}/export', [ThemesAdminController::class, 'export'])
                ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
                ->middleware('content_permission:templates.manage');

            $router->post('/themes/{name}/replace/review', [ThemesAdminController::class, 'reviewReplace'])
                ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
                ->middleware('content_permission:templates.manage');
            $router->post('/themes/{name}/replace', [ThemesAdminController::class, 'replace'])
                ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
                ->middleware('content_permission:templates.manage');
            $router->post('/themes/{name}/restore/review', [ThemesAdminController::class, 'reviewRestore'])
                ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
                ->middleware('content_permission:templates.manage');
            $router->post('/themes/{name}/restore', [ThemesAdminController::class, 'restore'])
                ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
                ->middleware('content_permission:templates.manage');
            $router->post('/themes/{name}/delete/review', [ThemesAdminController::class, 'reviewDelete'])
                ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
                ->middleware('content_permission:templates.manage');
            $router->delete('/themes/{name}', [ThemesAdminController::class, 'delete'])
                ->where('name', '[A-Za-z0-9][A-Za-z0-9_-]*')
                ->middleware('content_permission:templates.manage');

            $router->get('/templates', [TemplatesAdminController::class, 'index'])
                ->middleware('content_permission:templates.manage');
            $router->get('/templates/{path}', [TemplatesAdminController::class, 'show'])
                ->where('path', '.+\.(?:twig|css|js|json)')
                ->middleware('content_permission:templates.manage');
            $router->put('/templates/{path}', [TemplatesAdminController::class, 'save'])
                ->where('path', '.+\.(?:twig|css|js|json)')
                ->middleware('content_permission:templates.manage');
            $router->delete('/templates/{path}', [TemplatesAdminController::class, 'delete'])
                ->where('path', '.+\.(?:twig|css|js|json)')
                ->middleware('content_permission:templates.manage');
        },
    );
});
