<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Thallo\Contracts\Style\BlockStyleRegistry;
use Thallo\Contracts\Style\StyleTargets;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Templates\DatabaseTemplateLoader;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplatePolicy;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeLocator;
use Thallo\Render\TwigFactory;
use Twig\Environment;
use Twig\Error\RuntimeError;

final class BlocksRenderingTest extends AppTestCase
{
    /** Environment WITH the DB loader (block templates are DB-overridable — spec §6). */
    private function env(): Environment
    {
        $base = $this->appContext()->getBasePath();
        return (new TwigFactory(
            new ThemeLocator('default', $base . '/themes'),
            $this->container()->get(RenderContextExtension::class),
            $base . '/storage/cache/twig',
            new DatabaseTemplateLoader(
                new TemplateRepository($this->connection()),
                $this->container()->get(TemplateLinter::class),
                'default',
            ),
        ))->environment();
    }

    private function saveBlockTemplate(string $type, string $source): void
    {
        (new TemplateRepository($this->connection()))
            ->save('default', "blocks/{$type}.twig", $source, null);
    }

    public function testRendersBlocksInOrderWithThePinnedContext(): void
    {
        // Probe types without a block type row: a DB override of a declared type must style its
        // targets (StyleTargetsRenderTest / the lint gate); this test pins ordering and context.
        $this->saveBlockTemplate(
            'banner',
            'HERO[{{ index }}:{{ data.heading }}:{{ block.id }}:{{ entry.slug }}]',
        );
        $this->saveBlockTemplate('quote', 'QUOTE[{{ index }}:{{ data.text }}]');

        $out = $this->env()->createTemplate("{{ blocks(entry.fields.body) }}")->render([
            'entry' => ['slug' => 'hello', 'fields' => ['body' => [
                ['id' => 'aaaaaaaaaaaa', 'type' => 'banner', 'data' => ['heading' => 'Hi']],
                ['id' => 'bbbbbbbbbbbb', 'type' => 'quote', 'data' => ['text' => 'Words']],
            ]]],
        ]);
        self::assertStringContainsString('HERO[0:Hi:aaaaaaaaaaaa:hello]', $out);
        self::assertStringContainsString('QUOTE[1:Words]', $out);
        self::assertLessThan(strpos($out, 'QUOTE['), strpos($out, 'HERO[')); // order
    }

    public function testMissingTemplateAndMalformedItemsAreSafe(): void
    {
        $out = $this->env()->createTemplate("{{ blocks(list) }}")->render(['list' => [
            ['id' => 'x', 'type' => 'ghost', 'data' => []],   // no template anywhere
            'not-a-block',                                     // malformed → skipped
            ['id' => 'y', 'type' => '../evil', 'data' => []], // unsafe slug → skipped
        ]]);
        // Debug envs may render a placeholder; either way NOTHING throws and the
        // unsafe slug never becomes a template path.
        self::assertStringNotContainsString('evil', $out);
        $this->addToAssertionCount(1);
    }

    public function testNonListValueRendersNothing(): void
    {
        self::assertSame(
            '',
            trim($this->env()->createTemplate("{{ blocks(x) }}")->render(['x' => 'nope'])),
        );
    }

    public function testNestedBlocksComposeThroughContainerTemplates(): void
    {
        $this->saveBlockTemplate('wrapper', 'SECTION[{{ data.title }}|{{ blocks(data.content) }}]');
        $this->saveBlockTemplate('banner', 'HERO[{{ data.heading }}]');
        $out = $this->env()->createTemplate("{{ blocks(list) }}")->render(['list' => [
            ['id' => 'a', 'type' => 'wrapper', 'data' => ['title' => 'S', 'content' => [
                ['id' => 'b', 'type' => 'banner', 'data' => ['heading' => 'Inner']],
            ]]],
        ]]);
        self::assertStringContainsString('SECTION[S|HERO[Inner]]', $out);
    }

    public function testOverDeepDataRendersNothingAndTheCounterRecovers(): void
    {
        self::assertSame(
            \Thallo\Core\Content\Blocks\BlockDepth::MAX,
            RenderContextExtension::MAX_BLOCK_DEPTH,
        ); // §A2: the surfaces agree

        $this->saveBlockTemplate('nest', 'N({{ blocks(data.inner) }})');
        $this->saveBlockTemplate('leaf', 'LEAF');
        $wrap = fn (array $inner): array => ['id' => 'x', 'type' => 'nest', 'data' => ['inner' => $inner]];
        // depth 6: five nests then a leaf — the innermost list renders EMPTY; at depth 5 it renders.
        $deep = [$wrap([$wrap([$wrap([$wrap([$wrap([['id' => 'l', 'type' => 'leaf', 'data' => []]])])])])])];
        $out = $this->env()->createTemplate("{{ blocks(list) }}")->render(['list' => $deep]);
        self::assertStringNotContainsString('LEAF', $out);
        // The over-deep marker is a prod HTML comment or a debug placeholder div
        // (the suite runs debug) — strip both; the SHAPE is what's asserted.
        $shape = preg_replace('/<!--.*?-->|<div[^>]*>.*?<\/div>/s', '', $out) ?? $out;
        self::assertStringContainsString('N(N(N(N(N()))))', $shape);
        $this->container()->get(RenderContextExtension::class)->resetBlockDepth();
        $five = [$wrap([$wrap([$wrap([$wrap([['id' => 'l', 'type' => 'leaf', 'data' => []]])])])])];
        $out = $this->env()->createTemplate("{{ blocks(list) }}")->render(['list' => $five]);
        self::assertStringContainsString('N(N(N(N(LEAF))))', $out, 'depth five renders');

        // The counter is render-scoped: a fresh render at depth 1 works immediately.
        $this->container()->get(RenderContextExtension::class)->resetBlockDepth();
        $ok = $this->env()->createTemplate("{{ blocks(list) }}")->render(['list' => [
            ['id' => 'l2', 'type' => 'leaf', 'data' => []],
        ]]);
        self::assertStringContainsString('LEAF', $ok);
    }

    public function testDepthCounterUnwindsAfterAMidRenderException(): void
    {
        // The failure mode §A5 names: a block template THROWS while nested blocks()
        // frames are on the stack. try/finally must unwind every frame — a leaked
        // count would make the NEXT render start above depth 1 and falsely hit the
        // cap. No resetBlockDepth() between renders here: the unwind alone must hold.
        $this->saveBlockTemplate('nest', 'N({{ blocks(data.inner) }})');
        $this->saveBlockTemplate('leaf', 'LEAF');
        $this->saveBlockTemplate('boom', '{{ 1|sort }}'); // passes the policy, and fails while drawn

        $thrown = null;
        try {
            $this->env()->createTemplate("{{ blocks(list) }}")->render(['list' => [
                ['id' => 'a', 'type' => 'nest', 'data' => ['inner' => [
                    ['id' => 'b', 'type' => 'boom', 'data' => []], // throws at depth 2
                ]]],
            ]]);
        } catch (RuntimeError $e) {
            $thrown = $e;
        }
        self::assertNotNull($thrown, 'the boom template was not drawn');
        self::assertStringContainsString('"sort" filter', $thrown->getMessage());

        // A FULL-DEPTH (3) render right after must succeed — proves depth is 0 again.
        $out = $this->env()->createTemplate("{{ blocks(list) }}")->render(['list' => [
            ['id' => 'c', 'type' => 'nest', 'data' => ['inner' => [
                ['id' => 'd', 'type' => 'nest', 'data' => ['inner' => [
                    ['id' => 'e', 'type' => 'leaf', 'data' => []],
                ]]],
            ]]],
        ]]);
        self::assertStringContainsString('N(N(LEAF))', $out);
    }

    /** What a save asks of a block's template changes with its type; the one in use is drawn on. */
    public function testABlockIsStillDrawnWhenItsTypeGetsABlocksField(): void
    {
        $types = $this->container()->get(BlockTypeRepository::class);
        $schema = [['name' => 'title', 'type' => 'string']];
        $uuid = $types->create(['slug' => 'notice_board', 'label' => 'Notice board', 'schema' => $schema]);
        $this->saveBlockTemplate('notice_board', '<p>BOARD {{ data.title }}</p>');
        $draw = fn (): string => $this->env()->createTemplate('{{ blocks(list) }}')->render(['list' => [
            ['id' => 'n1', 'type' => 'notice_board', 'data' => ['title' => 'Hi']],
        ]]);

        $types->updateSchema($uuid, [...$schema, ['name' => 'notes', 'type' => 'blocks']], 'Notice board', null, null);
        $this->container()->get(BlockStyleRegistry::class)->reset(); // the next request
        $linter = $this->container()->get(TemplateLinter::class);
        self::assertNotSame([], $linter->lint('<p>BOARD {{ data.title }}</p>', 'blocks/notice_board.twig'));

        self::assertSame('<p>BOARD Hi</p>', $draw()); // not compiled yet, as after a cache clear
        self::assertSame('<p>BOARD Hi</p>', $draw());
    }

    /** An update may take a style target from a type whose template somebody has changed. */
    public function testABlockIsStillDrawnWhenItsTypeLosesAStyleTarget(): void
    {
        $types = $this->container()->get(BlockTypeRepository::class);
        $types->create(['slug' => 'notice_board', 'label' => 'Notice board', 'schema' => [],
            'style_capabilities' => ['spacing'], 'style_targets' => StyleTargets::root('box', ['spacing'])]);
        $this->container()->get(BlockStyleRegistry::class)->reset();
        $this->saveBlockTemplate(
            'notice_board',
            "<p{{ style_element('old', 'board') }}>BOARD</p><i class=\"i{{ style_classes('old') }}\"></i>",
        );

        self::assertSame(
            '<p class="board">BOARD</p><i class="i"></i>',
            $this->env()->createTemplate('{{ blocks(list) }}')->render(['list' => [
                ['id' => 'n1', 'type' => 'notice_board', 'data' => []],
            ]]),
        );
    }

    public function testBlocksJoinsTheSandboxAllowlistWithACacheVersionBump(): void
    {
        self::assertContains('blocks', TemplatePolicy::FUNCTIONS);
        self::assertContains('media', TemplatePolicy::FUNCTIONS);
        self::assertContains('site_logo', TemplatePolicy::FUNCTIONS);
        self::assertContains('video_embed', TemplatePolicy::FUNCTIONS);
        self::assertContains('icon', TemplatePolicy::FUNCTIONS);
        self::assertContains('region_blocks', TemplatePolicy::FUNCTIONS);
        self::assertContains('region_settings', TemplatePolicy::FUNCTIONS);
        self::assertContains('site_favicon', TemplatePolicy::FUNCTIONS);
        self::assertContains('custom_css', TemplatePolicy::FUNCTIONS);
        self::assertContains('form_render', TemplatePolicy::FUNCTIONS);
        self::assertContains('font_faces_style', TemplatePolicy::FUNCTIONS);
        self::assertContains('shop_wishlist_scope', TemplatePolicy::FUNCTIONS);
        self::assertContains('shop_wishlist_url', TemplatePolicy::FUNCTIONS);
        self::assertContains('layers_stylesheet_url', TemplatePolicy::FUNCTIONS);
        self::assertContains('theme_stylesheet_url', TemplatePolicy::FUNCTIONS);
        self::assertNotContains(
            'shop_styles_url',
            TemplatePolicy::FUNCTIONS,
            'the storefront sheet rides in the theme artifact',
        );
        // 17 = admin-contributed-templates spec §3 policy expansion (twelve reviewed functions,
        // range()/RangeBinary denied, TrueTest allowed for bare boolean function conditions)
        // 18 = modern-blocks spec §1 — block_script() joined the allowlist
        // 19 = pricing-bridge spec §5.4 — plan_checkout_url() joined the allowlist
        // 20 = visual builder spec §2.3 — layered delivery helpers joined, shop_styles_url left
        // 21 = visual builder spec §2.4 — settings_stylesheet_url() joined the allowlist
        // 22 = visual builder spec §2.5 — style targets helpers joined
        // 27 = media_text() joined the allowlist (the Image block's alt text and caption fallback)
        // 28 = map_embed() joined the allowlist (the Map block: a Google map from a place or Google's embed link)
        // 29 = layout_blocks(), entry_slot() and neighbours() joined the allowlist (type layouts)
        // 30 = search_scope_state() joined the allowlist (the Search block)
        // 31 = fonts_stylesheet_url() joined the allowlist (block typeface: the fonts stylesheet)
        // 32 = parent_style_classes() joined the allowlist (a Social link draws Social links' Icon section)
        // 33 = style_element() joined the allowlist (custom style values: classes and variables together)
        self::assertSame(34, TemplatePolicy::CACHE_VERSION);

        // DB templates calling the allowlisted functions lint clean.
        $linter = $this->container()->get(TemplateLinter::class);
        self::assertSame([], $linter->lint('{{ blocks(entry.fields.body) }}'));
        self::assertSame([], $linter->lint('{{ media(data.image) }}'));
        self::assertSame([], $linter->lint('{{ site_logo() }}'));
        self::assertSame([], $linter->lint('{{ theme_stylesheet_url() }}'));
        self::assertSame([], $linter->lint('{{ layers_stylesheet_url() }}'));
        self::assertSame([], $linter->lint('{{ icon(data.icon) ?? data.icon }}'));
        self::assertSame([], $linter->lint('{{ region_blocks(\'header\') }}'));
        self::assertSame([], $linter->lint("{{ region_settings('header').width|default('contained') }}"));
        self::assertSame([], $linter->lint('{{ site_favicon() }}'));
        self::assertSame([], $linter->lint('{{ custom_css() }}'));
        self::assertSame([], $linter->lint('{% set f = form_render(block) %}{{ f.token|default }}'));
        self::assertSame([], $linter->lint("{{ font_faces_style('X', 'fonts/x.woff2') }}"));
        self::assertSame([], $linter->lint('{{ shop_wishlist_url() }}{{ shop_wishlist_scope() }}'));
    }

    public function testSafeHtmlSanitizesAndFailsClosed(): void
    {
        // Bound path: sanitizes and the output may render raw.
        $ext = $this->container()->get(RenderContextExtension::class);
        $out = $ext->safeHtml('<p>ok</p><script>alert(1)</script>');
        self::assertStringContainsString('<p>ok</p>', $out);
        self::assertStringNotContainsString('<script', $out);

        // Rendering through Twig: markup survives (is_safe), attacks don't.
        $rendered = $this->env()->createTemplate("{{ body|safe_html }}")
            ->render(['body' => '<p>hi</p><script>x</script>']);
        self::assertStringContainsString('<p>hi</p>', $rendered);
        self::assertStringNotContainsString('<script', $rendered);

        // FAIL-CLOSED (spec §4, exact): unbound sanitizer → ESCAPED output.
        $targets = $this->container()->get(\Thallo\Contracts\Delivery\EntryTargetResolver::class);
        $unbound = new RenderContextExtension(null, $targets);
        $escaped = $unbound->safeHtml('<p>x</p>');
        self::assertSame(htmlspecialchars('<p>x</p>', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $escaped);

        // FAIL-CLOSED: throwing sanitizer → same escaped fallback.
        $throwing = new RenderContextExtension(
            null,
            $targets,
            htmlSanitizer: new class implements \Thallo\Contracts\Content\RichHtmlSanitizer {
                public function sanitize(string $html): string
                {
                    throw new \RuntimeException('boom');
                }
            },
        );
        self::assertSame(
            htmlspecialchars('<b>y</b>', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $throwing->safeHtml('<b>y</b>'),
        );

        // Non-string → ''.
        self::assertSame('', $ext->safeHtml(null));
        self::assertSame('', $ext->safeHtml(42));

        // Policy: DB templates may use it.
        self::assertContains('safe_html', TemplatePolicy::FILTERS);
        self::assertSame(
            [],
            $this->container()->get(TemplateLinter::class)->lint('{{ data.body|safe_html }}'),
        );
    }

    public function testSafeUrlAllowsOnlyApprovedSchemes(): void
    {
        $ext = $this->container()->get(RenderContextExtension::class);
        // Allow (spec §4).
        self::assertSame('/about', $ext->safeUrl('/about'));
        self::assertSame('https://example.com/x', $ext->safeUrl('https://example.com/x'));
        self::assertSame('http://example.com', $ext->safeUrl(' http://example.com '));
        self::assertSame('mailto:x@y.z', $ext->safeUrl('mailto:x@y.z'));
        self::assertSame('tel:+233597478403', $ext->safeUrl('tel:+233597478403'));
        self::assertSame('sms:+233597478403', $ext->safeUrl('sms:+233597478403'));
        // Deny (spec §4 security matrix).
        foreach (
            [
                'javascript:alert(1)',
                'JAVASCRIPT:alert(1)',
                '//evil.com',
                'data:text/html,x',
                'ftp://example.com',
                '',
                '   ',
                123,
                null,
            ] as $bad
        ) {
            self::assertNull($ext->safeUrl($bad), var_export($bad, true));
        }

        self::assertContains('safe_url', TemplatePolicy::FILTERS);
        // A DB template using the filter lints clean.
        self::assertSame(
            [],
            $this->container()->get(TemplateLinter::class)->lint('{{ data.cta_url|safe_url }}'),
        );
    }
}
