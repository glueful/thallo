<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Render\Themes\BlockTemplates;

/** The edits that go with a block into a theme's zip are those the site draws: none where it draws no edits. */
final class BlockTemplatesDrawnEditsTest extends TestCase
{
    public function testOnlyTheEditsTheSiteDrawsCount(): void
    {
        $edits = ['blocks/card.twig' => 'edited'];
        $never = static fn (): never => throw new \LogicException('No template is linted here.');
        self::assertSame($edits, (new BlockTemplates([], '/nowhere', $never))->drawnEdits($edits));
        self::assertSame([], (new BlockTemplates([], '/nowhere', $never, false))->drawnEdits($edits));
    }
}
