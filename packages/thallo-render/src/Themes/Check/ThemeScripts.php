<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

/**
 * What in a theme runs in a visitor's browser: script files, and in its templates and SVGs the
 * `<script>` tags, the inline event handlers, the `javascript:` links and refreshes, the `data:`
 * documents in a frame, and any of these in a frame's `srcdoc`. It reads them as text, so it is a
 * help to whoever decides to trust a theme, not a guarantee: what it cannot tell, it lists as such.
 */
final class ThemeScripts
{
    /** The most rows listed for one file; a last row then says there are more. */
    public const MAX_ROWS = 50;

    private const UNREADABLE = 'could not be read to its end; treat it as holding scripts';
    private const MAX_NAME = 100;

    private const LINK = 'javascript: link';
    private const UNSURE_LINK = 'may be a javascript: link; could not be read for certain';
    private const DOCUMENT = 'data: document';

    /** What shows the document at its `src`, or its `data`. */
    private const FRAMES = ['iframe', 'frame', 'fencedframe', 'object', 'embed'];

    /** `data:` types that run nothing in a frame. None at all is plain text. */
    private const INERT = '~\A(?:|text/plain|(?:audio|video|font)/.*|image/(?!svg).*)\z~s';

    /** What an SVG may say it is written in, for its markup to read as ASCII does. */
    private const LIKE_ASCII = '~\A(?:utf-?(?:8|16(?:le|be)?)|(?:us-)?ascii|iso-8859-\d+|windows-\d+|koi8-.)\z~i';

    /** What PCRE calls white space. */
    private const SPACE = " \t\n\v\f\r";

    /** Where a template prints the runtime's own address, and where it prints anything else. */
    private const RUNTIME = "\x01";
    private const PRINTED = "\x02";

    /** Attributes a browser may follow as an address. The last three animate one in an SVG. */
    private const ADDRESSES = ['href', 'src', 'action', 'formaction', 'data', 'to', 'from', 'values'];

    /**
     * @param list<string> $files the theme's files, relative to its folder
     * @param list<string> $closed folders in it that cannot be opened
     * @param ?CheckTime $time null = no limit; with one, a very large file is listed and not read
     * @return list<array{file:string,line:int,what:string}> by file, then line
     * @throws CheckTookTooLong
     */
    public static function in(string $dir, array $files, array $closed = [], ?CheckTime $time = null): array
    {
        $scripts = array_map(
            static fn (string $folder): array => ['file' => $folder, 'line' => 1, 'what' => self::UNREADABLE],
            $closed,
        );
        foreach ($files as $file) {
            $type = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if ($type === 'js' || $type === 'mjs') {
                $scripts[] = ['file' => $file, 'line' => 1, 'what' => 'script file'];
            } elseif ($type === 'twig' || $type === 'svg') {
                $time?->look();
                if ($time !== null && (int) @filesize($dir . '/' . $file) > CheckTime::LARGEST_FILE) {
                    $scripts[] = ['file' => $file, 'line' => 1, 'what' => self::UNREADABLE];
                    continue;
                }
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
        $rows = [];
        try {
            $source = $type === 'svg' ? self::inUtf8($source) : $source;
            // The two markers are this class's own: nothing in a file may pass for one.
            $source = str_replace([self::RUNTIME, self::PRINTED], '', $source);
            $declared = '~\A\s*+<\?xml[^>]*?\sencoding\s*+=\s*+["\']([^"\'>]*+)~i';
            if (
                $type === 'svg' && self::match($declared, substr($source, 0, 1000), $encoding)
                && !self::match(self::LIKE_ASCII, $encoding[1][0])
            ) {
                $rows[] = [1, self::UNREADABLE];
            }
            $found = $type === 'twig' ? self::template($source) : self::markup($source, svg: true);
        } catch (\UnexpectedValueException) {
            return [[1, self::UNREADABLE]];
        }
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

    /** A browser reads an SVG in UTF-16 too, by its mark or by the zero beside its first `<`. */
    private static function inUtf8(string $source): string
    {
        $encoding = match (true) {
            str_starts_with($source, "\xFF\xFE"), self::match('~\A<\0[^\0]\0~', $source) => 'UTF-16LE',
            str_starts_with($source, "\xFE\xFF"), self::match('~\A\0<\0[^\0]~', $source) => 'UTF-16BE',
            default => null,
        };
        return $encoding === null ? $source : (string) mb_convert_encoding($source, 'UTF-8', $encoding);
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
                foreach (count($links) <= self::MAX_ROWS ? self::strings($code) : [] as $offset => $what) {
                    $line += substr_count($source, "\n", $counted, $start + $offset - $counted);
                    $counted = $start + $offset;
                    $links[$line][$what] = true;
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
        foreach ($links as $line => $there) {
            $found[$line] = ($found[$line] ?? []) + $there;
        }
        return self::sorted($found);
    }

    /**
     * What the strings in one `{{ }}` or `{% %}` make: each on its own, and all of them in a row,
     * because a template can join an address from parts.
     *
     * @return array<int, string> where the first of each kind starts => what it is, in order
     */
    private static function strings(string $code): array
    {
        if (strpbrk($code, '"\'') === false) {
            return [];
        }
        if (self::match('~["\']\s*+javascript:~i', $code, $link)) {
            return [$link[0][1] => self::LINK];
        }
        // Nothing to join on: no colon, no first letters of the word, no escape that hides them.
        if (strpbrk($code, ':\\') === false && stripos($code, 'jav') === false) {
            return [];
        }
        $unsure = $document = $last = null;
        // The strings joined, with a marker between two that only might be, and where each starts.
        $joined = '';
        $starts = [];
        // What stands before the next one, without the comments.
        $before = '';
        $at = $end = 0;
        $length = strlen($code);
        while (($next = $at + strcspn($code, '"\'#', $at)) < $length) {
            $before .= substr($code, $at, $next - $at);
            $at = $next;
            if ($code[$at] === '#') {
                $at += strcspn($code, "\n", $at);
                continue;
            }
            $quote = $at++;
            while (($at += strcspn($code, $code[$quote] . '\\', $at)) < $length && $code[$at] === '\\') {
                $at += 2;
            }
            $text = substr($code, $quote + 1, $at - $quote - 1);
            if ($code[$quote] === '"') {
                // What it prints in place, up to the first brace: the rest reads as text.
                $text = (string) preg_replace('~#\{[^}]*+\}?~', "\x1A", $text);
            }
            // `\x02` in a string is not this class's marker.
            $text = str_replace(
                ["\x1A", self::RUNTIME],
                [self::PRINTED, ''],
                str_replace(self::PRINTED, '', stripcslashes($text)),
            );
            $text = strtolower(self::address($text));
            $joins = trim(substr($code, $end, $quote - $end), " \t\r\n()") === '~';
            $end = $at = min($at + 1, $length);
            $followed = ($code[$end + strspn($code, " \t\r\n)", $end)] ?? '') === '~';

            $joined .= $joins || $joined === '' ? '' : self::PRINTED;
            $starts[strlen($joined)] = $quote;
            $joined .= $text;
            // `JavaScript` and `Script:` are words people write, so a part needs what is joined to it
            // to make the rest, and the whole word is no part.
            $isPart = rtrim($text, self::PRINTED) !== 'javascript' && (
                self::mayRun($text) || ($followed && self::mayRun($text . self::PRINTED))
                || (str_ends_with(rtrim($before, " \t\r\n("), '~') && self::mayRun(self::PRINTED . $text))
            );
            $before = '';
            $unsure ??= $isPart ? $quote : null;
            $document ??= self::match('~\Adata:(?:text/html|(?:text|application)/(?:xhtml\+)?xml)~', $text)
                ? $quote
                : null;
        }
        $found = [];
        for ($at = 0; ($at = strpos($joined, 'javascript:', $at)) !== false; $at++) {
            if (isset($starts[$at])) {
                $found[$starts[$at]] = self::LINK;
                break;
            }
        }
        if ($found === [] && $unsure === null) {
            // The same with the markers out, and each start moved back past those before it.
            $markers = 0;
            $from = 0;
            $moved = [];
            foreach ($starts as $start => $quote) {
                $markers += substr_count($joined, self::PRINTED, $from, $start - $from);
                $from = $start;
                $moved[$start - $markers] = $quote;
            }
            $plain = str_replace(self::PRINTED, '', $joined);
            for ($at = 0; ($at = strpos($plain, 'javascript:', $at)) !== false; $at++) {
                if (isset($moved[$at])) {
                    $unsure = $moved[$at];
                    break;
                }
            }
        }
        if ($found === [] && $unsure !== null) {
            $found[$unsure] = self::UNSURE_LINK;
        }
        if ($document !== null) {
            $found[$document] ??= self::DOCUMENT;
        }
        ksort($found);
        return $found;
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
     * @param bool $svg whether this is an SVG file
     * @param bool $inStyle whether this is what a `<style>` holds
     * @return array<int, array<string, true>> line => what is there
     */
    private static function markup(
        string $source,
        bool $framed = false,
        bool $svg = false,
        bool $inStyle = false,
    ): array {
        // In an SVG or a formula, a `<style>` holds markup like any other tag.
        $drawings = 0;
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
            if (self::match('~\G/(?:svg|math)[\s/>]~', $lower, at: $at)) {
                $drawings = max(0, $drawings - 1);
                continue;
            }
            // Letters by name: what ctype calls one depends on the server's language.
            if (strspn($lower, 'abcdefghijklmnopqrstuvwxyz' . self::RUNTIME . self::PRINTED, $at, 1) === 0) {
                continue;
            }
            $at += strcspn($source, self::SPACE . '/>', $at);
            $tag = substr($source, $start + 1, $at - $start - 1);
            $name = self::localName($tag);
            $drawings += $name === 'svg' || $name === 'math' ? 1 : 0;
            $isFrame = in_array($name, self::FRAMES, true) || str_contains($tag, self::PRINTED);
            $refresh = null;
            $address = null;
            // Exempt only when nothing but the runtime can be what it loads: every src, and no
            // href, which is what a script in an SVG runs.
            $sources = [];
            $inTag = [];
            while ($at < $length && self::match($attribute, $source, $m, $at)) {
                $at = $m[0][1] + strlen($m[0][0]);
                $before = substr($m[0][0], 0, isset($m[1]) ? $m[1][1] - $m[0][1] : null);
                if (str_contains($before, self::PRINTED)) {
                    $refresh ??= true; // it may print this one's http-equiv
                }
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
                } elseif (in_array(self::localName($key), self::ADDRESSES, true)) {
                    $what = self::runs($value);
                    if ($isFrame && in_array($key, ['src', 'data'], true) && self::isDocument($value)) {
                        $what = self::DOCUMENT;
                    }
                    if ($what !== null) {
                        $inTag[] = [$m[1][1], $what];
                    }
                } elseif ($key === 'http-equiv') {
                    $refresh = str_contains($value, self::PRINTED) || strtolower($value) === 'refresh';
                } elseif ($key === 'content' && $name === 'meta') {
                    $address ??= [$m[1][1], self::refreshed($value)];
                }
            }
            if ($refresh === true && isset($address[1])) {
                $inTag[] = $address;
                sort($inTag);
            }
            if ($name === 'script' && array_keys($sources) !== ['src' . self::RUNTIME]) {
                $report($start, '<script> tag');
            }
            foreach ($inTag as [$offset, $what]) {
                $report($offset, $what);
            }
            // Their contents are not markup, except a style's in a drawing.
            if (($name === 'script' || $name === 'style') && !isset($unclosed[$name])) {
                $end = strpos($lower, '</' . $name, $at);
                if ($end === false) {
                    $unclosed[$name] = true;
                } else {
                    if ($name === 'style' && ($svg || $inStyle || $drawings > 0)) {
                        $held = substr($source, $at, $end - $at);
                        $line += substr_count($source, "\n", $counted, $at - $counted);
                        $counted = $at;
                        $held = $svg ? self::withoutText($held) : $held;
                        foreach (self::markup($held, $framed, $svg, true) as $below => $there) {
                            $rows += count($there);
                            $found[$line + $below - 1] = ($found[$line + $below - 1] ?? []) + $there;
                        }
                    }
                    $at = $end;
                }
            }
        }
        return self::sorted($found);
    }

    /** XML with each `<![CDATA[ ]]>` in it, which is text, down to its line breaks. */
    private static function withoutText(string $source): string
    {
        $kept = '';
        $from = 0;
        while (($open = strpos($source, '<![CDATA[', $from)) !== false) {
            $close = strpos($source, ']]>', $open);
            if ($close === false) {
                break;
            }
            $kept .= substr($source, $from, $open - $from) . self::breaks($source, $open, $close);
            $from = $close + 3;
        }
        return $kept . substr($source, $from);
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

    /** An address as a browser reads it: its white space and control characters left out. */
    private static function address(string $address): string
    {
        $skipped = array_diff(array_map(chr(...), range(0, 32)), [self::PRINTED]);
        return str_replace($skipped, '', $address);
    }

    /** What an address is when it is code, or may be. */
    private static function runs(string $address): ?string
    {
        $address = strtolower(self::address(html_entity_decode($address, ENT_QUOTES | ENT_HTML5)));
        return match (true) {
            str_starts_with(str_replace(self::PRINTED, '', $address), 'javascript:') => self::LINK,
            self::mayRun($address) => self::UNSURE_LINK,
            default => null,
        };
    }

    /**
     * Whether what the template prints could make this `javascript:…`. At least four characters of
     * the word must be there already: anything could be made from fewer.
     *
     * @param string $address in lower case, with a marker for each thing printed
     */
    private static function mayRun(string $address): bool
    {
        if (!str_contains($address, self::PRINTED)) {
            return false;
        }
        $word = 'javascript:';
        $colon = strpos($address, ':');
        $head = $colon === false ? $address : substr($address, 0, $colon + 1);
        $first = strcspn($head, self::PRINTED);
        if ($colon === false) {
            // A colon may be in what is printed first.
            return $first >= 4 && $first < strlen($head) && str_starts_with($word, substr($head, 0, $first));
        }
        $written = strlen($head) - substr_count($head, self::PRINTED);
        if ($first === strlen($head) || $written < 4 || $written > strlen($word)) {
            return false;
        }
        $last = substr($head, (int) strrpos($head, self::PRINTED) + 1);
        if (!str_starts_with($word, substr($head, 0, $first)) || !str_ends_with($word, $last)) {
            return false;
        }
        // The parts between, in order.
        $at = $first;
        foreach (array_filter(explode(self::PRINTED, substr($head, $first, -strlen($last)))) as $part) {
            $found = strpos($word, $part, $at);
            if ($found === false) {
                return false;
            }
            $at = $found + strlen($part);
        }
        return true;
    }

    /** Whether a frame's address is a document written in place that can run something. */
    private static function isDocument(string $address): bool
    {
        $address = strtolower(self::address(html_entity_decode($address, ENT_QUOTES | ENT_HTML5)));
        return str_starts_with($address, 'data:')
            && !self::match(self::INERT, substr($address, 5, strcspn($address, ',;', 5)));
    }

    /** What a refresh goes to, by its `content`, when that runs something: `5; url=…`. */
    private static function refreshed(string $content): ?string
    {
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5);
        $form = '~\A[\s\d.]*+(?:\x02[\s\d.\x02]*+)?[\s;,]++(?:url\s*+=\s*+)?["\']?~i';
        if (!self::match($form, $content, $m) || strpbrk($m[0][0], '0123456789.' . self::PRINTED) === false) {
            return null;
        }
        $address = substr($content, strlen($m[0][0]));
        return match (true) {
            self::runs($address) === self::LINK => 'meta refresh to javascript:',
            stripos(self::address($address), 'data:') === 0 => 'meta refresh to data:',
            default => self::runs($address),
        };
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
