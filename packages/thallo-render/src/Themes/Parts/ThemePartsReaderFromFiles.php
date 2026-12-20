<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Parts;

use InvalidArgumentException;
use Thallo\Contracts\ThemeBlocks\BlockRegistry;
use Thallo\Contracts\ThemeBlocks\ThemeParts;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Render\Themes\Archive\ThemeArchiveRules;

final class ThemePartsReaderFromFiles implements ThemePartsReader
{
    public function __construct(
        private readonly BlockRegistry $registry,
        private readonly PartLimits $limits = new PartLimits(),
    ) {
    }

    public function read(string $dir): ThemeParts
    {
        $blocks = $pages = $problems = [];
        $hash = hash_init('sha256');
        // Read definitions first so a page can use the fields of any block the theme brings.
        foreach ($this->limits->files as $folder => $max) {
            $root = $dir . '/' . $folder;
            if (!file_exists($root) && !is_link($root)) {
                continue;
            }
            $entries = !is_link($root) && is_dir($root) ? @scandir($root) : false;
            if ($entries === false) {
                $problems[] = ['file' => $folder, 'message' => 'Cannot read this folder.'];
                continue;
            }
            $count = 0;
            foreach ($entries as $entry) {
                $path = "{$folder}/{$entry}";
                if (ThemeArchiveRules::passedOver($path)) {
                    continue;
                }
                hash_update($hash, $path . "\0");
                try {
                    if (++$count > $max) {
                        throw new InvalidArgumentException("There may be at most {$max} files in {$folder}/.");
                    }
                    $refusal = ThemeArchiveRules::refusal($path);
                    if ($refusal !== null) {
                        throw new InvalidArgumentException($refusal);
                    }
                    $name = substr($entry, 0, -5);
                    $file = $this->decode($dir . '/' . $path, $hash);
                    if ($folder === 'blocks') {
                        $blocks[$name] = BlockFile::read($name, $file, $this->registry);
                    } else {
                        $pages[$name] = (new PageFile($blocks, $this->limits))->read($name, $file);
                    }
                } catch (\Throwable $e) {
                    $problems[] = ['file' => $path, 'message' => $e->getMessage()];
                }
            }
            if ($folder === 'blocks') {
                // A starter can contain a child defined later in the folder.
                $valid = $blocks;
                foreach ($blocks as $slug => $block) {
                    $ids = IdShapes::in($block->starterContent ?? [], $block->fields, $blocks);
                    // Nothing copies a picture of the theme in for a new block: only a page's insert does.
                    $pictures = $ids === []
                        ? IdShapes::in($block->starterContent ?? [], $block->fields, $blocks, false) : [];
                    if ($ids !== [] || $pictures !== []) {
                        $problems[] = [
                            'file' => "blocks/{$slug}.json",
                            'message' => $ids !== []
                                ? "starter_content.{$ids[0]} contains an id that belongs to one site."
                                : "starter_content.{$pictures[0]} holds a picture. A block's starter content takes "
                                    . 'none: leave it empty, or put the picture in a starter page.',
                        ];
                        unset($valid[$slug]);
                    }
                }
                $blocks = $valid;
            }
        }
        return new ThemeParts($blocks, $pages, $problems, hash_final($hash));
    }

    private function decode(string $path, \HashContext $hash): \stdClass
    {
        $raw = !is_link($path) && is_file($path)
            ? @file_get_contents($path, false, null, 0, $this->limits->bytes + 1) : false;
        if ($raw === false) {
            throw new InvalidArgumentException('Cannot read this file.');
        }
        hash_update($hash, hash('sha256', $raw));
        if (strlen($raw) > $this->limits->bytes) {
            throw new InvalidArgumentException($this->limits->tooLarge());
        }
        try {
            $file = json_decode($raw, false, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidArgumentException('Invalid JSON. ' . $e->getMessage());
        }
        if (!$file instanceof \stdClass) {
            throw new InvalidArgumentException('The file must hold one JSON object.');
        }
        return $file;
    }
}
