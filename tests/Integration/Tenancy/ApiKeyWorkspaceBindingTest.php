<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Application;
use Glueful\Auth\ApiKey\ApiKey;
use Glueful\Auth\ApiKey\ApiKeyService;
use Glueful\Bindings\Binding;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Extensions\Contracts\Tenancy\TenantProvisioner;
use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Content\Http\OptionalApiKeyAuthMiddleware;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Http\Controllers\ApiKeyAdminController;
use Thallo\Core\Http\DTOs\CreateApiKeyData;
use Thallo\Core\Http\DTOs\RotateApiKeyData;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Tenancy\ApiKeyBinding\ApiKeyBindingTransition;
use Thallo\Tenancy\ApiKeyBinding\PendingApiKeyBindings;
use Thallo\Tenancy\ApiKeyBinding\RecordedBindingCopyStep;
use Thallo\Tenancy\Purge\Handlers\ApiKeysPurgeHandler;

/**
 * API keys bound to a workspace (glueful/framework 1.106 bindings, enforced by glueful/tenancy
 * 2.6), on a real two-workspace install with workspaces on.
 *
 * A key bound to a workspace works there and nowhere else: delivery, search and collections all
 * authenticate through `optional_api_key` and the framework provider (search is behind a capability
 * that is off here, so delivery stands for it), which pins the request to the key's workspace and
 * refuses a host or `X-Tenant-Id` naming another (403). A key of an inactive workspace, or whose
 * owner is no longer a member, is a 401 — unless the owner holds tenancy bypass
 * (`tenancy.access_any`), the provider's one exception. An unbound key is refused by collections.
 * A binding recorded by an older Thallo but not yet copied (pending) is refused until
 * `thallo:provision` copies it. Deleting a workspace revokes its keys.
 */
final class ApiKeyWorkspaceBindingTest extends RetrofittedTenantTestCase
{
    /** @var list<string> */
    private array $users = [];

    protected static function servesPublicPages(): bool
    {
        return true;
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([[self::$tenantAUuid, 'kpost'], [self::$tenantBUuid, 'kpostb']] as [$tenant, $slug]) {
            $this->runAsTenant($tenant, function () use ($slug): void {
                $types = new ContentTypeRepository($this->connection());
                if ($types->findBySlug($slug) === null) {
                    $types->create([
                        'slug' => $slug,
                        'name' => 'Key post ' . $slug,
                        'schema' => [['name' => 'title', 'type' => 'string']],
                    ]);
                }
            });
        }
    }

    protected function tearDown(): void
    {
        $this->runAsSystem(function (): void {
            $db = $this->connection();
            $db->getPDO()->exec('DELETE FROM thallo_tenant_api_key_bindings');
            $db->table('api_keys')->where('user_uuid', '=', 'user00000001')->delete();
            foreach ($this->users as $uuid) {
                $db->table('api_keys')->where('user_uuid', '=', $uuid)->delete();
                $db->table('tenant_memberships')->where('user_uuid', '=', $uuid)->delete();
                $db->table('user_roles')->where('user_uuid', '=', $uuid)->delete();
                $db->table('users')->where('uuid', '=', $uuid)->delete();
            }
            $db->table('tenants')->whereIn('uuid', [self::$tenantAUuid, self::$tenantBUuid])
                ->update(['status' => 'active']);
        });
        $this->users = [];
        parent::tearDown();
    }

    // ---- one workspace per key ---------------------------------------------------------------

    public function testAKeyWorksInItsWorkspaceAndIsRefusedInAnother(): void
    {
        $key = $this->bound(self::$tenantAUuid);

        $this->assertStatus(200, $this->visit(self::$tenantAUuid, '/v1/content/kpost', $key));
        $this->assertNotRefused($this->visit(self::$tenantAUuid, '/v1/collections/things', $key));

        foreach (['/v1/content/kpostb', '/v1/collections/things'] as $path) {
            self::assertSame(403, $this->visit(self::$tenantBUuid, $path, $key)->getStatusCode(), $path . ' on B');
            self::assertSame(
                403,
                $this->visit(self::$tenantAUuid, $path, $key, ['HTTP_X_TENANT_ID' => self::$tenantBUuid])
                    ->getStatusCode(),
                $path . ' with X-Tenant-Id B',
            );
        }
    }

    public function testSuccessiveRequestsInOneProcessKeepTheirOwnWorkspace(): void
    {
        $keyA = $this->bound(self::$tenantAUuid);
        $keyB = $this->bound(self::$tenantBUuid);

        $this->assertStatus(200, $this->visit(self::$tenantAUuid, '/v1/content/kpost', $keyA));
        $this->assertStatus(200, $this->visit(self::$tenantBUuid, '/v1/content/kpostb', $keyB));
        // Anonymous: no key, so no pin and no user carried over from B; a scoped type stays closed.
        $this->assertStatus(403, $this->visit(self::$tenantAUuid, '/v1/content/kpost', null));
        $this->assertStatus(403, $this->visit(self::$tenantBUuid, '/v1/content/kpostb', $keyA));
        $this->assertStatus(200, $this->visit(self::$tenantAUuid, '/v1/content/kpost', $keyA));
    }

    public function testAKeyOfAnInactiveWorkspaceIsA401(): void
    {
        $key = $this->bound(self::$tenantAUuid);
        $this->runAsSystem(fn () => $this->connection()->table('tenants')
            ->where('uuid', self::$tenantAUuid)->update(['status' => 'suspended']));

        $response = $this->visit(self::$tenantBUuid, '/v1/content/kpostb', $key);

        self::assertSame(401, $response->getStatusCode(), (string) $response->getContent());
    }

    public function testAnOrdinaryMemberRemovedFromTheWorkspaceLosesTheKey(): void
    {
        $editor = $this->makeUser('editor');
        $this->membership(self::$tenantAUuid, $editor);
        $key = $this->bound(self::$tenantAUuid, $editor);
        $this->assertStatus(200, $this->visit(self::$tenantAUuid, '/v1/content/kpost', $key));

        $this->runAsSystem(fn () => $this->connection()->table('tenant_memberships')
            ->where('user_uuid', $editor)->delete());

        $this->assertStatus(401, $this->visit(self::$tenantAUuid, '/v1/content/kpost', $key));
    }

    public function testABypassHolderKeepsTheKeyWithoutMembershipButStaysInItsWorkspace(): void
    {
        $manager = $this->makeUser('workspace_manager');
        $key = $this->bound(self::$tenantAUuid, $manager);

        $this->assertStatus(200, $this->visit(self::$tenantAUuid, '/v1/content/kpost', $key));
        $this->assertStatus(403, $this->visit(self::$tenantBUuid, '/v1/content/kpostb', $key));
    }

    public function testCollectionsRefuseAnUnboundKeyOnAWorkspaceHost(): void
    {
        $unbound = (string) ApiKeyService::create($this->appContext(), [
            'user_uuid' => 'user00000001',
            'name' => 'unbound',
            'scopes' => ['*'],
        ])['plain'];

        $response = $this->visit(self::$tenantAUuid, '/v1/collections/things', $unbound);

        self::assertSame(403, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('not bound to a workspace', (string) $response->getContent());
    }

    public function testTheKeysScopesIpsAndUserReachTheRequest(): void
    {
        $created = $this->create(self::$tenantAUuid, ['scopes' => ['read:content:kpost']]);
        $request = Request::create('/v1/content/kpost', 'GET', [], [], [], ['HTTP_X_API_KEY' => $created['plain']]);
        $result = $this->authenticateOnly($request);
        self::assertSame('passed', $result->getContent());
        self::assertSame(['read:content:kpost'], $request->attributes->get('api_key_scopes'));
        $binding = $request->attributes->get('api_key_binding');
        self::assertSame(['type' => 'tenant', 'id' => self::$tenantAUuid], $binding);
        self::assertSame('user00000001', ($request->attributes->get('user') ?? [])['uuid'] ?? null);

        $fenced = $this->create(self::$tenantAUuid, ['allowed_ips' => ['10.9.8.7']]);
        $elsewhere = Request::create('/v1/content/kpost', 'GET', [], [], [], ['HTTP_X_API_KEY' => $fenced['plain']]);
        $refused = $this->authenticateOnly($elsewhere);
        self::assertSame(401, $refused->getStatusCode());
    }

    public function testOnAdminRoutesAKeyStaysInItsWorkspace(): void
    {
        $this->armFullResolution();
        $key = $this->bound(self::$tenantAUuid);
        $admin = fn (array $server): Response => $this->send(Request::create(
            '/v1/admin/entries',
            'POST',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer unused-clears-the-auth-middleware-bearer-gate',
                'HTTP_X_API_KEY' => $key,
            ] + $server,
            (string) json_encode(['content_type' => 'kpost']),
        ));

        // No header: the key's workspace, not the owner's first membership (that was a 500).
        $this->assertStatus(201, $admin([]));
        $this->assertStatus(201, $admin(['HTTP_X_TENANT_ID' => self::$tenantAUuid]));
        $this->assertStatus(403, $admin(['HTTP_X_TENANT_ID' => self::$tenantBUuid]));
    }

    // ---- keys recorded before this release -----------------------------------------------------

    public function testAPendingKeyIsRefusedUntilTheCopyStepBindsIt(): void
    {
        $created = $this->create(null);
        $uuid = (string) $created['key']->uuid;
        $this->pending()->record($uuid, self::$tenantAUuid);

        $this->assertStatus(401, $this->visit(self::$tenantAUuid, '/v1/content/kpost', $created['plain']));
        $this->assertStatus(401, $this->visit(self::$tenantAUuid, '/v1/collections/things', $created['plain']));

        $result = $this->container()->get(RecordedBindingCopyStep::class)->run();

        self::assertNull($result['skipped']);
        self::assertSame(1, $result['copied']);
        self::assertSame(['tenant', self::$tenantAUuid], $this->bindingOf($uuid));
        self::assertFalse($this->pending()->isPending($uuid));
        $this->assertStatus(200, $this->visit(self::$tenantAUuid, '/v1/content/kpost', $created['plain']));
    }

    public function testTheCopyStepKeepsConflictsAndMissingWorkspacesDropsRevokedKeysAndIsRestartable(): void
    {
        $conflict = (string) $this->create(self::$tenantBUuid)['key']->uuid;
        $revoked = (string) $this->create(null)['key']->uuid;
        $orphan = (string) $this->create(null)['key']->uuid;
        $done = (string) $this->create(self::$tenantAUuid)['key']->uuid;
        $this->pending()->record($conflict, self::$tenantAUuid);
        $this->pending()->record($revoked, self::$tenantAUuid);
        $this->pending()->record($orphan, 'gonewsxyz123');
        $this->pending()->record($done, self::$tenantAUuid);
        $this->runAsSystem(fn () => $this->connection()->table('api_keys')->where('uuid', $revoked)
            ->update(['revoked_at' => date('Y-m-d H:i:s')]));

        $first = $this->container()->get(ApiKeyBindingTransition::class)->copyRecorded();

        self::assertSame([], $first['copied']);
        self::assertEqualsCanonicalizing([$revoked, $done], $first['dropped']);
        self::assertSame([$conflict, $orphan], array_keys($first['kept']));
        self::assertSame(['tenant', self::$tenantBUuid], $this->bindingOf($conflict), 'never overwritten');
        self::assertSame([null, null], $this->bindingOf($revoked), 'a revoked key is never bound');
        self::assertSame([null, null], $this->bindingOf($orphan));
        self::assertTrue($this->pending()->isPending($conflict));
        self::assertTrue($this->pending()->isPending($orphan));

        $second = $this->container()->get(RecordedBindingCopyStep::class)->run();
        self::assertSame(0, $second['copied']);
        self::assertSame(0, $second['dropped']);
        self::assertSame([$conflict, $orphan], array_keys($second['kept']));
    }

    // ---- admin ---------------------------------------------------------------------------------

    public function testAdminCreatesABoundKeyAndRotationKeepsTheBinding(): void
    {
        $admin = $this->makeUser('superuser');

        $response = $this->adminStore($admin, self::$tenantAUuid);
        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $data = $this->data($response)['api_key'];
        $uuid = (string) $data['uuid'];
        self::assertSame(['tenant', self::$tenantAUuid], $this->bindingOf($uuid));
        self::assertSame(self::$tenantAUuid, $data['tenant_uuid']);
        self::assertFalse($data['tenant_pending']);
        self::assertFalse($this->pending()->isPending($uuid));

        $rotated = $this->controller()->rotate(new RotateApiKeyData(grace_hours: 1), $uuid);
        self::assertSame(200, $rotated->getStatusCode(), (string) $rotated->getContent());
        $successor = (string) $this->data($rotated)['api_key']['uuid'];
        self::assertSame(['tenant', self::$tenantAUuid], $this->bindingOf($successor));
    }

    public function testAdminRefusesAnInactiveWorkspaceAndTheTenantRouteIsGone(): void
    {
        $admin = $this->makeUser('superuser');
        $this->runAsSystem(fn () => $this->connection()->table('tenants')
            ->where('uuid', self::$tenantBUuid)->update(['status' => 'suspended']));

        self::assertSame(422, $this->adminStore($admin, self::$tenantBUuid)->getStatusCode());
        self::assertSame(422, $this->adminStore($admin, 'nosuchwsxyz1')->getStatusCode());
        self::assertFalse($this->hasRoute('PATCH', '/v1/admin/api-keys/{uuid}/tenant'));
    }

    public function testAKeyOfAWorkspaceBeingDeletedCannotBeRotatedOrCreated(): void
    {
        $tenant = $this->provisionWorkspace();
        $admin = $this->makeUser('superuser');
        $uuid = (string) $this->create($tenant)['key']->uuid;
        $this->runAsSystem(fn () => $this->connection()->table('tenants')
            ->where('uuid', $tenant)->update(['status' => 'deleted', 'deleted_at' => date('Y-m-d H:i:s')]));

        $rotated = $this->controller()->rotate(new RotateApiKeyData(grace_hours: 1), $uuid);
        self::assertSame(409, $rotated->getStatusCode(), (string) $rotated->getContent());
        self::assertSame(422, $this->adminStore($admin, $tenant)->getStatusCode());
        // A key created through the framework directly is refused too: nothing can be bound there.
        $this->expectException(\Glueful\Bindings\Exceptions\BindingRefusedException::class);
        ApiKeyService::create($this->appContext(), [
            'user_uuid' => 'user00000001',
            'name' => 'late',
            'binding' => new Binding('tenant', $tenant),
        ]);
    }

    // ---- deleting a workspace ------------------------------------------------------------------

    public function testPurgingAWorkspaceRevokesItsKeysAndDropsItsRecords(): void
    {
        $tenant = $this->provisionWorkspace();
        $first = $this->create($tenant);
        $firstUuid = (string) $first['key']->uuid;
        $rotated = $this->runAsSystem(fn () => ApiKeyService::rotate(
            $this->appContext(),
            $this->keyModel($firstUuid),
            1,
        ));
        $waiting = (string) $this->create(null)['key']->uuid;
        $this->pending()->record($waiting, $tenant);
        $other = (string) $this->create(self::$tenantAUuid)['key']->uuid;
        $handler = $this->container()->get(ApiKeysPurgeHandler::class);
        self::assertFalse($this->runAsSystem(fn () => $handler->verify($this->appContext(), $tenant, [])));

        $this->runAsSystem(fn () => $handler->purge($this->appContext(), $tenant, []));

        self::assertTrue($this->runAsSystem(fn () => $handler->verify($this->appContext(), $tenant, [])));
        foreach ([$firstUuid, (string) $rotated['new_uuid']] as $uuid) {
            self::assertNotNull($this->keyRowOf($uuid)['revoked_at'], 'rotated keys are revoked too');
        }
        self::assertFalse($this->pending()->isPending($waiting));
        self::assertNull($this->keyRowOf($other)['revoked_at'], 'another workspace keeps its keys');
    }

    // ---- helpers -------------------------------------------------------------------------------

    /** A key bound to $tenant, owned by $owner (the workspaces' owner by default); returns the plaintext. */
    private function bound(string $tenant, string $owner = 'user00000001'): string
    {
        return (string) $this->create($tenant, [], $owner)['plain'];
    }

    /**
     * @param array<string, mixed> $extra
     * @return array{key: ApiKey, plain: string}
     */
    private function create(?string $tenant, array $extra = [], string $owner = 'user00000001'): array
    {
        return $this->runAsSystem(fn () => ApiKeyService::create($this->appContext(), [
            'user_uuid' => $owner,
            'name' => 'ws-key-' . Utils::generateNanoID(6),
            'scopes' => ['*'],
            ...$extra,
            'binding' => $tenant === null ? null : new Binding('tenant', $tenant),
        ]));
    }

    /** @param array<string, string> $server */
    private function visit(string $tenant, string $path, ?string $key, array $server = []): Response
    {
        $server['HTTP_ACCEPT'] = 'application/json';
        if ($key !== null) {
            $server['HTTP_X_API_KEY'] = $key;
        }
        $request = Request::create($path, 'GET', [], [], [], $server);
        $response = $this->visitAsTenant($tenant, $request);
        (new Application($this->appContext()))->terminate($request, $response);

        return $response;
    }

    private function send(Request $request): Response
    {
        $app = new Application($this->appContext());
        $response = $app->handle($request);
        $app->terminate($request, $response);

        return $response;
    }

    private function assertStatus(int $expected, Response $response, string $label = ''): void
    {
        self::assertSame($expected, $response->getStatusCode(), $label . ' ' . (string) $response->getContent());
    }

    private function assertNotRefused(Response $response): void
    {
        self::assertNotContains($response->getStatusCode(), [401, 403], (string) $response->getContent());
    }

    private function adminStore(string $userUuid, string $tenantUuid): Response
    {
        $request = Request::create('/v1/admin/api-keys', 'POST');
        $request->attributes->set('user', ['uuid' => $userUuid]);

        return $this->runAsSystem(fn () => $this->controller()->store(
            new CreateApiKeyData(name: 'admin-' . Utils::generateNanoID(6), tenant_uuid: $tenantUuid),
            $request,
        ));
    }

    private function provisionWorkspace(): string
    {
        $uuid = Utils::generateNanoID(12);
        $this->container()->get(TenantProvisioner::class)->provisionDefault(
            $this->appContext(),
            $uuid,
            'keys-' . strtolower($uuid),
            'Keys ' . $uuid,
            'user00000001',
        );

        return $uuid;
    }

    private function membership(string $tenant, string $user): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->runAsSystem(fn () => $this->connection()->table('tenant_memberships')->insert([
            'uuid' => Utils::generateNanoID(12),
            'tenant_uuid' => $tenant,
            'user_uuid' => $user,
            'role' => 'member',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]));
    }

    private function makeUser(string $role): string
    {
        $uuid = Utils::generateNanoID(12);
        $this->runAsSystem(fn () => $this->connection()->table('users')->insert([
            'uuid' => $uuid,
            'username' => 'wskey_' . $uuid,
            'email' => $uuid . '@ws-keys.test',
            'password' => 'x',
            'status' => 'active',
            'two_factor_enabled' => false,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]));
        $this->users[] = $uuid;
        $aegis = $this->container()->get(AegisPermissionProvider::class);
        self::assertTrue($aegis->assignRole($uuid, $role));
        $aegis->invalidateAllCache();

        return $uuid;
    }

    private function keyModel(string $uuid): ApiKey
    {
        $key = ApiKey::query($this->appContext())->where('uuid', $uuid)->first();
        self::assertInstanceOf(ApiKey::class, $key);

        return $key;
    }

    /** @return array<string, mixed> */
    private function keyRowOf(string $uuid): array
    {
        $row = $this->runAsSystem(fn () => $this->connection()->table('api_keys')->where('uuid', $uuid)->first());
        self::assertIsArray($row);

        return $row;
    }

    /** @return array{0: ?string, 1: ?string} */
    private function bindingOf(string $uuid): array
    {
        $row = $this->keyRowOf($uuid);

        return [$row['binding_type'] ?? null, $row['binding_id'] ?? null];
    }

    /** @return array<string, mixed> */
    private function data(Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);
        self::assertIsArray($decoded, (string) $response->getContent());

        return (array) ($decoded['data'] ?? []);
    }

    private function hasRoute(string $method, string $path): bool
    {
        foreach ($this->container()->get(\Glueful\Routing\Router::class)->getAllRoutes() as $route) {
            if (strtoupper((string) $route['method']) === $method && (string) $route['path'] === $path) {
                return true;
            }
        }

        return false;
    }

    private function controller(): ApiKeyAdminController
    {
        return $this->container()->get(ApiKeyAdminController::class);
    }

    private function pending(): PendingApiKeyBindings
    {
        return $this->container()->get(PendingApiKeyBindings::class);
    }

    private function optionalAuth(): OptionalApiKeyAuthMiddleware
    {
        return $this->container()->get(OptionalApiKeyAuthMiddleware::class);
    }

    /** Runs the optional-auth middleware alone, then ends the request as the kernel would (the key pins it). */
    private function authenticateOnly(Request $request): Response
    {
        try {
            return $this->optionalAuth()->handle($request, static fn (): Response => new Response('passed'));
        } finally {
            $this->container()->get(\Glueful\Bootstrap\RequestLifecycle::class)->endRequest();
        }
    }
}
