<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Support;

use Glueful\Application;
use Glueful\Bootstrap\ApplicationContext;
use Glueful\Database\Connection;
use Glueful\Extensions\Contracts\Tenancy\TenantContextRunner;
use Glueful\Extensions\Contracts\Tenancy\TenantDomainAdministration;
use Glueful\Extensions\Contracts\Tenancy\TenantProvisioner;
use Glueful\Helpers\Utils;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Tenancy\Retrofit\RetrofitMaintenanceGuard;
use Thallo\Tenancy\Retrofit\SchemaRetrofit;
use Thallo\Tenancy\System\SystemFlags;

/**
 * Acceptance base. Boot1 (parent, scoping OFF): run the real retrofit under the barrier → widened
 * schema, schema_state=widened, barrier UP. Then set tenancy.enabled=1, RESET all process-global hooks
 * (boot() has no idempotency guard — a second boot would otherwise stack a duplicate guard/stamper/
 * interceptor), and BOOT2 FRESH against the SAME throwaway DB so the read-hook/stamper/guard + table
 * registration arm. Lower the barrier through boot2 (emulating Phase E's transition to `on`) and seed
 * two tenants. All accessors resolve from boot2.
 */
abstract class RetrofittedTenantTestCase extends RetrofitHarnessTestCase
{
    private const DEFAULT_HOST = 'default-host.example';

    protected static ?ApplicationContext $onApp = null;
    protected static string $defaultTenantUuid = '';
    protected static string $tenantAUuid = '';
    protected static string $tenantBUuid = '';

    protected function setUp(): void
    {
        parent::setUp();
        $flags = $this->container()->get(SystemFlags::class);
        $flags->put('tenancy.enabled', '1');
        $flags->put('tenancy.enable_step', 'on');
        $flags->put('tenancy.schema_state', 'widened');
        if (self::$defaultTenantUuid !== '') {
            $flags->put('tenancy.default_tenant_uuid', self::$defaultTenantUuid);
        }
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (self::$engineApp === null) {
            return;
        }

        // Boot1: real retrofit (raises the barrier inside run()).
        $report = self::$engineApp->getContainer()->get(SchemaRetrofit::class)
            ->run('tenant-1', 'Tenant 1', 'user00000001');
        self::$defaultTenantUuid = $report->defaultTenantUuid();

        // Flip enablement (write via boot1), then reset hooks and BOOT2 FRESH so scoping arms cleanly.
        self::$engineApp->getContainer()->get(SystemFlags::class)->put('tenancy.enabled', '1');
        if (static::servesPublicPages()) {
            // Stored before boot2, whose PublicOriginStore::hydrate() applies it to config.
            self::$engineApp->getContainer()->get(SystemFlags::class)
                ->put('tenancy.public_origin.default_hosts', self::DEFAULT_HOST);
        }
        self::resetTenancyGlobals();
        /** @var array{enabled: list<string>} $base */
        $base = require dirname(__DIR__, 2) . '/config/serviceproviders.php';
        $providers = [...$base['enabled'], 'Glueful\\Extensions\\Tenancy\\TenancyServiceProvider'];
        self::$onApp = self::bootAppWithConfigOverride('serviceproviders', ['enabled' => $providers]);

        // Lower the barrier THROUGH boot2 (Phase E's transition to `on`), then optionally seed
        // tenants A/B for isolation suites. Finalization acceptance overrides the hook so it starts
        // with the one real default tenant and can prove bootstrap readiness before adding tenant two.
        self::$onApp->getContainer()->get(RetrofitMaintenanceGuard::class)->end();
        self::$onApp->getContainer()->get(SystemFlags::class)->put('tenancy.enable_step', 'on');
        if (static::seedAdditionalTenants()) {
            /** @var TenantProvisioner $provisioner */
            $provisioner = self::$onApp->getContainer()->get(TenantProvisioner::class);
            self::$tenantAUuid = Utils::generateNanoID(12);
            self::$tenantBUuid = Utils::generateNanoID(12);
            $provisioner->provisionDefault(
                self::$onApp,
                self::$tenantAUuid,
                'tenant-a',
                'Tenant A',
                'user00000001',
            );
            $provisioner->provisionDefault(
                self::$onApp,
                self::$tenantBUuid,
                'tenant-b',
                'Tenant B',
                'user00000001',
            );
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$onApp = null;
        parent::tearDownAfterClass(); // resets hooks + drops throwaway DB + restores env
    }

    protected function container(): ContainerInterface
    {
        return self::$onApp?->getContainer() ?? parent::container();
    }

    protected function appContext(): ApplicationContext
    {
        return self::$onApp ?? parent::appContext();
    }

    protected function connection(): Connection
    {
        return $this->container()->get(Connection::class);
    }

    protected function runAsTenant(string $tenantUuid, callable $fn): mixed
    {
        return $this->container()->get(TenantContextRunner::class)->runAsTenant($tenantUuid, $fn);
    }

    /**
     * Serves `$request` through the kernel as a visitor of the workspace: on the workspace's own
     * preverified domain, under full resolution, so the public resolver picks the workspace as it
     * does in production. Wrapping the kernel in runAsTenant() no longer works: glueful/tenancy 2.3
     * releases tenant state at the start of every request, so no tenant set outside a request
     * carries into it.
     */
    protected function visitAsTenant(string $tenantUuid, Request $request): Response
    {
        $this->armFullResolution();

        $host = $this->ensureDomain($tenantUuid, 'ws-' . strtolower($tenantUuid) . '.example');
        $request->headers->set('HOST', $host);
        $request->server->set('HTTP_HOST', $host);

        return (new Application($this->appContext()))->handle($request);
    }

    /**
     * Full resolution, as a multi-workspace install runs: public requests find their workspace by
     * host, admin requests by `X-Tenant-Id`. Ready once the install's default hosts are verified on
     * the default workspace ({@see \Thallo\Tenancy\Resolution\ThalloFullResolutionReadiness}).
     */
    protected function armFullResolution(): void
    {
        self::assertTrue(static::servesPublicPages(), static::class . ' must override servesPublicPages()');
        $this->ensureDomain(self::$defaultTenantUuid, self::DEFAULT_HOST);
        $this->container()->get(SystemFlags::class)->put('tenancy.resolution', 'full');
    }

    private function ensureDomain(string $tenantUuid, string $host): string
    {
        $exists = $this->runAsSystem(fn (): bool => $this->connection()->table('tenant_domains')
            ->where('tenant_uuid', $tenantUuid)->where('host', $host)->first() !== null);
        if (!$exists) {
            $this->container()->get(TenantDomainAdministration::class)
                ->addPreverifiedDomain($this->appContext(), $tenantUuid, $host);
        }

        return $host;
    }

    protected function runAsSystem(callable $fn): mixed
    {
        return $this->container()->get(TenantContextRunner::class)->runAsSystem($fn);
    }

    protected static function seedAdditionalTenants(): bool
    {
        return true;
    }

    /** Suites that serve public pages through {@see visitAsTenant()} give the install a public origin. */
    protected static function servesPublicPages(): bool
    {
        return false;
    }
}
