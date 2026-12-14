<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Glueful\Application;
use Glueful\Cache\CacheStore;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Settings\ThemeSettingProvider;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\ActiveThemeSource;
use Thallo\Render\RenderServiceProvider;
use Thallo\Render\RenderThemeValidator;
use Thallo\Render\Templates\ThemeCloner;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeLoadCheck;
use Thallo\Render\Themes\Check\ThemeProblem;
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

    /** One validator and one cache all through: what it remembers goes by what the files say. */
    public function testFixingTheFileRestoresIt(): void
    {
        $theme = $this->theme(['assets/site.css' => self::BAD_CSS]);
        $css = $this->themeDir($theme) . '/assets/site.css';
        $stamp = (int) filemtime($css);
        $validator = $this->container()->get(PreviewThemeValidator::class);
        self::assertFalse($validator->isValidTheme($theme));

        // The same size and the same time, as two edits in one second leave them.
        $this->put($theme, 'assets/site.css', str_replace('!important', '          ', self::BAD_CSS));
        touch($css, $stamp);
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
        $dir = $this->themeDir($this->theme(['assets/site.css' => self::BAD_CSS]));
        $kept = [];
        $cache = $this->createStub(CacheStore::class);
        $cache->method('get')->willReturnCallback(static function (string $key) use (&$kept): mixed {
            return $kept[$key] ?? null;
        });
        $cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$kept): bool {
            $kept[$key] = $value;
            return true;
        });
        $check = new ThemeLoadCheck($cache);
        $first = $check->problems($dir);

        self::assertCount(1, $first);
        self::assertEquals($first, $check->problems($dir));
        self::assertCount(1, $kept);
        self::assertStringStartsWith('theme:loads:', (string) array_key_first($kept));

        // An answer that could only have come from the cache.
        $kept = array_map(static fn (): array => [], $kept);
        self::assertSame([], $check->problems($dir));
        self::assertSame([], $check->problems($dir, styles: false));
        self::assertCount(2, $kept, 'the two questions share no answer');
    }

    public function testACacheThatFailsDoesNotStopTheCheck(): void
    {
        $cache = $this->createStub(CacheStore::class);
        $cache->method('get')->willThrowException(new \RuntimeException('down'));
        $cache->method('set')->willThrowException(new \RuntimeException('down'));

        self::assertSame([], (new ThemeLoadCheck($cache))->problems($this->themeDir($this->theme())));
    }

    /** An unreachable Redis refuses when it is asked for, before anything is read from it. */
    public function testACacheThatCannotBeBuiltDoesNotStopTheValidator(): void
    {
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
                return match ($id) {
                    CacheStore::class => throw new \RuntimeException('Redis connection error'),
                    ThemeLoadCheck::class => RenderServiceProvider::makeThemeLoadCheck($this),
                    default => $this->inner->get($id),
                };
            }
        };
        $validator = RenderServiceProvider::makeRenderThemeValidator($container);

        self::assertTrue($validator->isValidTheme($this->theme()));
        self::assertFalse($validator->isValidTheme($this->theme(json: ['settings' => ['sidebar' => true]])));
    }

    /** A folder can be checked under another name than its own, and each keeps its own answer. */
    public function testTheMessagesUseTheNameTheCheckIsGiven(): void
    {
        $kept = [];
        $cache = $this->createStub(CacheStore::class);
        $cache->method('get')->willReturnCallback(static function (string $key) use (&$kept): mixed {
            return $kept[$key] ?? null;
        });
        $cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$kept): bool {
            $kept[$key] = $value;
            return true;
        });
        $theme = $this->theme(json: ['settings' => ['sidebar' => true], 'vocabulary' => []]);
        $dir = $this->themeDir($theme);
        $check = new ThemeLoadCheck($cache);
        $said = static fn (?string $name): string => implode("\n", array_map(
            static fn (ThemeProblem $p): string => $p->message,
            $check->problems($dir, name: $name),
        ));
        foreach (['aurora', 'borealis', 'aurora'] as $name) {
            self::assertSame(2, substr_count(strtolower($said($name)), "theme \"{$name}\""), $said($name));
            self::assertStringNotContainsString($theme, $said($name));
        }
        self::assertSame(2, substr_count(strtolower($said(null)), "theme \"{$theme}\""));
        self::assertCount(3, $kept);
        self::assertStringContainsString(
            '"aurora"',
            $this->container()->get(ThemeCheck::class)->check($dir, 'aurora')->problems[0]->message,
        );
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

    /**
     * A theme that links its own CSS, with a rule the stylesheet build refuses. Only the page cache's
     * key and theme_stylesheet_url() run that build, so with the cache off the site serves it.
     */
    public function testWithThePageCacheOffAThemeThatLinksItsOwnCssKeepsItsCard(): void
    {
        $theme = $this->selfLinkingTheme();
        $this->container()->get(SettingsStore::class)->putMany(['theme' => $theme]);

        $off = self::bootAppWithConfigOverride('render', ['theme' => 'default', 'cache_enabled' => false]);
        self::assertNotNull($off->getContainer()->get(ThemeGallery::class)->card($theme));
        $response = (new Application($off))->handle(Request::create('/', 'GET'));
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('a home of its own', (string) $response->getContent());

        $on = self::bootAppWithConfigOverride('render', ['theme' => 'default', 'cache_enabled' => true]);
        self::assertNull($on->getContainer()->get(ThemeGallery::class)->card($theme));
        $response = (new Application($on))->handle(Request::create('/', 'GET'));
        self::assertSame(200, $response->getStatusCode());
        self::assertStringNotContainsString('a home of its own', (string) $response->getContent());
        self::assertFalse($on->getContainer()->get(ThemeCheck::class)->check($this->themeDir($theme))->passes());
        self::assertFalse($off->getContainer()->get(ThemeCheck::class)->check($this->themeDir($theme))->passes());
    }

    /** Why the page cache decides it: named by RENDER_THEME, which nothing validates, the page fails. */
    public function testWithThePageCacheOnTheSameThemeFailsEveryPage(): void
    {
        $theme = $this->selfLinkingTheme();
        foreach ([[true, 500], [false, 200]] as [$cache, $status]) {
            $app = self::bootAppWithConfigOverride('render', ['theme' => $theme, 'cache_enabled' => $cache]);

            self::assertSame(
                $status,
                (new Application($app))->handle(Request::create('/', 'GET'))->getStatusCode(),
            );
        }
    }

    /** What ThemeLocator itself refuses breaks the site whatever the cache does. */
    public function testThePageCacheDoesNotExcuseThemeJson(): void
    {
        $themes = dirname($this->themeDir('x'));
        foreach (
            [
                $this->theme(json: ['settings' => ['sidebar' => true]]),
                $this->theme(json: ['vocabulary' => []]),
                $this->theme(json: ['stylesheets' => ['assets/none.css']]),
            ] as $theme
        ) {
            self::assertFalse((new RenderThemeValidator($themes))->isValidTheme($theme));
            self::assertFalse((new RenderThemeValidator($themes, null, false))->isValidTheme($theme));
        }
    }

    public function testTheFallbackAndACopySayHowToFindOutWhy(): void
    {
        $theme = $this->theme(['assets/site.css' => self::BAD_CSS]);
        $logger = new class extends AbstractLogger {
            public string $last = '';

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->last = (string) $message;
            }
        };
        $settings = $this->createStub(ThemeSettingProvider::class);
        $settings->method('themeOverride')->willReturn($theme);
        $validator = $this->container()->get(PreviewThemeValidator::class);
        (new ActiveThemeSource($settings, $validator, 'default', $logger))->name();
        self::assertStringContainsString("php glueful render:theme:check {$theme}", $logger->last);

        $cloner = $this->cloner();
        foreach ([$theme => "render:theme:check {$theme}", 'no-such' => 'Unknown source theme'] as $from => $says) {
            try {
                $cloner->clone('check-never-made', $from);
                self::fail("{$from} was copied");
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString($says, $e->getMessage());
            }
        }
    }

    private function cloner(): ThemeCloner
    {
        $themes = $this->appContext()->getBasePath() . '/themes';
        $shipped = dirname(__DIR__, 3) . '/packages/thallo-render/themes';
        return new ThemeCloner($themes, $shipped, $this->container()->get(PreviewThemeValidator::class));
    }

    /** The site serves the theme without the file, so it is not a reason to drop the theme. */
    public function testAStylesheetThatCannotBeReadKeepsTheCardAndTheSite(): void
    {
        $theme = $this->theme(['templates/index.twig' => "FROM-{$this->name()} {{ theme_stylesheet_url() }}"]);
        $this->container()->get(SettingsStore::class)->putMany(['theme' => $theme]);
        $this->close($theme, 'assets/site.css');
        $app = self::bootAppWithConfigOverride('render', ['theme' => 'default', 'cache_enabled' => true]);
        $kernel = new Application($app);
        $css = function () use ($kernel): string {
            $page = $kernel->handle(Request::create('/', 'GET'));
            self::assertSame(200, $page->getStatusCode());
            self::assertStringContainsString("FROM-{$this->name()}", (string) $page->getContent());
            self::assertSame(1, preg_match('~/theme-assets/\S+?\.css~', (string) $page->getContent(), $m));
            return (string) $kernel->handle(Request::create($m[0], 'GET'))->getContent();
        };

        try {
            foreach ([true, false] as $styles) {
                $validator = new RenderThemeValidator(dirname($this->themeDir($theme)), null, $styles);
                self::assertTrue($validator->isValidTheme($theme));
            }
            self::assertContains($theme, $this->cards());
            self::assertSame($theme, $app->getContainer()->get(ThemeLocator::class)->activePaths()['name']);
            self::assertStringNotContainsString('--fixture', $css());

            // Readable again, with nothing cleared: the CSS is back, and its own problems count.
            chmod($this->themeDir($theme) . '/assets/site.css', 0644);
            self::assertContains($theme, $this->cards());
            self::assertStringContainsString("--fixture: {$theme}", $css());
            $this->put($theme, 'assets/site.css', self::BAD_CSS);
            self::assertNotContains($theme, $this->cards());
            chmod($this->themeDir($theme) . '/assets/site.css', 0);
            self::assertContains($theme, $this->cards());
            chmod($this->themeDir($theme) . '/assets/site.css', 0644);
            self::assertNotContains($theme, $this->cards());
        } finally {
            $this->container()->get(CacheStore::class)->deletePattern('render:*');
        }
    }

    /** A file it cannot read it cannot copy, and half a copy is worse than none. */
    public function testAThemeWithAStylesheetThatCannotBeReadIsNotCopied(): void
    {
        $theme = $this->theme();
        $this->close($theme, 'assets/site.css');

        try {
            $this->cloner()->clone('check-never-made', $theme);
            self::fail('copied');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString("render:theme:check {$theme}", $e->getMessage());
        }
        self::assertDirectoryDoesNotExist($this->themeDir('check-never-made'));
    }

    /** The template rules are for themes sent in through the admin, never for a hand-copied one. */
    public function testABadTemplateDoesNotLoseTheCard(): void
    {
        $theme = $this->theme(['templates/index.twig' => "{{ a|raw }}{% include 'nope.twig' %}"]);

        self::assertContains($theme, $this->cards());
        self::assertTrue((new RenderThemeValidator(dirname($this->themeDir($theme))))->isValidTheme($theme));
    }

    private function selfLinkingTheme(): string
    {
        return $this->theme([
            'assets/site.css' => "@import 'more.css';\n" . self::BAD_CSS,
            'templates/layout.twig' => '<link rel="stylesheet" href="{{ asset(\'site.css\') }}">'
                . '{% block content %}{% endblock %}',
            'templates/index.twig' => "{% extends 'layout.twig' %}{% block content %}a home of its own{% endblock %}",
        ]);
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
