<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Shop;

use Glueful\Cache\CacheStore;
use Glueful\Extensions\Commerce\Catalog\CatalogService;
use Glueful\Extensions\Commerce\Tax\TaxRateService;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Tenancy\System\SystemFlags;

/**
 * Tax-inclusive prices, product pages (tax-inclusive prices design, "Product pages"): with "Prices
 * include tax" on in a store that charges tax, every product price says "incl. tax" — the product
 * page, its buy button, the shop's cards — and the JSON the browser builds Featured product and
 * wishlist cards from says so too. Structured data states `valueAddedTaxIncluded`. With the switch
 * off, or in a store that charges no tax, nothing changes.
 *
 * Tenant mode (b), as {@see ShopCatalogTest}.
 */
final class ShopInclTaxNoteTest extends AppTestCase
{
    private const TENANT = 'shoptaxtena1';
    private const NOTE = '<span class="shop-price__tax-note">incl. tax</span>';

    private static int $seq = 0;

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
        foreach (['commerce_tax_rates', 'commerce_variants', 'commerce_products'] as $table) {
            $pdo->exec('DELETE FROM ' . $table);
        }
        $this->container()->get(CacheStore::class)->deletePattern('shop:*');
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
        $this->container()->get(CacheStore::class)->deletePattern('shop:*');
    }

    private function seedProduct(string $slug, int $price): string
    {
        $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
            'slug' => $slug,
            'name' => ucfirst(str_replace('-', ' ', $slug)),
            'status' => 'active',
            'type' => 'physical',
            'variants' => [[
                'sku' => 'sku-' . $slug . '-' . (++self::$seq), 'price' => $price, 'currency' => 'USD',
                'option_values' => [],
            ]],
        ]);
        return (string) $product['uuid'];
    }

    private function html(string $path): string
    {
        $response = $this->handle(Request::create($path, 'GET'));
        self::assertSame(200, $response->getStatusCode());
        return (string) $response->getContent();
    }

    /** @return array<string,mixed> */
    private function json(string $path): array
    {
        $response = $this->handle(Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']));
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        return (array) json_decode((string) $response->getContent(), true);
    }

    /** The Featured product JSON's note flag — what shop.js builds the block's price from. */
    private function featuredNote(string $slug): mixed
    {
        return $this->json('/_shop/blocks/featured-product?product_slug=' . $slug)['product']['incl_tax_note'] ?? null;
    }

    /** The wishlist JSON's note flag for one product — what shop.js builds the card's price from. */
    private function wishlistNote(string $uuid): mixed
    {
        return $this->json('/_shop/wishlist/items?uuids[]=' . $uuid)['items'][0]['incl_tax_note'] ?? null;
    }

    /** @return array<string,mixed> */
    private function structuredData(string $html): array
    {
        self::assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m));
        return (array) json_decode($m[1], true);
    }

    public function testProductPriceSaysInclTaxWhenTheSwitchIsOn(): void
    {
        $uuid = $this->seedProduct('vat-lamp', 1200);
        $this->setTax(2000, true);

        $page = $this->html('/shop/products/vat-lamp');
        // The main price, then the buy button: the note follows each price, outside the span
        // shop.js rewrites on a variant or quantity change.
        self::assertStringContainsString(
            '<span class="shop-product__price-current">$12.00</span> ' . self::NOTE,
            $page,
        );
        self::assertStringContainsString('<span data-shop-buy-price>$12.00</span> ' . self::NOTE, $page);

        // The shop's cards.
        self::assertStringContainsString(
            '<span class="shop-grid__price-current">$12.00</span> ' . self::NOTE,
            $this->html('/shop'),
        );

        // What the browser builds Featured product and wishlist cards from.
        self::assertTrue($this->featuredNote('vat-lamp'));
        self::assertTrue($this->wishlistNote($uuid));
    }

    public function testNoInclTaxNoteWhenTheSwitchIsOff(): void
    {
        $uuid = $this->seedProduct('ex-lamp', 1200);
        $this->setTax(2000, false);

        self::assertStringNotContainsString('shop-price__tax-note', $this->html('/shop/products/ex-lamp'));
        self::assertStringNotContainsString('shop-price__tax-note', $this->html('/shop'));
        self::assertFalse($this->featuredNote('ex-lamp'));
        self::assertFalse($this->wishlistNote($uuid));
    }

    public function testNoInclTaxNoteWhenTheStoreChargesNoTax(): void
    {
        $uuid = $this->seedProduct('free-lamp', 1200);
        $this->setTax(0, true);

        self::assertStringNotContainsString('shop-price__tax-note', $this->html('/shop/products/free-lamp'));
        self::assertStringNotContainsString('shop-price__tax-note', $this->html('/shop'));
        self::assertFalse($this->featuredNote('free-lamp'));
        self::assertFalse($this->wishlistNote($uuid));
        self::assertArrayNotHasKey(
            'priceSpecification',
            $this->structuredData($this->html('/shop/products/free-lamp'))['offers'],
        );
    }

    public function testAStoreTaxedThroughTheRateTableSaysInclTax(): void
    {
        $uuid = $this->seedProduct('rate-lamp', 1200);
        $this->container()->get(TaxRateService::class)->create($this->appContext(), [
            'country' => 'GB', 'rate_bps' => 2000, 'label' => 'VAT',
        ]);
        $this->setTax(0, true);

        $page = $this->html('/shop/products/rate-lamp');
        self::assertStringContainsString(
            '<span class="shop-product__price-current">$12.00</span> ' . self::NOTE,
            $page,
        );
        $offers = $this->structuredData($page)['offers'];
        self::assertTrue($offers['priceSpecification']['valueAddedTaxIncluded'] ?? false);
        self::assertTrue($this->wishlistNote($uuid));
    }

    public function testStructuredDataStatesWhetherTaxIsIncluded(): void
    {
        $this->seedProduct('sd-lamp', 1200);

        $this->setTax(2000, false);
        $offers = $this->structuredData($this->html('/shop/products/sd-lamp'))['offers'];
        // Today's output, unchanged.
        self::assertSame(['@type' => 'Offer', 'price' => '12.00', 'priceCurrency' => 'USD'], $offers);

        $this->setTax(2000, true);
        $offers = $this->structuredData($this->html('/shop/products/sd-lamp'))['offers'];
        self::assertSame(
            [
                '@type' => 'PriceSpecification', 'price' => '12.00', 'priceCurrency' => 'USD',
                'valueAddedTaxIncluded' => true,
            ],
            $offers['priceSpecification'],
        );
    }
}
