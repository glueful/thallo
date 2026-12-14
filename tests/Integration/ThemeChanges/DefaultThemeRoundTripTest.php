<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use Glueful\Application;
use Glueful\Cache\CacheStore;
use Thallo\Core\Tests\Integration\Seo\Concerns\SeedsPublishedContent;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Themes\Archive\ThemeArchiveWriter;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUploads;
use Thallo\Render\Themes\ThemeUsage;

/** What a download promises: another site takes it, and shows the same. With the services as the site has them. */
final class DefaultThemeRoundTripTest extends AppTestCase
{
    use ReviewedThemes;
    use SeedsPublishedContent;

    /** Page => its status. */
    private const PAGES = ['/' => 200, '/blog/hello' => 200, '/nowhere' => 404];

    protected function tearDown(): void
    {
        $this->removeReviewedThemes();
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        parent::tearDown();
    }

    public function testTheShippedDefaultThemeSurvivesTheRoundTrip(): void
    {
        $shipped = $this->appContext()->getBasePath() . '/packages/thallo-render/themes/default';
        $entry = (string) file_get_contents($shipped . '/templates/entry.twig');
        $edited = str_replace('<article>', '<article data-edited>', $entry);
        self::assertNotSame($entry, $edited);
        $this->edit('default', 'entry.twig', $edited);
        $this->seedBilingualPublishedEntry();
        $before = $this->pages('default');
        self::assertStringContainsString('data-edited', $before['/blog/hello']);

        $zip = (string) tempnam(sys_get_temp_dir(), 'theme');
        try {
            $theme = $this->container()->get(ThemeResolver::class)->resolve('default');
            self::assertNotNull($theme);
            $writer = $this->container()->get(ThemeArchiveWriter::class);
            $overrides = $this->container()->get(ThemeUsage::class)->overrideSources('default', '');
            ['leftOut' => $leftOut, 'problems' => $problems] = $writer->write($theme, $overrides, $zip);
            self::assertSame('default-1.0.0.zip', $writer->fileName($theme));
            self::assertSame([], $problems);
            // The two that no theme can bring. The site's own are the same.
            self::assertCount(2, $leftOut);
            self::assertStringContainsString('"templates/blocks/html.twig"', $leftOut[0]);
            self::assertStringContainsString('"templates/blocks/shortcode.twig"', $leftOut[1]);
            $upload = $this->container()->get(ThemeUploads::class)->stage($zip, self::ADA);
        } finally {
            unlink($zip);
        }
        $name = $this->free();
        $review = $this->container()->get(ThemeReviews::class)->install($upload, self::ADA, $name);
        self::assertTrue($review->installable(), (string) json_encode($review->toArray()['check']));
        $copy = $this->container()->get(ThemeChanges::class)->install($review->token, self::ADA, false);
        $this->choose($name);

        $after = $this->pages($name);
        self::assertStringContainsString('data-edited', $after['/blog/hello']);
        self::assertSame($before, $after);
        foreach (['PROVENANCE.md', 'OFL.txt'] as $document) {
            self::assertFileEquals("{$shipped}/assets/fonts/{$document}", "{$copy->dir}/assets/fonts/{$document}");
        }
    }

    /** @return array<string,string> page => what visitors get, without the theme's name and its files' versions */
    private function pages(string $theme): array
    {
        $this->nextRequest();
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        $app = new Application($this->appContext());
        $pages = [];
        foreach (self::PAGES as $page => $status) {
            $answer = self::ask($app, $page);
            self::assertSame($status, $answer->getStatusCode(), $page);
            // The hash in the stylesheet's own name stays: it is of the same rules.
            $pages[$page] = (string) preg_replace(
                ["~(/theme-assets/)\~{$theme}/[0-9a-f]{16}/~", "~\?t={$theme}(&(?:amp;)?v=)\d+~"],
                ['$1', '?t=THEME$1'],
                (string) $answer->getContent(),
            );
        }
        return $pages;
    }
}
