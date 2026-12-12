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
    /** Where a template prints the runtime's own address, and where it prints anything else. */
    private const RUNTIME = "\x01";
    private const PRINTED = "\x02";

    /** Attributes a browser may follow as an address. The last three animate one in an SVG. */
    private const ADDRESSES = ['href', 'src', 'action', 'formaction', 'data', 'to', 'from', 'values'];

    /**
     * A Twig comment, a verbatim block, a `{{ }}` or a `{% %}`, with the strings and braces in it.
     * One that never closes takes the rest, so that nothing is read twice.
     */
    private const TWIG = <<<'REGEX'
        ~\{\#.*?(?:\#\}|\z)
        |\{%[-\~]?\s*+verbatim\s*+[-\~]?%\}(?<text>.*?)(?:\{%[-\~]?\s*+endverbatim\s*+[-\~]?%\}|\z)
        |\{\{(?<code>(?:[^"'{}\#%]++|%(?!\})|"(?:[^"\\]++|\\.)*+"|'(?:[^'\\]++|\\.)*+'
            |\#[^\n]*+|\{(?&code)\})*+)\}\}
        |\{%(?&code)%\}
        |(?<unclosed>\{[{%].*+)~xs
        REGEX;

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
            } elseif (($type === 'twig' || $type === 'svg') && is_readable($dir . '/' . $file)) {
                // The two markers are this class's own: nothing in a file may pass for one.
                $source = str_replace(
                    [self::RUNTIME, self::PRINTED],
                    '',
                    (string) file_get_contents($dir . '/' . $file),
                );
                foreach ($type === 'twig' ? self::template($source) : self::markup($source) as $line => $found) {
                    foreach (array_keys($found) as $what) {
                        $scripts[] = ['file' => $file, 'line' => $line, 'what' => $what];
                    }
                }
            }
        }
        return $scripts;
    }

    /** @return array<int, array<string, true>> line => what is there */
    private static function template(string $source): array
    {
        $links = [];
        // Twig's own code goes, line breaks stay: what is left is what reaches the page.
        $markup = preg_replace_callback(
            self::TWIG,
            static function (array $m) use ($source, &$links): string {
                [$code, $offset] = $m[0];
                $breaks = str_repeat("\n", substr_count($code, "\n"));
                if (($m['unclosed'][1] ?? -1) >= 0) {
                    return $code;
                }
                if (($m['text'][1] ?? -1) >= 0) {
                    [$text, $start] = $m['text'];
                    $before = substr_count($code, "\n", 0, $start - $offset);
                    return str_repeat("\n", $before) . $text
                        . str_repeat("\n", strlen($breaks) - $before - substr_count($text, "\n"));
                }
                if (str_starts_with($code, '{#')) {
                    return $breaks;
                }
                if (preg_match('~["\']\s*+javascript:~i', $code, $at, PREG_OFFSET_CAPTURE) === 1) {
                    $links[] = substr_count($source, "\n", 0, $offset + $at[0][1]) + 1;
                }
                if (str_starts_with($code, '{%')) {
                    return $breaks;
                }
                $runtime = preg_match('~\A\{\{[-\~]?\s*+runtime_script\(\s*+\)\s*+[-\~]?\}\}\z~', $code) === 1;
                return ($runtime ? self::RUNTIME : self::PRINTED) . $breaks;
            },
            $source,
            flags: PREG_OFFSET_CAPTURE,
        );
        $found = self::markup($markup ?? $source);
        foreach ($links as $line) {
            $found[$line]['javascript: link'] = true;
        }
        return self::sorted($found);
    }

    /**
     * @param bool $framed whether this is itself a srcdoc: a frame in a frame is listed unread
     * @return array<int, array<string, true>> line => what is there
     */
    private static function markup(string $source, bool $framed = false): array
    {
        $found = [];
        $at = 0;
        $line = 1;
        $counted = 0;
        $unclosed = [];
        $report = static function (int $offset, string $what) use ($source, &$found, &$line, &$counted): void {
            $line += substr_count($source, "\n", $counted, $offset - $counted);
            $counted = $offset;
            $found[$line][$what] = true;
        };
        // A comment, or a tag up to its attributes.
        $open = '~<!--(?!-?>).*?(?:--!?>|\z)|<([a-z\x01\x02][^\s/>]*+)~si';
        // The tag's end, or one attribute with its value.
        $attribute = '~\G[\s/\x01\x02]*+(?:>|([^\s/>][^\s/>=]*+)(?:\s*+=\s*+("[^"]*+"?|\'[^\']*+\'?|[^\s>]*+))?)~';
        while (preg_match($open, $source, $tag, PREG_OFFSET_CAPTURE, $at) === 1) {
            $start = $tag[0][1];
            $at = $start + strlen($tag[0][0]);
            if (!isset($tag[1])) {
                continue;
            }
            $name = self::localName($tag[1][0]);
            // Exempt only when nothing but the runtime can be what it loads: every src, and no
            // href, which is what a script in an SVG runs.
            $sources = [];
            $inTag = [];
            while (preg_match($attribute, $source, $m, PREG_OFFSET_CAPTURE, $at) === 1) {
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
                } elseif (preg_match('~\Aon(?:[a-z]{3,}+|[a-z]*+\x02.*)\z~s', $key) === 1) {
                    $inTag[] = [$m[1][1], str_replace(self::PRINTED, '…', $key) . ' handler'];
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
                $end = stripos($source, '</' . $name, $at);
                if ($end === false) {
                    $unclosed[$name] = true;
                } else {
                    $at = $end;
                }
            }
        }
        return self::sorted($found);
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
        return stripos((string) preg_replace('~[\x00-\x20]++~', '', $address), 'javascript:') === 0;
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
