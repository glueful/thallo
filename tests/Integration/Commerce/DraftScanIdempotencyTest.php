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
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * Scanning into a draft through Thallo's Commerce admin mount (cost plan Task 7, spec §7, on
 * glueful/commerce 1.22): the requests the scan queue sends. A scan carries one `operation_id`
 * however often it is sent, so it lands exactly once; a stale revision is refused without
 * recording anything, and the same ID then applies against the fresh revision.
 *
 * Seed: one active variant (price 1000), 10 received, and an empty in-store draft.
 */
final class DraftScanIdempotencyTest extends AppTestCase
{
    /** @var list<string> */
    private array $users = [];
    /** @var list<string> */
    private array $roles = [];

    private string $variant = '';
    private string $draft = '';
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

    /** (a) A's send never arrived; tab B added the item meanwhile. A's resend is refused as stale,
     * the queue reloads and re-plans, and the same ID adds one more unit: 2 in all. */
    public function testALostScanResentAfterAnotherTabAddedTheItemAddsOneMore(): void
    {
        $revision = $this->revision();
        [$status, $json] = $this->addLine(['variant_uuid' => $this->variant, 'quantity' => 1,
            'expected_revision' => $revision]);
        self::assertContains($status, [200, 201], (string) json_encode($json));

        [$stale, $json] = $this->addLine(['variant_uuid' => $this->variant, 'quantity' => 1,
            'expected_revision' => $revision, 'operation_id' => 'scan:a']);
        self::assertSame(409, $stale, (string) json_encode($json));
        self::assertSame('stale_revision', $json['error']['details']['conflict'] ?? null);

        [$line, $quantity] = $this->onlyLine();
        [$status, $json] = $this->updateLine($line, ['quantity' => $quantity + 1,
            'expected_revision' => $this->revision(), 'operation_id' => 'scan:a']);
        self::assertSame(200, $status, (string) json_encode($json));
        self::assertFalse($json['data']['operation']['replayed']);
        self::assertSame(2, $this->onlyLine()[1]);
    }

    /** (b) A landed but its response was lost; tab B then set the quantity. A's resend — same ID,
     * same body, now-stale revision — is a replay, and B's quantity stands. */
    public function testAResendOfALandedScanIsAReplayAndLeavesLaterChangesAlone(): void
    {
        $body = ['variant_uuid' => $this->variant, 'quantity' => 1,
            'expected_revision' => $this->revision(), 'operation_id' => 'scan:b'];
        [$status, $json] = $this->addLine($body);
        self::assertContains($status, [200, 201], (string) json_encode($json));
        self::assertFalse($json['data']['operation']['replayed']);

        [$line] = $this->onlyLine();
        [$status, $json] = $this->updateLine($line, ['quantity' => 5, 'expected_revision' => $this->revision()]);
        self::assertSame(200, $status, (string) json_encode($json));

        [$status, $json] = $this->addLine($body);
        self::assertContains($status, [200, 201], (string) json_encode($json));
        self::assertTrue($json['data']['operation']['replayed']);
        self::assertSame(5, $this->onlyLine()[1]);
    }

    /** (c) Two scans of one item are two operations: 2 units. */
    public function testTwoScansOfOneItemAreTwoUnits(): void
    {
        [$status, $json] = $this->addLine(['variant_uuid' => $this->variant, 'quantity' => 1,
            'expected_revision' => $this->revision(), 'operation_id' => 'scan:c1']);
        self::assertContains($status, [200, 201], (string) json_encode($json));

        [$line, $quantity] = $this->onlyLine();
        [$status, $json] = $this->updateLine($line, ['quantity' => $quantity + 1,
            'expected_revision' => $this->revision(), 'operation_id' => 'scan:c2']);
        self::assertSame(200, $status, (string) json_encode($json));
        self::assertSame(2, $this->onlyLine()[1]);
    }

    /** A first send refused as stale records nothing: the same ID with the fresh revision applies. */
    public function testAStaleFirstSendRecordsNothingAndTheSameIdThenApplies(): void
    {
        $stale = $this->revision();
        $this->container()->get(DraftOrderService::class)
            ->update($this->appContext(), $this->draft, ['customer_name' => 'Walk-in']);
        self::assertGreaterThan($stale, $this->revision());

        $body = ['variant_uuid' => $this->variant, 'quantity' => 1, 'operation_id' => 'scan:d'];
        [$status, $json] = $this->addLine($body + ['expected_revision' => $stale]);
        self::assertSame(409, $status, (string) json_encode($json));
        self::assertSame('stale_revision', $json['error']['details']['conflict'] ?? null);
        self::assertSame([], $this->lines());

        [$status, $json] = $this->addLine($body + ['expected_revision' => $this->revision()]);
        self::assertContains($status, [200, 201], (string) json_encode($json));
        self::assertFalse($json['data']['operation']['replayed']);
        self::assertSame(1, $this->onlyLine()[1]);
    }

    private function seed(): void
    {
        $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
            'slug' => 'scan-mug', 'name' => 'Scan mug', 'status' => 'active', 'type' => 'physical',
            'variants' => [
                ['sku' => 'scan-mug-1', 'price' => 1000, 'currency' => 'USD', 'option_values' => []],
            ],
        ]);
        $this->variant = (string) $product['variants'][0]['uuid'];
        $this->container()->get(InventoryService::class)
            ->adjustAt($this->appContext(), $this->variant, 10, 'received');

        $this->draft = (string) $this->container()->get(DraftOrderService::class)
            ->create($this->appContext(), ['fulfillment_mode' => 'in_store'])['order']['uuid'];
    }

    private function revision(): int
    {
        [$status, $json] = $this->call('GET', '/orders/drafts/' . $this->draft);
        self::assertSame(200, $status, (string) json_encode($json));

        return (int) $json['data']['draft_revision'];
    }

    /** @return list<array<string,mixed>> */
    private function lines(): array
    {
        return array_values($this->connection()->table('commerce_order_lines')
            ->where('order_uuid', '=', $this->draft)->get());
    }

    /** @return array{string, int} the draft's one line: uuid and quantity */
    private function onlyLine(): array
    {
        $lines = $this->lines();
        self::assertCount(1, $lines);

        return [(string) $lines[0]['uuid'], (int) $lines[0]['quantity']];
    }

    /**
     * @param array<string,mixed> $body
     * @return array{int, array<string,mixed>}
     */
    private function addLine(array $body): array
    {
        return $this->call('POST', '/orders/drafts/' . $this->draft . '/lines', $body);
    }

    /**
     * @param array<string,mixed> $body
     * @return array{int, array<string,mixed>}
     */
    private function updateLine(string $line, array $body): array
    {
        return $this->call('PATCH', '/orders/drafts/' . $this->draft . '/lines/' . $line, $body);
    }

    /** @param list<string> $permissions @return string API key */
    private function keyFor(array $permissions): string
    {
        $user = Utils::generateNanoID(12);
        $this->users[] = $user;
        $this->connection()->table('users')->insert([
            'uuid' => $user, 'username' => 'draft_scan_' . substr($user, 0, 6),
            'email' => $user . '@example.test', 'password' => 'x', 'status' => 'active',
            'two_factor_enabled' => false, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $role = 'draft_scan_' . strtolower(substr($user, 0, 6));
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
            'user_uuid' => $user, 'name' => 'draft-scan', 'scopes' => $permissions,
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
                'commerce_order_events', 'commerce_order_lines', 'commerce_orders',
                'commerce_variants', 'commerce_products',
            ] as $table
        ) {
            $pdo->exec('DELETE FROM ' . $table);
        }
    }
}
