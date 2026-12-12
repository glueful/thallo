<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

/**
 * What in a theme runs in a visitor's browser: script files, and in its templates and SVGs the
 * `<script>` tags, the inline event handlers, the `javascript:` links and any of these in a frame's
 * `srcdoc`. It reads them as text, so it is a help to whoever decides to trust a theme, not a
 * guarantee.
 */
final class ThemeScripts
{
    /** The most rows listed for one file; a last row then says there are more. */
    public const MAX_ROWS = 50;

    private const UNREADABLE = 'could not be read to its end; treat it as holding scripts';
    private const MAX_NAME = 100;

    /** What PCRE calls white space. */
    private const SPACE = " \t\n\v\f\r";

    /** Where a template prints the runtime's own address, and where it prints anything else. */
    private const RUNTIME = "\x01";
    private const PRINTED = "\x02";

    /** Attributes a browser may follow as an address. The last three animate one in an SVG. */
    private const ADDRESSES = ['href', 'src', 'action', 'formaction', 'data', 'to', 'from', 'values'];

    /**
     * @param list<string> $files the theme's files, relative to its folder
     * @return list<array{file:string,line:int,what:string}> by file, then line
     */
    public static function in(string $dir, array $files): array
    {
        $scripts = [];
        foreach ($files as $file) {
            $type = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if ($type === 'js' || $type === 'mjs') {
                $scripts[] = ['file' => $file, 'line' => 1, 'what' => 'script file'];
            } elseif ($type === 'twig' || $type === 'svg') {
                foreach (self::rows($dir . '/' . $file, $type) as [$line, $what]) {
                    $scripts[] = ['file' => $file, 'line' => $line, 'what' => $what];
                }
            }
        }
        return $scripts;
    }

    /** @return list<array{int, string}> line and what is there */
    private static function rows(string $path, string $type): array
    {
        $source = is_file($path) && is_readable($path) ? file_get_contents($path) : false;
        if ($source === false) {
            return [[1, self::UNREADABLE]];
        }
        // The two markers are this class's own: nothing in a file may pass for one.
        $source = str_replace([self::RUNTIME, self::PRINTED], '', $source);
        try {
            $found = $type === 'twig' ? self::template($source) : self::markup($source);
        } catch (\UnexpectedValueException) {
            return [[1, self::UNREADABLE]];
        }
        $rows = [];
        foreach ($found as $line => $there) {
            foreach (array_keys($there) as $what) {
                if (count($rows) === self::MAX_ROWS) {
                    return [...$rows, [$line, 'more from here on, not listed']];
                }
                $rows[] = [$line, $what];
            }
        }
        return $rows;
    }

    /** @return array<int, array<string, true>> line => what is there */
    private static function template(string $source): array
    {
        $links = [];
        // Twig's own code goes, line breaks stay: what is left is what reaches the page.
        $markup = '';
        $copied = 0;
        $line = 1;
        $counted = 0;
        $at = 0;
        while (($start = strpos($source, '{', $at)) !== false) {
            $opened = $source[$start + 1] ?? '';
            if ($opened !== '#' && $opened !== '{' && $opened !== '%') {
                $at = $start + 1;
                continue;
            }
            if ($opened === '#') {
                $close = strpos($source, '#}', $start + 2);
                $at = $close === false ? strlen($source) : $close + 2;
                $kept = '';
            } elseif (
                $opened === '%'
                && self::match('~\G\{%[-\~]?\s*+verbatim\s*+[-\~]?%\}~', $source, $tag, $start)
            ) {
                $text = $start + strlen($tag[0][0]);
                $closes = self::match('~\{%[-\~]?\s*+endverbatim\s*+[-\~]?%\}~', $source, $end, $text);
                $until = $closes ? $end[0][1] : strlen($source);
                $at = $closes ? $until + strlen($end[0][0]) : $until;
                $markup .= substr($source, $copied, $start - $copied)
                    . self::breaks($source, $start, $text)
                    . substr($source, $text, $until - $text)
                    . self::breaks($source, $until, $at);
                $copied = $at;
                continue;
            } else {
                $at = self::codeEnd($source, $start);
                if ($at === null) {
                    break;
                }
                $code = substr($source, $start, $at - $start);
                if (
                    count($links) <= self::MAX_ROWS
                    && self::match('~["\']\s*+javascript:~i', $code, $link)
                ) {
                    $line += substr_count($source, "\n", $counted, $start + $link[0][1] - $counted);
                    $counted = $start + $link[0][1];
                    $links[$line] = true;
                }
                $runtime = '~\A\{\{[-\~]?\s*+runtime_script\(\s*+\)\s*+[-\~]?\}\}\z~';
                $kept = match (true) {
                    $opened === '%' => '',
                    self::match($runtime, $code) => self::RUNTIME,
                    default => self::PRINTED,
                };
            }
            $markup .= substr($source, $copied, $start - $copied) . $kept . self::breaks($source, $start, $at);
            $copied = $at;
        }
        $found = self::markup($markup . substr($source, $copied));
        foreach (array_keys($links) as $line) {
            $found[$line]['javascript: link'] = true;
        }
        return self::sorted($found);
    }

    /**
     * Where the `{{ }}` or `{% %}` that starts here ends, past the strings, braces and comments in
     * it. Null when it never closes: the rest of the file is then read as markup, and once.
     */
    private static function codeEnd(string $source, int $start): ?int
    {
        $prints = $source[$start + 1] === '{';
        $length = strlen($source);
        $depth = 0;
        $at = $start + 2;
        while (($at += strcspn($source, '"\'{}#%', $at)) < $length) {
            $char = $source[$at];
            if ($char === '"' || $char === "'") {
                $at++;
                while (($at += strcspn($source, $char . '\\', $at)) < $length && $source[$at] === '\\') {
                    $at += 2;
                    if ($at > $length) {
                        return null;
                    }
                }
                if ($at >= $length) {
                    return null;
                }
                $at++;
            } elseif ($char === '#') {
                $at += strcspn($source, "\n", $at);
            } elseif ($char === '{') {
                $depth++;
                $at++;
            } elseif ($char === '}') {
                if ($depth === 0) {
                    return $prints && ($source[$at + 1] ?? '') === '}' ? $at + 2 : null;
                }
                $depth--;
                $at++;
            } elseif (($source[$at + 1] ?? '') === '}') {
                return !$prints && $depth === 0 ? $at + 2 : null;
            } else {
                $at++;
            }
        }
        return null;
    }

    /**
     * @param bool $framed whether this is itself a srcdoc: a frame in a frame is listed unread
     * @return array<int, array<string, true>> line => what is there
     */
    private static function markup(string $source, bool $framed = false): array
    {
        $found = [];
        $rows = 0;
        $at = 0;
        $line = 1;
        $counted = 0;
        $unclosed = [];
        $length = strlen($source);
        $lower = strtolower($source);
        $report = static function (
            int $offset,
            string $what,
        ) use (
            $source,
            &$found,
            &$rows,
            &$line,
            &$counted,
        ): void {
            $line += substr_count($source, "\n", $counted, $offset - $counted);
            $counted = $offset;
            $rows += isset($found[$line][$what]) ? 0 : 1;
            $found[$line][$what] = true;
        };
        // The tag's end, or one attribute with its value.
        $attribute = '~\G[\s/\x01\x02]*+(?:>|([^\s/>][^\s/>=]*+)(?:\s*+=\s*+("[^"]*+"?|\'[^\']*+\'?|[^\s>]*+))?)~';
        while ($rows <= self::MAX_ROWS && ($start = strpos($source, '<', $at)) !== false) {
            $at = $start + 1;
            if (substr_compare($source, '<!--', $start, 4) === 0) {
                // `<!-->` and `<!--->` are whole comments.
                if (($source[$start + 4] ?? '') !== '>' && substr($source, $start + 4, 2) !== '->') {
                    $at = self::commentEnd($source, $start + 4);
                }
                continue;
            }
            // Letters by name: what ctype calls one depends on the server's language.
            if (strspn($lower, 'abcdefghijklmnopqrstuvwxyz' . self::RUNTIME . self::PRINTED, $at, 1) === 0) {
                continue;
            }
            $at += strcspn($source, self::SPACE . '/>', $at);
            $name = self::localName(substr($source, $start + 1, $at - $start - 1));
            // Exempt only when nothing but the runtime can be what it loads: every src, and no
            // href, which is what a script in an SVG runs.
            $sources = [];
            $inTag = [];
            while ($at < $length && self::match($attribute, $source, $m, $at)) {
                $at = $m[0][1] + strlen($m[0][0]);
                if (!isset($m[1])) {
                    break;
                }
                $value = trim($m[2][0] ?? '', "\"' \t\r\n");
                $key = strtolower($m[1][0]);
                if ($name === 'script' && in_array(self::localName($key), ['src', 'href'], true)) {
                    $sources[$key . $value] = true;
                }
                if (!isset($m[2])) {
                    continue;
                }
                if ($key === 'srcdoc') {
                    $frame = html_entity_decode($value, ENT_QUOTES | ENT_HTML5);
                    if ($framed || self::markup($frame, true) !== []) {
                        $inTag[] = [$m[1][1], 'srcdoc with a script'];
                    }
                } elseif (self::match('~\Aon(?:[a-z]{3,}+|[a-z]*+\x02.*)\z~s', $key)) {
                    $inTag[] = [$m[1][1], self::shown($key) . ' handler'];
                } elseif (in_array(self::localName($key), self::ADDRESSES, true) && self::runs($value)) {
                    $inTag[] = [$m[1][1], 'javascript: link'];
                }
            }
            if ($name === 'script' && array_keys($sources) !== ['src' . self::RUNTIME]) {
                $report($start, '<script> tag');
            }
            foreach ($inTag as [$offset, $what]) {
                $report($offset, $what);
            }
            // Their contents are not markup.
            if (($name === 'script' || $name === 'style') && !isset($unclosed[$name])) {
                $end = strpos($lower, '</' . $name, $at);
                if ($end === false) {
                    $unclosed[$name] = true;
                } else {
                    $at = $end;
                }
            }
        }
        return self::sorted($found);
    }

    /** Past the `-->` or `--!>` that ends a comment, or the end of the file. */
    private static function commentEnd(string $source, int $at): int
    {
        while (($dashes = strpos($source, '--', $at)) !== false) {
            $next = $source[$dashes + 2] ?? '';
            if ($next === '>') {
                return $dashes + 3;
            }
            if ($next === '!' && ($source[$dashes + 3] ?? '') === '>') {
                return $dashes + 4;
            }
            $at = $dashes + 1;
        }
        return strlen($source);
    }

    private static function breaks(string $source, int $from, int $to): string
    {
        return str_repeat("\n", substr_count($source, "\n", $from, $to - $from));
    }

    /**
     * A pattern that gives up is never taken for one that finds nothing.
     *
     * @param array<int, array{string, int}>|null $m
     * @throws \UnexpectedValueException
     */
    private static function match(string $pattern, string $text, ?array &$m = null, int $at = 0): bool
    {
        $matched = @preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE, $at);
        return $matched === false ? throw new \UnexpectedValueException(preg_last_error_msg()) : $matched === 1;
    }

    /** An attribute's name for a row, with what a template prints in it left out. */
    private static function shown(string $key): string
    {
        $cut = strlen($key) > self::MAX_NAME;
        return str_replace(self::PRINTED, '…', $cut ? mb_strcut($key, 0, self::MAX_NAME, 'UTF-8') : $key)
            . ($cut ? '…' : '');
    }

    /** A name without its namespace, and without what a template prints after it. */
    private static function localName(string $name): string
    {
        $name = strtolower(substr($name, 0, strcspn($name, self::RUNTIME . self::PRINTED)));
        return substr($name, (int) strrpos(':' . $name, ':'));
    }

    /** Whether an address is code. A browser reads its entities and skips white space in it. */
    private static function runs(string $address): bool
    {
        $address = html_entity_decode($address, ENT_QUOTES | ENT_HTML5);
        return stripos(str_replace(array_map(chr(...), range(0, 32)), '', $address), 'javascript:') === 0;
    }

    /**
     * @param array<int, array<string, true>> $found
     * @return array<int, array<string, true>>
     */
    private static function sorted(array $found): array
    {
        ksort($found);
        foreach ($found as &$what) {
            ksort($what);
        }
        return $found;
    }
}
