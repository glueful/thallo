<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;

/**
 * Gradient backgrounds spec, "No From": a gradient — and Background Opacity — starts from the
 * element's own resting fill, which the theme names in `--t-surface-default` beside its
 * `background`. The variable is always a colour (it is mixed with `color-mix()`, which takes no
 * image), and a transparent variant clears it, so a base rule's opaque fill never survives onto
 * a ghost card. Every resting rule that paints a background declares it: the variable does not
 * inherit, so a declaration on an element no style target lands on changes nothing.
 */
final class ThemeRestingFillTest extends TestCase
{
    private const SHEETS = [
        'packages/thallo-render/themes/default/assets/blocks.css',
        'packages/thallo-render/themes/default/assets/navigation.css',
        'packages/thallo-render/themes/default/assets/docs.css',
        'packages/thallo-commerce/assets/shop.css',
    ];

    public function testEveryColourFillNamesItself(): void
    {
        $wrong = [];
        foreach (self::restingFills() as $rule) {
            if (self::isImage($rule['background']) || self::isClear($rule['background'])) {
                continue;
            }
            if ($rule['default'] !== $rule['background']) {
                $wrong[] = $rule['where'] . ' declares ' . ($rule['default'] ?? 'nothing')
                    . ' for ' . $rule['background'];
            }
        }
        self::assertSame([], $wrong);
    }

    public function testImageFillsNameAColour(): void
    {
        $wrong = [];
        $seen = 0;
        foreach (self::restingFills() as $rule) {
            if (!self::isImage($rule['background'])) {
                continue;
            }
            $seen++;
            if ($rule['default'] === null || self::isImage($rule['default']) || self::isClear($rule['default'])) {
                $wrong[] = $rule['where'] . ' declares ' . ($rule['default'] ?? 'nothing');
            }
        }
        self::assertGreaterThan(0, $seen, 'the Hero gradient band is an image fill');
        self::assertSame([], $wrong);
    }

    public function testTransparentVariantsClearTheDefault(): void
    {
        $wrong = [];
        foreach (self::restingFills() as $rule) {
            if (self::isClear($rule['background']) && $rule['default'] !== 'transparent') {
                $wrong[] = $rule['where'] . ' declares ' . ($rule['default'] ?? 'nothing');
            }
        }
        self::assertSame([], $wrong);
    }

    /** @return list<array{where: string, background: string, default: ?string}> */
    private static function restingFills(): array
    {
        $out = [];
        foreach (self::SHEETS as $sheet) {
            $css = (string) file_get_contents(__DIR__ . '/../../../' . $sheet);
            $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
            preg_match_all('~([^{}]+)\{([^{}]*)\}~', $css, $rules, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($rules as $rule) {
                $selector = trim((string) preg_replace('~\s+~', ' ', $rule[1][0]));
                if (preg_match('~:hover|:focus|\[data-thallo-hover\]|::|:active|^@~', $selector)) {
                    continue;
                }
                $background = self::declared($rule[2][0], 'background(?:-color)?');
                if ($background === null) {
                    continue;
                }
                $line = substr_count(substr($css, 0, $rule[1][1]), "\n") + 1;
                $out[] = [
                    'where' => basename($sheet) . ':' . $line . ' ' . substr($selector, 0, 90),
                    'background' => $background,
                    'default' => self::declared($rule[2][0], '--t-surface-default'),
                ];
            }
        }
        return $out;
    }

    private static function declared(string $body, string $property): ?string
    {
        if (!preg_match('~(?:^|;|\s)' . $property . '\s*:\s*([^;]+)~', $body, $m)) {
            return null;
        }
        $value = trim((string) preg_replace('~\s+~', ' ', $m[1]));
        return trim((string) preg_replace('~\s*!important$~', '', $value));
    }

    /** A gradient, a URL, or the Container overlay's fade (overlay fade spec), which holds a gradient. */
    private static function isImage(string $value): bool
    {
        return str_contains($value, 'gradient(') || str_contains($value, 'url(')
            || str_starts_with($value, 'var(--thallo-overlay-fade');
    }

    private static function isClear(string $value): bool
    {
        return in_array($value, ['transparent', 'none'], true);
    }
}
