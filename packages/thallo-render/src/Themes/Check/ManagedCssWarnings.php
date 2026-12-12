<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

use Thallo\Render\Style\ThemeCssLint;

/**
 * Where a stylesheet defeats managed settings and {@see ThemeCssLint} does not see it: an `!important`
 * on a managed property in a rule that targets a block, read as a browser reads it. The lint decides
 * whether a live theme keeps its site, so it stays as it is; this only tells the owner.
 *
 * What the lint reports is not repeated, and neither is anything from the line where it stops listing.
 */
final class ManagedCssWarnings
{
    /** The most listed for one stylesheet; a last line then says there are more. */
    public const MAX_WARNINGS = 50;

    /** At-rules that hold rules like any other; a declaration straight in one is its rule's. */
    private const GROUPS = ['media', 'supports', 'layer', 'container', 'scope', 'starting-style'];

    /** What an open block is: a rule that names a Thallo block, one inside such a rule, neither, or dropped. */
    private const NAMES = '2';
    private const INSIDE = '1';
    private const NEITHER = '0';
    private const DROPPED = '-';

    /** @return list<array{line:int,message:string}> in line order */
    public static function in(string $css): array
    {
        // Most stylesheets have none, and an escape can hide a name but not the mark.
        if (!str_contains($css, '!')) {
            return [];
        }
        [$reported, $until] = self::reported($css);
        $warnings = [];
        foreach (self::missed(self::importants($css, $until), $reported) as $found) {
            if (count($warnings) === self::MAX_WARNINGS) {
                $warnings[] = ['line' => $found['line'], 'message' => 'more like these from here on'];
                break;
            }
            $rule = $found['rule'] . ($found['in'] === '' ? '' : ", inside {$found['in']}");
            $warnings[] = [
                'line' => $found['line'],
                'message' => "!important on managed property {$found['property']} in a block rule "
                    . "({$rule}) would defeat managed settings",
            ];
        }
        return $warnings;
    }

    /**
     * What the lint says of `!important`, and the line it stops at.
     *
     * @return array{array<string, list<string>>, int} `line:property` => the rules it names
     */
    private static function reported(string $css): array
    {
        $reported = [];
        foreach (ThemeCssLint::problems($css) as $i => ['line' => $line, 'message' => $message]) {
            if ($i === ThemeCssLint::MAX_PROBLEMS) {
                return [$reported, $line];
            }
            $found = '/\A!important on managed property (\S+) in a block rule \((.*)\) would defeat/s';
            if (preg_match($found, $message, $m) === 1) {
                $reported["{$line}:{$m[1]}"][] = $m[2];
            }
        }
        return [$reported, PHP_INT_MAX];
    }

    /**
     * Those the lint does not report, by line, property and selector. It may start a selector at a
     * brace a browser reads past, or before a semicolon, so when none is the same, one that ends
     * alike is, and then any: better one too few than the same one twice.
     *
     * @param list<array{line:int,property:string,rule:string,in:string}> $found
     * @param array<string, list<string>> $reported
     * @return list<array{line:int,property:string,rule:string,in:string}>
     */
    private static function missed(array $found, array $reported): array
    {
        $same = [
            static fn (string $a, string $b): bool => $a === $b,
            static fn (string $a, string $b): bool => $a !== '' && $b !== ''
                && (str_ends_with($a, $b) || str_ends_with($b, $a) || (self::isCut($a) && self::isCut($b))),
            static fn (): bool => true,
        ];
        foreach ($same as $matches) {
            foreach ($found as $i => ['line' => $line, 'property' => $property, 'rule' => $rule]) {
                foreach ($reported["{$line}:{$property}"] ?? [] as $j => $selector) {
                    if ($matches($selector, $rule)) {
                        unset($found[$i], $reported["{$line}:{$property}"][$j]);
                        break;
                    }
                }
            }
        }
        return array_values($found);
    }

    /**
     * Every managed `!important` in a block rule before a line, up to one more than can be listed
     * once the lint's own are taken out.
     *
     * @return list<array{line:int,property:string,rule:string,in:string}> `in` is the rule that names
     *         the block, when the declaration's own does not
     */
    private static function importants(string $css, int $until): array
    {
        $found = [];
        // For each open block, what it is, and where the selector of its rule is in the stylesheet
        // when that has to do with a block. One byte and one number each: they can go deep.
        $blocks = self::NEITHER;
        $selectors = [];
        $depth = 0;
        foreach (CssReader::read($css) as $part) {
            if ($part['line'] >= $until || count($found) > self::MAX_WARNINGS + ThemeCssLint::MAX_PROBLEMS) {
                break;
            }
            $block = $blocks[$depth];
            if ($part['kind'] === 'end') {
                if ($block === self::NAMES || $block === self::INSIDE) {
                    array_pop($selectors);
                }
                $depth--;
            } elseif ($part['opens']) {
                $selector = $part['from'] << 31 | $part['length'];
                if ($block === self::DROPPED || !$part['valid']) {
                    $block = self::DROPPED;
                } elseif ($part['kind'] === 'at-rule') {
                    $block = in_array($part['name'], self::GROUPS, true) ? $block : self::DROPPED;
                    $selector = end($selectors);
                } else {
                    $block = self::blockOf(
                        substr($css, $part['from'], $part['length']),
                        $block === self::NAMES || $block === self::INSIDE,
                    );
                }
                $blocks[++$depth] = $block;
                if ($block === self::NAMES || $block === self::INSIDE) {
                    $selectors[] = $selector;
                }
            } elseif (
                $part['kind'] === 'declaration' && $part['important']
                && ($block === self::NAMES || $block === self::INSIDE)
                && in_array($part['name'], ThemeCssLint::MANAGED_PROPERTIES, true)
            ) {
                // The nearest that names the block; the selectors are those of the innermost blocks.
                for ($up = 0; $blocks[$depth - $up] === self::INSIDE; $up++);
                $selector = static fn (int $at): string => self::oneLine(
                    substr($css, $at >> 31, $at & 0x7FFFFFFF),
                );
                $found[] = [
                    'line' => $part['line'],
                    'property' => $part['name'],
                    'rule' => $selector($selectors[count($selectors) - 1]),
                    'in' => $up === 0 ? '' : $selector($selectors[count($selectors) - 1 - $up]),
                ];
            }
        }
        return $found;
    }

    /**
     * What a rule is, from its selector. A class in `:not()`, `:has()` or an attribute is not the one
     * the rule targets, and a selector a browser cannot read drops the rule.
     *
     * @param bool $inside whether the rule is in one that has to do with a block
     */
    private static function blockOf(string $selector, bool $inside): string
    {
        $names = false;
        $parent = false;
        $mentionsParent = false;
        $empty = true;
        $level = 0;
        $passedOver = PHP_INT_MAX;
        $before = ['sign' => '', 'to' => -1];
        $token = new CssTokens($selector);
        while ($token->next()) {
            $type = $token->type;
            $sign = $type === 'delim' ? $selector[$token->from] : $type;
            $joined = $before['to'] === $token->from;
            if ($level === 0) {
                $readable = match ($type) {
                    'space', 'ident', 'hash', ':', '[' => true,
                    'function' => $joined && $before['sign'] === ':',
                    ',' => !$empty,
                    'delim' => str_contains('.*>+~|&', $sign),
                    default => false,
                };
                if (!$readable || ($before['sign'] === '.' && !($type === 'ident' && $joined))) {
                    return self::DROPPED;
                }
                $empty = $type === ',' || ($empty && $type === 'space');
            }
            if ($type === 'ident' && $joined && $before['sign'] === '.' && $level < $passedOver) {
                $name = $token->name();
                $names = $names || $name === 'thallo-block' || str_starts_with($name, 'thallo-block-');
            } elseif ($sign === '&') {
                $mentionsParent = true;
                $parent = $parent || $level < $passedOver;
            } elseif (in_array($type, ['function', '(', '['], true)) {
                $level++;
                $out = $type === '['
                    || ($type === 'function' && in_array(strtolower($token->name()), ['not', 'has'], true));
                $passedOver = $out ? min($passedOver, $level) : $passedOver;
            } elseif ($type === ')' || $type === ']') {
                $passedOver = $passedOver === $level ? PHP_INT_MAX : $passedOver;
                $level--;
            }
            $before = ['sign' => $sign, 'to' => $token->to];
        }
        return match (true) {
            $empty || $before['sign'] === '.' => self::DROPPED,
            $names => self::NAMES,
            $inside && ($parent || !$mentionsParent) => self::INSIDE,
            default => self::NEITHER,
        };
    }

    /** A selector as the lint writes it: no comments, on one line, and no longer than it allows. */
    private static function oneLine(string $selector): string
    {
        $selector = (string) preg_replace_callback(
            '~/\*[^*]*\*+(?:[^/*][^*]*\*+)*/~',
            static fn (array $comment): string => str_contains($comment[0], "\n") ? "\n" : '',
            substr($selector, 0, 16 * ThemeCssLint::MAX_SELECTOR),
        );
        $selector = trim((string) preg_replace('/\s+/', ' ', $selector));
        return strlen($selector) <= ThemeCssLint::MAX_SELECTOR
            ? $selector
            : mb_strcut($selector, 0, ThemeCssLint::MAX_SELECTOR, 'UTF-8') . '…';
    }

    private static function isCut(string $selector): bool
    {
        return str_ends_with($selector, '…');
    }
}
