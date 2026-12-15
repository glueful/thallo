<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Parts;

/** Site choices can be short slugs, too. Elsewhere look for a UUID or a mixed 12-character id. */
final class IdShapes
{
    private const CHOICES = [
        'product', 'products', 'product_slug', 'category', 'categories', 'category_slug', 'menu', 'form',
        'product_id', 'category_id', 'menu_id', 'form_id', 'product_uuid', 'category_uuid', 'menu_uuid', 'form_uuid',
    ];
    private const OPTIONS = '/(?:^|[._-])(products?|categor(?:y|ies)|menus?|forms?)$/';
    private const UUID = '/[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}/i';
    private const SHORT = '/(?<![A-Za-z0-9_-])[A-Za-z0-9_-]{12}(?![A-Za-z0-9_-])/';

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
        if ($asset || $choice || (is_string($value) && self::looksLikeId($value))) {
            $paths[] = $path;
        }
    }

    private static function looksLikeId(string $text): bool
    {
        if (preg_match(self::UUID, $text)) {
            return true;
        }
        preg_match_all(self::SHORT, $text, $matches);
        foreach ($matches[0] as $word) {
            if (
                (preg_match('/[a-zA-Z]/', $word) && preg_match('/[0-9]/', $word))
                || (preg_match('/[a-z]/', $word) && preg_match('/[A-Z]/', substr($word, 1)))
            ) {
                return true;
            }
        }
        return false;
    }
}
