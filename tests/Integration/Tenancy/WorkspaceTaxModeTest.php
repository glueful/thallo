<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Extensions\Commerce\Support\CommerceSettings;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;

/**
 * "Prices include tax" is a per-workspace store setting (tax-inclusive prices design): Commerce
 * reads it through Thallo's settings seam inside the workspace that prices the cart, so turning it
 * on in one workspace never changes another's prices.
 *
 * Opt-in, like every retrofit suite: THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class WorkspaceTaxModeTest extends RetrofittedTenantTestCase
{
    private const KEY = 'commerce.tax.prices_include_tax';

    protected function tearDown(): void
    {
        foreach ([self::$tenantAUuid, self::$tenantBUuid] as $tenant) {
            $this->runAsTenant($tenant, fn () => $this->container()->get(SettingsStore::class)->forget(self::KEY));
        }
        parent::tearDown();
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
}
