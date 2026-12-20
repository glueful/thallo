<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\ThemeBlocks\BlockDefaults;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Http\DTOs\UpdateGeneralSettingsData;
use Thallo\Core\Tests\Integration\ThemeReplacement\ReplacedThemes;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Render\Themes\ThemeChangeRefused;

final class GoingLiveWorkspaceTest extends RetrofittedTenantTestCase
{
    use ReplacedThemes;

    protected function tearDown(): void
    {
        $this->setWorkspaceStatus('active');
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    private function setWorkspaceStatus(string $status): void
    {
        $this->connection()->getPDO()->prepare('UPDATE tenants SET status = ? WHERE uuid = ?')
            ->execute([$status, self::$tenantBUuid]);
    }

    private function sites(): array
    {
        return [self::$defaultTenantUuid, self::$tenantAUuid, self::$tenantBUuid];
    }

    private function onAll(string $name): void
    {
        foreach ($this->sites() as $id) {
            $this->runAsTenant($id, fn () => $this->choose($name));
        }
        $this->nextRequest();
    }

    private function snapshot(string $name): array
    {
        $state = [$this->recordOf($name), $this->versionsOnDisk($name), $this->homeOf($name)];
        foreach ($this->sites() as $id) {
            $state[$id] = $this->runAsTenant($id, function (): array {
                $rows = [$this->container()->get(BlockDefaults::class)->cacheMark()];
                foreach (['theme_blocks', 'theme_block_shapes', 'settings', 'block_types'] as $table) {
                    $rows[$table] = $this->connection()->table($table)->get();
                    sort($rows[$table]);
                }
                return $rows;
            });
        }
        return $state;
    }

    public function testSettingsConflictIdentifiesThisWorkspaceWithoutItsId(): void
    {
        $theme = $this->installed(GoingLiveTest::FILES)->name;
        $answer = $this->runAsTenant(self::$tenantBUuid, function () use ($theme) {
            $this->container()->get(BlockTypeRepository::class)->create([
                'slug' => 'shop_tile',
                'label' => 'Mine',
                'schema' => [['name' => 'price', 'type' => 'string']],
            ]);
            return $this->container()->get(GeneralSettingsController::class)
                ->update(new UpdateGeneralSettingsData(theme: $theme));
        });

        self::assertSame(409, $answer->getStatusCode());
        $body = json_decode((string) $answer->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertStringContainsString('This workspace — shop_tile.price', $body['message']);
        self::assertStringNotContainsString(self::$tenantBUuid, $body['message']);
        self::assertSame('This workspace', $body['error']['details']['conflicts'][0]['workspace']);
    }

    public static function actions(): iterable
    {
        foreach (['install', 'replace', 'restore'] as $action) {
            yield $action => [$action];
        }
    }

    #[DataProvider('actions')]
    public function testAConflictInTheLastOfThreeWorkspacesChangesNothingAnywhere(string $action): void
    {
        $files = GoingLiveTest::FILES;
        $name = match ($action) {
            'install' => $this->free(),
            'replace' => $this->installed()->name,
            'restore' => $this->replaced($this->installed($files), [])->name,
        };
        $this->onAll($name);
        $this->runAsTenant(self::$tenantBUuid, fn () => $this->container()->get(BlockTypeRepository::class)
            ->create(['slug' => 'shop_tile', 'label' => 'Mine',
                'schema' => [['name' => 'price', 'type' => 'string']]]));
        $before = $this->snapshot($name);
        $services = $this->services();
        $reviews = $services->reviews();
        $review = $action === 'restore'
            ? $reviews->restore($name, self::ADA)
            : $reviews->$action($this->upload($files), self::ADA, $name);
        $e = $this->refusal(
            ThemeChangeRefused::CONFLICT,
            fn () => $services->changes()->$action($review->token, self::ADA, true),
        );
        self::assertStringContainsString('Tenant B', $e->getMessage());
        self::assertStringContainsString('shop_tile', $e->getMessage());
        self::assertEquals($before, $this->snapshot($name));
    }

    public function testAChangeAfterPlanningRollsBackTheOtherWorkspaces(): void
    {
        $name = $this->free();
        $this->onAll($name);
        $services = $this->services();
        $review = $services->reviews()->install($this->upload(GoingLiveTest::FILES), self::ADA, $name);
        $edit = function (string $step): void {
            if ($step === 'checked') {
                $this->runAsTenant(self::$tenantBUuid, fn () => $this->container()->get(BlockTypeRepository::class)
                    ->create(['slug' => 'shop_tile', 'label' => 'Mine', 'schema' => []]));
            }
        };
        $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $services->changes($edit)->install($review->token, self::ADA, true),
        );
        foreach ($this->sites() as $id) {
            $this->runAsTenant($id, function () use ($id): void {
                self::assertSame(0, $this->connection()->table('theme_blocks')->count());
                $row = $this->container()->get(BlockTypeRepository::class)->findBySlug('shop_tile');
                self::assertSame($id === self::$tenantBUuid ? 'Mine' : null, $row['label'] ?? null);
            });
        }
        self::assertNull($this->recordOf($name));
        self::assertSame([], $this->versionsOnDisk($name));
    }

    public function testASuspendedWorkspaceIsNamedAndLeftAlone(): void
    {
        $name = $this->free();
        $this->onAll($name);
        $this->setWorkspaceStatus('suspended');
        $services = $this->services();
        $review = $services->reviews()->install($this->upload(GoingLiveTest::FILES), self::ADA, $name);
        self::assertStringContainsString('Tenant B', implode(' ', $review->toArray()['notices']));
        $services->changes()->install($review->token, self::ADA, true);
        $this->setWorkspaceStatus('active');
        foreach ($this->sites() as $id) {
            $this->runAsTenant($id, function () use ($id): void {
                $row = $this->container()->get(BlockTypeRepository::class)->findBySlug('shop_tile');
                self::assertSame($id !== self::$tenantBUuid, $row !== null);
            });
        }
    }
}
