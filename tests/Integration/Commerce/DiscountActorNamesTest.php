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
use Glueful\Extensions\Commerce\Orders\OrderRepository;
use Glueful\Helpers\Utils;
use Glueful\Http\Response;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Commerce\Http\Middleware\DiscountActorNamesMiddleware;
use Thallo\Commerce\Staff\ActorNameDirectory;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * Who gave each manual discount (manual draft discounts design §5), through Thallo's Commerce
 * admin mount on glueful/commerce 1.22. Commerce records `actor_uuid`; the mount adds
 * `actor_name` on drafts, orders, lines and discount events — at the event row and inside its
 * `payload` — resolved now. A deleted user is "Former staff member"; a null actor has no name.
 *
 * Seed: one variant (price 1000), an in-store draft with 2 of it, and two staff keys: Ama Mensah
 * (profile name) and kofi_b (username only).
 */
final class DiscountActorNamesTest extends AppTestCase
{
    private const TEN_PERCENT = ['type' => 'percentage', 'value' => 1000, 'reason' => 'Damaged box'];
    private const ONE_DOLLAR = ['type' => 'amount', 'value' => 100, 'reason' => 'Loyal customer'];

    /** @var list<string> */
    private array $users = [];
    /** @var list<string> */
    private array $roles = [];

    private string $draft = '';
    private string $line = '';
    /** @var array{uuid: string, key: string} */
    private array $ama = ['uuid' => '', 'key' => ''];
    /** @var array{uuid: string, key: string} */
    private array $kofi = ['uuid' => '', 'key' => ''];

    protected function setUp(): void
    {
        parent::setUp();
        $this->truncate();
        $this->seed();
        $this->ama = $this->staff('ama', ['first_name' => 'Ama', 'last_name' => 'Mensah']);
        $this->kofi = $this->staff('kofi', null);
    }

    protected function tearDown(): void
    {
        $db = $this->connection();
        if ($this->users !== []) {
            $db->table('api_keys')->whereIn('user_uuid', $this->users)->forceDelete();
            $db->table('user_roles')->whereIn('user_uuid', $this->users)->forceDelete();
            $db->table('profiles')->whereIn('user_uuid', $this->users)->forceDelete();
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

    public function testDraftAndOrderDiscountsCarryTheAuthorsName(): void
    {
        [$status, $json] = $this->lineDiscount($this->ama['key'], self::TEN_PERCENT);
        self::assertSame(200, $status, (string) json_encode($json));
        self::assertSame('Ama Mensah', $this->lineOf($json['data'])['manual_discount']['actor_name']);

        [$status, $json] = $this->orderDiscount($this->kofi['key'], self::ONE_DOLLAR);
        self::assertSame(200, $status, (string) json_encode($json));
        self::assertSame('kofi_' . substr($this->kofi['uuid'], 0, 6), $json['data']['manual_discount']['actor_name']);

        $draft = $this->call($this->ama['key'], 'GET', '/orders/drafts/' . $this->draft)[1]['data'];
        self::assertSame('Ama Mensah', $this->lineOf($draft)['manual_discount']['actor_name']);
        self::assertSame('kofi_' . substr($this->kofi['uuid'], 0, 6), $draft['manual_discount']['actor_name']);

        $order = $this->finalizedOrder();
        self::assertSame('Ama Mensah', $this->lineOf($order)['manual_discount']['actor_name']);
        self::assertSame('kofi_' . substr($this->kofi['uuid'], 0, 6), $order['manual_discount']['actor_name']);
    }

    public function testRealSetAndClearedEventsAreNamed(): void
    {
        $this->lineDiscount($this->ama['key'], self::TEN_PERCENT);
        $this->lineDiscount($this->ama['key'], null);
        $this->orderDiscount($this->kofi['key'], self::ONE_DOLLAR);

        $events = $this->finalizedOrder()['events'];
        $set = $this->eventsOf($events, 'draft_discount_set');
        $cleared = $this->eventsOf($events, 'draft_discount_cleared');
        self::assertCount(2, $set);
        self::assertCount(1, $cleared);

        $lineSet = array_values(array_filter($set, fn ($e) => $e['payload']['scope'] === $this->line))[0];
        self::assertSame('Ama Mensah', $lineSet['actor_name']);
        self::assertSame('Ama Mensah', $lineSet['payload']['actor_name']);
        self::assertSame(['type' => 'percentage', 'value' => 1000, 'reason' => 'Damaged box'], [
            'type' => $lineSet['payload']['type'], 'value' => $lineSet['payload']['value'],
            'reason' => $lineSet['payload']['reason'],
        ]);

        $clearedEvent = $cleared[0];
        self::assertSame('Ama Mensah', $clearedEvent['actor_name']);
        self::assertSame('Ama Mensah', $clearedEvent['payload']['actor_name']);
        self::assertSame(
            ['type' => 'percentage', 'value' => 1000, 'reason' => 'Damaged box'],
            $clearedEvent['payload']['previous'],
        );

        $orderSet = array_values(array_filter($set, fn ($e) => $e['payload']['scope'] === 'order'))[0];
        self::assertSame('kofi_' . substr($this->kofi['uuid'], 0, 6), $orderSet['payload']['actor_name']);

        // The admin's event-text specs read these shapes from a committed fixture (Task 6). It is
        // rewritten only on request (UPDATE_FIXTURES=1); otherwise it must keep the live shape.
        $live = ['line_uuid' => $this->line, 'set' => $lineSet, 'cleared' => $clearedEvent, 'order_set' => $orderSet];
        $fixture = dirname(__DIR__, 3) . '/admin/src/__tests__/fixtures/discountEvents.json';
        if (getenv('UPDATE_FIXTURES') === '1') {
            // Two-space indent, as the admin formatter (`pnpm fmt:check`) keeps JSON.
            $json = (string) json_encode($live, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            file_put_contents($fixture, preg_replace_callback(
                '/^( +)/m',
                static fn (array $m): string => str_repeat(' ', intdiv(strlen($m[1]), 2)),
                $json,
            ) . "\n");
        }
        $committed = json_decode((string) file_get_contents($fixture), true);
        self::assertSame(self::shapeOf($live), self::shapeOf($committed), 'rerun with UPDATE_FIXTURES=1');
    }

    /** Keys and value types, recursively: what a reader of the fixture depends on. */
    private static function shapeOf(mixed $value): mixed
    {
        if (!is_array($value)) {
            return get_debug_type($value);
        }
        $shape = array_map(self::shapeOf(...), $value);
        ksort($shape);

        return $shape;
    }

    public function testADeletedAuthorIsAFormerStaffMember(): void
    {
        $this->lineDiscount($this->kofi['key'], self::TEN_PERCENT);
        $this->connection()->table('api_keys')->where('user_uuid', '=', $this->kofi['uuid'])->forceDelete();
        $this->connection()->table('user_roles')->where('user_uuid', '=', $this->kofi['uuid'])->forceDelete();
        $this->connection()->table('users')->where('uuid', '=', $this->kofi['uuid'])->forceDelete();

        $draft = $this->call($this->ama['key'], 'GET', '/orders/drafts/' . $this->draft)[1]['data'];
        self::assertSame('Former staff member', $this->lineOf($draft)['manual_discount']['actor_name']);
    }

    public function testANullActorGetsNoName(): void
    {
        $this->lineDiscount($this->ama['key'], self::TEN_PERCENT);
        $order = $this->finalizedOrder();
        $this->container()->get(OrderRepository::class)->recordEvent(
            $this->appContext(),
            $order['uuid'],
            'draft_discount_cleared',
            [
                'scope' => 'order',
                'previous' => ['type' => 'amount', 'value' => 100, 'reason' => 'x'],
                'actor_uuid' => null,
            ],
            null,
        );

        $events = $this->call($this->ama['key'], 'GET', '/orders/' . $order['uuid'])[1]['data']['events'];
        $system = array_values(array_filter($events, fn ($e) => $e['actor_uuid'] === null
            && $e['type'] === 'draft_discount_cleared'))[0];
        self::assertArrayNotHasKey('actor_name', $system);
        self::assertArrayNotHasKey('actor_name', $system['payload']);
    }

    public function testResponsesWithoutActorsAreUnchanged(): void
    {
        $middleware = new DiscountActorNamesMiddleware($this->countingDirectory($calls));
        foreach (
            [
                '{"success":true,"data":[{"uuid":"p1","name":"Mug","price":1000,"options":{}}]}',
                '{"success":true,"data":{"uuid":"d1","manual_discount":null,'
                    . '"lines":[{"manual_discount":null}],'
                    . '"events":[{"actor_uuid":null,"payload":{"actor_uuid":null}}]}}',
            ] as $body
        ) {
            $response = new Response(json_decode($body, true));
            $response->setContent($body);
            $out = $middleware->handle(Request::create('/x'), fn () => $response);
            self::assertSame($body, $out->getContent());
        }
        self::assertSame(0, $calls);
    }

    public function testOneLookupPerResponse(): void
    {
        $middleware = new DiscountActorNamesMiddleware($this->countingDirectory($calls, $asked));
        $body = ['success' => true, 'data' => [
            'manual_discount' => ['actor_uuid' => 'u1'],
            'lines' => [['manual_discount' => ['actor_uuid' => 'u2']], ['manual_discount' => ['actor_uuid' => 'u1']]],
            'events' => [['actor_uuid' => 'u2', 'payload' => ['actor_uuid' => 'u2']]],
        ]];
        $out = $middleware->handle(Request::create('/x'), fn () => new Response($body));
        $data = json_decode((string) $out->getContent(), true)['data'];

        self::assertSame(1, $calls);
        self::assertSame(['u1', 'u2'], $asked);
        self::assertSame('Name u1', $data['manual_discount']['actor_name']);
        self::assertSame('Name u2', $data['events'][0]['payload']['actor_name']);
    }

    private function countingDirectory(?int &$calls, ?array &$asked = null): ActorNameDirectory
    {
        $calls = 0;
        $asked = [];

        return new class ($calls, $asked) implements ActorNameDirectory {
            public function __construct(private int &$calls, private ?array &$asked)
            {
            }

            public function namesFor(array $userUuids): array
            {
                $this->calls++;
                $sorted = $userUuids;
                sort($sorted);
                $this->asked = $sorted;

                return array_combine($userUuids, array_map(fn ($u) => 'Name ' . $u, $userUuids));
            }
        };
    }

    /**
     * @param list<array<string,mixed>> $events
     * @return list<array<string,mixed>>
     */
    private function eventsOf(array $events, string $type): array
    {
        return array_values(array_filter($events, fn ($e) => $e['type'] === $type));
    }

    /** @param array<string,mixed> $order @return array<string,mixed> */
    private function lineOf(array $order): array
    {
        return array_values(array_filter($order['lines'], fn ($l) => $l['uuid'] === $this->line))[0];
    }

    /** @return array<string,mixed> */
    private function finalizedOrder(): array
    {
        [$status, $json] = $this->call($this->ama['key'], 'POST', '/orders/drafts/' . $this->draft . '/finalize', [
            'expected_revision' => $this->revision(),
        ], ['HTTP_X_IDEMPOTENCY_KEY' => 'actor-names-' . Utils::generateNanoID(12)]);
        self::assertSame(200, $status, (string) json_encode($json));

        [$status, $json] = $this->call($this->ama['key'], 'GET', '/orders/' . $this->draft);
        self::assertSame(200, $status, (string) json_encode($json));

        return $json['data'];
    }

    /**
     * @param array<string,mixed>|null $discount
     * @return array{int, array<string,mixed>}
     */
    private function lineDiscount(string $key, ?array $discount): array
    {
        return $this->call($key, 'PATCH', '/orders/drafts/' . $this->draft . '/lines/' . $this->line, [
            'manual_discount' => $discount, 'expected_revision' => $this->revision(),
        ]);
    }

    /**
     * @param array<string,mixed>|null $discount
     * @return array{int, array<string,mixed>}
     */
    private function orderDiscount(string $key, ?array $discount): array
    {
        return $this->call($key, 'PATCH', '/orders/drafts/' . $this->draft, [
            'manual_discount' => $discount, 'expected_revision' => $this->revision(),
        ]);
    }

    private function revision(): int
    {
        [, $json] = $this->call($this->ama['key'], 'GET', '/orders/drafts/' . $this->draft);

        return (int) $json['data']['draft_revision'];
    }

    private function seed(): void
    {
        $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
            'slug' => 'actor-mug', 'name' => 'Actor mug', 'status' => 'active', 'type' => 'physical',
            'variants' => [
                ['sku' => 'actor-mug-1', 'price' => 1000, 'currency' => 'USD', 'option_values' => []],
            ],
        ]);
        $variant = (string) $product['variants'][0]['uuid'];
        $this->container()->get(InventoryService::class)->adjustAt($this->appContext(), $variant, 10, 'received');

        $drafts = $this->container()->get(DraftOrderService::class);
        $this->draft = (string) $drafts
            ->create($this->appContext(), ['fulfillment_mode' => 'in_store'])['order']['uuid'];
        $drafts->addLine($this->appContext(), $this->draft, ['variant_uuid' => $variant, 'quantity' => 2]);
        $this->line = (string) $this->connection()->table('commerce_order_lines')
            ->where('order_uuid', '=', $this->draft)->get()[0]['uuid'];
    }

    /**
     * @param array{first_name: string, last_name: string}|null $profile
     * @return array{uuid: string, key: string}
     */
    private function staff(string $name, ?array $profile): array
    {
        $user = Utils::generateNanoID(12);
        $this->users[] = $user;
        $this->connection()->table('users')->insert([
            'uuid' => $user, 'username' => $name . '_' . substr($user, 0, 6),
            'email' => $user . '@example.test', 'password' => 'x', 'status' => 'active',
            'two_factor_enabled' => false, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        if ($profile !== null) {
            $this->connection()->table('profiles')->insert($profile + [
                'uuid' => Utils::generateNanoID(12), 'user_uuid' => $user, 'status' => 'active',
            ]);
        }
        $role = 'actor_' . strtolower(substr($user, 0, 6));
        $roleUuid = Utils::generateNanoID(12);
        $this->roles[] = $roleUuid;
        $this->connection()->table('roles')->insert([
            'uuid' => $roleUuid, 'name' => $role, 'slug' => $role, 'description' => 'test role',
            'level' => 30, 'is_system' => false, 'status' => 'active',
        ]);
        $permissions = ['commerce.view', 'commerce.manage'];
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

        $key = (string) ApiKeyService::create($this->appContext(), [
            'user_uuid' => $user, 'name' => 'actor-names', 'scopes' => $permissions,
        ])['plain'];

        return ['uuid' => $user, 'key' => $key];
    }

    /**
     * @param array<string,mixed>|null $body
     * @param array<string,string> $headers
     * @return array{int, array<string,mixed>}
     */
    private function call(string $key, string $method, string $path, ?array $body = null, array $headers = []): array
    {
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
                'HTTP_X_API_KEY' => $key,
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
