<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Glueful\Cache\CacheStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\Templates\TemplateLinter;

/**
 * A database template may call `style_element()` (custom style values spec §3.4): the sandbox's
 * function allowlist admits it, and a function outside the allowlist is still refused.
 */
final class StyleElementSandboxTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    private const SOURCE = '<div{{ style_element("root", "dbbutton") }}>{{ data.label }}</div>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
    }

    protected function tearDown(): void
    {
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        parent::tearDown();
    }

    public function testTheSandboxAdmitsStyleElement(): void
    {
        $linter = $this->container()->get(TemplateLinter::class);
        // The allowlist admits it (Task 6 makes the coverage check count it as drawing its target,
        // and adds the save-and-render case through the DB loader).
        foreach ($linter->lint(self::SOURCE, 'blocks/button.twig') as $issue) {
            self::assertStringNotContainsString('style_element', $issue['message']);
        }
        self::assertNotSame([], $linter->lint('<div{{ cycle(["a"], 0) }}></div>', 'blocks/button.twig'));
    }
}
