<?php

declare(strict_types=1);

namespace Thallo\Render\Style;

/**
 * What a theme stylesheet may not contain once Thallo delivers it inside `@layer theme`
 * (visual builder spec §2.2, §2.3): stylesheet-level constructs the layered artifact cannot
 * place (`@import`, `@charset`, `@namespace`), and `!important` on a managed property in a
 * rule that targets a block, which would invert the layer order against managed settings.
 * Property-aware on purpose: `!important` elsewhere in a theme is not this lint's concern.
 *
 * A live theme it refuses loses its site, so it reads braces and semicolons as they come, strings
 * included, and reports nothing else. One pass, one rule at a time and no patterns: a stylesheet of
 * any size or shape is read to its end, or to more problems than are listed.
 *
 * Where it finds something, it looks again without what is only mentioned ({@see ThemeCssMentions}).
 * So a closer reading can only take a problem away, never add one.
 */
final class ThemeCssLint
{
    /** The most problems listed for one stylesheet; a last line then says there are more. */
    public const MAX_PROBLEMS = 50;

    /** The most bytes of a selector quoted in a message: longer than any real list of selectors. */
    public const MAX_SELECTOR = 4000;

    /** CSS properties the managed settings write (spec §1.3). */
    public const MANAGED_PROPERTIES = [
        'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'padding-block', 'padding-inline',
        'margin', 'margin-top', 'margin-bottom', 'margin-block',
        'max-width', 'width',
        'text-align', 'justify-content', 'margin-inline',
        'font-size', 'font-weight',
        'display',
        'box-shadow',
        'border-radius',
        'background-color', 'background', 'color', 'border-color', 'border-width', 'border-style', 'border',
    ];

    /**
     * @param (\Closure(): bool)|null $startsAfresh see {@see problems()}
     * @return list<string> messages, `file:line: …`; empty when clean
     */
    public static function lint(string $css, string $file, ?\Closure $startsAfresh = null): array
    {
        return array_map(
            static fn (array $problem): string => "{$file}:{$problem['line']}: {$problem['message']}",
            self::problems($css, $startsAfresh),
        );
    }

    /**
     * @param (\Closure(): bool)|null $startsAfresh whether every stylesheet served before this one ends
     *        what it opens ({@see ThemeCssMentions::of()}); asked only where it matters. Null = none is.
     * @return list<array{line:int,message:string}> in line order; empty when clean
     */
    public static function problems(string $css, ?\Closure $startsAfresh = null): array
    {
        // Each list is in line order and stops one past the limit, so the first problems of the
        // stylesheet are among them.
        $constructs = self::constructs($css);
        $blockRules = self::blockRules(self::blankComments($css));
        $selectors = $blockRules !== [] && ThemeCssMentions::mayNameOthers($css);
        if (($constructs !== [] || $selectors) && ($startsAfresh === null || $startsAfresh())) {
            $mentions = ThemeCssMentions::of($css);
            if ($mentions !== null && $constructs !== []) {
                $constructs = self::constructs($mentions->withoutAtRules);
            }
            if ($mentions !== null && $selectors) {
                $blockRules = array_map(
                    static fn (array $found): array => [
                        'line' => $found['line'],
                        'message' => str_replace(ThemeCssMentions::STRUCK, '.', $found['message']),
                    ],
                    self::blockRules(self::blankComments($mentions->withoutOtherSelectors())),
                );
            }
        }
        $problems = [...$constructs, ...$blockRules];
        usort($problems, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);
        if (count($problems) <= self::MAX_PROBLEMS) {
            return $problems;
        }
        $line = $problems[self::MAX_PROBLEMS]['line'];
        return [...array_slice($problems, 0, self::MAX_PROBLEMS), [
            'line' => $line,
            'message' => 'more problems from here on; fix the ones above and check again',
        ]];
    }

    /** @return list<array{line:int,message:string}> */
    private static function constructs(string $css): array
    {
        $problems = [];
        $lower = strtolower($css);
        foreach (['@import', '@charset', '@namespace'] as $construct) {
            $line = 1;
            $counted = 0;
            $pos = strpos($lower, $construct);
            for ($found = 0; $pos !== false && $found <= self::MAX_PROBLEMS; $found++) {
                $line += substr_count($lower, "\n", $counted, $pos - $counted);
                $counted = $pos;
                $problems[] = [
                    'line' => $line,
                    'message' => "{$construct} cannot be delivered inside @layer theme; "
                        . 'declare the stylesheet in theme.json instead',
                ];
                $pos = strpos($lower, $construct, $pos + strlen($construct));
            }
        }
        return $problems;
    }

    /** Comments leave only their line breaks behind. One that never ends is left as it is. */
    private static function blankComments(string $css): string
    {
        $blanked = '';
        $from = 0;
        while (($open = strpos($css, '/*', $from)) !== false) {
            $close = strpos($css, '*/', $open + 2);
            if ($close === false) {
                break;
            }
            $blanked .= substr($css, $from, $open - $from)
                . str_repeat("\n", substr_count($css, "\n", $open, $close - $open));
            $from = $close + 2;
        }
        return $from === 0 ? $css : $blanked . substr($css, $from);
    }

    /**
     * Rules: selector { declarations }, with no brace inside either. Nested at-rules (media queries)
     * leave their inner rules to be found, and only a selector naming .thallo-block is looked into.
     *
     * @return list<array{line:int,message:string}>
     */
    private static function blockRules(string $css): array
    {
        $problems = [];
        $line = 1;
        $counted = 0;
        $selector = 0;
        $block = strpos($css, '.thallo-block');
        while ($block !== false) {
            $open = $selector + strcspn($css, '{}', $selector);
            $end = $open + 1;
            if ($block < $open && ($css[$open] ?? '') === '{') {
                $end += strcspn($css, '{}', $open + 1);
                if (($css[$end] ?? '') === '}') {
                    foreach (self::managedImportants($css, $open + 1, $end) as $at => $property) {
                        $line += substr_count($css, "\n", $counted, $at - $counted);
                        $counted = $at;
                        $name ??= self::quoted(substr($css, $selector, $open - $selector));
                        $problems[] = [
                            'line' => $line,
                            'message' => "!important on managed property {$property} in a block rule "
                                . "({$name}) would defeat managed settings",
                        ];
                        if (count($problems) > self::MAX_PROBLEMS) {
                            return $problems;
                        }
                    }
                    $name = null;
                    $end++;
                } else {
                    // Another block opens here: what was read is its selector.
                    $end = $open + 1;
                }
            }
            if ($end >= strlen($css)) {
                break;
            }
            $selector = $end;
            if ($block < $selector) {
                $block = strpos($css, '.thallo-block', $selector);
            }
        }
        return $problems;
    }

    /** @return \Generator<int,string> where each such declaration starts => its property */
    private static function managedImportants(string $css, int $from, int $to): \Generator
    {
        while ($from <= $to) {
            $length = strcspn($css, ';', $from, $to - $from);
            $declaration = substr($css, $from, $length);
            if (stripos($declaration, '!important') !== false) {
                $property = strtolower(trim((string) strstr($declaration, ':', true)));
                if (in_array($property, self::MANAGED_PROPERTIES, true)) {
                    yield $from + strspn($declaration, " \t\r\n") => $property;
                }
            }
            $from += $length + 1;
        }
    }

    /** On one line: a list of selectors usually has one on each. */
    private static function quoted(string $selector): string
    {
        $space = " \t\n\v\f\r";
        $selector = trim($selector);
        $quoted = '';
        for ($at = 0; $at < strlen($selector) && strlen($quoted) <= self::MAX_SELECTOR;) {
            $length = strcspn($selector, $space, $at);
            $quoted .= ($at === 0 ? '' : ' ') . substr($selector, $at, $length);
            $at += $length;
            $at += strspn($selector, $space, $at);
        }
        return strlen($quoted) <= self::MAX_SELECTOR
            ? $quoted
            : mb_strcut($quoted, 0, self::MAX_SELECTOR, 'UTF-8') . '…';
    }
}
