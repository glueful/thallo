<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Bootstrap\ConfigurationLoader;
use Symfony\Component\Console\Tester\CommandTester;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Setup\Console\DoctorCommand;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;

/** The doctor asks each workspace which theme it has chosen, so it knows whether one uses RENDER_THEME. */
final class DoctorWorkspaceThemesTest extends RetrofittedTenantTestCase
{
    private string $base = '';

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
        parent::tearDown();
    }

    public function testABrokenRenderThemeFailsOnlyWhileAWorkspaceUsesIt(): void
    {
        $this->base = sys_get_temp_dir() . '/thallo-doctor-workspaces-' . bin2hex(random_bytes(4));
        mkdir($this->base . '/storage', 0755, true);
        mkdir($this->base . '/config');
        ThemeFixture::write($this->base . '/themes/bad', 'bad', ['settings' => ['sidebar' => true]]);
        $tenants = [self::$defaultTenantUuid, self::$tenantAUuid, self::$tenantBUuid];

        foreach ($tenants as $tenant) {
            $this->choose($tenant, 'default');
        }
        [$exit, $said] = $this->doctor();
        self::assertMatchesRegularExpression('/WARN \W*theme-vocabulary/u', $said);
        self::assertStringContainsString('No workspace uses it', $said);
        self::assertSame(0, $exit, $said);

        $this->choose(self::$tenantBUuid, null);
        [$exit, $said] = $this->doctor();
        self::assertSame(1, $exit);
        self::assertMatchesRegularExpression('/FAIL \W*theme-vocabulary/u', $said);
        self::assertStringContainsString('used by 1 workspace', $said);

        // Nothing one workspace chose is left for the next reader.
        self::assertNull($this->runAsTenant(self::$tenantBUuid, fn (): ?string => $this->store()->get('theme')));
    }

    private function choose(string $tenant, ?string $theme): void
    {
        $this->runAsTenant($tenant, function () use ($theme): void {
            $this->store()->clearCache();
            $theme === null ? $this->store()->forget('theme') : $this->store()->putMany(['theme' => $theme]);
        });
        $this->store()->clearCache();
    }

    private function store(): SettingsStore
    {
        return $this->container()->get(SettingsStore::class);
    }

    /** @return array{int, string} the exit code, and what was printed on one line */
    private function doctor(): array
    {
        $env = ['APP_ENV=testing', 'DB_DRIVER=pgsql', 'RENDER_THEME=bad'];
        foreach (['HOST', 'PORT', 'DATABASE', 'USERNAME', 'PASSWORD', 'SCHEMA'] as $key) {
            $env[] = "DB_PGSQL_{$key}=" . (string) env("DB_PGSQL_{$key}", '');
        }
        file_put_contents($this->base . '/.env', implode("\n", $env) . "\n");
        $context = new ApplicationContext($this->base);
        $context->setConfigLoader(new ConfigurationLoader($this->base, 'testing'));
        $tester = new CommandTester(new DoctorCommand($this->container(), $context));
        $exit = $tester->execute([], ['interactive' => false]);
        return [$exit, (string) preg_replace('/\s+/', ' ', $tester->getDisplay())];
    }
}
