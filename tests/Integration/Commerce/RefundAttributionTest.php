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
use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * Refund line attribution through Thallo's Commerce admin mount (cost plan Task 8, spec §9, on
 * glueful/commerce 1.21): the requests the refund form sends, and what they do to stock and to
 * the products report. Pins Commerce's behaviour as Thallo uses it.
 *
 * Seed: variant A (price 1000, cost 300) and B (price 500, cost 200), 10 of each received. One
 * paid order: 2 × A and 1 × B, with shipping set to 500.
 */
final class RefundAttributionTest extends AppTestCase
{
    private const SHIPPING = 500;

    /** @var list<string> */
    private array $users = [];
    /** @var list<string> */
    private array $roles = [];

    private string $variantA = '';
    private string $variantB = '';
    private string $orderUuid = '';
    private string $lineA = '';
    private string $lineB = '';
    private string $key = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->truncate();
        $this->seed();
        $this->key = $this->keyFor(['commerce.view', 'commerce.manage', 'commerce.costs.view']);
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

    public function testAMoneyOnlyRefundStoresAQuantityZeroLineAndLeavesCostAlone(): void
    {
        $before = $this->reportRow($this->variantA);

        [$status, $json] = $this->refund(250, [['order_line_uuid' => $this->lineA, 'quantity' => 0, 'amount' => 250]]);

        self::assertContains($status, [200, 201], (string) json_encode($json));
        $stored = $this->connection()->table('commerce_refund_lines')
            ->where('order_line_uuid', '=', $this->lineA)->get();
        self::assertCount(1, $stored);
        self::assertSame(0, (int) $stored[0]['quantity']);
        $after = $this->reportRow($this->variantA);
        self::assertSame($before['cost_minor'], $after['cost_minor']);
        self::assertGreaterThan($before['net_refunded_minor'], $after['net_refunded_minor']);
    }

    public function testReturningTwoAtACostOf300LowersCostByExactly600(): void
    {
        $before = $this->reportRow($this->variantA);

        [$status, $json] = $this->refund(2000, [
            ['order_line_uuid' => $this->lineA, 'quantity' => 2, 'amount' => 2000],
        ]);

        self::assertContains($status, [200, 201], (string) json_encode($json));
        self::assertSame($before['cost_minor'] - 600, $this->reportRow($this->variantA)['cost_minor']);
    }

    public function testUnassignedMoneyIsBoundedByTheShippingLeft(): void
    {
        // A first refund with no lines leaves 300 unassigned: 200 of the 500 shipping remains.
        [$status] = $this->refund(300, []);
        self::assertContains($status, [200, 201]);

        $line = [['order_line_uuid' => $this->lineB, 'quantity' => 0, 'amount' => 100]];
        [$refused, $json] = $this->refund(100 + 201, $line);
        self::assertSame(422, $refused, (string) json_encode($json));
        self::assertStringContainsString('remaining refundable shipping', (string) json_encode($json));

        [$allowed, $json] = $this->refund(100 + 200, $line);
        self::assertContains($allowed, [200, 201], (string) json_encode($json));
    }

    public function testAfterAnOverShippingRefundAFullyAssignedRefundStillSucceeds(): void
    {
        [$status] = $this->refund(800, []);
        self::assertContains($status, [200, 201]);

        [$assigned, $json] = $this->refund(500, [
            ['order_line_uuid' => $this->lineA, 'quantity' => 1, 'amount' => 500],
        ]);
        self::assertContains($assigned, [200, 201], (string) json_encode($json));

        [$refused, $json] = $this->refund(101, [['order_line_uuid' => $this->lineB, 'quantity' => 0, 'amount' => 100]]);
        self::assertSame(422, $refused);
        self::assertStringContainsString('remaining refundable shipping', (string) json_encode($json));
    }

    public function testOneRefundRestocksOneLineAndRefundsMoneyOnAnother(): void
    {
        $stockA = $this->stock($this->variantA);
        $stockB = $this->stock($this->variantB);
        $costB = $this->reportRow($this->variantB)['cost_minor'];

        [$status, $json] = $this->refund(1100, [
            ['order_line_uuid' => $this->lineA, 'quantity' => 1, 'amount' => 1000, 'restock' => true],
            ['order_line_uuid' => $this->lineB, 'quantity' => 0, 'amount' => 100],
        ]);

        self::assertContains($status, [200, 201], (string) json_encode($json));
        self::assertSame($stockA + 1, $this->stock($this->variantA));
        self::assertSame($stockB, $this->stock($this->variantB));
        self::assertSame($costB, $this->reportRow($this->variantB)['cost_minor']);
    }

    public function testAShippingOnlyRefundWithAnEmptyLineIsAssignedAndBoundByShipping(): void
    {
        $empty = [['order_line_uuid' => $this->lineA, 'quantity' => 0, 'amount' => 0]];

        [$refused, $json] = $this->refund(self::SHIPPING + 1, $empty);
        self::assertSame(422, $refused, (string) json_encode($json));
        self::assertStringContainsString('remaining refundable shipping', (string) json_encode($json));

        [$status, $json] = $this->refund(self::SHIPPING, $empty);
        self::assertContains($status, [200, 201], (string) json_encode($json));
        self::assertSame(0, $this->reportRow($this->variantA)['unattributed_refund_count']);
        self::assertSame(0, $this->reportRow($this->variantB)['unattributed_refund_count']);
    }

    public function testRestockingALineWithNothingReturnedIsRefused(): void
    {
        [$status, $json] = $this->refund(100, [
            ['order_line_uuid' => $this->lineB, 'quantity' => 0, 'amount' => 100, 'restock' => true],
        ]);

        self::assertSame(422, $status);
        self::assertStringContainsString('greater than zero to restock', (string) json_encode($json));
    }

    private function seed(): void
    {
        $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
            'slug' => 'refund-mug', 'name' => 'Refund mug', 'status' => 'active', 'type' => 'physical',
            'variants' => [
                ['sku' => 'refund-mug-a', 'price' => 1000, 'currency' => 'USD',
                    'option_values' => ['size' => 'a'], 'cost_price' => 300],
                ['sku' => 'refund-mug-b', 'price' => 500, 'currency' => 'USD',
                    'option_values' => ['size' => 'b'], 'cost_price' => 200],
            ],
        ]);
        $bySku = array_column($product['variants'], 'uuid', 'sku');
        $this->variantA = (string) $bySku['refund-mug-a'];
        $this->variantB = (string) $bySku['refund-mug-b'];

        $inventory = $this->container()->get(InventoryService::class);
        $inventory->adjustAt($this->appContext(), $this->variantA, 10, 'received', null, null, null, 300);
        $inventory->adjustAt($this->appContext(), $this->variantB, 10, 'received', null, null, null, 200);

        $drafts = $this->container()->get(DraftOrderService::class);
        $uuid = (string) $drafts->create($this->appContext(), ['fulfillment_mode' => 'in_store'])['order']['uuid'];
        $drafts->addLine($this->appContext(), $uuid, ['variant_uuid' => $this->variantA, 'quantity' => 2]);
        $priced = $drafts->addLine($this->appContext(), $uuid, ['variant_uuid' => $this->variantB, 'quantity' => 1]);
        $this->container()->get(DraftFinalizationService::class)->finalize(
            $this->appContext(),
            $uuid,
            'refund-attr-' . Utils::generateNanoID(8),
            (int) $priced['order']['draft_revision'],
        );
        self::assertTrue($this->container()->get(OrderPaymentService::class)->markPaid($this->appContext(), '', $uuid));
        $this->orderUuid = $uuid;

        // An in-store order has no shipping; give this one 500 so the shipping bound has
        // something to bound (test fixture only).
        $order = $this->connection()->table('commerce_orders')->where('uuid', '=', $uuid)->first();
        self::assertNotNull($order);
        $this->connection()->table('commerce_orders')->where('uuid', '=', $uuid)->update([
            'shipping_total' => self::SHIPPING,
            'grand_total' => (int) $order['grand_total'] + self::SHIPPING,
        ]);

        $lines = $this->connection()->table('commerce_order_lines')->where('order_uuid', '=', $uuid)->get();
        $byVariant = array_column($lines, 'uuid', 'variant_uuid');
        $this->lineA = (string) $byVariant[$this->variantA];
        $this->lineB = (string) $byVariant[$this->variantB];
    }

    /**
     * @param list<array<string,mixed>> $lines
     * @return array{int, array<string,mixed>}
     */
    private function refund(int $amount, array $lines): array
    {
        return $this->call('POST', '/orders/' . $this->orderUuid . '/refunds', [
            'amount' => $amount, 'reason' => null, 'restock' => false, 'lines' => $lines,
        ]);
    }

    /** @return array<string,mixed> the products report row for a variant, today */
    private function reportRow(string $variantUuid): array
    {
        $range = '?from=' . date('Y-m-d', strtotime('-1 day')) . '&to=' . date('Y-m-d', strtotime('+1 day'));
        [$status, $json] = $this->call('GET', '/reports/products' . $range);
        self::assertSame(200, $status, (string) json_encode($json));
        $rows = array_column($json['data'], null, 'variant_uuid');
        self::assertArrayHasKey($variantUuid, $rows);

        return $rows[$variantUuid];
    }

    private function stock(string $variantUuid): int
    {
        $rows = $this->connection()->table('commerce_stock_levels')
            ->where('variant_uuid', '=', $variantUuid)->get();

        return array_sum(array_map(static fn (array $row): int => (int) $row['quantity'], $rows));
    }

    /** @param list<string> $permissions @return string API key */
    private function keyFor(array $permissions): string
    {
        $user = Utils::generateNanoID(12);
        $this->users[] = $user;
        $this->connection()->table('users')->insert([
            'uuid' => $user, 'username' => 'refund_attr_' . substr($user, 0, 6),
            'email' => $user . '@example.test', 'password' => 'x', 'status' => 'active',
            'two_factor_enabled' => false, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $role = 'refund_attr_' . strtolower(substr($user, 0, 6));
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
            'user_uuid' => $user, 'name' => 'refund-attribution', 'scopes' => $permissions,
        ])['plain'];
    }

    /**
     * @param array<string,mixed>|null $body
     * @return array{int, array<string,mixed>}
     */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $request = Request::create(
            '/v1/admin/commerce' . $path,
            $method,
            [],
            [],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer unused-clears-the-auth-middleware-bearer-gate',
                'HTTP_X_API_KEY' => $this->key,
                'HTTP_IDEMPOTENCY_KEY' => 'refund-attr-' . Utils::generateNanoID(12),
            ],
            $body === null ? null : (string) json_encode($body),
        );
        $response = $this->handle($request);

        return [$response->getStatusCode(), (array) json_decode((string) $response->getContent(), true)];
    }

    private function truncate(): void
    {
        $pdo = $this->connection()->getPDO();
        foreach (
            [
                'commerce_refund_lines', 'commerce_refunds', 'commerce_stock_movements',
                'commerce_stock_levels', 'commerce_order_events', 'commerce_order_lines',
                'commerce_orders', 'commerce_variants', 'commerce_products',
            ] as $table
        ) {
            $pdo->exec('DELETE FROM ' . $table);
        }
    }
}
