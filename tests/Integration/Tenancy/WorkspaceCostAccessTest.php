<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Application;
use Glueful\Auth\AuthenticationService;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Extensions\Commerce\Catalog\CatalogService;
use Glueful\Extensions\Commerce\Support\CostFields;
use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Content\Authorization\TenantRoleOverrideRepository;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;

/**
 * View costs / Edit costs inside workspaces (cost, barcode and scanning design §2, §4): the
 * workspace role decides, in that workspace. The same person can see and set costs in workspace A
 * and not in B; a workspace's revoke override takes them away; and a global Aegis grant (the
 * administrator role holds both through migration 018) never reaches inside a workspace whose role
 * lacks them, as with an install whose config/tenancy.php predates the slugs.
 *
 * Opt-in, like every retrofit suite: THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class WorkspaceCostAccessTest extends RetrofittedTenantTestCase
{
    private const COST = 300;

    /** @var list<string> */
    private array $users = [];
    /** @var array<string,string> tenant => variant uuid */
    private array $variants = [];

    protected static function servesPublicPages(): bool
    {
        return true;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->armFullResolution();
        foreach (['a' => self::$tenantAUuid, 'b' => self::$tenantBUuid] as $name => $tenant) {
            $this->variants[$tenant] = (string) $this->runAsTenant($tenant, fn () => $this->container()
                ->get(CatalogService::class)->createProduct($this->appContext(), [
                    'slug' => 'cost-lamp-' . $name . '-' . strtolower(Utils::generateNanoID(5)),
                    'name' => 'Lamp ' . $name, 'status' => 'active', 'type' => 'physical',
                    'variants' => [['sku' => 'cost-' . $name . '-' . Utils::generateNanoID(5), 'price' => 1200,
                        'currency' => 'USD', 'option_values' => [], 'cost_price' => self::COST]],
                ])['variants'][0]['uuid']);
        }
    }

    protected function tearDown(): void
    {
        $this->runAsSystem(function (): void {
            $db = $this->connection();
            foreach (['commerce_variants', 'commerce_products'] as $table) {
                $db->getPDO()->exec('DELETE FROM ' . $table);
            }
            $db->table('tenant_role_overrides')->whereIn('tenant_uuid', [self::$tenantAUuid, self::$tenantBUuid])
                ->forceDelete();
            foreach ($this->users as $uuid) {
                $db->table('tenant_memberships')->where('user_uuid', '=', $uuid)->delete();
                $db->table('user_roles')->where('user_uuid', '=', $uuid)->delete();
                $db->table('users')->where('uuid', '=', $uuid)->delete();
            }
        });
        $this->users = [];
        $this->variants = [];
        parent::tearDown();
    }

    public function testSameUserSeesAndEditsCostInAButNotB(): void
    {
        $user = $this->makeUser('editor');
        $this->membership(self::$tenantAUuid, $user, 'admin');
        $this->membership(self::$tenantBUuid, $user, 'member');
        $this->memberManagesCommerceIn(self::$tenantBUuid);
        $token = $this->tokenFor($user);

        $this->assertCostAccess($token, self::$tenantAUuid, true, true);
        $this->assertCostDenied($token, self::$tenantBUuid);
    }

    public function testWorkspaceRevokeOverrideDeniesCost(): void
    {
        $user = $this->makeUser('editor');
        $this->membership(self::$tenantAUuid, $user, 'admin');
        $this->membership(self::$tenantBUuid, $user, 'admin');
        $repository = $this->container()->get(TenantRoleOverrideRepository::class);
        $this->runAsSystem(fn () => $this->connection()->transaction(
            fn () => $repository->reconcileRoleOverridesInTransaction(
                self::$tenantBUuid,
                'admin',
                [],
                ['commerce.costs.view', 'commerce.costs.edit'],
                null,
            ),
        ));
        $token = $this->tokenFor($user);

        $this->assertCostAccess($token, self::$tenantAUuid, true, true);
        $this->assertCostDenied($token, self::$tenantBUuid);
    }

    /**
     * An install whose config/tenancy.php predates the cost slugs gives its workspace roles none of
     * them; `member` here stands for such a role. The person also holds the global administrator
     * role, which carries both through migration 018 — that grant must not reach inside.
     */
    public function testOldRoleMatrixStaysDeniedDespiteGlobalAdministratorGrant(): void
    {
        $user = $this->makeUser('administrator');
        $permissions = \Glueful\Permissions\PermissionManager::getInstance(null, $this->appContext());
        self::assertTrue($permissions->can($user, 'commerce.costs.edit', 'system'), 'globally granted');
        $this->membership(self::$tenantBUuid, $user, 'member');
        $this->memberManagesCommerceIn(self::$tenantBUuid);

        $this->assertCostDenied($this->tokenFor($user), self::$tenantBUuid);
    }

    /**
     * `member` in this workspace manages commerce but holds no cost slug — exactly the shape an
     * old config/tenancy.php gives `admin` — so a denial below is about costs, not commerce.
     */
    private function memberManagesCommerceIn(string $tenant): void
    {
        $repository = $this->container()->get(TenantRoleOverrideRepository::class);
        $this->runAsSystem(fn () => $this->connection()->transaction(
            fn () => $repository->reconcileRoleOverridesInTransaction(
                $tenant,
                'member',
                ['commerce.view', 'commerce.manage'],
                [],
                null,
            ),
        ));
    }

    private function assertCostAccess(string $token, string $tenant, bool $view, bool $edit): void
    {
        $meta = $this->data($this->call('GET', '/meta', $token, $tenant));
        self::assertSame($view, $meta['can_view_costs'] ?? null, 'can_view_costs');
        self::assertSame($edit, $meta['can_edit_costs'] ?? null, 'can_edit_costs');

        $variant = $this->variants[$tenant];
        $read = $this->call('GET', '/products/' . $this->productOf($tenant), $token, $tenant);
        self::assertSame(200, $read->getStatusCode(), (string) $read->getContent());
        self::assertSame(self::COST, $this->data($read)['variants'][0]['cost_price'] ?? null);

        $write = $this->call('PATCH', '/variants/' . $variant, $token, $tenant, ['cost_price' => 500]);
        self::assertSame(200, $write->getStatusCode(), (string) $write->getContent());
        self::assertSame(500, $this->storedCost($tenant));
    }

    private function assertCostDenied(string $token, string $tenant): void
    {
        // The caller manages commerce here, so every refusal below is about costs.
        $metaResponse = $this->call('GET', '/meta', $token, $tenant);
        self::assertSame(200, $metaResponse->getStatusCode(), (string) $metaResponse->getContent());
        $meta = $this->data($metaResponse);
        self::assertTrue($meta['can_manage'] ?? null, 'manages commerce in this workspace');
        self::assertFalse($meta['can_view_costs'] ?? null, 'can_view_costs');
        self::assertFalse($meta['can_edit_costs'] ?? null, 'can_edit_costs');

        $read = $this->call('GET', '/products/' . $this->productOf($tenant), $token, $tenant);
        self::assertSame(200, $read->getStatusCode(), (string) $read->getContent());
        self::assertSame([], self::costKeys(json_decode((string) $read->getContent(), true)));

        foreach ([['cost_price' => 500], ['cost_price' => null]] as $body) {
            $write = $this->call('PATCH', '/variants/' . $this->variants[$tenant], $token, $tenant, $body);
            self::assertSame(403, $write->getStatusCode(), (string) $write->getContent());
        }
        $price = $this->call('PATCH', '/variants/' . $this->variants[$tenant], $token, $tenant, ['price' => 1500]);
        self::assertSame(200, $price->getStatusCode(), 'a price edit still works: ' . $price->getContent());
        self::assertSame(self::COST, $this->storedCost($tenant));
    }

    /** @return list<string> */
    private static function costKeys(mixed $data, string $path = ''): array
    {
        if (!is_array($data)) {
            return [];
        }
        $found = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, CostFields::KEYS, true)) {
                $found[] = $path . '.' . $key;
            }
            $found = [...$found, ...self::costKeys($value, $path . '.' . $key)];
        }

        return $found;
    }

    private function productOf(string $tenant): string
    {
        return (string) $this->runAsSystem(fn () => $this->connection()->table('commerce_variants')
            ->select(['product_uuid'])->where('uuid', '=', $this->variants[$tenant])->first()['product_uuid']);
    }

    private function storedCost(string $tenant): ?int
    {
        $row = $this->runAsSystem(fn () => $this->connection()->table('commerce_variants')
            ->select(['cost_price'])->where('uuid', '=', $this->variants[$tenant])->first());

        return $row['cost_price'] === null ? null : (int) $row['cost_price'];
    }

    private function membership(string $tenant, string $user, string $role): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->runAsSystem(fn () => $this->connection()->table('tenant_memberships')->insert([
            'uuid' => Utils::generateNanoID(12), 'tenant_uuid' => $tenant, 'user_uuid' => $user,
            'role' => $role, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]));
    }

    private function makeUser(string $role): string
    {
        $uuid = Utils::generateNanoID(12);
        $this->connection()->table('users')->insert([
            'uuid' => $uuid, 'username' => 'cost_' . $uuid, 'email' => $uuid . '@workspace-costs.test',
            'password' => 'x', 'status' => 'active', 'two_factor_enabled' => false,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->users[] = $uuid;
        $aegis = $this->container()->get(AegisPermissionProvider::class);
        self::assertTrue($aegis->assignRole($uuid, $role));
        $aegis->invalidateAllCache();

        return $uuid;
    }

    private function tokenFor(string $user): string
    {
        $row = $this->connection()->table('users')->where('uuid', '=', $user)->first();
        self::assertIsArray($row);
        $session = $this->container()->get(AuthenticationService::class)->issueSession($row);
        self::assertIsString($session['access_token'] ?? null);

        return (string) $session['access_token'];
    }

    /** As the admin sends it: in the workspace picked in the sidebar. @param array<string,mixed>|null $body */
    private function call(string $method, string $path, string $token, string $tenant, ?array $body = null): Response
    {
        $request = Request::create(
            '/v1/admin/commerce' . $path,
            $method,
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer ' . $token],
            $body === null ? null : (string) json_encode($body),
        );
        $request->headers->set('X-Tenant-Id', $tenant);
        $app = new Application($this->appContext());
        $response = $app->handle($request);
        $app->terminate($request, $response);

        return $response;
    }

    /** @return array<string,mixed> */
    private function data(Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);
        self::assertIsArray($decoded, (string) $response->getContent());

        return (array) ($decoded['data'] ?? []);
    }
}
