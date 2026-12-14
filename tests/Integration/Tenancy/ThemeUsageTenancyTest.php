<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Themes\ThemeChangeAuthority;
use Thallo\Core\Tests\Support\Rbac\GrantsPermissions;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeUsage;
use Thallo\Render\Themes\WorkspaceUse;
use Thallo\Tenancy\System\SystemFlags;

/**
 * Who uses a theme with workspaces on, under real enforcement: every workspace there is, whichever one
 * asks. Opt-in, like every retrofit suite: THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class ThemeUsageTenancyTest extends RetrofittedTenantTestCase
{
    use GrantsPermissions;

    protected function tearDown(): void
    {
        $this->scrubGrants();
        $this->set(self::$tenantBUuid, 'active', null);
        parent::tearDown();
    }

    public function testASuspendedWorkspaceCounts(): void
    {
        $this->choose(self::$tenantAUuid, 'birch');
        $this->choose(self::$tenantBUuid, 'Aurora');
        $usage = $this->container()->get(ThemeUsage::class);
        $b = static fn (bool $active): array => [[self::$tenantBUuid, 'Tenant B', $active, true, false]];

        self::assertSame($b(true), self::facts($usage->of('aurora')));
        $this->set(self::$tenantBUuid, 'suspended', null);
        self::assertSame($b(false), self::facts($usage->of('aurora')));
        $this->set(self::$tenantBUuid, 'deleted', gmdate('Y-m-d H:i:s'));
        self::assertSame($b(false), self::facts($usage->of('aurora')), 'it can be restored');

        $this->set(self::$tenantBUuid, 'active', gmdate('Y-m-d H:i:s'));
        self::assertSame($b(false), self::facts($usage->of('aurora')), 'nobody can visit it');

        $effects = $usage->effects('aurora', true);
        self::assertSame($b(false), self::facts(array_column($effects, 'workspace')));
        self::assertSame(['default', 'aurora'], [$effects[0]->before, $effects[0]->after]);

        $this->set(self::$tenantBUuid, 'purging', gmdate('Y-m-d H:i:s'));
        self::assertSame([], $usage->of('aurora'), 'it cannot come back');
        self::assertSame([], $usage->effects('aurora', true));
    }

    /** The one with no choice, the suspended one, and the one whose choice does not work. */
    public function testEveryWorkspaceThatFollowsRenderThemeIsLiveOnIt(): void
    {
        $this->choose(self::$tenantAUuid, 'no-such-theme');
        $this->choose(self::$tenantBUuid, null);
        $this->set(self::$tenantBUuid, 'suspended', null);
        $usage = $this->usage('aurora');

        self::assertSame([], $usage->of('aurora'), 'it is not there, so nobody is live on it');
        $live = array_map(
            static fn (object $effect): array => [$effect->workspace->uuid, $effect->before, $effect->after],
            $usage->effects('aurora', true),
        );
        self::assertEqualsCanonicalizing([
            [self::$defaultTenantUuid, 'default', 'aurora'],
            [self::$tenantAUuid, 'default', 'aurora'],
            [self::$tenantBUuid, 'default', 'aurora'],
        ], $live);

        $this->choose(self::$tenantAUuid, 'default');
        self::assertCount(2, $usage->effects('aurora', true));
        self::assertCount(1, array_filter($usage->of('default'), static fn (WorkspaceUse $use): bool => $use->chose));
    }

    public function testTheAnswerIsTheSameFromInsideAWorkspace(): void
    {
        $this->choose(self::$tenantAUuid, 'aurora');
        $this->choose(self::$tenantBUuid, 'aurora');
        $usage = $this->container()->get(ThemeUsage::class);

        $inside = $this->runAsTenant(self::$tenantAUuid, static fn (): array => $usage->of('aurora'));
        self::assertCount(2, $inside);
        self::assertEquals($usage->of('aurora'), $inside);
    }

    public function testOverridesAreListedPerWorkspace(): void
    {
        $a = $this->override(self::$tenantAUuid, 'aurora', 'a');
        $this->override(self::$tenantBUuid, 'aurora', 'never shown');
        $this->runAsTenant(self::$tenantBUuid, fn () => (new TemplateRepository($this->connection()))
            ->deactivate('aurora', 'page.twig'));
        $b = $this->override(self::$tenantBUuid, 'Aurora', 'b');
        $this->override(self::$tenantBUuid, 'birch', 'of another theme');
        $this->set(self::$tenantBUuid, 'suspended', null);
        $usage = $this->container()->get(ThemeUsage::class);

        $overrides = $usage->overrides('aurora');
        ksort($overrides);
        $expected = [self::$tenantAUuid => ['page.twig' => $a], self::$tenantBUuid => ['page.twig' => $b]];
        ksort($expected);
        self::assertSame($expected, $overrides);
        self::assertSame(['page.twig' => 'a'], $usage->overrideSources('aurora', self::$tenantAUuid));
        self::assertSame(['page.twig' => 'b'], $this->runAsTenant(
            self::$tenantAUuid,
            static fn (): array => $usage->overrideSources('aurora', self::$tenantBUuid),
        ));
        self::assertSame([], $usage->overrideSources('aurora', self::$defaultTenantUuid));
        self::assertSame([], $usage->overrideSources('aurora', ''));
    }

    /** Workspaces were on and are off again: the tables still say whose a row is, and there is one site. */
    public function testWithWorkspacesOffAgainThereIsOneSite(): void
    {
        $this->choose(self::$defaultTenantUuid, 'aurora');
        $override = $this->override(self::$defaultTenantUuid, 'aurora', 'mine');
        $this->container()->get(SystemFlags::class)->put('tenancy.enabled', '0');
        $usage = $this->container()->get(ThemeUsage::class);

        self::assertSame([[null, null, true, true, false]], self::facts($usage->of('aurora')));
        self::assertSame(['' => ['page.twig' => $override]], $usage->overrides('aurora'));
        self::assertSame(['page.twig' => 'mine'], $usage->overrideSources('aurora', ''));
    }

    public function testAccessAnyDecidesWithWorkspacesOn(): void
    {
        $with = $this->userWith('theme-changer', ['templates.manage', 'tenancy.access_any']);
        $without = $this->userWith('theme-editor', ['templates.manage']);
        $authority = $this->container()->get(ThemeChangeAuthority::class);

        self::assertTrue($authority->allows($this->requestAs($with)));
        self::assertFalse($authority->allows($this->requestAs($without)));
        self::assertFalse($authority->allows($this->requestAs(null)));

        $this->container()->get(SystemFlags::class)->put('tenancy.enabled', '0');
        self::assertTrue($authority->allows($this->requestAs($without)), 'nothing is shared');
    }

    /** Until they are off, the workspaces share the themes, also when switching them off has failed. */
    public function testAccessAnyDecidesWhileWorkspacesAreBeingSwitchedOff(): void
    {
        $with = $this->userWith('theme-changer', ['templates.manage', 'tenancy.access_any']);
        $without = $this->userWith('theme-editor', ['templates.manage']);
        $authority = $this->container()->get(ThemeChangeAuthority::class);
        $flags = $this->container()->get(SystemFlags::class);
        $flags->put('tenancy.enable_step', 'disabling');
        $flags->put('tenancy.retrofit_active', '1');
        try {
            self::assertFalse($flags->enforcementActive());
            self::assertTrue($authority->allows($this->requestAs($with)));
            self::assertFalse($authority->allows($this->requestAs($without)));

            // Another process ends it, past what this one remembers.
            self::assertTrue($flags->tenancyEnabled());
            $this->connection()->getPDO()->exec(
                "UPDATE thallo_system_flags SET value = '0' WHERE key = 'tenancy.enabled'",
            );
            self::assertTrue($authority->allows($this->requestAs($without)));
        } finally {
            $flags->forget('tenancy.retrofit_active');
        }
    }

    /** @param list<WorkspaceUse> $uses @return list<array{?string, ?string, bool, bool, bool}> */
    private static function facts(array $uses): array
    {
        return array_map(
            static fn (WorkspaceUse $use): array => [$use->uuid, $use->name, $use->active, $use->chose, $use->live],
            $uses,
        );
    }

    private function usage(string $renderTheme): ThemeUsage
    {
        return new ThemeUsage(
            $this->connection(),
            $this->container()->get(SystemFlags::class),
            $this->container()->get(PreviewThemeValidator::class),
            $this->container()->get(ThemeResolver::class),
            $renderTheme,
        );
    }

    private function choose(string $tenant, ?string $theme): void
    {
        $this->runAsTenant($tenant, function () use ($theme): void {
            $this->connection()->table('settings')->where(['key' => 'theme'])->delete();
            if ($theme !== null) {
                $this->connection()->table('settings')->insert(['key' => 'theme', 'value' => $theme]);
            }
        });
    }

    private function override(string $tenant, string $theme, string $source): string
    {
        return $this->runAsTenant($tenant, fn (): string => (new TemplateRepository($this->connection()))
            ->save($theme, 'page.twig', $source, null)['version_uuid']);
    }

    private function set(string $tenant, string $status, ?string $deletedAt): void
    {
        $this->connection()->getPDO()->prepare('UPDATE tenants SET status = ?, deleted_at = ? WHERE uuid = ?')
            ->execute([$status, $deletedAt, $tenant]);
    }
}
