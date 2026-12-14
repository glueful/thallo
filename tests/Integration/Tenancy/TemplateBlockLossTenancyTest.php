<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Thallo\Contracts\Themes\ThemeBlockLoss;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Tests\Integration\Themes\InstalledThemes;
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
        self::assertSame(['losscard'], $onReplace[$b]);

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
        self::assertSame(['losscard'], $ask($b));
        self::assertSame([], $ask(self::$defaultTenantUuid));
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
