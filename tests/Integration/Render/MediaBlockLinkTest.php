<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\ThemeLocator;
use Thallo\Render\TwigFactory;

/**
 * An Image or a Container can be a link (`url`, `new_tab`), through safe_url, so an unsafe URL
 * leaves the block as it was.
 *
 * An Image's picture is the link; its caption stays outside it, and a picture with no alt text is
 * named by its caption. A Gallery already links each picture to its full size, so an image's own
 * link is not drawn there: a link cannot hold another.
 *
 * A Container is covered by one, under its content, since it usually holds links and buttons of
 * its own and an <a> cannot hold them. The cover is named by the Link text (`link_label`), or by
 * the first heading or text block it holds.
 */
final class MediaBlockLinkTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
        $this->connection()->table('blobs')->insert([
            'uuid' => 'linkimg00001',
            'name' => 'link-test.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 123,
            'url' => 'uploads/linkimg00001.jpg',
            'visibility' => 'public',
            'status' => 'active',
            'created_by' => 'user00000001',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string,mixed> $data
     */
    private function render(string $type, array $data): string
    {
        $base = $this->appContext()->getBasePath();
        $extension = $this->container()->get(RenderContextExtension::class);
        $extension->resetPerRenderState();
        $locator = new ThemeLocator('default', $base . '/themes');
        $env = (new TwigFactory($locator, $extension, $base . '/storage/cache/twig'))->environment();
        return $env->createTemplate('{{ blocks(l) }}')->render(['l' => [[
            'id' => 'medialink001', 'type' => $type, 'data' => $data, 'settings' => [],
        ]]]);
    }

    public function testAnImageWithAUrlIsALinkAndItsCaptionStaysOutside(): void
    {
        $html = $this->render('image', [
            'image' => 'linkimg00001', 'alt' => 'Spring dresses', 'caption' => 'New in', 'url' => '/shop',
        ]);
        self::assertMatchesRegularExpression(
            '~<a class="thallo-block-image__link" href="/shop">\s*(<picture[^>]*>\s*<source[^>]*>)?'
                . '<img[^>]* alt="Spring dresses"[^>]*>(</picture>)?\s*</a>\s*<figcaption>New in~',
            $html,
        );
        self::assertStringNotContainsString('target=', $html);
        self::assertStringNotContainsString('aria-label', $html, 'the alt text names the link');

        $tab = $this->render('image', ['image' => 'linkimg00001', 'alt' => 'A', 'url' => 'https://example.com',
            'new_tab' => true]);
        self::assertStringContainsString(
            '<a class="thallo-block-image__link" href="https://example.com" target="_blank" rel="noopener noreferrer">',
            $tab,
        );
    }

    public function testAnImageWithoutAUsableUrlOrAPictureIsNotALink(): void
    {
        foreach ([[], ['url' => ''], ['url' => 'javascript:alert(1)']] as $link) {
            $html = $this->render('image', ['image' => 'linkimg00001', 'alt' => 'A'] + $link);
            self::assertStringNotContainsString('<a', $html, json_encode($link) ?: '');
            self::assertStringContainsString('<img', $html);
        }
        $none = $this->render('image', ['image' => 'missingblob1', 'url' => '/shop']);
        self::assertStringNotContainsString('<a', $none, 'no picture, no empty link');
    }

    public function testALinkedImageWithNoAltTextIsNamedByItsCaption(): void
    {
        $html = $this->render('image', ['image' => 'linkimg00001', 'caption' => 'Spring sale', 'url' => '/sale']);
        self::assertStringContainsString(
            '<a class="thallo-block-image__link" href="/sale" aria-label="Spring sale">',
            $html,
        );
    }

    public function testAGalleryKeepsItsOwnLinkAndDropsTheImages(): void
    {
        $html = $this->render('gallery', ['items' => [[
            'id' => 'galleryimg01', 'type' => 'image',
            'data' => ['image' => 'linkimg00001', 'alt' => 'A', 'url' => '/elsewhere'],
        ]]]);
        self::assertStringContainsString('thallo-block-gallery__item', $html);
        self::assertStringNotContainsString('thallo-block-image__link', $html);
        self::assertStringNotContainsString('/elsewhere', $html);
        self::assertSame(1, substr_count($html, '<a '));
    }

    public function testAContainerWithAUrlIsCoveredByALinkUnderItsContent(): void
    {
        $html = $this->render('container', [
            'url' => '/menu',
            'link_label' => 'See the menu',
            'content' => [
                ['id' => 'ctnheading01', 'type' => 'heading', 'data' => ['text' => 'Our menu']],
                ['id' => 'ctnbutton001', 'type' => 'button', 'data' => ['label' => 'Book', 'url' => '/book']],
            ],
        ]);
        self::assertMatchesRegularExpression(
            '~<a class="thallo-block-link thallo-block-container__link" href="/menu" aria-label="See the menu"></a>'
                . '\s*<div[^>]*class="[^"]*thallo-block-container__inner~',
            $html,
            'the cover comes before the content, so the content draws over it',
        );
        self::assertMatchesRegularExpression('~class="[^"]*thallo-block-container--linked~', $html);
        self::assertStringContainsString('href="/book"', $html, 'its own button stays a link');
        self::assertStringNotContainsString('target=', $html);
    }

    public function testAContainersLinkIsNamedByItsFirstHeadingOrText(): void
    {
        $heading = $this->render('container', ['url' => '/menu', 'new_tab' => true, 'content' => [
            ['id' => 'ctnheading01', 'type' => 'heading', 'data' => ['text' => 'Our menu']],
        ]]);
        self::assertStringContainsString(
            'href="/menu" target="_blank" rel="noopener noreferrer" aria-label="Our menu"></a>',
            $heading,
        );

        $text = $this->render('container', ['url' => '/menu', 'content' => [
            ['id' => 'ctnrich00001', 'type' => 'rich_text', 'data' => ['body' => '<p>Lunch <em>daily</em></p>']],
        ]]);
        self::assertStringContainsString('href="/menu" aria-label="Lunch daily"></a>', $text);
    }

    public function testAContainerWithoutAUsableUrlHasNoCover(): void
    {
        foreach ([[], ['url' => ''], ['url' => 'javascript:alert(1)']] as $link) {
            $html = $this->render('container', ['link_label' => 'X', 'content' => []] + $link);
            self::assertStringNotContainsString('thallo-block-link', $html, json_encode($link) ?: '');
            self::assertStringNotContainsString('--linked', $html);
        }
    }

    public function testBothBlocksDeclareTheLinkFields(): void
    {
        $types = \Thallo\Core\Content\Blocks\StarterBlockTypes::definitions();
        $names = static function (string $slug) use ($types): array {
            foreach ($types as $type) {
                if ($type['slug'] === $slug) {
                    return array_column($type['schema'], 'type', 'name');
                }
            }
            return [];
        };
        self::assertSame(['url' => 'string', 'new_tab' => 'boolean'], array_intersect_key(
            $names('image'),
            ['url' => 1, 'new_tab' => 1],
        ));
        self::assertSame(['url' => 'string', 'new_tab' => 'boolean', 'link_label' => 'string'], array_intersect_key(
            $names('container'),
            ['url' => 1, 'new_tab' => 1, 'link_label' => 1],
        ));
    }
}
