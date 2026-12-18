<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksUpkeep;

use Thallo\Core\Tests\Integration\ThemeBlocksLive\ChangesOfTheme;
use Thallo\Core\Tests\Integration\ThemeBlocksLive\GoingLiveTest;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\ThemeBlocks\ThemeBlockOffer;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Http\Controllers\BlockTypeController;
use Thallo\Core\Content\Http\DTOs\FieldDefinitionData;
use Thallo\Core\Content\Http\DTOs\UpdateBlockTypeData;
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

    /** A block with a field, as a theme writes it: only the keys it needs. */
    private const WITH_FIELD = self::TEMPLATE + [
        'blocks/shop_tile.json' => '{"format":1,"label":"Shop tile","fields":[{"name":"title","type":"string"}]}',
    ];

    protected function tearDown(): void
    {
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    /**
     * The theme that brings the block, titled Logright, made live by a save on the Appearance page.
     *
     * @param array<string,string> $files
     */
    private function logright(array $files = GoingLiveTest::FILES): string
    {
        $name = $this->installed($files, ['title' => 'Logright'])->name;
        $this->goLive($name);
        return $name;
    }

    private function goLive(string $name): void
    {
        $answer = $this->save(['theme' => $name]);
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getContent());
    }

    /** @param array<string,mixed> $with by the parameter's name */
    private function controllerWith(array $with): BlockTypeController
    {
        $arguments = [];
        foreach ((new \ReflectionMethod(BlockTypeController::class, '__construct'))->getParameters() as $parameter) {
            $type = (string) $parameter->getType()?->getName();
            $arguments[$parameter->getName()] = array_key_exists($parameter->getName(), $with)
                ? $with[$parameter->getName()]
                : $this->container()->get($type);
        }
        return new BlockTypeController(...$arguments);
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

    public function testABlockTheSiteMadeAfterDeletingTheThemesStaysTheSites(): void
    {
        $logright = $this->logright();
        $controller = $this->container()->get(BlockTypeController::class);
        self::assertSame(200, $controller->destroy(new Request(), 'shop_tile')->getStatusCode());
        $this->container()->get(BlockTypeRepository::class)->create([
            'slug' => 'shop_tile', 'label' => 'Shop tile', 'schema' => [],
        ]);
        $this->goLive($this->installed()->name);
        $this->goLive($logright); // shares the site's block, as the site defined it

        $this->goLive($this->installed()->name);
        $tile = $this->tile();
        self::assertNull($tile['theme']);
        self::assertTrue($tile['offered']);
    }

    public function testPuttingBackWhatTheThemeSetIsNotAChange(): void
    {
        $this->logright(self::WITH_FIELD);
        $controller = $this->container()->get(BlockTypeController::class);
        $save = fn (string $label) => $controller->update(
            new UpdateBlockTypeData($label, schema: [new FieldDefinitionData('title', 'string')]),
            new Request(),
            'shop_tile',
        );
        $changed = json_decode((string) $save('Our tile')->getContent(), true)['data']['block_type'];
        self::assertTrue($changed['theme']['changed_here']);
        $back = json_decode((string) $save('Shop tile')->getContent(), true)['data']['block_type'];
        self::assertFalse($back['theme']['changed_here']);
        self::assertTrue($back['offered']);
        self::assertFalse($this->tile()['theme']['changed_here']);
    }

    public function testACheckThatFailsHidesNothing(): void
    {
        $this->logright();
        $this->goLive($this->installed()->name);
        $failing = new class implements ThemeBlockOffer {
            public function isDrawn(string $slug): bool
            {
                throw new \RuntimeException('the themes folder cannot be read');
            }

            public function drawnAmong(array $slugs): array
            {
                throw new \RuntimeException('the themes folder cannot be read');
            }

            public function themeLabel(string $theme): string
            {
                throw new \RuntimeException('the themes folder cannot be read');
            }
        };
        $answer = $this->controllerWith(['offer' => $failing])->index(new Request());
        $rows = json_decode((string) $answer->getContent(), true);
        $tile = array_column($rows['data']['block_types'], null, 'slug')['shop_tile'];
        self::assertTrue($tile['offered']);
        self::assertSame($tile['theme']['name'], $tile['theme']['label']);
    }

    public function testWithoutTheRenderPackEveryBlockIsOffered(): void
    {
        $this->logright();
        $this->goLive($this->installed()->name);
        $plain = $this->controllerWith(['offer' => null]);
        $rows = json_decode((string) $plain->index(new Request())->getContent(), true)['data']['block_types'];
        $tile = array_column($rows, null, 'slug')['shop_tile'];
        self::assertTrue($tile['offered']);
        self::assertSame('shop_tile', $tile['slug']);
    }

    public function testClearingADefaultOfFalseIsAChangeAndOneBlockSaysWhoseItIs(): void
    {
        $this->logright(self::TEMPLATE + [
            'blocks/shop_tile.json' => '{"format":1,"label":"Shop tile","fields":'
                . '[{"name":"on","type":"boolean","required":true,"default":false}]}',
        ]);
        $controller = $this->container()->get(BlockTypeController::class);
        $shown = json_decode((string) $controller->show(new Request(), 'shop_tile')->getContent(), true);
        self::assertSame('Logright', $shown['data']['block_type']['theme']['label']);
        self::assertFalse($shown['data']['block_type']['theme']['changed_here']);
        self::assertTrue($shown['data']['block_type']['offered']);

        $answer = $controller->update(
            new UpdateBlockTypeData('Shop tile', schema: [new FieldDefinitionData('on', 'boolean', required: true)]),
            new Request(),
            'shop_tile',
        );
        $saved = json_decode((string) $answer->getContent(), true)['data']['block_type'];
        self::assertTrue($saved['theme']['changed_here']);
    }
}
