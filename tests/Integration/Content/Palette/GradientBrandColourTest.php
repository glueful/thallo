<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Content\Palette;

use Thallo\Core\Content\Palette\ColorTokenWalker;
use Thallo\Core\Content\Schema\ContentTypeSchema;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;

/**
 * Gradient backgrounds spec: a brand colour used as Fade to counts as a use, and Replace rewrites
 * it. Usage, normalisation and Replace all find colours through ColorTokenWalker (custom palette
 * spec §4.1, §4.5), so these drive it as they do, on a block, a part and a style class.
 */
final class GradientBrandColourTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->syncBlockStyleDeclarations();
    }

    private static function tok(string $v): array
    {
        return ['type' => 'token', 'value' => $v];
    }

    private function walker(): ColorTokenWalker
    {
        return $this->container()->get(ColorTokenWalker::class);
    }

    /** @return array<string,mixed> */
    private static function doc(): array
    {
        return ['body' => [[
            'id' => 'cont00000001', 'type' => 'container', 'data' => ['content' => []],
            'settings' => ['style' => ['gradient' => ['to' => self::tok('color.brand-2')]]],
        ]]];
    }

    private static function schema(): ContentTypeSchema
    {
        return ContentTypeSchema::fromArray([['name' => 'body', 'type' => 'blocks']]);
    }

    public function testUsageCountsFadeTo(): void
    {
        self::assertSame(
            ['cont00000001:settings.style.gradient.to' => 'color.brand-2'],
            $this->walker()->tokens(ColorTokenWalker::KIND_ENTRY, self::doc(), self::schema()),
        );
        self::assertTrue($this->walker()->hasBrand(ColorTokenWalker::KIND_ENTRY, self::doc(), self::schema()));
        self::assertSame(
            ['style.gradient.to' => 'color.brand-2'],
            $this->walker()->tokens(
                ColorTokenWalker::KIND_CLASS,
                ['style' => ['gradient' => ['to' => self::tok('color.brand-2')]]],
            ),
        );
    }

    public function testReplaceRewritesFadeTo(): void
    {
        $out = $this->walker()->map(
            ColorTokenWalker::KIND_ENTRY,
            self::doc(),
            static fn (string $loc, string $token): ?string => $token === 'color.brand-2' ? 'color.brand-3' : null,
            self::schema(),
        );
        self::assertSame(self::tok('color.brand-3'), $out['body'][0]['settings']['style']['gradient']['to']);
    }

    public function testReplaceRewritesAnOverlaysFadeTo(): void
    {
        // Overlay control spec, Part 2: Fade to is a colour token like every other.
        $doc = ['body' => [[
            'id' => 'cont00000002', 'type' => 'container', 'data' => ['content' => []],
            'settings' => ['style' => ['overlay' => ['to' => self::tok('color.brand-2')]]],
        ]]];
        self::assertSame(
            ['cont00000002:settings.style.overlay.to' => 'color.brand-2'],
            $this->walker()->tokens(ColorTokenWalker::KIND_ENTRY, $doc, self::schema()),
        );
        $out = $this->walker()->map(
            ColorTokenWalker::KIND_ENTRY,
            $doc,
            static fn (string $loc, string $token): ?string => $token === 'color.brand-2' ? 'color.brand-3' : null,
            self::schema(),
        );
        self::assertSame(self::tok('color.brand-3'), $out['body'][0]['settings']['style']['overlay']['to']);
    }
}
