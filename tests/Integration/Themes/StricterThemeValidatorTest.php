<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Glueful\Cache\CacheStore;
use Psr\Container\ContainerInterface;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\RenderServiceProvider;
use Thallo\Render\RenderThemeValidator;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\Check\ThemeLoadCheck;
use Thallo\Render\Themes\ThemeCard;
use Thallo\Render\Themes\ThemeGallery;

/** A theme that would break the site is not offered, and not served when a workspace chose it. */
final class StricterThemeValidatorTest extends AppTestCase
{
    use ThemeFolders;

    private const BAD_CSS = ".thallo-block-hero { padding: 0 !important; }\n";

    protected function tearDown(): void
    {
        $this->removeThemes();
        self::resetSharedRepositoryConnection();
        self::restoreSharedPermissionProvider();
        parent::tearDown();
    }

    public function testABadSettingsKeyLosesTheCard(): void
    {
        $good = $this->theme();
        $bad = $this->theme(json: ['settings' => ['sidebar' => true]]);

        self::assertContains($good, $this->cards());
        self::assertNotContains($bad, $this->cards());
    }

    public function testABadStylesheetRuleLosesTheCard(): void
    {
        self::assertNotContains($this->theme(['assets/site.css' => self::BAD_CSS]), $this->cards());
    }

    /** One validator and one cache all through: what it remembers goes by the files. */
    public function testFixingTheFileRestoresIt(): void
    {
        $theme = $this->theme(['assets/site.css' => self::BAD_CSS]);
        $css = $this->themeDir($theme) . '/assets/site.css';
        $validator = $this->container()->get(PreviewThemeValidator::class);
        touch($css, time() - 100);
        self::assertFalse($validator->isValidTheme($theme));

        // The same size, so only the time tells them apart.
        $this->put($theme, 'assets/site.css', str_replace('!important', '          ', self::BAD_CSS));
        self::assertTrue($validator->isValidTheme($theme));

        ThemeFixture::write($this->themeDir($theme), $theme, ['settings' => ['sidebar' => true]]);
        self::assertFalse($validator->isValidTheme($theme));
        ThemeFixture::write($this->themeDir($theme), $theme);
        self::assertTrue($validator->isValidTheme($theme));

        unlink($css);
        self::assertFalse($validator->isValidTheme($theme));
    }

    public function testTheAnswerIsRemembered(): void
    {
        $theme = $this->theme(['assets/site.css' => self::BAD_CSS]);
        $dir = $this->themeDir($theme);
        $css = $dir . '/assets/site.css';
        touch($css, time() - 100);
        $cache = $this->container()->get(CacheStore::class);
        $first = (new ThemeLoadCheck($cache))->problems($dir);

        // Other contents that look the same from outside: the answer comes from the cache.
        $stamp = filemtime($css);
        file_put_contents($css, str_replace('!important', '          ', self::BAD_CSS));
        touch($css, (int) $stamp);

        self::assertCount(1, $first);
        self::assertEquals($first, (new ThemeLoadCheck($cache))->problems($dir));
        self::assertSame([], (new ThemeLoadCheck())->problems($dir), 'no cache, no memory');
    }

    public function testACacheThatFailsDoesNotStopTheCheck(): void
    {
        $cache = $this->createStub(CacheStore::class);
        $cache->method('get')->willThrowException(new \RuntimeException('down'));
        $cache->method('set')->willThrowException(new \RuntimeException('down'));

        self::assertSame([], (new ThemeLoadCheck($cache))->problems($this->themeDir($this->theme())));
    }

    public function testAChosenThemeThatNowFailsFallsBackToRenderTheme(): void
    {
        $theme = $this->theme();
        $this->container()->get(SettingsStore::class)->putMany(['theme' => $theme]);
        self::assertSame($theme, RenderServiceProvider::makeActiveThemeSource($this->container())->name());

        $this->put($theme, 'assets/site.css', self::BAD_CSS);

        self::assertSame('default', RenderServiceProvider::makeActiveThemeSource($this->container())->name());
    }

    /** Loud, in boot when a pack needs the theme there, else on the first page. */
    public function testABrokenRenderThemeStillThrows(): void
    {
        $theme = $this->theme(json: ['settings' => ['sidebar' => true]]);
        try {
            self::bootAppWithConfigOverride('render', ['theme' => $theme])->getContainer()->get(ThemeLocator::class);
            self::fail('a broken RENDER_THEME was served');
        } catch (\RuntimeException $e) {
            $cause = $e instanceof ThemeConfigError ? $e : $e->getPrevious();
        }

        self::assertInstanceOf(ThemeConfigError::class, $cause);
        self::assertStringContainsString('unknown setting `settings.sidebar`', $cause->getMessage());
    }

    /** The check is how its owner finds out why the live theme is broken, so it needs no live theme. */
    public function testTheCheckDoesNotNeedAThemeThatLoads(): void
    {
        $theme = $this->theme(json: ['settings' => ['sidebar' => true]]);
        $container = new class ($this->container()) implements ContainerInterface {
            public function __construct(private readonly ContainerInterface $inner)
            {
            }

            public function has(string $id): bool
            {
                return $this->inner->has($id);
            }

            public function get(string $id): mixed
            {
                return $id === ThemeLocator::class
                    ? throw new ThemeConfigError('the live theme is broken')
                    : $this->inner->get($id);
            }
        };

        $result = RenderServiceProvider::makeThemeCheck($container)->check($this->themeDir($theme));

        self::assertCount(1, $result->problems);
    }

    /** The template rules are for themes sent in through the admin, never for a hand-copied one. */
    public function testABadTemplateDoesNotLoseTheCard(): void
    {
        $theme = $this->theme(['templates/index.twig' => "{{ a|raw }}{% include 'nope.twig' %}"]);

        self::assertContains($theme, $this->cards());
        self::assertTrue((new RenderThemeValidator(dirname($this->themeDir($theme))))->isValidTheme($theme));
    }

    /** @return list<string> */
    private function cards(): array
    {
        return array_map(
            static fn (ThemeCard $card): string => $card->toArray()['name'],
            $this->container()->get(ThemeGallery::class)->cards(),
        );
    }
}
