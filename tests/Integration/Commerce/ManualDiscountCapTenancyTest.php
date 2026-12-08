<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Commerce;

use Glueful\Application;
use Glueful\Auth\ApiKey\ApiKeyService;
use Glueful\Bindings\Binding;
use Glueful\Extensions\Commerce\Catalog\CatalogService;
use Glueful\Extensions\Commerce\Inventory\InventoryService;
use Glueful\Extensions\Commerce\Orders\DraftOrderService;
use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;

/**
 * The manual discount limit is per workspace (manual draft discounts design §2): one workspace's
 * stored limit never reaches another, and clearing it falls back to the server's limit — here a
 * non-default 25%, so "cleared" can't be confused with "no limit".
 *
 * Each workspace has a draft with 2 × 1000 of merchandise; a 15% line discount is the probe.
 */
final class ManualDiscountCapTenancyTest extends RetrofittedTenantTestCase
{
    private const OWNER = 'user00000001';
    private const KEY = 'commerce.orders.draft_manual_discount_max_bps';

    /** @var array<string, array{draft: string, line: string, key: string}> */
    private array $ws = [];

    /** @var array<string,mixed> */
    private array $configBefore = [];

    protected static function servesPublicPages(): bool
    {
        return true;
    }

    protected function setUp(): void
    {
        parent::setUp();
        // The server's limit is 25% for this suite (as COMMERCE_ORDER_DRAFT_MANUAL_DISCOUNT_MAX_BPS=2500).
        $ref = new \ReflectionProperty($this->appContext(), 'configCache');
        $this->configBefore = $ref->getValue($this->appContext());
        $ref->setValue($this->appContext(), [self::KEY => 2500] + $this->configBefore);

        foreach (['a' => self::$tenantAUuid, 'b' => self::$tenantBUuid] as $name => $tenant) {
            $this->ws[$name] = $this->seed($name, $tenant);
        }
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty($this->appContext(), 'configCache'))
            ->setValue($this->appContext(), $this->configBefore);
        $this->runAsSystem(function (): void {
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
            $pdo->exec("DELETE FROM settings WHERE key = '" . self::KEY . "'");
            $this->connection()->table('api_keys')->where('user_uuid', '=', self::OWNER)->forceDelete();
        });
        $this->container()->get(SettingsStore::class)->clearCache();
        parent::tearDown();
    }

    public function testEachWorkspaceKeepsItsOwnLimit(): void
    {
        self::assertSame(1000, $this->putLimit('a', 1000)['value']);

        self::assertSame(422, $this->fifteenPercent('a'), "A's 10% refuses 15%");
        self::assertSame(200, $this->fifteenPercent('b'), "B is under the server's 25%");
        self::assertSame(2500, $this->meta('b')['manual_discount_max_bps']);
        $b = $this->setting('b');
        self::assertFalse($b['overridden']);
        self::assertSame(2500, $b['value']);

        $this->putLimit('b', 3000);
        self::assertSame(1000, $this->setting('a')['value'], "B's write never reaches A");
        self::assertSame(1000, $this->meta('a')['manual_discount_max_bps']);
    }

    public function testClearingALimitFallsBackToTheServerLimitNotTheDefault(): void
    {
        $this->putLimit('a', 1000);
        $this->putLimit('b', 3000);

        $cleared = $this->putLimit('a', null);
        self::assertFalse($cleared['overridden']);
        self::assertSame(2500, $cleared['value']);
        self::assertSame(2500, $cleared['default']);
        self::assertSame(2500, $this->meta('a')['manual_discount_max_bps']);
        self::assertSame(200, $this->fifteenPercent('a'));

        self::assertSame(3000, $this->setting('b')['value'], "clearing A leaves B's limit alone");
    }

    /** @return array{draft: string, line: string, key: string} */
    private function seed(string $name, string $tenant): array
    {
        $ids = $this->runAsTenant($tenant, function () use ($name): array {
            $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
                'slug' => 'cap-ws-' . $name, 'name' => 'Cap ' . $name, 'status' => 'active', 'type' => 'physical',
                'variants' => [
                    ['sku' => 'cap-ws-' . $name, 'price' => 1000, 'currency' => 'USD', 'option_values' => []],
                ],
            ]);
            $variant = (string) $product['variants'][0]['uuid'];
            $this->container()->get(InventoryService::class)->adjustAt($this->appContext(), $variant, 10, 'received');
            $drafts = $this->container()->get(DraftOrderService::class);
            $draft = (string) $drafts->create($this->appContext(), ['fulfillment_mode' => 'in_store'])['order']['uuid'];
            $drafts->addLine($this->appContext(), $draft, ['variant_uuid' => $variant, 'quantity' => 2]);
            $line = (string) $this->connection()->table('commerce_order_lines')
                ->where('order_uuid', '=', $draft)->get()[0]['uuid'];

            return ['draft' => $draft, 'line' => $line];
        });
        $ids['key'] = (string) $this->runAsSystem(fn () => ApiKeyService::create($this->appContext(), [
            'user_uuid' => self::OWNER,
            'name' => 'cap-ws-' . Utils::generateNanoID(6),
            'scopes' => ['*'],
            'binding' => new Binding('tenant', $tenant),
        ]))['plain'];

        return $ids;
    }

    private function fifteenPercent(string $ws): int
    {
        $draft = $this->ws[$ws]['draft'];
        $revision = (int) $this->call($ws, 'GET', '/orders/drafts/' . $draft)[1]['data']['draft_revision'];
        [$status] = $this->call($ws, 'PATCH', '/orders/drafts/' . $draft . '/lines/' . $this->ws[$ws]['line'], [
            'manual_discount' => ['type' => 'percentage', 'value' => 1500, 'reason' => 'Probe'],
            'expected_revision' => $revision,
        ]);

        return $status;
    }

    /** @return array{value: int, default: int, overridden: bool} */
    private function setting(string $ws): array
    {
        [$status, $json] = $this->call($ws, 'GET', '/settings');
        self::assertSame(200, $status, (string) json_encode($json));

        return $json['data']['settings'][self::KEY];
    }

    /** @return array{value: int, default: int, overridden: bool} */
    private function putLimit(string $ws, ?int $bps): array
    {
        [$status, $json] = $this->call($ws, 'PUT', '/settings', [self::KEY => $bps]);
        self::assertSame(200, $status, (string) json_encode($json));

        return $json['data']['settings'][self::KEY];
    }

    /** @return array<string,mixed> */
    private function meta(string $ws): array
    {
        [$status, $json] = $this->call($ws, 'GET', '/meta');
        self::assertSame(200, $status, (string) json_encode($json));

        return $json['data'];
    }

    /**
     * @param array<string,mixed>|null $body
     * @return array{int, array<string,mixed>}
     */
    private function call(string $ws, string $method, string $path, ?array $body = null): array
    {
        $this->armFullResolution();
        // One container serves every request here; production builds one per request, so the
        // settings memo is dropped per request (the WorkspaceTaxModeTest idiom).
        $this->container()->get(SettingsStore::class)->clearCache();
        $tenant = $ws === 'a' ? self::$tenantAUuid : self::$tenantBUuid;
        $request = Request::create('/v1/admin/commerce' . $path, $method, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer unused-clears-the-auth-middleware-bearer-gate',
            'HTTP_X_API_KEY' => $this->ws[$ws]['key'],
            'HTTP_X_TENANT_ID' => $tenant,
        ], $body === null ? null : (string) json_encode($body));
        $app = new Application($this->appContext());
        $response = $app->handle($request);
        $app->terminate($request, $response);

        return [$response->getStatusCode(), (array) json_decode((string) $response->getContent(), true)];
    }
}
