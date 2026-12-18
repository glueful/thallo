<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Thallo\Contracts\ThemeBlocks\ThemeBlockRepairs;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Integration\Themes\ThemeFolders;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Tenancy\Http\Controllers\TenantManagementController;

/** A workspace that is new or back gets what its theme brings, and its conflicts are its own. */
final class ThemeBlockRepairWorkspaceTest extends RetrofittedTenantTestCase
{
    use ThemeFolders;

    private const TILE = [
        'blocks/shop_tile.json' => '{"format":1,"label":"Shop tile","fields":[{"name":"title","type":"string"}]}',
        'templates/blocks/shop_tile.twig' => 'tile',
    ];

    protected function tearDown(): void
    {
        $this->connection()->table('tenants')->where('uuid', '=', self::$tenantBUuid)
            ->update(['status' => 'active']);
        $this->removeThemes();
        parent::tearDown();
    }

    private function pick(string $workspace, string $theme): void
    {
        $this->runAsTenant($workspace, function () use ($theme): void {
            $this->connection()->table('settings')->where(['key' => 'theme'])->delete();
            $this->connection()->table('settings')->insert(['key' => 'theme', 'value' => $theme]);
        });
        $this->container()->get(SettingsStore::class)->clearCache();
        $this->container()->get(ThemeResolver::class)->forget();
    }

    /** Read past the workspace's scope: a suspended one cannot be entered. */
    private function has(string $workspace, string $slug): bool
    {
        return $this->connection()->table('block_types')
            ->where(['tenant_uuid' => $workspace, 'slug' => $slug])->first() !== null;
    }

    private function repairs(): ThemeBlockRepairs
    {
        return $this->container()->get(ThemeBlockRepairs::class);
    }

    public function testANewWorkspaceGetsItsThemesBlocksAndNoOtherDoes(): void
    {
        $theme = $this->theme(self::TILE);
        $this->pick(self::$tenantAUuid, $theme);

        $result = $this->repairs()->forWorkspace(self::$tenantAUuid);

        self::assertNull($result->skipped, (string) $result->error);
        self::assertSame(['shop_tile'], $result->added);
        self::assertTrue($this->has(self::$tenantAUuid, 'shop_tile'));
        self::assertFalse($this->has(self::$tenantBUuid, 'shop_tile'));
    }

    public function testOneThatReturnsGetsThemWhenItIsActiveAgain(): void
    {
        $theme = $this->theme(self::TILE);
        $this->pick(self::$tenantBUuid, $theme);
        $this->connection()->table('tenants')->where('uuid', '=', self::$tenantBUuid)
            ->update(['status' => 'suspended']);

        $this->repairs()->everywhere();
        self::assertFalse($this->has(self::$tenantBUuid, 'shop_tile'), 'nothing is written to a suspended one');

        $answer = $this->container()->get(TenantManagementController::class)->reactivate(self::$tenantBUuid);
        self::assertTrue($answer->isSuccessful(), (string) $answer->getContent());
        self::assertTrue($this->has(self::$tenantBUuid, 'shop_tile'));
    }

    public function testAConflictIsTheWorkspacesOwnAndNamedByIt(): void
    {
        $theme = $this->theme(self::TILE);
        $this->runAsTenant(self::$tenantBUuid, function (): void {
            $this->container()->get(BlockTypeRepository::class)->create([
                'slug' => 'shop_tile', 'label' => 'Ours', 'schema' => [['name' => 'title', 'type' => 'number']],
            ]);
        });
        $this->pick(self::$tenantAUuid, $theme);
        $this->pick(self::$tenantBUuid, $theme);

        $results = $this->repairs()->everywhere();

        self::assertSame([], $results[self::$tenantAUuid]->conflicts);
        self::assertNotSame([], $results[self::$tenantBUuid]->conflicts);
        $named = $this->repairs()->conflictsEverywhere();
        self::assertSame(['shop_tile'], array_column(array_merge(...array_values($named)), 'block'));
        self::assertCount(1, $named);
        self::assertSame([], $this->runAsTenant(self::$tenantAUuid, fn () => $this->repairs()->conflicts()));
        self::assertSame('shop_tile', $this->runAsTenant(
            self::$tenantBUuid,
            fn () => $this->repairs()->conflicts(),
        )[0]['block']);
    }
}
