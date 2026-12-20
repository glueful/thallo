<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Thallo\Contracts\Themes\ThemeBlockLoss;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Tests\Integration\Themes\InstalledThemes;
use Thallo\Core\Tests\Support\CountingPdoStatement;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\Themes\TemplateBlockLoss;
use Thallo\Render\Themes\ThemeUsage;

/**
 * Which blocks each workspace would lose, under real enforcement. Opt-in, like every retrofit suite:
 * THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class TemplateBlockLossTenancyTest extends RetrofittedTenantTestCase
{
    use InstalledThemes;

    protected function tearDown(): void
    {
        $this->set(self::$tenantBUuid, 'active');
        $this->removeInstalledThemes();
        parent::tearDown();
    }

    public function testEachWorkspaceLosesItsOwnBlocks(): void
    {
        $theme = $this->installed([
            'templates/blocks/losscard.twig' => 'card',
            'templates/blocks/lossnote.twig' => 'note',
        ]);
        $empty = $this->themeDir($this->theme());
        [$a, $b] = [self::$tenantAUuid, self::$tenantBUuid];
        $this->workspace($a, $theme->name, ['losscard', 'lossnote']);
        $this->workspace($b, $theme->name, ['losscard', 'lossother']);
        $this->workspace(self::$defaultTenantUuid, 'default', ['losscard']);
        $this->runAsTenant($a, fn () => (new TemplateRepository($this->connection()))
            ->save($theme->name, 'blocks/lossnote.twig', 'edited', null));
        $loss = $this->container()->get(TemplateBlockLoss::class);
        $usage = $this->container()->get(ThemeUsage::class);

        $onReplace = $loss->onChange($theme->name, $empty, $usage->effects($theme->name, true));
        self::assertEqualsCanonicalizing([$a, $b], array_keys($onReplace));
        self::assertSame(['losscard'], $onReplace[$a], 'its edit of the other stays');
        self::assertSame(['losscard', 'lossnote'], $onReplace[$b], 'it has no such type, and content may have it');

        // A suspended one can come back, and the answer is the same from inside another.
        $this->set($b, 'suspended');
        $onDelete = $this->runAsTenant($a, static fn (): array => $loss
            ->onChange($theme->name, null, $usage->effects($theme->name, false)));
        self::assertEqualsCanonicalizing([$a, $b], array_keys($onDelete));
        self::assertSame(['losscard', 'lossnote'], $onDelete[$a]);
        self::assertSame(['losscard'], $onDelete[$b]);
        $this->set($b, 'active');

        $choosing = $this->container()->get(ThemeBlockLoss::class);
        $ask = fn (string $workspace): array
            => $this->runAsTenant($workspace, static fn (): array => $choosing->onChoosing('default'));
        self::assertSame(['losscard', 'lossnote'], $ask($a));
        self::assertSame(['losscard', 'lossnote'], $ask($b));
        self::assertSame([], $ask(self::$defaultTenantUuid));
    }

    /** Only the edits of the workspaces that lose a block are read: there may be hundreds of others. */
    public function testTheEditsOfTheOthersAreNotRead(): void
    {
        $theme = $this->installed(['templates/blocks/losscard.twig' => 'card'])->name;
        $empty = $this->themeDir($this->theme());
        [$a, $b] = [self::$tenantAUuid, self::$tenantBUuid];
        $this->workspace($a, $theme, ['losscard']);
        $this->workspace($b, 'default', ['losscard']);
        foreach ([$a => 'of A', $b => 'of B'] as $workspace => $source) {
            $this->runAsTenant($workspace, fn () => (new TemplateRepository($this->connection()))
                ->save($theme, 'blocks/losscard.twig', $source, null));
        }
        $usage = $this->container()->get(ThemeUsage::class);
        $of = static fn (array $workspaces): array => $usage->blockEdits([$theme], ['losscard'], $workspaces);
        self::assertSame([$a => [$theme => ['blocks/losscard.twig' => 'of A']]], $of([$a]));
        self::assertEqualsCanonicalizing([$a, $b], array_keys($of([$a, $b])));
        self::assertSame([], $of([]));

        $pdo = $this->connection()->getPDO();
        $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);
        CountingPdoStatement::$sql = [];
        try {
            self::assertSame([], $this->container()->get(TemplateBlockLoss::class)
                ->onChange($theme, $empty, $usage->effects($theme, true)), 'its edit draws it');
            $reads = preg_grep('/v\.source/', CountingPdoStatement::$sql);
        } finally {
            CountingPdoStatement::$sql = null;
            $pdo->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        }
        self::assertCount(1, $reads);
        self::assertStringContainsString('t.tenant_uuid IN (?)', (string) end($reads));
    }

    /** Nobody can look for it there, so its owner would be told of blocks that may be nowhere. */
    public function testABlockWithoutATypeCountsOnlyWhereItCanBeLookedFor(): void
    {
        $theme = $this->installed([
            'templates/blocks/losscard.twig' => 'card',
            'templates/blocks/lossgone.twig' => 'gone',
        ])->name;
        $empty = $this->themeDir($this->theme());
        [$a, $b] = [self::$tenantAUuid, self::$tenantBUuid];
        $this->workspace($a, $theme, []);
        $this->workspace($b, $theme, ['losscard']);
        $usage = $this->container()->get(ThemeUsage::class);
        $ask = fn (): array => $this->container()->get(TemplateBlockLoss::class)
            ->onChange($theme, $empty, $usage->effects($theme, true));

        self::assertEquals([$a => ['losscard', 'lossgone'], $b => ['losscard', 'lossgone']], $ask());
        $this->set($b, 'suspended');
        self::assertEquals([$a => ['losscard', 'lossgone'], $b => ['losscard']], $ask());
    }

    /** @param list<string> $blocks */
    private function workspace(string $tenant, string $theme, array $blocks): void
    {
        $this->runAsTenant($tenant, function () use ($theme, $blocks): void {
            $this->connection()->table('settings')->where(['key' => 'theme'])->delete();
            $this->connection()->table('settings')->insert(['key' => 'theme', 'value' => $theme]);
            $types = $this->container()->get(BlockTypeRepository::class);
            foreach ($blocks as $slug) {
                $types->create(['slug' => $slug, 'label' => $slug, 'schema' => [
                    ['name' => 'title', 'type' => 'string'],
                ]]);
            }
        });
    }

    private function set(string $tenant, string $status): void
    {
        $this->connection()->getPDO()->prepare('UPDATE tenants SET status = ? WHERE uuid = ?')
            ->execute([$status, $tenant]);
    }
}
