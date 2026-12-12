<?php

declare(strict_types=1);

namespace Thallo\Render\Style;

/**
 * What a theme stylesheet may not contain once Thallo delivers it inside `@layer theme`
 * (visual builder spec §2.2, §2.3): stylesheet-level constructs the layered artifact cannot
 * place (`@import`, `@charset`, `@namespace`), and `!important` on a managed property in a
 * rule that targets a block, which would invert the layer order against managed settings.
 * Property-aware on purpose: `!important` elsewhere in a theme is not this lint's concern.
 */
final class ThemeCssLint
{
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
     * @return list<string> messages, `file:line: …`; empty when clean
     */
    public static function lint(string $css, string $file): array
    {
        return array_map(
            static fn (array $problem): string => "{$file}:{$problem['line']}: {$problem['message']}",
            self::problems($css),
        );
    }

    /** @return list<array{line:int,message:string}> in line order; empty when clean */
    public static function problems(string $css): array
    {
        $problems = [];
        foreach (['@import', '@charset', '@namespace'] as $construct) {
            $offset = 0;
            while (($pos = stripos($css, $construct, $offset)) !== false) {
                $problems[] = [
                    'line' => self::line($css, $pos),
                    'message' => "{$construct} cannot be delivered inside @layer theme; "
                        . 'declare the stylesheet in theme.json instead',
                ];
                $offset = $pos + strlen($construct);
            }
        }

        // Rules: selector { declarations }. Comments are blanked first, keeping their lines; nested
        // at-rules (media queries) leave their inner rules matchable because we scan for `{...}`
        // pairs whose selector text contains .thallo-block.
        $stripped = (string) preg_replace_callback(
            '~/\*.*?\*/~s',
            static fn (array $m): string => str_repeat("\n", substr_count($m[0], "\n")),
            $css,
        );
        if (preg_match_all('~([^{}]+)\{([^{}]*)\}~', $stripped, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[1] as $i => [$selector]) {
                if (!str_contains($selector, '.thallo-block')) {
                    continue;
                }
                [$declarations, $offset] = $matches[2][$i];
                foreach (explode(';', $declarations) as $declaration) {
                    $start = $offset;
                    $offset += strlen($declaration) + 1;
                    if (stripos($declaration, '!important') === false) {
                        continue;
                    }
                    $property = strtolower(trim((string) strstr($declaration, ':', true)));
                    if (in_array($property, self::MANAGED_PROPERTIES, true)) {
                        $problems[] = [
                            'line' => self::line($stripped, $start + strspn($declaration, " \t\r\n")),
                            'message' => "!important on managed property {$property} in a block rule "
                                . '(' . trim($selector) . ') would defeat managed settings',
                        ];
                    }
                }
            }
        }
        usort($problems, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);
        return $problems;
    }

    private static function line(string $css, int $offset): int
    {
        return substr_count($css, "\n", 0, $offset) + 1;
    }
}
