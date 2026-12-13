<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeReplacement;

use Glueful\Application;
use Glueful\Bootstrap\ApplicationContext;
use Glueful\Cache\CacheStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Http\Middleware\RenderPageCache;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\TwigFactory;

/** What was kept of the version before is never shown for the one that a visitor gets now. */
final class ThemeFreshnessTest extends AppTestCase
{
    use ReplacedThemes;

    protected function tearDown(): void
    {
        $this->removeReviewedThemes();
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        $this->container()->get(SettingsStore::class)->clearCache();
        self::resetSharedRepositoryConnection();
        self::restoreSharedPermissionProvider();
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function actions(): array
    {
        return ['replace' => ['replace'], 'restore' => ['restore']];
    }

    #[DataProvider('actions')]
    public function testIdenticalCssStillShowsTheNewTemplates(string $action): void
    {
        $css = ['assets/site.css' => '.a { color: red }'];
        [$name, $change] = $this->about($action, $css, $css);
        self::assertSame('one', $this->visit('/'));
        self::assertSame('one', $this->visit('/'));
        $change();
        self::assertSame('two', $this->visit('/'));
        self::assertSame($name, $this->now($name)?->name);
    }

    /** Twig compiles a template again only when it is newer, and the files of a theme are often old. */
    #[DataProvider('actions')]
    public function testTemplatesOlderThanTheOldOnesAreUsed(string $action): void
    {
        [$name, $change] = $this->about($action, [], []);
        self::assertSame('one', $this->visit('/'));
        $change();
        touch($this->now($name)?->dir . '/templates/index.twig', 1_000_000_000);
        self::assertSame('two', $this->visit('/'));
    }

    /** Also where it has the same size and was changed at the same second. */
    #[DataProvider('actions')]
    public function testAChangedScriptGetsANewUrl(string $action): void
    {
        $page = "{{ asset('a.js') }}";
        [$name, $change] = $this->about(
            $action,
            ['assets/a.js' => 'old', 'templates/index.twig' => $page],
            ['assets/a.js' => 'new', 'templates/index.twig' => $page],
        );
        touch($this->now($name)?->dir . '/assets/a.js', 1_700_000_000);
        $before = $this->visit('/');
        $change();
        touch($this->now($name)?->dir . '/assets/a.js', 1_700_000_000);
        $after = $this->visit('/');
        self::assertNotSame($before, $after);
        self::assertSame('old', $this->visit($before));
        self::assertSame('new', $this->visit($after));
    }

    #[DataProvider('actions')]
    public function testARenderThatStartedBeforeIsNeverServedAfter(string $action): void
    {
        [, $change] = $this->about($action, [], []);
        $container = $this->nextBoot()->getContainer();
        $cache = $container->get(CacheStore::class);
        $cache->deletePattern('render:*');
        $page = $container->get(RenderPageCache::class)->handle(
            Request::create('/'),
            function () use ($container, $change): Response {
                $html = $container->get(TwigFactory::class)->environment()->render('index.twig');
                $change();
                // And what is kept goes, as the change has it, before this is kept.
                $container->get(CacheStore::class)->deletePattern('render:*');
                return new Response($html, 200, ['Content-Type' => 'text/html']);
            },
        );
        self::assertSame('one', $page->getContent(), 'it goes on with what it started with');
        $kept = preg_grep('~\Arender:~', $cache->getAllKeys()) ?: [];
        self::assertCount(1, $kept);

        $container->get(ThemeResolver::class)->forget();
        $asked = $container->get(RenderPageCache::class)->handle(
            Request::create('/'),
            static fn (): Response => new Response('rendered again', 200, ['Content-Type' => 'text/html']),
        );
        self::assertSame('rendered again', $asked->getContent());
        self::assertSame('two', $this->visit('/'));
    }

    /**
     * Such a page says only which theme it is of, and when the file was changed. Its styles and scripts are
     * its own all the same.
     */
    public function testAPageFromBeforeTheFirstReplacementKeepsItsFiles(): void
    {
        $name = $this->copiedByHand("{{ asset('a.js') }}", [
            'assets/a.js' => 'by hand',
            'assets/gone.js' => 'only by hand',
        ]);
        $this->choose($name);
        $url = $this->visit('/');
        self::assertStringStartsWith("/theme-assets/a.js?t={$name}&v=", $url);
        $this->replaceWith($name, "{{ asset('a.js') }}", ['assets/a.js' => 'two']);

        self::assertSame('by hand', $this->visit($url));
        self::assertSame('only by hand', $this->visit('/theme-assets/gone.js'), 'as one of its files links it');
        self::assertSame('two', $this->visit($this->visit('/')));
        self::assertSame('two', $this->visit('/theme-assets/a.js'));
        self::assertSame('two', $this->visit("/theme-assets/a.js?t={$name}&v=1"));
        foreach (['/theme-assets/none.js', "/theme-assets/none.js?t={$name}&v=1"] as $none) {
            self::assertSame(404, $this->answer($none)->getStatusCode());
        }
        $this->replaceWith($name, 'three');
        self::assertSame('by hand', $this->visit($url));
        $this->putBack($name);
        self::assertSame('by hand', $this->visit($url));
    }

    /** By then no page is open or kept from before. The versions that came later do not start the day again. */
    public function testADayAfterTheReplacementOnlyTheNewVersionAnswers(): void
    {
        $name = $this->copiedByHand("{{ asset('a.js') }}", [
            'assets/a.js' => 'by hand',
            'assets/gone.js' => 'only by hand',
        ]);
        $this->choose($name);
        $url = $this->visit('/');
        $gone = str_replace('a.js', 'gone.js', $url);
        $this->replaceWith($name, 'two', ['assets/a.js' => 'two']);
        $this->replaceWith($name, 'three', ['assets/a.js' => 'three']);
        $this->replacedAgo($name, 86400 - 60);
        self::assertSame(['by hand', 'only by hand'], [$this->visit($url), $this->visit($gone)]);

        foreach ([86400, 10 * 86400, -10 * 86400] as $ago) {
            $this->replacedAgo($name, $ago);
            self::assertSame('three', $this->visit($url));
            foreach ([$gone, '/theme-assets/gone.js'] as $none) {
                self::assertSame(404, $this->answer($none)->getStatusCode());
            }
        }
        $this->replacedAgo($name, 86400);
        $this->replaceWith($name, 'four');
        $this->cleanUpLater();
        self::assertSame(404, $this->answer($gone)->getStatusCode());
    }

    /** As before it was replaced: only the site's own theme has files there. */
    public function testAReplacedThemeThatTheSiteDoesNotUseAnswersNothing(): void
    {
        $other = $this->copiedByHand('other', ['assets/own.js' => 'of another theme']);
        $name = $this->copiedByHand('by hand', ['assets/a.js' => 'by hand']);
        $this->choose($name);
        $urls = ["/theme-assets/own.js?t={$other}"
            . '&v=' . filemtime($this->themeDir($other) . '/assets/own.js'), "/theme-assets/own.js?t={$other}"];
        foreach ([null, $other, $name] as $replaced) {
            $replaced === null ?: $this->replaceWith($replaced, 'two');
            foreach ($urls as $url) {
                self::assertSame(404, $this->answer($url)->getStatusCode(), $url);
            }
        }
    }

    private function replacedAgo(string $name, int $seconds): void
    {
        $file = "{$this->themesDir()}/.installed/{$name}.json";
        $record = json_decode((string) file_get_contents($file));
        self::assertEqualsWithDelta(time(), $record->folder_replaced ?? 0, 10 * 86400 + 60);
        $record->folder_replaced = time() - $seconds;
        file_put_contents($file, json_encode($record));
    }

    /** No file of a theme that nobody uses is shown for it. */
    public function testAFileIsNotLookedForInAFolderThatNothingHides(): void
    {
        $other = $this->copiedByHand('other', ['assets/secret.js' => 'of another theme']);
        $name = $this->installNamed('one')->name;
        $this->choose($name);
        $time = filemtime($this->themeDir($other) . '/assets/secret.js');
        self::assertSame(404, $this->answer("/theme-assets/secret.js?t={$other}&v={$time}")->getStatusCode());
        self::assertSame(404, $this->answer('/theme-assets/secret.js?t[]=x')->getStatusCode());
    }

    /**
     * A chosen theme that says `one`, and what makes it say `two`.
     *
     * @param array<string,string> $one
     * @param array<string,string> $two
     * @return array{string, \Closure(): mixed}
     */
    private function about(string $action, array $one, array $two): array
    {
        $two += ['templates/index.twig' => 'two'];
        $upload = $this->upload($two);
        $reviews = $this->services()->reviews();
        if ($action === 'replace') {
            $name = $this->installNamed('one', $one)->name;
            $this->choose($name);
            return [$name, fn () => $this->services()->changes()
                ->replace($reviews->replace($upload, self::ADA, $name)->token, self::ADA, true)];
        }
        $name = $this->free();
        $this->services()->changes()->install($reviews->install($upload, self::ADA, $name)->token, self::ADA, false);
        $this->choose($name);
        $this->visit('/'); // it was visited then, too
        $this->replaceWith($name, 'one', $one);
        return [$name, fn () => $this->putBack($name)];
    }

    private function visit(string $url): string
    {
        $response = $this->answer($url);
        self::assertSame(200, $response->getStatusCode(), $url);
        return html_entity_decode((string) $response->getContent());
    }

    private function answer(string $url): Response
    {
        return self::ask(new Application($this->nextBoot()), $url);
    }

    private function nextBoot(): ApplicationContext
    {
        $this->nextRequest();
        return self::bootAppWithConfigOverride('render', ['cache_enabled' => true]);
    }
}
