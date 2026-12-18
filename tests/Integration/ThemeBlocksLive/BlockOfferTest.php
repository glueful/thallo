<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Http\Controllers\BlockTypeController;
use Thallo\Core\Tests\Integration\ThemeReplacement\ReplacedThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Templates\TemplateRepository;

/** A theme's block is offered while the theme in effect can draw it, and is never written for that. */
final class BlockOfferTest extends AppTestCase
{
    use ChangesOfTheme;
    use ReplacedThemes {
        ReplacedThemes::choose insteadof ChangesOfTheme;
    }

    private const TEMPLATE = ['templates/blocks/shop_tile.twig' => 'tile'];

    protected function tearDown(): void
    {
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    /** The theme that brings the block, titled Logright, made live by a save on the Appearance page. */
    private function logright(): string
    {
        $name = $this->installed(GoingLiveTest::FILES, ['title' => 'Logright'])->name;
        $this->goLive($name);
        return $name;
    }

    private function goLive(string $name): void
    {
        $answer = $this->save(['theme' => $name]);
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
    }

    /** @return array<string,array<string,mixed>> the block types as Settings and the editor read them, by slug */
    private function listed(): array
    {
        $this->container()->get(BlockTypeRepository::class)->resetSchemaMemo();
        $answer = $this->container()->get(BlockTypeController::class)->index(new Request());
        $rows = json_decode((string) $answer->getContent(), true)['data']['block_types'];
        return array_column($rows, null, 'slug');
    }

    /** @return array<string,mixed> */
    private function tile(): array
    {
        return $this->listed()['shop_tile'] ?? self::fail('shop_tile is not listed');
    }

    /** @return list<array<string,mixed>> what a switch could have written */
    private function rows(): array
    {
        $rows = [];
        foreach (['block_types', 'theme_blocks', 'theme_block_shapes'] as $table) {
            $rows[$table] = $this->connection()->table($table)->where('slug', '=', 'shop_tile')->get();
        }
        return $rows;
    }

    public function testHiddenAfterASwitchAndBackAfterSwitchingBackWithNoRowWritten(): void
    {
        $logright = $this->logright();
        self::assertTrue($this->tile()['offered']);
        $rows = $this->rows();

        $this->goLive($this->installed()->name);
        $tile = $this->tile();
        self::assertFalse($tile['offered']);
        self::assertTrue($tile['active']);
        self::assertSame($rows, $this->rows());

        // Going live again is a save that brings the theme's blocks (Task 13); the block itself is as it was.
        $this->goLive($logright);
        self::assertTrue($this->tile()['offered']);
        self::assertSame($rows['block_types'], $this->rows()['block_types']);
    }

    public function testATemplateInTheThemeEditorOffersItAgain(): void
    {
        $this->logright();
        $other = $this->installed()->name;
        $this->goLive($other);
        self::assertFalse($this->tile()['offered']);

        (new TemplateRepository($this->connection()))->save($other, 'blocks/shop_tile.twig', 'mine', null);
        self::assertTrue($this->tile()['offered']);
    }

    public function testASiteMadeBlockIsAlwaysOffered(): void
    {
        $this->container()->get(BlockTypeRepository::class)->create([
            'slug' => 'shop_tile', 'label' => 'Mine', 'schema' => [],
        ]);
        $this->goLive($this->installed()->name);
        $tile = $this->tile();
        self::assertTrue($tile['offered']);
        self::assertNull($tile['theme']);
    }

    public function testAThemeThatSharesOrDrawsAnotherThemesBlockOffersIt(): void
    {
        $this->logright();
        $sharing = $this->installed(GoingLiveTest::FILES)->name;
        $this->goLive($sharing);
        $tile = $this->tile();
        self::assertTrue($tile['offered']);
        self::assertSame('Logright', $tile['theme']['label']);

        $this->goLive($this->installed(self::TEMPLATE)->name);
        self::assertTrue($this->tile()['offered']);
    }

    public function testSettingsSaysWhichThemeItIsFromAndWhetherItWasChangedHere(): void
    {
        $logright = $this->logright();
        self::assertSame(['name' => $logright, 'label' => 'Logright', 'changed_here' => false], $this->tile()['theme']);

        $types = $this->container()->get(BlockTypeRepository::class);
        $row = $types->findBySlug('shop_tile');
        $types->updateSchema((string) $row['uuid'], $row['schema'], 'Our tile', $row['icon'], $row['description']);
        self::assertTrue($this->tile()['theme']['changed_here']);

        // Leaving the theme does not make it the site's, nor hide whose it is.
        $this->goLive($this->installed()->name);
        self::assertSame('Logright', $this->tile()['theme']['label']);
    }

    public function testTheBlocksOwnActiveSwitchStillWorks(): void
    {
        $this->logright();
        $controller = $this->container()->get(BlockTypeController::class);
        self::assertSame(200, $controller->deactivate('shop_tile')->getStatusCode());
        $tile = $this->tile();
        self::assertFalse($tile['active']);
        self::assertTrue($tile['offered']);

        $this->goLive($this->installed()->name);
        self::assertSame(200, $controller->activate('shop_tile')->getStatusCode());
        $tile = $this->tile();
        self::assertTrue($tile['active']);
        self::assertFalse($tile['offered']);
    }

    public function testEveryOtherBlockSaysItIsOfferedAndFromNoTheme(): void
    {
        $this->container()->get(BlockTypeRepository::class)->create([
            'slug' => 'site_card', 'label' => 'Card', 'schema' => [],
        ]);
        $this->logright();
        $this->goLive($this->installed()->name);
        self::assertArrayHasKey('site_card', $this->listed());
        foreach ($this->listed() as $slug => $row) {
            if ($slug === 'shop_tile') {
                continue;
            }
            self::assertTrue($row['offered'], $slug);
            self::assertNull($row['theme'], $slug);
        }
    }
}
