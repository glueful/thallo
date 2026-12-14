<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeReplacement;

use Glueful\Application;
use Glueful\Bootstrap\ApplicationContext;
use Glueful\Cache\CacheStore;
use Glueful\Extensions\Contracts\Tenancy\CurrentTenantResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Core\Content\Fonts\Http\FontLibraryController;
use Thallo\Core\Content\Preview\PreviewMinter;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Integration\Seo\Concerns\SeedsPublishedContent;
use Thallo\Core\Tests\Integration\Themes\InstalledThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Http\Controllers\RenderController;
use Thallo\Render\Http\Middleware\RenderPageCache;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\RenderErrorCache;
use Thallo\Render\ThemeAppearanceSource;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\TwigFactory;
use Thallo\Tenancy\Cache\TenantCacheSegment;
use Thallo\Tenancy\System\SystemFlags;
use Twig\TwigFunction;

/**
 * Nothing kept for one version of a theme is taken for another: what is served under a record says
 * which revision it is of. What is served with no record says nothing new.
 */
final class ThemeRevisionTest extends AppTestCase
{
    use InstalledThemes;
    use SeedsPublishedContent;

    private const COPIED = 'pincopied';
    private const CAPITAL = 'PinBirch';
    private const SHARED = '../pinshared';
    /** When a pinned theme's files were last changed. */
    private const CHANGED = 1700000000;

    protected function tearDown(): void
    {
        $this->removeInstalledThemes();
        // A name that climbs has its compiled templates where it leads.
        exec('rm -rf ' . escapeshellarg($this->appContext()->getBasePath() . '/storage/cache/pinshared'));
        $this->container()->get(SettingsStore::class)->clearCache();
        self::resetSharedRepositoryConnection();
        self::restoreSharedPermissionProvider();
        parent::tearDown();
    }

    /**
     * Captured from the code before any of it knew of records. The hashes in a key are of other
     * things (the CSS, the features that are on), so each is written here as its letter alone.
     *
     * @return iterable<string, array{string, ?string, string, ?string}>
     */
    public static function unrecorded(): iterable
    {
        yield 'the default theme' => ['default', null, 'default', null];
        yield 'a hand-copied theme' => [self::COPIED, null, self::COPIED, 'pincopied'];
        yield 'one with a capital' => [self::CAPITAL, null, self::CAPITAL, 'PinBirch'];
        yield 'one outside themes/' => [self::SHARED, null, self::SHARED, '..%2Fpinshared'];
        yield 'one spelled as a path' => [self::COPIED . '/', null, self::COPIED . '/', 'pincopied%2F'];
        yield 'one spelled as another path' => ['./' . self::COPIED, null, './' . self::COPIED, '.%2Fpincopied'];
        yield 'one chosen on the Appearance page' => ['default', self::CAPITAL, self::CAPITAL, 'PinBirch'];
    }

    #[DataProvider('unrecorded')]
    public function testAHandCopiedThemesCacheKeyAndAssetUrlsAreUnchanged(
        string $renderTheme,
        ?string $chosen,
        string $name,
        ?string $inUrls,
    ): void {
        $this->pinned();
        if ($chosen !== null) {
            $this->container()->get(SettingsStore::class)->putMany(['theme' => $chosen]);
        }
        $context = $this->nextBoot($renderTheme);
        $app = new Application($context);
        $cache = $context->getContainer()->get(CacheStore::class);
        $cache->deletePattern('render:*');
        $cache->deletePattern('shop:*');

        $page = self::ask($app, '/');
        $lost = self::ask($app, '/no-such-page');
        self::ask($app, '/shop');

        $appearance = 'blue-slate-round-sans-plain-t#-s#-g#-a#';
        self::assertSame([
            "render:{$name}:{$appearance}:%2F",
            "render:{$name}:{$appearance}:404",
            "shop::en:{$name}:{$appearance}:1:shop_indexg#:%2Fshop",
        ], self::keys($cache));
        $card = $context->getContainer()->get(ThemeGallery::class)->card(self::CAPITAL);
        self::assertSame('/_thallo/theme-screenshot/PinBirch?v=1700000000', $card?->toArray()['screenshot_url']);

        self::assertSame(
            $this->appContext()->getBasePath() . '/storage/cache/twig/' . $name,
            $context->getContainer()->get(TwigFactory::class)->environment()->getCache(),
        );

        if ($inUrls === null) {
            return;
        }
        self::assertSame(
            "home /theme-assets/site.css?t={$inUrls}&amp;v=1700000000"
                . " /theme-assets/img/a.svg?t={$inUrls}&amp;v=1700000000 /theme-assets/none.png?t={$inUrls}",
            $page->getContent(),
        );
        self::assertSame("lost /theme-assets/site.css?t={$inUrls}&amp;v=1700000000", $lost->getContent());
        $asset = self::ask($app, "/theme-assets/img/a.svg?t={$inUrls}&v=1700000000");
        self::assertSame([200, '<svg/>'], [$asset->getStatusCode(), $asset->getContent()]);
        self::assertSame('max-age=86400, public', $asset->headers->get('Cache-Control'));
    }

    public function testAHandCopiedThemesKeysAreUnchangedInAWorkspace(): void
    {
        $this->pinned();
        $container = $this->nextBoot(self::COPIED)->getContainer();
        $appearance = $container->get(ThemeAppearanceSource::class)->fingerprint();
        $flags = $container->get(SystemFlags::class);
        $flags->put('tenancy.enabled', '1');
        try {
            $tenant = $this->createStub(CurrentTenantResolver::class);
            $tenant->method('tenantUuid')->willReturn('workspace001');
            $given = [
                $container->get(CacheStore::class),
                $container->get(ThemeLocator::class)->activePaths()['name'],
                static fn (): string => $appearance,
                true,
                60,
                new TenantCacheSegment($flags, $tenant),
                $this->appContext(),
            ];
            $html = ['Content-Type' => 'text/html'];
            (new RenderPageCache(...$given))->handle(
                Request::create('/a'),
                static fn (): Response => new Response('a', 200, $html),
            );
            (new RenderErrorCache(...$given))->themed410(static fn (): Response => new Response('gone', 410, $html));
        } finally {
            $flags->forget('tenancy.enabled');
            $flags->clearCache();
        }
        self::assertSame([
            'tenant:workspace001:render:pincopied:blue-slate-round-sans-plain-t#-s#-g#:%2Fa',
            'tenant:workspace001:render:pincopied:blue-slate-round-sans-plain-t#-s#-g#:410',
        ], self::keys($container->get(CacheStore::class)));
    }

    public function testANewRevisionChangesThePageErrorAndShopKeys(): void
    {
        $one = $this->installed(['templates/index.twig' => 'one']);
        $two = $one->replacedBy($this->version($one->name, ['templates/index.twig' => 'two']));
        $seen = [];
        foreach ([$one, $two, $two->restored()] as $record) {
            $this->record($record);
            $context = $this->nextBoot($record->name);
            $app = new Application($context);
            foreach (['/', '/no-such-page', '/shop'] as $path) {
                self::ask($app, $path);
            }
            $revision = substr($record->revision, 0, 12);
            $appearance = "blue-slate-round-sans-plain-t#-s#-g#-v{$revision}-a#";
            $keys = self::keys($context->getContainer()->get(CacheStore::class));
            self::assertSame([
                "render:{$record->name}:{$appearance}:%2F",
                "render:{$record->name}:{$appearance}:404",
                "shop::en:{$record->name}:{$appearance}:1:shop_indexg#:%2Fshop",
            ], $keys);
            // A stage asks by this one whether what it shows is out of date.
            $stage = $context->getContainer()->get(ThemeAppearanceSource::class)->appearanceFingerprint();
            self::assertStringEndsWith("-v{$revision}", $stage);
            $seen = [...$seen, ...$keys];
        }
        self::assertSame($seen, array_values(array_unique($seen)));
    }

    /** Twig compiles a template again only when it is newer, and an upload's files are often older. */
    public function testANewRevisionServesTemplatesOlderThanTheCompiledOnes(): void
    {
        $one = $this->installed(['templates/index.twig' => 'compiled today']);
        $twig = $this->appContext()->getBasePath() . '/storage/cache/twig/';
        $app = new Application($this->nextBoot($one->name));
        self::assertSame('compiled today', self::ask($app, '/')->getContent());
        self::assertDirectoryExists("{$twig}{$one->name}@{$one->revision}");

        $two = $this->replaced($one, ['templates/index.twig' => 'written long ago']);
        touch($this->versionDir($two) . '/templates/index.twig', 1000000000);
        $app = new Application($this->nextBoot($one->name));
        self::assertSame('written long ago', self::ask($app, '/')->getContent());
        self::assertDirectoryExists("{$twig}{$two->name}@{$two->revision}");
        self::assertDirectoryDoesNotExist($twig . $one->name);
    }

    /** However the name is spelled, cleanup has one folder of compiled templates to find. */
    public function testEverySpellingSharesOneFolderOfCompiledTemplates(): void
    {
        $record = $this->installed(['templates/index.twig' => 'its home']);
        $twig = $this->appContext()->getBasePath() . '/storage/cache/twig/';
        foreach ([$record->name, "./{$record->name}", $record->name . '/', strtoupper($record->name)] as $spelling) {
            $environment = $this->nextBoot($spelling)->getContainer()->get(TwigFactory::class)->environment();
            self::assertSame("{$twig}{$record->name}@{$record->revision}", $environment->getCache(), $spelling);
        }
    }

    public function testAnAssetAskedForByThePreviousRevisionComesFromIt(): void
    {
        $files = ['templates/index.twig' => "{{ asset('a.css') }}", 'screenshot.png' => 'shot one'];
        $one = $this->installed(['assets/a.css' => 'one'] + $files);
        $app = new Application($this->nextBoot($one->name));
        $url = html_entity_decode((string) self::ask($app, '/')->getContent());
        self::assertMatchesRegularExpression(
            "#\A/theme-assets/~{$one->name}/{$one->revision}/a\.css\?t={$one->name}&v=\d+\z#",
            $url,
        );
        $shot = $this->screenshotUrl($one->name);
        self::assertStringEndsWith("&r={$one->revision}", $shot);

        $two = $this->replaced($one, ['assets/a.css' => 'two', 'screenshot.png' => 'shot two']);
        $app = new Application($this->nextBoot('default'));
        $asset = self::ask($app, $url);
        self::assertSame([200, 'one'], [$asset->getStatusCode(), $asset->getContent()]);
        self::assertSame('max-age=86400, public', $asset->headers->get('Cache-Control'));
        self::assertSame('two', self::ask($app, str_replace($one->revision, $two->revision, $url))->getContent());
        self::assertSame('shot one', self::ask($app, $shot)->getContent());
        $this->nextRequest();
        self::assertSame('shot two', self::ask($app, $this->screenshotUrl($one->name))->getContent());

        self::assertSame('one', self::ask($app, (string) strtok($url, '?'))->getContent(), 'the path says it all');
    }

    public function testAPreviewsAssetsComeFromTheRevisionItWasRenderedWith(): void
    {
        $one = $this->installed(['assets/a.css' => 'one', 'templates/index.twig' => "{{ asset('a.css') }}"]);
        $this->seedBilingualPublishedEntry();
        $entry = (string) $this->connection()->table('entries')->first()['uuid'];
        $token = $this->container()->get(PreviewMinter::class)->mint($entry, 'en', null, $one->name);
        $page = (string) self::ask(new Application($this->nextBoot('default')), '/', ['thallo_preview' => $token])
            ->getContent();
        $base = "/_thallo/preview-assets/{$token}";
        $url = "{$base}/~{$one->name}/{$one->revision}/a.css";
        self::assertStringStartsWith($url, $page);

        $this->replaced($one, ['assets/a.css' => 'two']);
        $app = new Application($this->nextBoot('default'));
        self::assertSame('one', $this->fileOf(self::ask($app, $url)));
        self::assertSame('two', $this->fileOf(self::ask($app, "{$base}/a.css")));
        // Its token is for one theme.
        $other = $this->installed(['assets/a.css' => 'another theme']);
        foreach ([[$one->name, ThemeRecord::newId()], [$other->name, $other->revision]] as [$name, $revision]) {
            $unknown = self::ask($app, "{$base}/~{$name}/{$revision}/a.css");
            self::assertSame(404, $unknown->getStatusCode());
            self::assertStringContainsString('no-store', (string) $unknown->headers->get('Cache-Control'));
        }
    }

    /** A stylesheet's `url()` and a script's `import` say nothing of a version, and get the page's. */
    #[DataProvider('surfaces')]
    public function testWhatAThemesFilesLinkComesFromThePagesVersion(bool $isPreview): void
    {
        $version = static fn (string $which): array => [
            'templates/index.twig' => "{{ theme_stylesheet_url() }}|{{ asset('js/main.js') }}",
            'assets/site.css' => ".hero { background: url(img/{$which}.jpg) } .both { background: url(img/both.jpg) }",
            "assets/img/{$which}.jpg" => "hero {$which}",
            'assets/img/both.jpg' => "both {$which}",
            'assets/js/main.js' => "import '../lib/part.js'; // {$which}",
            'assets/lib/part.js' => "part {$which}",
        ];
        $one = $this->installed($version('one'));
        $this->seedBilingualPublishedEntry();
        $entry = (string) $this->connection()->table('entries')->first()['uuid'];
        $cookies = $isPreview
            ? ['thallo_preview' => $this->container()->get(PreviewMinter::class)->mint($entry, 'en', null, $one->name)]
            : [];
        $page = fn (): array => explode('|', strtok(
            (string) self::ask(new Application($this->nextBoot($one->name)), '/', $cookies)->getContent(),
            "\n<",
        ));
        $pages = ['one' => $page()];
        $this->replaced($one, $version('two'));
        $pages['two'] = $page();

        $app = new Application($this->nextBoot($one->name));
        foreach ($pages as $which => [$css, $script]) {
            $sheet = self::ask($app, $css);
            self::assertSame(200, $sheet->getStatusCode(), $css);
            self::assertStringContainsString("img/{$which}.jpg", (string) $sheet->getContent());
            self::assertSame("hero {$which}", self::bodyOf(self::ask($app, self::linked($css, "img/{$which}.jpg"))));
            self::assertSame("both {$which}", self::bodyOf(self::ask($app, self::linked($css, 'img/both.jpg'))));
            self::assertStringEndsWith("// {$which}", self::bodyOf(self::ask($app, $script)));
            self::assertSame("part {$which}", self::bodyOf(self::ask($app, self::linked($script, '../lib/part.js'))));
        }
    }

    /** @return array<string,array{bool}> */
    public static function surfaces(): array
    {
        return ['the live site' => [false], 'a preview' => [true]];
    }

    /** What is kept by its contents' hash is found under a version too, its relative links with it. */
    public function testAStylesheetMadeByTheSiteIsFoundUnderAVersion(): void
    {
        $theme = $this->installed();
        $app = new Application($context = $this->nextBoot($theme->name));
        $extension = $context->getContainer()->get(RenderContextExtension::class);
        $context->getContainer()->get(TwigFactory::class)->environment();
        $layered = $extension->themeStylesheetUrl();
        $settings = $extension->settingsStylesheetUrl();
        $base = "/theme-assets/~{$theme->name}/{$theme->revision}/";
        self::assertMatchesRegularExpression('#\A' . $base . 'theme-[0-9a-f]{16}\.css\z#', $layered);
        self::assertMatchesRegularExpression('#\A/theme-assets/settings-[0-9a-f]{16}\.css\z#', $settings);

        foreach ([$layered, $base . basename($settings), '/theme-assets/' . basename($layered), $settings] as $url) {
            $response = self::ask($app, $url);
            self::assertSame(200, $response->getStatusCode(), $url);
            self::assertStringContainsString('immutable', (string) $response->headers->get('Cache-Control'));
        }
        $unknown = self::ask($app, str_replace($theme->revision, ThemeRecord::newId(), $layered));
        self::assertSame(404, $unknown->getStatusCode());
        self::assertStringContainsString('no-store', (string) $unknown->headers->get('Cache-Control'));
    }

    /** Only the exact form of a theme that has a record is a version; any other path is a file's. */
    public function testAFolderThatLooksLikeAVersionIsServedAsAFolder(): void
    {
        $recorded = $this->installed(['assets/a.css' => 'of a version']);
        $id = ThemeRecord::newId();
        $paths = [
            "~nobodys/{$id}/a.css",
            "~default/{$id}/a.css",
            "~{$recorded->name}/a.css",
            "~{$recorded->name}/" . strtoupper($recorded->revision) . 'A/a.css',
            "~{$recorded->name}/{$recorded->revision}0/a.css",
            '~' . strtoupper($recorded->name) . "/{$recorded->revision}/a.css",
            "img/~{$recorded->name}/{$recorded->revision}/a.css",
        ];
        $copied = $this->theme(array_combine(
            array_map(static fn (string $path): string => "assets/{$path}", $paths),
            $paths,
        ));
        $this->seedBilingualPublishedEntry();
        $entry = (string) $this->connection()->table('entries')->first()['uuid'];
        $token = $this->container()->get(PreviewMinter::class)->mint($entry, 'en', null, $copied);
        $app = new Application($this->nextBoot($copied));
        foreach ($paths as $path) {
            $live = self::ask($app, "/theme-assets/{$path}");
            self::assertSame([200, $path], [$live->getStatusCode(), $live->getContent()]);
            self::assertSame('max-age=86400, public', $live->headers->get('Cache-Control'));
            self::assertSame($path, $this->fileOf(self::ask($app, "/_thallo/preview-assets/{$token}/{$path}")));
        }
        $none = self::ask($app, "/theme-assets/~nobodys/{$id}/none.css");
        self::assertSame(404, $none->getStatusCode());
        self::assertStringNotContainsString('no-store', (string) $none->headers->get('Cache-Control'));
    }

    public function testWhatIsLeftOfAVersionsPathIsCheckedToo(): void
    {
        $theme = $this->installed(['assets/a.css' => 'one']);
        $this->seedBilingualPublishedEntry();
        $entry = (string) $this->connection()->table('entries')->first()['uuid'];
        $token = $this->container()->get(PreviewMinter::class)->mint($entry, 'en', null, $theme->name);
        $controller = $this->nextBoot($theme->name)->getContainer()->get(RenderController::class);
        $base = "~{$theme->name}/{$theme->revision}";
        $file = $this->versionDir($theme) . '/assets/a.css';
        self::assertFileExists($file);
        $request = Request::create('/x');
        self::assertSame(200, $controller->themeAsset($request, "{$base}/a.css")->getStatusCode());
        $bad = ['/../theme.json', '/', '', "/{$file}", '/..\\theme.json', "/file://{$file}", "/{$base}/a.css"];
        foreach ($bad as $rest) {
            self::assertSame(404, $controller->themeAsset($request, $base . $rest)->getStatusCode(), $rest);
            self::assertSame(404, $controller->previewAsset($request, $token, $base . $rest)->getStatusCode(), $rest);
        }
    }

    public function testABrokenRecordIsNoServerError(): void
    {
        $theme = $this->installed(['assets/a.css' => 'one']);
        file_put_contents("{$this->themesDir()}/.installed/{$theme->name}.json", '{');
        $app = new Application($this->nextBoot('default'));
        $response = self::ask($app, "/theme-assets/~{$theme->name}/{$theme->revision}/a.css");
        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    /** The Appearance page's specimen of the theme's own typeface. */
    public function testTheFontLibraryLinksTheFilesOfTheVersion(): void
    {
        $theme = $this->installed(['assets/fonts/own.woff2' => 'one'], ['face' => [
            'family' => 'Own',
            'stack' => 'Own, serif',
            'files' => [['src' => 'fonts/own.woff2', 'weight' => '400', 'style' => 'normal']],
        ]]);
        $urls = [];
        foreach ([$theme->name, 'default'] as $name) {
            $library = $this->nextBoot($name)->getContainer()->get(FontLibraryController::class);
            $face = (new \ReflectionMethod($library, 'themeFace'))->invoke($library);
            $urls[] = $face['files'][0]['url'];
        }
        self::assertSame([
            "/theme-assets/~{$theme->name}/{$theme->revision}/fonts/own.woff2",
            '/theme-assets/fonts/figtree-roman-latin.woff2',
        ], $urls);
    }

    /** The record changes in the middle of a render: everything after it is still of the old version. */
    public function testOneRequestUsesOneRevisionThroughout(): void
    {
        $template = "{{ asset('a.css') }}|{{ replace() }}{% include 'part.twig' %}|{{ asset('a.css') }}";
        $one = $this->installed([
            'templates/index.twig' => $template,
            'templates/part.twig' => 'part one',
            'assets/a.css' => 'one',
        ]);
        $two = $one->replacedBy($this->version($one->name, ['templates/part.twig' => 'part two']));
        $container = $this->nextBoot($one->name)->getContainer();
        $appearance = $container->get(ThemeAppearanceSource::class);
        $before = $appearance->fingerprint();
        $twig = $container->get(TwigFactory::class)->environment();
        $twig->addFunction(new TwigFunction('replace', function () use ($two): void {
            (new ThemeRecords($this->themesDir()))->write($two);
        }));

        [$first, $part, $last] = explode('|', $twig->render('index.twig'));
        self::assertSame('part one', $part);
        self::assertStringStartsWith("/theme-assets/~{$one->name}/{$one->revision}/a.css?", $first);
        self::assertSame($first, $last);
        self::assertSame($before, $appearance->fingerprint());
        self::assertSame($one->revision, $container->get(ThemeLocator::class)->revision());

        self::assertSame($two->revision, $this->nextBoot($one->name)->getContainer()
            ->get(ThemeLocator::class)->revision());
    }

    public function testRevisionOneStillGetsItsFilesAfterReplaceRestoreRestore(): void
    {
        $one = $this->installed(['assets/a.css' => 'one']);
        $two = $this->replaced($one, ['assets/a.css' => 'two']);
        $three = $this->record($two->restored());
        $four = $this->record($three->restored());
        $app = new Application($this->nextBoot($one->name));
        foreach ([[$one, 'one'], [$two, 'two'], [$three, 'one'], [$four, 'two']] as [$record, $contents]) {
            $url = "/theme-assets/~{$one->name}/{$record->revision}/a.css";
            self::assertSame($contents, self::ask($app, $url)->getContent());
        }
    }

    public function testAnUnknownRevisionIs404(): void
    {
        $this->pinned();
        $theme = $this->installed(['assets/a.css' => 'one', 'screenshot.png' => 'shot']);
        $app = new Application($this->nextBoot($theme->name));
        $unknown = ThemeRecord::newId();
        $urls = [
            "/theme-assets/~{$theme->name}/{$unknown}/a.css",
            "/theme-assets/~{$theme->name}/{$unknown}/a.css?t={$theme->name}&v=1",
            "/theme-assets/~{$theme->name}/{$unknown}/none.css",
            "/_thallo/theme-screenshot/{$theme->name}?r={$unknown}",
        ];
        foreach ($urls as $url) {
            $response = self::ask($app, $url);
            self::assertSame(404, $response->getStatusCode(), $url);
            self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $url);
        }
        $known = "/theme-assets/~{$theme->name}/{$theme->revision}";
        self::assertSame(200, self::ask($app, "{$known}/a.css")->getStatusCode());
        self::assertSame(404, self::ask($app, "{$known}/none.css")->getStatusCode());
    }

    public function testNoRevisionServesTheCurrentFile(): void
    {
        $one = $this->installed(['assets/a.css' => 'one', 'screenshot.png' => 'shot one']);
        $this->replaced($one, ['assets/a.css' => 'two', 'screenshot.png' => 'shot two']);
        $app = new Application($this->nextBoot($one->name));
        // A revision in the query is no form of it.
        $query = "/theme-assets/a.css?t={$one->name}&v=1";
        foreach (['/theme-assets/a.css', $query, "{$query}&r={$one->revision}"] as $url) {
            $response = self::ask($app, $url);
            self::assertSame([200, 'two'], [$response->getStatusCode(), $response->getContent()], $url);
            self::assertSame('max-age=86400, public', $response->headers->get('Cache-Control'));
        }
        self::assertSame('shot two', self::ask($app, "/_thallo/theme-screenshot/{$one->name}")->getContent());
    }

    /** The hand-copied themes the unchanged strings were captured with. */
    private function pinned(): void
    {
        foreach ([self::COPIED, self::CAPITAL, self::SHARED] as $name) {
            $this->themeDirs[] = $this->themeDir($name);
            $files = [
                'assets/img/a.svg' => '<svg/>',
                'screenshot.png' => 'shot',
                'templates/index.twig'
                    => "home {{ asset('site.css') }} {{ asset('img/a.svg') }} {{ asset('none.png') }}",
                'templates/404.twig' => "lost {{ asset('site.css') }}",
            ];
            foreach ($files as $path => $contents) {
                $this->put($name, $path, $contents);
            }
            ThemeFixture::write($this->themeDir($name), basename($name));
            foreach ([...array_keys($files), 'assets/site.css'] as $path) {
                touch($this->themeDir($name) . '/' . $path, self::CHANGED);
            }
        }
    }

    private function nextBoot(string $renderTheme): ApplicationContext
    {
        $this->nextRequest();
        return self::bootAppWithConfigOverride('render', ['theme' => $renderTheme, 'cache_enabled' => true]);
    }

    /** @return list<string> the pages kept, each hash in their keys left out */
    private static function keys(CacheStore $cache): array
    {
        $hash = '~(-[tsga]|shop_indexg)(?:[0-9a-f]{32}|[0-9a-f]{12}|[0-9a-f]{8}|\d+)(?=[-:])~';
        $keys = [];
        foreach ($cache->getAllKeys() as $key) {
            if (preg_match('~\A(tenant:\w+:)?(render|shop):~', $key) === 1) {
                $keys[] = (string) preg_replace($hash, '$1#', $key);
            }
        }
        sort($keys);
        return $keys;
    }

    private function screenshotUrl(string $theme): string
    {
        $this->nextRequest();
        return (string) $this->container()->get(ThemeGallery::class)->card($theme)?->toArray()['screenshot_url'];
    }

    /** The address a browser works out for what a file links, from the file's own. */
    private static function linked(string $from, string $relative): string
    {
        $dir = dirname((string) strtok($from, '?'));
        while (str_starts_with($relative, '../')) {
            $dir = dirname($dir);
            $relative = substr($relative, 3);
        }
        return "{$dir}/{$relative}";
    }

    private static function bodyOf(Response $response): string
    {
        self::assertSame(200, $response->getStatusCode());
        return $response instanceof BinaryFileResponse
            ? (string) file_get_contents($response->getFile()->getPathname())
            : (string) $response->getContent();
    }

    private function fileOf(Response $response): string
    {
        self::assertInstanceOf(BinaryFileResponse::class, $response);
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        return (string) file_get_contents($response->getFile()->getPathname());
    }
}
