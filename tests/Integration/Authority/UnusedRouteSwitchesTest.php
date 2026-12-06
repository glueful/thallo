<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Authority;

use Glueful\Routing\Router;
use Glueful\Routing\RouteSwitches;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * Public API surfaces that Thallo neither calls nor gates are off by default (route switches, so a
 * cached route table follows them): the framework's generic table CRUD (/v1/data/{table}), Meilisearch's
 * search API, Payvia's billing-plan and invoice API, the framework's webhook management API (Thallo's
 * is /v1/admin/webhooks, which binds subscriptions to workspaces under its own checks), and the
 * subscriptions engine's own plan API
 * (Thallo's is /v1/admin/subscriptions/plans, behind the capability and tenancy gates). Each stays
 * one .env value away for a site that wants it. The routes Thallo uses stay on.
 *
 * Also pins render.db_templates as a declared route switch: it used to be a plain `if` around the
 * template admin routes, so turning RENDER_DB_TEMPLATES off kept serving them from a cached table.
 */
final class UnusedRouteSwitchesTest extends AppTestCase
{
    /** Path prefixes no registered route may start with. */
    private const OFF = [
        '/v1/data', '/v1/webhooks', '/api/search', '/payvia/plans', '/payvia/invoices', '/subscriptions/plans',
    ];

    public function testUnusedPublicRoutesAreNotRegistered(): void
    {
        foreach ($this->paths() as $path) {
            foreach (self::OFF as $prefix) {
                self::assertFalse(
                    $path === $prefix || str_starts_with($path, $prefix . '/'),
                    "{$path} is registered; {$prefix} routes should be off by default",
                );
            }
        }
    }

    public function testTheRoutesThalloUsesStayOn(): void
    {
        $paths = $this->paths();

        self::assertContains('/payvia/webhooks/{gateway}', $paths);
        self::assertContains('/payvia/payments/confirm', $paths);
        self::assertContains('/v1/admin/webhooks/subscriptions', $paths);
        // Digital-download emails link here; commerce's storefront switch stays on for it.
        self::assertContains('/commerce/downloads/{token}', $paths);
    }

    public function testDbTemplatesIsARouteSwitch(): void
    {
        $switches = $this->container()->get(RouteSwitches::class);

        self::assertTrue($switches->isDeclared('render.db_templates'));
        self::assertTrue($switches->enabled('render.db_templates'));
        self::assertNotEmpty(array_filter(
            $this->paths(),
            static fn (string $path): bool => str_starts_with($path, '/v1/admin/render/templates'),
        ));
    }

    /** @return list<string> */
    private function paths(): array
    {
        return array_values(array_unique(array_map(
            static fn (array $route): string => (string) $route['path'],
            $this->container()->get(Router::class)->getAllRoutes(),
        )));
    }
}
