<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Thallo\Render\ThemeConfigError;

/**
 * The `settings` block of a theme.json (modern-default-theme spec §5a). Fixed vocabulary on
 * purpose — presentation is a system contract: top level allows `show_title` (bool), `layout`
 * ('full'|'centered'), and `types` (map of content-type slug -> the same two keys). Anything else
 * is rejected LOUDLY, same posture as an invalid theme.json.
 */
final class ThemeSettingsBlock
{
    /**
     * @param mixed $raw the block as decoded; absent = []
     * @return array<string,mixed>
     * @throws ThemeConfigError naming the first thing that is wrong
     */
    public static function validate(mixed $raw, string $themeName): array
    {
        if ($raw === null || $raw === []) {
            return [];
        }
        if (!is_array($raw)) {
            throw new ThemeConfigError("Theme \"{$themeName}\": `settings` must be an object.");
        }
        $clean = self::pair($raw, $themeName, 'settings');
        if (isset($raw['types'])) {
            if (!is_array($raw['types'])) {
                throw new ThemeConfigError("Theme \"{$themeName}\": `settings.types` must be an object.");
            }
            $types = [];
            foreach ($raw['types'] as $slug => $typeRaw) {
                if (!is_array($typeRaw)) {
                    throw new ThemeConfigError(
                        "Theme \"{$themeName}\": `settings.types.{$slug}` must be an object.",
                    );
                }
                $types[(string) $slug] = self::pair($typeRaw, $themeName, "settings.types.{$slug}");
            }
            $clean['types'] = $types;
        }
        return $clean;
    }

    /**
     * @param array<mixed> $raw
     * @return array<string,mixed>
     */
    private static function pair(array $raw, string $themeName, string $path): array
    {
        $clean = [];
        foreach ($raw as $key => $value) {
            if ($key === 'types' && $path === 'settings') {
                continue; // validated by the caller
            }
            if ($key === 'show_title') {
                if (!is_bool($value)) {
                    throw new ThemeConfigError("Theme \"{$themeName}\": `{$path}.show_title` must be a boolean.");
                }
                $clean['show_title'] = $value;
            } elseif ($key === 'layout') {
                if (!in_array($value, ['full', 'centered'], true)) {
                    throw new ThemeConfigError(
                        "Theme \"{$themeName}\": `{$path}.layout` must be 'full' or 'centered'.",
                    );
                }
                $clean['layout'] = $value;
            } else {
                throw new ThemeConfigError("Theme \"{$themeName}\": unknown setting `{$path}.{$key}`.");
            }
        }
        return $clean;
    }
}
