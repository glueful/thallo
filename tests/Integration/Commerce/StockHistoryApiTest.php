<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Commerce;

use Glueful\Auth\ApiKey\ApiKeyService;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Extensions\Aegis\Repositories\PermissionRepository;
use Glueful\Extensions\Aegis\Repositories\RolePermissionRepository;
use Glueful\Extensions\Commerce\Catalog\CatalogService;
use Glueful\Extensions\Commerce\Inventory\InventoryService;
use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * Stock history and write-offs through Thallo's Commerce admin mount (stock history design,
 * glueful/commerce 1.20): movement rows name what moved, write-offs total by reason, and both are
 * read routes behind View commerce. Workspace isolation is {@see StockHistoryTenancyTest}.
 *
 * Seed: one product, variant C (cost 100) and variant U (no cost). C receives 10, then 2 are
 * damaged (snapshot 100); U receives 5, then 1 is lost (no snapshot).
 */
final class StockHistoryApiTest extends AppTestCase
{
    /** @var list<string> */
    private array $users = [];
    /** @var list<string> */
    private array $roles = [];

    private string $productUuid = '';
    private string $costedUuid = '';
    private string $uncostedUuid = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->truncate();
        $this->seed();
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

    public function testMovementRowsNameWhatMoved(): void
    {
        [$status, $json] = $this->call($this->keyFor('v', ['commerce.view']), '/stock/movements?variant_uuid='
            . $this->costedUuid);

        self::assertSame(200, $status, (string) json_encode($json));
        $rows = $json['data'];
        self::assertCount(2, $rows);
        foreach ($rows as $row) {
            self::assertSame($this->productUuid, $row['product_uuid']);
            self::assertSame('History lamp', $row['product_name']);
            self::assertSame('history-lamp-c', $row['sku']);
        }
        self::assertSame(['damaged', 'received'], array_column($rows, 'reason'));
        self::assertSame('cracked in transit', $rows[0]['note']);
    }

    public function testWriteOffsTotalByReason(): void
    {
        [$status, $json] = $this->call(
            $this->keyFor('vc', ['commerce.view', 'commerce.costs.view']),
            '/stock/write-offs',
        );

        self::assertSame(200, $status, (string) json_encode($json));
        $byReason = array_column($json['data']['reasons'], null, 'reason');
        self::assertSame(2, $byReason['damaged']['quantity']);
        self::assertSame(200, $byReason['damaged']['cost_minor']);
        self::assertSame(0, $byReason['damaged']['quantity_without_cost']);
        self::assertSame(1, $byReason['lost']['quantity']);
        self::assertSame(1, $byReason['lost']['quantity_without_cost']);
        self::assertSame(3, $json['data']['totals']['quantity']);
        self::assertSame(2, $json['data']['totals']['movement_count']);
    }

    public function testWriteOffsWithoutViewCostsCarryNoValue(): void
    {
        [$status, $json] = $this->call($this->keyFor('v', ['commerce.view']), '/stock/write-offs');

        self::assertSame(200, $status, (string) json_encode($json));
        $encoded = (string) json_encode($json['data']);
        self::assertStringNotContainsString('cost_minor', $encoded);
        self::assertStringNotContainsString('quantity_without_cost', $encoded);
        self::assertSame(3, $json['data']['totals']['quantity'], 'units stay visible');
    }

    public function testHistoryNeedsViewCommerce(): void
    {
        $key = $this->keyFor('none', ['commerce.costs.view']);
        foreach (['/stock/movements', '/stock/write-offs'] as $path) {
            [$status] = $this->call($key, $path);
            self::assertSame(403, $status, $path);
        }
    }

    private function seed(): void
    {
        $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
            'slug' => 'history-lamp', 'name' => 'History lamp', 'status' => 'active', 'type' => 'physical',
            'variants' => [
                ['sku' => 'history-lamp-c', 'price' => 1200, 'currency' => 'USD',
                    'option_values' => ['size' => 'c'], 'cost_price' => 100],
                ['sku' => 'history-lamp-u', 'price' => 1200, 'currency' => 'USD',
                    'option_values' => ['size' => 'u']],
            ],
        ]);
        $this->productUuid = (string) $product['uuid'];
        $bySku = array_column($product['variants'], 'uuid', 'sku');
        $this->costedUuid = (string) $bySku['history-lamp-c'];
        $this->uncostedUuid = (string) $bySku['history-lamp-u'];

        $inventory = $this->container()->get(InventoryService::class);
        $inventory->adjustAt($this->appContext(), $this->costedUuid, 10, 'received', null, null, null, 100);
        $inventory->adjustAt($this->appContext(), $this->costedUuid, -2, 'damaged', null, null, 'cracked in transit');
        $inventory->adjustAt($this->appContext(), $this->uncostedUuid, 5, 'received');
        $inventory->adjustAt($this->appContext(), $this->uncostedUuid, -1, 'lost');
    }

    private function truncate(): void
    {
        $pdo = $this->connection()->getPDO();
        $tables = ['commerce_stock_movements', 'commerce_stock_levels', 'commerce_variants', 'commerce_products'];
        foreach ($tables as $table) {
            $pdo->exec('DELETE FROM ' . $table);
        }
    }

    /** @param list<string> $permissions @return string API key */
    private function keyFor(string $label, array $permissions): string
    {
        $user = Utils::generateNanoID(12);
        $this->users[] = $user;
        $this->connection()->table('users')->insert([
            'uuid' => $user, 'username' => 'stock_' . $label . '_' . substr($user, 0, 6),
            'email' => $user . '@example.test', 'password' => 'x', 'status' => 'active',
            'two_factor_enabled' => false, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $role = 'stock_' . strtolower($label) . '_' . strtolower(substr($user, 0, 6));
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
            'user_uuid' => $user, 'name' => 'stock-history-' . $label, 'scopes' => $permissions,
        ])['plain'];
    }

    /** @return array{int, array<string,mixed>} */
    private function call(string $key, string $path): array
    {
        $request = Request::create('/v1/admin/commerce' . $path, 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer unused-clears-the-auth-middleware-bearer-gate',
            'HTTP_X_API_KEY' => $key,
        ]);
        $response = $this->handle($request);

        return [$response->getStatusCode(), (array) json_decode((string) $response->getContent(), true)];
    }
}
