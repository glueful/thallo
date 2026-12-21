<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Setup;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Bootstrap\ConfigurationLoader;
use Glueful\Cache\CacheStore;
use Glueful\Extensions\Contracts\Tenancy\TenantContextRunner;
use Glueful\Routing\RouteCache;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Thallo\Commerce\Shop\ShopPageCache;
use Thallo\Contracts\Layouts\LayoutSurfaceRegistry;
use Thallo\Contracts\Style\StyleArtifactCompiler;
use Thallo\Core\Content\Style\Conversion\SettingsConversion;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Setup\CapabilityAdoption;
use Thallo\Core\Setup\Console\DoctorCommand;
use Thallo\Core\Setup\Console\ProvisionCommand;
use Thallo\Core\Tests\Integration\Themes\ThemeFolders;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\FakeProvisionInstaller;
use Thallo\Render\Http\Middleware\RenderPageCache;
use Thallo\Render\RenderErrorCache;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\ThemeLocator;
use Thallo\Tenancy\System\SystemFlags;

/**
 * A site update runs provision, so a theme the site does not use must not stop it. The command runs
 * from its first check to its exit code, in a project folder of its own. Faked: the installer. Left
 * out: the steps that only warn when they cannot run, most of which write to this repository.
 */
final class ProvisionThemeProblemsTest extends AppTestCase
{
    use ThemeFolders;

    private string $base = '';

    protected function tearDown(): void
    {
        $this->removeThemes();
        if ($this->base !== '') {
            exec('rm -rf ' . escapeshellarg($this->base));
        }
        self::resetSharedRepositoryConnection();
        self::restoreSharedPermissionProvider();
        parent::tearDown();
    }

    public function testProvisionFinishesAndWarnsWhenAnUnusedRenderThemeHasABadSetting(): void
    {
        $bad = $this->theme(json: ['settings' => ['sidebar' => true]]);
        $good = $this->theme();
        $this->container()->get(SettingsStore::class)->putMany(['theme' => $good]);
        $app = self::bootAppWithConfigOverride('render', ['theme' => $bad]);
        self::assertSame($good, $app->getContainer()->get(ThemeLocator::class)->activePaths()['name']);
        $installer = new FakeProvisionInstaller();

        [$exit, $said] = $this->provision($app, $bad, $installer);

        self::assertSame(0, $exit, $said);
        self::assertSame(1, $installer->calls);
        self::assertStringContainsString('Style artifact compiled', $said);
        self::assertStringContainsString('theme-vocabulary: Theme "' . $bad . '"', $said);
        self::assertStringContainsString('unknown setting `settings.sidebar`', $said);
        self::assertStringContainsString('php glueful render:theme:check ' . $bad, $said);
    }

    /** The admin and `php glueful` are how it is put right, so the application starts, with Commerce on too. */
    public function testAThemeInUseThatCannotLoadDoesNotStopTheApplicationFromStarting(): void
    {
        $bad = $this->theme(json: ['settings' => ['sidebar' => true]]);

        $app = self::bootAppWithConfigOverride('render', ['theme' => $bad])->getContainer();

        self::assertNotNull($app->get(LayoutSurfaceRegistry::class)->get('product'), 'sanity: Commerce is on');
        // Built before the request's workspace is known, so they must not load the theme yet either.
        foreach ([ShopPageCache::class, RenderPageCache::class, RenderErrorCache::class] as $cache) {
            self::assertInstanceOf($cache, $app->get($cache));
        }
        $this->expectException(ThemeConfigError::class);
        $app->get(ThemeLocator::class);
    }

    public function testProvisionStillStopsOnABadVocabularyBeforeItTouchesAnything(): void
    {
        $bad = $this->theme(json: ['vocabulary' => []]);
        $installer = new FakeProvisionInstaller();

        [$exit, $said] = $this->provision($this->appContext(), $bad, $installer);

        self::assertSame(1, $exit);
        self::assertSame(0, $installer->calls);
        self::assertStringContainsString('Preflight failed (theme-vocabulary)', $said);
    }

    public function testTheDoctorFailsForTheThemeInUseAndWarnsForAnIdleOne(): void
    {
        $bad = $this->theme(json: ['settings' => ['sidebar' => true]]);
        $store = $this->container()->get(SettingsStore::class);

        $store->putMany(['theme' => $bad]);
        self::assertMatchesRegularExpression('/FAIL \W*theme-vocabulary/u', $this->doctor('default')[1]);

        $store->forget('theme');
        [$exit, $said] = $this->doctor($bad);
        self::assertSame(1, $exit);
        self::assertMatchesRegularExpression('/FAIL \W*theme-vocabulary/u', $said);

        $store->putMany(['theme' => 'default']);
        [$exit, $said] = $this->doctor($bad);
        self::assertSame(0, $exit, $said);
        self::assertMatchesRegularExpression('/OK \W*theme-vocabulary/u', $said);
        self::assertMatchesRegularExpression('/WARN \W*theme-fallback/u', $said);
    }

    public function testAStylesheetThatCannotBeReadIsAWarning(): void
    {
        $theme = $this->theme();
        $this->close($theme, 'assets/site.css');
        $store = $this->container()->get(SettingsStore::class);
        $warns = '/WARN \W*theme-vocabulary [^|]*assets\/site\.css:1 cannot be read/u';

        [$exit, $said] = $this->doctor($theme);
        self::assertSame(0, $exit, $said);
        self::assertMatchesRegularExpression($warns, $said);

        $installer = new FakeProvisionInstaller();
        [$exit, $said] = $this->provision($this->appContext(), $theme, $installer);
        self::assertSame(0, $exit, $said);
        self::assertSame(1, $installer->calls);
        self::assertStringContainsString('theme-vocabulary: Theme "' . $theme . '"', $said);

        $store->putMany(['theme' => $theme]);
        [$exit, $said] = $this->doctor('default');
        self::assertSame(0, $exit, $said);
        self::assertMatchesRegularExpression($warns, $said);

        chmod($this->themeDir($theme) . '/assets/site.css', 0644);
        self::assertMatchesRegularExpression('/OK \W*theme-vocabulary/u', $this->doctor('default')[1]);
    }

    /** Each workspace chooses its own theme, and with none to ask there is no telling. */
    public function testWithWorkspacesOnTheDoctorCannotTellSoItWarns(): void
    {
        $bad = $this->theme(json: ['settings' => ['sidebar' => true]]);
        $this->container()->get(SystemFlags::class)->put('tenancy.enabled', '1');
        try {
            [$exit, $said] = $this->doctor($bad, $this->withWorkspaces([]));
        } finally {
            $this->container()->get(SystemFlags::class)->forget('tenancy.enabled');
        }

        self::assertSame(0, $exit, $said);
        self::assertMatchesRegularExpression('/WARN \W*theme-vocabulary/u', $said);
    }

    /** Each workspace's choice is read in its own context, as the site reads it. */
    public function testWithWorkspacesOnTheDoctorAsksWhatEachHasChosen(): void
    {
        $bad = $this->theme(json: ['settings' => ['sidebar' => true]]);
        $this->container()->get(SystemFlags::class)->put('tenancy.enabled', '1');
        try {
            [$idle, $saidIdle] = $this->doctor($bad, $this->withWorkspaces(['default', 'default']));
            [$used, $saidUsed] = $this->doctor($bad, $this->withWorkspaces(['default', null]));
            [$lost, $saidLost] = $this->doctor($bad, $this->withWorkspaces(['default', new \RuntimeException()]));
        } finally {
            $this->container()->get(SystemFlags::class)->forget('tenancy.enabled');
        }

        self::assertSame(0, $idle, $saidIdle);
        self::assertStringContainsString('No workspace uses it', $saidIdle);
        self::assertSame(1, $used);
        self::assertMatchesRegularExpression('/FAIL \W*theme-vocabulary/u', $saidUsed);
        self::assertSame(0, $lost, $saidLost);
        self::assertMatchesRegularExpression('/WARN \W*theme-vocabulary/u', $saidLost);
        self::assertStringNotContainsString('workspace', $saidLost);
    }

    /** The server may set RENDER_THEME, and the application then leaves the one in `.env` alone. */
    public function testAThemeTheServerNamesFailsTheDoctorAndNotAnUpdate(): void
    {
        $bad = $this->theme(json: ['vocabulary' => []]);
        $_ENV['RENDER_THEME'] = $bad;
        $installer = new FakeProvisionInstaller();
        try {
            [$exit, $said] = $this->doctor('default');
            [$updated, $saidUpdating] = $this->provision($this->appContext(), 'default', $installer);
        } finally {
            unset($_ENV['RENDER_THEME']);
        }

        self::assertSame(1, $exit);
        self::assertStringContainsString("RENDER_THEME={$bad} in the server's environment", $said);
        self::assertSame(0, $updated, $saidUpdating);
        self::assertSame(1, $installer->calls);
        self::assertStringContainsString('theme-vocabulary: Theme "' . $bad . '"', $saidUpdating);
    }

    /**
     * This application with a runner for workspaces that exist only here.
     *
     * @param list<string|\Throwable|null> $themes what each has chosen, or why it cannot be read
     */
    private function withWorkspaces(array $themes): ContainerInterface
    {
        $runner = $this->createStub(TenantContextRunner::class);
        $store = $this->container()->get(SettingsStore::class);
        $each = static function (callable $fn) use ($themes, $store): void {
            foreach ($themes as $i => $theme) {
                if ($theme instanceof \Throwable) {
                    throw $theme;
                }
                $theme === null ? $store->forget('theme') : $store->putMany(['theme' => $theme]);
                $fn("workspace-{$i}");
            }
        };
        $runner->method('forEachTenant')->willReturnCallback($each);
        return new class ($this->container(), $runner) implements ContainerInterface {
            public function __construct(
                private readonly ContainerInterface $real,
                private readonly TenantContextRunner $runner,
            ) {
            }

            public function get(string $id): mixed
            {
                return $id === TenantContextRunner::class ? $this->runner : $this->real->get($id);
            }

            public function has(string $id): bool
            {
                return $id === TenantContextRunner::class || $this->real->has($id);
            }
        };
    }

    /** @return array{int, string} */
    private function provision(ApplicationContext $app, string $theme, FakeProvisionInstaller $installer): array
    {
        $project = $this->project($theme);
        $real = $app->getContainer();
        $container = new class ($real, $project) implements ContainerInterface {
            private const REAL = [
                CapabilityAdoption::class, SettingsConversion::class, StyleArtifactCompiler::class,
                RouteCache::class, CacheStore::class,
            ];

            public function __construct(
                private readonly ContainerInterface $real,
                private readonly ApplicationContext $project,
            ) {
            }

            public function get(string $id): mixed
            {
                return match (true) {
                    $id === ApplicationContext::class => $this->project,
                    in_array($id, self::REAL, true) => $this->real->get($id),
                    default => throw new \RuntimeException("left out of this test: {$id}"),
                };
            }

            public function has(string $id): bool
            {
                return $this->real->has($id);
            }
        };
        return $this->execute(new ProvisionCommand($container, $project, null, $installer));
    }

    /** @return array{int, string} */
    private function doctor(string $renderTheme, ?ContainerInterface $container = null): array
    {
        return $this->execute(new DoctorCommand($container ?? $this->container(), $this->project($renderTheme)));
    }

    /** @return array{int, string} the exit code, and what was printed on one line */
    private function execute(ProvisionCommand|DoctorCommand $command): array
    {
        $tester = new CommandTester($command);
        $exit = $tester->execute([], ['interactive' => false]);
        return [$exit, (string) preg_replace('/\s+/', ' ', $tester->getDisplay())];
    }

    /** A project folder with its own .env, the test database, and this repository's themes. */
    private function project(string $renderTheme): ApplicationContext
    {
        if ($this->base === '') {
            $this->base = sys_get_temp_dir() . '/thallo-provision-theme-' . bin2hex(random_bytes(4));
            mkdir($this->base . '/storage', 0755, true);
            mkdir($this->base . '/config');
            symlink($this->appContext()->getBasePath() . '/themes', $this->base . '/themes');
        }
        $env = ['APP_ENV=testing', 'DB_DRIVER=pgsql', "RENDER_THEME={$renderTheme}"];
        $database = [
            'HOST' => '127.0.0.1', 'PORT' => '5432', 'DATABASE' => 'app_test',
            'USERNAME' => 'postgres', 'PASSWORD' => '', 'SCHEMA' => 'public',
        ];
        foreach ($database as $key => $default) {
            $env[] = "DB_PGSQL_{$key}=" . (string) env("DB_PGSQL_{$key}", $default);
        }
        file_put_contents($this->base . '/.env', implode("\n", $env) . "\n");
        $context = new ApplicationContext($this->base);
        $context->setConfigLoader(new ConfigurationLoader($this->base, 'testing'));
        return $context;
    }
}
