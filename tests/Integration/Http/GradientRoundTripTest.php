<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Http;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Validation\RequestDataHydrator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Contracts\Style\StyleClassProvider;
use Thallo\Core\Content\Blocks\StarterBlockTypeSeeder;
use Thallo\Core\Content\Http\Controllers\EntryController;
use Thallo\Core\Content\Http\DTOs\CreateEntryData;
use Thallo\Core\Content\Http\DTOs\SaveDraftData;
use Thallo\Core\Content\Layouts\LayoutValidator;
use Thallo\Core\Content\Regions\RegionValidator;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Content\Validation\ValidationException;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\ThemeLocator;
use Thallo\Render\TwigFactory;

/**
 * Gradient backgrounds spec: a block's gradient goes through the authoring endpoint, comes back
 * from the stored draft as sent, and renders through style_element(); an own blend end under a
 * style class's start saves even where the pair crosses; and a page style, a region's frame and a
 * layout's frame refuse the whole group.
 */
final class GradientRoundTripTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->container()->get(StarterBlockTypeSeeder::class)->seedMissing();
        $this->syncBlockStyleDeclarations();
        (new ContentTypeRepository($this->connection()))->create([
            'slug' => 'article', 'name' => 'Article',
            'schema' => [['name' => 'title', 'type' => 'string'], ['name' => 'body', 'type' => 'blocks']],
        ]);
    }

    private static function lit(int|float $n, string $unit): array
    {
        return ['type' => 'literal', 'number' => $n, 'unit' => $unit];
    }

    private static function tok(string $v): array
    {
        return ['type' => 'token', 'value' => $v];
    }

    private function controller(): EntryController
    {
        return $this->container()->get(EntryController::class);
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

    /** @param array<string,mixed> $fields */
    private function save(string $uuid, array $fields): Response
    {
        $body = json_decode((string) json_encode(['fields' => $fields, 'lock_version' => 0]), true);
        return $this->controller()->saveDraft(
            (new RequestDataHydrator())->hydrate(SaveDraftData::class, $body),
            new Request(),
            $uuid,
            'en',
        );
    }

    /** @param array<string,mixed> $settings */
    private static function band(array $settings): array
    {
        return ['id' => 'cont00000001', 'type' => 'container', 'data' => ['content' => []], 'settings' => $settings];
    }

    /** @return list<array<string,mixed>> the stored draft's body */
    private function reload(string $uuid): array
    {
        $draft = $this->controller()->getDraft(new Request(), $uuid, 'en');
        return json_decode((string) $draft->getContent(), true)['data']['draft']['fields']['body'];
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

    /** @param array<string,mixed> $record */
    private static function sorted(array $record): array
    {
        foreach ($record as $k => $v) {
            if (is_array($v)) {
                $record[$k] = self::sorted($v);
            }
        }
        ksort($record);
        return $record;
    }

    public function testAGradientSavesReloadsAndRenders(): void
    {
        $uuid = $this->entry();
        $gradient = [
            'to' => self::tok('color.accent'),
            'direction' => self::lit(45, 'deg'),
            'from_opacity' => self::lit(30, '%'),
        ];
        $resp = $this->save($uuid, ['body' => [self::band(['style' => ['gradient' => $gradient]])]]);
        self::assertSame(200, $resp->getStatusCode(), (string) $resp->getContent());

        $blocks = $this->reload($uuid);
        self::assertSame(self::sorted($gradient), self::sorted($blocks[0]['settings']['style']['gradient']));

        $html = $this->render($blocks);
        $pattern = '~<div class="(thallo-block thallo-block-container[^"]*)"( style="[^"]*")?~';
        self::assertSame(1, preg_match($pattern, $html, $m), $html);
        self::assertStringContainsString('t-gto-accent t-gdir-custom', $m[1]);
        self::assertSame(' style="--t-custom-gdir:45deg;--t-custom-gfop:30%"', $m[2] ?? '');
    }

    public function testEditingAnOwnEndUnderAnInheritedStartSaves(): void
    {
        $this->connection()->table('style_classes')->insert([
            'id' => 'gradstart001', 'name' => 'Late start', 'name_key' => 'late-start', 'version' => 1,
            'style' => json_encode(['gradient' => [
                'to' => self::tok('color.accent'),
                'from_stop' => self::lit(80, '%'),
            ]]),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->container()->get(StyleClassProvider::class)->refresh();
        $uuid = $this->entry();
        $resp = $this->save($uuid, ['body' => [self::band([
            'classes' => ['gradstart001'], 'style' => ['gradient' => ['to_stop' => self::lit(30, '%')]],
        ])]]);
        self::assertSame(200, $resp->getStatusCode(), (string) $resp->getContent());

        $blocks = $this->reload($uuid);
        self::assertSame(
            self::sorted(['to_stop' => self::lit(30, '%')]),
            self::sorted($blocks[0]['settings']['style']['gradient']),
        );
        $html = $this->render($blocks);
        self::assertStringContainsString('--t-custom-gts:30%', $html);
        self::assertStringContainsString('--t-custom-gfs:80%', $html, "the class's start is drawn, the pair crossing");
    }

    public function testAPageStyleRefusesAGradient(): void
    {
        $uuid = $this->entry();
        $resp = $this->save($uuid, ['title' => 'T', '_presentation' => ['style' => ['gradient' => [
            'to' => self::tok('color.accent'), 'direction' => ['type' => 'choice', 'value' => 'down'],
        ]]]]);
        self::assertSame(422, $resp->getStatusCode(), (string) $resp->getContent());
        $details = json_decode((string) $resp->getContent(), true)['error']['details'] ?? [];
        $keys = implode(' ', array_keys($details));
        self::assertStringContainsString('gradient.to', $keys);
        self::assertStringContainsString('gradient.direction', $keys);
    }

    public function testFramesRefuseAGradient(): void
    {
        $style = ['style' => ['gradient' => ['to' => self::tok('color.accent')]]];
        $regions = $this->container()->get(RegionValidator::class);
        $errors = self::errorsOf(fn () => $regions->validate('header', [], $style));
        self::assertSame('custom values are for blocks', $errors['settings.style.gradient.to'] ?? null);

        $this->container()->get(ContentTypeRepository::class)->create([
            'slug' => 'post', 'name' => 'Posts', 'public_delivery' => true, 'schema' => [
                ['name' => 'title', 'type' => 'string', 'required' => true], ['name' => 'body', 'type' => 'blocks'],
            ],
        ]);
        $content = ['id' => 'lay000000000', 'type' => 'entry_content', 'data' => ['field' => 'body'], 'settings' => []];
        $errors = self::errorsOf(
            fn () => $this->container()->get(LayoutValidator::class)->validate('entry', 'post', [$content], $style),
        );
        self::assertSame('custom values are for blocks', $errors['settings.style.gradient.to'] ?? null);
    }

    /** @return array<string,string> */
    private static function errorsOf(callable $write): array
    {
        try {
            $write();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        return [];
    }
}
