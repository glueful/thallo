<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Parts;

use Thallo\Contracts\Style\FontStacks;

/**
 * What in a theme's file points at one site's own things, known by where it is, never by how a word looks
 * (theme blocks spec, "`pages/{name}.json`"):
 *
 * - in a block's data, any value of a reference field, of a picture field that is not a packed `theme_asset`,
 *   and of a field whose options are the site's products, categories, menus, forms or tags;
 * - in a block's settings, its style classes and a typeface that was uploaded to the site.
 *
 * Blocks inside blocks are judged the same way, at any depth, where a field holds blocks. A block the theme
 * does not define is a block of Thallo or a pack: its fields are known by their names, and every such field of
 * theirs is among them (ThemePartsReaderTest). Anything else is text and passes whatever its form, also in
 * free JSON. That no id of the exporting workspace is left in text is for the export, which knows its ids
 * (WorkspaceIds).
 */
final class IdShapes
{
    /** Fields of Thallo's and the packs' blocks that pick one of the site's things, by their names. */
    public const CHOICES = [
        'product', 'products', 'product_slug', 'category', 'categories', 'category_slug', 'menu', 'form', 'tags',
        'product_id', 'category_id', 'menu_id', 'form_id', 'product_uuid', 'category_uuid', 'menu_uuid', 'form_uuid',
    ];

    /** Where a field's options come from, when they are the site's own things. */
    public const OPTIONS = '/(?:^|[._-])(products?|categor(?:y|ies)|menus?|forms?|tags?)$/';

    /** Picture, video and file fields of Thallo's and the packs' blocks, by their names. */
    public const MEDIA = [
        'image', 'images', 'video', 'audio', 'poster', 'file', 'background_image', 'background_video',
    ];

    /**
     * A block's data, and the blocks inside it.
     *
     * @param array<string,mixed> $value
     * @param list<array<string,mixed>> $fields
     * @param array<string,\Thallo\Contracts\ThemeBlocks\BlockDefinition> $definitions
     * @param bool $mayPack whether a packed picture may stand there: a page's, which its insert copies into the media
     *        library; not a block's starter content, which nothing copies
     * @return list<string>
     */
    public static function in(array $value, array $fields, array $definitions = [], bool $mayPack = true): array
    {
        $schema = array_column($fields, null, 'name');
        $paths = [];
        foreach ($value as $key => $item) {
            $key = (string) $key;
            $field = $schema[$key] ?? [];
            $type = $field['type'] ?? null;
            if ($type === 'blocks' || ($field === [] && self::blockList($item))) {
                foreach (is_array($item) ? $item : [] as $i => $record) {
                    if (is_array($record)) {
                        array_push($paths, ...self::record($record, "{$key}.{$i}", $definitions, $mayPack));
                    }
                }
                continue;
            }
            if ($item === null || $item === '' || $item === []) {
                continue;
            }
            $source = $field['options_source'] ?? '';
            if (
                $type === 'reference'
                || ($field === [] && in_array($key, self::CHOICES, true))
                || (is_string($source) && preg_match(self::OPTIONS, $source))
            ) {
                $paths[] = $key;
            } elseif ($type === 'asset' || ($field === [] && in_array($key, self::MEDIA, true))) {
                if (!$mayPack || !self::packed($item)) {
                    $paths[] = $key;
                }
            }
        }
        return $paths;
    }

    /**
     * A block's settings: its style classes, and a typeface uploaded to the site, wherever its style has one.
     *
     * @param array<string,mixed> $settings
     * @return list<string>
     */
    public static function inSettings(array $settings): array
    {
        $paths = [];
        if (($settings['classes'] ?? []) !== [] && ($settings['classes'] ?? null) !== null) {
            $paths[] = 'classes';
        }
        unset($settings['classes']);
        self::fonts($settings, '', $paths);
        return $paths;
    }

    /**
     * @param array<string,mixed> $record
     * @param array<string,\Thallo\Contracts\ThemeBlocks\BlockDefinition> $definitions
     * @return list<string>
     */
    private static function record(array $record, string $at, array $definitions, bool $mayPack): array
    {
        $type = $record['type'] ?? null;
        $fields = is_string($type) ? ($definitions[$type]->fields ?? []) : [];
        $paths = [];
        if (is_array($record['data'] ?? null)) {
            foreach (self::in($record['data'], $fields, $definitions, $mayPack) as $found) {
                $paths[] = "{$at}.data.{$found}";
            }
        }
        if (is_array($record['settings'] ?? null)) {
            foreach (self::inSettings($record['settings']) as $found) {
                $paths[] = "{$at}.settings.{$found}";
            }
        }
        return $paths;
    }

    /** A list of blocks where no field says so: as PageFile knows one. */
    private static function blockList(mixed $value): bool
    {
        return is_array($value) && $value !== [] && array_is_list($value)
            && isset($value[0]['type'], $value[0]['data']);
    }

    /** A picture the theme brings: its file in `assets/` and its text, nothing else. One or a list of them. */
    private static function packed(mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }
        if (array_is_list($value)) {
            foreach ($value as $one) {
                if (!self::packed($one)) {
                    return false;
                }
            }
            return true;
        }
        return isset($value['theme_asset']) && PartFile::asset($value['theme_asset'])
            && array_diff(array_keys($value), ['theme_asset', 'alt']) === [];
    }

    /** @param list<string> $paths */
    private static function fonts(array $value, string $path, array &$paths): void
    {
        $font = $value['value'] ?? null;
        if (
            ($value['type'] ?? null) === 'font' && is_string($font) && $font !== 'theme'
            && FontStacks::named($font) === null
        ) {
            $paths[] = "{$path}value";
            return;
        }
        foreach ($value as $key => $child) {
            if (is_array($child)) {
                self::fonts($child, "{$path}{$key}.", $paths);
            }
        }
    }
}
