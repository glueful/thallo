<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocks;

use Glueful\Cache\CacheStore;
use Glueful\Extensions\Commerce\Tenancy\CommerceTenantResolution;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Commerce\Shop\ShopPageCache;
use Thallo\Core\Content\Blocks\BlockFactory;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Http\DeliveryEtag;
use Thallo\Core\Content\Schema\SchemaParseException;
use Thallo\Core\Content\Validation\FieldValidator;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Content\Repositories\RouteRepository;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\CountingPdoStatement;
use Thallo\Core\Tests\Support\Rbac\SignsInWithApiKeys;
use Thallo\Core\Content\Http\Controllers\BlockTypeController;
use Thallo\Core\Content\Http\DTOs\FieldDefinitionData;
use Thallo\Core\Content\Http\DTOs\UpdateBlockTypeData;
use Thallo\Core\Content\Layouts\LayoutWriteLock;
use Thallo\Core\Content\Layouts\LayoutRepository;
use Thallo\Contracts\ThemeBlocks\BlockDefaults;
use Thallo\Render\Http\Middleware\RenderPageCache;

final class BlockDefaultsTest extends AppTestCase
{
    use LostBlocks;
    use SignsInWithApiKeys;

    private const PAGE = '/pfrep/defaults';
    private const API = '/v1/content/pfrep/defaults';

    protected function setUp(): void
    {
        parent::setUp();
        $this->replaceWorld();
    }

    protected function tearDown(): void
    {
        $this->signEveryoneOut();
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        $this->container()->get(CacheStore::class)->deletePattern('shop:*');
        $this->container()->get(CacheStore::class)->delete('thallo:block-defaults');
        parent::tearDown();
    }

    /** @param array<string,mixed> $data */
    private function publishHeading(array $data): string
    {
        $entry = $this->draft([[
            'id' => 'wrap00000001', 'type' => 'container', 'data' => ['content' => [[
                'id' => 'head00000001', 'type' => 'heading', 'data' => $data,
            ]]],
        ]]);
        (new RouteRepository($this->connection()))->assign($entry, $this->replaceType, 'en', 'defaults');
        $this->publisher()->publish($entry, 'en', self::USER);
        return $entry;
    }

    public function testWithoutDefaultsTheEtagIsTheSameAsBefore(): void
    {
        $etag = new DeliveryEtag();
        self::assertSame('"4820097ed56e1f355387d2e76085945ace1c6b83"', $etag->forItem('v1', 'fields'));
        self::assertSame('"1151dae15cf34c6f78e3511f7b328113dbc6ac4b"', $etag->forList(['v1', 'v2'], 'fields'));
    }

    public function testWithoutDefaultsTheCacheKeysAreTheSameAsBefore(): void
    {
        $cache = $this->container()->get(CacheStore::class);
        $appearance = static fn (): string => 'blue-slate';
        $defaults = $this->container()->get(BlockDefaults::class);
        $render = new RenderPageCache($cache, 'default', $appearance, true, 60, blockDefaults: $defaults);
        $shop = new ShopPageCache(
            $cache,
            $this->container()->get(CommerceTenantResolution::class),
            'default',
            $appearance,
            true,
            60,
            $this->appContext(),
            $defaults
        );
        self::assertSame(
            'render:default:blue-slate:%2Fpage',
            (new \ReflectionMethod($render, 'key'))->invoke($render, '/page')
        );
        self::assertSame(
            'shop:tenantA:en:default:blue-slate:1:%2Fshop',
            (new \ReflectionMethod($shop, 'key'))->invoke($shop, 'tenantA', 'en', '/shop', 1)
        );
    }

    public function testTheSameQueriesAsBeforeWithoutDefaults(): void
    {
        $this->publishHeading(['text' => 'Original title']);
        // Router boot and container singletons depend on what else has run in this process.
        $this->handle(Request::create(self::PAGE));
        $this->handle(Request::create(self::API));
        $this->handle(Request::create('/'));
        $this->handle(Request::create('/missing-defaults-page'));
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        $this->container()->get(BlockTypeRepository::class)->resetSchemaMemo();
        $this->container()->get(\Thallo\Contracts\Style\BlockStyleRegistry::class)->reset();
        $pdo = $this->connection()->getPDO();
        $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        try {
            foreach ([self::PAGE, self::PAGE, self::API] as $url) {
                $before = CountingPdoStatement::$count;
                $response = $this->handle(Request::create($url));
                $counts[] = CountingPdoStatement::$count - $before;
                self::assertSame(200, $response->getStatusCode(), $response->getContent());
                self::assertStringContainsString('Original title', $response->getContent());
            }
            foreach (['/', '/missing-defaults-page'] as $url) {
                $before = CountingPdoStatement::$count;
                $this->handle(Request::create($url));
                $counts[] = CountingPdoStatement::$count - $before;
            }
            // Before defaults these were 33, 0, 13, 6, 12. Rendering shares one registry read now.
            self::assertSame([32, 0, 13, 6, 12], $counts);
        } finally {
            $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        }
    }

    private function change(string $text): void
    {
        $response = $this->container()->get(BlockTypeController::class)->update(
            new UpdateBlockTypeData(label: 'Heading', schema: [
                new FieldDefinitionData('text', 'string', required: true, default: $text),
                new FieldDefinitionData('level', 'enum', required: true, enum: ['h2', 'h3'], default: 'h3'),
                new FieldDefinitionData('url', 'string'),
                new FieldDefinitionData('new_tab', 'boolean'),
            ]),
            Request::create('/x', 'PATCH'),
            'heading',
        );
        self::assertSame(200, $response->getStatusCode(), $response->getContent());
    }

    public static function emptyValues(): iterable
    {
        foreach ([[], ['text' => null], ['text' => ''], ['text' => []]] as $data) {
            yield [$data];
        }
    }

    #[DataProvider('emptyValues')]
    public function testItStandsInForNoValueOnThePageInTheApiAndAtPublish(array $data): void
    {
        $this->change('Default heading');
        $entry = $this->publishHeading($data);
        $row = $this->row('entry_versions', ['uuid' => $this->publishedVersionUuid($entry)]);
        $stored = json_decode($row['fields'], true)['body'][0]['data']['content'][0]['data'];
        self::assertArrayNotHasKey('text', $stored);
        self::assertArrayNotHasKey('level', $stored);
        $page = $this->handle(Request::create(self::PAGE));
        self::assertMatchesRegularExpression('/<h3[^>]*>\s*Default heading/', $page->getContent());
        $api = $this->handle(Request::create(self::API));
        $shown = json_decode($api->getContent(), true)['data']['fields']['body'][0]['data']['content'][0]['data'];
        self::assertSame('Default heading', $shown['text']);
        self::assertSame('h3', $shown['level']);
    }

    public function testOldIgnoredDefaultsCannotBreakPagesOrChangeTheFactory(): void
    {
        $this->publishHeading(['text' => 'Still here']);
        $schema = [
            ['name' => 'size', 'type' => 'enum', 'enum' => ['small', 'big'], 'default' => 'big'],
            ['name' => 'count', 'type' => 'number', 'required' => true, 'default' => 'oops'],
        ];
        $this->connection()->table('block_types')->where('slug', '=', 'tab')->update([
            'schema' => json_encode($schema),
        ]);
        $types = $this->container()->get(BlockTypeRepository::class);
        foreach ([self::PAGE, self::API] as $url) {
            $types->resetSchemaMemo();
            $answer = $this->handle(Request::create($url));
            self::assertSame(200, $answer->getStatusCode());
            self::assertStringContainsString('Still here', $answer->getContent());
        }
        $defaults = $this->container()->get(BlockDefaults::class);
        self::assertSame([], $defaults->fill('tab', []));
        self::assertSame('', $defaults->fingerprint(['tab']));
        $block = $this->container()->get(BlockFactory::class)->make('tab')['block'];
        self::assertSame(['size' => 'small'], $block['data']);
        $this->expectException(SchemaParseException::class);
        $types->create(['slug' => 'bad_default', 'label' => 'Example', 'schema' => $schema]);
    }

    public function testAnUnrelatedSchemaErrorNeverLeavesAPartialMemo(): void
    {
        $this->connection()->table('block_types')->where('slug', '=', 'tab')->update([
            'schema' => json_encode([['name' => 'oops', 'type' => 'unknown']]),
        ]);
        $types = $this->container()->get(BlockTypeRepository::class);
        $types->resetSchemaMemo();
        for ($i = 0; $i < 2; $i++) {
            try {
                $types->schemasBySlug();
                self::fail('Incomplete schema map returned');
            } catch (SchemaParseException $e) {
                self::assertStringContainsString('invalid type', $e->getMessage());
            }
        }
    }

    public function testDateDefaultIsStoredOnceInTheSameFormAsAnAuthoredDate(): void
    {
        $types = $this->container()->get(BlockTypeRepository::class);
        $field = ['name' => 'when', 'type' => 'datetime', 'required' => true, 'default' => 'tomorrow'];
        $uuid = $types->create(['slug' => 'dated', 'label' => 'Date', 'schema' => [$field]]);
        $entry = $this->draft([
            ['id' => 'date00000001', 'type' => 'dated', 'data' => []],
            ['id' => 'date00000002', 'type' => 'dated', 'data' => ['when' => 'tomorrow']],
        ]);
        (new RouteRepository($this->connection()))->assign($entry, $this->replaceType, 'en', 'defaults');
        $this->publisher()->publish($entry, 'en', self::USER);
        $answer = $this->handle(Request::create(self::API));
        $body = json_decode($answer->getContent(), true)['data']['fields']['body'];
        self::assertSame($body[1]['data']['when'], $body[0]['data']['when']);
        $raw = fn () => json_decode(
            $this->connection()->table('block_types')->where('uuid', '=', $uuid)->first()['schema'],
            true
        )[0]['default'];
        self::assertSame(FieldValidator::normalizeDatetime('tomorrow'), $raw());
        $field['default'] = '2026-02-01T05:00:00+02:00';
        $types->updateSchema($uuid, [$field], 'Date', null, null);
        self::assertSame('2026-02-01T03:00:00Z', $raw());
        $field['default'] = '2026-02-01T05:00:00-03:00';
        $types->applyMigratedSchema($uuid, [$field]);
        self::assertSame('2026-02-01T08:00:00Z', $raw());
    }

    private function tabDefault(string $label): void
    {
        $types = $this->container()->get(BlockTypeRepository::class);
        $tab = $types->findBySlug('tab');
        $schema = $tab['schema'];
        foreach ($schema as $i => $field) {
            if ($field['name'] === 'label') {
                $schema[$i]['required'] = true;
                $schema[$i]['default'] = $label;
            }
        }
        $types->updateSchema($tab['uuid'], $schema, $tab['label'], $tab['icon'], $tab['description'], $tab['category']);
    }

    private function publishFields(string $type, string $slug, array $fields): string
    {
        $entry = $this->repo()->createEntry($type, 'en', 1, self::USER);
        $this->repo()->saveDraft($entry, 'en', $fields, 1, 0, self::USER);
        (new RouteRepository($this->connection()))->assign($entry, $type, 'en', $slug);
        $this->publisher()->publish($entry, 'en', self::USER);
        return $entry;
    }

    private function publishArchive(): void
    {
        $this->change('Category heading');
        $this->tabDefault('Member tab');
        $types = $this->container()->get(ContentTypeRepository::class);
        $category = $types->create(['slug' => 'rcat', 'name' => 'Category', 'public_delivery' => true, 'schema' => [
            ['name' => 'slug', 'type' => 'string'], ['name' => 'intro', 'type' => 'blocks'],
        ]]);
        $post = $types->create(['slug' => 'rpost', 'name' => 'Post', 'public_delivery' => true, 'schema' => [
            ['name' => 'title', 'type' => 'string'], ['name' => 'body', 'type' => 'blocks'],
            [
                'name' => 'category', 'type' => 'reference', 'reference_type' => 'rcat',
                'reference_slug_field' => 'slug', 'multiple' => true, 'filterable' => true,
            ],
        ]]);
        $this->container()->get(BlockTypeRepository::class)->create([
            'slug' => 'related', 'label' => 'Related', 'schema' => [
                ['name' => 'post', 'type' => 'reference', 'reference_type' => 'rpost'],
            ],
        ]);
        $term = $this->publishFields($category, 'news', ['slug' => 'news', 'intro' => [
            ['id' => 'catblock0001', 'type' => 'heading', 'data' => []],
        ]]);
        $member = $this->publishFields($post, 'first', ['title' => 'First', 'category' => [$term], 'body' => [
            ['id' => 'tab000000001', 'type' => 'tab', 'data' => ['content' => []]],
        ]]);
        $this->publishFields($post, 'second', ['title' => 'Second', 'body' => [
            ['id' => 'related00001', 'type' => 'related', 'data' => ['post' => $member]],
        ]]);
    }

    public function testReferencesUseTheTargetSchemaAtBothDepthsAndTrackItsDefaults(): void
    {
        $this->publishArchive();
        $tags = [];
        foreach (['first', 'second'] as $slug) {
            $url = '/v1/content/rpost/' . $slug;
            $answer = $this->handle(Request::create($url));
            self::assertSame(200, $answer->getStatusCode(), $answer->getContent());
            $fields = json_decode($answer->getContent(), true)['data']['fields'];
            if ($slug === 'second') {
                $fields = $fields['body'][0]['data']['post']['fields'];
            }
            $category = $fields['category'][0];
            self::assertArrayNotHasKey('_schema', $category);
            self::assertSame('Category heading', $category['fields']['intro'][0]['data']['text'] ?? null);
            $tags[$url] = $answer->headers->get('ETag');
            self::assertNotNull($tags[$url]);
        }
        $this->change('Changed heading');
        foreach ($tags as $url => $tag) {
            $answer = $this->handle(Request::create($url, server: ['HTTP_IF_NONE_MATCH' => $tag]));
            self::assertSame(200, $answer->getStatusCode());
            self::assertNotSame($tag, $answer->headers->get('ETag'));
            self::assertStringContainsString('Changed heading', $answer->getContent());
        }
    }

    public function testArchiveEtagTracksBothTheTermAndItsMembers(): void
    {
        $this->publishArchive();
        $url = '/v1/content/rpost/archive/category/news?fields=title,body';
        $answer = $this->handle(Request::create($url));
        self::assertSame(200, $answer->getStatusCode(), $answer->getContent());
        self::assertStringContainsString('Category heading', $answer->getContent());
        self::assertStringContainsString('Member tab', $answer->getContent());
        foreach (['change' => 'New heading', 'tabDefault' => 'New tab'] as $method => $value) {
            $this->$method($value);
            $tag = $answer->headers->get('ETag');
            $answer = $this->handle(Request::create($url, server: ['HTTP_IF_NONE_MATCH' => $tag]));
            self::assertSame(200, $answer->getStatusCode());
            self::assertStringContainsString($value, $answer->getContent());
            self::assertNotSame($tag, $answer->headers->get('ETag'));
        }
    }

    public function testATemplateCanReadItsChildsDefaultInBothThePageAndFooter(): void
    {
        $this->tabDefault('Tab label');
        $tabs = ['id' => 'tabs00000001', 'type' => 'tabs', 'settings' => [], 'data' => ['items' => [
            ['id' => 'tab000000001', 'type' => 'tab', 'data' => ['content' => []], 'settings' => []],
        ]]];
        $this->region('footer', [$tabs]);
        $this->publishFields($this->replaceType, 'defaults', ['title' => 'Tabs', 'body' => [$tabs]]);
        $html = $this->handle(Request::create(self::PAGE))->getContent();
        preg_match_all('#<label[^>]*tabs__label[^>]*>(.*?)</label>#s', $html, $labels);
        self::assertSame(['Tab label', 'Tab label'], $labels[1]);
    }

    public function testChildDefaultsStopAtTheDepthLimitAndSkipUndeclaredSlots(): void
    {
        $this->change('Heading');
        $defaults = $this->container()->get(BlockDefaults::class);
        $heading = ['type' => 'heading', 'data' => []];
        $data = ['content' => [$heading], 'other' => [$heading]];
        $filled = $defaults->fill('container', $data);
        self::assertSame('Heading', $filled['content'][0]['data']['text'] ?? null);
        self::assertSame([$heading], $filled['other']);
        for ($i = 1; $i < \Thallo\Core\Content\Blocks\BlockDepth::MAX; $i++) {
            $data = ['content' => [['type' => 'container', 'data' => $data]]];
        }
        self::assertSame($data, $defaults->fill('container', $data));
    }

    public function testANewBlockLeavesAChoiceWithADefaultEmpty(): void
    {
        $this->change('Hello');
        $block = $this->container()->get(BlockFactory::class)->make('heading')['block'];
        self::assertArrayNotHasKey('level', $block['data']);
    }

    public function testANewBlockStillTakesTheFirstOptionWithoutOne(): void
    {
        $this->container()->get(BlockTypeRepository::class)->create([
            'slug' => 'example', 'label' => 'Example',
            'schema' => [['name' => 'size', 'type' => 'enum', 'enum' => ['large', 'small']]],
        ]);
        $block = $this->container()->get(BlockFactory::class)->make('example')['block'];
        self::assertSame('large', $block['data']['size']);
    }

    public function testADefaultSetInTheAdminIsStoredAndReadBack(): void
    {
        $headers = $this->signIn('defaults-editor', ['content.manage', 'content.view'])['headers'];
        $path = '/v1/admin/block-types';
        $payload = ['slug' => 'sample', 'label' => 'Sample', 'schema' => [
            ['name' => 'flag', 'type' => 'boolean', 'required' => true, 'default' => false],
            ['name' => 'text', 'type' => 'string'],
        ]];
        $create = $this->handle(Request::create(
            $path,
            'POST',
            server: $headers + ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($payload)
        ));
        self::assertSame(201, $create->getStatusCode(), $create->getContent());
        $show = $this->handle(Request::create($path . '/sample', server: $headers));
        $fields = json_decode($show->getContent(), true)['data']['block_type']['schema'];
        self::assertArrayHasKey('default', $fields[0]);
        self::assertFalse($fields[0]['default']);
        self::assertArrayNotHasKey('default', $fields[1]);
    }

    public function testAChangedDefaultReachesACachedPageAndAnOldEtag(): void
    {
        $this->change('Original value');
        $entry = $this->publishHeading([]);
        $version = $this->publishedVersionUuid($entry);
        $requests = [self::PAGE, self::API, '/v1/content/pfrep'];
        foreach ($requests as $url) {
            $first = $this->handle(Request::create($url));
            self::assertStringContainsString('Original value', $first->getContent());
            $tags[$url] = $first->headers->get('ETag');
        }
        $this->change('Changed value');
        foreach ($requests as $url) {
            $response = $this->handle(Request::create($url, server: ['HTTP_IF_NONE_MATCH' => $tags[$url]]));
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString('Changed value', $response->getContent());
        }
        self::assertSame($version, $this->publishedVersionUuid($entry));
    }

    public function testAResponseThatOmitsTheBlockKeepsItsEtag(): void
    {
        $this->change('First title');
        $this->publishHeading([]);
        $url = self::API . '?fields=title';
        $first = $this->handle(Request::create($url));
        self::assertSame(200, $first->getStatusCode());
        self::assertStringNotContainsString('First title', $first->getContent());
        $this->change('New title');
        $next = $this->handle(Request::create($url, server: ['HTTP_IF_NONE_MATCH' => $first->headers->get('ETag')]));
        self::assertSame(304, $next->getStatusCode());
    }

    public function testAShopPageShowsAChangedDefault(): void
    {
        $this->change('First shop heading');
        $this->container()->get(LayoutWriteLock::class)->within(
            'shop_index',
            '@site',
            fn () => $this->container()->get(LayoutRepository::class)
                ->saveExpected('shop_index', '@site', [
                    ['id' => 'shophead0001', 'type' => 'heading', 'data' => [], 'settings' => []],
                    ['id' => 'shoploop0001', 'type' => 'product_loop', 'data' => ['card' => []], 'settings' => []],
                ], [], 0, self::USER)
        );
        $first = $this->handle(Request::create('/shop'));
        self::assertSame(200, $first->getStatusCode(), $first->getContent());
        self::assertStringContainsString('First shop heading', $first->getContent());
        $this->change('Second shop heading');
        $next = $this->handle(Request::create('/shop', server: ['HTTP_IF_NONE_MATCH' => $first->headers->get('ETag')]));
        self::assertSame(200, $next->getStatusCode());
        self::assertStringContainsString('Second shop heading', $next->getContent());
    }

    public function testFalseAndZeroAreValues(): void
    {
        $this->container()->get(BlockTypeRepository::class)->create([
            'slug' => 'test_values', 'label' => 'Example',
            'schema' => [
                ['name' => 'flag', 'type' => 'boolean', 'required' => true, 'default' => true],
                ['name' => 'amount', 'type' => 'number', 'required' => true, 'default' => 2],
            ],
        ]);
        $defaults = $this->container()->get(BlockDefaults::class);
        $data = ['flag' => false, 'amount' => 0];
        self::assertSame($data, $defaults->fill('test_values', $data));
        self::assertSame(['flag' => true, 'amount' => 2], $defaults->fill('test_values', []));
    }

    public function testAWorkerNeverReusesAnotherWorkspacesDefinitions(): void
    {
        $current = 'workspaceone';
        $tenants = $this->createStub(\Glueful\Extensions\Contracts\Tenancy\CurrentTenantResolver::class);
        $tenants->method('tenantUuid')->willReturnCallback(static function () use (&$current) {
            return $current;
        });
        $blocks = new BlockTypeRepository($this->connection(), null, $tenants, $this->appContext());
        $this->change('First');
        self::assertSame('First', $blocks->schemasBySlug()['heading']->field('text')->default);
        // Model the different rows visible to a second workspace with a separate writer.
        $this->change('Second');
        $current = 'workspacetwo';
        self::assertSame('Second', $blocks->schemasBySlug()['heading']->field('text')->default);
        self::assertSame('Second', $blocks->rowsBySlug()['heading']['schema'][0]['default']);
    }

    public function testAFailedMarkWriteCannotLeaveTheOldMarkInUse(): void
    {
        $this->change('First');
        $cache = $this->createMock(CacheStore::class);
        $cache->expects(self::once())->method('set')->willReturn(false);
        $cache->expects(self::once())->method('delete')->with('thallo:block-defaults')->willReturn(true);
        $resolver = new \Thallo\Core\Content\Blocks\BlockDefaultResolver(
            $this->container()->get(BlockTypeRepository::class),
            $this->appContext(),
            $this->container()->get(\Thallo\Tenancy\Cache\TenantCacheSegment::class),
            $cache,
        );
        $resolver->changed();
    }

    public static function caches(): iterable
    {
        yield [ShopPageCache::class];
        yield [RenderPageCache::class];
    }

    #[DataProvider('caches')]
    public function testADrawingThatEndsAfterTheChangeIsNotServedAgain(string $cache): void
    {
        $this->change('Before');
        $middleware = $this->container()->get($cache);
        $get = static fn () => Request::create('/defaults-cache');
        $html = static fn ($text) => new Response($text, 200, ['Content-Type' => 'text/html']);
        $middleware->handle($get(), function () use ($html) {
            $this->change('After');
            return $html('Before');
        });
        $next = $middleware->handle($get(), fn () => $html('After'));
        self::assertSame('After', $next->getContent());
        self::assertSame('After', $middleware->handle($get(), fn () => $html('miss'))->getContent());
    }
}
