<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Commerce;

use Glueful\Api\Webhooks\Contracts\WebhookDispatcherInterface;
use Glueful\Api\Webhooks\WebhookDispatcher;
use Glueful\Extensions\Commerce\Catalog\CatalogService;
use Glueful\Extensions\Commerce\Events\OrderPlaced;
use Glueful\Extensions\Commerce\Inventory\InventoryService;
use Glueful\Extensions\Commerce\Invoices\InvoiceData;
use Glueful\Extensions\Commerce\Mail\MailTemplates;
use Glueful\Extensions\Commerce\Marketplace\SellerWebhookPayloadProjector;
use Glueful\Extensions\Commerce\Orders\DraftFinalizationService;
use Glueful\Extensions\Commerce\Orders\DraftOrderService;
use Glueful\Extensions\Commerce\Support\CostFields;
use Glueful\Extensions\Commerce\Support\TokenHasher;
use Glueful\Helpers\Utils;
use Glueful\Notifications\Services\NotificationService;
use Glueful\Routing\Router;
use Psr\Container\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Contracts\Delivery\CanonicalPublicOriginResolver;
use Thallo\Commerce\Email\SendOrderEmails;
use Thallo\Commerce\Http\Shop\CartCookie;
use Thallo\Commerce\Orders\OrderCsvWriter;
use Thallo\Core\Content\Pipeline\Listeners\DispatchWebhookListener;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * Cost stays private on every surface that isn't the admin API (cost, barcode and scanning design
 * §5). {@see CostAccessTest} covers the admin API, where View costs decides; everywhere else no one
 * sees cost, so these tests fail on any cost key (`CostFields::KEYS`) at any depth, or the seeded
 * cost value in any position.
 *
 * The cost is a distinctive {@see self::COST} so a value walk can't mistake a price for it.
 *
 * Seller routes: `/commerce/seller/*` registers only with `commerce.marketplace.enabled`, which is off
 * by default and which Thallo's diagnose flags as unsupported, so the live router has none. A future
 * Thallo mount of those routes must add the ownership assertions here: a seller sees and sets its own
 * variant's cost, gets 403/404 for another seller's, can't reach another workspace's, and the admin
 * marketplace group shows no cost to a user without View costs.
 */
final class CostPrivacySurfacesTest extends AppTestCase
{
    private const COST = 4321;
    private const PRICE = 1200;
    private const SLUG = 'privacy-lamp';
    private const ORDER_TOKEN = 'privacy-order-token-0001';

    private string $productUuid = '';
    private string $variantUuid = '';
    private string $orderUuid = '';
    private string $orderNumber = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->truncate();
        $this->seed();
    }

    protected function tearDown(): void
    {
        $this->truncate();
        parent::tearDown();
    }

    public function testStorefrontApiHasNoCostAtAnyDepth(): void
    {
        $this->assertNoCost('product list', $this->json('GET', '/commerce/products'));
        $this->assertNoCost('product detail', $this->json('GET', '/commerce/products/' . self::SLUG));

        $created = $this->json('POST', '/commerce/cart', [], [], 201);
        $token = (string) ($created['data']['token'] ?? '');
        self::assertNotSame('', $token, 'cart token');
        $cartHeaders = ['HTTP_X_CART_TOKEN' => $token];
        $added = $this->json(
            'POST',
            '/commerce/cart/lines',
            ['variant_uuid' => $this->variantUuid, 'quantity' => 1],
            $cartHeaders,
            [200, 201],
        );
        $this->assertNoCost('cart add', $added);
        $cart = $this->json('GET', '/commerce/cart', [], $cartHeaders);
        self::assertNotSame([], $cart['data']['lines'] ?? [], 'the cart holds the variant');
        $this->assertNoCost('cart', $cart);

        $quote = $this->json('POST', '/commerce/checkout/quote', [
            'shipping_address' => ['country' => 'US', 'postal_code' => '10001', 'line1' => '1 Main St',
                'city' => 'New York', 'name' => 'Pat Buyer'],
        ], $cartHeaders);
        self::assertNotSame([], $quote['data']['lines'] ?? [], 'the quote prices the line');
        $this->assertNoCost('checkout quote', $quote);

        $order = $this->json('GET', '/commerce/orders/' . $this->orderNumber, [], [
            'HTTP_X_ORDER_TOKEN' => self::ORDER_TOKEN,
        ]);
        self::assertNotSame([], $order['data'] ?? [], 'the customer sees the order');
        $this->assertNoCost('customer order view', $order);
    }

    public function testShopJsonHasNoCost(): void
    {
        $featured = $this->json('GET', '/_shop/blocks/featured-product?product_slug=' . self::SLUG);
        self::assertNotSame([], $featured, 'featured product resolves');
        $this->assertNoCost('featured-product block', $featured);

        $wishlist = $this->json('GET', '/_shop/wishlist/items?uuids[]=' . $this->productUuid);
        self::assertNotSame([], $wishlist['items'] ?? [], 'wishlist resolves the product');
        $this->assertNoCost('wishlist items', $wishlist);

        $add = $this->handle(Request::create(
            '/_shop/cart/add',
            'POST',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_ORIGIN' => $this->origin(), 'HTTP_REFERER' => $this->origin() . '/'],
            (string) json_encode(['variant_uuid' => $this->variantUuid, 'quantity' => 1]),
        ));
        self::assertSame(200, $add->getStatusCode(), (string) $add->getContent());
        $this->assertNoCost('shop cart add', $this->decode($add));
        $cookie = null;
        foreach ($add->headers->getCookies() as $candidate) {
            if ($candidate->getName() === CartCookie::NAME) {
                $cookie = (string) $candidate->getValue();
            }
        }
        self::assertNotNull($cookie, 'a cart cookie was minted');
        $cart = $this->handle(Request::create('/_shop/cart', 'GET', [], [CartCookie::NAME => $cookie]));
        self::assertSame(200, $cart->getStatusCode(), (string) $cart->getContent());
        $decoded = $this->decode($cart);
        self::assertSame(1, $decoded['item_count'] ?? null, 'the shop cart holds the variant');
        $this->assertNoCost('shop cart', $decoded);
    }

    public function testOrderCsvHasNoCostColumn(): void
    {
        self::assertSame([], array_values(array_intersect(OrderCsvWriter::COLUMNS, CostFields::KEYS)));
    }

    /**
     * Commerce hands the full order row (lines included) to the mail listeners, so the order here
     * carries cost at the top and on its line; nothing a buyer receives may show it. The invoice is
     * drawn in the admin from {@see InvoiceData}, so pinning its payload covers the printed invoice.
     */
    public function testOrderEmailAndInvoiceDoNotShowCost(): void
    {
        $lines = [[
            'product_name' => 'Privacy lamp', 'sku' => 'privacy-lamp-1', 'quantity' => 1,
            'unit_price' => self::PRICE, 'line_total' => self::PRICE, 'unit_cost' => 12345, 'cost_price' => 12345,
        ]];
        $order = [
            'uuid' => $this->orderUuid, 'order_number' => 'ORD-PRIV', 'email' => 'buyer@example.test',
            'currency' => 'USD', 'grand_total' => self::PRICE, 'subtotal' => self::PRICE, 'status' => 'paid',
            'cost_minor' => 12345, 'gross_margin_minor' => 12345, 'lines' => $lines,
        ];

        $sent = [];
        $notifications = $this->createMock(NotificationService::class);
        $notifications->method('send')->willReturnCallback(
            static function (string $type, $recipient, string $subject, array $data) use (&$sent): array {
                $sent[] = $subject . ' ' . json_encode($data);

                return ['status' => 'success'];
            },
        );
        (new SendOrderEmails($this->appContext(), $notifications))->onOrderPlaced(new OrderPlaced($order));
        self::assertCount(1, $sent, 'the order confirmation was sent');

        $engine = MailTemplates::render('order_placed', $order, []);
        $invoice = InvoiceData::build($this->appContext(), $order, $lines, [], ['name' => 'Shop']);

        foreach (
            ['confirmation email' => $sent[0], 'engine email' => $engine['subject'] . ' ' . $engine['body'],
                'invoice data' => (string) json_encode($invoice)] as $surface => $text
        ) {
            self::assertStringNotContainsString('12345', $text, $surface);
            self::assertStringNotContainsString('123.45', $text, $surface);
        }
        $this->assertNoCost('invoice data', $invoice);
    }

    public function testCommerceEventsNeverReachTheWebhookDispatcher(): void
    {
        $dispatcher = $this->createMock(WebhookDispatcherInterface::class);
        $dispatcher->expects(self::never())->method('dispatch');
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            fn (string $id): mixed => $id === WebhookDispatcher::class ? $dispatcher : $this->container()->get($id),
        );

        (new DispatchWebhookListener($container, $this->appContext()))(new OrderPlaced([
            'uuid' => $this->orderUuid, 'cost_minor' => self::COST,
        ]));

        // Marketplace seller webhooks project an allowlist; a cost-laden slice must come out clean.
        $slice = [
            'order_uuid' => $this->orderUuid, 'unit_cost' => self::COST, 'cost_price' => self::COST,
            'cost_minor' => self::COST, 'lines' => [['sku' => 'x', 'quantity' => 1, 'unit_price' => self::PRICE,
                'unit_cost' => self::COST, 'cost_price' => self::COST]],
        ];
        $projector = new SellerWebhookPayloadProjector();
        foreach (
            ['order.placed', 'order.paid', 'order.canceled', 'seller_order.fulfilled', 'refund.completed',
                'payout.recorded', 'stock.adjusted', 'product.adopted', 'product.transferred'] as $event
        ) {
            $this->assertNoCost('seller webhook ' . $event, $projector->project($event, 'seller-1', $slice));
        }
    }

    public function testSellerRoutes(): void
    {
        $seller = array_values(array_filter(
            array_map(static fn (array $route): string => (string) $route['path'], $this->container()
                ->get(Router::class)->getAllRoutes()),
            static fn (string $path): bool => str_contains($path, '/commerce/seller'),
        ));

        self::assertSame([], $seller, 'seller routes are mounted: add the ownership assertions (class docblock)');
    }

    // ------------------------------------------------------------------

    /** @param array<string,mixed>|list<mixed> $data */
    private function assertNoCost(string $surface, array $data): void
    {
        self::assertSame([], self::costKeys($data), $surface . ': cost keys present');
        self::assertSame([], self::costValues($data), $surface . ': the cost value is present');
    }

    /** @return list<string> */
    private static function costKeys(mixed $data, string $path = ''): array
    {
        if (!is_array($data)) {
            return [];
        }
        $found = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, CostFields::KEYS, true)) {
                $found[] = $path . '.' . $key;
            }
            $found = [...$found, ...self::costKeys($value, $path . '.' . $key)];
        }

        return $found;
    }

    /** @return list<string> */
    private static function costValues(mixed $data, string $path = ''): array
    {
        if (!is_array($data)) {
            return in_array($data, [self::COST, (string) self::COST], true) ? [$path] : [];
        }
        $found = [];
        foreach ($data as $key => $value) {
            $found = [...$found, ...self::costValues($value, $path . '.' . $key)];
        }

        return $found;
    }

    /**
     * @param array<string,mixed> $body
     * @param array<string,string> $server
     * @param int|list<int> $status
     * @return array<string,mixed>
     */
    private function json(
        string $method,
        string $path,
        array $body = [],
        array $server = [],
        int|array $status = 200,
    ): array
    {
        $response = $this->handle(Request::create(
            $path,
            $method,
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'] + $server,
            $method === 'GET' ? null : (string) json_encode($body),
        ));
        self::assertContains($response->getStatusCode(), (array) $status, $path . ': ' . $response->getContent());

        return $this->decode($response);
    }

    /** @return array<string,mixed> */
    private function decode(Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);
        self::assertIsArray($decoded, (string) $response->getContent());

        return $decoded;
    }

    private function origin(): string
    {
        return $this->container()->get(CanonicalPublicOriginResolver::class)
            ->currentOrigin($this->appContext());
    }

    private function seed(): void
    {
        $product = $this->container()->get(CatalogService::class)->createProduct($this->appContext(), [
            'slug' => self::SLUG, 'name' => 'Privacy lamp', 'status' => 'active', 'type' => 'physical',
            'variants' => [[
                'sku' => 'privacy-lamp-1', 'price' => self::PRICE, 'currency' => 'USD', 'option_values' => [],
                'cost_price' => self::COST, 'barcode' => '4006381333931',
            ]],
        ]);
        $this->productUuid = (string) $product['uuid'];
        $this->variantUuid = (string) $product['variants'][0]['uuid'];
        $this->container()->get(InventoryService::class)->adjustAt(
            $this->appContext(),
            $this->variantUuid,
            10,
            'received',
            null,
            null,
            null,
            self::COST,
        );

        $drafts = $this->container()->get(DraftOrderService::class);
        $draft = $drafts->create($this->appContext(), ['fulfillment_mode' => 'in_store']);
        $this->orderUuid = (string) $draft['order']['uuid'];
        $priced = $drafts->addLine($this->appContext(), $this->orderUuid, [
            'variant_uuid' => $this->variantUuid, 'quantity' => 1,
        ]);
        $this->container()->get(DraftFinalizationService::class)->finalize(
            $this->appContext(),
            $this->orderUuid,
            'cost-privacy-' . Utils::generateNanoID(8),
            (int) $priced['order']['draft_revision'],
        );
        // A walk-in order mints no guest token; give it one so the customer order view can open it.
        $this->connection()->table('commerce_orders')->where('uuid', '=', $this->orderUuid)
            ->update(['guest_token_hash' => TokenHasher::hash(self::ORDER_TOKEN)]);
        $row = $this->connection()->table('commerce_orders')->select(['order_number'])
            ->where('uuid', '=', $this->orderUuid)->first();
        $this->orderNumber = (string) ($row['order_number'] ?? '');
    }

    private function truncate(): void
    {
        $pdo = $this->connection()->getPDO();
        foreach (
            [
                'commerce_cart_lines', 'commerce_carts', 'commerce_stock_movements', 'commerce_stock_levels',
                'commerce_order_events', 'commerce_order_lines', 'commerce_orders', 'commerce_variants',
                'commerce_products',
            ] as $table
        ) {
            $pdo->exec('DELETE FROM ' . $table);
        }
    }
}
