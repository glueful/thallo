<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Core\Tests\Support\RetrofitHarnessTestCase;
use Thallo\Tenancy\Retrofit\SchemaIntrospector;
use Thallo\Tenancy\Retrofit\SchemaRetrofit;

final class ThemeBlockAdoptionTest extends RetrofitHarnessTestCase
{
    public function testTurningWorkspacesOnKeepsTheRecordsWithTheFirst(): void
    {
        $registry = $this->container()->get(BlockRegistry::class);
        $parts = new ThemeParts(['tile' => new BlockDefinition('tile', 'Tile', [])], [], [], '');
        $plan = $registry->plan('alpha', $parts, false);
        $this->connection()->transaction(fn () => $registry->write('alpha', $parts, $plan));

        $first = $this->container()->get(SchemaRetrofit::class)->run('t1', 'T1', 'user00000001')->defaultTenantUuid();
        $schema = $this->container()->get(SchemaIntrospector::class);
        foreach (['theme_blocks' => ['theme', 'slug'], 'theme_block_shapes' => ['slug']] as $table => $columns) {
            self::assertTrue($schema->uniqueExists($table, ['tenant_uuid', ...$columns]));
            $result = $this->connection()->getPDO()->query("SELECT tenant_uuid FROM {$table} WHERE slug = 'tile'");
            self::assertSame([$first], $result->fetchAll(\PDO::FETCH_COLUMN));
        }
    }
}
