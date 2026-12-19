<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeExport;

use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Authorization\PermissionRequirementAuthority;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ExportSelection;
use Thallo\Contracts\ThemeBlocks\NothingToExport;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Sources\BlockContentTypes;
use Thallo\Core\Content\Export\ExportableContent;
use Thallo\Core\Content\Export\PagePortability;
use Thallo\Core\Content\Export\WorkspaceIds;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Content\Repositories\EntryRepository;
use Thallo\Core\Content\Services\PublishService;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;

/**
 * A workspace's pages and blocks go only into its own export, whoever asks and whatever they may read. Opt-in, like
 * every retrofit suite: THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class ExportWorkspaceTest extends RetrofittedTenantTestCase
{
    private const USER = 'user00000001';

    /** @var array<string,string> workspace => its page */
    private array $pages = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([self::$tenantAUuid => 'Page of A', self::$tenantBUuid => 'Page of B'] as $workspace => $title) {
            $this->pages[$workspace] = $this->runAsTenant($workspace, fn (): string => $this->page($title));
        }
    }

    public function testOnlyTheWorkspacesOwnPagesAndBlocksAreListed(): void
    {
        foreach ([self::$tenantAUuid => 'lostcard', self::$tenantBUuid => 'cardofb'] as $workspace => $block) {
            $choices = $this->runAsTenant($workspace, fn () => $this->export()->choices(Request::create('/'), 'shop'));
            self::assertSame([$this->pages[$workspace]], array_column($choices->pages, 'uuid'));
            self::assertContains($block, array_column($choices->blocks, 'slug'));
        }
        $inA = $this->runAsTenant(self::$tenantAUuid, fn () => $this->export()->choices(Request::create('/'), 'shop'));
        self::assertNotContains('cardofb', array_column($inA->blocks, 'slug'));
    }

    public function testABlockOfAnotherWorkspaceIsNotRead(): void
    {
        $this->expectException(NothingToExport::class);
        $this->runAsTenant(self::$tenantAUuid, fn (): mixed => $this->export()->read(
            Request::create('/'),
            'shop',
            new ExportSelection([], ['cardofb']),
        ));
    }

    public function testAPageOfAnotherWorkspaceIsNotRead(): void
    {
        [$a, $b] = [self::$tenantAUuid, self::$tenantBUuid];
        // Read in B, it is there.
        $this->runAsTenant($b, fn (): mixed => $this->export()->read(Request::create('/'), 'shop', new ExportSelection(
            [['uuid' => $this->pages[$b], 'locale' => 'en', 'name' => 'home', 'label' => 'Home']],
            [],
        )));
        $this->expectException(NothingToExport::class);
        $this->runAsTenant($a, fn (): mixed => $this->export()->read(Request::create('/'), 'shop', new ExportSelection(
            [['uuid' => $this->pages[$b], 'locale' => 'en', 'name' => 'home', 'label' => 'Home']],
            [],
        )));
    }

    /**
     * The export as the site wires it, with its id search: only this workspace's ids count. Another's page or
     * file named in a heading is a word like any other; this one's stops the zip.
     */
    public function testOnlyTheWorkspacesOwnIdsAreHeld(): void
    {
        [$a, $b] = [self::$tenantAUuid, self::$tenantBUuid];
        $now = date('Y-m-d H:i:s');
        foreach ([$a => 'blobofA00001', $b => 'blobofB00001'] as $workspace => $blob) {
            $this->runAsTenant($workspace, function () use ($workspace, $blob, $now): void {
                $this->connection()->table('blobs')->insert([
                    'uuid' => $blob, 'name' => "{$blob}.png", 'mime_type' => 'image/png', 'size' => 70,
                    'url' => "/uploads/{$blob}.png", 'storage_type' => 'uploads', 'visibility' => 'public',
                    'status' => 'active', 'created_by' => self::USER, 'created_at' => $now,
                ]);
                $this->connection()->table('media_assets')->insert([
                    'blob_uuid' => $blob, 'tenant_uuid' => $workspace, 'created_at' => $now,
                ]);
            });
        }
        $ofB = "{$this->pages[$b]} blobofB00001";
        $ofA = "{$this->pages[$a]} blobofA00001";
        $held = $this->runAsTenant($a, function () use ($ofA, $ofB): array {
            $export = $this->export(true);
            $page = $this->page('Named', "{$ofB} | {$ofA}");
            return $export->read(Request::create('/'), 'shop', new ExportSelection(
                [['uuid' => $page, 'locale' => 'en', 'name' => 'home', 'label' => 'Home']],
                [],
            ))->held;
        });
        self::assertSame([
            "pages/home.json, blocks.0.data.title: an id of this site (entry)",
            "pages/home.json, blocks.0.data.title: an id of this site (media)",
        ], $held);
    }

    /** Somebody who may read everything: only the workspace can keep a page out. */
    /** @param bool $wired with the site's own portability (its access to files) and id search */
    private function export(bool $wired = false): ExportableContent
    {
        $everything = new class implements PermissionRequirementAuthority {
            public function allows(Request $request, array $requirements): bool
            {
                return true;
            }
        };
        return new ExportableContent(
            $this->connection(),
            $everything,
            $this->container()->get(BlockRegistry::class),
            $this->container()->get(BlockContentTypes::class),
            $wired ? $this->container()->get(PagePortability::class) : null,
            $wired ? $this->container()->get(WorkspaceIds::class) : null,
        );
    }

    private function page(string $title, string $text = 'Hi'): string
    {
        $blocks = $this->container()->get(BlockTypeRepository::class);
        $blocks->findBySlug('lostcard') !== null ?: $blocks->create(['slug' => 'lostcard', 'label' => 'Card',
            'schema' => [['name' => 'title', 'type' => 'string']]]);
        if ($title === 'Page of B') {
            $blocks->create(['slug' => 'cardofb', 'label' => 'Card of B', 'schema' => []]);
        }
        $types = $this->container()->get(ContentTypeRepository::class);
        $type = $types->findBySlug('lost')['uuid'] ?? $types->create([
            'slug' => 'lost', 'name' => 'Lost', 'public_delivery' => true,
            'schema' => [['name' => 'title', 'type' => 'string'], ['name' => 'body', 'type' => 'blocks']],
        ]);
        $entries = $this->container()->get(EntryRepository::class);
        $entry = $entries->createEntry($type, 'en', 1, self::USER);
        $card = ['id' => 'card00000001', 'type' => 'lostcard', 'data' => ['title' => $text], 'settings' => []];
        $entries->saveDraft($entry, 'en', ['title' => $title, 'body' => [$card]], 1, 0, self::USER);
        $this->container()->get(PublishService::class)->publish($entry, 'en', self::USER);
        return $entry;
    }
}
