<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Blocks;

use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\BlockUsageScanner;
use Thallo\Core\Content\Http\Controllers\BlockTypeController;
use Thallo\Core\Content\Layouts\LayoutRepository;
use Thallo\Core\Content\Layouts\LayoutWriteLock;
use Thallo\Core\Content\Patterns\SavedSectionRepository;
use Thallo\Core\Content\Regions\RegionRepository;
use Thallo\Core\Tests\Support\AppTestCase;

/** A block type is in use in a layout, the header or footer, or a saved section too. */
final class BlockUsageScannerTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $types = $this->container()->get(BlockTypeRepository::class);
        $types->create(['slug' => 'card', 'label' => 'Card', 'schema' => [['name' => 'title', 'type' => 'string']]]);
        $types->create(['slug' => 'nest', 'label' => 'Nest', 'schema' => [['name' => 'inner', 'type' => 'blocks']]]);
    }

    public function testUsageCountsLayoutsRegionsAndSavedSections(): void
    {
        $card = ['id' => 'card00000001', 'type' => 'card', 'data' => ['title' => 'Hi'], 'settings' => []];
        $nest = ['id' => 'nest00000001', 'type' => 'nest', 'data' => ['inner' => [$card]], 'settings' => []];
        $usage = fn (): array => $this->container()->get(BlockUsageScanner::class)->usage('card');
        self::assertSame(
            ['total' => 0, 'per_type' => [], 'allowlists' => [], 'layouts' => 0, 'regions' => 0, 'saved_sections' => 0],
            $usage(),
        );

        // Twice in one place is one place.
        $this->layout('page', [$nest, $card]);
        $this->region('header', [$card]);
        $this->region('footer', [$nest]);
        $sections = $this->container()->get(SavedSectionRepository::class);
        foreach (['One', 'Two', 'Three'] as $name) {
            $sections->create($name, 'Saved', null, $nest, null, null);
        }
        self::assertSame(
            ['total' => 6, 'per_type' => [], 'allowlists' => [], 'layouts' => 1, 'regions' => 2, 'saved_sections' => 3],
            $usage(),
        );

        $this->container()->get(LayoutWriteLock::class)->within('entry', 'page', fn () => $this->container()
            ->get(LayoutRepository::class)->tombstone('entry', 'page', 1, null));
        self::assertSame([5, 0], [$usage()['total'], $usage()['layouts']], 'a removed layout shows nothing');
    }

    public function testABlockUsedOnlyInAFooterCannotBeDeleted(): void
    {
        $this->region('footer', [['id' => 'card00000001', 'type' => 'card', 'data' => ['title' => 'Hi']]]);
        $controller = $this->container()->get(BlockTypeController::class);

        $refused = $controller->destroy(Request::create('/', 'DELETE'), 'card');

        self::assertSame(409, $refused->getStatusCode());
        $details = json_decode((string) $refused->getContent(), true)['error']['details'];
        self::assertSame('BLOCK_TYPE_IN_USE', $details['code']);
        self::assertSame(1, $details['usage']['regions']);
        self::assertNotNull($this->container()->get(BlockTypeRepository::class)->findBySlug('card'));

        $this->region('footer', []);
        self::assertSame(200, $controller->destroy(Request::create('/', 'DELETE'), 'card')->getStatusCode());
    }

    /** @param list<array<string,mixed>> $blocks */
    private function layout(string $target, array $blocks): void
    {
        $this->container()->get(LayoutWriteLock::class)->within('entry', $target, fn () => $this->container()
            ->get(LayoutRepository::class)->saveExpected('entry', $target, $blocks, [], 0, null));
    }

    /** @param list<array<string,mixed>> $blocks */
    private function region(string $slug, array $blocks): void
    {
        $this->container()->get(RegionRepository::class)->save($slug, $blocks, [], null);
    }
}
