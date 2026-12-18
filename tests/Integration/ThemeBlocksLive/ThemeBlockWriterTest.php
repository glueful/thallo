<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Glueful\Cache\CacheStore;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Starter\StarterBlockTypeContributor;
use Thallo\Contracts\Starter\StarterBlockTypeDefinition;
use Thallo\Contracts\Starter\StarterBlockTypeRegistry;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\BlocksChangedMeanwhile;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Migration\BlockMigrationRepository;
use Thallo\Core\Content\Blocks\StarterBlockTypeSync;
use Thallo\Core\Content\Http\Controllers\BlockTypeController;
use Thallo\Core\Content\Repositories\RouteRepository;
use Thallo\Core\Content\Schema\Migration\DeleteField;
use Thallo\Core\Content\Schema\Migration\MigrationOpSet;
use Thallo\Core\Content\Starter\Kinds\BlockTypeKind;
use Thallo\Core\Content\Starter\SeedContext;
use Thallo\Core\Content\Validation\ValidationException;
use Thallo\Core\Setup\Doctor\Check;
use Thallo\Core\Setup\Doctor\UndrawnBlocksCheck;
use Thallo\Core\Tests\Integration\ThemeBlocks\LostBlocks;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\CountingPdoStatement;
use Thallo\Render\Templates\TemplateRepository;

final class ThemeBlockWriterTest extends AppTestCase
{
    use LostBlocks;

    private const TITLE = ['name' => 'title', 'type' => 'string'];
    private const EXTRA = ['name' => 'extra', 'type' => 'string'];
    private BlockRegistry $registry;
    private BlockTypeRepository $types;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = $this->container()->get(BlockRegistry::class);
        $this->types = $this->container()->get(BlockTypeRepository::class);
    }

    protected function tearDown(): void
    {
        $this->container()->get(CacheStore::class)->delete('thallo:block-defaults');
        parent::tearDown();
    }

    private static function parts(array $fields = [self::TITLE], string $label = 'Tile'): ThemeParts
    {
        return new ThemeParts(['tile' => new BlockDefinition('tile', $label, $fields)], [], [], 'digest');
    }

    private function apply(string $theme, ThemeParts $parts, bool $choose = false, bool $restore = false): array
    {
        $plan = $this->registry->plan($theme, $parts, $choose, $restore);
        self::assertSame([], $plan['conflicts']);
        $this->connection()->transaction(fn () => $this->registry->write($theme, $parts, $plan));
        return $plan;
    }

    public function testEachLineOfTheTableOfWhatIsThere(): void
    {
        $a = self::parts();
        self::assertFalse($this->registry->knows('ALPHA'));
        $plan = $this->registry->plan('Alpha', $a, false);
        self::assertTrue($plan['plans'][0]->changes);
        self::assertNull($this->types->findBySlug('tile'));
        self::assertFalse($this->registry->knows('alpha'));
        $this->apply('Alpha', $a);
        self::assertTrue($this->registry->knows('ALPHA'));
        self::assertTrue((bool) $this->row('theme_blocks', ['theme' => 'alpha'])['introduced']);
        $this->apply('beta', self::parts([self::TITLE, self::EXTRA]));
        self::assertFalse((bool) $this->row('theme_blocks', ['theme' => 'beta'])['introduced']);
        self::assertCount(2, $this->types->findBySlug('tile')['schema']);
        $wrong = self::parts([['name' => 'title', 'type' => 'number']]);
        self::assertSame('title', $this->registry->plan('gamma', $wrong, false)['conflicts'][0]->field);

        $this->types->create(['slug' => 'mine', 'label' => 'Mine', 'schema' => [self::TITLE]]);
        $mine = new ThemeParts(['mine' => new BlockDefinition('mine', 'Other', [self::TITLE])], [], [], '');
        $this->apply('alpha', $mine);
        self::assertSame('Mine', $this->types->findBySlug('mine')['label']);
        $diff = new ThemeParts(['mine' => new BlockDefinition('mine', 'Other', [self::EXTRA])], [], [], '');
        self::assertSame('mine', $this->registry->plan('beta', $diff, false)['conflicts'][0]->block);
        self::assertTrue($this->registry->plan('beta', $diff, false)['conflicts'][0]->siteBlock);
        $broken = new ThemeParts([], [], [['file' => 'blocks/bad.json', 'message' => 'Not JSON.']], '');
        self::assertFalse($this->registry->plan('beta', $broken, false)['conflicts'][0]->siteBlock);

        $off = self::bootAppWithConfigOverride('thallo', ['capabilities' => ['thallo.commerce' => false]]);
        $registry = $off->getContainer()->get(BlockRegistry::class);
        foreach (['heading', 'product-grid'] as $slug) {
            $reserved = new ThemeParts([$slug => new BlockDefinition($slug, 'Taken', [])], [], [], '');
            $conflict = $registry->plan('alpha', $reserved, false)['conflicts'][0];
            self::assertSame($slug, $conflict->block);
            self::assertFalse($conflict->siteBlock, 'a reserved name is not about a block of this site');
        }
    }

    public function testThereAndBackWithAPagePublishedMeanwhile(): void
    {
        $this->replaceWorld();
        $a = self::parts([self::TITLE + ['required' => true], self::EXTRA]);
        $this->apply('alpha', $a);
        $this->apply('beta', self::parts([self::EXTRA]));
        $item = ['id' => 'tile00000001', 'type' => 'tile', 'data' => ['extra' => 'Still here']];
        $body = [$item, ['id' => 'tile00000002'] + $item];
        $entry = $this->draft([['id' => 'wrap00000001', 'type' => 'container', 'data' => ['content' => $body]]]);
        $this->draft([$item]);
        (new RouteRepository($this->connection()))->assign($entry, $this->replaceType, 'en', 'there');
        (new TemplateRepository($this->connection()))->save('default', 'blocks/tile.twig', '{{ data.extra }}', null);
        $version = $this->publisher()->publish($entry, 'en', self::USER);
        $back = $this->apply('alpha', $a);
        self::assertSame(['tile' => 1], $back['lacking']);
        self::assertSame($version, $this->row('entry_publications', ['entry_uuid' => $entry])['version_uuid']);
        $page = $this->handle(Request::create('/pfrep/there'));
        self::assertSame(200, $page->getStatusCode());
        self::assertStringContainsString('Still here', (string) $page->getContent());
        try {
            $this->publisher()->publish($entry, 'en', self::USER);
            self::fail('The title should be required again.');
        } catch (ValidationException $e) {
            self::assertStringContainsString('title', implode(' ', array_keys($e->errors())));
        }
    }

    public function testPublishingWhileAPlanIsOpenDoesNotBlockTheWriteOrRescanPublishedPages(): void
    {
        $this->replaceWorld();
        $required = self::parts([self::TITLE + ['required' => true], self::EXTRA]);
        $this->apply('alpha', $required);
        $this->apply('beta', self::parts([self::EXTRA]));
        $review = $this->registry->plan('alpha', $required, false);
        self::assertSame(['tile' => 0], $review['lacking']);

        $entry = $this->draft([['id' => 'tile00000001', 'type' => 'tile', 'data' => ['extra' => 'Published']]]);
        $this->publisher()->publish($entry, 'en', self::USER);
        self::assertSame(['tile' => 1], $this->registry->plan('alpha', $required, false)['lacking']);

        $pdo = $this->connection()->getPDO();
        CountingPdoStatement::$sql = [];
        $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        try {
            $this->connection()->transaction(fn () => $this->registry->write('alpha', $required, $review));
            self::assertSame([], preg_grep('/entry_publications|entry_versions/i', CountingPdoStatement::$sql));
        } finally {
            $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
            CountingPdoStatement::$sql = null;
        }
        self::assertTrue($this->types->findBySlug('tile')['schema'][0]['required']);
    }

    public function testTwoThemesOnOneBlockAndEitherDeleted(): void
    {
        $a = self::parts([self::TITLE + ['required' => true, 'default' => 'A']]);
        $b = self::parts([]);
        $this->apply('alpha', $a);
        $type = $this->types->findBySlug('tile');
        $fields = [self::TITLE + ['required' => true, 'default' => 'Mine']];
        $this->types->updateSchema($type['uuid'], $fields, 'Here', null, null);
        $this->apply('beta', $b);
        $shape = json_decode($this->row('theme_block_shapes', ['slug' => 'tile'])['shape'], true);
        self::assertSame('Mine', $shape['inactiveDefaults']['title']['stored']);
        self::assertSame('A', $shape['inactiveDefaults']['title']['byThemes']);
        // A theme disappearing leaves its records in place, even when the other is updated.
        foreach (['alpha' => $a, 'beta' => $b] as $theme => $parts) {
            $this->apply($theme, new ThemeParts([], [], [], ''));
            self::assertTrue($this->registry->knows($theme));
            $this->apply('alpha', $a);
            self::assertSame('Mine', $this->types->findBySlug('tile')['schema'][0]['default']);
            self::assertSame('Here', $this->types->findBySlug('tile')['label']);
            $this->apply('beta', $b);
        }
        self::assertSame(2, $this->connection()->table('theme_blocks')->count());
    }

    public function testABlockTheOwnerDeletedStaysDeletedUntilTheThemeIsChosenAgain(): void
    {
        $a = self::parts();
        $this->apply('alpha', $a);
        $this->apply('beta', $a);
        $response = $this->container()->get(BlockTypeController::class)->destroy(new Request(), 'tile');
        self::assertSame(200, $response->getStatusCode());
        foreach (['alpha', 'beta'] as $name) {
            self::assertTrue((bool) $this->row('theme_blocks', ['theme' => $name])['declined']);
            self::assertSame([], $this->apply($name, $a)['plans']);
        }
        self::assertNull($this->types->findBySlug('tile'));
        $this->apply('alpha', $a, choose: true);
        self::assertNotNull($this->types->findBySlug('tile'));
        self::assertFalse((bool) $this->row('theme_blocks', ['theme' => 'alpha'])['declined']);
    }

    public function testAnEditBetweenPlanAndWriteStopsIt(): void
    {
        $this->apply('alpha', self::parts());
        $next = self::parts([self::TITLE, self::EXTRA], 'Updated');
        $plan = $this->registry->plan('alpha', $next, false);
        $uuid = $this->types->findBySlug('tile')['uuid'];
        $this->types->setActive($uuid, false);
        try {
            $this->connection()->transaction(fn () => $this->registry->write('alpha', $next, $plan));
            self::fail('Even an edit that leaves the proposed definition unchanged must stop the write.');
        } catch (BlocksChangedMeanwhile) {
            self::assertSame('Tile', $this->types->findBySlug('tile')['label']);
        }
        $this->apply('alpha', $next);
        self::assertFalse((bool) $this->types->findBySlug('tile')['active']);
    }

    public function testANewSiteBlockAppearingAfterTheLockedReadIsNeverOverwritten(): void
    {
        $blocks = self::parts()->blocks + ['second' => new BlockDefinition('second', 'B', [])];
        $parts = new ThemeParts($blocks, [], [], '');
        $plan = $this->registry->plan('alpha', $parts, false);
        // Simulate another creator after the re-plan saw an empty first slot, while it reads the second.
        $reads = 0;
        $pdo = $this->connection()->getPDO();
        $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        CountingPdoStatement::$before = function (string $sql) use (&$reads): void {
            if (str_contains($sql, 'theme_blocks') && !str_contains(strtoupper($sql), 'FOR UPDATE')) {
                if (++$reads !== 2) {
                    return;
                }
                CountingPdoStatement::$before = null;
                $this->types->create(['slug' => 'tile', 'label' => 'Mine', 'schema' => []]);
            }
        };
        try {
            $this->connection()->transaction(fn () => $this->registry->write('alpha', $parts, $plan));
            self::fail('A new block appeared during the re-plan.');
        } catch (BlocksChangedMeanwhile) {
            self::assertSame(2, $reads);
            self::assertFalse($this->registry->knows('alpha'));
        } finally {
            CountingPdoStatement::$before = null;
            $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        }
    }

    public function testAMigrationBeforeTheFirstShareDoesNotBlockANewField(): void
    {
        $this->types->create(['slug' => 'tile', 'label' => 'Tile', 'schema' => [self::TITLE, self::EXTRA]]);
        $migrations = $this->container()->get(BlockMigrationRepository::class);
        $id = $migrations->recordAndFlip(
            $this->types->findBySlug('tile')['uuid'],
            new MigrationOpSet([new DeleteField('extra')]),
            [self::TITLE],
            0,
            null,
        );
        $migrations->finish($id, 'completed');
        $this->apply('alpha', self::parts());
        $this->apply('alpha', self::parts([self::TITLE, self::EXTRA]));
        self::assertSame(['title', 'extra'], array_column($this->types->findBySlug('tile')['schema'], 'name'));
    }

    public function testRestoreKeepsNewOptionsAndMigrationRemainsInEffect(): void
    {
        $field = ['name' => 'size', 'type' => 'enum', 'enum' => ['a']];
        $one = self::parts([$field, self::TITLE], 'One');
        $two = self::parts([['enum' => ['a', 'b']] + $field, self::TITLE, self::EXTRA], 'Two');
        $this->apply('alpha', $one);
        $this->apply('alpha', $two);
        $row = $this->row('theme_blocks', ['theme' => 'alpha']);
        self::assertSame('One', json_decode($row['original'], true)['label']);
        self::assertSame('Two', json_decode($row['applied'], true)['label']);
        self::assertNotEmpty($this->registry->plan('alpha', $one, false)['conflicts']);
        $migrations = $this->container()->get(BlockMigrationRepository::class);
        $type = $this->types->findBySlug('tile');
        $id = $migrations->recordAndFlip(
            $type['uuid'],
            new MigrationOpSet([new DeleteField('title')]),
            [$type['schema'][0], self::EXTRA],
            0,
            null,
        );
        self::assertNotEmpty($this->registry->plan('alpha', $two, false)['conflicts']);
        $migrations->finish($id, 'failed');
        self::assertNotEmpty($this->registry->plan('alpha', $two, false)['conflicts']);
        $migrations->finish($id, 'completed');
        $this->apply('alpha', $one, restore: true);
        $this->apply('alpha', $one);
        $type = $this->types->findBySlug('tile');
        self::assertSame('One', $type['label']);
        self::assertSame(['size', 'extra'], array_column($type['schema'], 'name'));
        self::assertSame(['a', 'b'], $type['schema'][0]['enum']);
    }

    public function testNoWritesOutsideATransactionOrForAConflictedSet(): void
    {
        $parts = self::parts();
        $plan = $this->registry->plan('alpha', $parts, false);
        try {
            $this->registry->write('alpha', $parts, $plan);
            self::fail('The caller owns the transaction.');
        } catch (\LogicException) {
            self::assertFalse($this->registry->knows('alpha'));
        }
        $bad = new ThemeParts($parts->blocks + ['heading' => new BlockDefinition('heading', 'Bad', [])], [], [], '');
        $plan = $this->registry->plan('alpha', $bad, false);
        self::assertNotEmpty($plan['conflicts']);
        try {
            $this->connection()->transaction(fn () => $this->registry->write('alpha', $bad, $plan));
            self::fail('A conflict must refuse the whole set.');
        } catch (BlocksChangedMeanwhile) {
            self::assertNull($this->types->findBySlug('tile'));
            self::assertFalse($this->registry->knows('alpha'));
        }
    }

    public function testDefaultChangesTakeEffectOnlyOnCommit(): void
    {
        $cache = $this->container()->get(CacheStore::class);
        $cache->delete('thallo:block-defaults');
        $parts = self::parts([self::TITLE + ['required' => true, 'default' => 'Hello']]);
        $plan = $this->registry->plan('alpha', $parts, false);
        $this->connection()->transaction(function () use ($parts, $plan, $cache): void {
            $this->registry->write('alpha', $parts, $plan);
            self::assertEmpty($cache->get('thallo:block-defaults'));
        });
        self::assertNotEmpty($cache->get('thallo:block-defaults'));
        $cache->delete('thallo:block-defaults');
    }

    public function testAPackThatComesLaterLeavesTheThemesBlock(): void
    {
        $this->apply('alpha', self::parts());
        $before = $this->types->findBySlug('tile');
        $app = self::bootAppWithConfigOverride('thallo', [])->getContainer();
        $app->get(StarterBlockTypeRegistry::class)->register(new class implements StarterBlockTypeContributor {
            public function blockTypeDefinitions(): array
            {
                return [new StarterBlockTypeDefinition(
                    'test:tile',
                    'tile',
                    'Extension tile',
                    'box',
                    'Library',
                    null,
                    [['name' => 'extra', 'type' => 'string']],
                    ownsSchema: true,
                )];
            }
        });
        $kind = $app->get(BlockTypeKind::class);
        $tile = array_column($kind->definitions(), null, 'definitionKey')['tile'];
        $kind->updateTo($tile, 'tile', new SeedContext('', 'Test', 'en', null));
        $app->get(StarterBlockTypeSync::class)->sync();
        self::assertSame($before, $this->types->findBySlug('tile'));
        $check = $app->get(UndrawnBlocksCheck::class)->run();
        self::assertSame(Check::WARN, $check->status);
        self::assertStringContainsString('tile', $check->message);
        // The theme that brought it keeps working: its other blocks, a repair and an update plan as before,
        // and its own tile is left as it is. A theme meeting the slug for the first time is refused.
        $registry = $app->get(BlockRegistry::class);
        self::assertContains('tile', $registry->reservedSlugs());
        self::assertNotContains('tile', $registry->reservedSlugs('ALPHA'), 'what alpha brought here, its check allows');
        self::assertContains('tile', $registry->reservedSlugs('beta'));
        $more = new ThemeParts([
            'tile' => new BlockDefinition('tile', 'Tile', [self::TITLE, self::EXTRA]),
            'alpha_note' => new BlockDefinition('alpha_note', 'Note', [self::TITLE]),
        ], [], [], 'digest');
        $plan = $registry->plan('alpha', $more, false);
        self::assertSame([], $plan['conflicts']);
        self::assertSame(['alpha_note'], array_map(static fn ($p) => $p->stored->slug, $plan['plans']));
        $app->get(\Glueful\Database\Connection::class)->transaction(fn () => $registry->write('alpha', $more, $plan));
        $this->types->resetSchemaMemo();
        self::assertSame($before, $this->types->findBySlug('tile'));
        self::assertNotNull($this->types->findBySlug('alpha_note'));
        self::assertSame(['tile'], array_map(
            static fn ($c) => $c->block,
            $registry->plan('beta', self::parts(), false)['conflicts'],
        ));
    }
}
