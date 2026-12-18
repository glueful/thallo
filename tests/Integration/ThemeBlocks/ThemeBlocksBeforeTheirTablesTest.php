<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocks;

use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Theme\ThemeBlockRepository;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * Between a code deploy and the migration that adds the theme block tables, what worked before still works:
 * deleting a block type, and every question about which blocks a theme brought.
 */
final class ThemeBlocksBeforeTheirTablesTest extends AppTestCase
{
    public function testABlockTypeIsDeletedAndNothingIsKnownBeforeTheTablesAreThere(): void
    {
        $db = $this->connection();
        $types = new BlockTypeRepository($db);
        $types->create(['slug' => 'early_note', 'label' => 'Early note', 'schema' => []]);
        $records = new ThemeBlockRepository($db);

        $db->transaction(function () use ($db, $types, $records): void {
            $pdo = $db->getPDO();
            $pdo->exec('ALTER TABLE theme_blocks RENAME TO pending_theme_blocks');
            $pdo->exec('ALTER TABLE theme_block_shapes RENAME TO pending_theme_block_shapes');
            try {
                $knows = $records->knows('anything');
                $introduced = $records->introduced();
                $records->decline('early_note', $types);
                $left = $db->table('block_types')->where('slug', '=', 'early_note')->first();
            } finally {
                $pdo->exec('ALTER TABLE pending_theme_block_shapes RENAME TO theme_block_shapes');
                $pdo->exec('ALTER TABLE pending_theme_blocks RENAME TO theme_blocks');
            }

            self::assertFalse($knows);
            self::assertSame([], $introduced);
            self::assertNull($left);
        });
    }
}
