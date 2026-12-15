<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Thallo\Core\Tests\Support\AppTestCase;

final class ThemeConfirmationMigrationTest extends AppTestCase
{
    public function testRollbackAndReapplyingTheInstallationWideConfirmationTable(): void
    {
        require_once dirname(__DIR__, 3) . '/core/database/migrations/053_CreateThemeConfirmationsTable.php';
        $migration = new \CreateThemeConfirmationsTable();
        $schema = $this->connection()->getSchemaBuilder();
        self::assertTrue($schema->hasTable('theme_confirmations'));
        try {
            $migration->down($schema);
            self::assertFalse($schema->hasTable('theme_confirmations'));
            $migration->down($schema);
        } finally {
            $migration->up($schema);
        }
        $migration->up($schema);
        self::assertTrue($schema->hasTable('theme_confirmations'));
        foreach (['uuid', 'theme', 'version', 'confirmed_at'] as $column) {
            self::assertTrue($schema->hasColumn('theme_confirmations', $column), $column);
        }
        self::assertFalse($schema->hasColumn('theme_confirmations', 'tenant_uuid'));
    }
}
