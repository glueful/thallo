<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Thallo\Contracts\ThemeBlocks\BlockDefaults;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Tenancy\Retrofit\SchemaIntrospector;

final class ThemeBlockWorkspaceTest extends RetrofittedTenantTestCase
{
    public function testOneTransactionWritesTheSameSlugAndPurgesDefaultsInEachWorkspace(): void
    {
        $registry = $this->container()->get(BlockRegistry::class);
        $types = $this->container()->get(BlockTypeRepository::class);
        $defaults = $this->container()->get(BlockDefaults::class);
        $workspaces = [self::$tenantAUuid => 'First', self::$tenantBUuid => 'Second'];
        $this->connection()->transaction(function () use ($registry, $defaults, $workspaces): void {
            foreach ($workspaces as $workspace => $label) {
                $this->runAsTenant($workspace, function () use ($registry, $defaults, $label): void {
                    self::assertFalse($registry->knows('alpha'));
                    self::assertSame('', $defaults->cacheMark());
                    $field = ['name' => 'title', 'type' => 'string', 'required' => true, 'default' => $label];
                    $tile = new BlockDefinition('tile', $label, [$field]);
                    $parts = new ThemeParts(['tile' => $tile], [], [], '');
                    $registry->write('alpha', $parts, $registry->plan('alpha', $parts, false));
                });
            }
        });
        foreach ($workspaces as $workspace => $label) {
            $this->runAsTenant($workspace, function () use ($registry, $defaults, $types, $label): void {
                self::assertTrue($registry->knows('alpha'));
                self::assertSame($label, $types->findBySlug('tile')['label']);
                self::assertNotSame('', $defaults->cacheMark());
            });
        }
    }

    public function testAnAlreadyScopedSiteGetsScopedTablesOnUpgrade(): void
    {
        require_once dirname(__DIR__, 3) . '/core/database/migrations/052_CreateThemeBlockTables.php';
        $builder = $this->connection()->getSchemaBuilder();
        $migration = new \CreateThemeBlockTables();
        $migration->down($builder);
        $migration->up($builder);
        $migration->up($builder);
        $schema = $this->container()->get(SchemaIntrospector::class);
        foreach (['theme_blocks' => ['theme', 'slug'], 'theme_block_shapes' => ['slug']] as $table => $columns) {
            self::assertTrue($schema->columnNotNull($table, 'tenant_uuid'));
            self::assertTrue($schema->uniqueExists($table, ['tenant_uuid', ...$columns]));
            self::assertFalse($schema->uniqueExists($table, $columns));
        }
    }
}
