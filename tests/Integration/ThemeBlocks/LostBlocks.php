<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocks;

use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Layouts\LayoutRepository;
use Thallo\Core\Content\Layouts\LayoutWriteLock;
use Thallo\Core\Content\Patterns\SavedSectionRepository;
use Thallo\Core\Content\Regions\RegionRepository;

/** Two block types of the site's own, `lostcard` and `lostnest`, which holds others, and places to put them. */
trait LostBlocks
{
    use LiveContentWriters;

    private function blocksToLose(): void
    {
        $this->replaceWorld();
        $types = $this->container()->get(BlockTypeRepository::class);
        $types->create(['slug' => 'lostcard', 'label' => 'Card', 'schema' => [
            ['name' => 'title', 'type' => 'string'],
        ]]);
        $types->create(['slug' => 'lostnest', 'label' => 'Nest', 'schema' => [
            ['name' => 'inner', 'type' => 'blocks'],
        ]]);
    }

    /** @param list<array<string,mixed>> $body */
    private function draft(array $body): string
    {
        [$entry] = $this->entry();
        $this->saveBody($entry, $body);
        return $entry;
    }

    /**
     * An entry whose English draft has no block, so that only the French one counts.
     *
     * @param list<array<string,mixed>> $body
     */
    private function inFrench(array $body): string
    {
        $entry = $this->draft([]);
        $this->repo()->createLocaleDraft($entry, 'fr', 1, self::USER);
        $this->repo()->saveDraft($entry, 'fr', ['title' => 'Page', 'body' => $body], 1, 0, self::USER);
        return $entry;
    }

    /** @param list<array<string,mixed>> $blocks */
    private function layout(string $target, array $blocks): void
    {
        $this->container()->get(LayoutWriteLock::class)->within('entry', $target, fn () => $this->container()
            ->get(LayoutRepository::class)->saveExpected('entry', $target, $blocks, [], 0, self::USER));
    }

    /** @param list<array<string,mixed>> $blocks */
    private function region(string $slug, array $blocks): void
    {
        $this->container()->get(RegionRepository::class)->save($slug, $blocks, [], self::USER);
    }

    /** @param array<string,mixed> $block */
    private function section(array $block): string
    {
        return $this->container()->get(SavedSectionRepository::class)
            ->create('Section', 'Saved', null, $block, null, self::USER);
    }

    private function age(string $search, int $seconds): void
    {
        $this->connection()->table('block_searches')->where('uuid', '=', $search)
            ->update(['created_at' => gmdate('Y-m-d H:i:s', time() - $seconds)]);
    }

    /**
     * @param array<string,string> $where
     * @return array<string,mixed>|null
     */
    private function row(string $table, array $where): ?array
    {
        return $this->connection()->table($table)->where($where)->first();
    }

    /** @return array<string,mixed> */
    private static function card(string $title = 'Hi'): array
    {
        return ['id' => 'card00000001', 'type' => 'lostcard', 'data' => ['title' => $title], 'settings' => []];
    }

    /** @return array<string,mixed> */
    private static function nested(): array
    {
        $in = static fn (string $id, array $block): array
            => ['id' => $id, 'type' => 'lostnest', 'data' => ['inner' => [$block]], 'settings' => []];
        return $in('nest00000001', $in('nest00000002', self::card()));
    }
}
