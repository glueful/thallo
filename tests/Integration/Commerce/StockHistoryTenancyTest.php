<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Commerce;

use Glueful\Application;
use Glueful\Auth\ApiKey\ApiKeyService;
use Glueful\Bindings\Binding;
use Glueful\Extensions\Commerce\Catalog\CatalogService;
use Glueful\Extensions\Commerce\Inventory\InventoryService;
use Glueful\Helpers\Utils;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;

/**
 * Stock history and write-offs stay inside their workspace (stock history design, Permissions).
 * B's write-offs use distinctive numbers (7 damaged at 913 each, 5 stolen with no cost) so a broken
 * tenant filter would show up in A's totals, not just in a row count.
 */
final class StockHistoryTenancyTest extends RetrofittedTenantTestCase
{
    private const OWNER = 'user00000001';

    /** @var array{a: string, b: string} */
    private array $variants = ['a' => '', 'b' => ''];

    protected static function servesPublicPages(): bool
    {
        return true;
    }

    protected function tearDown(): void
    {
        $this->runAsSystem(function (): void {
            $pdo = $this->connection()->getPDO();
            $tables = ['commerce_stock_movements', 'commerce_stock_levels', 'commerce_variants', 'commerce_products'];
            foreach ($tables as $table) {
                $pdo->exec('DELETE FROM ' . $table);
            }
            $this->connection()->table('api_keys')->where('user_uuid', '=', self::OWNER)->forceDelete();
        });
        parent::tearDown();
    }

    public function testWorkspacesNeverSeeEachOthersMovements(): void
    {
        $this->seed('a', [['received', 10, 100], ['damaged', -2, null]], 100);
        $this->seed('b', [['received', 20, 913], ['damaged', -7, null], ['theft', -5, null]], 913);

        $a = $this->bound(self::$tenantAUuid);
        $b = $this->bound(self::$tenantBUuid);

        foreach (['/stock/movements', '/stock/movements?write_off=1'] as $path) {
            $rows = $this->get($a, self::$tenantAUuid, $path)['data'];
            self::assertNotSame([], $rows, $path);
            $seen = array_values(array_unique(array_column($rows, 'variant_uuid')));
            self::assertSame([$this->variants['a']], $seen, $path);
        }

        $summaryA = $this->get($a, self::$tenantAUuid, '/stock/write-offs')['data'];
        $byReason = array_column($summaryA['reasons'], null, 'reason');
        self::assertSame(2, $byReason['damaged']['quantity']);
        self::assertSame(200, $byReason['damaged']['cost_minor'], "B's 7 x 913 never reaches A");
        self::assertSame(0, $byReason['theft']['quantity']);
        self::assertSame(0, $summaryA['totals']['quantity_without_cost'], "B's 5 uncosted units never reach A");
        self::assertSame(2, $summaryA['totals']['quantity']);

        $summaryB = $this->get($b, self::$tenantBUuid, '/stock/write-offs')['data'];
        $byReasonB = array_column($summaryB['reasons'], null, 'reason');
        self::assertSame(7, $byReasonB['damaged']['quantity']);
        self::assertSame(7 * 913, $byReasonB['damaged']['cost_minor']);
        self::assertSame(5, $byReasonB['theft']['quantity_without_cost']);
    }

    /** @param list<array{string, int, ?int}> $moves reason, delta, receipt unit cost */
    private function seed(string $name, array $moves, int $cost): void
    {
        $tenant = $name === 'a' ? self::$tenantAUuid : self::$tenantBUuid;
        $this->runAsTenant($tenant, function () use ($name, $moves, $cost): void {
            $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
                'slug' => 'ledger-' . $name, 'name' => 'Ledger ' . $name, 'status' => 'active', 'type' => 'physical',
                'variants' => [['sku' => 'ledger-' . $name, 'price' => 1000, 'currency' => 'USD',
                    'option_values' => [], 'cost_price' => $cost]],
            ]);
            $this->variants[$name] = (string) $product['variants'][0]['uuid'];
            $inventory = $this->container()->get(InventoryService::class);
            foreach ($moves as [$reason, $delta, $unitCost]) {
                if ($reason === 'theft') {
                    // An unknown cost at the time of the theft: the snapshot follows the variant.
                    $this->connection()->table('commerce_variants')
                        ->where('uuid', '=', $this->variants[$name])->update(['cost_price' => null]);
                }
                $inventory->adjustAt(
                    $this->appContext(),
                    $this->variants[$name],
                    $delta,
                    $reason,
                    null,
                    null,
                    null,
                    $unitCost,
                );
            }
        });
    }

    private function bound(string $tenant): string
    {
        return (string) $this->runAsSystem(fn () => ApiKeyService::create($this->appContext(), [
            'user_uuid' => self::OWNER,
            'name' => 'stock-ws-' . Utils::generateNanoID(6),
            'scopes' => ['*'],
            'binding' => new Binding('tenant', $tenant),
        ]))['plain'];
    }

    /** @return array<string,mixed> */
    private function get(string $key, string $tenant, string $path): array
    {
        $this->armFullResolution();
        $request = Request::create('/v1/admin/commerce' . $path, 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer unused-clears-the-auth-middleware-bearer-gate',
            'HTTP_X_API_KEY' => $key,
            'HTTP_X_TENANT_ID' => $tenant,
        ]);
        $app = new Application($this->appContext());
        $response = $app->handle($request);
        $app->terminate($request, $response);
        self::assertSame(200, $response->getStatusCode(), $path . ' ' . (string) $response->getContent());

        return (array) json_decode((string) $response->getContent(), true);
    }
}
