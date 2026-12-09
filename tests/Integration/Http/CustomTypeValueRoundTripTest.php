<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Http;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Validation\RequestDataHydrator;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Content\Blocks\StarterBlockTypeSeeder;
use Thallo\Core\Content\Http\Controllers\EntryController;
use Thallo\Core\Content\Http\DTOs\CreateEntryData;
use Thallo\Core\Content\Http\DTOs\SaveDraftData;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\ThemeLocator;
use Thallo\Render\TwigFactory;

/**
 * A line height without a unit (custom type values design, "A line height without a unit") goes
 * through the authoring endpoint as JSON delivers it, comes back from the stored draft unchanged —
 * `""` stays `""`, not a missing or defaulted unit — and renders as a bare number. A font size
 * without a unit is refused at the same endpoint.
 */
final class CustomTypeValueRoundTripTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->container()->get(StarterBlockTypeSeeder::class)->seedMissing();
        $this->syncBlockStyleDeclarations();
        (new ContentTypeRepository($this->connection()))->create([
            'slug' => 'article', 'name' => 'Article',
            'schema' => [['name' => 'body', 'type' => 'blocks']],
        ]);
    }

    private function controller(): EntryController
    {
        return $this->container()->get(EntryController::class);
    }

    /**
     * Through JSON and back, so the body is what the router hands the DTO for a real request.
     *
     * @param array<string,mixed> $body
     * @return array<string,mixed>
     */
    private static function asJson(array $body): array
    {
        return json_decode((string) json_encode($body), true);
    }

    private function entry(): string
    {
        $resp = $this->controller()->store(
            (new RequestDataHydrator())->hydrate(
                CreateEntryData::class,
                ['content_type' => 'article', 'locale' => 'en'],
            ),
            new Request(),
        );
        return json_decode((string) $resp->getContent(), true)['data']['entry']['uuid'];
    }

    /** @param array<string,mixed> $style */
    private function save(string $uuid, array $style): \Symfony\Component\HttpFoundation\Response
    {
        $body = self::asJson(['fields' => ['body' => [[
            'id' => 'text00000001', 'type' => 'rich_text', 'data' => ['body' => '<p>Hello</p>'],
            'settings' => ['style' => $style],
        ]]], 'lock_version' => 0]);
        return $this->controller()->saveDraft(
            (new RequestDataHydrator())->hydrate(SaveDraftData::class, $body),
            new Request(),
            $uuid,
            'en',
        );
    }

    /** @param list<array<string,mixed>> $blocks */
    private function render(array $blocks): string
    {
        $base = $this->container()->get(ApplicationContext::class)->getBasePath();
        $extension = $this->container()->get(RenderContextExtension::class);
        $extension->resetPerRenderState();
        $extension->setAnnotationScope('none');
        $env = (new TwigFactory(
            new ThemeLocator('default', $base . '/themes'),
            $extension,
            $base . '/storage/cache/twig',
        ))->environment();
        return $env->createTemplate('{{ blocks(l) }}')->render(['l' => $blocks]);
    }

    public function testAUnitlessLineHeightSurvivesSaveReloadAndRender(): void
    {
        $uuid = $this->entry();
        $leading = ['type' => 'literal', 'number' => 1.4, 'unit' => ''];
        $resp = $this->save($uuid, ['typography' => ['line_height' => ['base' => $leading]]]);
        self::assertSame(200, $resp->getStatusCode(), (string) $resp->getContent());

        $draft = $this->controller()->getDraft(new Request(), $uuid, 'en');
        $blocks = json_decode((string) $draft->getContent(), true)['data']['draft']['fields']['body'];
        // The stored document's key order is the database's; the values, and their types, are ours.
        $stored = $blocks[0]['settings']['style']['typography']['line_height']['base'];
        ksort($stored);
        self::assertSame(['number' => 1.4, 'type' => 'literal', 'unit' => ''], $stored);

        $html = $this->render($blocks);
        self::assertStringContainsString(
            '<div class="thallo-block thallo-block-rich_text t-leading-custom" style="--t-custom-leading:1.4">',
            $html,
        );
    }

    public function testAUnitlessFontSizeIsRefused(): void
    {
        $uuid = $this->entry();
        $resp = $this->save($uuid, ['typography' => ['size' => ['base' => [
            'type' => 'literal', 'number' => 18, 'unit' => '',
        ]]]]);
        self::assertSame(422, $resp->getStatusCode());
        $details = json_decode((string) $resp->getContent(), true)['error']['details'] ?? [];
        self::assertSame(
            'a custom font size takes one of: px, rem, em',
            $details['body.0.settings.style.typography.size.base'] ?? null,
            (string) $resp->getContent(),
        );
    }
}
