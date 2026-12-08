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
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * The store's manual discount limit (manual draft discounts design §2) through Thallo's Commerce
 * admin mount, on glueful/commerce 1.22: the per-store setting in its three states, the limit in
 * force on `/commerce/meta`, and Commerce's own cap rules pinned — which discounts count, when it
 * is checked, and that removing a discount is never refused.
 *
 * Seed: one variant priced 1000, 10 in stock, and an in-store draft with 2 of it (merchandise 2000).
 */
final class ManualDiscountCapTest extends AppTestCase
{
    private const KEY = 'commerce.orders.draft_manual_discount_max_bps';

    /** @var list<string> */
    private array $users = [];
    /** @var list<string> */
    private array $roles = [];

    private string $variant = '';
    private string $draft = '';
    private string $line = '';
    private string $key = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->truncate();
        $this->seed();
        $this->key = $this->keyFor(['commerce.view', 'commerce.manage']);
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

    public function testTheLimitRoundTripsItsThreeStates(): void
    {
        $default = $this->setting()['default'];

        foreach ([1250, 10000, 0] as $bps) {
            $setting = $this->putLimit($bps);
            self::assertSame($bps, $setting['value']);
            self::assertTrue($setting['overridden']);
        }

        $cleared = $this->putLimit(null);
        self::assertFalse($cleared['overridden']);
        self::assertSame($default, $cleared['value']);
        self::assertSame([], $this->connection()->table('settings')->where(['key' => self::KEY])->get());
    }

    public function testTheLimitRefusesValuesOutsideZeroToOneHundredPercent(): void
    {
        foreach ([10001, -1, '12.5', 'all'] as $bad) {
            [$status, $json] = $this->call('PUT', '/settings', [self::KEY => $bad]);
            self::assertSame(422, $status, (string) json_encode($json));
        }
    }

    public function testOnlyManageCommerceCanChangeTheLimit(): void
    {
        $viewer = $this->keyFor(['commerce.view']);
        [$status] = $this->call('PUT', '/settings', [self::KEY => 1000], $viewer);
        self::assertSame(403, $status);
        self::assertFalse($this->setting()['overridden']);
    }

    public function testMetaReportsTheLimitInForce(): void
    {
        self::assertSame($this->setting()['default'], $this->meta()['manual_discount_max_bps']);
        $this->putLimit(2000);
        self::assertSame(2000, $this->meta()['manual_discount_max_bps']);
    }

    public function testAStoredLimitRefusesADiscountOverIt(): void
    {
        $this->putLimit(1000);

        [$status, $json] = $this->lineDiscount(['type' => 'percentage', 'value' => 1500, 'reason' => 'Damaged box']);
        self::assertSame(422, $status, (string) json_encode($json));
        self::assertSame(
            'Manual discounts may take at most 10% of the merchandise on this order.',
            $this->fieldError($json, 'manual_discount'),
        );
    }

    public function testADiscountCodeDoesNotCountTowardTheLimit(): void
    {
        [$status, $json] = $this->call('POST', '/discounts', [
            'code' => 'HALF', 'type' => 'percentage', 'value' => 5000,
        ]);
        self::assertSame(201, $status, (string) json_encode($json));
        [$status, $json] = $this->call('PATCH', '/orders/drafts/' . $this->draft, [
            'discount_code' => 'HALF', 'expected_revision' => $this->revision(),
        ]);
        self::assertSame(200, $status, (string) json_encode($json));
        $this->putLimit(1000);

        [$status, $json] = $this->lineDiscount(['type' => 'percentage', 'value' => 1000, 'reason' => 'Loyal customer']);
        self::assertSame(200, $status, (string) json_encode($json));
    }

    public function testAQuantityChangePastTheLimitSavesAndFinalizeRefuses(): void
    {
        $this->putLimit(1000);
        [$status, $json] = $this->lineDiscount(['type' => 'amount', 'value' => 200, 'reason' => 'Price match']);
        self::assertSame(200, $status, (string) json_encode($json));

        [$status, $json] = $this->call('PATCH', '/orders/drafts/' . $this->draft . '/lines/' . $this->line, [
            'quantity' => 1, 'expected_revision' => $this->revision(),
        ]);
        self::assertSame(200, $status, (string) json_encode($json));

        [$status, $json] = $this->finalize();
        self::assertSame(422, $status, (string) json_encode($json));
        self::assertSame(
            'Manual discounts may take at most 10% of the merchandise on this order.',
            $this->fieldError($json, 'manual_discount'),
        );
    }

    public function testRemovingADiscountIsNeverRefusedEvenAtZero(): void
    {
        [$status, $json] = $this->lineDiscount(['type' => 'percentage', 'value' => 2000, 'reason' => 'Damaged box']);
        self::assertSame(200, $status, (string) json_encode($json));
        $this->putLimit(0);

        [$status, $json] = $this->lineDiscount(null);
        self::assertSame(200, $status, (string) json_encode($json));
    }

    public function testLoweringTheLimitWhileADraftIsOpenRefusesFinalizeWithTheNewLimit(): void
    {
        $this->putLimit(2500);
        [$status, $json] = $this->lineDiscount(['type' => 'percentage', 'value' => 2000, 'reason' => 'Damaged box']);
        self::assertSame(200, $status, (string) json_encode($json));

        $this->putLimit(1000);

        [$status, $json] = $this->finalize();
        self::assertSame(422, $status, (string) json_encode($json));
        self::assertStringContainsString('at most 10%', (string) $this->fieldError($json, 'manual_discount'));
    }

    private function seed(): void
    {
        $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
            'slug' => 'cap-mug', 'name' => 'Cap mug', 'status' => 'active', 'type' => 'physical',
            'variants' => [
                ['sku' => 'cap-mug-1', 'price' => 1000, 'currency' => 'USD', 'option_values' => []],
            ],
        ]);
        $this->variant = (string) $product['variants'][0]['uuid'];
        $this->container()->get(InventoryService::class)
            ->adjustAt($this->appContext(), $this->variant, 10, 'received');

        $drafts = $this->container()->get(DraftOrderService::class);
        $this->draft = (string) $drafts
            ->create($this->appContext(), ['fulfillment_mode' => 'in_store'])['order']['uuid'];
        $drafts->addLine($this->appContext(), $this->draft, ['variant_uuid' => $this->variant, 'quantity' => 2]);
        $lines = $this->connection()->table('commerce_order_lines')->where('order_uuid', '=', $this->draft)->get();
        $this->line = (string) $lines[0]['uuid'];
    }

    /** @return array{value: int, default: int, overridden: bool} */
    private function setting(): array
    {
        [$status, $json] = $this->call('GET', '/settings');
        self::assertSame(200, $status, (string) json_encode($json));

        return $json['data']['settings'][self::KEY];
    }

    /** @return array{value: int, default: int, overridden: bool} */
    private function putLimit(?int $bps): array
    {
        [$status, $json] = $this->call('PUT', '/settings', [self::KEY => $bps]);
        self::assertSame(200, $status, (string) json_encode($json));

        return $json['data']['settings'][self::KEY];
    }

    /** @return array<string,mixed> */
    private function meta(): array
    {
        [$status, $json] = $this->call('GET', '/meta');
        self::assertSame(200, $status, (string) json_encode($json));

        return $json['data'];
    }

    /**
     * @param array<string,mixed>|null $discount
     * @return array{int, array<string,mixed>}
     */
    private function lineDiscount(?array $discount): array
    {
        return $this->call('PATCH', '/orders/drafts/' . $this->draft . '/lines/' . $this->line, [
            'manual_discount' => $discount, 'expected_revision' => $this->revision(),
        ]);
    }

    /** @return array{int, array<string,mixed>} */
    private function finalize(): array
    {
        return $this->call('POST', '/orders/drafts/' . $this->draft . '/finalize', [
            'expected_revision' => $this->revision(),
        ], null, ['HTTP_X_IDEMPOTENCY_KEY' => 'manual-cap-' . Utils::generateNanoID(12)]);
    }

    private function revision(): int
    {
        [$status, $json] = $this->call('GET', '/orders/drafts/' . $this->draft);
        self::assertSame(200, $status, (string) json_encode($json));

        return (int) $json['data']['draft_revision'];
    }

    /** @param array<string,mixed> $json */
    private function fieldError(array $json, string $field): ?string
    {
        $errors = $json['error']['details'][$field] ?? null;

        return is_array($errors) ? (string) ($errors[0] ?? '') : (is_string($errors) ? $errors : null);
    }

    /** @param list<string> $permissions @return string API key */
    private function keyFor(array $permissions): string
    {
        $user = Utils::generateNanoID(12);
        $this->users[] = $user;
        $this->connection()->table('users')->insert([
            'uuid' => $user, 'username' => 'cap_' . substr($user, 0, 6),
            'email' => $user . '@example.test', 'password' => 'x', 'status' => 'active',
            'two_factor_enabled' => false, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $role = 'cap_' . strtolower(substr($user, 0, 6));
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
            'user_uuid' => $user, 'name' => 'manual-discount-cap', 'scopes' => $permissions,
        ])['plain'];
    }

    /**
     * @param array<string,mixed>|null $body
     * @param array<string,string> $headers
     * @return array{int, array<string,mixed>}
     */
    private function call(
        string $method,
        string $path,
        ?array $body = null,
        ?string $key = null,
        array $headers = [],
    ): array {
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
                'HTTP_X_API_KEY' => $key ?? $this->key,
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
                'commerce_order_draft_operations', 'commerce_stock_movements', 'commerce_stock_levels',
                'commerce_order_events', 'commerce_order_lines', 'commerce_orders', 'commerce_discounts',
                'commerce_variants', 'commerce_products',
            ] as $table
        ) {
            $pdo->exec('DELETE FROM ' . $table);
        }
        $this->connection()->table('settings')->where(['key' => self::KEY])->delete();
        $this->container()->get(SettingsStore::class)->clearCache();
    }
}
