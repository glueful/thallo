<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Thallo\Contracts\Style\BlockTemplateTargetCheck;
use Thallo\Contracts\Style\ShippedTemplateCheck;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Templates\BlockTemplateTargetChecker;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeLocator;

/**
 * Overlay control spec, Part 3: a Container's Content fields move into its style settings only
 * where its template is the one this release verifies, the default theme's shipped file. A theme
 * file that differs by a byte, or an active override in the Templates editor, is not verified,
 * and calling `style_element()` is no evidence: the answer comes from bytes, never from the source.
 */
final class ShippedTemplateVerdictTest extends AppTestCase
{
    private const MIXED = '<div{{ style_element("root", "thallo-block thallo-block-container") }}>'
        . '{% if data.overlay %}<div class="thallo-block-container__overlay"></div>{% endif %}</div>';

    private string $themes;

    private string $active = 'default';

    protected function setUp(): void
    {
        parent::setUp();
        $this->themes = sys_get_temp_dir() . '/thallo-shipped-verdict-' . bin2hex(random_bytes(4));
        mkdir($this->themes, 0755, true);
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->themes, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($this->themes);
        parent::tearDown();
    }

    /** The checker, asking which theme is active each time it is called. */
    private function checker(): BlockTemplateTargetChecker
    {
        return new BlockTemplateTargetChecker(
            $this->container()->get(TemplateLinter::class),
            new ThemeLocator('default', $this->themes),
            $this->templates(),
            null,
            fn (): ThemeLocator => new ThemeLocator($this->active, $this->themes),
        );
    }

    private function templates(): TemplateRepository
    {
        return new TemplateRepository($this->connection());
    }

    private static function shipped(): string
    {
        return (string) file_get_contents(
            __DIR__ . '/../../../packages/thallo-render/themes/default/templates/blocks/container.twig',
        );
    }

    /** A theme named `$name` whose Container template is `$source`. */
    private function theme(string $name, string $source): void
    {
        ThemeFixture::write($this->themes . '/' . $name, $name);
        @mkdir($this->themes . '/' . $name . '/templates/blocks', 0755, true);
        file_put_contents($this->themes . '/' . $name . '/templates/blocks/container.twig', $source);
    }

    public function testTheDefaultThemeWithNoOverrideIsShipped(): void
    {
        self::assertTrue($this->checker()->isShippedTemplate('container'));
    }

    public function testTheBoundCheckerAnswersForTheDefaultTheme(): void
    {
        $bound = $this->container()->get(BlockTemplateTargetCheck::class);
        self::assertInstanceOf(ShippedTemplateCheck::class, $bound);
        self::assertTrue($bound->isShippedTemplate('container'));
    }

    public function testAnActiveOverrideIsNotShipped(): void
    {
        $this->templates()->save('default', 'blocks/container.twig', self::shipped(), null);
        self::assertFalse(
            $this->checker()->isShippedTemplate('container'),
            'an override is unverified, even one identical to the shipped file',
        );
    }

    public function testAnInactiveOverrideIsShipped(): void
    {
        $this->templates()->save('default', 'blocks/container.twig', self::MIXED, null);
        $this->templates()->deactivate('default', 'blocks/container.twig');
        self::assertTrue($this->checker()->isShippedTemplate('container'));
    }

    public function testAThemeFileDifferingByOneByteIsNotShipped(): void
    {
        $this->theme('onebyte', self::shipped() . ' ');
        $this->active = 'onebyte';
        self::assertFalse($this->checker()->isShippedTemplate('container'));
    }

    public function testAThemeWithoutItsOwnContainerTemplateIsShipped(): void
    {
        ThemeFixture::write($this->themes . '/plain', 'plain');
        $this->active = 'plain';
        self::assertTrue($this->checker()->isShippedTemplate('container'));
    }

    public function testAThemeWhoseStylesheetRestylesTheModifiersIsNotShipped(): void
    {
        // The shipped template, but the theme draws its Overlay modifiers in its own colour: the
        // compiled Style classes would not, so moving the fields is not proven to look the same.
        @mkdir($this->themes . '/navy/assets', 0755, true);
        file_put_contents(
            $this->themes . '/navy/assets/site.css',
            ".thallo-block-container--overlay-dark { --thallo-overlay-bg: navy; }\n",
        );
        ThemeFixture::write($this->themes . '/navy', 'navy');
        $this->active = 'navy';
        self::assertFalse($this->checker()->isShippedTemplate('container'));
        // Another block's modifiers are its own business.
        self::assertTrue($this->checker()->isShippedTemplate('rich_text'));
    }

    public function testCustomCssThatRestylesTheModifiersIsNotShipped(): void
    {
        $this->templates()->save('default', 'custom.css', '.x { color: red; }', null);
        self::assertTrue($this->checker()->isShippedTemplate('container'), 'custom CSS that leaves them alone');
        $this->templates()->save('default', 'custom.css', '.thallo-block-container--overlay-75 { opacity: .9; }', null);
        self::assertFalse($this->checker()->isShippedTemplate('container'));
    }

    public function testTheMixedTemplateIsNotShippedThoughItCallsStyleElement(): void
    {
        $this->templates()->save('default', 'blocks/container.twig', self::MIXED, null);
        self::assertFalse($this->checker()->isShippedTemplate('container'));
    }

    public function testAnOverrideUnderAnotherThemeDoesNotCount(): void
    {
        $this->templates()->save('elsewhere', 'blocks/container.twig', self::MIXED, null);
        self::assertTrue($this->checker()->isShippedTemplate('container'));
    }

    public function testTheActiveThemeIsReadAtEveryCall(): void
    {
        $this->theme('other', self::MIXED);
        $checker = $this->checker();
        self::assertTrue($checker->isShippedTemplate('container'));
        $this->active = 'other';
        self::assertFalse($checker->isShippedTemplate('container'));
        $this->active = 'default';
        self::assertTrue($checker->isShippedTemplate('container'), 'no answer leaks from one call to the next');
    }

    public function testABlockWithNoShippedTemplateIsNotShipped(): void
    {
        self::assertFalse($this->checker()->isShippedTemplate('no_such_block'));
    }
}
