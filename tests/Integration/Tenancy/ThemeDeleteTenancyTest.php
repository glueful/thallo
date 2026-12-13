<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Thallo\Core\Tests\Integration\ThemeDeletion\DeletedThemes;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Render\Themes\ThemeChangeRefused;

/**
 * Deleting a theme with workspaces on, under real enforcement. Opt-in, like every retrofit suite:
 * THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class ThemeDeleteTenancyTest extends RetrofittedTenantTestCase
{
    use DeletedThemes;

    protected function tearDown(): void
    {
        $this->set(self::$tenantBUuid, 'active');
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    public function testAnActiveWorkspaceThatUsesItIsNamed(): void
    {
        $name = $this->installNamed('one')->name;
        $this->choice(self::$tenantBUuid, $name);
        // From inside another workspace, as the admin asks.
        $this->runAsTenant(self::$tenantAUuid, function () use ($name): void {
            $review = $this->deleteReview($name);
            $e = $this->refusal(
                ThemeChangeRefused::IN_USE,
                fn () => $this->services()->changes()->delete($review->token, self::ADA),
            );
            self::assertSame(['It is the chosen theme of "Tenant B".'], $e->list);
        });
        self::assertSame('one', $this->homeOf($name));
    }

    public function testASuspendedWorkspaceIsWarnedAboutNotRefused(): void
    {
        $name = $this->installNamed('one')->name;
        $this->choice(self::$tenantBUuid, $name);
        $this->set(self::$tenantBUuid, 'suspended');
        $review = $this->deleteReview($name);
        self::assertTrue($review->installable());
        self::assertSame(
            ['"Tenant B" is not active now and uses this theme. Once it is active again, its visitors will see '
                . '"default".'],
            $review->toArray()['notices'],
        );
        $this->set(self::$tenantBUuid, 'active');
        $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->delete($review->token, self::ADA),
        );

        $this->set(self::$tenantBUuid, 'suspended');
        $this->delete($name);
        // At once: that its choice was looked at does not count as reading the theme.
        $this->assertNothingLeft($name);
        $this->set(self::$tenantBUuid, 'active');
        self::assertSame('default', $this->services()->usage()->inEffect($name));
    }

    public function testEveryWorkspacesOverridesAreSwitchedOff(): void
    {
        $name = $this->copiedByHand('one');
        $other = $this->copiedByHand('other');
        foreach ([self::$tenantAUuid => 'a.twig', self::$tenantBUuid => 'b.twig'] as $tenant => $path) {
            $this->runAsTenant((string) $tenant, function () use ($name, $other, $path): void {
                $this->edit($name, $path, 'edited');
                $this->edit($other, $path, 'stays');
            });
        }
        $this->set(self::$tenantBUuid, 'suspended');
        $edits = fn (string $theme): array => $this->connection()->getPDO()
            ->query("SELECT path || '/' || active::text FROM render_templates WHERE theme = '{$theme}' ORDER BY path")
            ->fetchAll(\PDO::FETCH_COLUMN);
        $versions = fn (): int => (int) $this->connection()->getPDO()
            ->query('SELECT count(*) FROM render_template_versions')->fetchColumn();
        $before = $versions();

        $review = $this->deleteReview($name);
        self::assertCount(2, $review->toArray()['overridden']);
        $this->runAsTenant(
            self::$tenantAUuid,
            fn () => $this->services()->changes()->delete($review->token, self::ADA),
        );
        self::assertSame(['a.twig/false', 'b.twig/false'], $edits($name));
        self::assertSame(['a.twig/true', 'b.twig/true'], $edits($other));
        self::assertSame($before, $versions());
        $this->assertNothingLeft($name);
    }

    private function choice(string $tenant, string $theme): void
    {
        $this->runAsTenant($tenant, function () use ($theme): void {
            $this->connection()->table('settings')->where(['key' => 'theme'])->delete();
            $this->connection()->table('settings')->insert(['key' => 'theme', 'value' => $theme]);
        });
    }

    private function set(string $tenant, string $status): void
    {
        $this->connection()->getPDO()->prepare('UPDATE tenants SET status = ? WHERE uuid = ?')
            ->execute([$status, $tenant]);
    }
}
