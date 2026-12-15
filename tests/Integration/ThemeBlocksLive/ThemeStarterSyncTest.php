<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Thallo\Contracts\Starter\StarterBlockTypeContributor;
use Thallo\Contracts\Starter\StarterBlockTypeDefinition;
use Thallo\Contracts\Starter\StarterBlockTypeRegistry;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Starter\StarterProvenanceRepository;
use Thallo\Core\Tests\Support\CountingPdoStatement;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Tenancy\Contracts\TenantStarterSync;

final class ThemeStarterSyncTest extends RetrofittedTenantTestCase
{
    public function testThemeOwnershipIsReadOncePerWorkspaceDuringAdoptionRenameAndUpdate(): void
    {
        $sync = $this->container()->get(TenantStarterSync::class);
        $types = $this->container()->get(BlockTypeRepository::class);
        $contributor = new class implements StarterBlockTypeContributor {
            public array $blocks = [];

            public function blockTypeDefinitions(): array
            {
                return $this->blocks;
            }
        };
        $this->container()->get(StarterBlockTypeRegistry::class)->register($contributor);
        $contributor->blocks = [
            new StarterBlockTypeDefinition('test:first', 'first', 'First', 'box', 'Library', null, []),
            new StarterBlockTypeDefinition('test:second', 'second', 'Second', 'box', 'Library', null, []),
        ];
        $sync->sync(self::$tenantAUuid, 'block_type');
        $sync->sync(self::$tenantBUuid, 'block_type');

        // A theme owns tile only in A. In B an existing site block can be adopted.
        $this->runAsTenant(self::$tenantAUuid, function (): void {
            $registry = $this->container()->get(BlockRegistry::class);
            $parts = new ThemeParts(['tile' => new BlockDefinition('tile', 'Tile', [])], [], [], '');
            $plan = $registry->plan('alpha', $parts, false);
            $this->connection()->transaction(fn () => $registry->write('alpha', $parts, $plan));
        });
        $this->runAsTenant(self::$tenantBUuid, fn () => $types->create([
            'slug' => 'tile', 'label' => 'Tile', 'schema' => [],
        ]));

        $contributor->blocks = [
            new StarterBlockTypeDefinition('test:first', 'renamed', 'First', 'box', 'Library', null, []),
            new StarterBlockTypeDefinition('test:second', 'second', 'Updated', 'box', 'Library', null, []),
            new StarterBlockTypeDefinition('test:tile', 'tile', 'Tile', 'box', 'Library', null, []),
        ];
        $pdo = $this->connection()->getPDO();
        $reads = [];
        foreach ([self::$tenantAUuid, self::$tenantBUuid] as $workspace) {
            CountingPdoStatement::$sql = [];
            $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
            try {
                $sync->sync($workspace, 'block_type');
                $reads[] = count(preg_grep('/FROM "theme_blocks"/i', CountingPdoStatement::$sql));
            } finally {
                $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
                CountingPdoStatement::$sql = null;
            }
            $this->runAsTenant($workspace, function () use ($types, $workspace): void {
                self::assertSame('First', $types->findBySlug('renamed')['label']);
                self::assertSame('Updated', $types->findBySlug('second')['label']);
                $records = $this->container()->get(StarterProvenanceRepository::class);
                self::assertSame($workspace === self::$tenantBUuid, $records->findByKey('block_type', 'tile') !== null);
            });
        }
        self::assertSame([1, 1], $reads);
    }
}
