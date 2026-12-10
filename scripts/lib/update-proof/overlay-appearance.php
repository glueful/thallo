<?php

declare(strict_types=1);

// The overlay a published page's Container draws, per width, read from the page as served (overlay
// control plan, Task 9, Step 3). Compares appearance, not class names: the settings conversion
// replaces the Content tab's `--overlay-*` modifiers with Style classes, so the proof maps the
// marked root's classes to the overlay variables they set — the modifiers through blocks.css, the
// Style classes through the compiled stylesheet — at each width.
//
// Usage: php overlay-appearance.php <base-url> <path> <marker-class>
// Prints {"layer":bool,"375":{bg,on,opacity},"800":{…},"1100":{…}}; exits 1 when the page or the
// marked Container is missing.

$base = rtrim($argv[1] ?? '', '/');
$path = $argv[2] ?? '';
$marker = $argv[3] ?? '';
$get = static function (string $url): string {
    $body = @file_get_contents($url);
    if ($body === false) {
        fwrite(STDERR, "overlay-appearance: cannot fetch {$url}\n");
        exit(1);
    }
    return $body;
};
$html = $get($base . $path);

$doc = new DOMDocument();
@$doc->loadHTML($html);
$xpath = new DOMXPath($doc);
$root = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' {$marker} ')]")->item(0);
if (!$root instanceof DOMElement) {
    fwrite(STDERR, "overlay-appearance: no element marked {$marker}\n");
    exit(1);
}
$classes = preg_split('/\s+/', trim($root->getAttribute('class'))) ?: [];
$layer = false;
foreach ($root->childNodes as $child) {
    $childClass = $child instanceof DOMElement ? ' ' . $child->getAttribute('class') . ' ' : '';
    if (str_contains($childClass, ' thallo-block-container__overlay ')) {
        $layer = true;
    }
}

// Every stylesheet, in document order: linked ones fetched, inline ones as written.
$css = '';
foreach ($xpath->query('//link[@rel="stylesheet"]|//style') as $node) {
    if ($node->nodeName === 'style') {
        $css .= $node->textContent . "\n";
        continue;
    }
    $href = $node->getAttribute('href');
    $css .= $get(str_starts_with($href, 'http') ? $href : $base . '/' . ltrim($href, '/')) . "\n";
}
$css = (string) preg_replace('~/\*.*?\*/~s', '', $css);

/**
 * The style rules, flattened: each with its selectors, declarations and the minimum width of the
 * `@media (min-width)` blocks around it (0 outside any). Other at-rules' contents are kept with
 * their parent's width, except media queries that are not a minimum width, which are dropped.
 *
 * @return list<array{selectors: list<string>, decls: array<string,string>, min: int}>
 */
$parse = static function (string $css, int $min) use (&$parse): array {
    $rules = [];
    $len = strlen($css);
    $i = 0;
    while ($i < $len) {
        $open = strpos($css, '{', $i);
        if ($open === false) {
            break;
        }
        $prelude = trim(substr($css, $i, $open - $i));
        // A statement at-rule (`@import …;`, `@layer a, b;`) before the block belongs to nothing.
        if (($semi = strrpos($prelude, ';')) !== false) {
            $prelude = trim(substr($prelude, $semi + 1));
        }
        $depth = 1;
        $j = $open + 1;
        while ($j < $len && $depth > 0) {
            $depth += $css[$j] === '{' ? 1 : ($css[$j] === '}' ? -1 : 0);
            $j++;
        }
        $body = substr($css, $open + 1, $j - $open - 2);
        $i = $j;
        if (str_starts_with($prelude, '@')) {
            if (str_starts_with($prelude, '@media')) {
                if (preg_match('~^@media\s*\(min-width:\s*(\d+)px\)$~', $prelude, $m)) {
                    array_push($rules, ...$parse($body, max($min, (int) $m[1])));
                }
                continue;
            }
            if (str_starts_with($prelude, '@layer') || str_starts_with($prelude, '@supports')) {
                array_push($rules, ...$parse($body, $min));
            }
            continue;
        }
        if (str_contains($body, '{')) {
            continue;
        }
        $decls = [];
        foreach (explode(';', $body) as $decl) {
            $at = strpos($decl, ':');
            if ($at !== false) {
                $decls[trim(substr($decl, 0, $at))] = trim(substr($decl, $at + 1));
            }
        }
        $rules[] = ['selectors' => array_map('trim', explode(',', $prelude)), 'decls' => $decls, 'min' => $min];
    }
    return $rules;
};
$rules = $parse($css, 0);

// A selector that is exactly one of the root's classes (CSS escapes undone: `.md\:t-ovtone-dark`).
$matches = static function (string $selector, string $class): bool {
    return str_starts_with($selector, '.') && stripslashes(substr($selector, 1)) === $class;
};
$vars = ['--thallo-overlay-bg' => 'bg', '--thallo-overlay-on' => 'on', '--thallo-overlay-opacity' => 'opacity'];
$out = ['layer' => $layer];
foreach ([375, 800, 1100] as $width) {
    $seen = [];
    // The container's own starting point first (blocks.css: no overlay), then every rule on one of
    // its other classes, in order: a later rule, and a wider width's, wins.
    foreach ([true, false] as $reset) {
        foreach ($rules as $rule) {
            if ($rule['min'] > $width) {
                continue;
            }
            foreach ($classes as $class) {
                if (($class === 'thallo-block-container') !== $reset) {
                    continue;
                }
                foreach ($rule['selectors'] as $selector) {
                    if ($matches($selector, $class)) {
                        foreach ($vars as $var => $key) {
                            if (isset($rule['decls'][$var])) {
                                $seen[$key] = $rule['decls'][$var];
                            }
                        }
                    }
                }
            }
        }
    }
    $out[(string) $width] = [
        'bg' => $seen['bg'] ?? 'transparent',
        'on' => $seen['on'] ?? '0',
        'opacity' => $seen['opacity'] ?? '50%',
    ];
}
echo json_encode($out), "\n";
