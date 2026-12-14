<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

/**
 * CSS one token at a time, by the rules of CSS Syntax Module Level 3 for comments, strings, escapes,
 * addresses and names. Comments are passed over, and part what stands on either side of them.
 *
 * A bracket, `:`, `;` or `,` is its own type. A `function` holds its opening bracket, and an `url`
 * all of `url(…)` when what is in it has no quotes. `bad` is a string with a line break in it, or an
 * address with something it may not hold. `number` is anything that starts with a digit. `mark` is
 * one of the two ends of an HTML comment, `<!--` or `-->`, which hide nothing in CSS.
 */
final class CssTokens
{
    private const SPACE = " \t\n\r\f";
    private const BREAKS = "\n\r\f";
    private const DIGITS = '0123456789';
    private const LETTERS = 'etaoinsrhldcumfpgwybvkxjqzETAOINSRHLDCUMFPGWYBVKXJQZ_';

    /** 'space'|'ident'|'function'|'at'|'hash'|'number'|'string'|'url'|'bad'|'mark'|'delim', or the sign itself */
    public string $type = '';

    /** Where the token starts, and where what follows it does. */
    public int $from = 0;
    public int $to = 0;

    private readonly int $length;

    public function __construct(private readonly string $css)
    {
        $this->length = strlen($css);
        if (str_starts_with($css, "\xEF\xBB\xBF")) {
            $this->to = 3;
        }
    }

    /** Moves on to the next token; false at the end. */
    public function next(): bool
    {
        $css = $this->css;
        $at = $this->to;
        while (($css[$at] ?? '') === '/' && ($css[$at + 1] ?? '') === '*') {
            $end = strpos($css, '*/', $at + 2);
            $at = $end === false ? $this->length : $end + 2;
        }
        $this->from = $at;
        if ($at >= $this->length) {
            $this->to = $at;
            return false;
        }
        $char = $css[$at];
        if (($space = strspn($css, self::SPACE, $at)) > 0) {
            return $this->token('space', $at + $space);
        }
        if (strpos('{}()[]:;,', $char) !== false) {
            return $this->token($char, $at + 1);
        }
        if ($char === '"' || $char === "'") {
            return $this->string($char, $at + 1);
        }
        if (($digits = strspn($css, self::DIGITS, $at)) > 0) {
            return $this->token('number', $this->nameEnd($at + $digits));
        }
        if (substr($css, $at, 4) === '<!--' || substr($css, $at, 3) === '-->') {
            return $this->token('mark', $at + ($char === '<' ? 4 : 3));
        }
        if ($this->startsName($at)) {
            $end = $this->nameEnd($at);
            if (($css[$end] ?? '') !== '(') {
                return $this->token('ident', $end);
            }
            $this->token('function', $end + 1);
            $quote = $end + 1 + strspn($css, self::SPACE, $end + 1);
            if (strtolower($this->name()) !== 'url' || in_array($css[$quote] ?? '', ['"', "'"], true)) {
                return true;
            }
            return $this->address($quote);
        }
        if ($char === '@' && $this->startsName($at + 1)) {
            return $this->token('at', $this->nameEnd($at + 1));
        }
        if ($char === '#' && ($end = $this->nameEnd($at + 1)) > $at + 1) {
            return $this->token('hash', $end);
        }
        return $this->token('delim', $at + 1);
    }

    /** The name an `ident`, `function`, `at` or `hash` stands for, its escapes read. */
    public function name(): string
    {
        $from = $this->from + (in_array($this->type, ['at', 'hash'], true) ? 1 : 0);
        return $this->read(substr($this->css, $from, $this->to - $from - ($this->type === 'function' ? 1 : 0)));
    }

    /** What a `string` or an `url` holds, its escapes read. */
    public function text(): string
    {
        $text = substr($this->css, $this->from, $this->to - $this->from);
        if ($this->type === 'url') {
            return $this->read(trim(substr($text, strpos($text, '(') + 1, -1), self::SPACE));
        }
        return $this->read((string) preg_replace('/\\\\(?:\r\n|[\n\r\f])/', '', substr($text, 1, -1)));
    }

    /** A name or a text with its escapes read. */
    private function read(string $name): string
    {
        $read = '';
        $at = 0;
        while (($slash = strpos($name, '\\', $at)) !== false) {
            $read .= substr($name, $at, $slash - $at);
            $hex = strspn($name, '0123456789abcdefABCDEF', $slash + 1, 6);
            $at = $hex === 0 ? $slash + 1 : $this->escapeEnd($name, $slash);
            if ($hex > 0 || $at >= strlen($name)) {
                $code = (int) hexdec(substr($name, $slash + 1, $hex));
                $read .= $code === 0 ? "\u{FFFD}" : (mb_chr($code, 'UTF-8') ?: "\u{FFFD}");
            } else {
                // The character itself; any further bytes of it are letters.
                $read .= $name[$at++];
            }
        }
        return $read . substr($name, $at);
    }

    private function token(string $type, int $to): bool
    {
        $this->type = $type;
        $this->to = $to;
        return true;
    }

    private function string(string $quote, int $at): bool
    {
        while (true) {
            $at += strcspn($this->css, $quote . '\\' . self::BREAKS, $at);
            $char = $this->css[$at] ?? '';
            if ($char === '\\') {
                // An escaped line break is part of the string too.
                $at = match (true) {
                    $this->escapes($at) => $this->escapeEnd($this->css, $at),
                    substr($this->css, $at + 1, 2) === "\r\n" => $at + 3,
                    default => $at + 2,
                };
                continue;
            }
            return $char === $quote || $char === ''
                ? $this->token('string', min($at + 1, $this->length))
                : $this->token('bad', $at);
        }
    }

    /** An address with no quotes: all up to the bracket that closes it, comment marks and all. */
    private function address(int $at): bool
    {
        $bad = false;
        while (true) {
            $at += strcspn($this->css, ')\\"\'(' . self::SPACE, $at);
            $char = $this->css[$at] ?? '';
            if ($char === ')' || $char === '') {
                return $this->token($bad ? 'bad' : 'url', min($at + 1, $this->length));
            }
            if ($this->escapes($at)) {
                $at = $this->escapeEnd($this->css, $at);
            } elseif (($space = strspn($this->css, self::SPACE, $at)) > 0) {
                // Space may only stand before the end.
                $at += $space;
                $bad = $bad || ($this->css[$at] ?? ')') !== ')';
            } else {
                $bad = true;
                $at++;
            }
        }
    }

    private function startsName(int $at): bool
    {
        if (($this->css[$at] ?? '') === '-') {
            $at++;
            if (($this->css[$at] ?? '') === '-') {
                return true;
            }
        }
        return $this->isLetter($this->css[$at] ?? ' ') || $this->escapes($at);
    }

    private function nameEnd(int $at): int
    {
        while (true) {
            $at += strspn($this->css, self::LETTERS . '-' . self::DIGITS, $at);
            if ($this->escapes($at)) {
                $at = $this->escapeEnd($this->css, $at);
            } elseif ($this->isLetter($this->css[$at] ?? ' ')) {
                $at++;
            } else {
                return $at;
            }
        }
    }

    /** Every byte of a character outside ASCII counts as one, and so does a NUL. */
    private function isLetter(string $byte): bool
    {
        return ctype_alpha($byte) || $byte === '_' || $byte >= "\x80" || $byte === "\0";
    }

    private function escapes(int $at): bool
    {
        return ($this->css[$at] ?? '') === '\\' && strspn($this->css, self::BREAKS, $at + 1, 1) === 0;
    }

    /** Up to six hex digits and one space after them, or any one character. */
    private function escapeEnd(string $css, int $at): int
    {
        $hex = strspn($css, '0123456789abcdefABCDEF', $at + 1, 6);
        if ($hex === 0) {
            return min($at + 2, strlen($css));
        }
        $at += 1 + $hex;
        return $at + (substr($css, $at, 2) === "\r\n" ? 2 : strspn($css, self::SPACE, $at, 1));
    }
}
