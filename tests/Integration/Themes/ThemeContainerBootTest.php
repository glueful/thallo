<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Glueful\Application;
use Glueful\Bootstrap\ApplicationContext;
use Glueful\Cache\CacheStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\ActiveThemeSource;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\TwigFactory;

/**
 * The theme services need each other, so whichever a request asks for first has to build the rest.
 * Each is asked for first in an application of its own, with a theme chosen on the Appearance page.
 */
final class ThemeContainerBootTest extends AppTestCase
{
    use ThemeFolders;

    private string $theme;

    protected function setUp(): void
    {
        parent::setUp();
        $this->theme = $this->theme(['templates/index.twig' => 'home of the chosen theme']);
        $this->container()->get(SettingsStore::class)->putMany(['theme' => $this->theme]);
    }

    protected function tearDown(): void
    {
        $this->removeThemes();
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        self::resetSharedRepositoryConnection();
        self::restoreSharedPermissionProvider();
        parent::tearDown();
    }

    /** @return iterable<string, array{class-string}> */
    public static function entryPoints(): iterable
    {
        yield 'ActiveThemeSource' => [ActiveThemeSource::class];
        yield 'PreviewThemeValidator' => [PreviewThemeValidator::class];
        yield 'ThemeLocator' => [ThemeLocator::class];
        yield 'TemplateLinter' => [TemplateLinter::class];
        yield 'ThemeCheck' => [ThemeCheck::class];
        yield 'TwigFactory' => [TwigFactory::class];
        yield 'ThemeGallery' => [ThemeGallery::class];
    }

    /** @param class-string $service */
    #[DataProvider('entryPoints')]
    public function testEveryThemeServiceResolvesWithANonDefaultThemeChosen(string $service): void
    {
        $container = self::boot()->getContainer();

        self::assertInstanceOf($service, $container->get($service));
        self::assertSame($this->theme, $container->get(ThemeLocator::class)->activePaths()['name']);
        self::assertTrue($container->get(ThemeCheck::class)->check($this->themeDir($this->theme))->passes());
    }

    public function testTheHomePageRendersWithIt(): void
    {
        $response = (new Application(self::boot()))->handle(Request::create('/', 'GET'));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('home of the chosen theme', (string) $response->getContent());
    }

    private static function boot(): ApplicationContext
    {
        return self::bootAppWithConfigOverride('render', ['theme' => 'default']);
    }
}
