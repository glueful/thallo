<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render\Console;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;
use Thallo\Render\Console\ThemeReviewPrinter;

/** A terminal says what a version does to the blocks, as the Appearance page does. */
final class ThemeReviewPrinterBlocksTest extends TestCase
{
    public function testEveryPartIsSaid(): void
    {
        $out = new BufferedOutput();
        (new ThemeReviewPrinter($out))->blocks([
            'added' => [['slug' => 'shop_note', 'label' => 'Note', 'workspace' => 'Shop']],
            'changed' => [
                ['slug' => 'shop_tile', 'label' => 'Tile', 'notices' => ['The template no longer shows sub.']],
            ],
            'conflicts' => [[
                'workspace' => 'Shop',
                'block' => 'shop_tile',
                'field' => 'mode',
                'why' => 'shop_tile.mode. Keep the old field and add a new field.',
            ]],
            'lacking' => [['slug' => 'shop_tile', 'label' => 'Tile', 'pages' => 1, 'workspace' => null]],
            'migrated_away' => [['slug' => 'shop_tile', 'label' => 'Tile', 'field' => 'old', 'workspace' => null]],
            'more' => ['added' => 2],
        ]);
        $said = $out->fetch();

        self::assertStringContainsString('shop_tile.mode. Keep the old field and add a new field. (in Shop)', $said);
        self::assertStringContainsString('  Note (in Shop)', $said);
        self::assertStringContainsString('  And 2 more.', $said);
        self::assertStringContainsString('  Tile: The template no longer shows sub.', $said);
        self::assertStringContainsString('  Tile › old', $said);
        self::assertStringContainsString('1 published page has a Tile without a field that is now required', $said);
    }

    public function testNothingIsSaidOfAThemeWithoutBlocks(): void
    {
        $out = new BufferedOutput();
        (new ThemeReviewPrinter($out))->blocks(null);

        self::assertSame('', $out->fetch());
    }
}
