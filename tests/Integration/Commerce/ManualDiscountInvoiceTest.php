<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Commerce;

use Glueful\Auth\ApiKey\ApiKeyService;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Extensions\Aegis\Repositories\PermissionRepository;
use Glueful\Extensions\Aegis\Repositories\RolePermissionRepository;
use Glueful\Extensions\Commerce\Catalog\CatalogService;
use Glueful\Extensions\Commerce\Inventory\InventoryService;
use Glueful\Extensions\Commerce\Orders\DraftOrderService;
use Glueful\Helpers\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * The totals breakdown reconciles (manual draft discounts design §4, §6), pinned on Commerce
 * through Thallo's admin mount: a finalized order with an item discount, an order discount and a
 * free-shipping code, in both tax modes. Its invoice's line discounts plus the shipping waived make
 * the discount total; subtotal − line discounts + shipping charged (+ tax when it is added) make
 * the grand total; and the invoice carries no reason, author or "manual" marker.
 *
 * Seed: a delivery draft with 2 × 1000 of merchandise (under the default method's 5000 free-over),
 * shipped by the config method "standard" at 500, with a flat 10% tax.
 */
final class ManualDiscountInvoiceTest extends AppTestCase
{
    private const SHIPPING = 500;
    private const TAX_MODE = 'commerce.tax.prices_include_tax';

    /** @var list<string> */
    private array $users = [];
    /** @var list<string> */
    private array $roles = [];

    /** @var array<string,mixed> */
    private array $configBefore = [];

    private string $key = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->truncate();
        $ref = new \ReflectionProperty($this->appContext(), 'configCache');
        $this->configBefore = $ref->getValue($this->appContext());
        $ref->setValue($this->appContext(), ['commerce.tax.flat_rate_bps' => 1000] + $this->configBefore);
        $this->key = $this->keyFor(['commerce.view', 'commerce.manage']);
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty($this->appContext(), 'configCache'))
            ->setValue($this->appContext(), $this->configBefore);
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

    /** @return iterable<string, array{bool}> */
    public static function taxModes(): iterable
    {
        yield 'prices exclude tax' => [false];
        yield 'prices include tax' => [true];
    }

    #[DataProvider('taxModes')]
    public function testManualDiscountsWithFreeShippingReconcile(bool $pricesIncludeTax): void
    {
        [$status, $json] = $this->call('PUT', '/settings', [self::TAX_MODE => $pricesIncludeTax]);
        self::assertSame(200, $status, (string) json_encode($json));
        $this->container()->get(SettingsStore::class)->clearCache();

        $this->connection()->table('commerce_discounts')->insert([
            'uuid' => Utils::generateNanoID(12), 'code' => 'FREESHIP', 'type' => 'free_shipping',
            'value' => 0, 'status' => 'active', 'created_at' => date('Y-m-d H:i:s'),
        ]);
        [$draft, $line] = $this->seedDraft();

        $this->ok('PATCH', '/orders/drafts/' . $draft, [
            'addresses' => [
                'shipping' => ['name' => 'Ama', 'line1' => '1 High St', 'city' => 'Accra', 'country' => 'US'],
            ],
            'shipping_method' => 'standard',
            'discount_code' => 'FREESHIP',
            'expected_revision' => $this->revision($draft),
        ]);
        $this->ok('PATCH', '/orders/drafts/' . $draft . '/lines/' . $line, [
            'manual_discount' => ['type' => 'amount', 'value' => 200, 'reason' => 'Price match'],
            'expected_revision' => $this->revision($draft),
        ]);
        $this->ok('PATCH', '/orders/drafts/' . $draft, [
            'manual_discount' => ['type' => 'percentage', 'value' => 1000, 'reason' => 'Loyal customer'],
            'expected_revision' => $this->revision($draft),
        ]);
        $order = $this->ok('POST', '/orders/drafts/' . $draft . '/finalize', [
            'expected_revision' => $this->revision($draft),
        ], ['HTTP_X_IDEMPOTENCY_KEY' => 'manual-invoice-' . Utils::generateNanoID(12)]);
        self::assertSame($pricesIncludeTax, (bool) $order['prices_include_tax']);

        $invoice = $this->ok('GET', '/orders/' . $order['uuid'] . '/invoice-data');
        $totals = $invoice['totals'];
        $lineDiscounts = array_sum(
            array_map(static fn (array $l): int => (int) $l['discount_minor'], $invoice['lines']),
        );

        self::assertSame(0, $totals['shipping_minor'], 'the free-shipping code waived shipping');
        self::assertGreaterThan(200, $lineDiscounts, 'the item and order discounts reached the lines');
        self::assertSame(
            $totals['discount_minor'],
            $lineDiscounts + (self::SHIPPING - $totals['shipping_minor']),
            'line discounts plus the shipping waived make the discount total',
        );
        self::assertSame(
            $totals['grand_minor'],
            $totals['subtotal_minor'] - $lineDiscounts + $totals['shipping_minor']
                + ($pricesIncludeTax ? 0 : $totals['tax_minor']),
            'the breakdown rows add up to the grand total',
        );
        self::assertGreaterThan(0, $totals['tax_minor']);

        self::assertSame([], $this->keysAnywhere($invoice, ['reason', 'actor_uuid', 'manual_discount']));
    }

    /** @return array{string, string} draft and line uuids */
    private function seedDraft(): array
    {
        $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
            'slug' => 'invoice-mug', 'name' => 'Invoice mug', 'status' => 'active', 'type' => 'physical',
            'variants' => [
                ['sku' => 'invoice-mug-1', 'price' => 1000, 'currency' => 'USD', 'option_values' => []],
            ],
        ]);
        $variant = (string) $product['variants'][0]['uuid'];
        $this->container()->get(InventoryService::class)->adjustAt($this->appContext(), $variant, 10, 'received');

        $drafts = $this->container()->get(DraftOrderService::class);
        $draft = (string) $drafts->create($this->appContext(), ['fulfillment_mode' => 'delivery'])['order']['uuid'];
        $drafts->addLine($this->appContext(), $draft, ['variant_uuid' => $variant, 'quantity' => 2]);
        $line = (string) $this->connection()->table('commerce_order_lines')
            ->where('order_uuid', '=', $draft)->get()[0]['uuid'];

        return [$draft, $line];
    }

    /**
     * Every path at which one of `$names` appears as a key.
     *
     * @param array<mixed> $data
     * @param list<string> $names
     * @return list<string>
     */
    private function keysAnywhere(array $data, array $names, string $path = ''): array
    {
        $found = [];
        foreach ($data as $key => $value) {
            $at = $path . '/' . $key;
            if (in_array($key, $names, true)) {
                $found[] = $at;
            }
            if (is_array($value)) {
                $found = [...$found, ...$this->keysAnywhere($value, $names, $at)];
            }
        }

        return $found;
    }

    private function revision(string $draft): int
    {
        return (int) $this->ok('GET', '/orders/drafts/' . $draft)['draft_revision'];
    }

    /**
     * @param array<string,mixed>|null $body
     * @param array<string,string> $headers
     * @return array<string,mixed> the response's `data`
     */
    private function ok(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        [$status, $json] = $this->call($method, $path, $body, $headers);
        self::assertSame(200, $status, $method . ' ' . $path . ': ' . json_encode($json));

        return $json['data'];
    }

    /** @param list<string> $permissions @return string API key */
    private function keyFor(array $permissions): string
    {
        $user = Utils::generateNanoID(12);
        $this->users[] = $user;
        $this->connection()->table('users')->insert([
            'uuid' => $user, 'username' => 'inv_' . substr($user, 0, 6),
            'email' => $user . '@example.test', 'password' => 'x', 'status' => 'active',
            'two_factor_enabled' => false, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $role = 'inv_' . strtolower(substr($user, 0, 6));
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
            'user_uuid' => $user, 'name' => 'manual-discount-invoice', 'scopes' => $permissions,
        ])['plain'];
    }

    /**
     * @param array<string,mixed>|null $body
     * @param array<string,string> $headers
     * @return array{int, array<string,mixed>}
     */
    private function call(string $method, string $path, ?array $body = null, array $headers = []): array
    {
        $this->container()->get(SettingsStore::class)->clearCache();
        $request = Request::create(
            '/v1/admin/commerce' . $path,
            $method,
            [],
            [],
            [],
            $headers + [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer unused-clears-the-auth-middleware-bearer-gate',
                'HTTP_X_API_KEY' => $this->key,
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
                'commerce_order_draft_operations', 'commerce_discount_redemptions', 'commerce_discounts',
                'commerce_stock_movements', 'commerce_stock_levels', 'commerce_order_events',
                'commerce_order_lines', 'commerce_orders', 'commerce_variants', 'commerce_products',
            ] as $table
        ) {
            $pdo->exec('DELETE FROM ' . $table);
        }
        $pdo->exec("DELETE FROM settings WHERE key = '" . self::TAX_MODE . "'");
        $this->container()->get(SettingsStore::class)->clearCache();
    }
}
