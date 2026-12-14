<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Glueful\Application;
use Glueful\Cache\CacheStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;
use Symfony\Component\HttpFoundation\Request;

/**
 * Dynamic /theme-assets serving (theme-setting spec §3): the ACTIVE theme's
 * assets dir resolves per request (no boot mount), explicit MIME map (never
 * content-sniffed), traversal guarded.
 */
final class ThemeAssetServingTest extends AppTestCase
{
    public function testServesTheActiveThemesCssWithExplicitMime(): void
    {
        $res = $this->handle(Request::create('/theme-assets/site.css?t=default', 'GET'));
        self::assertSame(200, $res->getStatusCode());
        self::assertStringContainsString('text/css', (string) $res->headers->get('Content-Type'));
        self::assertStringContainsString('max-age=86400', (string) $res->headers->get('Cache-Control'));
        self::assertStringContainsString('.site-header', (string) $res->getContent());
    }

    public function testRemovedCompatibilityLoaderFourOhFours(): void
    {
        // The default theme ships CSS only since the blocks.js compatibility loader was
        // removed (theme-runtime spec §11.4). JS mime coverage for served scripts lives
        // in RuntimeDeliveryTest (the /_thallo/runtime endpoint).
        $res = $this->handle(Request::create('/theme-assets/blocks.js', 'GET'));
        self::assertSame(404, $res->getStatusCode());
    }

    public function testTraversalAndMissesAre404(): void
    {
        self::assertSame(404, $this->handle(Request::create('/theme-assets/../theme.json', 'GET'))->getStatusCode());
        self::assertSame(404, $this->handle(Request::create('/theme-assets/nope.css', 'GET'))->getStatusCode());
    }

    public function testServesTheLayeredThemeArtifactByHashImmutably(): void
    {
        $artifacts = $this->container()->get(\Thallo\Render\Style\ThemeStylesheetArtifacts::class);
        $hash = $artifacts->forTheme($this->container()->get(\Thallo\Render\ThemeLocator::class))->hash;

        $res = $this->handle(Request::create("/theme-assets/theme-{$hash}.css", 'GET'));
        self::assertSame(200, $res->getStatusCode());
        self::assertStringContainsString('text/css', (string) $res->headers->get('Content-Type'));
        self::assertStringContainsString('immutable', (string) $res->headers->get('Cache-Control'));
        self::assertStringStartsWith('@layer theme {', (string) $res->getContent());
        self::assertStringContainsString('.site-header', (string) $res->getContent());

        $unknown = $this->handle(Request::create('/theme-assets/theme-0000000000000000.css', 'GET'));
        self::assertSame(404, $unknown->getStatusCode());
        $settings = $this->handle(Request::create('/theme-assets/settings-0000000000000000.css', 'GET'));
        self::assertSame(404, $settings->getStatusCode(), 'an unknown compiled style artifact is not served');
        $layers = $this->handle(Request::create('/_thallo/layers.css', 'GET'));
        self::assertSame(200, $layers->getStatusCode());
        self::assertStringContainsString('@layer theme, settings;', (string) $layers->getContent());
    }

    /**
     * A page still renders when a stylesheet cannot be read. The page cached meanwhile, and the
     * stylesheet it links, are not what visitors get once the file can be read.
     */
    public function testAStylesheetThatCannotBeReadIsNotKept(): void
    {
        $name = 'unreadablecss' . bin2hex(random_bytes(3));
        $dir = $this->appContext()->getBasePath() . '/themes/' . $name;
        $sheet = $dir . '/assets/site.css';
        ThemeFixture::write($dir, $name);
        $built = [];
        try {
            chmod($sheet, 0);
            if (is_readable($sheet)) {
                self::markTestSkipped('This user can read everything.');
            }
            $app = self::bootAppWithConfigOverride('render', ['theme' => $name, 'cache_enabled' => true]);
            $kernel = new Application($app);
            [$partial, $css] = $this->linkedStylesheet($kernel);
            $built[] = $partial;
            self::assertStringNotContainsString('--fixture', $css);
            self::assertSame($partial, $this->linkedStylesheet($kernel)[0]);

            chmod($sheet, 0644);
            [$good, $css] = $this->linkedStylesheet($kernel);
            $built[] = $good;
            self::assertNotSame($partial, $good);
            self::assertStringContainsString("--fixture: {$name}", $css);
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
            foreach ($built as $file) {
                @unlink($this->appContext()->getBasePath() . '/storage/cache/style/' . $file);
            }
            $this->container()->get(CacheStore::class)->deletePattern("render:{$name}:*");
        }
    }

    /** @return array{string, string} the theme stylesheet the homepage links, and what it serves */
    private function linkedStylesheet(Application $kernel): array
    {
        $page = $kernel->handle(Request::create('/', 'GET'));
        self::assertSame(200, $page->getStatusCode());
        $found = preg_match('~/theme-assets/(theme-[0-9a-f]{16}\.css)~', (string) $page->getContent(), $m);
        self::assertSame(1, $found);
        $css = $kernel->handle(Request::create('/theme-assets/' . $m[1], 'GET'));
        self::assertSame(200, $css->getStatusCode());
        return [$m[1], (string) $css->getContent()];
    }
}
