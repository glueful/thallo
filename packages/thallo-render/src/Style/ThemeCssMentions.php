<?php

declare(strict_types=1);

namespace Thallo\Render\Style;

use Thallo\Render\Themes\Check\CssReader;
use Thallo\Render\Themes\Check\CssTokens;

/**
 * What in a stylesheet only mentions something {@see ThemeCssLint} refuses: an at-rule named in a
 * comment or a quoted string, and a rule whose selector has `.thallo-block` in it and selects no
 * block. Each is struck out of a copy, and the lint reads the copy.
 *
 * Only what is accounted for is struck out. A stylesheet that cannot be read in one way only has no
 * copy at all: one with a comment, string, address, bracket or block left open, a closing one too many,
 * an HTML comment mark, a NUL, or text after its last rule or statement that the next would join.
 */
final class ThemeCssMentions
{
    /** At-rules whose rules are read as if they stood outside it. In `@scope`, `:scope` may be a block. */
    private const GROUPS = ['media', 'supports', 'layer', 'container', 'starting-style'];

    private const CLOSES = ['(' => ')', 'function' => ')', '[' => ']', '{' => '}'];

    /** Every block has this class, and each of its parts one that goes on from it. */
    private const BLOCK = 'thallo-block';

    /** What stands for the dot of a class struck out. None of these stylesheets has one of its own. */
    public const STRUCK = "\0";

    private function __construct(
        private readonly string $css,
        /** It as the site serves it, which is one byte further on. */
        private readonly string $text,
        /** The stylesheet without the at-rules it only mentions, each byte where it was. */
        public readonly string $withoutAtRules,
        private readonly bool $opensCommentInText,
    ) {
    }

    /**
     * Null when the stylesheet cannot be accounted for from end to end, or runs on into the next.
     * It is read as the site serves it, between two line breaks: a BOM is a letter there.
     */
    public static function of(string $css): ?self
    {
        $text = "\n" . rtrim($css) . "\n";
        if (str_contains($text, "\0") || !mb_check_encoding($text, 'UTF-8')) {
            return null;
        }
        $end = strlen($text);
        $copy = $css;
        $sign = 0;
        $opensComment = false;
        // Written in place, because a file of nothing but brackets is as deep as it is long.
        $closers = '';
        $level = 0;
        $closed = true;
        // Whether what is being read at the top level is an at-rule: only that ends with a semicolon.
        $isAtRule = false;
        $to = 0;
        $token = new CssTokens($text);
        while ($token->next()) {
            $type = $token->type;
            // Only comments stand between two tokens.
            self::strike($text, $copy, $sign, $to, $token->from);
            $to = $token->to;
            if ($type === 'space') {
                continue;
            }
            if ($closed && $level === 0) {
                $isAtRule = $type === 'at';
            }
            $closed = ($type === '}' && $level === 1) || ($type === ';' && $level === 0 && $isAtRule);
            if ($type === 'bad' || $type === 'mark') {
                return null;
            }
            if (isset(self::CLOSES[$type])) {
                $closers[$level++] = self::CLOSES[$type];
            } elseif ($type === ')' || $type === ']' || $type === '}') {
                if ($level === 0 || $closers[--$level] !== $type) {
                    return null;
                }
            } elseif ($type === 'string' || $type === 'url') {
                if ($type === 'string') {
                    self::strike($text, $copy, $sign, $token->from, $to);
                }
                $opensComment = $opensComment || str_contains(substr($text, $token->from, $to - $token->from), '/*');
            }
        }
        // The last line break is the last token, unless something left open took it in.
        $whole = $token->type === 'space' && $to === $end;
        return $whole && $closed && $level === 0 ? new self($css, $text, $copy, $opensComment) : null;
    }

    /** Whether any selector could be one that selects no block. Cheap, and for most stylesheets a no. */
    public static function mayNameOthers(string $css): bool
    {
        return preg_match('/:not\(|\.' . self::BLOCK . '[a-z0-9]/i', $css) === 1;
    }

    /**
     * A question to ask as a list of stylesheets grows: does none of them, so far, run on into the
     * next? Each is read once, and only when asked.
     *
     * @param list<string> $stylesheets
     * @param (\Closure(string): string)|null $read gives the CSS where the list holds something else
     * @return \Closure(): bool
     */
    public static function noneRunsOn(array &$stylesheets, ?\Closure $read = null): \Closure
    {
        $asked = 0;
        $none = true;
        return static function () use (&$stylesheets, $read, &$asked, &$none): bool {
            for (; $none && $asked < count($stylesheets); $asked++) {
                $css = $stylesheets[$asked];
                $none = self::of($read === null ? $css : $read($css)) !== null;
            }
            return $none;
        };
    }

    /**
     * The stylesheet without `.thallo-block` in the selectors that select no block. As it is when a
     * string or an address has a comment mark in it: the lint takes that for a comment.
     */
    public function withoutOtherSelectors(): string
    {
        $css = $this->css;
        if ($this->opensCommentInText) {
            return $css;
        }
        // For each open block, whether a rule in it is read as if it stood outside.
        $open = '1';
        $depth = 0;
        foreach (CssReader::read($this->text) as $part) {
            if ($part['kind'] === 'end') {
                $depth--;
            } elseif ($part['opens']) {
                $known = $open[$depth] === '1' && $part['valid'];
                $isRule = $part['kind'] === 'rule';
                $open[++$depth] = $known && !$isRule && in_array($part['name'], self::GROUPS, true) ? '1' : '0';
                $selector = $known && $isRule ? substr($this->text, $part['from'], $part['length']) : '';
                $at = strpos($selector, '.' . self::BLOCK);
                if ($at === false || !self::selectsNoBlock($selector)) {
                    continue;
                }
                for (; $at !== false; $at = strpos($selector, '.' . self::BLOCK, $at + 1)) {
                    $css[$part['from'] + $at - 1] = self::STRUCK;
                }
            }
        }
        return $css;
    }

    /**
     * Strikes out each at sign between two places in `$text`.
     *
     * @param int $sign where the next one is, or the last one found
     */
    private static function strike(string $text, string &$copy, int &$sign, int $from, int $to): void
    {
        while ($from < $to) {
            if ($sign < $from) {
                $found = strpos($text, '@', $from);
                $sign = $found === false ? PHP_INT_MAX : $found;
            }
            if ($sign >= $to) {
                return;
            }
            $copy[$sign - 1] = ' ';
            $from = $sign + 1;
        }
    }

    /**
     * Whether every part of a list ends in an element with a class of the theme's own, and none names
     * a block but to leave all of them out: `.card:not(.thallo-block)`. `.thallo-blockade` is the
     * theme's own. Anything that could reach a block another way is a no: an attribute, any other
     * `:name()`, `&`, an escape, a class Thallo gives a block, or one kind of block left out.
     */
    private static function selectsNoBlock(string $selector): bool
    {
        if (str_contains($selector, '/*') || str_contains($selector, '\\')) {
            return false;
        }
        $own = false;
        $before = '';
        $not = null;
        $token = new CssTokens($selector);
        while ($token->next()) {
            $type = $token->type;
            $sign = $type === 'delim' ? $selector[$token->from] : $type;
            if ($type === ')' && $not !== null) {
                if (!self::leavesOut(substr($selector, $not, $token->from - $not))) {
                    return false;
                }
                $not = null;
            } elseif ($type === 'function') {
                if ($not !== null || $before !== ':' || strtolower($token->name()) !== 'not') {
                    return false;
                }
                $not = $token->to;
            } elseif (!in_array($sign, ['space', 'ident', 'hash', ':', ',', '.', '*', '>', '+', '~'], true)) {
                return false;
            } elseif ($not !== null) {
                continue;
            } elseif ($sign === ',') {
                if (!$own) {
                    return false;
                }
                $own = false;
            } elseif ($before === '.') {
                if ($type !== 'ident' || !self::isOwn($token->name())) {
                    return false;
                }
                $own = true;
            } elseif ($sign !== 'space' && in_array($before, ['space', '>', '+', '~'], true)) {
                // Another element, further in or further on.
                $own = false;
            }
            $before = $sign;
        }
        return $own && $not === null && $before !== '.';
    }

    /** What is in `:not()`: where it names a block, it is `.thallo-block` and nothing with it. */
    private static function leavesOut(string $list): bool
    {
        foreach (explode(',', $list) as $selector) {
            $selector = trim($selector, " \t\n\r\f");
            if ($selector === '.' . self::BLOCK) {
                continue;
            }
            preg_match_all('/\.([^\s.:#>+~*]*)/', $selector, $classes);
            foreach ($classes[1] as $class) {
                if (!self::isOwn($class)) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Whether a class is one that Thallo gives nothing in a block. In capitals it is the same to a page
     * with no doctype.
     */
    private static function isOwn(string $class): bool
    {
        return preg_match('/\A(?!thallo|t-)[^\s]|\A' . self::BLOCK . '[a-z0-9]/i', $class) === 1;
    }
}
