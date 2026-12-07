<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Extensions\Commerce\Catalog\CatalogService;
use Glueful\Extensions\Commerce\Support\CommerceSettings;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Commerce\Http\CommerceSettingsController;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;

/**
 * "Prices include tax" is a per-workspace store setting (tax-inclusive prices design): Commerce
 * reads it through Thallo's settings seam inside the workspace that prices the cart, so turning it
 * on in one workspace never changes another's prices — and each workspace's storefront says
 * "incl. tax" by its own setting.
 *
 * Opt-in, like every retrofit suite: THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class WorkspaceTaxModeTest extends RetrofittedTenantTestCase
{
    private const KEY = 'commerce.tax.prices_include_tax';
    private const NOTE = 'shop-price__tax-note';

    protected static function servesPublicPages(): bool
    {
        return true;
    }

    protected function tearDown(): void
    {
        foreach ([self::$tenantAUuid, self::$tenantBUuid] as $tenant) {
            $this->runAsTenant($tenant, function (): void {
                $store = $this->container()->get(SettingsStore::class);
                $store->forget(self::KEY);
                $store->forget('commerce.tax.flat_rate_bps');
            });
        }
        parent::tearDown();
    }

    /** A Store-settings write in the workspace — what the admin's switch sends. */
    private function switchTo(string $tenant, bool $on): void
    {
        $this->runAsTenant($tenant, function () use ($on): void {
            $this->container()->get(SettingsStore::class)->clearCache();
            $response = $this->container()->get(CommerceSettingsController::class)->update(Request::create(
                '/x',
                'PUT',
                [],
                [],
                [],
                ['CONTENT_TYPE' => 'application/json'],
                (string) json_encode(['commerce.tax.flat_rate_bps' => 2000, self::KEY => $on]),
            ));
            self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        });
    }

    private function productPageSaysInclTax(string $tenant): bool
    {
        // One container serves both workspaces here; a request starts with an empty settings memo.
        $this->container()->get(SettingsStore::class)->clearCache();
        $response = $this->visitAsTenant($tenant, Request::create('/shop/products/lamp', 'GET'));
        self::assertSame(200, $response->getStatusCode());
        return str_contains((string) $response->getContent(), self::NOTE);
    }

    private function pricesIncludeTax(string $tenant): bool
    {
        return (bool) $this->runAsTenant($tenant, function (): bool {
            $this->container()->get(SettingsStore::class)->clearCache();
            return CommerceSettings::pricesIncludeTax($this->appContext());
        });
    }

    public function testEachWorkspacePricesByItsOwnSetting(): void
    {
        self::assertFalse($this->pricesIncludeTax(self::$tenantAUuid));
        self::assertFalse($this->pricesIncludeTax(self::$tenantBUuid));

        $this->runAsTenant(
            self::$tenantAUuid,
            fn () => $this->container()->get(SettingsStore::class)->putMany([self::KEY => '1']),
        );

        self::assertTrue($this->pricesIncludeTax(self::$tenantAUuid));
        self::assertFalse($this->pricesIncludeTax(self::$tenantBUuid));
    }

    public function testEachWorkspacesStorefrontSaysInclTaxByItsOwnSetting(): void
    {
        foreach (['a' => self::$tenantAUuid, 'b' => self::$tenantBUuid] as $name => $tenant) {
            $this->runAsTenant($tenant, fn () => $this->container()->get(CatalogService::class)
                ->createProduct($this->appContext(), [
                    'slug' => 'lamp', 'name' => 'Lamp ' . $name, 'status' => 'active', 'type' => 'digital',
                    'variants' => [['sku' => 'lamp-' . $name, 'price' => 1200, 'currency' => 'USD',
                        'option_values' => []]],
                ]));
        }

        $this->switchTo(self::$tenantAUuid, true);
        $this->switchTo(self::$tenantBUuid, false);
        self::assertTrue($this->productPageSaysInclTax(self::$tenantAUuid));
        self::assertFalse($this->productPageSaysInclTax(self::$tenantBUuid));

        $this->switchTo(self::$tenantAUuid, false);
        $this->switchTo(self::$tenantBUuid, true);
        self::assertFalse($this->productPageSaysInclTax(self::$tenantAUuid));
        self::assertTrue($this->productPageSaysInclTax(self::$tenantBUuid));
    }
}
