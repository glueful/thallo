<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Content;

use Thallo\Core\Content\Blocks\StarterBlockTypeSeeder;
use Thallo\Core\Content\Http\Controllers\StyleClassController;
use Thallo\Core\Content\Layouts\LayoutValidator;
use Thallo\Core\Content\Regions\RegionValidator;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Content\Schema\ContentTypeSchema;
use Thallo\Core\Content\Validation\FieldValidator;
use Thallo\Core\Content\Validation\ValidationException;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;

/**
 * Custom lengths are for blocks (custom style values spec §4, §4.1): every block write path admits
 * a valid one and refuses an invalid one; a page style, a region's frame and a layout's frame
 * refuse one outright, while a block placed inside them takes it.
 */
final class CustomStyleValueWritePathsTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    private const PADDING = ['spacing' => ['padding' => ['top' => ['base' => [
        'type' => 'literal', 'number' => 18, 'unit' => 'px',
    ]]]]];
    private const BAD_PADDING = ['spacing' => ['padding' => ['top' => ['base' => [
        'type' => 'literal', 'number' => 18, 'unit' => 'vw',
    ]]]]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->container()->get(StarterBlockTypeSeeder::class)->seedMissing();
        $this->syncBlockStyleDeclarations();
    }

    /** @return array<string,mixed> */
    private static function band(array $style, string $id = 'cont00000001'): array
    {
        return ['id' => $id, 'type' => 'container', 'data' => ['content' => []], 'settings' => ['style' => $style]];
    }

    private function fields(): FieldValidator
    {
        return $this->container()->get(FieldValidator::class);
    }

    /** @return array<string,string> */
    private static function errorsOf(callable $write): array
    {
        try {
            $write();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        return [];
    }

    public function testABlockOnAnEntryTakesAValidLiteralAndRefusesAnInvalidOne(): void
    {
        $schema = ContentTypeSchema::fromArray([['name' => 'body', 'type' => 'blocks']]);
        $clean = $this->fields()->validate($schema, ['body' => [self::band(self::PADDING)]]);
        self::assertSame(self::PADDING, $clean['body'][0]['settings']['style']);

        $bad = ['body' => [self::band(self::BAD_PADDING)]];
        $errors = self::errorsOf(fn () => $this->fields()->validate($schema, $bad));
        self::assertArrayHasKey('body.0.settings.style.spacing.padding.top.base', $errors);
    }

    public function testAPageStyleRefusesALiteralWhileItsBlocksTakeOne(): void
    {
        $schema = ContentTypeSchema::fromArray([
            ['name' => 'title', 'type' => 'string'],
            ['name' => 'body', 'type' => 'blocks'],
        ]);
        $errors = self::errorsOf(fn () => $this->fields()->validate(
            $schema,
            ['title' => 'T', '_presentation' => ['style' => self::PADDING]],
        ));
        self::assertNotSame([], $errors);
        self::assertStringContainsString('custom values are for blocks', implode(' ', $errors));

        $clean = $this->fields()->validate($schema, ['title' => 'T', 'body' => [self::band(self::PADDING)]]);
        self::assertSame(self::PADDING, $clean['body'][0]['settings']['style']);
    }

    public function testARegionFrameRefusesALiteralWhileABlockInsideTheRegionTakesOne(): void
    {
        $regions = $this->container()->get(RegionValidator::class);
        $errors = self::errorsOf(fn () => $regions->validate('header', [], ['style' => self::PADDING]));
        self::assertSame('custom values are for blocks', $errors['settings.style.spacing.padding.top.base'] ?? null);

        $clean = $regions->validate('header', [self::band(self::PADDING, 'regionblock1')], []);
        self::assertSame(self::PADDING, $clean['blocks'][0]['settings']['style']);
    }

    public function testALayoutFrameRefusesALiteralWhileABlockInsideTheLayoutTakesOne(): void
    {
        $this->container()->get(ContentTypeRepository::class)->create([
            'slug' => 'post', 'name' => 'Posts', 'public_delivery' => true, 'schema' => [
                ['name' => 'title', 'type' => 'string', 'required' => true],
                ['name' => 'body', 'type' => 'blocks'],
            ],
        ]);
        $layouts = $this->container()->get(LayoutValidator::class);
        $content = ['id' => 'lay000000000', 'type' => 'entry_content', 'data' => ['field' => 'body'], 'settings' => []];
        $errors = self::errorsOf(fn () => $layouts->validate('entry', 'post', [$content], ['style' => self::PADDING]));
        self::assertSame('custom values are for blocks', $errors['settings.style.spacing.padding.top.base'] ?? null);

        $clean = $layouts->validate('entry', 'post', [$content, self::band(self::PADDING, 'lay000000001')], []);
        self::assertSame(self::PADDING, $clean['blocks'][1]['settings']['style']);
    }

    public function testAStyleClassTakesALiteral(): void
    {
        $controller = $this->container()->get(StyleClassController::class);
        $style = new \ReflectionMethod($controller, 'style');
        [$clean, $errors] = $style->invoke($controller, self::PADDING);
        self::assertSame([], $errors);
        self::assertSame(self::PADDING, $clean);

        [, $errors] = $style->invoke($controller, self::BAD_PADDING);
        self::assertArrayHasKey('style.spacing.padding.top.base', $errors);
    }
}
