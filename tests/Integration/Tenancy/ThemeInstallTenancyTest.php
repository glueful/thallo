<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Events\EventService;
use Thallo\Contracts\Themes\ThemeFilesChanged;
use Thallo\Core\Tests\Integration\ThemeChanges\ReviewedThemes;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeChangeRefused;

/**
 * Installing a theme, and replacing it, with workspaces on, under real enforcement. Opt-in, like every retrofit suite:
 * THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class ThemeInstallTenancyTest extends RetrofittedTenantTestCase
{
    use ReviewedThemes;

    protected function tearDown(): void
    {
        $this->set(self::$tenantBUuid, 'active');
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    /** It is live nowhere now, and would be as soon as that workspace is active again. */
    public function testASuspendedWorkspacesChoiceReservesTheName(): void
    {
        $name = $this->free();
        $this->runAsTenant(self::$tenantBUuid, fn () => $this->connection()->table('settings')
            ->insert(['key' => 'theme', 'value' => $name]));
        $this->set(self::$tenantBUuid, 'suspended');
        $services = $this->services();

        $review = $services->reviews()->install($this->upload(), self::ADA, $name);
        $e = $this->refusal(
            ThemeChangeRefused::LIVE,
            fn () => $services->changes()->install($review->token, self::ADA, false),
        );
        self::assertSame(['"Tenant B" (not active now)'], $e->list);
        self::assertNull($this->container()->get(ThemeResolver::class)->resolve($name));

        $source = $this->theme();
        $copy = $services->reviews()->duplicate($source, self::ADA, $name);
        $this->refusal(
            ThemeChangeRefused::LIVE,
            fn () => $services->changes()->duplicate($copy->token, self::ADA, false),
        );
        self::assertDirectoryDoesNotExist($this->themeDir($name));

        // From inside another workspace, as the admin asks.
        $theme = $this->runAsTenant(
            self::$tenantAUuid,
            fn () => $services->changes()->install($review->token, self::ADA, true),
        );
        self::assertSame($name, $theme->name);
    }

    public function testEveryWorkspaceThatGoesLiveIsSaid(): void
    {
        $name = $this->free();
        foreach ([self::$tenantAUuid, self::$tenantBUuid] as $tenant) {
            $this->runAsTenant($tenant, function () use ($name): void {
                $this->connection()->table('settings')->where(['key' => 'theme'])->delete();
                $this->connection()->table('settings')->insert(['key' => 'theme', 'value' => $name]);
            });
        }
        $told = [];
        $this->container()->get(EventService::class)->addListener(
            ThemeFilesChanged::class,
            static function (ThemeFilesChanged $e) use (&$told): void {
                $told = $e->liveOn;
            },
        );
        $services = $this->services();
        $review = $services->reviews()->install($this->upload(), self::ADA, $name);
        $e = $this->refusal(
            ThemeChangeRefused::LIVE,
            fn () => $services->changes()->install($review->token, self::ADA, false),
        );
        self::assertEqualsCanonicalizing(['"Tenant A"', '"Tenant B"'], $e->list);
        $services->changes()->install($review->token, self::ADA, true);
        self::assertEqualsCanonicalizing([self::$tenantAUuid, self::$tenantBUuid], $told);
    }

    /** Both have the theme, and only one an edit that the next version cannot draw. */
    public function testReplacingNamesEachWorkspaceAndTheOneWhoseEditStandsInTheWay(): void
    {
        $services = $this->services();
        $name = $this->free();
        $files = ['templates/partials/card.twig' => 'card'];
        $review = $services->reviews()->install($this->upload($files), self::ADA, $name);
        $services->changes()->install($review->token, self::ADA, false);
        foreach ([self::$tenantAUuid, self::$tenantBUuid] as $tenant) {
            $this->runAsTenant($tenant, function () use ($name): void {
                $this->connection()->table('settings')->where(['key' => 'theme'])->delete();
                $this->connection()->table('settings')->insert(['key' => 'theme', 'value' => $name]);
            });
        }
        $this->runAsTenant(
            self::$tenantBUuid,
            fn () => $this->edit($name, 'entry/page.twig', "{% include 'partials/card.twig' %}"),
        );
        $this->set(self::$tenantBUuid, 'suspended');

        $review = $services->reviews()->replace($this->upload(), self::ADA, $name);
        $confirm = function (bool $live) use (&$review, $services) {
            return $services->changes()->replace($review->token, self::ADA, $live);
        };
        $e = $this->refusal(ThemeChangeRefused::LIVE, fn () => $confirm(false));
        self::assertEqualsCanonicalizing(['"Tenant A"', '"Tenant B" (not active now)'], $e->list);
        $e = $this->refusal(ThemeChangeRefused::CONFLICT, fn () => $confirm(true));
        self::assertCount(1, $e->list);
        self::assertStringContainsString('(in "Tenant B" (not active now))', $e->list[0]);

        $review = $services->reviews()->replace($this->upload($files), self::ADA, $name);
        $this->runAsTenant(self::$tenantAUuid, fn () => $confirm(true));
        $review = $services->reviews()->restore($name, self::ADA);
        $this->refusal(
            ThemeChangeRefused::LIVE,
            fn () => $services->changes()->restore($review->token, self::ADA, false),
        );
        $services->changes()->restore($review->token, self::ADA, true);
        self::assertNotNull($this->container()->get(ThemeResolver::class)->previous($name));
    }

    private function set(string $tenant, string $status): void
    {
        $this->connection()->getPDO()->prepare('UPDATE tenants SET status = ? WHERE uuid = ?')
            ->execute([$status, $tenant]);
    }
}
