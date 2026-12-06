<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Subscriptions;

use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\BootsFromExtensionProviderCache;
use Glueful\Application;
use Glueful\Extensions\ExtensionManager;
use Glueful\Routing\Router;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Subscriptions\EnginePreemptionServiceProvider;
use Thallo\Subscriptions\SubscriptionsIntegrationServiceProvider;

/**
 * The CACHED-PROVIDER boot mode -- the one production is REQUIRED to run in.
 *
 * {@see EnginePreemptionServiceProvider} turns the engine's native `/subscriptions/plans*` routes
 * off by overriding its route switch from `register()`. That only holds if `register()` runs on a
 * boot from the extension-provider cache (`ExtensionManager::discover()`'s cache-hit branch) and
 * the switch reaches the route table built there; before framework 1.97 that branch skipped every
 * `register()`. This test drives that branch under `APP_ENV=testing`, with
 * `EXTENSIONS_CACHE_TTL_DEV` pinned so the hit cannot depend on boot timing.
 */
final class EngineNativeRoutesCachedBootTest extends AppTestCase
{
    use BootsFromExtensionProviderCache;

    /** @var list<array{0:string,1:string}> the engine's own native mounts (vendor routes.php) */
    private const ENGINE_NATIVE_ROUTES = [
        ['GET', '/subscriptions/plans'],
        ['POST', '/subscriptions/plans'],
        ['POST', '/subscriptions/plans/import-config'],
        ['GET', '/subscriptions/plans/{key}'],
        ['PATCH', '/subscriptions/plans/{key}'],
        ['POST', '/subscriptions/plans/{key}/archive'],
    ];

    public function testCachedProviderBootKeepsTheEngineNativePlanRoutesOff(): void
    {
        $cachedApp = $this->bootFromExtensionProviderCache([
            EnginePreemptionServiceProvider::class,
            \Glueful\Extensions\Subscriptions\SubscriptionsServiceProvider::class,
        ]);

        try {
            $container = $cachedApp->getContainer();

            // The whole point: this boot took `discover()`'s cache-hit branch.
            $manager = $this->assertBootUsedTheProviderCache($cachedApp);

            // Both providers really are live on this boot -- otherwise "the routes are absent"
            // would prove nothing at all.
            $providers = $manager->getProviders();
            self::assertArrayHasKey(EnginePreemptionServiceProvider::class, $providers);
            self::assertArrayHasKey(\Glueful\Extensions\Subscriptions\SubscriptionsServiceProvider::class, $providers);

            // The guard provider must BOOT BEFORE the engine: ExtensionManager::boot() walks
            // $providers in order, and the pre-emption only works ahead of the engine's own
            // loadRoutesFrom(). Pinned on the cached order itself, not on a live re-sort.
            $order = array_keys($providers);
            self::assertLessThan(
                array_search(\Glueful\Extensions\Subscriptions\SubscriptionsServiceProvider::class, $order, true),
                array_search(EnginePreemptionServiceProvider::class, $order, true),
                'the pre-emption provider must run before glueful/subscriptions on the cached boot too',
            );
            // ...and the pack's MAIN provider necessarily boots after it (loadAfter + priority 100),
            // which is exactly why the override cannot live there.
            self::assertGreaterThan(
                array_search(\Glueful\Extensions\Subscriptions\SubscriptionsServiceProvider::class, $order, true),
                array_search(SubscriptionsIntegrationServiceProvider::class, $order, true),
                'sanity: the pack main provider still loads AFTER the engine',
            );

            // Structural: no native mount is registered.
            $routes = $container->get(Router::class)->getAllRoutes();
            foreach (self::ENGINE_NATIVE_ROUTES as [$method, $path]) {
                self::assertSame([], array_values(array_filter(
                    $routes,
                    static fn (array $route): bool => strtoupper((string) $route['method']) === $method
                        && (string) $route['path'] === $path,
                )), "{$method} {$path} must not be registered on a cached boot");
            }

            // Behavioural: unmatched -- 404 for GET; other methods reach the public site's
            // GET /{path} catch-all, which answers 405.
            foreach (self::ENGINE_NATIVE_ROUTES as [$method, $template]) {
                $path = str_replace('{key}', 'irrelevant', $template);
                self::assertContains(
                    (new Application($cachedApp))->handle(Request::create($path, $method, [], [], [], [
                        'CONTENT_TYPE' => 'application/json',
                        'HTTP_ACCEPT' => 'application/json',
                    ]))->getStatusCode(),
                    $method === 'GET' ? [404] : [404, 405],
                    "{$method} {$path} must be absent on a cached-provider boot",
                );
            }
        } finally {
            self::resetSharedRepositoryConnection();
            self::restoreSharedPermissionProvider();
        }
    }
}
