<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use Glueful\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\StyleTargets;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Theme\EngineBlockRegistry;
use Thallo\Render\Themes\Parts\IdShapes;
use Thallo\Render\Themes\Parts\ThemePartsReaderFromFiles;
use Thallo\Render\Themes\Store\ThemeFiles;

final class ThemePartsReaderTest extends TestCase
{
    private const BLOCK = ['format' => 1, 'label' => 'Tile', 'fields' => []];
    private const PAGE = ['format' => 1, 'label' => 'Home', 'blocks' => []];
    private const ITEM = ['type' => 'tile', 'data' => [], 'settings' => []];
    private const ID = 'xY7kL3_9-zQ1';

    private string $dir;
    private ThemePartsReaderFromFiles $reader;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/thallo-parts-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/blocks', 0700, true);
        mkdir($this->dir . '/pages', 0700);
        $this->reader = new ThemePartsReaderFromFiles(
            new EngineBlockRegistry(new BlockTypeRepository($this->createStub(Connection::class)))
        );
    }

    protected function tearDown(): void
    {
        ThemeFiles::remove($this->dir);
    }

    private function read(array $files): ThemeParts
    {
        foreach ($files as $path => $file) {
            $text = is_string($file) ? $file : json_encode($file, JSON_THROW_ON_ERROR);
            file_put_contents($this->dir . '/' . $path, $text);
        }
        return $this->reader->read($this->dir);
    }

    public function testGoodFilesReadAsTheyAre(): void
    {
        $tile = [
            'format' => 1, 'label' => 'Tile', 'icon' => 'star', 'category' => 'Shop', 'description' => 'A tile',
            'fields' => [
                ['name' => 'title', 'type' => 'string', 'required' => true, 'default' => 'Title'],
                ['name' => 'link', 'type' => 'string'], ['name' => 'art', 'type' => 'asset'],
            ],
            'flags' => ['renders_children_inline' => true],
            'style_capabilities' => ['spacing'], 'style_targets' => StyleTargets::root('box', ['spacing']),
            'starter_content' => ['title' => 'First'],
        ];
        $page = [
            'format' => 1, 'label' => 'Shop', 'description' => 'A shop', 'category' => 'Pages',
            'preview' => 'img/shop.jpg', 'needs' => ['thallo.commerce'],
            'placeholders' => [['at' => [0, 'data', 'link'], 'kind' => 'link', 'label' => 'Where to buy']],
            'blocks' => [['type' => 'tile', 'settings' => [], 'data' => [
                'link' => '#', 'art' => ['theme_asset' => 'img/shop.jpg', 'alt' => 'Shop'],
            ]]],
        ];
        $parts = $this->read(['pages/our-shop.json' => $page, 'blocks/tile.json' => $tile]);
        self::assertSame([], $parts->problems);
        $block = $parts->blocks['tile'];
        self::assertSame('tile', $block->slug);
        self::assertSame('Tile', $block->label);
        self::assertSame('star', $block->icon);
        self::assertSame('Shop', $block->category);
        self::assertSame('A tile', $block->description);
        self::assertEquals($tile['fields'], $block->fields);
        self::assertSame($tile['flags'], $block->flags);
        self::assertSame($tile['starter_content'], $block->starterContent);
        self::assertSame(['spacing'], $block->styleCapabilities);
        self::assertEquals($tile['style_targets'], $block->styleTargets);
        $starter = $parts->pages['our-shop'];
        self::assertSame('our-shop', $starter->name);
        unset($page['format']);
        foreach ($page as $key => $value) {
            self::assertSame($value, $starter->$key);
        }
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $parts->digest);
        self::assertSame($parts->digest, $this->read([])->digest);
        $tile['fields'][0] = array_reverse($tile['fields'][0], true);
        $tile['style_targets']['map'] = array_reverse($tile['style_targets']['map'], true);
        $again = $this->read(['blocks/tile.json' => array_reverse($tile, true)]);
        self::assertSame($block->toArray(), $again->blocks['tile']->toArray());
        self::assertNotSame($parts->digest, $again->digest);
        self::assertNotSame($again->digest, $this->read(['pages/our-shop.json' => self::PAGE])->digest);
    }

    private static function datedBlock(string $default): array
    {
        return ['fields' => [[
            'name' => 'when', 'type' => 'datetime', 'required' => true, 'default' => $default,
        ]]] + self::BLOCK;
    }

    public function testEquivalentDateDefaultsGiveTheSameDefinition(): void
    {
        $path = 'blocks/tile.json';
        $utc = '2026-02-01T03:00:00Z';
        $offset = $this->read([$path => self::datedBlock('2026-02-01T05:00:00+02:00')]);
        $same = $this->read([$path => self::datedBlock($utc)]);
        self::assertSame([], $offset->problems);
        self::assertSame([], $same->problems);
        self::assertSame($same->blocks['tile']->toArray(), $offset->blocks['tile']->toArray());
        self::assertSame($utc, $offset->blocks['tile']->fields[0]['default']);
    }

    public static function bad(): iterable
    {
        $b = 'blocks/bad.json';
        $p = 'pages/bad.json';
        foreach (['tomorrow', '03:00', '2026-02-01 +1 day', '2026-02-30'] as $date) {
            yield "non-absolute date {$date}" => [
                [$b => self::datedBlock($date)], $b, 'fields.0.default must be an absolute date',
            ];
        }
        yield 'invalid JSON' => [[$b => '{'], $b, 'JSON'];
        yield 'scalar' => [[$p => 'null'], $p, 'object'];
        yield 'unknown key' => [[$p => self::PAGE + ['requires' => []]], $p, 'requires'];
        yield 'slug' => [[$b => self::BLOCK + ['slug' => 'other']], $b, 'slug'];
        yield 'new format' => [[$b => ['format' => 2] + self::BLOCK], $b, 'newer Thallo'];
        yield 'no format' => [[$p => ['blocks' => []]], $p, 'format'];
        yield 'empty label' => [[$b => ['label' => '  '] + self::BLOCK], $b, 'label'];
        yield 'bad slug' => [['blocks/2bad.json' => self::BLOCK], 'blocks/2bad.json', 'name'];
        yield 'bad name' => [['pages/A.json' => self::PAGE], 'pages/A.json', 'name'];
        yield 'size' => [[$b => str_pad(json_encode(self::BLOCK), 262145)], $b, '256 KiB'];
        foreach (['blocks' => 100, 'pages' => 50] as $folder => $max) {
            $files = [];
            for ($i = 0; $i <= $max; $i++) {
                $file = sprintf('%s/item%03d.json', $folder, $i);
                $files[$file] = $folder === 'blocks' ? self::BLOCK : self::PAGE;
            }
            yield $folder => [$files, $file, (string) $max];
        }
        $blocks = array_fill(0, 500, self::ITEM);
        $blocks[0]['data']['items'] = [self::ITEM];
        yield 'total' => [[$p => ['blocks' => $blocks] + self::PAGE], $p, '500'];
        $child = self::ITEM;
        for ($i = 0; $i < 5; $i++) {
            $child['data']['items'] = [$child];
        }
        yield 'depth' => [[$p => ['blocks' => [$child]] + self::PAGE], $p, 'deep'];
        yield 'block id' => [[$p => ['blocks' => [['id' => 'a'] + self::ITEM]] + self::PAGE], $p, 'id'];
        yield 'bad block' => [[$p => ['blocks' => [false]] + self::PAGE], $p, 'block'];
        yield 'bad list' => [[$p => ['blocks' => ['x' => self::ITEM]] + self::PAGE], $p, 'blocks'];
        foreach (['targets', 'map', 'parts'] as $key) {
            yield "scalar {$key}" => [[$b => self::BLOCK + [
                'style_targets' => [$key => 'bad'],
            ]], $b, "style_targets.{$key}"];
        }
        yield 'bad nested target' => [[$b => self::BLOCK + [
            'style_targets' => ['targets' => ['root' => ['kind' => []]]],
        ]], $b, 'kind'];
        yield 'bad field label' => [[$b => ['fields' => [[
            'name' => 'a', 'type' => 'string', 'label' => ['x'],
        ]]] + self::BLOCK], $b, 'label'];
        yield 'unknown style key' => [[$b => self::BLOCK + ['style_targets' => ['typo' => []]]], $b, 'typo'];
        yield 'flag' => [[$b => self::BLOCK + ['flags' => ['layout_only' => true]]], $b, 'layout_only'];
        yield 'styles' => [[$b => self::BLOCK + ['style_capabilities' => ['imaginary']]], $b, 'imaginary'];
        yield 'no target for text alignment' => [
            [$b => self::BLOCK + ['style_capabilities' => ['spacing', 'alignment']]],
            $b,
            'declare style_targets',
        ];
        yield 'duplicate field' => [[$b => ['fields' => array_fill(0, 2, [
            'type' => 'string', 'name' => 'a',
        ])] + self::BLOCK], $b, 'duplicate'];
        yield 'invalid default' => [[$b => ['fields' => [[
            'type' => 'number', 'name' => 'n', 'required' => true, 'min' => 1, 'default' => 0,
        ]]] + self::BLOCK], $b, 'default'];
        // Each kind of field that may not have a default, in a theme's block file as in the admin.
        $refused = [
            'rich text' => ['type' => 'text', 'format' => 'rich'], 'blocks' => ['type' => 'blocks'],
            'media' => ['type' => 'asset'], 'reference' => ['type' => 'reference', 'reference_type' => 'page'],
            'json' => ['type' => 'json'], 'box' => ['type' => 'box'],
            'token' => ['type' => 'token', 'domain' => 'color'],
            'multiple' => ['type' => 'string', 'multiple' => true],
        ];
        foreach ($refused as $kind => $field) {
            yield "default on {$kind}" => [[$b => ['fields' => [$field + [
                'name' => 'f', 'required' => true, 'default' => 'Headline',
            ]]] + self::BLOCK], $b, 'default'];
        }
        $at = ['at' => [0, 'data', 'link'], 'kind' => 'link', 'label' => 'Shop'];
        $page = ['blocks' => [['data' => ['link' => null]] + self::ITEM]] + self::PAGE;
        yield 'placeholder' => [[$p => $page + ['placeholders' => [['kind' => 'bad'] + $at]]], $p, 'kind'];
        yield 'absent path' => [[$p => $page + ['placeholders' => [['at' => [1]] + $at]]], $p, 'at'];
        yield 'unsafe preview' => [[$p => self::PAGE + ['preview' => '../file']], $p, 'preview'];
    }

    #[DataProvider('bad')]
    public function testEachFaultNamesItsFileAndLeavesTheRest(array $files, string $file, string $says): void
    {
        $good = str_starts_with($file, 'blocks/') ? 'pages/home.json' : 'blocks/tile.json';
        $parts = $this->read($files + [$good => $good === 'pages/home.json' ? self::PAGE : self::BLOCK]);
        self::assertSame([$file], array_column($parts->problems, 'file'));
        self::assertStringContainsStringIgnoringCase($says, $parts->problems[0]['message']);
        self::assertTrue(isset($parts->pages['home']) || isset($parts->blocks['tile']));
        self::assertArrayNotHasKey('bad', $parts->pages + $parts->blocks);
    }

    public static function displayText(): iterable
    {
        foreach (['label', 'description', 'category', 'icon'] as $key) {
            yield $key => [[$key => 'PayPalButton'] + self::BLOCK];
        }
        foreach (['label', 'help', 'group', 'enum_labels'] as $key) {
            yield "field {$key}" => [['fields' => [[
                'name' => 'option', 'type' => 'enum', 'enum' => ['pay'],
                $key => $key === 'enum_labels' ? ['pay' => 'PayPalButton'] : 'PayPalButton',
            ]]] + self::BLOCK];
        }
    }

    #[DataProvider('displayText')]
    public function testDisplayTextIsNeverASiteId(array $block): void
    {
        $parts = $this->read(['blocks/tile.json' => $block]);
        self::assertSame([], $parts->problems);
        self::assertArrayHasKey('tile', $parts->blocks);
    }

    public static function ids(): iterable
    {
        $fields = [
            ['name' => 'cover', 'type' => 'asset'],
            ['name' => 'author', 'type' => 'reference', 'reference_type' => 'person'],
            ['name' => 'options', 'type' => 'json'],
            ['name' => 'pick', 'type' => 'string', 'options_source' => 'thallo-commerce.categories'],
            ['name' => 'tagged', 'type' => 'string', 'multiple' => true, 'options_source' => 'thallo-commerce.tags'],
        ];
        $tile = ['fields' => $fields] + self::BLOCK;
        yield 'local option default' => [['blocks/tile.json' => ['fields' => [[
            'name' => 'selected', 'type' => 'string', 'options_source' => 'shop.products',
            'required' => true, 'default' => 'coat',
        ]]] + self::BLOCK], 'fields.0.default'];
        yield 'later child definition' => [[
            'blocks/box.json' => self::BLOCK + ['starter_content' => [
                'items' => [['type' => 'tile', 'data' => ['author' => 'local']]],
            ]],
            'blocks/tile.json' => $tile,
        ], 'starter_content.items.0.data.author'];
        yield 'child starter' => [['blocks/tile.json' => self::BLOCK + ['starter_content' => [
            'content' => [['type' => 'navigation', 'data' => ['menu' => 'top'], 'settings' => []]],
        ]]], 'starter_content.content.0.data.menu'];
        // A value the receiving site does not know is refused all the same: it is no less another site's.
        $examples = [
            'cover' => 'local', 'author' => 'zzzzzzzzzzzz', 'pick' => 'shoes', 'tagged' => ['sale'], 'menu' => 'main',
            'product_slug' => 'coat', 'form_id' => 'local',
        ];
        foreach ($examples as $field => $value) {
            $item = ['data' => [$field => $value]] + self::ITEM;
            yield $field => [[
                'blocks/tile.json' => $tile, 'pages/home.json' => ['blocks' => [$item]] + self::PAGE,
            ], 'blocks.0.data.' . $field];
        }
        $font = ['type' => 'font', 'value' => 'Upl0adedFnt1'];
        $settings = [
            'classes' => [['classes' => ['local']], 'classes'],
            'uploaded font' => [['style' => ['typography' => ['family' => $font]]], 'style.typography.family.value'],
            // A part's settings are a style of their own (SettingsValidator::validateParts).
            'uploaded font of a part' => [
                ['parts' => ['control' => ['typography' => ['family' => $font]]]],
                'parts.control.typography.family.value',
            ],
        ];
        foreach ($settings as $name => [$value, $path]) {
            $item = ['settings' => $value] + self::ITEM;
            yield $name => [['pages/home.json' => ['blocks' => [$item]] + self::PAGE], 'blocks.0.settings.' . $path];
        }
        // Three levels down, in a theme's block and in Thallo's, whose fields the check knows by their names.
        $deep = ['type' => 'tile', 'data' => ['author' => 'x'], 'settings' => []];
        for ($i = 0; $i < 2; $i++) {
            $deep = ['type' => 'container', 'data' => ['content' => [$deep]], 'settings' => []];
        }
        yield 'nested reference' => [[
            'blocks/tile.json' => $tile, 'pages/home.json' => ['blocks' => [$deep]] + self::PAGE,
        ], 'blocks.0.data.content.0.data.content.0.data.author'];
        $image = ['type' => 'image', 'data' => ['image' => 'abc000000001'], 'settings' => []];
        yield "Thallo's picture, nested" => [['pages/home.json' => ['blocks' => [
            ['type' => 'container', 'data' => ['content' => [$image]], 'settings' => []],
        ]] + self::PAGE], 'blocks.0.data.content.0.data.image'];
        yield 'nested in starter content' => [['blocks/tile.json' => $tile + ['starter_content' => [
            'items' => [['type' => 'columns', 'data' => ['content' => [
                ['type' => 'navigation', 'data' => ['menu' => 'top'], 'settings' => []],
            ]], 'settings' => []]],
        ]]], 'starter_content.items.0.data.content.0.data.menu'];
        yield 'starter' => [
            ['blocks/tile.json' => $tile + ['starter_content' => ['cover' => 'local']]], 'starter_content.cover',
        ];
        // Nothing copies a theme's picture in for a new block, as a page's insert does.
        yield 'a packed picture in starter content' => [['blocks/tile.json' => $tile + ['starter_content' => [
            'cover' => ['theme_asset' => 'img/a.jpg', 'alt' => ''],
        ]]], 'starter_content.cover'];
        yield 'a packed picture nested in starter content' => [['blocks/tile.json' => $tile + ['starter_content' => [
            'items' => [['type' => 'image', 'data' => ['image' => ['theme_asset' => 'img/a.jpg']], 'settings' => []]],
        ]]], 'starter_content.items.0.data.image'];
        $grid = ['type' => 'product-grid', 'data' => ['tags' => ['summer-sale']], 'settings' => []];
        yield "a product grid's tags" => [['pages/home.json' => ['blocks' => [$grid]] + self::PAGE],
            'blocks.0.data.tags'];
        $picture = ['theme_asset' => 'img/a.jpg', 'alt' => '', 'uuid' => 'abc000000001'];
        yield 'a packed picture with more' => [['pages/home.json' => ['blocks' => [
            ['type' => 'image', 'data' => ['image' => $picture], 'settings' => []],
        ]] + self::PAGE], 'blocks.0.data.image'];
        yield 'a site picture among packed ones' => [['pages/home.json' => ['blocks' => [
            ['type' => 'logos', 'data' => ['images' => [['theme_asset' => 'img/a.jpg'], 'abc000000001']]] + self::ITEM,
        ]] + self::PAGE], 'blocks.0.data.images'];
    }

    /**
     * Text is text whatever its form: a date, a discount code, an address on another website, a word that
     * has the form of an id. Only the export knows its own ids; another site cannot tell them from words.
     */
    public static function ordinaryText(): iterable
    {
        $words = ['December2026', 'SPRING2026AB', 'https://cal.example/aB3dE6gH9jK2', self::ID,
            '11111111-1234-5678-1234-111111111111'];
        $tile = ['fields' => [
            ['name' => 'code', 'type' => 'string', 'required' => true, 'default' => 'SPRING2026AB'],
            ['name' => 'more', 'type' => 'json', 'settings' => ['source' => self::ID, 'label' => self::ID]],
            ['name' => 'link', 'type' => 'string'],
        ]] + self::BLOCK;
        yield 'a default, field settings and starter content' => [[
            'blocks/tile.json' => $tile + ['starter_content' => ['code' => $words[0], 'link' => $words[2],
                'more' => ['codes' => $words]]],
        ]];
        $item = ['type' => 'tile', 'data' => ['code' => $words[1], 'link' => $words[2], 'more' => $words],
            'settings' => ['anchor' => 'December2026', 'other' => ['uuid' => $words[4]]]];
        $button = ['type' => 'button', 'data' => ['label' => $words[1], 'url' => $words[2]], 'settings' => []];
        yield 'a page, three levels deep' => [[
            'blocks/tile.json' => $tile,
            'pages/home.json' => ['blocks' => [['type' => 'container', 'data' => ['content' => [
                ['type' => 'columns', 'data' => ['content' => [$item, $button]], 'settings' => []],
            ]], 'settings' => []]]] + self::PAGE,
        ]];
        $style = [];
        foreach (['theme', ...self::reservedFonts()] as $font) {
            $style[$font] = ['family' => ['type' => 'font', 'value' => $font]];
        }
        yield 'the typefaces every site has' => [['pages/home.json' => ['blocks' => [
            ['settings' => ['style' => $style]] + self::ITEM,
        ]] + self::PAGE]];
        // Words in free JSON and in a field of the theme's own are the theme's, whatever they are called.
        $own = ['fields' => [
            ['name' => 'classes', 'type' => 'text'], ['name' => 'chart', 'type' => 'json'],
            ['name' => 'series', 'type' => 'json'],
            ['name' => 'look', 'type' => 'json', 'settings' => ['classes' => ['wide']]],
        ]] + self::BLOCK;
        yield 'a field called classes, JSON that has the form of a block or a typeface' => [[
            'blocks/tile.json' => $own,
            'pages/home.json' => ['blocks' => [['data' => [
                'classes' => 'Yoga, Pilates',
                'chart' => ['type' => 'bar', 'data' => ['category' => 'Q1', 'image' => 'https://x.example/a.png'],
                    'font' => ['type' => 'font', 'value' => 'Georgia'], 'classes' => ['wide']],
                'look' => ['classes' => ['wide']],
                'series' => [['type' => 'line', 'data' => ['category' => 'Q2', 'menu' => 'lunch'], 'settings' => [
                    'classes' => ['thin'],
                ]]],
            ]] + self::ITEM]] + self::PAGE,
        ]];
        yield 'packed pictures' => [['pages/home.json' => ['blocks' => [
            ['type' => 'logos', 'data' => ['images' => [['theme_asset' => 'img/a.jpg', 'alt' => 'A'],
                ['theme_asset' => 'img/b.jpg']]]] + self::ITEM,
        ]] + self::PAGE]];
    }

    /** The typefaces every site has, as the site knows them. @return list<string> */
    private static function reservedFonts(): array
    {
        return array_values(array_diff(\Thallo\Core\Content\Fonts\FontId::RESERVED, ['theme']));
    }

    #[DataProvider('ordinaryText')]
    public function testOrdinaryTextPassesWhateverItsForm(array $files): void
    {
        $parts = $this->read($files);
        self::assertSame([], $parts->problems);
        self::assertSame(
            array_map(static fn (string $p): string => basename($p, '.json'), array_keys($files)),
            [...array_keys($parts->blocks), ...array_keys($parts->pages)]
        );
    }

    #[DataProvider('ids')]
    public function testAnIdOfASiteIsAFault(array $files, string $path): void
    {
        $parts = $this->read($files);
        self::assertCount(1, $parts->problems);
        self::assertStringStartsWith($path, $parts->problems[0]['message']);
    }

    public function testAThemeWithoutPartsAndOneAtTheFileLimit(): void
    {
        $empty = $this->read([]);
        self::assertSame([], $empty->problems);
        self::assertSame([], $empty->blocks);
        self::assertSame([], $empty->pages);
        $parts = $this->read([
            'blocks/tile.json' => str_pad(json_encode(self::BLOCK), 262144),
            'pages/home.json' => ['blocks' => array_fill(0, 500, self::ITEM)] + self::PAGE,
        ]);
        self::assertSame([], $parts->problems);
        self::assertCount(500, $parts->pages['home']->blocks);
    }

    public function testPagePlaceholdersMayPointAtEmptyNestedFields(): void
    {
        $child = ['data' => ['link' => null]] + self::ITEM;
        $parent = ['data' => ['content' => [$child]]] + self::ITEM;
        $parts = $this->read(['pages/home.json' => [
            'blocks' => [$parent], 'placeholders' => [
                ['at' => [0, 'data', 'content', 0, 'data', 'link'], 'kind' => 'link', 'label' => 'Shop'],
            ],
        ] + self::PAGE]);
        self::assertSame([], $parts->problems);
    }

    public function testAnOrdinaryFieldNamedCategoryCanHaveText(): void
    {
        $fields = [['name' => 'category', 'type' => 'string']];
        self::assertSame([], IdShapes::in(['category' => 'A heading'], $fields));
    }

    public function testTheScanReturnsAllPathsAndLeavesOrdinaryWordsAlone(): void
    {
        self::assertSame(['ref', 'cover', 'inner.0.data.menu', 'inner.0.settings.classes'], IdShapes::in([
            'ref' => 'short', 'stuff' => ['introduction', self::ID, ['id' => self::ID, 'classes' => ['a']]],
            'cover' => 'x',
            'inner' => [['type' => 'navigation', 'data' => ['menu' => 'top', 'label' => self::ID],
                'settings' => ['classes' => ['a'], 'advanced' => ['css_classes' => ['a']]]]],
        ], [['name' => 'ref', 'type' => 'reference'], ['name' => 'stuff', 'type' => 'json'],
            ['name' => 'cover', 'type' => 'asset'], ['name' => 'inner', 'type' => 'blocks']]));
    }

    /**
     * Thallo's blocks and the packs' have no file in a theme, so the check knows their fields by name. Each
     * field of theirs that picks something of the site is among the names, and each name is such a field: a
     * name that is not would have a Thallo-made theme refused. A field that names something else of the site
     * is decided here, one by one, so a new one cannot slip past.
     */
    public function testEveryFieldOfThalloThatPicksSomethingOfTheSiteIsKnownByItsName(): void
    {
        // Lists of options that are the site's, and those that are the same on every site with the pack.
        $siteSources = ['thallo-commerce.categories', 'thallo-commerce.tags'];
        $everySite = ['thallo-search.scopes'];
        // Text fields that hold one of the site's things.
        $siteText = ['navigation.menu', 'product-grid.products', 'featured-product.product_slug',
            'add-to-cart.product_slug', 'blog_posts.category'];
        // Text fields whose names look like it, but that are the same on every site: a content type's name, as a
        // reference field's reference_type is kept.
        $notSite = ['blog_posts.type'];
        $picks = [];
        foreach (self::thalloBlocks() as $slug => $schema) {
            foreach ($schema as $field) {
                $name = "{$slug}.{$field['name']}";
                $source = $field['options_source'] ?? null;
                if ($source !== null) {
                    self::assertContains($source, [...$siteSources, ...$everySite], "{$name}: whose options?");
                }
                $site = in_array($field['type'], ['reference', 'asset'], true)
                    || in_array($source, $siteSources, true) || in_array($name, $siteText, true);
                // An enum's values are the same on every site.
                $idLike = preg_match('/(?:_slug|_id|_uuid|^type|^entry|^entries)$/', $field['name']) === 1;
                if ($field['type'] !== 'enum' && $idLike) {
                    self::assertTrue($site || in_array($name, $notSite, true), "{$name}: the site's or not?");
                }
                $known = IdShapes::in([$field['name'] => 'x'], []) === [$field['name']];
                self::assertSame($site, $known, $site ? "{$name} is not known by its name."
                    : "{$name} is known by its name but is no choice of the site.");
                if ($site) {
                    $picks[] = $name;
                }
            }
        }
        self::assertGreaterThanOrEqual(16, count($picks), implode(', ', $picks));
    }

    /** @return array<string,list<array<string,mixed>>> Thallo's blocks and every pack's in the repository. */
    private static function thalloBlocks(): array
    {
        $blocks = [];
        foreach (\Thallo\Core\Content\Blocks\StarterBlockTypes::definitions() as $definition) {
            $blocks[$definition['slug']] = $definition['schema'] ?? [];
        }
        $root = dirname(__DIR__, 3) . '/packages';
        $contributors = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            $path = (string) $file;
            if (!str_ends_with($path, '.php') || !str_contains($path, '/src/')) {
                continue;
            }
            $text = (string) file_get_contents($path);
            if (
                !preg_match('/\bimplements\b[^{]*\bStarterBlockTypeContributor\b/', $text)
                || !preg_match('/^namespace (.+);$/m', $text, $namespace)
                || !preg_match('/^(?:final |abstract |readonly )*class (\w+)/m', $text, $class)
            ) {
                continue;
            }
            $contributor = new ($namespace[1] . '\\' . $class[1])();
            self::assertInstanceOf(\Thallo\Contracts\Starter\StarterBlockTypeContributor::class, $contributor);
            $contributors++;
            foreach ($contributor->blockTypeDefinitions() as $definition) {
                $blocks[$definition->slug] = $definition->schema;
            }
        }
        self::assertGreaterThanOrEqual(5, $contributors);
        return $blocks;
    }

    public function testHostileFilesEndInTimeAndMemory(): void
    {
        $files = [
            'blocks/deep.json' => str_repeat('[', 10000) . str_repeat(']', 10000),
            'blocks/pattern.json' => ['fields' => [[
                'name' => 'x', 'type' => 'string', 'pattern' => '(a+)+', 'required' => true,
                'default' => str_repeat('a', 5000) . '!',
            ]]] + self::BLOCK,
            'blocks/long.json' => ['fields' => [[
                'name' => 'x', 'type' => 'string', 'pattern' => str_repeat('a', 501),
            ]]] + self::BLOCK,
            'pages/large.json' => str_repeat(' ', 5 * 1024 * 1024),
            'pages/home.json' => self::PAGE,
        ];
        memory_reset_peak_usage();
        $baseline = memory_get_usage();
        $start = hrtime(true);
        $parts = $this->read($files);
        self::assertLessThan(1e9, hrtime(true) - $start);
        self::assertLessThan(32 * 1024 * 1024, memory_get_peak_usage() - $baseline);
        self::assertSame(
            ['blocks/deep.json', 'blocks/long.json', 'blocks/pattern.json', 'pages/large.json'],
            array_column($parts->problems, 'file')
        );
        self::assertArrayHasKey('home', $parts->pages);
    }
}
