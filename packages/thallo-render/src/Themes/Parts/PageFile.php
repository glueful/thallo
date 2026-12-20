<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Parts;

use InvalidArgumentException;
use stdClass;
use Thallo\Contracts\ThemeBlocks\BlockDefinition;
use Thallo\Contracts\ThemeBlocks\StarterPage;
use Thallo\Render\RenderContextExtension;

final class PageFile extends PartFile
{
    private const KINDS = ['link', 'image', 'file', 'product', 'category', 'reference', 'font'];

    private int $count = 0;

    /** @param array<string,BlockDefinition> $definitions */
    public function __construct(private readonly array $definitions, private readonly PartLimits $limits)
    {
    }

    public function read(string $name, stdClass $file): StarterPage
    {
        self::header($file, ['blocks', 'needs', 'preview', 'placeholders']);
        if (!is_array($file->blocks ?? null)) {
            throw new InvalidArgumentException('blocks must be a list.');
        }
        if (isset($file->preview) && !self::asset($file->preview)) {
            throw new InvalidArgumentException('preview must name a picture in assets/.');
        }
        $needs = self::strings($file->needs ?? [], 'needs');
        $blocks = self::arrays($file->blocks);
        $this->count = 0;
        $this->checkBlocks($blocks, 'blocks', 1);
        $placeholders = $file->placeholders ?? [];
        if (!is_array($placeholders)) {
            throw new InvalidArgumentException('placeholders must be a list.');
        }
        foreach ($placeholders as $i => $placeholder) {
            if (!$placeholder instanceof stdClass) {
                throw new InvalidArgumentException("placeholders.{$i} must be an object.");
            }
            self::keys($placeholder, ['at', 'kind', 'label']);
            self::label($placeholder);
            if (!in_array($placeholder->kind ?? null, self::KINDS, true)) {
                throw new InvalidArgumentException("Unknown placeholder kind at placeholders.{$i}.");
            }
            if (!self::exists($blocks, $placeholder->at ?? null)) {
                throw new InvalidArgumentException("placeholders.{$i}.at must point to a value in blocks.");
            }
        }
        return new StarterPage(
            $name,
            $file->label,
            $file->category ?? 'Pages',
            $file->description ?? '',
            $file->preview ?? null,
            $needs,
            self::arrays($placeholders),
            $blocks,
        );
    }

    private static function exists(array $blocks, mixed $at): bool
    {
        if (!is_array($at) || $at === []) {
            return false;
        }
        $here = $blocks;
        foreach ($at as $key) {
            if (
                !is_array($here) || !(array_is_list($here) ? is_int($key) : is_string($key))
                || !array_key_exists($key, $here)
            ) {
                return false;
            }
            $here = $here[$key];
        }
        return true;
    }

    private function checkBlocks(array $blocks, string $path, int $depth): void
    {
        if ($depth > RenderContextExtension::MAX_BLOCK_DEPTH && $blocks !== []) {
            throw new InvalidArgumentException("{$path} is nested too deep.");
        }
        foreach ($blocks as $i => $block) {
            $at = "{$path}.{$i}";
            if (++$this->count > $this->limits->blocksPerPage) {
                throw new InvalidArgumentException("A page may hold at most {$this->limits->blocksPerPage} blocks.");
            }
            $type = $block['type'] ?? null;
            if (!is_string($type) || !preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $type)) {
                throw new InvalidArgumentException("{$at} needs a block type.");
            }
            self::keys((object) $block, ['type', 'data', 'settings']);
            foreach (['data', 'settings'] as $key) {
                if (!is_array($block[$key] ?? null) || ($block[$key] !== [] && array_is_list($block[$key]))) {
                    throw new InvalidArgumentException("{$at}.{$key} must be an object.");
                }
            }
            $fields = $this->definitions[$type]->fields ?? [];
            $types = array_column($fields, 'type', 'name');
            $data = $block['data'];
            foreach ($data as $key => $value) {
                // Pack blocks have no file here. Recognise their children by the list of block records.
                $children = ($types[$key] ?? null) === 'blocks'
                    || (!isset($types[$key]) && isset($value[0]['type'], $value[0]['data']));
                if (!$children) {
                    continue;
                }
                if (!is_array($value) || !array_is_list($value)) {
                    throw new InvalidArgumentException("{$at}.data.{$key} must be a list of blocks.");
                }
                $this->checkBlocks($value, "{$at}.data.{$key}", $depth + 1);
                unset($data[$key]);
            }
            self::portable(IdShapes::in($data, $fields, $this->definitions), "{$at}.data.");
            self::portable(IdShapes::inSettings($block['settings']), "{$at}.settings.");
        }
    }
}
