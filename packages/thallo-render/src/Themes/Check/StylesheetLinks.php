<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

/**
 * The relative links in a stylesheet that find their file beside it and not on the site. The site
 * joins the stylesheets and serves them from the top of the theme's assets address, so that is where
 * a browser takes `url(../img/a.jpg)` from, whatever folder the stylesheet is in.
 */
final class StylesheetLinks
{
    /** The most listed for one stylesheet; a last line then says there are more. */
    public const MAX_WARNINGS = 50;

    /** The most bytes of a link that is looked at: more than any path to a file. */
    private const MAX_LINK = 4000;

    private const ASSETS = 'assets/';

    /**
     * @param string $dir the theme's folder
     * @param string $sheet the stylesheet's path in it
     * @return list<array{line:int,message:string}> in line order
     */
    public static function misplaced(string $dir, string $sheet, string $css): array
    {
        $warnings = [];
        $folder = str_contains($sheet, '/') ? dirname($sheet) . '/' : '';
        foreach (self::links($css) as ['line' => $line, 'link' => $link]) {
            // Only a path of its own is looked for: no scheme, no host, not from the top.
            if (
                strlen($link) > self::MAX_LINK
                || preg_match('~\A(?![a-z][a-z0-9+.-]*:|[/\\\\])([^?#]+)(.*)\z~is', $link, $m) !== 1
            ) {
                continue;
            }
            $path = rawurldecode($m[1]);
            $beside = self::tidy($folder . $path);
            $asked = self::tidy($path);
            if (
                $beside === null || !is_file($dir . '/' . $beside)
                || ($asked !== null && is_file($dir . '/' . self::ASSETS . $asked))
            ) {
                continue;
            }
            $link = mb_scrub($link, 'UTF-8');
            $message = "url({$link}) asks for a file that is not there: the site serves every stylesheet "
                . 'from the top of assets/, not from its own folder. ';
            if (str_starts_with($beside, self::ASSETS)) {
                $works = implode('/', array_map('rawurlencode', explode('/', substr($beside, strlen(self::ASSETS)))));
                // A browser asks for `%22` where a link has a quote, and leaves a line break out.
                $rest = strtr(
                    mb_scrub($m[2], 'UTF-8'),
                    ['"' => '%22', '\\' => '\\\\', "\n" => '', "\r" => '', "\f" => '%0C'],
                );
                $message .= "Write url(\"{$works}{$rest}\").";
            } else {
                $message .= 'Put the file in assets/ and link it from there.';
            }
            if (!isset($warnings["{$line}:{$link}"]) && count($warnings) === self::MAX_WARNINGS) {
                $warnings[] = ['line' => $line, 'message' => 'more like these from here on'];
                break;
            }
            $warnings["{$line}:{$link}"] = ['line' => $line, 'message' => $message];
        }
        return array_values($warnings);
    }

    /** @return iterable<array{line:int,link:string}> each `url()`, with quotes or without */
    private static function links(string $css): iterable
    {
        if (stripos($css, 'url(') === false) {
            return;
        }
        $line = 1;
        $counted = 0;
        $inUrl = false;
        $token = new CssTokens($css);
        while ($token->next()) {
            if ($token->type === 'url' || ($inUrl && $token->type === 'string')) {
                $line += substr_count($css, "\n", $counted, $token->from - $counted);
                $counted = $token->from;
                yield ['line' => $line, 'link' => $token->text()];
            }
            $inUrl = ($token->type === 'function' && strtolower($token->name()) === 'url')
                || ($inUrl && $token->type === 'space');
        }
    }

    /** The path with its `.` and `..` worked out; null when it leads above where it starts. */
    private static function tidy(string $path): ?string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '..') {
                if ($parts === []) {
                    return null;
                }
                array_pop($parts);
            } elseif ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }
        return $parts === [] || str_contains($path, "\0") ? null : implode('/', $parts);
    }
}
