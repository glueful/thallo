<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Commerce;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Cache\CacheStore;
use Glueful\Cache\Drivers\ArrayCacheDriver;
use Glueful\Extensions\Commerce\Catalog\CatalogService;
use Glueful\Extensions\Commerce\Tenancy\CommerceTenantResolution;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Commerce\Http\CommerceSettingsController;
use Thallo\Commerce\Shop\CatalogGeneration;
use Thallo\Commerce\Shop\PriceDisplayGuard;
use Thallo\Commerce\Shop\ShopPageCache;
use Thallo\Commerce\Shop\ShopTaxDisplay;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ListingPageSeed;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\Cache\RenderCacheHints;
use Thallo\Render\RenderContextExtension;
use Thallo\Tenancy\System\SystemFlags;

/**
 * Tax-inclusive prices, cached pages: store-settings writes purge nothing, so every page that prints a
 * price carries the workspace's price-display guard, read before the setting. Turning "Prices include
 * tax" on (or changing the tax rate) replaces the guard, so no cached page, old ETag or render that
 * read the old mode outlives the switch — in that workspace only.
 */
final class PriceDisplayCacheTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    private const TENANT = 'pricedispta1';
    private const OTHER = 'pricedisptb1';
    private const NOTE = 'shop-price__tax-note';

    private static int $seq = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$app?->getContainer()->get(\Glueful\Database\Connection::class)->getPDO()->exec(
            "ALTER TABLE entries ADD COLUMN IF NOT EXISTS tenant_uuid VARCHAR(191) NOT NULL DEFAULT ''"
        );
    }

    public static function tearDownAfterClass(): void
    {
        self::$app?->getContainer()->get(\Glueful\Database\Connection::class)->getPDO()->exec(
            'ALTER TABLE entries DROP COLUMN IF EXISTS tenant_uuid'
        );
        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
        $this->truncate();
        $this->flags()->put('tenancy.schema_state', 'widened');
        $this->useTenant(self::TENANT);
    }

    protected function tearDown(): void
    {
        foreach ([self::TENANT, self::OTHER] as $tenant) {
            $this->useTenant($tenant);
            $store = $this->container()->get(SettingsStore::class);
            $store->forget('commerce.tax.flat_rate_bps');
            $store->forget('commerce.tax.prices_include_tax');
            $store->forget('commerce.invoice.show_sku');
            $this->cache()->delete(PriceDisplayGuard::key($tenant));
            $this->cache()->delete(CatalogGeneration::key($tenant));
        }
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
        $this->cache()->deletePattern('shop:*');
        $this->cache()->deletePattern('render:*');
    }

    private function flags(): SystemFlags
    {
        return $this->container()->get(SystemFlags::class);
    }

    private function cache(): CacheStore
    {
        return $this->container()->get(CacheStore::class);
    }

    private function useTenant(string $tenant): void
    {
        $this->flags()->put('tenancy.default_tenant_uuid', $tenant);
        $this->container()->get(SettingsStore::class)->clearCache();
    }

    /** A write through Store settings — what the admin's switch sends. */
    private function putSettings(array $body): void
    {
        $response = $this->container()->get(CommerceSettingsController::class)->update(Request::create(
            '/x',
            'PUT',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            (string) json_encode($body),
        ));
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
    }

    private function seedProduct(string $slug): void
    {
        $seq = ++self::$seq;
        $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
            'slug' => $slug, 'name' => ucfirst($slug), 'status' => 'active', 'type' => 'physical',
            'variants' => [['sku' => 'pd-sku-' . $seq, 'price' => 1200, 'currency' => 'USD', 'option_values' => []]],
        ]);
    }

    /** A published landing page whose body is one Product grid — an ordinary page that prints prices. */
    private function gridPage(): string
    {
        $type = (string) $this->container()->get(ContentTypeRepository::class)->create([
            'slug' => 'landing', 'name' => 'Landing pages', 'public_delivery' => true, 'schema' => [
                ['name' => 'title', 'type' => 'string', 'required' => true],
                ['name' => 'body', 'type' => 'blocks'],
            ],
        ]);
        (new ListingPageSeed($this->container(), $this->container()->get(ApplicationContext::class)))->publish(
            $type,
            'prices',
            ['title' => 'Prices', 'body' => [['id' => 'pricegrid001', 'type' => 'product-grid', 'data' => []]]],
            '2026-12-01 09:00:00',
        );
        return '/landing/prices';
    }

    /** @param array<string,string> $headers */
    private function get(string $path, array $headers = []): Response
    {
        $request = Request::create($path, 'GET');
        foreach ($headers as $name => $value) {
            $request->headers->set($name, $value);
        }
        return $this->handle($request);
    }

    private function warmWithTheSwitchOff(string $path): Response
    {
        $this->putSettings(['commerce.tax.flat_rate_bps' => 2000, 'commerce.tax.prices_include_tax' => false]);
        $first = $this->get($path);
        self::assertStringNotContainsString(self::NOTE, (string) $first->getContent());
        self::assertSame(
            (string) $first->headers->get('ETag'),
            (string) $this->get($path)->headers->get('ETag'),
            'precondition: the page is served from cache',
        );
        return $first;
    }

    public function testAWarmedProductPageShowsTheNewModeAfterTheSwitch(): void
    {
        $this->seedProduct('guard-lamp');
        $this->warmWithTheSwitchOff('/shop/products/guard-lamp');

        $this->putSettings(['commerce.tax.prices_include_tax' => true]);

        self::assertStringContainsString(self::NOTE, (string) $this->get('/shop/products/guard-lamp')->getContent());
    }

    public function testAnOrdinaryPageWithAProductBlockShowsTheNewMode(): void
    {
        $this->seedProduct('grid-lamp');
        $path = $this->gridPage();
        $this->warmWithTheSwitchOff($path);

        $this->putSettings(['commerce.tax.prices_include_tax' => true]);

        self::assertStringContainsString(self::NOTE, (string) $this->get($path)->getContent());
    }

    public function testAnOldETagIsNotConfirmedAfterTheSwitch(): void
    {
        $this->seedProduct('etag-lamp');
        $warm = $this->warmWithTheSwitchOff('/shop/products/etag-lamp');

        $this->putSettings(['commerce.tax.prices_include_tax' => true]);

        $response = $this->get('/shop/products/etag-lamp', ['If-None-Match' => (string) $warm->headers->get('ETag')]);
        self::assertSame(200, $response->getStatusCode(), 'no 304 for the ETag of the old mode');
        self::assertStringContainsString(self::NOTE, (string) $response->getContent());
    }

    public function testARenderThatReadTheOldModeIsNotServed(): void
    {
        $middleware = new ShopPageCache(
            $this->cache(),
            $this->container()->get(CommerceTenantResolution::class),
            'default',
            static fn (): string => 'fp',
            true,
            3600,
            $this->appContext(),
        );
        $guard = new PriceDisplayGuard($this->cache());
        $render = function (string $body, ?\Closure $during = null): \Closure {
            return static function (Request $request) use ($body, $during): Response {
                $during?->__invoke();
                $request->attributes->set(RenderCacheHints::ATTRIBUTE, new RenderCacheHints());
                return new Response($body, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
            };
        };

        // The switch lands while the page renders with the mode it read before: not stored.
        $middleware->handle(
            Request::create('/shop', 'GET'),
            $render('old mode', fn () => $guard->bump(self::TENANT)),
        );
        $next = $middleware->handle(Request::create('/shop', 'GET'), $render('new mode'));
        self::assertSame('new mode', $next->getContent(), 'the next request re-renders');

        // And an entry stored under the old token (a worker that stored just before the switch) is refused.
        self::assertSame(
            'new mode',
            $middleware->handle(Request::create('/shop', 'GET'), $render('unused'))->getContent(),
            'precondition: stored under the current token',
        );
        $guard->bump(self::TENANT);
        self::assertSame(
            'newer mode',
            $middleware->handle(Request::create('/shop', 'GET'), $render('newer mode'))->getContent(),
        );
    }

    /** A cache that answers everything except the price-display token (a read failing for that key). */
    private function cacheBlindToThePriceToken(): CacheStore
    {
        return new class () extends ArrayCacheDriver {
            public function get(string $key, mixed $default = null): mixed
            {
                return str_starts_with($key, PriceDisplayGuard::key('')) ? $default : parent::get($key, $default);
            }

            public function setNx(string $key, mixed $value, int $ttl = 3600): bool
            {
                return str_starts_with($key, PriceDisplayGuard::key('')) ? false : parent::setNx($key, $value, $ttl);
            }
        };
    }

    public function testAShopPageIsNotStoredWhenThePriceTokenCannotBeRead(): void
    {
        $middleware = new ShopPageCache(
            $this->cacheBlindToThePriceToken(),
            $this->container()->get(CommerceTenantResolution::class),
            'default',
            static fn (): string => 'fp',
            true,
            3600,
            $this->appContext(),
        );
        $render = static fn (string $body): \Closure => static function (Request $request) use ($body): Response {
            $request->attributes->set(RenderCacheHints::ATTRIBUTE, new RenderCacheHints());
            return new Response($body, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        };

        self::assertSame('first', $middleware->handle(Request::create('/shop', 'GET'), $render('first'))->getContent());
        self::assertSame(
            'second',
            $middleware->handle(Request::create('/shop', 'GET'), $render('second'))->getContent(),
            'served, never stored: no entry without a price guard',
        );
    }

    public function testARenderThatCannotReadThePriceTokenIsUncacheable(): void
    {
        $real = $this->container();
        $blind = $this->cacheBlindToThePriceToken();
        $context = new ApplicationContext($this->appContext()->getBasePath(), 'testing');
        $context->setContainer(new class ($real, $blind) implements ContainerInterface {
            public function __construct(private ContainerInterface $real, private CacheStore $blind)
            {
            }

            public function get(string $id): mixed
            {
                return $id === CacheStore::class ? $this->blind : $this->real->get($id);
            }

            public function has(string $id): bool
            {
                return $this->real->has($id);
            }
        });
        $extension = $real->get(RenderContextExtension::class);
        $extension->resetTags();

        (new ShopTaxDisplay($context))->pricesIncludeTax();

        self::assertTrue($extension->drainCacheHints()->uncacheable, 'no token, no cached render');
    }

    public function testTheSwitchInWorkspaceAKeepsWorkspaceBsCache(): void
    {
        $this->useTenant(self::OTHER);
        $this->seedProduct('b-lamp');
        $this->warmWithTheSwitchOff('/shop/products/b-lamp');

        $this->useTenant(self::TENANT);
        $this->putSettings(['commerce.tax.flat_rate_bps' => 2000, 'commerce.tax.prices_include_tax' => true]);

        // B's page is still the cached one: a rename that purges nothing does not show.
        $this->connection()->getPDO()->exec("UPDATE commerce_products SET name = 'Renamed' WHERE slug = 'b-lamp'");
        $this->useTenant(self::OTHER);
        $page = (string) $this->get('/shop/products/b-lamp')->getContent();
        self::assertStringNotContainsString('Renamed', $page, 'B is a cache hit');
        self::assertStringNotContainsString(self::NOTE, $page);
    }

    public function testOnlyAChangeToThePriceModeOrTaxRateReplacesTheGuard(): void
    {
        $guard = new PriceDisplayGuard($this->cache());
        $before = $guard->read(self::TENANT);
        self::assertIsString($before);

        $this->putSettings(['commerce.invoice.show_sku' => true]);
        self::assertSame($before, $guard->read(self::TENANT), 'an unrelated setting keeps it');

        $this->putSettings(['commerce.tax.prices_include_tax' => false]);
        self::assertSame($before, $guard->read(self::TENANT), 'writing the value it already has keeps it');

        $this->putSettings(['commerce.tax.flat_rate_bps' => 1500]);
        $afterRate = $guard->read(self::TENANT);
        self::assertNotSame($before, $afterRate, 'a new tax rate replaces it');

        $this->putSettings(['commerce.tax.prices_include_tax' => true]);
        self::assertNotSame($afterRate, $guard->read(self::TENANT), 'the switch replaces it');
    }
}
