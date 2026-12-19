<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Content;

use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Http\Controllers\BlockTypeController;
use Thallo\Core\Content\Http\DTOs\BlockTypeData;
use Thallo\Core\Content\Http\DTOs\FieldDefinitionData;
use Thallo\Core\Content\Http\DTOs\UpdateBlockTypeData;
use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\Rbac\SignsInWithApiKeys;
use Symfony\Component\HttpFoundation\Request;

final class BlockTypeApiTest extends AppTestCase
{
    use SignsInWithApiKeys;

    /**
     * @return iterable<string,array{array<string,mixed>}> the kinds of field a default is refused on; a token
     *     field is not among them only because the admin cannot make one (it takes no domain)
     */
    public static function noDefault(): iterable
    {
        yield 'rich text' => [['type' => 'text', 'format' => 'rich']];
        yield 'blocks' => [['type' => 'blocks']];
        yield 'media' => [['type' => 'asset']];
        yield 'reference' => [['type' => 'reference', 'reference_type' => 'page']];
        yield 'json' => [['type' => 'json']];
        yield 'box' => [['type' => 'box']];
        yield 'multiple' => [['type' => 'string', 'multiple' => true]];
    }

    /** As a theme's block file refuses it (ThemePartsReaderTest), through the admin's own request. */
    #[DataProvider('noDefault')]
    public function testTheAdminRefusesADefaultWhereNoneIsAllowed(array $field): void
    {
        $headers = $this->signIn('defaults-editor', ['content.manage', 'content.view'])['headers'];
        $answer = $this->handle(Request::create(
            '/v1/admin/block-types',
            'POST',
            server: $headers + ['CONTENT_TYPE' => 'application/json'],
            content: (string) json_encode(['slug' => 'sample', 'label' => 'Sample', 'schema' => [
                $field + ['name' => 'f', 'required' => true, 'default' => 'Headline'],
            ]]),
        ));
        self::assertSame(422, $answer->getStatusCode(), (string) $answer->getContent());
        self::assertStringContainsString('default', (string) $answer->getContent());
        self::assertNull($this->container()->get(BlockTypeRepository::class)->findBySlug('sample'));
    }

    private function api(): BlockTypeController
    {
        return $this->container()->get(BlockTypeController::class);
    }

    private function req(): Request
    {
        return Request::create('/x', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}');
    }

    /** @return array<string,mixed> */
    private function json(\Glueful\Http\Response $res): array
    {
        return (array) json_decode((string) $res->getContent(), true);
    }

    public function testCrudLifecycle(): void
    {
        $store = $this->api()->store(new BlockTypeData(
            slug: 'hero',
            label: 'Hero',
            icon: 'i-lucide-star',
            description: null,
            schema: [new FieldDefinitionData(name: 'heading', type: 'string')],
        ), $this->req());
        self::assertSame(201, $store->getStatusCode());

        // Duplicate slug → 422.
        $dup = $this->api()->store(new BlockTypeData(
            slug: 'hero',
            label: 'Again',
            icon: null,
            description: null,
            schema: [],
        ), $this->req());
        self::assertSame(422, $dup->getStatusCode());

        // §2 schema rules surface as 422 (localized — nested `blocks` fields are
        // ALLOWED since the nesting amendment; see BlockTypeRepositoryTest).
        $bad = $this->api()->store(new BlockTypeData(
            slug: 'bad',
            label: 'Bad',
            icon: null,
            description: null,
            schema: [new FieldDefinitionData(name: 's', type: 'string', localized: true)],
        ), $this->req());
        self::assertSame(422, $bad->getStatusCode());

        $list = $this->json($this->api()->index(Request::create('/x', 'GET')));
        self::assertCount(1, $list['data']['block_types']);

        $show = $this->json($this->api()->show(Request::create('/x', 'GET'), 'hero'));
        self::assertSame('Hero', $show['data']['block_type']['label']);

        $update = $this->api()->update(new UpdateBlockTypeData(
            label: 'Hero v2',
            icon: null,
            description: 'Big banner',
            schema: [new FieldDefinitionData(name: 'heading', type: 'string')],
        ), Request::create('/x', 'PATCH'), 'hero');
        self::assertSame(200, $update->getStatusCode());

        self::assertSame(200, $this->api()->deactivate('hero')->getStatusCode());
        $repo = new BlockTypeRepository($this->connection());
        self::assertFalse($repo->findBySlug('hero')['active']);
        self::assertSame(200, $this->api()->activate('hero')->getStatusCode());
        self::assertTrue($repo->findBySlug('hero')['active']);

        self::assertSame(404, $this->api()->show(Request::create('/x', 'GET'), 'ghost')->getStatusCode());
    }

    public function testRoutesCarryTheContentPermissions(): void
    {
        foreach (
            [
                ['GET', '/v1/admin/block-types', 'content.view'],
                ['POST', '/v1/admin/block-types', 'content.manage'],
                ['GET', '/v1/admin/block-types/{slug}', 'content.view'],
                ['PATCH', '/v1/admin/block-types/{slug}', 'content.manage'],
                ['POST', '/v1/admin/block-types/{slug}/activate', 'content.manage'],
                ['POST', '/v1/admin/block-types/{slug}/deactivate', 'content.manage'],
            ] as [$method, $path, $permission]
        ) {
            $route = $this->findRoute($method, $path);
            self::assertNotNull($route, "missing route {$method} {$path}");
            self::assertContains(
                "content_permission:{$permission}",
                (array) ($route['middleware'] ?? []),
                "wrong permission on {$method} {$path}",
            );
        }
    }
}
