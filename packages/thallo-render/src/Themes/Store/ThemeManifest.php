<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Store;

/** Changes what a theme.json says about a few keys, and leaves every other character of it as it is. */
final class ThemeManifest
{
    private const TOKEN = '~"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|[{}\[\],]|[^"{}\[\],]++~As';
    private const SPACE = " \t\n\r";

    /** Of an installed theme: its own, under the name it was given. */
    public static function named(string $json, string $name): string
    {
        return self::with($json, ['name' => $name]);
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
        $expected = json_decode($json, true);
        $start = strspn($json, self::SPACE);
        if (!is_array($expected) || ($json[$start] ?? '') !== '{') {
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
        $result = substr($json, 0, $start + 1) . implode(',', $kept) . $tail . substr($json, $end);
        $expected = $set + array_diff_key($expected, array_flip($remove));
        $made = (array) json_decode($result, true);
        ksort($expected, SORT_STRING);
        ksort($made, SORT_STRING);
        // Whoever reads it next has to find what was asked for, and nothing else changed.
        if ($made !== $expected) {
            throw new \InvalidArgumentException('theme.json cannot be given another name.');
        }
        return $result;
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
