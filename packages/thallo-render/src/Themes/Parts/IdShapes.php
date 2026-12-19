<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Parts;

use Thallo\Contracts\Style\FontStacks;

/**
 * What in a theme's file points at one site's own things, known by where it is, never by how a word looks
 * (theme blocks spec, "What a page file holds"): a value in a reference, picture or site-options field, a
 * style class, an uploaded typeface. A block the theme does not define is a block of Thallo or a pack; its
 * fields are known by their names (every such field of theirs is among them: ThemePartsReaderTest). Text,
 * codes and addresses of other websites pass whatever their form. That no id of the exporting workspace is
 * left in ordinary text is for the export, which knows its ids (WorkspaceIds).
 */
final class IdShapes
{
    private const CHOICES = [
        'product', 'products', 'product_slug', 'category', 'categories', 'category_slug', 'menu', 'form',
        'product_id', 'category_id', 'menu_id', 'form_id', 'product_uuid', 'category_uuid', 'menu_uuid', 'form_uuid',
    ];
    private const OPTIONS = '/(?:^|[._-])(products?|categor(?:y|ies)|menus?|forms?)$/';

    private const MEDIA = [
        'image', 'images', 'video', 'audio', 'poster', 'file', 'background_image', 'background_video',
    ];

    /**
     * @param list<array<string,mixed>> $fields
     * @param array<string,\Thallo\Contracts\ThemeBlocks\BlockDefinition> $definitions
     * @return list<string>
     */
    public static function in(array $value, array $fields, array $definitions = []): array
    {
        $schema = array_column($fields, null, 'name');
        $paths = [];
        foreach ($value as $key => $item) {
            $field = $schema[$key] ?? [];
            $source = $field['options_source'] ?? '';
            $type = $field['type'] ?? null;
            $choice = $type === 'reference' || ($field === [] && in_array($key, self::CHOICES, true))
                || (is_string($source) && preg_match(self::OPTIONS, $source));
            $asset = $type === 'asset' || ($field === [] && in_array($key, self::MEDIA, true));
            self::scan($item, (string) $key, $paths, $choice || $key === 'classes', $asset, $definitions);
        }
        return $paths;
    }

    /** Skip display text only in the declaration. The same keys in settings can hold site data. */
    public static function inDefinition(array $file): array
    {
        unset($file['label'], $file['description'], $file['category'], $file['icon']);
        foreach ($file['fields'] ?? [] as $i => $field) {
            unset($field['label'], $field['help'], $field['group'], $field['enum_labels']);
            $file['fields'][$i] = $field;
        }
        $paths = [];
        foreach ($file as $key => $value) {
            if ($key !== 'starter_content') {
                self::scan($value, $key, $paths, false, false, []);
            }
        }
        return $paths;
    }

    private static function scan(
        mixed $value,
        string $path,
        array &$paths,
        bool $choice,
        bool $asset,
        array $definitions,
    ): void {
        if ($value === null || $value === '' || $value === []) {
            return;
        }
        if (is_array($value)) {
            if ($asset && isset($value['theme_asset']) && PartFile::asset($value['theme_asset'])) {
                $asset = false;
            }
            if (self::uploadedFont($value)) {
                $paths[] = "{$path}.value";
                return;
            }
            foreach ($value as $key => $child) {
                $at = "{$path}.{$key}";
                if ($key === 'data' && is_array($child) && is_string($value['type'] ?? null)) {
                    $fields = $definitions[$value['type']]->fields ?? [];
                    foreach (self::in($child, $fields, $definitions) as $found) {
                        $paths[] = "{$at}.{$found}";
                    }
                } else {
                    self::scan($child, $at, $paths, $choice || $key === 'classes', $asset, $definitions);
                }
            }
            return;
        }
        if ($asset || $choice) {
            $paths[] = $path;
        }
    }

    /** A typeface token naming a family uploaded to one site; every site has the theme's and the named ones. */
    private static function uploadedFont(array $value): bool
    {
        $font = $value['value'] ?? null;
        return ($value['type'] ?? null) === 'font' && is_string($font)
            && !in_array($font, ['theme', 'inherit'], true) && FontStacks::named($font) === null;
    }
}
