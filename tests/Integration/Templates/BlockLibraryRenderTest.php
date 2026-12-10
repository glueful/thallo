<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Templates;

use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\StarterBlockTypes;
use Thallo\Core\Content\Schema\ContentTypeSchema;
use Thallo\Core\Content\Validation\FieldValidator;
use Thallo\Core\Content\Validation\ValidationException;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\ThemeLocator;
use Thallo\Render\TwigFactory;
use Twig\Environment;
use Thallo\Core\Tests\Support\ThemeFixture;

/**
 * The block-library expansion's load-bearing render matrix (spec §8) — the
 * pieces StarterTemplatesTest's sweep doesn't pin: the container's style
 * attribute (the injection surface, asserted verbatim), video-embed failure
 * modes, html verbatim output, shortcode template resolution, the logo
 * fallback chain, and per-instance group identity for accordion/tabs.
 */
final class BlockLibraryRenderTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    /**
     * Every test renders settings through the block types' style declarations: synced here, so no test
     * depends on another having synced them first (the container layout test failed run alone).
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
    }

    private function env(string $theme = 'default'): Environment
    {
        $base = $this->appContext()->getBasePath();
        return (new TwigFactory(
            new ThemeLocator($theme, $base . '/themes'),
            $this->container()->get(RenderContextExtension::class),
            $base . '/storage/cache/twig',
        ))->environment();
    }

    /** @param list<array<string,mixed>> $list */
    private function render(array $list): string
    {
        return $this->env()->createTemplate('{{ blocks(list) }}')->render(['list' => $list]);
    }

    /** @return ContentTypeSchema the seeded container schema, parsed */
    private function containerSchema(): ContentTypeSchema
    {
        foreach (StarterBlockTypes::definitions() as $def) {
            if ($def['slug'] === 'container') {
                return ContentTypeSchema::fromArray($def['schema']);
            }
        }
        self::fail('container definition missing');
    }

    public function testContainerOverlayIsAChoiceAndNothingIsInline(): void
    {
        $out = $this->render([[
            'id' => 'c1', 'type' => 'container',
            'data' => ['overlay' => 'dark', 'overlay_opacity' => '25', 'content' => []],
        ]]);
        self::assertStringContainsString('thallo-block-container--overlay-dark', $out);
        self::assertStringContainsString('thallo-block-container--overlay-25', $out);
        self::assertStringContainsString('thallo-block-container__overlay', $out);
        self::assertStringNotContainsString('style=', $out);

        // No overlay -> no layer; an unknown opacity step degrades to 50.
        $bare = $this->render([['id' => 'c2', 'type' => 'container', 'data' => ['content' => []]]]);
        self::assertStringNotContainsString('__overlay', $bare);
        $odd = $this->render([[
            'id' => 'c3', 'type' => 'container',
            'data' => ['overlay' => 'light', 'overlay_opacity' => '99', 'content' => []],
        ]]);
        self::assertStringContainsString('thallo-block-container--overlay-50', $odd);
    }

    public function testAContainersOverlayCanBeSetPerWidthInItsStyle(): void
    {
        // Dark at half strength on a phone and none from lg: the layer is drawn, and the root
        // carries a class per width that the theme's overlay reads.
        $this->syncBlockStyleDeclarations();
        $out = $this->render([[
            'id' => 'co', 'type' => 'container',
            'data' => ['content' => []],
            'settings' => ['style' => ['overlay' => [
                'tone' => ['base' => ['type' => 'choice', 'value' => 'dark'],
                    'lg' => ['type' => 'choice', 'value' => 'none']],
                'opacity' => ['base' => ['type' => 'choice', 'value' => '50']],
            ]]],
        ]]);
        $root = $this->rootTag($out, 'thallo-block-container');
        self::assertStringContainsString('t-ovtone-dark', $root);
        self::assertStringContainsString('lg:t-ovtone-none', $root);
        self::assertStringContainsString('t-ovopacity-50', $root);
        self::assertStringContainsString('thallo-block-container__overlay', $out);
        self::assertStringNotContainsString('style=', $out);

        // The Overlay field still works alone, and a style with no overlay draws no layer.
        $plain = $this->render([[
            'id' => 'cp', 'type' => 'container', 'data' => ['content' => []],
            'settings' => ['style' => ['radius' => ['type' => 'token', 'value' => 'radius.lg']]],
        ]]);
        self::assertStringNotContainsString('__overlay', $plain);
    }

    public function testContainerColoursCornersAndSpacingAreSettingsOnTheRoot(): void
    {
        $this->syncBlockStyleDeclarations();
        $out = $this->render([[
            'id' => 'cs', 'type' => 'container',
            'data' => ['content' => []],
            'settings' => ['style' => [
                'colors' => ['surface' => ['type' => 'token', 'value' => 'color.surface']],
                'radius' => ['type' => 'token', 'value' => 'radius.lg'],
                'shadow' => ['base' => ['type' => 'token', 'value' => 'shadow.md']],
                'spacing' => ['padding' => ['top' => ['base' => ['type' => 'token', 'value' => 'spacing.2xl']]]],
                'border' => [
                    'width' => ['type' => 'choice', 'value' => 'thin'],
                    'style' => ['type' => 'choice', 'value' => 'dashed'],
                ],
            ]],
        ]]);
        $root = $this->rootTag($out, 'thallo-block-container');
        foreach (['t-bg-surface', 't-radius-lg', 't-shadow-md', 't-pt-2xl', 't-bw-thin', 't-bs-dashed'] as $utility) {
            self::assertStringContainsString(' ' . $utility, $root);
        }
        self::assertStringNotContainsString('style=', $out);
        self::assertStringNotContainsString('thallo-shadow-', $out);
    }

    /** Black is a colour token like white: a background and a text colour, compiled to #000000. */
    public function testABlockCanBeBlackOnTheBackgroundAndInItsText(): void
    {
        $this->syncBlockStyleDeclarations();
        $out = $this->render([[
            'id' => 'bk', 'type' => 'container',
            'data' => ['content' => []],
            'settings' => ['style' => ['colors' => [
                'surface' => ['type' => 'token', 'value' => 'color.black'],
                'text' => ['type' => 'token', 'value' => 'color.black'],
            ]]],
        ]]);
        $root = $this->rootTag($out, 'thallo-block-container');
        self::assertStringContainsString(' t-bg-black', $root);
        self::assertStringContainsString(' t-fg-black', $root);

        $base = $this->container()->get(\Glueful\Bootstrap\ApplicationContext::class)->getBasePath();
        $css = \Thallo\Render\Style\StyleCompiler::compile(
            (new \Thallo\Render\ThemeLocator('default', $base . '/themes'))->vocabulary(),
        );
        self::assertStringContainsString('--t-color-black: #000000;', $css);
        self::assertStringContainsString(
            '.t-bg-black { --t-surface: var(--t-color-black); background: var(--t-color-black); }',
            $css,
        );
        self::assertStringContainsString(
            '.t-fg-black { --t-text: var(--t-color-black); color: var(--t-color-black); }',
            $css,
        );
    }

    public function testContainerRejectsAnUnknownOverlayAndDropsTheRetiredLayoutFields(): void
    {
        $schema = $this->containerSchema();
        // The Overlay is a style setting now (overlay control spec, Part 3), but the data key stays
        // accepted for a release cycle, allowlisted, where a Container is written.
        try {
            $this->container()->get(FieldValidator::class)->validate(
                ContentTypeSchema::fromArray([['name' => 'body', 'type' => 'blocks']]),
                ['body' => [['id' => 'oc1', 'type' => 'container', 'data' => ['overlay' => 'red; }body{']]]],
            );
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('body.0.overlay', $e->errors());
        }

        // The element is allowlisted like every other enum.
        try {
            (new FieldValidator())->validate($schema, ['element' => 'script']);
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('element', $e->errors());
        }

        // The nine layout fields are gone (container-layout spec §4). Validation keeps known keys
        // only, so they cannot be stored on a container: what comes back carries none of them.
        $clean = (new FieldValidator())->validate($schema, [
            'width' => 'contained', 'min_height' => 'half', 'content_align' => 'center',
            'layout' => 'flex', 'flex_direction' => 'row', 'justify' => 'between',
            'align_items' => 'center', 'flex_wrap' => 'wrap',
            'gap' => ['type' => 'token', 'value' => 'spacing.lg'],
        ]);
        $retiredFields = [
            'width', 'min_height', 'content_align', 'layout', 'flex_direction',
            'justify', 'align_items', 'flex_wrap', 'gap',
        ];
        foreach ($retiredFields as $retired) {
            self::assertArrayNotHasKey($retired, $clean, $retired);
        }
    }

    /** The opening tag carrying `$class`. */
    private function rootTag(string $html, string $class): string
    {
        $pattern = '~<[a-z0-9]+[^>]*\\b' . preg_quote($class, '~') . '\\b[^>]*>~';
        self::assertSame(1, preg_match($pattern, $html, $m), $class);
        return $m[0];
    }

    public function testVideoEmbedBuildsIframesOnlyForParseableUrls(): void
    {
        $good = $this->render([['id' => 'v1', 'type' => 'video', 'data' => [
            'source' => 'embed', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]]]);
        self::assertStringContainsString(
            'src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"',
            $good,
        );

        foreach (['https://evil.test/watch?v=x', 'javascript:alert(1)', 'not a url'] as $bad) {
            $out = $this->render([['id' => 'v2', 'type' => 'video', 'data' => [
                'source' => 'embed', 'url' => $bad,
            ]]]);
            self::assertStringNotContainsString('<iframe', $out, $bad);
            self::assertStringNotContainsString('evil.test', $out, $bad);
        }
    }

    public function testHtmlBlockRendersVerbatim(): void
    {
        // Raw by design (trusted-editor opt-in; the type seeds DEACTIVATED —
        // rendering is a pure template convention and ignores active state,
        // so pre-existing content keeps rendering after a deactivation).
        $out = $this->render([['id' => 'h1', 'type' => 'html', 'data' => [
            'code' => '<div data-widget="x"><script>init()</script></div>',
        ]]]);
        self::assertStringContainsString('<div data-widget="x"><script>init()</script></div>', $out);
    }

    protected function tearDown(): void
    {
        $dir = $this->appContext()->getBasePath() . '/themes/testsc';
        if (is_dir($dir)) {
            foreach (
                new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::CHILD_FIRST,
                ) as $f
            ) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($dir);
        }
        parent::tearDown();
    }

    public function testCopyrightShortcodeRendersDynamicYear(): void
    {
        // The pack default theme SHIPS shortcodes/copyright.twig: the © symbol,
        // a server-rendered year (rolls over automatically), name from params
        // falling back to site.name, optional since-range.
        $year = date('Y');
        $out = $this->env()->createTemplate('{{ blocks(list) }}')->render([
            'list' => [['id' => 'cw1', 'type' => 'shortcode', 'data' => [
                'name' => 'copyright', 'params' => ['name' => 'Acme Co', 'since' => '2020'],
            ]]],
            'site' => ['name' => 'Thallo'],
        ]);
        self::assertStringContainsString("© 2020–{$year} Acme Co", $out);

        // No params: the site name from context, plain current year.
        $plain = $this->env()->createTemplate('{{ blocks(list) }}')->render([
            'list' => [['id' => 'cw2', 'type' => 'shortcode', 'data' => [
                'name' => 'copyright', 'params' => [],
            ]]],
            'site' => ['name' => 'Thallo'],
        ]);
        self::assertStringContainsString("© {$year} Thallo", $plain);
    }

    public function testShortcodeRendersThemeTemplateWithParamsOrNothing(): void
    {
        // The APP theme dir provides the shortcode (the primary convention:
        // themes ship shortcodes/{name}.twig; DB overrides ride the same
        // hierarchy in the full pipeline).
        // A NAMED app theme ships the shortcode (an app theme literally named
        // 'default' is never overlaid — ThemeLocator rule); every other
        // template falls back per-template to the pack default.
        $base = $this->appContext()->getBasePath() . '/themes/testsc';
        mkdir($base . '/templates/shortcodes', 0777, true);
        ThemeFixture::write($base, 'testsc');
        file_put_contents($base . '/templates/shortcodes/promo.twig', 'PROMO[{{ params.code }}]');

        $hit = $this->env('testsc')->createTemplate('{{ blocks(list) }}')->render(['list' => [
            ['id' => 's1', 'type' => 'shortcode', 'data' => [
                'name' => 'promo', 'params' => ['code' => 'X1'],
            ]],
        ]]);
        self::assertStringContainsString('PROMO[X1]', $hit);
        self::assertStringContainsString('data-shortcode="promo"', $hit);

        // Missing template -> empty inner, never an error.
        $miss = $this->render([['id' => 's2', 'type' => 'shortcode', 'data' => [
            'name' => 'nope', 'params' => [],
        ]]]);
        self::assertStringNotContainsString('PROMO', $miss);

        // Traversal-shaped names render NOTHING (defense in depth under the schema pattern).
        $bad = $this->render([['id' => 's3', 'type' => 'shortcode', 'data' => [
            'name' => '../entry', 'params' => [],
        ]]]);
        self::assertStringNotContainsString('data-shortcode', $bad);
    }

    public function testLogoFallsBackToTheSiteName(): void
    {
        // No site_logo setting bound in this env -> site_logo() is null; the
        // block renders the site name from the blocks() context passthrough.
        $out = $this->env()->createTemplate('{{ blocks(list) }}')->render([
            'site' => ['name' => 'Acme'],
            'list' => [['id' => 'l1', 'type' => 'logo', 'data' => ['link_home' => true]]],
        ]);
        self::assertStringContainsString('<span class="thallo-block-logo__name">Acme</span>', $out);
        self::assertStringContainsString('href="/"', $out);
        self::assertStringNotContainsString('<img', $out);
    }

    public function testLogoBlockRendersTheDarkPairOnlyWhenTheVariantIsSet(): void
    {
        // Container-wired path: EngineSiteLogoProvider over GeneralSettings +
        // the real MediaUrlResolver (public blobs only).
        $seedBlob = function (): string {
            $uuid = \Glueful\Helpers\Utils::generateNanoID();
            $this->connection()->table('blobs')->insert([
                'uuid' => $uuid, 'name' => 'logo.png', 'mime_type' => 'image/png',
                'size' => 1, 'url' => 'uploads/logo.png', 'visibility' => 'public',
                'status' => 'active', 'created_by' => 'user00000001',
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            return $uuid;
        };
        $store = $this->container()->get(\Thallo\Core\Settings\SettingsStore::class);
        $render = fn(): string => $this->render([
            ['id' => 'l1', 'type' => 'logo', 'data' => ['link_home' => true]],
        ]);

        // Light-only regression: the single un-suffixed image, no modifier.
        $light = $seedBlob();
        $store->putMany(['site_logo' => $light]);
        $out = $render();
        self::assertStringContainsString('<img class="thallo-block-logo__image" src="', $out);
        self::assertStringNotContainsString('--has-dark', $out);
        self::assertStringNotContainsString('__image--dark', $out);

        // Dark set: the modifier + the light/dark pair.
        $dark = $seedBlob();
        $store->putMany(['site_logo_dark' => $dark]);
        $out = $render();
        self::assertStringContainsString('thallo-block-logo--has-dark', $out);
        self::assertStringContainsString('thallo-block-logo__image--light', $out);
        self::assertStringContainsString('thallo-block-logo__image--dark', $out);
        self::assertStringContainsString('/blobs/' . $dark, $out);
    }

    public function testAnImageBlockWithoutItsOwnAltUsesTheFilesAltTextAndCaption(): void
    {
        // Alt text and a caption set on the file in the media library reached no page: the Image
        // block read its own fields only, so a blank alt shipped as alt="".
        $uuid = \Glueful\Helpers\Utils::generateNanoID();
        $this->connection()->table('blobs')->insert([
            'uuid' => $uuid, 'name' => 'harbour.png', 'mime_type' => 'image/png',
            'size' => 1, 'url' => 'uploads/harbour.png', 'visibility' => 'public',
            'status' => 'active', 'created_by' => 'user00000001',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->connection()->table('media_meta')->insert([
            'blob_uuid' => $uuid, 'alt_text' => 'Boats in the harbour at dusk', 'caption' => 'Oban, 2026',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $fallback = $this->render([['id' => 'imf', 'type' => 'image', 'data' => ['image' => $uuid]]]);
        self::assertStringContainsString('alt="Boats in the harbour at dusk"', $fallback);
        self::assertStringContainsString('<figcaption>Oban, 2026</figcaption>', $fallback);

        // The block's own alt and caption still win.
        $own = $this->render([['id' => 'imo', 'type' => 'image', 'data' => [
            'image' => $uuid, 'alt' => 'A harbour', 'caption' => 'Mine',
        ]]]);
        self::assertStringContainsString('alt="A harbour"', $own);
        self::assertStringNotContainsString('Oban, 2026', $own);
    }

    public function testAnImageTakesAnExactWidthHeightOrBothAndCanFillItsColumn(): void
    {
        // Exact sizes are the <img>'s width and height attributes — attributes, never inline
        // style. One alone leaves the other to the picture's proportions; both make a box the
        // picture fills, cropped (the theme's object-fit), and Fill makes it the column's width.
        $uuid = \Glueful\Helpers\Utils::generateNanoID();
        $this->connection()->table('blobs')->insert([
            'uuid' => $uuid, 'name' => 'size.png', 'mime_type' => 'image/png',
            'size' => 1, 'url' => 'uploads/size.png', 'visibility' => 'public',
            'status' => 'active', 'created_by' => 'user00000001',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $img = function (array $data) use ($uuid): string {
            $out = $this->render([['id' => 'imz', 'type' => 'image', 'data' => ['image' => $uuid] + $data]]);
            self::assertStringNotContainsString('style=', $out);
            self::assertSame(1, preg_match('~<img [^>]*>~', $out, $m), $out);
            return $m[0];
        };
        $w = $img(['width' => 480]);
        self::assertStringContainsString(' width="480"', $w);
        self::assertStringNotContainsString(' height=', $w);
        // The browser picks a source for 480px, not for the whole screen.
        self::assertStringContainsString('sizes="(max-width: 480px) 100vw, 480px"', $w);

        $h = $img(['height' => 300]);
        self::assertStringContainsString(' height="300"', $h);
        self::assertStringNotContainsString(' width=', $h);

        $both = $img(['width' => 480, 'height' => 300.4]);
        self::assertStringContainsString(' width="480"', $both);
        self::assertStringContainsString(' height="300"', $both, 'whole pixels');

        // Fill: the column's width — a width in pixels gives way to it; a height still applies.
        $fill = $this->render([['id' => 'imf', 'type' => 'image', 'data' => [
            'image' => $uuid, 'fill' => true, 'width' => 480, 'height' => 300,
        ]]]);
        self::assertStringContainsString('class="thallo-block thallo-block-image thallo-block-image--fill"', $fill);
        self::assertStringNotContainsString(' width="480"', $fill);
        self::assertStringContainsString(' height="300"', $fill);

        // Nothing usable, nothing emitted: zero, negative, text.
        foreach ([0, -20, 'wide'] as $bad) {
            $tag = $img(['width' => $bad, 'height' => $bad]);
            self::assertStringNotContainsString(' width=', $tag);
            self::assertStringNotContainsString(' height=', $tag);
        }
    }

    public function testImageBlockSizesThroughSettingsAndNeverInline(): void
    {
        $uuid = \Glueful\Helpers\Utils::generateNanoID();
        $this->connection()->table('blobs')->insert([
            'uuid' => $uuid, 'name' => 'pic.png', 'mime_type' => 'image/png',
            'size' => 1, 'url' => 'uploads/pic.png', 'visibility' => 'public',
            'status' => 'active', 'created_by' => 'user00000001',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->syncBlockStyleDeclarations();

        // A width token on the root, corners on the picture (visual builder spec §7.2).
        $out = $this->render([
            ['id' => 'im1', 'type' => 'image', 'data' => ['image' => $uuid, 'alt' => 'A'], 'settings' => ['style' => [
                'width' => ['base' => ['type' => 'token', 'value' => 'width.container']],
                'radius' => ['type' => 'token', 'value' => 'radius.lg'],
            ]]],
        ]);
        self::assertSame(1, preg_match('~<figure class="thallo-block thallo-block-image t-w-container">~', $out));
        self::assertSame(1, preg_match('~<img class="thallo-block-image__img t-radius-lg"~', $out));
        self::assertStringNotContainsString('style=', $out);
        self::assertStringNotContainsString('thallo-block-image--', $out);

        // No settings: the theme's own sizing, still nothing inline.
        $out = $this->render([
            ['id' => 'im3', 'type' => 'image', 'data' => ['image' => $uuid]],
        ]);
        self::assertStringContainsString('<figure class="thallo-block thallo-block-image">', $out);
        self::assertStringNotContainsString('style=', $out);
    }

    public function testFileBlockRendersDownloadLinkAndNewTabViewLink(): void
    {
        $uuid = \Glueful\Helpers\Utils::generateNanoID();
        $this->connection()->table('blobs')->insert([
            'uuid' => $uuid, 'name' => 'spec.pdf', 'mime_type' => 'application/pdf',
            'size' => 1, 'url' => 'uploads/spec.pdf', 'visibility' => 'public',
            'status' => 'active', 'created_by' => 'user00000001',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);

        // Default: a forced-download link carrying the label.
        $out = $this->render([
            ['id' => 'f1', 'type' => 'file', 'data' => ['file' => $uuid, 'label' => 'Spec sheet']],
        ]);
        self::assertStringContainsString('class="thallo-block-file__link"', $out);
        self::assertStringContainsString('/blobs/' . $uuid, $out);
        self::assertStringContainsString('download', $out);
        self::assertStringContainsString('>Spec sheet</span>', $out);

        // new_tab → view in a new tab (target _blank + noopener), no download attr;
        // absent label falls back to "Download".
        $out = $this->render([
            ['id' => 'f2', 'type' => 'file', 'data' => ['file' => $uuid, 'new_tab' => true]],
        ]);
        self::assertStringContainsString('target="_blank"', $out);
        self::assertStringContainsString('rel="noopener noreferrer"', $out);
        self::assertStringNotContainsString(' download', $out);
        self::assertStringContainsString('>Download</span>', $out);
    }

    public function testAccordionAndTabsGroupsAreScopedPerBlockInstance(): void
    {
        $accordion = static fn (string $id): array => ['id' => $id, 'type' => 'accordion', 'data' => [
            'multiple' => false,
            'items' => [['id' => $id . 'i', 'type' => 'accordion_item',
                'data' => ['question' => 'Q', 'answer' => '<p>A</p>']]],
        ]];
        $out = $this->render([$accordion('accblock0001'), $accordion('accblock0002')]);
        self::assertStringContainsString('name="accordion-accblock0001"', $out);
        self::assertStringContainsString('name="accordion-accblock0002"', $out);

        $tabs = static fn (string $id): array => ['id' => $id, 'type' => 'tabs', 'data' => [
            'items' => [['id' => $id . 't', 'type' => 'tab', 'data' => ['label' => 'L', 'content' => []]]],
        ]];
        $out = $this->render([$tabs('tabsblock001'), $tabs('tabsblock002')]);
        self::assertStringContainsString('name="tabs-tabsblock001"', $out);
        self::assertStringContainsString('name="tabs-tabsblock002"', $out);
        self::assertStringContainsString('id="tabs-tabsblock001-1"', $out);
        self::assertStringContainsString('id="tabs-tabsblock002-1"', $out);
    }

    public function testTabsFloorCarriesNoAriaAndEnhancedModeCssStandsReady(): void
    {
        // Honest floor (theme-runtime spec §4): radios+labels are NOT tabs
        // semantics, so the server markup carries NO role= at all — the runtime's
        // tabs module adds real tab semantics when it enhances.
        $out = $this->render([['id' => 'tabsblock001', 'type' => 'tabs', 'data' => [
            'items' => [['id' => 'tabsblock01t', 'type' => 'tab', 'data' => ['label' => 'L', 'content' => []]]],
        ]]]);
        self::assertStringNotContainsString('role=', $out);

        // Enhanced mode owns panel visibility via [hidden] (marker-scoped rules
        // AFTER the floor rules) — pinned as strings so the handoff can't be
        // silently dropped from the theme CSS.
        $css = (string) file_get_contents(
            $this->appContext()->getBasePath()
                . '/packages/thallo-render/themes/default/assets/blocks.css',
        );
        self::assertStringContainsString(
            '.thallo-block-tabs[data-thallo-enhanced~="tabs"] .thallo-block-tabs__panel { display: block; }',
            $css,
        );
        self::assertStringContainsString(
            '.thallo-block-tabs[data-thallo-enhanced~="tabs"] .thallo-block-tabs__panel[hidden] { display: none; }',
            $css,
        );
    }

    public function testSeparatorClampsToTheContainerLikeEveryRootLeafAndReleasesInFullLayout(): void
    {
        // A page-level separator spans the page's width, not the viewport: the same clamp the
        // other self-governed leaves carry (button, tabs, video…), released by the full layout.
        $css = (string) file_get_contents(
            $this->appContext()->getBasePath() . '/packages/thallo-render/themes/default/assets/blocks.css',
        );
        self::assertMatchesRegularExpression(
            '~\.thallo-block-separator \{[^}]*max-width: var\(--container\);'
            . '[^}]*margin-inline: auto;[^}]*padding-inline: var\(--space-4\);~s',
            $css,
        );
        self::assertDoesNotMatchRegularExpression('~\.thallo-block-separator \{[^}]*width: 100%~s', $css);
        self::assertStringContainsString('.layout--full .thallo-block-separator', $css);
    }

    public function testCtaDescriptionFollowsThePanelTextColourAndTheLinksRowAligns(): void
    {
        // The Style tab's text colour lands on the CTA panel; the description must derive from it
        // (currentColor) rather than pin var(--muted), or the colour never reaches it.
        $css = (string) file_get_contents(
            $this->appContext()->getBasePath() . '/packages/thallo-render/themes/default/assets/blocks.css',
        );
        self::assertMatchesRegularExpression(
            '~\.thallo-block-cta__description \{[^}]*color: color-mix\(in srgb, currentColor~s',
            $css,
        );
        foreach (['start' => 'flex-start', 'center' => 'center', 'end' => 'flex-end'] as $align => $justify) {
            self::assertStringContainsString(
                ".thallo-block-cta--links-{$align} .thallo-block-cta__links { justify-content: {$justify}; }",
                $css,
            );
        }
    }

    public function testCarouselBaseIsPureScrollSnapAndLayoutLoadsBlocksJsOnce(): void
    {
        $out = $this->render([['id' => 'cr1', 'type' => 'carousel', 'data' => [
            'arrows' => true, 'dots' => true, 'autoplay' => true,
            'slides' => [['id' => 'crq', 'type' => 'rich_text', 'data' => ['body' => '<p>S</p>']]],
        ]]]);
        // No server-side controls markup, no inline JS — data-attrs only.
        self::assertStringContainsString('data-arrows="1"', $out);
        self::assertStringNotContainsString('__prev', $out);
        self::assertStringNotContainsString('__dots', $out);
        self::assertStringNotContainsString('<script', $out);

        // The default layout loads the enhancement runtime ONCE, deferred
        // (theme-runtime spec §2.3: the package-owned runtime, not a theme asset).
        $layout = (string) file_get_contents(
            $this->appContext()->getBasePath()
                . '/packages/thallo-render/themes/default/templates/layout.twig',
        );
        self::assertSame(1, substr_count($layout, 'runtime_script()'));
        self::assertStringContainsString('<script defer', $layout);
    }

    public function testSeededBlockTypesStayRegisteredWithTheHtmlOptIn(): void
    {
        // The registry honors seeded-inactive (spec §2): html exists but off — as the seed made it.
        $row = (new BlockTypeRepository($this->connection()))->findBySlug('html');
        self::assertNotNull($row, 'html is seeded');
        self::assertSame(0, (int) $row['active']);
    }

    public function testSocialLinksRenderBrandIconsWithAccessibleLabels(): void
    {
        $out = $this->render([[
            'id' => 'soc1', 'type' => 'social_links',
            'data' => ['items' => [
                ['id' => 'soc1a', 'type' => 'social_link',
                    'data' => ['icon' => 'brand:github', 'url' => 'https://github.com/acme']],
            ]],
        ]]);
        self::assertStringContainsString('<svg', $out);
        self::assertStringContainsString('fill="currentColor"', $out);
        self::assertStringContainsString('aria-label="github"', $out); // label falls back to the brand name
        self::assertStringContainsString('href="https://github.com/acme"', $out);
    }

    /** Seed 'main': about (plain), services (own url, child web, grandchild seo). */
    private function seedNavMenu(): void
    {
        $menus = $this->container()->get(\Thallo\Navigation\MenuRepository::class);
        $menu = $menus->createMenu('main', 'Main');
        $now = gmdate('Y-m-d H:i:s');
        $row = static fn (string $uuid, ?string $parent, int $pos, string $url, string $label): array => [
            'uuid' => $uuid, 'parent_uuid' => $parent, 'position' => $pos, 'kind' => 'url',
            'entry_uuid' => null, 'url' => $url, 'labels' => json_encode(['en' => $label]),
            'created_at' => $now, 'updated_at' => $now,
        ];
        $menus->replaceTree((string) $menu['uuid'], 0, [
            $row('navitem00001', null, 0, '/about', 'About'),
            $row('navitem00002', null, 1, '/services', 'Services'),
            $row('navitem00003', 'navitem00002', 0, '/services/web', 'Web'),
            $row('navitem00004', 'navitem00003', 0, '/services/web/seo', 'SEO'),
        ]);
    }

    public function testNavigationRendersTreeWithHoverSubmenus(): void
    {
        $this->seedNavMenu();
        $out = $this->render([[
            'id' => 'nav2a', 'type' => 'navigation',
            'data' => ['menu' => 'main', 'align' => 'center', 'size' => 'lg',
                'variant' => 'pill', 'color' => 'primary', 'highlight' => 'underline'],
        ]]);
        foreach (
            [
            'thallo-block-navigation--align-center', 'thallo-block-navigation--size-lg',
            'thallo-block-navigation--pill', 'thallo-block-navigation--color-primary',
            'thallo-block-navigation--highlight-underline', 'thallo-block-navigation--reveal-hover',
            'thallo-block-navigation--submenu-dropdown',
            ] as $token
        ) {
            self::assertStringContainsString($token, $out);
        }
        self::assertStringContainsString('__item--parent', $out);   // services has children
        // Unified tree (theme-runtime spec §3.2): hover mode renders the SAME
        // details/summary parent as click mode — only the reveal modifier differs.
        self::assertStringContainsString(
            '<details class="thallo-block-navigation__details" name="nav-nav2a"',
            $out,
        );
        self::assertStringContainsString('href="/services/web/seo"', $out); // grandchild FLATTENED in
        self::assertStringContainsString('<svg', $out);             // chevron-down indicator default
    }

    public function testNavigationUnifiedMarkupUsesSummaryTogglesOnly(): void
    {
        $this->seedNavMenu();
        // Hover mode (the default): previously an <a>/<span> toggle — now the
        // one details/summary form (theme-runtime spec §3.2, no aria-haspopup).
        $out = $this->render([[
            'id' => 'nav5a', 'type' => 'navigation', 'data' => ['menu' => 'main'],
        ]]);
        self::assertStringNotContainsString('aria-haspopup', $out);
        self::assertDoesNotMatchRegularExpression('#<a[^>]*data-nav-toggle#', $out);
        self::assertDoesNotMatchRegularExpression('#<span[^>]*data-nav-toggle#', $out);
        // Every toggle is a <summary> — and there is at least one.
        $summaryToggles = preg_match_all('#<summary[^>]*data-nav-toggle#', $out);
        self::assertGreaterThan(0, $summaryToggles);
        self::assertSame(substr_count($out, 'data-nav-toggle'), $summaryToggles);
        // The panel prepends the parent's own link as the FIRST sublink in BOTH
        // modes now (the summary swallows the URL in every mode).
        self::assertMatchesRegularExpression(
            '#data-nav-panel>\s*<li[^>]*>\s*<a class="thallo-block-navigation__sublink" href="/services"#',
            $out,
        );
    }

    public function testNavigationLinkOpensANewWindowWhenTheItemSaysSo(): void
    {
        // "Open in a new window" is per item. The anchor carries rel alongside target — without
        // it the opened page gets a handle on this one — and says so to a screen reader, which
        // otherwise has no way to know the tab changed.
        $menus = $this->container()->get(\Thallo\Navigation\MenuRepository::class);
        $menu = $menus->createMenu('main', 'Main');
        $now = gmdate('Y-m-d H:i:s');
        $row = static fn (string $uuid, int $pos, string $url, string $label, bool $newTab): array => [
            'uuid' => $uuid, 'parent_uuid' => null, 'position' => $pos, 'kind' => 'url',
            'entry_uuid' => null, 'url' => $url, 'new_tab' => $newTab,
            'labels' => json_encode(['en' => $label]), 'created_at' => $now, 'updated_at' => $now,
        ];
        $menus->replaceTree((string) $menu['uuid'], 0, [
            $row('navitem00010', 0, 'https://example.test', 'Status', true),
            $row('navitem00011', 1, '/about', 'About', false),
        ]);

        $out = $this->render([[
            'id' => 'nav9a', 'type' => 'navigation', 'data' => ['menu' => 'main'],
        ]]);

        self::assertMatchesRegularExpression(
            '#<a[^>]*href="https://example\.test"[^>]*target="_blank"[^>]*rel="noopener noreferrer"#',
            $out,
        );
        self::assertStringContainsString('(opens in a new tab)', $out);
        // The item that did not ask for it is untouched: one target on the page, not two.
        self::assertSame(1, substr_count($out, 'target="_blank"'));
        self::assertDoesNotMatchRegularExpression('#<a[^>]*href="/about"[^>]*target=#', $out);
    }

    public function testNavigationRootNavCarriesAriaLabel(): void
    {
        $this->seedNavMenu();
        $default = $this->render([[
            'id' => 'nav5b', 'type' => 'navigation', 'data' => ['menu' => 'main'],
        ]]);
        self::assertStringContainsString(
            '<nav class="thallo-block-navigation__nav" aria-label="Navigation">',
            $default,
        );

        $custom = $this->render([[
            'id' => 'nav5c', 'type' => 'navigation',
            'data' => ['menu' => 'main', 'aria_label' => 'Primary'],
        ]]);
        self::assertStringContainsString('aria-label="Primary"', $custom);
    }

    public function testNavigationListIsWrappedInMobileDisclosure(): void
    {
        $this->seedNavMenu();
        $out = $this->render([[
            'id' => 'nav5d', 'type' => 'navigation', 'data' => ['menu' => 'main'],
        ]]);
        self::assertStringContainsString(
            '<details class="thallo-block-navigation__mobile" data-thallo-enhance="navigation">',
            $out,
        );
        self::assertStringContainsString(
            '<summary class="thallo-block-navigation__hamburger">'
            . '<span class="thallo-block-navigation__hamburger-icon" aria-hidden="true"></span>'
            . '<span class="thallo-block-navigation__hamburger-label">Menu</span></summary>',
            $out,
        );
        // The disclosure WRAPS the list: hamburger summary, then the list,
        // inside the same details element.
        self::assertMatchesRegularExpression(
            '#__mobile" data-thallo-enhance="navigation">\s*<summary[^>]*>.*?Menu</span></summary>\s*'
            . '<ul class="thallo-block-navigation__list">#s',
            $out,
        );
    }

    public function testNavigationClickModeUsesDetailsAndRepeatsParentUrl(): void
    {
        $this->seedNavMenu();
        $out = $this->render([[
            'id' => 'nav2b', 'type' => 'navigation',
            'data' => ['menu' => 'main', 'submenu_trigger' => 'click', 'submenu_icon' => 'none'],
        ]]);
        self::assertStringContainsString('<details class="thallo-block-navigation__details" name="nav-nav2b"', $out);
        // Parent url repeated as first child (summary swallows navigation).
        self::assertStringContainsString('href="/services"', $out);
        self::assertStringNotContainsString('<svg', $out);          // icon: none
    }

    public function testNavigationActiveStateMatchesCurrentPath(): void
    {
        $this->seedNavMenu();
        $active = $this->env()->createTemplate('{{ blocks(list) }}')->render([
            'list' => [['id' => 'nav2c', 'type' => 'navigation', 'data' => ['menu' => 'main']]],
            'current_path' => '/about',
        ]);
        self::assertStringContainsString('__item--active', $active);
        // The active link is also announced to AT (theme-runtime spec §7).
        self::assertStringContainsString('aria-current="page"', $active);

        $inactive = $this->env()->createTemplate('{{ blocks(list) }}')->render([
            'list' => [['id' => 'nav2d', 'type' => 'navigation', 'data' => ['menu' => 'main']]],
            'current_path' => '/elsewhere',
        ]);
        self::assertStringNotContainsString('__item--active', $inactive);
        self::assertStringNotContainsString('aria-current', $inactive);
    }

    public function testSocialLinkIconEnforcesBrandPrefixedStorage(): void
    {
        // P2 pin (icon-picker spec §8): the picker hiding `brand:` must never
        // be the only guard — API-written bare names 422 at the validator.
        $schema = null;
        foreach (StarterBlockTypes::definitions() as $def) {
            if ($def['slug'] === 'social_link') {
                $schema = ContentTypeSchema::fromArray($def['schema']);
            }
        }
        self::assertNotNull($schema);
        try {
            (new FieldValidator())->validate($schema, [
                'icon' => 'github', 'url' => 'https://github.com/acme',
            ]);
            self::fail('expected ValidationException for a bare brand name');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('icon', $e->errors());
        }
        $clean = (new FieldValidator())->validate($schema, [
            'icon' => 'brand:github', 'url' => 'https://github.com/acme',
        ]);
        self::assertSame('brand:github', $clean['icon']);
    }

    public function testNavigationRendersPerItemIconsWithLabelOnlyFallback(): void
    {
        $menus = $this->container()->get(\Thallo\Navigation\MenuRepository::class);
        $menu = $menus->createMenu('main', 'Main');
        $now = gmdate('Y-m-d H:i:s');
        $menus->replaceTree((string) $menu['uuid'], 0, [
            ['uuid' => 'navicon00001', 'parent_uuid' => null, 'position' => 0, 'kind' => 'url',
                'entry_uuid' => null, 'url' => '/docs', 'icon' => 'external-link',
                'labels' => json_encode(['en' => 'Docs']), 'created_at' => $now, 'updated_at' => $now],
            ['uuid' => 'navicon00002', 'parent_uuid' => null, 'position' => 1, 'kind' => 'url',
                'entry_uuid' => null, 'url' => '/blog', 'icon' => 'no-such-glyph',
                'labels' => json_encode(['en' => 'Blog']), 'created_at' => $now, 'updated_at' => $now],
        ]);

        $out = $this->render([[
            'id' => 'navicn', 'type' => 'navigation',
            'data' => ['menu' => 'main', 'submenu_icon' => 'none'],
        ]]);
        self::assertStringContainsString('<svg', $out);            // external-link rendered
        self::assertStringContainsString('Docs', $out);
        self::assertStringContainsString('Blog', $out);            // unknown icon: label alone…
        self::assertStringNotContainsString('no-such-glyph', $out); // …never the raw name
    }

    public function testNavigationRendersPerItemDescriptionsInSubmenu(): void
    {
        $menus = $this->container()->get(\Thallo\Navigation\MenuRepository::class);
        $menu = $menus->createMenu('main', 'Main');
        $now = gmdate('Y-m-d H:i:s');
        $menus->replaceTree((string) $menu['uuid'], 0, [
            ['uuid' => 'navdesc00001', 'parent_uuid' => null, 'position' => 0, 'kind' => 'url',
                'entry_uuid' => null, 'url' => '/products', 'labels' => json_encode(['en' => 'Products']),
                'created_at' => $now, 'updated_at' => $now],
            ['uuid' => 'navdesc00002', 'parent_uuid' => 'navdesc00001', 'position' => 0, 'kind' => 'url',
                'entry_uuid' => null, 'url' => '/products/cms', 'labels' => json_encode(['en' => 'CMS']),
                'descriptions' => json_encode(['en' => 'Author and publish content']),
                'created_at' => $now, 'updated_at' => $now],
        ]);

        $out = $this->render([[
            'id' => 'navdesc', 'type' => 'navigation',
            'data' => ['menu' => 'main'], // dropdown default: child renders as a sublink
        ]]);
        self::assertStringContainsString('thallo-block-navigation__subdesc', $out);
        self::assertStringContainsString('Author and publish content', $out);
    }

    public function testNavigationBlockRendersNothingForAnUnknownMenu(): void
    {
        $out = $this->render([[
            'id' => 'nav1', 'type' => 'navigation', 'data' => ['menu' => 'no-such-menu'],
        ]]);
        self::assertStringContainsString('thallo-block-navigation', $out); // root always renders
        self::assertStringNotContainsString('<nav', $out);                // but no empty nav
    }

    public function testIconBlockRendersSvgWithSizeAlignAndAccessibleLink(): void
    {
        $out = $this->render([[
            'id' => 'ic1', 'type' => 'icon',
            'data' => ['icon' => 'star', 'size' => 'large', 'align' => 'center',
                'url' => '/pricing', 'label' => 'See pricing'],
        ]]);
        self::assertStringContainsString('thallo-block-icon--large', $out);
        self::assertStringContainsString('thallo-block-icon--center', $out);
        self::assertStringContainsString('<svg', $out);
        self::assertStringContainsString('aria-label="See pricing"', $out);
        self::assertStringContainsString('href="/pricing"', $out);

        // Unlinked + unknown name: no anchor, name falls back to escaped text.
        $plain = $this->render([[
            'id' => 'ic2', 'type' => 'icon', 'data' => ['icon' => 'no-such-glyph'],
        ]]);
        self::assertStringNotContainsString('<a ', $plain);
        self::assertStringNotContainsString('<svg', $plain);
        self::assertStringContainsString('no-such-glyph', $plain);
    }

    public function testFeatureIconRendersInlineSvgForLucideNames(): void
    {
        $out = $this->render([[
            'id' => 'f1', 'type' => 'feature',
            'data' => ['icon' => 'activity', 'title' => 'Fast'],
        ]]);
        self::assertStringContainsString('<svg', $out);
        self::assertStringContainsString('thallo-icon', $out);
        self::assertStringNotContainsString('&lt;svg', $out); // not escaped text
    }

    public function testFeatureIconFallsBackToEscapedTextForNonNames(): void
    {
        // Legacy free-text icons (emoji) keep rendering as text…
        $emoji = $this->render([[
            'id' => 'f2', 'type' => 'feature',
            'data' => ['icon' => '✓', 'title' => 'Legacy'],
        ]]);
        self::assertStringContainsString('✓', $emoji);
        self::assertStringNotContainsString('<svg', $emoji);

        // …and a hostile legacy value is ESCAPED, never markup (Markup discipline).
        $hostile = $this->render([[
            'id' => 'f3', 'type' => 'feature',
            'data' => ['icon' => '<img src=x onerror=alert(1)>', 'title' => 'Hostile'],
        ]]);
        self::assertStringNotContainsString('<img', $hostile);
        self::assertStringContainsString('&lt;img', $hostile);
    }

    public function testContainerBackgroundImageIsAPositionedImageLayer(): void
    {
        $uuid = \Glueful\Helpers\Utils::generateNanoID();
        $this->connection()->table('blobs')->insert([
            'uuid' => $uuid, 'name' => 'bg.png', 'mime_type' => 'image/png',
            'size' => 1, 'url' => 'uploads/bg.png', 'visibility' => 'public',
            'status' => 'active', 'created_by' => 'user00000001',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->container()->get(RenderContextExtension::class)->resetPerRenderState();
        $out = $this->render([[
            'id' => 'cbg', 'type' => 'container',
            'data' => ['background_image' => $uuid, 'bg_size' => 'contain', 'bg_position' => 'top', 'content' => []],
        ]]);
        $classes = 'thallo-block-container__bg thallo-block-container__bg--contain thallo-block-container__bg--pos-top';
        self::assertSame(1, preg_match('~<img class="' . $classes . '"[^>]*>~', $out, $m), $out);
        self::assertStringContainsString('alt="" aria-hidden="true"', $m[0]);
        // The first image on the page takes the priority slot (storefront-performance spec §4).
        self::assertStringContainsString('loading="eager" fetchpriority="high"', $m[0]);
        self::assertStringNotContainsString('background-image', $out);
        self::assertStringNotContainsString('style=', $out);
    }

    public function testContainerBackgroundVideoUrlSupportsFilesAndEmbeds(): void
    {
        // Direct video-file URL → a native <video> layer (scheme-allowlisted src).
        $file = $this->render([[
            'id' => 'bvf', 'type' => 'container',
            'data' => ['background_video_url' => 'https://cdn.example.com/clip.mp4', 'content' => []],
        ]]);
        self::assertStringContainsString(
            '<video class="thallo-block-container__video" src="https://cdn.example.com/clip.mp4"',
            $file,
        );

        // YouTube URL → a cover iframe built from the parsed id (raw URL never in src),
        // with background autoplay/mute/loop params.
        $yt = $this->render([[
            'id' => 'bvy', 'type' => 'container',
            'data' => ['background_video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'content' => []],
        ]]);
        self::assertStringContainsString('thallo-block-container__video-cover', $yt);
        self::assertStringContainsString(
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&mute=1&loop=1&playlist=dQw4w9WgXcQ',
            $yt,
        );
        self::assertStringNotContainsString('youtube.com/watch', $yt); // raw URL never emitted

        // Vimeo URL → the background-mode player embed.
        $vm = $this->render([[
            'id' => 'bvv', 'type' => 'container',
            'data' => ['background_video_url' => 'https://vimeo.com/123456', 'content' => []],
        ]]);
        self::assertStringContainsString(
            'https://player.vimeo.com/video/123456?autoplay=1&muted=1&loop=1&background=1',
            $vm
        );

        // A junk/non-video URL is scheme-checked: mailto is dropped → no <video>, no iframe.
        $junk = $this->render([[
            'id' => 'bvj', 'type' => 'container',
            'data' => ['background_video_url' => 'javascript:alert(1)', 'content' => []],
        ]]);
        self::assertStringNotContainsString('<video', $junk);
        self::assertStringNotContainsString('__video-cover', $junk);
    }

    public function testContainerLayoutIsSettingsOnInnerAndTheRootTagIsAllowlisted(): void
    {
        // Container-layout spec §4: the flex modifier classes are gone. Arrangement is settings on
        // the `inner` target, so what the template contributes is the element and the background.
        $flex = $this->render([[
            'id' => 'cf', 'type' => 'container',
            'data' => ['element' => 'section', 'content' => []],
            'settings' => ['style' => ['layout' => [
                'display' => ['base' => ['type' => 'choice', 'value' => 'flex']],
                'direction' => ['base' => ['type' => 'choice', 'value' => 'column']],
                'gap' => ['row' => ['base' => ['type' => 'token', 'value' => 'spacing.lg']]],
            ]]],
        ]]);
        self::assertStringContainsString('<section class="thallo-block thallo-block-container', $flex);
        self::assertStringContainsString('t-display-flex', $flex);
        self::assertStringContainsString('t-dir-column', $flex);
        self::assertStringContainsString('t-gapy-lg', $flex);
        self::assertStringNotContainsString('thallo-block-container--layout-flex', $flex);
        self::assertStringNotContainsString('thallo-block-container--gap-', $flex);
        self::assertStringNotContainsString('style=', $flex);

        // The layout classes land on the content area, never on the band.
        preg_match('~<section class="([^"]*)"~', $flex, $root);
        self::assertStringNotContainsString('t-display-flex', $root[1]);

        // An unknown element is a div, and so is a missing one: a stored value never reaches the
        // markup unchecked.
        foreach (['marquee' => 'div', 'article' => 'article'] as $element => $tag) {
            $html = $this->render([[
                'id' => 'ce', 'type' => 'container',
                'data' => ['element' => $element, 'content' => []],
            ]]);
            self::assertStringContainsString('<' . $tag . ' class="thallo-block thallo-block-container', $html);
        }
        $default = $this->render([['id' => 'cd', 'type' => 'container', 'data' => ['content' => []]]]);
        self::assertStringContainsString('<div class="thallo-block thallo-block-container', $default);
    }

    public function testEntriesFunctionReturnsListAndIsPreviewReflectsAnnotation(): void
    {
        $env = $this->env();
        // No posts seeded → entries('post') is an empty list, and the call is safe.
        // is_preview() reflects the (default off) block-annotation mode.
        $out = $env->createTemplate('{{ entries("post", {limit: 3})|length }}|{{ is_preview() ? "p" : "n" }}')
            ->render([]);
        self::assertSame('0|n', $out);
    }
}
