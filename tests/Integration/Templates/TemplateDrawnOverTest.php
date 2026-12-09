<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Templates;

use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Content\Http\Controllers\BlockTypeController;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeLocator;

/**
 * Which targets a part is drawn over on one element (gradient backgrounds): `style_element(target,
 * also=[…])` draws each `also` part above the target and the parts listed before it, and the server
 * composes their gradients as one. The inspector reads it to show a part's gradient as drawn.
 */
final class TemplateDrawnOverTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
    }

    /** @return array<string, list<list<string>>> */
    private function drawnOver(string $source): array
    {
        return $this->container()->get(TemplateLinter::class)->drawnOver($source, 'blocks/x.twig');
    }

    public function testAnAlsoPartIsDrawnOverTheTarget(): void
    {
        $source = '<a{{ style_element("item", "l", over="current", also=["current"]) }}></a>';
        self::assertSame(['current' => [['item']]], $this->drawnOver($source));
    }

    public function testLaterAlsoPartsAreDrawnOverEarlierOnesHighestFirst(): void
    {
        $source = '<a{{ style_element("item", also=["first", "second"]) }}></a>';
        self::assertSame(
            ['first' => [['item']], 'second' => [['first', 'item']]],
            $this->drawnOver($source),
        );
    }

    public function testEachElementIsOneStackInTemplateOrderOnce(): void
    {
        $source = '<a{{ style_element("sub", also=["current"]) }}></a>'
            . '<a{{ style_element("item", also=["current"]) }}></a>'
            . '<a{{ style_element("item", also=["current"]) }}></a>';
        self::assertSame(['current' => [['sub'], ['item']]], $this->drawnOver($source));
    }

    public function testOverWithoutAlsoAndTheOlderHelpersDrawNothingOver(): void
    {
        $source = '<a{{ style_element("item", over="current") }}></a>'
            . '<a class="{{ style_classes(\'item\', over=\'current\') }}"></a>'
            . '<a{{ style_element("root") }}></a>';
        self::assertSame([], $this->drawnOver($source));
    }

    public function testASourceThatDoesNotParseDrawsNothingOver(): void
    {
        self::assertSame([], $this->drawnOver('<a{{ style_element("item", also=["current"] }}></a>'));
    }

    public function testTheNavigationPayloadNamesWhatItsCurrentPageIsDrawnOver(): void
    {
        $shown = $this->container()->get(BlockTypeController::class)
            ->show(Request::create('/x', 'GET'), 'navigation');
        $row = json_decode((string) $shown->getContent(), true)['data']['block_type'];
        self::assertSame(['current' => [['item'], ['submenu_item']]], $row['drawn_over']);

        $listed = $this->container()->get(BlockTypeController::class)->index(Request::create('/x', 'GET'));
        $rows = json_decode((string) $listed->getContent(), true)['data']['block_types'];
        $button = array_values(array_filter($rows, static fn (array $r): bool => $r['slug'] === 'button'))[0];
        self::assertSame([], $button['drawn_over']);
    }

    public function testATemplateOverrideIsWhatCounts(): void
    {
        $theme = $this->container()->get(ThemeLocator::class)->activePaths()['name'];
        (new TemplateRepository($this->connection()))->save(
            $theme,
            'blocks/navigation.twig',
            '<nav{{ style_element("root", "n") }}><a{{ style_element("item") }}></a>'
                . '<a{{ style_element("current") }}></a><div{{ style_element("submenu") }}></div>'
                . '<a{{ style_element("submenu_item") }}></a><button{{ style_element("menu_button") }}>'
                . '</button><ul{{ style_element("list") }}></ul></nav>',
            null,
        );
        $shown = $this->container()->get(BlockTypeController::class)
            ->show(Request::create('/x', 'GET'), 'navigation');
        self::assertSame([], json_decode((string) $shown->getContent(), true)['data']['block_type']['drawn_over']);
    }
}
