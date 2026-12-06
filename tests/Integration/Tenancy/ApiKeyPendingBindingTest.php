<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Auth\ApiKey\ApiKeyService;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Content\Http\OptionalApiKeyAuthMiddleware;
use Thallo\Core\Http\Controllers\ApiKeyAdminController;
use Thallo\Core\Http\DTOs\CreateApiKeyData;
use Thallo\Core\Http\DTOs\RotateApiKeyData;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Tenancy\Adoption\AdoptionContributorRegistry;
use Thallo\Tenancy\ApiKeyBinding\ApiKeyAdoptionContributor;
use Thallo\Tenancy\ApiKeyBinding\ApiKeyBindingTransition;
use Thallo\Tenancy\ApiKeyBinding\PendingApiKeyBindings;
use Thallo\Tenancy\Http\Middleware\CollectionsTenantBindingMiddleware;
use Thallo\Tenancy\System\SystemFlags;
use Thallo\Tenancy\Tenant\SingleStoreTenant;

/**
 * API keys and workspaces on a site with workspaces off: a key meant for the single store is
 * recorded, not bound (the framework refuses bound keys while workspaces are not enforced), and
 * the record is what turning workspaces on binds. The workspaces-on behaviour is covered by
 * ApiKeyWorkspaceBindingTest (harness).
 */
final class ApiKeyPendingBindingTest extends AppTestCase
{
    private string $store;
    /** @var list<string> */
    private array $users = [];
    /** @var list<string> */
    private array $keys = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = $this->container()->get(SingleStoreTenant::class)
            ->ensure('pending-keys', 'Pending keys', $this->makeUser('superuser'));
    }

    protected function tearDown(): void
    {
        $connection = $this->connection();
        foreach ($this->keys as $key) {
            $connection->table('thallo_tenant_api_key_bindings')->where('api_key_uuid', $key)->delete();
        }
        $connection->table('api_keys')->where('user_uuid', 'LIKE', 'pk%')->delete();
        foreach ($this->users as $user) {
            $connection->table('api_keys')->where('user_uuid', $user)->delete();
            $connection->table('user_roles')->where('user_uuid', $user)->delete();
            $connection->table('users')->where('uuid', $user)->delete();
        }
        // As CollectionsTestCase: the single store this test established goes with it.
        $pdo = $connection->getPDO();
        $pdo->exec('DELETE FROM tenant_memberships');
        $pdo->exec('DELETE FROM tenants');
        $pdo->exec("DELETE FROM thallo_system_flags WHERE key LIKE 'tenancy.%'");
        $this->container()->get(SystemFlags::class)->clearCache();
        parent::tearDown();
    }

    public function testCreatingAStoreKeyRecordsItWithoutBindingIt(): void
    {
        $response = $this->store($this->makeUser('superuser'), $this->store);
        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $data = $this->data($response)['api_key'];
        $uuid = (string) $data['uuid'];
        $this->keys[] = $uuid;

        $row = $this->keyRow($uuid);
        self::assertNull($row['binding_type'], 'the framework binding stays empty while workspaces are off');
        self::assertNull($row['binding_id']);
        self::assertSame($this->store, $this->pending()->tenantFor($uuid));
        self::assertSame($this->store, $data['tenant_uuid']);
        self::assertTrue($data['tenant_pending']);
    }

    public function testAnotherWorkspaceIsRefusedWhileWorkspacesAreOff(): void
    {
        $other = $this->makeTenant('active');

        $response = $this->store($this->makeUser('superuser'), $other);

        self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('Workspaces are not on', (string) $response->getContent());
    }

    public function testAnInactiveWorkspaceIsRefused(): void
    {
        $suspended = $this->makeTenant('suspended');

        $response = $this->store($this->makeUser('superuser'), $suspended);

        self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        self::assertStringContainsString('not active', (string) $response->getContent());
    }

    public function testRotationCarriesTheRecordAndRevocationForgetsIt(): void
    {
        $old = $this->mint();
        $this->pending()->record($old, $this->store);

        $rotated = $this->controller()->rotate(new RotateApiKeyData(grace_hours: 1), $old);
        self::assertSame(200, $rotated->getStatusCode(), (string) $rotated->getContent());
        $new = (string) $this->data($rotated)['api_key']['uuid'];
        $this->keys[] = $new;
        self::assertSame($this->store, $this->pending()->tenantFor($new));
        self::assertNull($this->keyRow($new)['binding_type']);

        self::assertSame(200, $this->controller()->destroy($new)->getStatusCode());
        self::assertNull($this->pending()->tenantFor($new));
    }

    public function testTheWorkspaceCannotBeChangedAfterCreation(): void
    {
        self::assertFalse(method_exists(ApiKeyAdminController::class, 'updateTenant'));
        $routes = (string) file_get_contents(dirname(__DIR__, 3) . '/core/routes/admin.php');
        self::assertDoesNotMatchRegularExpression('#[\'"]/api-keys/\{uuid\}/tenant[\'"]#', $routes);
    }

    public function testAdoptionBindsOnlyRecordedLiveUnboundKeysForTheStore(): void
    {
        $recorded = $this->mint();
        $revoked = $this->mint();
        $boundElsewhere = $this->mint();
        $forAnother = $this->mint();
        $unrecorded = $this->mint();
        $owner = $this->keyRow($recorded)['user_uuid'];
        $other = $this->makeTenant('active');
        foreach ([$recorded, $revoked, $boundElsewhere] as $key) {
            $this->pending()->record($key, $this->store);
        }
        $this->pending()->record($forAnother, $other);
        $this->connection()->table('api_keys')->where('uuid', $revoked)
            ->update(['revoked_at' => date('Y-m-d H:i:s')]);
        $this->connection()->table('api_keys')->where('uuid', $boundElsewhere)
            ->update(['binding_type' => 'tenant', 'binding_id' => $other]);
        $memberships = $this->connection()->table('tenant_memberships')->count();

        $result = $this->transition()->adopt($this->store);

        self::assertSame([$recorded], $result['bound']);
        self::assertSame(['tenant', $this->store], $this->bindingOf($recorded));
        self::assertNull($this->pending()->tenantFor($recorded), 'a bound key loses its record');
        self::assertSame([null, null], $this->bindingOf($revoked), 'a revoked key is never revived');
        self::assertNull($this->pending()->tenantFor($revoked));
        self::assertSame(['tenant', $other], $this->bindingOf($boundElsewhere), 'never overwritten');
        self::assertArrayHasKey($boundElsewhere, $result['skipped']);
        self::assertSame($this->store, $this->pending()->tenantFor($boundElsewhere), 'its record is kept');
        self::assertSame([null, null], $this->bindingOf($forAnother));
        self::assertArrayHasKey($forAnother, $result['skipped']);
        self::assertSame([null, null], $this->bindingOf($unrecorded), 'an unrecorded key stays unbound');
        self::assertSame($memberships, $this->connection()->table('tenant_memberships')->count());
        self::assertSame(0, $this->connection()->table('tenant_memberships')->where('user_uuid', $owner)->count());

        // Idempotent: a second run binds nothing more and changes nothing.
        $again = $this->transition()->adopt($this->store);
        self::assertSame([], $again['bound']);
        self::assertSame(['tenant', $this->store], $this->bindingOf($recorded));
    }

    public function testReleaseRecordsTheDefaultWorkspacesKeysAgainAndUnbindsThem(): void
    {
        $bound = $this->mint();
        $revoked = $this->mint();
        $this->connection()->table('api_keys')->whereIn('uuid', [$bound, $revoked])
            ->update(['binding_type' => 'tenant', 'binding_id' => $this->store]);
        $this->connection()->table('api_keys')->where('uuid', $revoked)
            ->update(['revoked_at' => date('Y-m-d H:i:s')]);

        self::assertSame(1, $this->transition()->release($this->store));

        self::assertSame([null, null], $this->bindingOf($bound));
        self::assertSame($this->store, $this->pending()->tenantFor($bound));
        self::assertSame(['tenant', $this->store], $this->bindingOf($revoked), 'a revoked key is left alone');
        self::assertNull($this->pending()->tenantFor($revoked));

        // Turning workspaces on again binds the same key.
        self::assertSame([$bound], $this->transition()->adopt($this->store)['bound']);
    }

    public function testTheAdoptionContributorIsRegistered(): void
    {
        $ids = array_map(
            static fn ($contributor): string => $contributor->id(),
            $this->container()->get(AdoptionContributorRegistry::class)->all(),
        );

        self::assertContains(ApiKeyAdoptionContributor::ID, $ids);
    }

    public function testTurningWorkspacesOffReleasesTheKeys(): void
    {
        // The disable flip calls release() only when the transition is wired in.
        $enablement = $this->container()->get(\Thallo\Tenancy\Enablement\TenancyEnablement::class);
        $property = new \ReflectionProperty($enablement, 'apiKeyBindings');

        self::assertInstanceOf(ApiKeyBindingTransition::class, $property->getValue($enablement));
    }

    public function testCollectionsAcceptAnUnboundKeyInTheStoreAndRefuseAnotherWorkspace(): void
    {
        $key = $this->mint();
        $request = Request::create('/v1/collections/products');
        $request->attributes->set('api_key_uuid', $key);
        $result = $this->collections()->handle($request, static fn (): Response => new Response('passed'));
        self::assertSame('passed', $result->getContent());

        $other = ['HTTP_X_TENANT_ID' => 'otherTenant1'];
        $conflict = Request::create('/v1/collections/products', 'GET', [], [], [], $other);
        $conflict->attributes->set('api_key_uuid', $key);
        self::assertSame(403, $this->collections()->handle($conflict, fn () => new Response())->getStatusCode());

        $same = Request::create('/v1/collections/products', 'GET', [], [], [], ['HTTP_X_TENANT_ID' => $this->store]);
        $same->attributes->set('api_key_uuid', $key);
        self::assertSame('ok', $this->collections()->handle($same, fn () => new Response('ok'))->getContent());

        $anonymous = Request::create('/', 'GET', [], [], [], ['HTTP_X_TENANT_ID' => $this->store]);
        self::assertSame(403, $this->collections()->handle($anonymous, fn () => new Response())->getStatusCode());
    }

    public function testAPendingKeyStillWorksWhileWorkspacesAreOff(): void
    {
        $created = ApiKeyService::create($this->appContext(), [
            'user_uuid' => $this->makeUser('editor'),
            'name' => 'pending-works',
            'scopes' => ['content.read'],
        ]);
        $uuid = (string) $created['key']->uuid;
        $this->keys[] = $uuid;
        $this->pending()->record($uuid, $this->store);

        $request = Request::create('/v1/content/posts', 'GET', [], [], [], ['HTTP_X_API_KEY' => $created['plain']]);
        $result = $this->container()->get(OptionalApiKeyAuthMiddleware::class)
            ->handle($request, static fn (): Response => new Response('passed'));

        self::assertSame('passed', $result->getContent());
        self::assertSame($uuid, $request->attributes->get('api_key_uuid'));
        self::assertIsArray($request->attributes->get('user'), 'rate limiting by user reads this attribute');
    }

    public function testAnUnknownKeyIsA401(): void
    {
        $request = Request::create('/v1/content/posts', 'GET', [], [], [], ['HTTP_X_API_KEY' => 'not-a-real-key']);
        $result = $this->container()->get(OptionalApiKeyAuthMiddleware::class)
            ->handle($request, static fn (): Response => new Response('passed'));

        self::assertSame(401, $result->getStatusCode());
    }

    private function store(string $userUuid, string $tenantUuid): \Glueful\Http\Response
    {
        $request = Request::create('/v1/admin/api-keys', 'POST');
        $request->attributes->set('user', ['uuid' => $userUuid]);

        return $this->controller()->store(
            new CreateApiKeyData(name: 'pending-' . Utils::generateNanoID(6), tenant_uuid: $tenantUuid),
            $request,
        );
    }

    private function mint(): string
    {
        $created = ApiKeyService::create($this->appContext(), [
            'user_uuid' => 'pk' . Utils::generateNanoID(10),
            'name' => 'pending-' . Utils::generateNanoID(6),
            'scopes' => ['content.read'],
        ]);
        $uuid = (string) $created['key']->uuid;
        $this->keys[] = $uuid;

        return $uuid;
    }

    private function makeTenant(string $status): string
    {
        $uuid = Utils::generateNanoID(12);
        $now = date('Y-m-d H:i:s');
        $this->connection()->table('tenants')->insert([
            'uuid' => $uuid,
            'slug' => 'pk-' . strtolower($uuid),
            'name' => 'Pending keys ' . $uuid,
            'status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $uuid;
    }

    private function makeUser(string $role): string
    {
        $uuid = Utils::generateNanoID(12);
        $this->connection()->table('users')->insert([
            'uuid' => $uuid,
            'username' => 'pk_' . $uuid,
            'email' => $uuid . '@pending-keys.test',
            'password' => 'x',
            'status' => 'active',
            'two_factor_enabled' => false,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->users[] = $uuid;
        $aegis = $this->container()->get(AegisPermissionProvider::class);
        self::assertTrue($aegis->assignRole($uuid, $role));
        $aegis->invalidateAllCache();

        return $uuid;
    }

    /** @return array<string, mixed> */
    private function keyRow(string $uuid): array
    {
        $row = $this->connection()->table('api_keys')->where('uuid', $uuid)->first();
        self::assertIsArray($row);

        return $row;
    }

    /** @return array{0: ?string, 1: ?string} */
    private function bindingOf(string $uuid): array
    {
        $row = $this->keyRow($uuid);

        return [$row['binding_type'] ?? null, $row['binding_id'] ?? null];
    }

    /** @return array<string, mixed> */
    private function data(\Symfony\Component\HttpFoundation\Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);
        self::assertIsArray($decoded, (string) $response->getContent());

        return (array) ($decoded['data'] ?? []);
    }

    private function controller(): ApiKeyAdminController
    {
        return $this->container()->get(ApiKeyAdminController::class);
    }

    private function pending(): PendingApiKeyBindings
    {
        return $this->container()->get(PendingApiKeyBindings::class);
    }

    private function transition(): ApiKeyBindingTransition
    {
        return $this->container()->get(ApiKeyBindingTransition::class);
    }

    private function collections(): CollectionsTenantBindingMiddleware
    {
        return $this->container()->get(CollectionsTenantBindingMiddleware::class);
    }
}
