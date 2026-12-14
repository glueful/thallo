<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Tenancy;

use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Loss\BlockPlaceSearch;
use Thallo\Core\Content\Blocks\Loss\LossWorkspaces;
use Thallo\Core\Content\Blocks\Loss\SearchRepository;
use Thallo\Core\Content\Blocks\Loss\SearchState;
use Thallo\Core\Content\Layouts\LayoutRepository;
use Thallo\Core\Content\Layouts\LayoutWriteLock;
use Thallo\Core\Content\Patterns\SavedSectionRepository;
use Thallo\Core\Content\Regions\RegionRepository;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Content\Repositories\EntryRepository;
use Thallo\Core\Content\Services\PublishService;
use Thallo\Core\Tests\Support\RetrofittedTenantTestCase;

/**
 * A search for blocks with workspaces on, under real enforcement. Opt-in, like every retrofit suite:
 * THALLO_TENANCY_DEV_LINK=1 with glueful/tenancy dev-linked.
 */
final class BlockPlaceSearchTenancyTest extends RetrofittedTenantTestCase
{
    public function testOneRequestSearchesEachWorkspaceByItsOwnContentAndBlockTypes(): void
    {
        $search = $this->container()->get(BlockPlaceSearch::class);
        $expected = [];
        // A block type of the same name keeps its inner blocks under another name in each.
        foreach ([self::$tenantAUuid => 'left', self::$tenantBUuid => 'right'] as $workspace => $field) {
            $expected[$workspace] = $this->runAsTenant($workspace, fn (): array => $this->content($field));
        }

        $states = [];
        foreach (array_keys($expected) as $workspace) {
            $states[$workspace] = $this->runAsTenant(
                $workspace,
                static fn (): SearchState => $search->go(SearchState::for(['lostcard']), 60.0),
            );
            self::assertSame($expected[$workspace], array_keys($states[$workspace]->places()));
            self::assertSame(5, $states[$workspace]->read());
        }
        // Each by its own documents, asked for both at once.
        $of = array_map('strval', array_keys($states));
        $across = $this->container()->get(LossWorkspaces::class);
        $now = $across->across($of, static fn (): array => [$search->digests($of), $search->schemasNow($of)]);
        foreach ($states as $workspace => $state) {
            self::assertCount(5, $now[0][$workspace]);
            self::assertSame([], $state->changedSources($now[0][$workspace]));
            self::assertSame(
                $now[1][$workspace],
                $across->across([$workspace], static fn (): array => $search->schemasNow([$workspace]))[$workspace],
            );
        }
        self::assertNotSame(...array_values($now[1]));

        [$a, $b] = array_keys($expected);
        // What one changes is not a change of the other.
        $this->runAsTenant($b, fn () => $this->container()->get(RegionRepository::class)->save('header', [], [], null));
        $now = $across->across($of, static fn (): array => $search->digests($of));
        self::assertSame(
            [[], ['region']],
            [$states[$a]->changedSources($now[$a]), $states[$b]->changedSources($now[$b])],
        );
        $again = $this->runAsTenant($a, static fn (): ?array => $search->catchUp($states[$a], ['region'], 200));
        self::assertSame([$states[$a], 0], $again, "another workspace's header is not there");

        // One search is about all of them, and can be stored from anywhere.
        $searches = $this->container()->get(SearchRepository::class);
        $id = $this->runAsTenant($a, static fn (): string => $searches->create('user00000001', 'a theme', $states));
        self::assertEquals($states, $searches->find($id, 'user00000001')['states']);
        self::assertEquals(
            $states,
            $this->runAsTenant($b, static fn (): ?array => $searches->find($id, 'user00000001'))['states'],
        );
    }

    /** @return list<string> the places */
    private function content(string $field): array
    {
        $types = $this->container()->get(BlockTypeRepository::class);
        $types->create(['slug' => 'lostcard', 'label' => 'Card', 'schema' => [
            ['name' => 'title', 'type' => 'string'],
        ]]);
        $types->create(['slug' => 'lostnest', 'label' => 'Nest', 'schema' => [['name' => $field, 'type' => 'blocks']]]);
        $nest = ['id' => 'nest00000001', 'type' => 'lostnest', 'settings' => [], 'data' => [$field => [
            ['id' => 'card00000001', 'type' => 'lostcard', 'data' => ['title' => 'Hi'], 'settings' => []],
        ]]];
        $type = $this->container()->get(ContentTypeRepository::class)->create([
            'slug' => 'lost', 'name' => 'Lost', 'public_delivery' => true,
            'schema' => [['name' => 'title', 'type' => 'string'], ['name' => 'body', 'type' => 'blocks']],
        ]);
        $entries = $this->container()->get(EntryRepository::class);
        $entry = $entries->createEntry($type, 'en', 1, 'user00000001');
        $entries->saveDraft($entry, 'en', ['title' => 'Page', 'body' => [$nest]], 1, 0, 'user00000001');
        $this->container()->get(PublishService::class)->publish($entry, 'en', 'user00000001');
        $this->container()->get(LayoutWriteLock::class)->within('entry', 'lost', fn () => $this->container()
            ->get(LayoutRepository::class)->saveExpected('entry', 'lost', [$nest], [], 0, null));
        $this->container()->get(RegionRepository::class)->save('footer', [$nest], [], null);
        $section = $this->container()->get(SavedSectionRepository::class)
            ->create('Section', 'Saved', null, $nest, null, null);
        return ["entry_published:{$entry}:en", "entry_draft:{$entry}:en", 'layout:entry:lost', 'region:footer',
            "saved_section:{$section}"];
    }
}
