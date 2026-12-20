<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Content\Blocks\Theme;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\ThemeBlocks\BlockConflict;
use Thallo\Core\Content\Blocks\Theme\ThemeBlockRepair;

/** The banner says what is in the way and what the owner can do about it. */
final class ThemeBlockConflictWordingTest extends TestCase
{
    public function testAClashWithASiteBlockPointsToTheBlockList(): void
    {
        $seen = ThemeBlockRepair::describe(new BlockConflict('tile', 'title', 'Not the same type.', false));

        self::assertSame("The field title of this site's tile block", $seen['with']);
        self::assertSame(ThemeBlockRepair::SOLVE, $seen['solve']);
        self::assertTrue($seen['site']);
    }

    public function testAProblemInTheThemeItselfNeverSendsTheOwnerToTheirBlocks(): void
    {
        $file = ThemeBlockRepair::describe(new BlockConflict('blocks/bad.json', null, 'Not JSON.', false, false));
        $name = ThemeBlockRepair::describe(
            new BlockConflict('heading', null, 'heading is reserved by Thallo or an extension.', false, false),
        );

        self::assertSame("The theme's blocks/bad.json", $file['with']);
        self::assertSame("The theme's heading block", $name['with']);
        foreach ([$file, $name] as $seen) {
            self::assertSame(ThemeBlockRepair::SOLVE_THEME, $seen['solve']);
            self::assertFalse($seen['site']);
            self::assertStringNotContainsString('Block types', $seen['solve']);
        }
    }
}
