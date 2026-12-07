<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Commerce;

use Glueful\Extensions\Commerce\Catalog\CatalogService;
use Glueful\Extensions\Commerce\Orders\DraftOrderService;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Tenancy\System\SystemFlags;

/**
 * Tax-inclusive prices, draft orders: a draft's `prices_include_tax` describes the totals stored on
 * it, so turning the store setting on changes nothing until the draft is repriced — then the flag and
 * the totals change together. The admin shows the draft's own flag, never the current setting.
 */
final class DraftTaxModeTest extends AppTestCase
{
    private const TENANT = 'drafttaxten1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->truncate();
        $this->flags()->put('tenancy.schema_state', 'widened');
        $this->flags()->put('tenancy.default_tenant_uuid', self::TENANT);
    }

    protected function tearDown(): void
    {
        $store = $this->container()->get(SettingsStore::class);
        $store->forget('commerce.tax.flat_rate_bps');
        $store->forget('commerce.tax.prices_include_tax');
        $this->truncate();
        $this->flags()->forget('tenancy.schema_state');
        $this->flags()->forget('tenancy.default_tenant_uuid');
        parent::tearDown();
    }

    private function truncate(): void
    {
        $pdo = $this->connection()->getPDO();
        foreach (['commerce_order_lines', 'commerce_orders', 'commerce_variants', 'commerce_products'] as $table) {
            $pdo->exec('DELETE FROM ' . $table);
        }
    }

    private function flags(): SystemFlags
    {
        return $this->container()->get(SystemFlags::class);
    }

    private function setTax(int $bps, bool $included): void
    {
        $this->container()->get(SettingsStore::class)->putMany([
            'commerce.tax.flat_rate_bps' => (string) $bps,
            'commerce.tax.prices_include_tax' => $included ? '1' : '0',
        ]);
    }

    private function drafts(): DraftOrderService
    {
        return $this->container()->get(DraftOrderService::class);
    }

    public function testDraftKeepsItsModeUntilRecalculated(): void
    {
        $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
            'slug' => 'draft-lamp', 'name' => 'Draft lamp', 'status' => 'active', 'type' => 'physical',
            'variants' => [['sku' => 'draft-lamp-1', 'price' => 1200, 'currency' => 'USD', 'option_values' => []]],
        ]);
        $variant = (string) $product['variants'][0]['uuid'];

        $this->setTax(2000, false);
        $draft = $this->drafts()->create($this->appContext(), ['fulfillment_mode' => 'in_store']);
        $uuid = (string) $draft['order']['uuid'];
        $priced = $this->drafts()->addLine($this->appContext(), $uuid, ['variant_uuid' => $variant, 'quantity' => 1]);
        self::assertFalse($priced['order']['prices_include_tax']);
        self::assertSame([240, 1440], [(int) $priced['order']['tax_total'], (int) $priced['order']['grand_total']]);

        $this->setTax(2000, true);
        $read = $this->drafts()->find($this->appContext(), $uuid);
        self::assertFalse($read['order']['prices_include_tax'], 'the stored totals are still tax exclusive');
        self::assertSame([240, 1440], [(int) $read['order']['tax_total'], (int) $read['order']['grand_total']]);

        $line = (string) $read['lines'][0]['uuid'];
        $repriced = $this->drafts()->updateLine($this->appContext(), $uuid, $line, ['quantity' => 2]);
        self::assertTrue($repriced['order']['prices_include_tax']);
        self::assertSame([400, 2400], [(int) $repriced['order']['tax_total'], (int) $repriced['order']['grand_total']]);
    }
}
