<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Commerce;

use Glueful\Auth\ApiKey\ApiKeyService;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Extensions\Aegis\Repositories\PermissionRepository;
use Glueful\Extensions\Aegis\Repositories\RolePermissionRepository;
use Glueful\Extensions\Commerce\Catalog\CatalogService;
use Glueful\Extensions\Commerce\Inventory\InventoryService;
use Glueful\Extensions\Commerce\Orders\DraftFinalizationService;
use Glueful\Extensions\Commerce\Orders\DraftOrderService;
use Glueful\Extensions\Commerce\Orders\OrderPaymentService;
use Glueful\Extensions\Commerce\Support\CostFields;
use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * "View costs" / "Edit costs" on the admin API (cost, barcode and scanning design §4, §5).
 * Commerce 1.19 strips every cost field from admin responses and refuses any cost write unless
 * the host's CostAccessPolicy allows it; Thallo answers from `commerce.costs.view` /
 * `commerce.costs.edit`. Driven through the real kernel with API-key auth, as
 * {@see AdminMountParityTest}'s smoke test is.
 *
 * Users: M holds `commerce.manage` only; V adds `commerce.costs.view`; E adds `commerce.costs.edit`.
 */
final class CostAccessTest extends AppTestCase
{
    private const COST = 300;
    private const BARCODE = '4006381333931';

    /** @var list<string> */
    private array $users = [];
    /** @var list<string> */
    private array $roles = [];

    private string $productUuid = '';
    private string $variantUuid = '';
    private string $orderUuid = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->truncate();
        $this->seedCatalogAndOrder();
    }

    protected function tearDown(): void
    {
        $db = $this->connection();
        if ($this->users !== []) {
            $db->table('api_keys')->whereIn('user_uuid', $this->users)->forceDelete();
            $db->table('user_roles')->whereIn('user_uuid', $this->users)->forceDelete();
            $db->table('users')->whereIn('uuid', $this->users)->forceDelete();
        }
        if ($this->roles !== []) {
            $db->table('role_permissions')->whereIn('role_uuid', $this->roles)->forceDelete();
            $db->table('roles')->whereIn('uuid', $this->roles)->forceDelete();
        }
        $this->container()->get(AegisPermissionProvider::class)->invalidateAllCache();
        $this->truncate();
        parent::tearDown();
    }

    private function truncate(): void
    {
        $pdo = $this->connection()->getPDO();
        foreach (
            [
                'commerce_stock_movements', 'commerce_stock_levels', 'commerce_order_events',
                'commerce_order_lines', 'commerce_orders', 'commerce_variants', 'commerce_products',
            ] as $table
        ) {
            $pdo->exec('DELETE FROM ' . $table);
        }
    }

    private function seedCatalogAndOrder(): void
    {
        $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
            'slug' => 'cost-lamp', 'name' => 'Cost lamp', 'status' => 'active', 'type' => 'physical',
            'variants' => [[
                'sku' => 'cost-lamp-1', 'price' => 1200, 'currency' => 'USD', 'option_values' => [],
                'cost_price' => self::COST, 'barcode' => self::BARCODE,
            ]],
        ]);
        $this->productUuid = (string) $product['uuid'];
        $this->variantUuid = (string) $product['variants'][0]['uuid'];

        $this->container()->get(InventoryService::class)->adjustAt(
            $this->appContext(),
            $this->variantUuid,
            10,
            'received',
            null,
            null,
            null,
            self::COST,
        );

        $drafts = $this->container()->get(DraftOrderService::class);
        $draft = $drafts->create($this->appContext(), ['fulfillment_mode' => 'in_store']);
        $uuid = (string) $draft['order']['uuid'];
        $priced = $drafts->addLine($this->appContext(), $uuid, ['variant_uuid' => $this->variantUuid, 'quantity' => 1]);
        $this->container()->get(DraftFinalizationService::class)->finalize(
            $this->appContext(),
            $uuid,
            'cost-access-' . Utils::generateNanoID(8),
            (int) $priced['order']['draft_revision'],
        );
        $this->orderUuid = $uuid;
        // Paid, so the products report counts it (and its cost).
        self::assertTrue($this->container()->get(OrderPaymentService::class)->markPaid($this->appContext(), '', $uuid));
    }

    /** @param list<string> $permissions @return string API key */
    private function keyFor(string $label, array $permissions): string
    {
        $user = Utils::generateNanoID(12);
        $this->users[] = $user;
        $this->connection()->table('users')->insert([
            'uuid' => $user, 'username' => 'cost_' . $label . '_' . substr($user, 0, 6),
            'email' => $user . '@example.test', 'password' => 'x', 'status' => 'active',
            'two_factor_enabled' => false, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $role = 'cost_' . strtolower($label) . '_' . strtolower(substr($user, 0, 6));
        $roleUuid = Utils::generateNanoID(12);
        $this->roles[] = $roleUuid;
        $this->connection()->table('roles')->insert([
            'uuid' => $roleUuid, 'name' => $role, 'slug' => $role, 'description' => 'test role',
            'level' => 30, 'is_system' => false, 'status' => 'active',
        ]);
        $repository = new PermissionRepository($this->connection());
        $assign = new RolePermissionRepository($this->connection());
        foreach ($permissions as $slug) {
            $permission = $repository->findPermissionBySlug($slug);
            self::assertNotNull($permission, "permission {$slug} must exist");
            $assign->assignPermissionToRole($roleUuid, $permission->getUuid(), []);
        }
        $provider = $this->container()->get(AegisPermissionProvider::class);
        self::assertTrue($provider->assignRole($user, $role));
        $provider->invalidateAllCache();

        return (string) ApiKeyService::create($this->appContext(), [
            'user_uuid' => $user, 'name' => 'cost-access-' . $label, 'scopes' => $permissions,
        ])['plain'];
    }

    private function manageOnly(): string
    {
        return $this->keyFor('m', ['commerce.manage']);
    }

    private function viewer(): string
    {
        return $this->keyFor('v', ['commerce.manage', 'commerce.costs.view']);
    }

    private function editor(): string
    {
        return $this->keyFor('e', ['commerce.manage', 'commerce.costs.edit']);
    }

    /** @param array<string,mixed>|null $body @return array{int, array<string,mixed>} */
    private function call(string $key, string $method, string $path, ?array $body = null): array
    {
        $request = Request::create(
            '/v1/admin/commerce' . $path,
            $method,
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer unused-clears-the-auth-middleware-bearer-gate',
                'HTTP_X_API_KEY' => $key,
            ],
            $body === null ? null : (string) json_encode($body),
        );
        $response = $this->handle($request);

        return [$response->getStatusCode(), (array) json_decode((string) $response->getContent(), true)];
    }

    /** @return list<string> every cost-class key found at any depth, with its path */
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

    private function storedCost(): ?int
    {
        $row = $this->connection()->table('commerce_variants')->select(['cost_price'])
            ->where('uuid', '=', $this->variantUuid)->first();

        return $row['cost_price'] === null ? null : (int) $row['cost_price'];
    }

    /** @return array<string,string> label => path */
    private function costBearingReads(): array
    {
        return [
            'product show' => '/products/' . $this->productUuid,
            'order show' => '/orders/' . $this->orderUuid,
            'stock movements' => '/stock/movements',
            'stock write-offs' => '/stock/write-offs',
            'products report' => '/reports/products?from=' . date('Y-m-d', strtotime('-7 days'))
                . '&to=' . date('Y-m-d', strtotime('+1 day')),
        ];
    }

    public function testDeniedReadsCarryNoCostKeyAtAnyDepth(): void
    {
        $key = $this->manageOnly();
        foreach ($this->costBearingReads() as $label => $path) {
            [$status, $json] = $this->call($key, 'GET', $path);
            self::assertSame(200, $status, $label . ': ' . json_encode($json));
            self::assertSame([], self::costKeys($json), $label . ' carries no cost field');
        }
        [, $product] = $this->call($key, 'GET', '/products/' . $this->productUuid);
        self::assertStringContainsString(self::BARCODE, (string) json_encode($product), 'barcode is not private');
    }

    public function testViewOnlyUserReadsCost(): void
    {
        $key = $this->viewer();
        [, $product] = $this->call($key, 'GET', '/products/' . $this->productUuid);
        self::assertContains('.data.variants.0.cost_price', self::costKeys($product));
        self::assertSame(self::COST, $product['data']['variants'][0]['cost_price']);
        [, $order] = $this->call($key, 'GET', '/orders/' . $this->orderUuid);
        self::assertSame(self::COST, $order['data']['lines'][0]['unit_cost']);
        // Every read the denied test walks really carries cost for a viewer, so its empty result
        // proves stripping, not absence.
        foreach ($this->costBearingReads() as $label => $path) {
            [, $json] = $this->call($key, 'GET', $path);
            self::assertNotSame([], self::costKeys($json), $label . ' carries cost for a viewer');
        }
    }

    /** @return array<string,array{string,string,array<string,mixed>}> */
    private function costWrites(): array
    {
        return [
            'set cost' => ['PATCH', '/variants/' . $this->variantUuid, ['cost_price' => 500]],
            'clear cost with null' => ['PATCH', '/variants/' . $this->variantUuid, ['cost_price' => null]],
            'create variant with cost' => ['POST', '/products/' . $this->productUuid . '/variants', [
                'sku' => 'cost-lamp-2', 'price' => 1200, 'currency' => 'USD', 'option_values' => [],
                'cost_price' => 100,
            ]],
            'create product with variant cost' => ['POST', '/products', [
                'slug' => 'cost-lamp-new', 'name' => 'New lamp', 'status' => 'draft', 'type' => 'physical',
                'variants' => [['sku' => 'cost-new-1', 'price' => 900, 'currency' => 'USD', 'option_values' => [],
                    'cost_price' => 100]],
            ]],
            'bulk price change with a cost' => ['POST', '/variants/bulk-price', [
                'items' => [['uuid' => $this->variantUuid, 'price' => 1300, 'cost_price' => 100]],
            ]],
            'receive stock with unit cost' => ['POST', '/stock/' . $this->variantUuid . '/adjust', [
                'delta' => 5, 'reason' => 'received', 'unit_cost' => self::COST,
            ]],
        ];
    }

    private function assertWritesRefused(string $key, string $who): void
    {
        foreach ($this->costWrites() as $label => [$method, $path, $body]) {
            [$status, $json] = $this->call($key, $method, $path, $body);
            self::assertSame(403, $status, "{$who}: {$label}: " . json_encode($json));
        }
        self::assertSame(self::COST, $this->storedCost(), "{$who}: stored cost unchanged");
        self::assertSame(0, $this->connection()->table('commerce_variants')
            ->whereIn('sku', ['cost-lamp-2', 'cost-new-1'])->count(), "{$who}: nothing created");
        self::assertSame(
            1,
            $this->connection()->table('commerce_stock_movements')
            ->where('variant_uuid', '=', $this->variantUuid)->where('reason', '=', 'received')->count(),
            "{$who}: only the seeded receipt"
        );
    }

    public function testManageOnlyUserCannotWriteCost(): void
    {
        $this->assertWritesRefused($this->manageOnly(), 'manage only');
    }

    public function testViewOnlyUserCannotSetCost(): void
    {
        $this->assertWritesRefused($this->viewer(), 'view only');
    }

    public function testViewOnlyUserCannotClearCostWithNull(): void
    {
        [$status] = $this->call($this->viewer(), 'PATCH', '/variants/' . $this->variantUuid, ['cost_price' => null]);
        self::assertSame(403, $status);
        self::assertSame(self::COST, $this->storedCost());
    }

    public function testManageWithoutCostEditCanStillUpdatePrice(): void
    {
        $path = '/variants/' . $this->variantUuid;
        [$status, $json] = $this->call($this->manageOnly(), 'PATCH', $path, ['price' => 1500]);
        self::assertSame(200, $status, (string) json_encode($json));
        self::assertSame(self::COST, $this->storedCost());
    }

    public function testEditorSetsAndClearsCost(): void
    {
        $key = $this->editor();
        [$status] = $this->call($key, 'PATCH', '/variants/' . $this->variantUuid, ['cost_price' => 500]);
        self::assertSame(200, $status);
        self::assertSame(500, $this->storedCost());
        [$status] = $this->call($key, 'PATCH', '/variants/' . $this->variantUuid, ['cost_price' => null]);
        self::assertSame(200, $status);
        self::assertNull($this->storedCost());
    }

    public function testMetaReportsCostFlags(): void
    {
        foreach (
            [
                'manage only' => [$this->manageOnly(), false, false],
                'view only' => [$this->viewer(), true, false],
                'editor' => [$this->editor(), true, true],
            ] as $who => [$key, $view, $edit]
        ) {
            [$status, $json] = $this->call($key, 'GET', '/meta');
            self::assertSame(200, $status, $who);
            self::assertSame($view, $json['data']['can_view_costs'] ?? null, "{$who}: can_view_costs");
            self::assertSame($edit, $json['data']['can_edit_costs'] ?? null, "{$who}: can_edit_costs");
        }
    }

    public function testThalloCommerceRoutesCarryCostAccess(): void
    {
        $seen = 0;
        foreach ($this->router()->getAllRoutes() as $route) {
            $name = $route['name'] ?? '';
            if (!is_string($name) || !str_starts_with($name, 'thallo.commerce.admin.')) {
                continue;
            }
            $seen++;
            /** @var list<string> $middleware */
            $middleware = $route['middleware'];
            $last = count($middleware) - 1;
            self::assertSame('commerce_cost_access', $middleware[$last] ?? null, "{$name} ends in the cost filter");
            self::assertStringStartsWith(
                'content_permission:',
                (string) ($middleware[$last - 1] ?? ''),
                "{$name} runs its permission check just before the cost filter",
            );
        }
        self::assertGreaterThan(5, $seen);

        [$status, $json] = $this->call($this->manageOnly(), 'GET', '/orders/search?q=' . urlencode('cost'));
        self::assertSame(200, $status, (string) json_encode($json));
        self::assertSame([], self::costKeys($json));
    }
}
