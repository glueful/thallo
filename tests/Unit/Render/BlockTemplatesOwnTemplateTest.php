<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Render\Themes\BlockTemplates;

/** The template that goes with a block into a theme's zip is the one the site draws. */
final class BlockTemplatesOwnTemplateTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/own-template-' . bin2hex(random_bytes(4));
        mkdir("{$this->dir}/templates/blocks", 0o777, true);
        file_put_contents("{$this->dir}/templates/blocks/card.twig", 'file');
    }

    protected function tearDown(): void
    {
        @unlink("{$this->dir}/templates/blocks/card.twig");
        @rmdir("{$this->dir}/templates/blocks");
        @rmdir("{$this->dir}/templates");
        @rmdir($this->dir);
    }

    public function testAnEditGoesOnlyWhereTheSiteDrawsEdits(): void
    {
        $edits = ['blocks/card.twig' => 'edited'];
        $never = static fn (): never => throw new \LogicException('No template is linted here.');
        self::assertSame(
            ['source' => 'file', 'isEdit' => false],
            (new BlockTemplates([], '/nowhere', $never, false))->ownTemplate($this->dir, $edits, 'card'),
        );
        self::assertSame(
            ['source' => 'file', 'isEdit' => false],
            (new BlockTemplates([], '/nowhere', $never))->ownTemplate($this->dir, [], 'card'),
        );
        self::assertNull((new BlockTemplates([], '/nowhere', $never))->ownTemplate($this->dir, [], 'other'));
        self::assertNull((new BlockTemplates([], '/nowhere', $never))->ownTemplate($this->dir, [], '_part'));
    }
}
