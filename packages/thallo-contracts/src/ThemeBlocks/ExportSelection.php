<?php

declare(strict_types=1);

namespace Thallo\Contracts\ThemeBlocks;

/**
 * What somebody chose to put into a theme's zip: ids only, which say nothing about whether they may be read. A page
 * may be chosen in several of its languages, each as a page file of its own.
 */
final class ExportSelection
{
    public const MOST_PAGES = 50;
    public const MOST_BLOCKS = 100;
    public const MOST_PICTURES = 1000;

    /** An entry's id, a language and a block's name: anything else is no id of this site. */
    private const UUID = '/\A[A-Za-z0-9_-]{1,12}\z/';
    private const LOCALE = '/\A[A-Za-z0-9_-]{1,16}\z/';
    private const SLUG = '/\A[a-z][a-z0-9_-]{0,63}\z/';
    /** A page file's name, as a path in the theme: never a folder of its own, nor outside it. */
    private const NAME = '/\A[a-z0-9][a-z0-9_-]{0,63}\z/';

    /**
     * @param list<array{uuid: string, locale: string, name: string, label: string}> $pages each with its page file
     * @param list<string> $blocks block slugs
     * @param list<string> $withoutPictures pictures of the pages, by their file's id, left out as placeholders
     */
    public function __construct(
        public readonly array $pages,
        public readonly array $blocks,
        public readonly array $withoutPictures = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->pages === [] && $this->blocks === [];
    }

    /**
     * As it was sent; anything else than that shape is refused.
     *
     * @throws \InvalidArgumentException saying what is wrong
     */
    public static function fromArray(mixed $pages, mixed $blocks, mixed $withoutPictures = null): self
    {
        $pages ??= [];
        $blocks ??= [];
        $withoutPictures ??= [];
        if (!is_array($pages) || !array_is_list($pages)) {
            throw new \InvalidArgumentException(
                '`pages` is a list of pages, each with its uuid, locale, name and label.',
            );
        }
        if (!is_array($blocks) || !array_is_list($blocks)) {
            throw new \InvalidArgumentException('`blocks` is a list of block names.');
        }
        if (count($pages) > self::MOST_PAGES || count($blocks) > self::MOST_BLOCKS) {
            throw new \InvalidArgumentException(
                'A theme can have ' . self::MOST_PAGES . ' pages and ' . self::MOST_BLOCKS . ' blocks at most.',
            );
        }
        $chosen = [];
        foreach ($pages as $page) {
            $page = is_array($page) ? $page : [];
            $text = static fn (string $key, int $most): ?string => is_string($page[$key] ?? null)
                && trim($page[$key]) !== '' && mb_strlen($page[$key]) <= $most ? $page[$key] : null;
            $file = [
                'uuid' => $text('uuid', 12),
                'locale' => $text('locale', 16),
                'name' => $text('name', 64),
                'label' => $text('label', 120),
            ];
            if (in_array(null, $file, true)) {
                throw new \InvalidArgumentException('Each page needs its uuid, its language, a name and a label.');
            }
            if (preg_match(self::UUID, $file['uuid']) !== 1 || preg_match(self::LOCALE, $file['locale']) !== 1) {
                throw new \InvalidArgumentException('A page is chosen by its uuid and language.');
            }
            if (preg_match(self::NAME, $file['name']) !== 1) {
                throw new \InvalidArgumentException(
                    "\"{$file['name']}\" cannot be the name of a page. Use small letters, numbers, hyphens and "
                        . 'underscores, starting with a letter or number.',
                );
            }
            $chosen[] = $file;
        }
        $copies = array_map(static fn (array $file): string => "{$file['uuid']} {$file['locale']}", $chosen);
        if (count(array_unique($copies)) !== count($copies)) {
            throw new \InvalidArgumentException('A page is chosen twice in the same language.');
        }
        $names = array_map(static fn (array $file): string => strtolower($file['name']), $chosen);
        if (count(array_unique($names)) !== count($names)) {
            throw new \InvalidArgumentException('Two pages have the same name. Give each its own.');
        }
        foreach ($blocks as $slug) {
            if (!is_string($slug) || preg_match(self::SLUG, $slug) !== 1) {
                throw new \InvalidArgumentException('`blocks` is a list of block names.');
            }
        }
        $isList = is_array($withoutPictures) && array_is_list($withoutPictures)
            && count($withoutPictures) <= self::MOST_PICTURES;
        foreach ($isList ? $withoutPictures : [null] as $picture) {
            if (!is_string($picture) || preg_match(self::UUID, $picture) !== 1) {
                throw new \InvalidArgumentException('`without_pictures` is a list of the pictures\' ids.');
            }
        }
        $without = array_values(array_unique($withoutPictures));
        sort($without, SORT_STRING);
        return new self($chosen, array_values(array_unique($blocks)), $without);
    }

    /**
     * @return array{pages: list<array{uuid: string, locale: string, name: string, label: string}>,
     *         blocks: list<string>, without_pictures: list<string>}
     */
    public function toArray(): array
    {
        return ['pages' => $this->pages, 'blocks' => $this->blocks, 'without_pictures' => $this->withoutPictures];
    }
}
