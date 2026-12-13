<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

use Thallo\Render\Templates\TemplateRepository;

/** Changes what a theme.json says about a few keys, and leaves every other character of it as it is. */
final class ThemeManifest
{
    private const TOKEN = '~"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|[{}\[\],]|[^"{}\[\],]++~As';
    /** As {@see \Thallo\Render\Themes\ThemeReviews} takes it: a record's file has it in its name. */
    private const LONGEST_NAME = TemplateRepository::LONGEST_THEME;
    private const SPACE = " \t\n\r";

    /** Of an installed theme: its own, under the name it was given. */
    public static function named(string $json, string $name): string
    {
        return self::with($json, ['name' => $name]);
    }

    /**
     * A name that the theme in this folder may be installed under, as near to the one in its theme.json as
     * there is.
     */
    public static function nameFor(string $dir): string
    {
        $json = json_decode((string) @file_get_contents($dir . '/theme.json'), true);
        $name = is_array($json) && is_string($json['name'] ?? null) ? $json['name'] : '';
        if (ThemeRecord::isName($name) && $name !== 'default' && strlen($name) <= self::LONGEST_NAME) {
            return $name;
        }
        $name = ltrim((string) preg_replace('/[^a-z0-9_-]+/', '-', strtolower($name)), '-_');
        $name = rtrim(substr($name, 0, self::LONGEST_NAME), '-_');
        return match ($name) {
            '' => 'my-theme',
            'default' => 'default-theme',
            default => $name,
        };
    }

    /**
     * Of a copy. The gallery card ({@see \Thallo\Render\Themes\ThemeCard}) is the new theme's to write: a
     * copy is not its source's title, author or tags. It says where it came from, and keeps the screenshot,
     * since it does look the same until it is changed.
     */
    public static function copied(string $json, string $name, string $from): string
    {
        return self::with(
            $json,
            ['name' => $name, 'description' => "A copy of the {$from} theme."],
            ['title', 'author', 'tags'],
        );
    }

    /**
     * @param array<string,string> $set key => its new value; one that is not there comes last
     * @param list<string> $remove
     * @throws \InvalidArgumentException when it is not the JSON of one object
     */
    private static function with(string $json, array $set, array $remove = []): string
    {
        $start = strspn($json, self::SPACE);
        // From here on it is known to be JSON, and one object.
        if (!is_array(json_decode($json, true)) || ($json[$start] ?? '') !== '{') {
            throw new \InvalidArgumentException('theme.json is not a JSON object.');
        }
        [$members, $end] = self::members($json, $start + 1);
        $before = $tail = '';
        $kept = [];
        $missing = $set;
        foreach ($members as $i => $member) {
            // `  "key" : value  `, where what is around it belongs to it, and the last one's end to the object.
            $lead = substr($member, 0, strspn($member, self::SPACE));
            preg_match(self::TOKEN, $member, $key, 0, strlen($lead));
            $name = (string) json_decode($key[0] ?? '""');
            $colon = strlen($lead . ($key[0] ?? ''));
            $colon += strspn($member, self::SPACE . ':', $colon);
            $value = rtrim(substr($member, $colon), self::SPACE);
            $after = substr($member, $colon + strlen($value));
            if ($i === 0) {
                $before = $lead;
            }
            if ($i === count($members) - 1) {
                [$tail, $after] = [$after, ''];
            }
            if (in_array($name, $remove, true)) {
                continue;
            }
            if (isset($set[$name])) {
                $value = self::encode($set[$name]);
                unset($missing[$name]);
            }
            $kept[] = substr($member, 0, $colon) . $value . $after;
        }
        foreach ($missing as $name => $value) {
            $kept[] = $before . self::encode($name) . ': ' . self::encode($value);
        }
        return substr($json, 0, $start + 1) . implode(',', $kept) . $tail . substr($json, $end);
    }

    /** @return array{list<string>, int} the text of each member, and where the object's `}` is */
    private static function members(string $json, int $at): array
    {
        $members = [];
        $from = $at;
        $depth = 1;
        while (preg_match(self::TOKEN, $json, $token, 0, $at) === 1) {
            $sign = $token[0];
            $depth += match ($sign) {
                '{', '[' => 1,
                '}', ']' => -1,
                default => 0,
            };
            if ($depth === 0 || ($depth === 1 && $sign === ',')) {
                $member = substr($json, $from, $at - $from);
                if ($depth === 1 || $members !== [] || trim($member, self::SPACE) !== '') {
                    $members[] = $member;
                }
                $from = $at + 1;
            }
            if ($depth === 0) {
                return [$members, $at];
            }
            $at += strlen($sign);
        }
        throw new \InvalidArgumentException('theme.json is not a JSON object.');
    }

    private static function encode(string $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
