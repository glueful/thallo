<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Templates;

use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Http\Controllers\TemplatesAdminController;
use Thallo\Render\Templates\TemplatePolicy;
use Thallo\Render\Templates\TemplateRepository;
use Glueful\Routing\Router;
use Symfony\Component\HttpFoundation\Request;

final class TemplatesAdminApiTest extends AppTestCase
{
    private function api(): TemplatesAdminController
    {
        return $this->container()->get(TemplatesAdminController::class);
    }

    /** Controller wired exactly like production EXCEPT the catalog carries a contributed dir. */
    private function apiWithContribution(string $contribDir): TemplatesAdminController
    {
        $c = $this->container();
        return new TemplatesAdminController(
            $c->get(TemplateRepository::class),
            $c->get(\Thallo\Render\Templates\TemplateLinter::class),
            new \Thallo\Render\Templates\TemplateCatalog(
                $c->get(TemplateRepository::class),
                sys_get_temp_dir() . '/thallo-no-app-themes-' . bin2hex(random_bytes(4)),
                \dirname(__DIR__, 3) . '/packages/thallo-render/themes',
                [['contributor_id' => 'test-pack', 'dir' => $contribDir]],
            ),
            $c->get(\Thallo\Contracts\Delivery\PreviewThemeValidator::class),
            $c->get(\Thallo\Render\ThemeLocator::class),
            $c->get(\Glueful\Events\EventService::class),
            $c->get(\Glueful\Bootstrap\ApplicationContext::class),
            $c->get(\Thallo\Render\Themes\ThemeGallery::class),
        );
    }

    /** @param array<string,mixed> $query */
    private function putReq(string $source, array $query = []): Request
    {
        // Query params go in the URI: Request::create() routes the $parameters arg
        // to the BODY for non-GET methods, so ['theme' => …] would silently vanish
        // from $request->query.
        $uri = '/x' . ($query === [] ? '' : '?' . http_build_query($query));
        $req = Request::create(
            $uri,
            'PUT',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            (string) json_encode(['source' => $source]),
        );
        $req->attributes->set('user', ['uuid' => 'user00000001']);
        return $req;
    }

    /** @return array<string,mixed> */
    private function json(\Symfony\Component\HttpFoundation\Response $res): array
    {
        return (array) json_decode((string) $res->getContent(), true);
    }

    public function testContributedTemplateFullAdminRoundTrip(): void
    {
        $dir = sys_get_temp_dir() . '/thallo-contrib-api-' . bin2hex(random_bytes(4));
        mkdir($dir . '/shop', 0755, true);
        file_put_contents($dir . '/shop/checkout.twig', 'PACKAGE-BASELINE');
        $api = $this->apiWithContribution($dir);

        // Listed with origin package.
        $list = $this->json($api->index(Request::create('/x', 'GET')))['data']['templates'];
        $row = array_column($list, null, 'path')['shop/checkout.twig'];
        self::assertSame(
            ['origin' => 'package', 'overridden' => false],
            ['origin' => $row['origin'], 'overridden' => $row['overridden']],
        );

        // GET seeds the package source, editable (not readonly).
        $shown = $this->json($api->show(Request::create('/x', 'GET'), 'shop/checkout.twig'))['data'];
        self::assertSame('PACKAGE-BASELINE', $shown['source']);
        self::assertSame('package', $shown['origin']);

        // PUT creates a DB override; the package file is untouched.
        $api->save($this->putReq('OVERRIDE {{ entry.fields.title }}'), 'shop/checkout.twig');
        self::assertSame('PACKAGE-BASELINE', file_get_contents($dir . '/shop/checkout.twig'));
        $shown = $this->json($api->show(Request::create('/x', 'GET'), 'shop/checkout.twig'))['data'];
        self::assertSame('db', $shown['origin']);

        // DELETE reveals the package baseline again.
        $api->delete(Request::create('/x', 'DELETE'), 'shop/checkout.twig');
        $shown = $this->json($api->show(Request::create('/x', 'GET'), 'shop/checkout.twig'))['data'];
        self::assertSame(['PACKAGE-BASELINE', 'package'], [$shown['source'], $shown['origin']]);

        // Cleanup.
        @unlink($dir . '/shop/checkout.twig');
        @rmdir($dir . '/shop');
        @rmdir($dir);
    }

    public function testListIncludesTheSelectableThemes(): void
    {
        // Theme switcher (admin): 'default' is always selectable; app themes
        // join only when the validator accepts them (none in this env).
        $data = $this->json($this->api()->index(Request::create('/x', 'GET')))['data'];
        self::assertSame(['default'], $data['themes']);
    }

    public function testListMergesFilesystemAndDbWithOrigins(): void
    {
        $list = $this->json($this->api()->index(Request::create('/x', 'GET')))['data']['templates'];
        $byPath = array_column($list, null, 'path');
        self::assertSame('default', $byPath['entry.twig']['origin']); // pack default file
        self::assertFalse($byPath['entry.twig']['overridden']);

        $this->api()->save($this->putReq('DB:{{ entry.fields.title }}'), 'entry.twig');
        $this->api()->save($this->putReq('NEW'), 'entry/interview.twig'); // DB-only path

        $list = $this->json($this->api()->index(Request::create('/x', 'GET')))['data']['templates'];
        $byPath = array_column($list, null, 'path');
        self::assertSame('db', $byPath['entry.twig']['origin']);
        self::assertTrue($byPath['entry.twig']['overridden']);
        self::assertSame('db', $byPath['entry/interview.twig']['origin']); // created, not 404'd
    }

    public function testShowReadsDbThenFilesystemAnd404sWhenNeitherExists(): void
    {
        $show = $this->json($this->api()->show(Request::create('/x', 'GET'), 'entry.twig'));
        self::assertSame('default', $show['data']['origin']); // fs source, read-only start
        self::assertNotSame('', $show['data']['source']);

        $this->api()->save($this->putReq('DBSRC'), 'entry.twig');
        $show = $this->json($this->api()->show(Request::create('/x', 'GET'), 'entry.twig'));
        self::assertSame('db', $show['data']['origin']);
        self::assertSame('DBSRC', $show['data']['source']);

        self::assertSame(
            404,
            $this->api()->show(Request::create('/x', 'GET'), 'entry/nope.twig')->getStatusCode(),
        );
    }

    public function testAMissingBlockTemplateOpensAsAStarterThatSavesClean(): void
    {
        // A block type's template could not be started from the admin: show() answered 404, and
        // the Theme editor only opens listed files. The starter carries the type's style settings
        // and one element per slot, the two things a block template must have to be saved.
        $this->container()->get(\Thallo\Core\Content\Http\Controllers\BlockTypeController::class)->store(
            new \Thallo\Core\Content\Http\DTOs\BlockTypeData(
                slug: 'promo-strip',
                label: 'Promo strip',
                icon: null,
                description: null,
                schema: [
                    new \Thallo\Core\Content\Http\DTOs\FieldDefinitionData(name: 'title', type: 'string'),
                    new \Thallo\Core\Content\Http\DTOs\FieldDefinitionData(name: 'items', type: 'blocks'),
                ],
                style_capabilities: ['spacing', 'colors', 'layout.item'],
            ),
            Request::create('/x', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}'),
        );

        // The declarations are read once per request; this test changes block types inside one.
        $registry = $this->container()->get(\Thallo\Contracts\Style\BlockStyleRegistry::class);
        self::assertInstanceOf(\Thallo\Core\Content\Style\EngineBlockStyleRegistry::class, $registry);
        $registry->reset();
        $shown = $this->json($this->api()->show(Request::create('/x', 'GET'), 'blocks/promo-strip.twig'));

        self::assertSame('starter', $shown['data']['origin'] ?? null);
        $source = (string) $shown['data']['source'];
        self::assertStringContainsString("style_element('root', 'thallo-block thallo-block-promo-strip')", $source);
        self::assertStringContainsString("slot_attrs('items')", $source);
        $saved = $this->api()->save($this->putReq($source), 'blocks/promo-strip.twig');
        self::assertSame(200, $saved->getStatusCode(), (string) $saved->getContent());

        self::assertSame(404, $this->api()->show(Request::create('/x', 'GET'), 'entry/nope.twig')->getStatusCode());
    }

    public function testSaveValidatesPathThemeAndPolicy(): void
    {
        // Policy violation → 422 with line-numbered errors.
        $res = $this->api()->save($this->putReq("ok\n{{ x|raw }}"), 'entry.twig');
        self::assertSame(422, $res->getStatusCode());
        $errors = $this->json($res)['errors'];
        self::assertSame(2, $errors[0]['line']);

        $res = $this->api()->save($this->putReq("ok\n{{ x|sort('strcmp')|join }}"), 'entry.twig');
        self::assertSame(422, $res->getStatusCode());
        self::assertSame(
            [['line' => 2, 'message' => 'Filter "sort" takes no argument here.']],
            $this->json($res)['errors'],
        );
        self::assertNull((new TemplateRepository($this->connection()))->findCurrentSource('default', 'entry.twig'));

        // Path traversal / non-.twig / URL-significant characters / empty segments →
        // 422 (the segment grammar keeps raw slash-preserving admin URLs deterministic).
        foreach (
            [
                '../evil.twig',
                'notes.txt',
                'entry/foo?bar.twig',
                'entry/foo#bar.twig',
                'entry/foo bar.twig',
                'entry//foo.twig',
                '/entry.twig',
                'entry/./foo.twig',
            ] as $badPath
        ) {
            self::assertSame(
                422,
                $this->api()->save($this->putReq('x'), $badPath)->getStatusCode(),
                "expected 422 for path: {$badPath}",
            );
        }
        // Unknown theme → 404.
        self::assertSame(
            404,
            $this->api()->save($this->putReq('x', ['theme' => 'ghost']), 'entry.twig')->getStatusCode(),
        );
        // Missing/non-string source → 422.
        $bad = Request::create('/x', 'PUT', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}');
        self::assertSame(422, $this->api()->save($bad, 'entry.twig')->getStatusCode());
    }

    /** An edit saved under older rules: what is wrong with it is said where it is corrected. */
    public function testShowSaysWhyAnEditIsNotUsed(): void
    {
        $show = fn (string $path): array
            => $this->json($this->api()->show(Request::create('/x', 'GET'), $path))['data'];
        self::assertSame([], $show('entry.twig')['violations']);

        $repo = $this->container()->get(TemplateRepository::class);
        $repo->save('default', 'entry.twig', "A\n{{ names|sort('strcmp')|join }}", null);
        $shown = $show('entry.twig');
        self::assertSame("A\n{{ names|sort('strcmp')|join }}", $shown['source']);
        self::assertSame(
            [['line' => 2, 'message' => 'Filter "sort" takes no argument here.']],
            $shown['violations'],
        );

        // This one is used: a save would ask for more, the site does not.
        $this->container()->get(\Thallo\Core\Content\Blocks\BlockTypeRepository::class)->create([
            'slug' => 'notice_board', 'label' => 'Notice board', 'schema' => [['name' => 'notes', 'type' => 'blocks']],
        ]);
        $this->container()->get(\Thallo\Contracts\Style\BlockStyleRegistry::class)->reset();
        $repo->save('default', 'blocks/notice_board.twig', '<p>plain</p>', null);
        self::assertNotSame([], $this->container()->get(\Thallo\Render\Templates\TemplateLinter::class)
            ->lint('<p>plain</p>', 'blocks/notice_board.twig'));
        self::assertSame([], $show('blocks/notice_board.twig')['violations']);

        // Reading all of this one could end PHP.
        $repo->save('default', 'large.twig', str_repeat('y', 600 * 1024) . '{% nope %}', null);
        self::assertSame(
            [['line' => 1, 'message' => 'This template is too large to check. '
                . 'The template has 601 KB, and may have at most 512 KB.']],
            $show('large.twig')['violations'],
        );

        $repo->save('default', 'custom.css', 'a{} {% nope %}', null);
        self::assertSame([], $show('custom.css')['violations']);
        foreach (['assets/site.css', 'index.twig', 'blocks/html.twig'] as $file) {
            self::assertSame([], $show($file)['violations'] ?? null, $file);
        }
    }

    public function testReadOnlyThemeFilesListAndShowButNeverSave(): void
    {
        // Assets + theme.json join the listing flagged readonly.
        $list = $this->json($this->api()->index(Request::create('/x', 'GET')))['data']['templates'];
        $byPath = array_column($list, null, 'path');
        self::assertTrue($byPath['assets/site.css']['readonly']);
        self::assertTrue($byPath['assets/blocks.css']['readonly']);
        self::assertTrue($byPath['theme.json']['readonly']);
        self::assertArrayNotHasKey('readonly', $byPath['entry.twig']); // twig rows unflagged

        // Show serves the filesystem source, flagged readonly, no version.
        $show = $this->json($this->api()->show(Request::create('/x', 'GET'), 'assets/site.css'));
        self::assertTrue($show['data']['readonly']);
        self::assertSame('default', $show['data']['origin']);
        self::assertStringContainsString('.site-header', $show['data']['source']);
        self::assertNull($show['data']['version_uuid']);

        $themeJson = $this->json($this->api()->show(Request::create('/x', 'GET'), 'theme.json'));
        self::assertTrue($themeJson['data']['readonly']);

        // Writes stay impossible: save 422s, delete/restore 404.
        self::assertSame(422, $this->api()->save($this->putReq('x'), 'assets/site.css')->getStatusCode());
        self::assertSame(422, $this->api()->save($this->putReq('x'), 'theme.json')->getStatusCode());
        self::assertSame(
            404,
            $this->api()->delete(Request::create('/x', 'DELETE'), 'assets/site.css')->getStatusCode(),
        );

        // Traversal-shaped read-only paths stay 404.
        self::assertSame(
            404,
            $this->api()->show(Request::create('/x', 'GET'), 'assets/../theme.json')->getStatusCode(),
        );
    }

    public function testDiskOnlyTemplatesAreReadOnlyInTheAdmin(): void
    {
        // Closed two-template policy (gate-audit ruling): blocks/html.twig (|raw by
        // design) and blocks/shortcode.twig (non-constant include by design) can never
        // pass the compile-time lint — the admin marks exactly these two rows
        // read-only instead of advertising Save and 422ing on every attempt.
        $list = $this->json($this->api()->index(Request::create('/x', 'GET')))['data']['templates'];
        $byPath = array_column($list, null, 'path');
        self::assertTrue($byPath['blocks/html.twig']['readonly']);
        self::assertTrue($byPath['blocks/shortcode.twig']['readonly']);
        self::assertArrayNotHasKey('readonly', $byPath['entry.twig']); // untouched twig rows

        foreach (TemplatePolicy::DISK_ONLY_TEMPLATES as $path => $reason) {
            $shown = $this->json($this->api()->show(Request::create('/x', 'GET'), $path))['data'];
            self::assertTrue($shown['readonly']);
            self::assertSame($reason, $shown['readonly_reason']);
            self::assertNull($shown['version_uuid']);
            self::assertNotSame('', $shown['source']);

            // Read-only beats lintability: a source with NO forbidden vocabulary at
            // all is still rejected, because the row itself is pinned disk-only.
            self::assertSame(
                422,
                $this->api()->save($this->putReq('plain text, nothing fancy'), $path)->getStatusCode(),
                "expected 422 for disk-only save: {$path}",
            );
            self::assertSame(
                404,
                $this->api()->delete(Request::create('/x', 'DELETE'), $path)->getStatusCode(),
                "expected reject for disk-only delete: {$path}",
            );
        }
    }

    public function testDiskOnlyPathsStayUnreachableEvenWithAPreexistingDbOverride(): void
    {
        // Simulate a DB override that predates this ruling (e.g. saved before the
        // gate-audit pinned these two paths disk-only) by writing straight through
        // the repository, bypassing the controller's save() guard entirely.
        $repo = new TemplateRepository($this->connection());
        $repo->save('default', 'blocks/html.twig', 'legacy override {{ x }}', null);
        $uuid = $repo->versions('default', 'blocks/html.twig')[0]['uuid'];

        // Listing/showing stay pinned read-only regardless of the DB row's existence
        // — the pin is by PATH, not by origin. index() must NOT leak the stray
        // override's metadata either: origin/overridden/updated_at all present the
        // filesystem baseline, exactly as if no DB row existed.
        $list = $this->json($this->api()->index(Request::create('/x', 'GET')))['data']['templates'];
        $byPath = array_column($list, null, 'path');
        self::assertSame(
            ['readonly' => true, 'origin' => 'default', 'overridden' => false, 'updated_at' => null],
            [
                'readonly' => $byPath['blocks/html.twig']['readonly'],
                'origin' => $byPath['blocks/html.twig']['origin'],
                'overridden' => $byPath['blocks/html.twig']['overridden'],
                'updated_at' => $byPath['blocks/html.twig']['updated_at'],
            ],
        );

        $shown = $this->json($this->api()->show(Request::create('/x', 'GET'), 'blocks/html.twig'))['data'];
        self::assertTrue($shown['readonly']);
        self::assertNotSame('db', $shown['origin']); // never surfaces the stray DB row

        // The pre-existing override is unreachable: no save, no delete, no restore,
        // no reading its version history or its stored source through EITHER
        // history endpoint (the actual regression: these two were unguarded and
        // would return the override's real uuid/history/source).
        self::assertSame(
            422,
            $this->api()->save($this->putReq('still fine'), 'blocks/html.twig')->getStatusCode(),
        );
        self::assertSame(
            404,
            $this->api()->delete(Request::create('/x', 'DELETE'), 'blocks/html.twig')->getStatusCode(),
        );
        self::assertSame(
            404,
            $this->api()->restore($this->putReq(''), 'blocks/html.twig', $uuid)->getStatusCode(),
        );
        self::assertSame(
            404,
            $this->api()->versions(Request::create('/x', 'GET'), 'blocks/html.twig')->getStatusCode(),
        );
        self::assertSame(
            404,
            $this->api()->showVersion(Request::create('/x', 'GET'), 'blocks/html.twig', $uuid)->getStatusCode(),
        );
        // The stray row itself is untouched by any of the above.
        self::assertSame(
            'legacy override {{ x }}',
            $repo->findCurrentSource('default', 'blocks/html.twig')['source'],
        );
    }

    public function testCustomCssSavesWithoutTwigLintAndRoundTrips(): void
    {
        // custom-css spec §2: braces would be noise to a Twig linter; the exact
        // path skips it and validates as CSS (encoding + size only).
        $res = $this->api()->save($this->putReq('.thallo-block-hero { padding: 2rem; }'), 'custom.css');
        self::assertSame(200, $res->getStatusCode());

        $show = $this->json($this->api()->show(Request::create('/x', 'GET'), 'custom.css'));
        self::assertSame('db', $show['data']['origin']);
        self::assertStringContainsString('padding: 2rem', $show['data']['source']);

        // The special case is EXACT: any other non-twig path keeps the grammar 422.
        self::assertSame(422, $this->api()->save($this->putReq('x'), 'assets/site.css')->getStatusCode());
        self::assertSame(422, $this->api()->save($this->putReq('x'), 'blocks/custom.css')->getStatusCode());

        // Empty save is legal: disabled, row + history kept.
        self::assertSame(200, $this->api()->save($this->putReq(''), 'custom.css')->getStatusCode());
    }

    public function testCustomCssSizeCapAndEncoding(): void
    {
        $max = (int) config($this->appContext(), 'render.custom_css.max_bytes', 262144);
        $over = str_repeat('a', $max + 1);
        self::assertSame(422, $this->api()->save($this->putReq($over), 'custom.css')->getStatusCode());
        self::assertSame(422, $this->api()->save($this->putReq("\xC3\x28"), 'custom.css')->getStatusCode());
    }

    public function testCustomCssRestoreSkipsTheTwigLint(): void
    {
        // Review pin: restore re-validates with the CSS branch, not the Twig
        // linter — Twig-linting '.x { color: red; }' would 422 valid CSS.
        $this->api()->save($this->putReq('.x { color: red; }'), 'custom.css');
        $this->api()->save($this->putReq('.y { color: blue; }'), 'custom.css');
        $repo = new TemplateRepository($this->connection());
        $versions = $repo->versions('default', 'custom.css');
        $first = $versions[1]['uuid'];

        $res = $this->api()->restore($this->putReq(''), 'custom.css', $first);
        self::assertSame(200, $res->getStatusCode());
        self::assertSame('.x { color: red; }', $repo->findCurrentSource('default', 'custom.css')['source']);
    }

    public function testCustomCssShowNeverReadsTheFilesystem(): void
    {
        // Review pin: DB-only by contract — no row means 404 even if a theme
        // directory happened to contain a custom.css file.
        $res = $this->api()->show(Request::create('/x', 'GET'), 'custom.css');
        self::assertSame(404, $res->getStatusCode());
    }

    public function testDeleteVersionsRestoreLifecycle(): void
    {
        self::assertSame(
            404,
            $this->api()->delete(Request::create('/x', 'DELETE'), 'entry.twig')->getStatusCode(),
        );

        $this->api()->save($this->putReq('one'), 'entry.twig');
        $this->api()->save($this->putReq('two'), 'entry.twig');
        self::assertSame(
            200,
            $this->api()->delete(Request::create('/x', 'DELETE'), 'entry.twig')->getStatusCode(),
        );

        // History survives the delete and restore REACTIVATES.
        $versions = $this->json(
            $this->api()->versions(Request::create('/x', 'GET'), 'entry.twig'),
        )['data']['versions'];
        self::assertCount(2, $versions);
        $old = $versions[1]['uuid'];
        $one = $this->json($this->api()->showVersion(Request::create('/x', 'GET'), 'entry.twig', $old));
        self::assertSame('one', $one['data']['source']);

        $res = $this->api()->restore($this->putReq(''), 'entry.twig', $old);
        self::assertSame(200, $res->getStatusCode());
        $repo = new TemplateRepository($this->connection());
        self::assertSame('one', $repo->findCurrentSource('default', 'entry.twig')['source']);
        self::assertCount(3, $repo->versions('default', 'entry.twig')); // restore = append

        self::assertSame(
            404,
            $this->api()->versions(Request::create('/x', 'GET'), 'never-saved.twig')->getStatusCode(),
        );
        self::assertSame(
            404,
            $this->api()->restore($this->putReq(''), 'entry.twig', 'nope00000000')->getStatusCode(),
        );
    }

    public function testRestoreRelintsAgainstTheCurrentPolicy(): void
    {
        $this->api()->save($this->putReq('one'), 'entry.twig');
        $this->api()->save($this->putReq('two'), 'entry.twig');
        $repo = new TemplateRepository($this->connection());
        $versions = $repo->versions('default', 'entry.twig');
        $old = $versions[1]['uuid'];

        // Mutate the OLD version around the API (stands in for a version predating a
        // policy tightening): restore must 422 and change nothing.
        $this->connection()->table('render_template_versions')
            ->where('uuid', '=', $old)
            ->update(['source' => "{{ constant('X') }}"]);

        $res = $this->api()->restore($this->putReq(''), 'entry.twig', $old);
        self::assertSame(422, $res->getStatusCode());
        self::assertSame(1, $this->json($res)['errors'][0]['line']);
        self::assertSame('two', $repo->findCurrentSource('default', 'entry.twig')['source']); // unchanged
        self::assertCount(2, $repo->versions('default', 'entry.twig'));                        // no append
    }

    /** Either would end PHP if the policy linter read it. */
    public function testASaveThatIsTooLargeOrTooDeepIsRefusedInPlainWords(): void
    {
        $tooDeep = str_repeat('{% if a %}', 6000) . str_repeat('{% endif %}', 6000);
        $refused = [
            'The template has 2,051 KB, and may have at most 512 KB.' => str_repeat('{{ a }}', 300_000),
            'The template has more than 500 tags inside each other.' => $tooDeep,
        ];
        foreach ($refused as $message => $source) {
            $res = $this->api()->save($this->putReq($source), 'entry.twig');
            self::assertSame(422, $res->getStatusCode());
            self::assertSame([
                'success' => false,
                'message' => 'Template policy violations.',
                'errors' => [['line' => 1, 'message' => $message]],
            ], $this->json($res));
        }
        $repo = new TemplateRepository($this->connection());
        self::assertNull($repo->findCurrentSource('default', 'entry.twig'));

        // Saved before there was a limit: it stays what the site draws, and is not saved again.
        $this->api()->save($this->putReq('one'), 'entry.twig');
        $this->api()->save($this->putReq('two'), 'entry.twig');
        $old = $repo->versions('default', 'entry.twig')[1]['uuid'];
        $this->connection()->table('render_template_versions')
            ->where('uuid', '=', $old)
            ->update(['source' => $tooDeep]);
        $res = $this->api()->restore($this->putReq(''), 'entry.twig', $old);
        self::assertSame(422, $res->getStatusCode());
        self::assertSame(array_key_last($refused), $this->json($res)['errors'][0]['message']);
        self::assertSame('two', $repo->findCurrentSource('default', 'entry.twig')['source']);
    }

    public function testALargeOrdinaryTemplateIsSaved(): void
    {
        $row = "{% if a %}<p class=\"lead\">{{ a.title|upper }}, and some words that say something.</p>{% endif %}\n";
        $source = str_repeat($row, 4500);
        self::assertGreaterThan(400 * 1024, strlen($source));

        self::assertSame(200, $this->api()->save($this->putReq($source), 'entry.twig')->getStatusCode());
    }

    public function testRouteGrammarAndPermissions(): void
    {
        // Triple gate: every route carries the permission middleware.
        foreach (
            [
                ['GET', '/v1/admin/render/templates'],
                ['GET', '/v1/admin/render/templates/{path}'],
                ['PUT', '/v1/admin/render/templates/{path}'],
                ['DELETE', '/v1/admin/render/templates/{path}'],
                ['GET', '/v1/admin/render/templates/{path}/versions'],
                ['GET', '/v1/admin/render/templates/{path}/versions/{uuid}'],
                ['POST', '/v1/admin/render/templates/{path}/versions/{uuid}/restore'],
            ] as [$method, $path]
        ) {
            $route = $this->findRoute($method, $path);
            self::assertNotNull($route, "missing route {$method} {$path}");
            self::assertContains(
                'content_permission:templates.manage',
                (array) ($route['middleware'] ?? []),
                "permission missing on {$method} {$path}",
            );
        }

        // THE characterization (spec §6): …/entry/blog.twig/versions matches the
        // HISTORY route, not the generic show with path="entry/blog.twig/versions".
        $router = $this->container()->get(Router::class);
        $match = $router->match(
            Request::create('/v1/admin/render/templates/entry/blog.twig/versions', 'GET'),
        );
        self::assertNotNull($match);
        self::assertSame('entry/blog.twig', (string) ($match['params']['path'] ?? ''));

        // Custom-css follow-up: the widened extension grammar ROUTES the non-twig
        // paths (the controller stays the authorization gate). Regression for the
        // route-layer 404 that hit custom.css and the read-only theme files.
        foreach (
            [
                ['GET', '/v1/admin/render/templates/custom.css', 'custom.css'],
                ['PUT', '/v1/admin/render/templates/custom.css', 'custom.css'],
                ['GET', '/v1/admin/render/templates/custom.css/versions', 'custom.css'],
                ['GET', '/v1/admin/render/templates/assets/site.css', 'assets/site.css'],
                ['GET', '/v1/admin/render/templates/assets/blocks.js', 'assets/blocks.js'],
                ['GET', '/v1/admin/render/templates/theme.json', 'theme.json'],
            ] as [$method, $uri, $expectedPath]
        ) {
            $match = $router->match(Request::create($uri, $method));
            self::assertNotNull($match, "route miss: {$method} {$uri}");
            self::assertSame($expectedPath, (string) ($match['params']['path'] ?? ''), $uri);
        }
    }
}
