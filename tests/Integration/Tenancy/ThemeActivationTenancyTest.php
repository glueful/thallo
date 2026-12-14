<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Http\DTOs\UpdateGeneralSettingsData;
use Thallo\Core\Tests\Integration\Themes\ThemeFolders;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\Themes\OverrideCheck;
use Thallo\Render\Themes\OverrideConflict;
use Thallo\Contracts\Themes\ThemeActivationCheck;
use Thallo\Render\Themes\ThemeUsage;

/**
 * A theme is shared, and what was edited for it in the Theme editor is each workspace's own. Opt-in,
 * like every retrofit suite: THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class ThemeActivationTenancyTest extends RetrofittedTenantTestCase
{
    use ThemeFolders;

    protected function tearDown(): void
    {
        $this->removeThemes();
        $this->suspendB(false);
        parent::tearDown();
    }

    public function testOnlyThisWorkspacesOverridesDecideItsActivation(): void
    {
        $theme = $this->theme();
        $this->edit(self::$tenantBUuid, $theme);

        $a = $this->activate(self::$tenantAUuid, $theme);
        self::assertSame(200, $a->getStatusCode(), (string) $a->getContent());
        $b = $this->activate(self::$tenantBUuid, $theme);
        self::assertSame(422, $b->getStatusCode());
        self::assertStringContainsString('partials/gone.twig', (string) $b->getContent());

        self::assertSame([$theme, null], [$this->choice(self::$tenantAUuid), $this->choice(self::$tenantBUuid)]);
    }

    /** One theme, and each workspace on its own terms: the suspended one too. */
    public function testConflictsAreListedPerWorkspace(): void
    {
        $theme = $this->theme();
        $this->activate(self::$tenantBUuid, $theme);
        $this->edit(self::$tenantAUuid, $theme);
        $this->edit(self::$tenantBUuid, $theme);
        $this->suspendB(true);
        $check = $this->container()->get(ThemeActivationCheck::class);
        self::assertInstanceOf(OverrideCheck::class, $check);

        $conflicts = array_map(
            static fn (OverrideConflict $c): array => [$c->workspace->name, $c->problem->file, $c->refuses],
            $check->against(
                $this->themeDir($theme),
                $theme,
                $this->container()->get(ThemeUsage::class)->effects($theme, true),
            ),
        );
        self::assertEqualsCanonicalizing(
            [['Tenant A', 'index.twig', false], ['Tenant B', 'index.twig', true]],
            $conflicts,
        );
    }

    private function activate(string $tenant, string $theme): Response
    {
        return $this->runAsTenant($tenant, fn (): Response => $this->container()
            ->get(GeneralSettingsController::class)
            ->update(new UpdateGeneralSettingsData(theme: $theme)));
    }

    private function edit(string $tenant, string $theme): void
    {
        $this->runAsTenant($tenant, fn (): array => (new TemplateRepository($this->connection()))
            ->save($theme, 'index.twig', "{% include 'partials/gone.twig' %}", null));
    }

    private function choice(string $tenant): ?string
    {
        $row = $this->runAsTenant(
            $tenant,
            fn (): mixed => $this->connection()->table('settings')->where(['key' => 'theme'])->first(),
        );
        return $row === null ? null : (string) ((array) $row)['value'];
    }

    private function suspendB(bool $suspended): void
    {
        $this->connection()->getPDO()->prepare('UPDATE tenants SET status = ? WHERE uuid = ?')
            ->execute([$suspended ? 'suspended' : 'active', self::$tenantBUuid]);
    }
}
