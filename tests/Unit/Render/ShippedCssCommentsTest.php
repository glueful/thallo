<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * No stylesheet Thallo ships has a comment that ends early. Class names written as `t-bg-*` with a
 * slash after them end the comment they stand in: what is left of it becomes part of the next rule's
 * selector, and a browser drops that rule.
 */
final class ShippedCssCommentsTest extends TestCase
{
    /** @return iterable<string, array{string, list<int>}> CSS => the lines with text a comment left behind */
    public static function comments(): iterable
    {
        yield 'whole' => ["/* one */ a { } /* two\n three */ b { }", []];
        yield 'stars inside' => ["/** t-bg-*, t-fg-* **/ a { } /***/", []];
        yield 'names with a slash between them' => ["a { }\n/* t-bg-*/t-fg-*/t-bc-*). */\nb { }", [2]];
        yield 'an apostrophe in what is left' => ["/* t-bg-*/the block's own */\nb { }", [1]];
        yield 'in a string' => ['[accept="*/*"], [accept=\'image/*\'] { } /* a */ b { content: "\\"*/"; }', []];
        yield 'between an apostrophe and a string' => ["/* t-bg-*/the block's */\nb { content: 'x'; }", [1]];
        yield 'an apostrophe, then a string on its line' => ["/* t-bg-*/the block's */ b { content: 'x'; }", [1]];
        yield 'the end on a later line' => ["/* t-bg-*/and\n the rest */\nb { }", [2]];
    }

    /** @param list<int> $lines */
    #[DataProvider('comments')]
    public function testItFindsTheEndThatIsLeftOver(string $css, array $lines): void
    {
        self::assertSame($lines, self::strayEnds($css));
    }

    public function testNoShippedStylesheetHasACommentThatEndsEarly(): void
    {
        $root = dirname(__DIR__, 3);
        $found = [];
        $files = self::stylesheets($root);
        foreach ($files as $file) {
            foreach (self::strayEnds((string) file_get_contents($root . '/' . $file)) as $line) {
                $found[] = "{$file}:{$line}";
            }
        }

        self::assertContains('packages/thallo-render/themes/default/assets/blocks.css', $files);
        self::assertContains('packages/thallo-commerce/assets/shop.css', $files);
        self::assertContains('packages/thallo-render/assets/preview/preview.css', $files);
        self::assertSame(
            [],
            $found,
            "A comment ends before its last line of text does, and the browser drops the rule after it.\n"
            . 'Look for a star with a slash after it inside the comment that ends at: ' . implode(', ', $found),
        );
    }

    /** @return list<string> every stylesheet of the packages, the themes in them, and the admin */
    private static function stylesheets(string $root): array
    {
        $files = [];
        foreach (['packages', 'core', 'admin/src'] as $folder) {
            $tree = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root . '/' . $folder, \FilesystemIterator::SKIP_DOTS),
                static fn (\SplFileInfo $file): bool
                    => !in_array($file->getFilename(), ['node_modules', 'vendor'], true),
            ));
            foreach ($tree as $file) {
                if ($file->getExtension() === 'css') {
                    $files[] = substr($file->getPathname(), strlen($root) + 1);
                }
            }
        }
        sort($files);

        return $files;
    }

    /**
     * The line of each comment end outside a comment: a comment that ended early leaves its real end
     * behind. At most one for a line. What a string holds ends nothing. An apostrophe after a
     * letter is one in the words a comment left behind, and starts no string.
     *
     * @return list<int>
     */
    private static function strayEnds(string $css): array
    {
        $comment = '/\*.*?(?:\*/|\z)';
        $string = '"(?:[^"\\\\\n]++|\\\\.)*+"|(?<!\w)\'(?:[^\'\\\\\n]++|\\\\.)*+\'';
        $read = preg_match_all("~(?:{$comment}|{$string})(*SKIP)(*FAIL)|\*/~s", $css, $ends, PREG_OFFSET_CAPTURE);
        self::assertNotFalse($read, preg_last_error_msg());
        $lines = [];
        foreach ($ends[0] as [, $at]) {
            $lines[] = substr_count($css, "\n", 0, $at) + 1;
        }

        return array_values(array_unique($lines));
    }
}
