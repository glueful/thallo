<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeExport;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Storage\StorageManager;
use Glueful\Uploader\Contracts\BlobAccessContext;
use Glueful\Uploader\Contracts\BlobAccessPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\Style\BlockStyleRegistry;
use Thallo\Contracts\Style\CascadeResolver;
use Thallo\Contracts\Style\StyleClassProvider;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\StarterBlockTypeSeeder;
use Thallo\Core\Content\Export\PagePortability;
use Thallo\Core\Content\Export\PortablePage;
use Thallo\Core\Content\Export\WorkspaceIds;
use Thallo\Core\Content\Starter\Kinds\BlockTypeKind;
use Thallo\Core\Content\Style\Classes\StyleClassRepository;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Themes\Check\ThemePartsCheck;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\Parts\ThemePartsReaderFromFiles;

/**
 * What each thing a page or block type depends on becomes in a theme's zip (theme blocks spec, Part 2, the
 * dependency table), at the top of a page and three levels deep, and the last look for an id of the workspace.
 */
final class PagePortabilityTest extends AppTestCase
{
    /** A GIF of one pixel. */
    private const GIF = "GIF89a\x01\0\x01\0\x80\0\0\0\0\0\xff\xff\xff!\xf9\x04\x01\0\0\0\0,\0\0\0\0"
        . "\x01\0\x01\0\0\x02\x02D\x01\0;";

    /** A picture of one pixel. */
    private const PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89\0\0\0\r"
        . "IDATx\x9cc\xf8\x0f\x00\x00\x01\x01\x00\x05\x18\xd8N\x00\x00\x00\x00IEND\xaeB`\x82";

    private string $picture = 'pic000000001';
    private string $video = 'vid000000001';
    private string $entry = '';
    private string $class = '';
    private string $other = '';

    protected function setUp(): void
    {
        parent::setUp();
        // Thallo's and the extensions' block types, as every site has them.
        $this->container()->get(StarterBlockTypeSeeder::class)->seedMissing();
        $types = $this->container()->get(BlockTypeRepository::class);
        $types->create(['slug' => 'promo', 'label' => 'Promo', 'schema' => [
            ['name' => 'title', 'type' => 'string'],
            ['name' => 'url', 'type' => 'string'],
            ['name' => 'picture', 'type' => 'asset'],
            ['name' => 'body', 'type' => 'text', 'format' => 'rich'],
            ['name' => 'page', 'type' => 'reference', 'reference_type' => 'page'],
            ['name' => 'extra', 'type' => 'json'],
            ['name' => 'tint', 'type' => 'token', 'domain' => 'color'],
            ['name' => 'product', 'type' => 'string'],
            ['name' => 'product_id', 'type' => 'number'],
            ['name' => 'picked', 'type' => 'string', 'options_source' => 'thallo-commerce.products'],
            ['name' => 'cta', 'type' => 'string'],
            // Known by where its options come from, not by its name.
            ['name' => 'shelves', 'type' => 'string', 'options_source' => 'thallo-commerce.categories'],
            ['name' => 'labels', 'type' => 'string', 'multiple' => true, 'options_source' => 'thallo-commerce.tags'],
            ['name' => 'classes', 'type' => 'text'],
            ['name' => 'blurb', 'type' => 'text', 'format' => 'plain'],
            ['name' => 'chart', 'type' => 'json'],
            ['name' => 'inner', 'type' => 'blocks'],
        ]]);
        $now = date('Y-m-d H:i:s');
        // The media library's notes are not among the tables every test starts without.
        $planted = 'Pl4nted' . substr(md5('media'), 0, 5);
        $this->connection()->table('media_meta')->whereIn('blob_uuid', [$this->picture, $planted])
            ->delete();
        $blobs = [
            [$this->picture, 'shop.png', 'image/png'], [$this->video, 'walk.mp4', 'video/mp4'],
            ['svg000000001', 'logo.svg', 'image/svg+xml'], ['gif000000001', 'odd.png', 'image/png'],
            ['prv000000001', 'secret.png', 'image/png', 'private'],
            ['dsk000000001', 'kept.png', 'image/png', 'public', 'vault'],
        ];
        foreach ($blobs as $blob) {
            $this->connection()->table('blobs')->insert([
                'uuid' => $blob[0], 'name' => $blob[1], 'mime_type' => $blob[2], 'size' => 70,
                'url' => "/uploads/{$blob[1]}", 'storage_type' => $blob[4] ?? 'uploads',
                'visibility' => $blob[3] ?? 'public', 'status' => 'active', 'created_by' => 'user00000001',
                'created_at' => $now,
            ]);
        }
        $this->connection()->table('media_meta')->insert([
            'blob_uuid' => $this->picture, 'alt_text' => 'The shop', 'created_at' => $now,
        ]);
        $this->entry = $this->entryId();
        $classes = $this->container()->get(StyleClassRepository::class);
        $this->class = (string) $classes->create(['name' => 'Roomy', 'style' => [
            'spacing' => ['padding' => ['top' => [
                'base' => self::token('spacing.lg'), 'md' => self::token('spacing.xl'),
            ]]],
            'colors' => ['text' => self::token('color.accent')],
        ]])['id'];
        $this->other = (string) $classes->create(['name' => 'Snug', 'style' => [
            'spacing' => ['padding' => ['top' => ['md' => self::token('spacing.sm')]]],
            'typography' => ['family' => ['type' => 'font', 'value' => 'serif']],
        ]])['id'];
        $this->container()->get(StyleClassProvider::class)->refresh();
    }

    protected function tearDown(): void
    {
        // Commerce's tables are not among those every test starts without, and a product is only ever put aside.
        foreach (['commerce_products', 'commerce_categories'] as $table) {
            $this->connection()->getPDO()->prepare("DELETE FROM {$table} WHERE uuid LIKE 'Pl4nted%'")->execute();
        }
        parent::tearDown();
    }

    /** @return iterable<string,array{string,int}> */
    public static function dependencies(): iterable
    {
        $rows = [
            'a custom block', "Thallo's block", "an extension's block", 'an image', 'a video',
            'an image inside rich text', 'a link to the homepage', 'an anchor', 'another website',
            'a link to another page', 'a link to another page by its address', 'a link to another page in rich text',
            'an entry', 'a menu', 'a product', 'a category', 'free JSON with an id', 'a style class',
            'a theme colour and font', 'a brand colour', 'an uploaded font', 'a product by its number',
            'a field of its own called product',
            "a form's address", 'an address of this site in any field', "this site's homepage by its address",
            'a link that cannot be read', 'a brand colour in a field', 'a block type this site lost', 'an HTML block',
            'a picture of another kind', 'a picture named for another kind', "a shop's tags",
            'a video of a block type this site lost',
        ];
        foreach ($rows as $row) {
            yield "{$row}, at the top" => [$row, 0];
            yield "{$row}, three levels deep" => [$row, 3];
        }
    }

    #[DataProvider('dependencies')]
    public function testWhatEachBecomes(string $row, int $depth): void
    {
        [$block, $expect] = $this->case($row);
        $blocks = [$block];
        for ($i = 0; $i < $depth; $i++) {
            $blocks = [['id' => "wrap{$i}000000", 'type' => 'container', 'data' => ['content' => $blocks],
                'settings' => []]];
        }
        $page = $this->portability()->page($blocks, ['shop.test']);
        $at = [0];
        $out = $page->blocks[0];
        for ($i = 0; $i < $depth; $i++) {
            self::assertSame('container', $out['type']);
            $out = $out['data']['content'][0];
            array_push($at, 'data', 'content', 0);
        }
        self::assertArrayNotHasKey('id', $out, 'A page file has no ids.');
        $expect($page, $out, $at);
        // Where the author fills something in, the page file points there.
        foreach ($page->placeholders as $placeholder) {
            $here = $page->blocks;
            foreach ($placeholder['at'] as $key) {
                self::assertIsArray($here);
                self::assertArrayHasKey($key, $here);
                $here = $here[$key];
            }
        }
    }

    /** @return array{array<string,mixed>, \Closure(PortablePage, array<string,mixed>, list<int|string>): void} */
    private function case(string $row): array
    {
        $kept = static function (array $data): \Closure {
            return static function (PortablePage $page, array $out) use ($data): void {
                self::assertSame($data, $out['data']);
                self::assertSame([[], [], []], [$page->placeholders, $page->images, $page->needs]);
            };
        };
        $placeholder = static fn (PortablePage $page, array $at, string $kind): null => self::assertContains(
            [$at, $kind],
            array_map(static fn (array $p): array => [$p['at'], $p['kind']], $page->placeholders),
        );
        return match ($row) {
            'a custom block' => [self::block('promo', ['title' => 'Hi']),
                static function (PortablePage $page, array $out): void {
                    self::assertSame(['promo', ['title' => 'Hi']], [$out['type'], $out['data']]);
                    self::assertSame(['promo'], $page->custom);
                    self::assertContains('block', array_column($page->notes, 'kind'));
                }],
            "Thallo's block" => [self::block('heading', ['text' => 'Hi', 'level' => 'h2']),
                static function (PortablePage $page, array $out): void {
                    self::assertSame(['heading', ['text' => 'Hi', 'level' => 'h2'], []],
                        [$out['type'], $out['data'], $out['settings']]);
                    self::assertSame([[], [], [], [], []],
                        [$page->notes, $page->placeholders, $page->images, $page->needs, $page->custom]);
                }],
            "an extension's block" => $this->extensionCase(),
            'an image' => [self::block('image', ['image' => $this->picture]),
                function (PortablePage $page, array $out): void {
                    $path = 'img/' . substr(hash('sha256', self::PNG), 0, 16) . '.png';
                    self::assertSame(['theme_asset' => $path, 'alt' => 'The shop'], $out['data']['image']);
                    self::assertSame([$path], array_keys($page->images));
                    $image = $page->images[$path];
                    self::assertSame([$this->picture, strlen(self::PNG), hash('sha256', self::PNG), self::PNG],
                        [$image['uuid'], $image['size'], $image['sha256'], ($image['bytes'])()]);
                    self::assertSame([], $page->placeholders);
                    self::assertContains('image', array_column($page->notes, 'kind'));
                }],
            'a video' => [self::block('video', ['video' => $this->video]),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertNull($out['data']['video']);
                    self::assertSame([], $page->images);
                    $placeholder($page, [...$at, 'data', 'video'], 'file');
                }],
            'an image inside rich text' => [self::block('rich_text', ['body' => '<p>Hi<img src="/x.png" alt=""></p>']),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertSame('<p>Hi</p>', $out['data']['body']);
                    $placeholder($page, [...$at, 'data', 'body'], 'image');
                }],
            'a link to the homepage' => [self::block('button', ['label' => 'Home', 'url' => '/']),
                $kept(['label' => 'Home', 'url' => '/'])],
            'an anchor' => [self::block('button', ['label' => 'Down', 'url' => '#prices']),
                $kept(['label' => 'Down', 'url' => '#prices'])],
            'another website' => [self::block('button', ['label' => 'Them', 'url' => 'https://example.org/about']),
                $kept(['label' => 'Them', 'url' => 'https://example.org/about'])],
            'a link to another page' => [self::block('button', ['label' => 'About us', 'url' => '/about']),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertSame('#', $out['data']['url']);
                    $placeholder($page, [...$at, 'data', 'url'], 'link');
                    self::assertSame('Link: About us', $page->placeholders[0]['label']);
                }],
            'a link to another page by its address' => [
                self::block('button', ['label' => 'Shop', 'url' => 'https://SHOP.test/shop?x=1']),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertSame('#', $out['data']['url']);
                    $placeholder($page, [...$at, 'data', 'url'], 'link');
                }],
            'a link to another page in rich text' => [
                self::block('rich_text', ['body' => '<p>See <a class="x" href="/about">About <b>us</b></a> or '
                    . '<a href="https://example.org/">them</a></p>']),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertSame('<p>See <a class="x" href="#">About <b>us</b></a> or '
                        . '<a href="https://example.org/">them</a></p>', $out['data']['body']);
                    $placeholder($page, [...$at, 'data', 'body'], 'link');
                    self::assertSame('Link: About us', $page->placeholders[0]['label']);
                }],
            'an entry' => [self::block('promo', ['page' => $this->entry]),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertNull($out['data']['page']);
                    $placeholder($page, [...$at, 'data', 'page'], 'reference');
                }],
            'a menu' => [self::block('navigation', ['menu' => 'main', 'size' => 'md']),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertSame(['menu' => '', 'size' => 'md'], $out['data']);
                    $placeholder($page, [...$at, 'data', 'menu'], 'reference');
                }],
            // Picked from the site's products: emptied.
            'a product' => [self::block('promo', ['picked' => 'red-shoes']),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertSame('', $out['data']['picked']);
                    $placeholder($page, [...$at, 'data', 'picked'], 'product');
                }],
            // A field of the site's own block called `product` is text, as its definition says.
            'a field of its own called product' => [
                self::block('promo', ['product' => 'red-shoes', 'product_id' => 42]),
                $kept(['product' => 'red-shoes', 'product_id' => 42]),
            ],
            'a category' => [self::block('promo', ['shelves' => 'shoes,hats']),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertSame('', $out['data']['shelves']);
                    $placeholder($page, [...$at, 'data', 'shelves'], 'category');
                }],
            'free JSON with an id' => [self::block('promo', ['extra' => ['see' => ['what' => $this->entry]]]),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertSame([], $out['data']['extra']);
                    $placeholder($page, [...$at, 'data', 'extra'], 'reference');
                }],
            'a style class' => [self::block('heading', ['text' => 'Hi'], [
                'classes' => [$this->class, $this->other],
                'style' => ['spacing' => ['padding' => ['top' => ['base' => self::token('spacing.sm')]]]],
            ]), function (PortablePage $page, array $out): void {
                self::assertArrayNotHasKey('classes', $out['settings']);
                $this->assertLooksTheSame([$this->class, $this->other], [
                    'spacing' => ['padding' => ['top' => ['base' => self::token('spacing.sm')]]],
                ], $out['settings']['style']);
                self::assertContains('style class', array_column($page->notes, 'kind'));
            }],
            'a theme colour and font' => [self::block('heading', ['text' => 'Hi'], ['style' => [
                'colors' => ['text' => self::token('color.accent')],
                'typography' => ['family' => ['type' => 'font', 'value' => 'serif']],
            ]]), static function (PortablePage $page, array $out): void {
                self::assertSame([
                    'colors' => ['text' => self::token('color.accent')],
                    'typography' => ['family' => ['type' => 'font', 'value' => 'serif']],
                ], $out['settings']['style']);
                self::assertSame([[], []], [$page->notes, $page->placeholders]);
            }],
            'a brand colour' => [self::block('heading', ['text' => 'Hi'], ['style' => [
                'colors' => ['text' => self::token('color.brand-2'), 'surface' => self::token('color.accent')],
            ]]), static function (PortablePage $page, array $out): void {
                self::assertSame(['colors' => ['surface' => self::token('color.accent')]], $out['settings']['style']);
                self::assertContains('brand colour', array_column($page->notes, 'kind'));
                self::assertSame([], $page->placeholders);
            }],
            // A field the block does not define is known by its name.
            'a product by its number' => [self::block('promo', ['product_uuid' => 42]),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertNull($out['data']['product_uuid']);
                    $placeholder($page, [...$at, 'data', 'product_uuid'], 'product');
                }],
            "a form's address" => [self::block('form', ['recipient' => 'owner@private.example', 'heading' => 'Hi']),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertSame(['recipient' => '', 'heading' => 'Hi'], $out['data']);
                    $placeholder($page, [...$at, 'data', 'recipient'], 'reference');
                    self::assertStringNotContainsString('private.example', (string) json_encode($page));
                }],
            'an address of this site in any field' => [self::block('promo', [
                'title' => 'Pay', 'cta' => 'https://shop.test/checkout?x=1',
            ]), static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                self::assertSame('#', $out['data']['cta']);
                $placeholder($page, [...$at, 'data', 'cta'], 'link');
                self::assertSame('Link: Pay', $page->placeholders[0]['label']);
            }],
            "this site's homepage by its address" => [self::block('button', [
                'label' => 'Home', 'url' => 'https://shop.test/',
            ]), static function (PortablePage $page, array $out): void {
                self::assertSame('/', $out['data']['url'], 'The homepage of the site that gets the theme.');
                self::assertSame([], $page->placeholders);
            }],
            'a link that cannot be read' => [self::block('button', ['label' => 'Odd', 'url' => '/about:8']),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertSame('#', $out['data']['url'], 'What cannot be read may be a page of this site.');
                    $placeholder($page, [...$at, 'data', 'url'], 'link');
                }],
            'a brand colour in a field' => [self::block('promo', [
                'tint' => self::token('color.brand-3'), 'title' => 'T',
            ]), static function (PortablePage $page, array $out): void {
                self::assertSame(['tint' => null, 'title' => 'T'], $out['data']);
                self::assertContains('brand colour', array_column($page->notes, 'kind'));
            }],
            'a block type this site lost' => [self::block('gonetype', ['title' => 'T']),
                static function (PortablePage $page, array $out): void {
                    self::assertSame('gonetype', $out['type']);
                    self::assertSame([], $page->custom);
                    self::assertContains('unknown block', array_column($page->notes, 'kind'));
                }],
            'an HTML block' => [self::block('html', ['code' => '<div id="x">Hi</div>']),
                static function (PortablePage $page, array $out): void {
                    self::assertSame(['code' => '<div id="x">Hi</div>'], $out['data']);
                    self::assertSame(['as written'], array_column($page->notes, 'kind'));
                }],
            'a picture of another kind' => [self::block('image', ['image' => 'svg000000001']),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertNull($out['data']['image'], 'A theme may hold no SVG.');
                    self::assertSame([], $page->images);
                    $placeholder($page, [...$at, 'data', 'image'], 'image');
                }],
            'a picture named for another kind' => [self::block('image', ['image' => 'gif000000001']),
                static function (PortablePage $page, array $out): void {
                    $path = 'img/' . substr(hash('sha256', self::GIF), 0, 16) . '.gif';
                    self::assertSame(['theme_asset' => $path, 'alt' => ''], $out['data']['image']);
                    self::assertSame([$path], array_keys($page->images));
                }],
            "a shop's tags" => [self::block('promo', ['labels' => ['summer-sale'], 'title' => 'T']),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertSame(['labels' => [], 'title' => 'T'], $out['data']);
                    $placeholder($page, [...$at, 'data', 'labels'], 'reference');
                }],
            'a video of a block type this site lost' => [self::block('gonetype', ['video' => $this->video]),
                static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                    self::assertNull($out['data']['video']);
                    $placeholder($page, [...$at, 'data', 'video'], 'file');
                }],
            'an uploaded font' => [self::block('heading', ['text' => 'Hi'], ['style' => [
                'typography' => ['family' => ['type' => 'font', 'value' => 'Upl0adedFnt1']],
            ]]), static function (PortablePage $page, array $out, array $at) use ($placeholder): void {
                self::assertSame(
                    ['typography' => ['family' => ['type' => 'font', 'value' => 'theme']]],
                    $out['settings']['style']
                );
                $placeholder($page, [...$at, 'settings', 'style', 'typography', 'family'], 'font');
            }],
        };
    }

    /** @return array{array<string,mixed>, \Closure} */
    private function extensionCase(): array
    {
        $starters = $this->container()->get(BlockTypeKind::class);
        foreach ($starters->gatedCapabilities() as $capability) {
            foreach ($starters->contributionsFor($capability) as $definition) {
                return [self::block($definition->definitionKey, []),
                    static function (PortablePage $page, array $out) use ($capability, $definition): void {
                        self::assertSame($definition->definitionKey, $out['type']);
                        self::assertSame([$capability], $page->needs);
                        self::assertSame([], $page->custom);
                    }];
            }
        }
        self::markTestSkipped('No extension brings a block here.');
    }

    /** A field the site defined holds what its definition says, whatever its name: as the other site reads it. */
    public function testAFieldTheSiteDefinedIsNotEmptiedForItsName(): void
    {
        $block = $this->portability()->block([
            'slug' => 'promo', 'label' => 'Promo', 'icon' => null, 'category' => null, 'description' => '',
            'schema' => [
                ['name' => 'category', 'type' => 'string'],
                ['name' => 'tags', 'type' => 'json'],
                ['name' => 'menu', 'type' => 'string'],
                ['name' => 'shelf', 'type' => 'string', 'options_source' => 'thallo-commerce.categories'],
            ],
            'style_capabilities' => [], 'style_targets' => null, 'flags' => [],
            'starter_content' => ['category' => 'Shoes', 'tags' => ['summer'], 'menu' => 'Main', 'shelf' => 'boots'],
        ], ['shop.test']);
        self::assertSame(
            ['category' => 'Shoes', 'tags' => ['summer'], 'menu' => 'Main', 'shelf' => ''],
            $block->definition['starter_content'],
        );
        self::assertSame(['starter_content.data.shelf'], array_column(array_filter(
            $block->notes,
            static fn (array $note): bool => in_array($note['kind'], ['category', 'product', 'reference'], true),
        ), 'place'));
        $this->checked(['blocks/promo.json' => (string) json_encode($block->definition)]);
    }

    /** A block that a field of blocks lets editors choose goes with the block, as one its starter content uses. */
    public function testABlockAFieldAllowsGoesWithIt(): void
    {
        $block = $this->portability()->block([
            'slug' => 'shelf', 'label' => 'Shelf', 'icon' => null, 'category' => null, 'description' => '',
            'schema' => [['name' => 'inner', 'type' => 'blocks', 'block_types' => ['promo', 'heading']]],
            'style_capabilities' => [], 'style_targets' => null, 'flags' => [], 'starter_content' => [],
        ], ['shop.test']);
        self::assertSame(['promo'], $block->custom, 'Thallo\'s heading is every site\'s; the site\'s promo goes.');
        self::assertContains('fields.0.block_types', array_column($block->notes, 'place'));
    }

    /** A video, a sound or a style's picture of this site in rich text loses its address; another site's not. */
    public function testOtherFilesOfThisSiteInRichTextLoseTheirAddress(): void
    {
        $body = '<video src="/uploads/a.mp4" poster="https://shop.test/uploads/a.jpg"><source src="/uploads/a.webm">'
            . '<track src="https://example.org/a.vtt"></video>'
            . '<p style="background: url(\'/uploads/b.png\')">Hi</p>'
            . '<iframe src="https://example.org/embed/1"></iframe>';
        $page = $this->portability()->page([self::block('promo', ['body' => $body])], ['shop.test']);
        self::assertSame(
            '<video><source><track src="https://example.org/a.vtt"></video>'
                . '<p style="background: none">Hi</p><iframe src="https://example.org/embed/1"></iframe>',
            $page->blocks[0]['data']['body'],
        );
        self::assertContains('4 videos, sounds or files of this site in the text.', array_column($page->notes, 'what'));
    }

    public function testThisSitesAddressInPlainTextIsMadeALinkOrSaid(): void
    {
        $page = $this->portability()->page([
            self::block('promo', ['blurb' => 'https://shop.test/sale']),
            self::block('promo', ['blurb' => 'See https://shop.test/sale or /uploads/list.pdf today']),
            self::block('promo', ['blurb' => 'See https://example.org/sale today']),
        ], ['shop.test']);
        // The whole of it an address of this site: a link, with a placeholder as for a string.
        self::assertSame('#', $page->blocks[0]['data']['blurb']);
        self::assertContains([0, 'data', 'blurb'], array_column($page->placeholders, 'at'));
        // Words around it go as written, and are said; another website's address is nothing to say.
        self::assertSame('See https://shop.test/sale or /uploads/list.pdf today', $page->blocks[1]['data']['blurb']);
        self::assertSame('See https://example.org/sale today', $page->blocks[2]['data']['blurb']);
        $written = array_filter($page->notes, static fn (array $n): bool => $n['kind'] === 'as written');
        $said = array_column($written, 'place');
        self::assertSame(['1.data.blurb'], array_values($said));
    }

    /** What the export empties and keeps is what the other site's check refuses and takes, word for word. */
    public function testTheExportsListsAreTheChecks(): void
    {
        $ours = new \ReflectionClass(PagePortability::class);
        $file = new \ReflectionClass(\Thallo\Render\Themes\Parts\BlockFile::class);
        $shapes = \Thallo\Render\Themes\Parts\IdShapes::class;
        self::assertSame($file->getConstant('FIELD_KEYS'), $ours->getConstant('FIELD_KEYS'));
        self::assertEqualsCanonicalizing($shapes::CHOICES, array_keys($ours->getConstant('CHOICES')));
        self::assertSame($shapes::MEDIA, $ours->getConstant('MEDIA'));
        self::assertSame($shapes::OPTIONS, $ours->getConstant('OPTIONS'));
    }

    public function testABlockTypeKeepsNothingOfThisSite(): void
    {
        // Three levels of blocks in its starter content, each holding something of this site.
        $deep = self::block('promo', ['page' => $this->entry, 'url' => '/about']);
        for ($i = 0; $i < 2; $i++) {
            $deep = self::block('promo', ['inner' => [$deep]]);
        }
        $block = $this->container()->get(PagePortability::class)->block([
            'slug' => 'promo', 'label' => 'Promo', 'icon' => 'i-lucide-star', 'category' => null,
            'description' => '',
            'schema' => [
                ['name' => 'page', 'type' => 'reference', 'reference_type' => 'page'],
                ['name' => 'size', 'type' => 'enum', 'enum' => ['s', 'm'], 'default' => 's',
                    'settings' => ['hint' => ['deep' => ['of' => $this->entry]]]],
                ['name' => 'shelf', 'type' => 'string', 'required' => true, 'default' => 'shoes',
                    'options_source' => 'thallo-commerce.categories'],
                ['name' => 'picture', 'type' => 'asset'],
                ['name' => 'url', 'type' => 'string'],
                ['name' => 'inner', 'type' => 'blocks'],
            ],
            'style_capabilities' => ['spacing'], 'style_targets' => null,
            'flags' => ['layout_only' => true, 'renders_children_inline' => false],
            'starter_content' => [
                'page' => $this->entry, 'picture' => $this->picture, 'url' => '/about', 'size' => 'm',
                'inner' => [$deep],
            ],
        ], ['shop.test']);
        $emptied = ['type' => 'promo', 'data' => ['page' => null, 'url' => ''], 'settings' => []];
        for ($i = 0; $i < 2; $i++) {
            $emptied = ['type' => 'promo', 'data' => ['inner' => [$emptied]], 'settings' => []];
        }
        self::assertSame([
            'format' => 1, 'label' => 'Promo', 'icon' => 'i-lucide-star',
            'fields' => [
                ['name' => 'page', 'type' => 'reference', 'reference_type' => 'page'],
                ['name' => 'size', 'type' => 'enum', 'enum' => ['s', 'm'], 'default' => 's',
                    'settings' => ['hint' => ['deep' => ['of' => '']]]],
                ['name' => 'shelf', 'type' => 'string', 'required' => true,
                    'options_source' => 'thallo-commerce.categories'],
                ['name' => 'picture', 'type' => 'asset'],
                ['name' => 'url', 'type' => 'string'],
                ['name' => 'inner', 'type' => 'blocks'],
            ],
            'style_capabilities' => ['spacing'],
            'flags' => ['renders_children_inline' => false],
            'starter_content' => [
                'page' => null, 'picture' => null, 'url' => '', 'size' => 'm', 'inner' => [$emptied],
            ],
        ], $block->definition);
        $kinds = array_count_values(array_column($block->notes, 'kind'));
        self::assertSame(2, $kinds['needs'] ?? 0, 'The content type and the list of options keep their names.');
        self::assertArrayHasKey('flag', $kinds);
        self::assertArrayHasKey('image', $kinds);
        self::assertSame(['promo'], $block->custom, 'Its starter content uses it: it goes in the zip.');
        self::assertSame([], $this->ids()->in((string) json_encode($block->definition)));
    }

    /** @return iterable<string,array{string}> */
    public static function notOurs(): iterable
    {
        yield 'a private file' => ['prv000000001'];
        yield 'a file on another disk' => ['dsk000000001'];
        yield "another workspace's picture" => ['refused'];
        yield 'a file that is not there' => ['nothere00001'];
    }

    #[DataProvider('notOurs')]
    public function testAPictureTheWorkspaceMayNotHaveIsNotThere(string $uuid): void
    {
        $refused = $uuid === 'refused';
        $uuid = $refused ? $this->picture : $uuid;
        $page = $this->portability(refuse: $refused ? $uuid : null)->page(
            [self::block('image', ['image' => $uuid])],
            [],
        );
        self::assertNull($page->blocks[0]['data']['image']);
        self::assertSame([], $page->images);
        self::assertSame([[[0, 'data', 'image'], 'image']], array_map(
            static fn (array $p): array => [$p['at'], $p['kind']],
            $page->placeholders,
        ));
        $said = (string) json_encode($page->notes);
        foreach (['secret', 'kept', 'shop', 'The shop'] as $name) {
            self::assertStringNotContainsString($name, $said, 'Nothing of it is named.');
        }
    }

    public function testAPictureCanBeLeftOut(): void
    {
        $page = $this->portability()->page([
            self::block('image', ['image' => $this->picture]),
            self::block('image', ['image' => 'gif000000001']),
        ], [], [$this->picture]);
        self::assertNull($page->blocks[0]['data']['image']);
        self::assertSame([[0, 'data', 'image']], array_column($page->placeholders, 'at'));
        self::assertSame(['gif000000001'], array_column($page->images, 'uuid'));
    }

    public function testAPictureIsReadFromItsDisk(): void
    {
        $storage = $this->container()->get(StorageManager::class)->disk('uploads');
        $storage->write('/uploads/shop.png', self::PNG);
        try {
            $page = $this->container()->get(PagePortability::class)->page(
                [self::block('image', ['image' => $this->picture])],
                [],
            );
        } finally {
            $storage->delete('/uploads/shop.png');
        }
        $path = 'img/' . substr(hash('sha256', self::PNG), 0, 16) . '.png';
        self::assertSame(['theme_asset' => $path, 'alt' => 'The shop'], $page->blocks[0]['data']['image']);
        self::assertSame(hash('sha256', self::PNG), $page->images[$path]['sha256']);
    }

    /**
     * What is made is what the theme check of another site takes: the block file, the page file with its
     * pictures, and the page as a page save checks it.
     */
    public function testWhatIsMadeIsWhatTheThemeCheckTakes(): void
    {
        $portability = $this->portability();
        $type = $this->connection()->table('block_types')->where('slug', '=', 'promo')->first();
        self::assertNotNull($type);
        $row = $type;
        foreach (['schema', 'style_capabilities', 'style_targets', 'flags', 'starter_content'] as $key) {
            $row[$key] = is_string($row[$key] ?? null) ? json_decode($row[$key], true) : ($row[$key] ?? null);
        }
        $row['schema'][] = ['name' => 'shelf', 'type' => 'string', 'default' => 'shoes',
            'options_source' => 'thallo-commerce.categories'];
        $block = $portability->block($row, ['shop.test']);
        $page = $portability->page([
            self::block('promo', [
                'title' => 'Hi', 'url' => '/about', 'picture' => $this->picture, 'page' => $this->entry,
                'product_id' => 7, 'shelves' => 'shoes', 'cta' => 'https://shop.test/x',
                'extra' => ['a' => $this->entry], 'body' => '<p>See <a href="/about">us</a><img src="/x.png"></p>',
                'tint' => self::token('color.brand-1'),
                'inner' => [self::block('heading', ['text' => 'In'], ['classes' => [$this->class], 'style' => [
                    'typography' => ['family' => ['type' => 'font', 'value' => 'Upl0adedFnt1']],
                ]])],
            ]),
            self::block('form', ['recipient' => 'owner@private.example', 'heading' => 'Write']),
            self::block('button', ['label' => 'Go', 'url' => 'https://shop.test/']),
        ], ['shop.test']);
        $files = [
            'blocks/promo.json' => (string) json_encode($block->definition, JSON_PRETTY_PRINT),
            'templates/blocks/promo.twig' => '<div>{{ block.data.title }}</div>',
            'pages/home.json' => (string) json_encode([
                'format' => 1, 'label' => 'Home', 'needs' => $page->needs, 'placeholders' => $page->placeholders,
                'blocks' => $page->blocks,
            ], JSON_PRETTY_PRINT),
        ];
        foreach ($page->images as $path => $image) {
            $files["assets/{$path}"] = (string) ($image['bytes'])();
        }
        $parts = $this->checked($files);
        self::assertArrayHasKey('home', $parts->pages);
        foreach ($files as $path => $bytes) {
            self::assertSame([], $this->ids()->in($bytes), "{$path} holds no id of this workspace.");
        }
    }

    /**
     * A date, a discount code and an address on another website are words of the page, whatever their form:
     * they go into the zip as they are, and another site's check takes them as they are.
     */
    public function testWordsOfAnyFormGoAndComeBackAsTheyAre(): void
    {
        $words = ['December2026', 'SPRING2026AB', 'https://cal.example/aB3dE6gH9jK2'];
        $portability = $this->portability();
        $block = $portability->block([
            'slug' => 'promo', 'label' => 'Promo',
            'schema' => [
                ['name' => 'title', 'type' => 'string', 'required' => true, 'default' => $words[1]],
                ['name' => 'url', 'type' => 'string', 'settings' => ['hint' => $words[0], 'classes' => ['wide']]],
                ['name' => 'classes', 'type' => 'text'],
                ['name' => 'chart', 'type' => 'json'],
                ['name' => 'inner', 'type' => 'blocks'],
            ],
            'starter_content' => ['title' => $words[0], 'url' => $words[2], 'inner' => [
                self::block('button', ['label' => $words[1], 'url' => $words[2]]),
            ]],
        ], ['shop.test']);
        $blocks = [self::block('container', ['content' => [
            self::block('promo', ['title' => $words[0], 'url' => $words[2],
                // The theme's own words, whatever they are called and whatever their form.
                'classes' => 'Yoga, Pilates',
                'chart' => ['type' => 'bar', 'data' => ['category' => 'Q1', 'image' => 'https://x.example/a.png'],
                    'font' => ['type' => 'font', 'value' => 'Georgia'], 'series' => [
                        ['type' => 'line', 'data' => ['menu' => 'lunch'], 'settings' => ['classes' => ['thin']]],
                    ]],
                'inner' => [
                self::block('heading', ['text' => "Until {$words[0]}: {$words[1]}"], [
                    'advanced' => ['css_classes' => ['December2026'], 'attributes' => ['data-offer' => $words[1]]],
                ]),
                self::block('button', ['label' => $words[1], 'url' => $words[2]]),
            ]]),
        ]])];
        $page = $portability->page($blocks, ['shop.test']);
        $strip = static function (array $blocks) use (&$strip): array {
            return array_map(static function (array $block) use ($strip): array {
                unset($block['id']);
                foreach ($block['data'] as $key => $value) {
                    if (is_array($value) && isset($value[0]['type'])) {
                        $block['data'][$key] = $strip($value);
                    }
                }
                return $block;
            }, $blocks);
        };
        self::assertSame($strip($blocks), $page->blocks, 'Nothing of the page was taken for an id.');
        self::assertSame([[], []], [$page->placeholders, $page->images]);
        self::assertSame($words[1], $block->definition['fields'][0]['default']);
        self::assertSame(['hint' => $words[0], 'classes' => ['wide']], $block->definition['fields'][1]['settings']);
        self::assertSame($words[0], $block->definition['starter_content']['title']);
        self::assertSame($words[2], $block->definition['starter_content']['inner'][0]['data']['url']);
        $parts = $this->checked([
            'blocks/promo.json' => (string) json_encode($block->definition),
            'templates/blocks/promo.twig' => '<div>{{ block.data.title }}</div>',
            'pages/home.json' => (string) json_encode([
                'format' => 1, 'label' => 'Home', 'blocks' => $page->blocks,
            ]),
        ]);
        self::assertSame($page->blocks, $parts->pages['home']->blocks, 'Another site has the page as it was.');
        self::assertSame($block->definition['starter_content'], $parts->blocks['promo']->starterContent);
        self::assertSame($words[1], $parts->blocks['promo']->fields[0]['default']);
    }

    /** One of this workspace's ids in ordinary text is no word: the last search finds it, and names its place. */
    public function testAnIdOfThisWorkspaceInOrdinaryTextIsFound(): void
    {
        $page = $this->portability()->page([self::block('container', ['content' => [
            self::block('heading', ['text' => "Order {$this->entry} today"]),
        ]])], ['shop.test']);
        self::assertSame("Order {$this->entry} today", $page->blocks[0]['data']['content'][0]['data']['text']);
        $file = (string) json_encode(['format' => 1, 'label' => 'Home', 'blocks' => $page->blocks]);
        self::assertSame(
            [['kind' => 'entry', 'id' => $this->entry, 'at' => 'blocks.0.data.content.0.data.text']],
            $this->ids()->in($file),
        );
    }

    /**
     * The files as another site's theme check reads them; none of them is refused.
     *
     * @param array<string,string> $files
     */
    private function checked(array $files): \Thallo\Contracts\ThemeBlocks\ThemeParts
    {
        $dir = sys_get_temp_dir() . '/thallo-portable-' . bin2hex(random_bytes(4));
        try {
            foreach ($files as $path => $bytes) {
                @mkdir(dirname("{$dir}/{$path}"), 0777, true);
                file_put_contents("{$dir}/{$path}", $bytes);
            }
            $registry = $this->container()->get(BlockRegistry::class);
            $check = new ThemePartsCheck(new ThemePartsReaderFromFiles($registry), $registry, null);
            [$parts, $problems] = $check->inspect($dir, ['templates/blocks/promo.twig'], null);
        } finally {
            foreach (array_keys($files) as $path) {
                @unlink("{$dir}/{$path}");
            }
        }
        $refusals = array_map(
            static fn (ThemeProblem $p): string => "{$p->file}: {$p->message}",
            array_filter($problems, static fn (ThemeProblem $p): bool => $p->refuses),
        );
        self::assertSame([], array_values($refusals));
        return $parts;
    }

    /** @return iterable<string,array{string,string}> */
    public static function planted(): iterable
    {
        foreach (['entry', 'media', 'style class', 'menu', 'product', 'category'] as $kind) {
            foreach (
                ['page: json', 'page: rich text', 'page: setting', 'block: starter content', 'block: default',
                'block: field setting', 'block: nested setting', 'template'] as $place
            ) {
                yield "{$kind} in {$place}" => [$kind, $place];
            }
        }
    }

    #[DataProvider('planted')]
    public function testAnIdLeftAnywhereIsFoundAndNamed(string $kind, string $place): void
    {
        $id = $this->idOf($kind);
        [$file, $at] = match ($place) {
            'page: json' => [['format' => 1, 'label' => 'P', 'blocks' => [
                self::block('promo', ['extra' => ['a' => [1, ['b' => $id]]]], [], false),
            ]], 'blocks.0.data.extra.a.1.b'],
            'page: rich text' => [['format' => 1, 'label' => 'P', 'blocks' => [
                self::block('rich_text', ['body' => "<p data-x=\"{$id}\">Hi</p>"], [], false),
            ]], 'blocks.0.data.body'],
            'page: setting' => [['format' => 1, 'label' => 'P', 'blocks' => [
                self::block('heading', ['text' => 'Hi'], ['advanced' => ['anchor' => "x-{$id}"]], false),
            ]], 'blocks.0.settings.advanced.anchor'],
            'block: starter content' => [['format' => 1, 'label' => 'B', 'fields' => [],
                'starter_content' => ['title' => "see {$id}"]], 'starter_content.title'],
            'block: default' => [['format' => 1, 'label' => 'B', 'fields' => [
                ['name' => 'title', 'type' => 'string', 'default' => $id],
            ]], 'fields.0.default'],
            'block: field setting' => [['format' => 1, 'label' => 'B', 'fields' => [
                ['name' => 'title', 'type' => 'string', 'settings' => ['from' => $id]],
            ]], 'fields.0.settings.from'],
            'block: nested setting' => [['format' => 1, 'label' => 'B', 'fields' => [
                ['name' => 'title', 'type' => 'string', 'settings' => ['a' => ['b' => [['c' => $id]]]]],
            ]], 'fields.0.settings.a.b.0.c'],
            'template' => ["<div>\n  {{ block.data.title }} {% if x == '{$id}' %}y{% endif %}\n</div>", 'line 2'],
        };
        $text = is_string($file) ? $file : (string) json_encode($file, JSON_PRETTY_PRINT);
        self::assertSame([['kind' => $kind, 'id' => $id, 'at' => $at]], $this->ids()->in($text));
    }

    /** An id at the end of a long name, or in the middle of one, is found all the same. */
    public function testAnIdWrittenEscapedIsFound(): void
    {
        foreach (["https://example.org/?next=%2F{$this->entry}", "go&#x2F;{$this->entry}"] as $text) {
            $file = (string) json_encode(['format' => 1, 'label' => 'P', 'blocks' => [
                self::block('heading', ['text' => $text], [], false),
            ]]);
            self::assertSame(
                [['kind' => 'entry', 'id' => $this->entry, 'at' => 'blocks.0.data.text']],
                $this->ids()->in($file),
                $text,
            );
        }
    }

    public function testAnIdInsideALongNameIsFound(): void
    {
        $long = 'a-photo-of-the-new-spring-collection-in-the-shop-window';
        foreach (["/uploads/2026/12/{$long}-{$this->entry}.jpg", "{$long}_{$this->entry}_{$long}"] as $text) {
            $file = (string) json_encode(['format' => 1, 'label' => 'P', 'blocks' => [
                self::block('heading', ['text' => $text], [], false),
            ]]);
            self::assertSame(
                [['kind' => 'entry', 'id' => $this->entry, 'at' => 'blocks.0.data.text']],
                $this->ids()->in($file),
                $text,
            );
        }
    }

    public function testAnOrdinaryWordOfTwelveLettersIsNoId(): void
    {
        $text = (string) json_encode(['format' => 1, 'label' => 'P', 'blocks' => [
            self::block('heading', ['text' => 'SPRING2026AB Thallo12Abcd unbelievable'], [], false),
            self::block('promo', ['extra' => ['code' => 'pic000000002', 'x' => 'zz' . $this->picture]], [], false),
        ]]);
        self::assertSame([], $this->ids()->in($text));
        // The same words with one of this workspace's ids among them: only that one.
        $mixed = str_replace('unbelievable', $this->picture, $text);
        self::assertSame(
            [['kind' => 'media', 'id' => $this->picture, 'at' => 'blocks.0.data.text']],
            $this->ids()->in($mixed)
        );
    }

    public function testAPageMadeOfClassesLooksTheSameWithoutThem(): void
    {
        $nested = [
            'spacing' => ['padding' => [
                'top' => ['md' => ['type' => 'reset']], 'bottom' => ['lg' => self::token('spacing.xl')],
            ]],
        ];
        $page = $this->portability()->page([
            self::block('heading', ['text' => 'A'], ['classes' => [$this->class]]),
            self::block('heading', ['text' => 'B'], ['classes' => [$this->other, $this->class], 'style' => $nested]),
            self::block('container', ['content' => [
                self::block('heading', ['text' => 'C'], ['classes' => [$this->class, $this->other, 'gone00000000']]),
            ]], ['classes' => [$this->class]]),
        ], []);
        self::assertSame([], $page->placeholders);
        $this->assertLooksTheSame([$this->class], [], $page->blocks[0]['settings']['style']);
        $this->assertLooksTheSame([$this->other, $this->class], $nested, $page->blocks[1]['settings']['style']);
        $this->assertLooksTheSame(
            [$this->class, $this->other],
            [],
            $page->blocks[2]['data']['content'][0]['settings']['style']
        );
        $this->assertLooksTheSame([$this->class], [], $page->blocks[2]['settings']['style'] ?? [], 'container');
        self::assertStringNotContainsString('"classes"', (string) json_encode($page->blocks));
    }

    /**
     * Every property the block may have resolves at every breakpoint as it did with its classes. The browser's
     * computed styles are proven in tools/style-proofs (classes-made-portable).
     *
     * @param list<string> $classIds
     * @param array<string,mixed> $before
     * @param array<string,mixed> $after
     */
    private function assertLooksTheSame(array $classIds, array $before, array $after, string $type = 'heading'): void
    {
        $refs = $this->container()->get(StyleClassProvider::class)->snapshot()->refsFor($classIds);
        $caps = $this->container()->get(BlockStyleRegistry::class)->capabilitiesFor($type);
        $resolver = new CascadeResolver();
        $changed = 0;
        foreach (StyleSchema::properties() as $path => $def) {
            if (!$caps->allows($path)) {
                continue;
            }
            $was = $resolver->resolve($path, $refs, $before, $def);
            $is = $resolver->resolve($path, [], $after, $def);
            foreach ($was as $bp => $resolution) {
                self::assertSame(
                    [$resolution->state === 'reset' ? 'reset' : json_encode($resolution->value)],
                    [$is[$bp]->state === 'reset' ? 'reset' : json_encode($is[$bp]->value)],
                    "{$path} at {$bp}",
                );
                $changed += str_starts_with($resolution->source, 'class:') ? 1 : 0;
            }
        }
        self::assertGreaterThan(0, $changed, 'The classes did something.');
    }

    private function idOf(string $kind): string
    {
        $id = 'Pl4nted' . substr(md5($kind), 0, 5);
        $db = $this->connection();
        $now = date('Y-m-d H:i:s');
        match ($kind) {
            'entry' => $db->table('entries')->where('uuid', '=', $this->entry)->update(['uuid' => $id]),
            'media' => $db->table('blobs')->where('uuid', '=', $this->picture)->update(['uuid' => $id]),
            'style class' => $db->table('style_classes')->where('id', '=', $this->class)->update(['id' => $id]),
            'menu' => $db->table('navigation_menus')->insert([
                'uuid' => $id, 'slug' => 'main', 'name' => 'Main', 'lock_version' => 1, 'position' => 0,
                'created_at' => $now, 'updated_at' => $now,
            ]),
            'product' => $db->table('commerce_products')->insert([
                'uuid' => $id, 'slug' => 'red-shoes', 'name' => 'Red shoes', 'type' => 'simple', 'status' => 'draft',
                'created_at' => $now, 'updated_at' => $now,
            ]),
            'category' => $db->table('commerce_categories')->insert([
                'uuid' => $id, 'slug' => 'shoes', 'name' => 'Shoes', 'position' => 0,
            ]),
        };
        return $id;
    }

    private function entryId(): string
    {
        $uuid = 'ent000000001';
        $this->connection()->table('entries')->insert([
            'uuid' => $uuid, 'content_type_uuid' => 'typ000000001', 'status' => 'active',
            'created_by' => 'user00000001', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
        return $uuid;
    }

    /** @param ?string $refuse a picture that belongs to another workspace */
    private function portability(?string $refuse = null): PagePortability
    {
        $c = $this->container();
        return new PagePortability(
            $this->connection(),
            $c->get(BlockStyleRegistry::class),
            $c->get(StyleClassProvider::class),
            $c->get(BlockRegistry::class),
            $this->ids(),
            $c->get(BlockTypeKind::class),
            $c->get(ApplicationContext::class),
            static fn (array $blob): ?string => match ($blob['uuid']) {
                'gif000000001' => self::GIF,
                'svg000000001' => '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>',
                'vid000000001' => 'MP4',
                default => self::PNG,
            },
            new class ($refuse) implements BlobAccessPolicy {
                public function __construct(private readonly ?string $refuse)
                {
                }

                public function authorizeAccess(array $blob, BlobAccessContext $context): bool
                {
                    return $blob['uuid'] !== $this->refuse;
                }
            },
        );
    }

    private function ids(): WorkspaceIds
    {
        return new WorkspaceIds($this->connection());
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $settings
     * @return array<string,mixed>
     */
    private static function block(string $type, array $data, array $settings = [], bool $id = true): array
    {
        return ($id ? ['id' => substr(md5(json_encode([$type, $data, $settings]) ?: ''), 0, 12)] : [])
            + ['type' => $type, 'data' => $data, 'settings' => $settings];
    }

    /** @return array{type:string,value:string} */
    private static function token(string $value): array
    {
        return ['type' => 'token', 'value' => $value];
    }
}
