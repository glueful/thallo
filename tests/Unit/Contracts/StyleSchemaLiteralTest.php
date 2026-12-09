<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Contracts;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Contracts\Style\ValueKind;
use Thallo\Contracts\Style\Vocabulary;

/** Custom style values (custom values spec §1–2): where `literal` is admitted, with which units. */
final class StyleSchemaLiteralTest extends TestCase
{
    private const PATHS = [
        'layout.min_height', 'width', 'layout.content_width',
        'spacing.padding.top', 'spacing.padding.right', 'spacing.padding.bottom', 'spacing.padding.left',
        'spacing.margin.top', 'spacing.margin.bottom', 'layout.gap.column', 'layout.gap.row', 'radius',
    ];

    public function testLiteralIsAdmittedOnExactlyTheSpecPaths(): void
    {
        foreach (StyleSchema::properties() as $path => $def) {
            self::assertSame(
                in_array($path, self::PATHS, true),
                $def->accepts(ValueKind::Literal),
                "{$path} literal admission",
            );
        }
        self::assertSame(self::PATHS, StyleSchema::LITERAL_PATHS);
    }

    public function testUnitsAndBoundsMatchTheSpec(): void
    {
        $r = static fn (float $min, float $max): array => ['min' => $min, 'max' => $max];
        self::assertEquals(
            ['px' => $r(0, 4000), 'rem' => $r(0, 250), 'vh' => $r(0, 100), 'svh' => $r(0, 100), 'dvh' => $r(0, 100)],
            StyleSchema::literalUnits('layout.min_height'),
        );
        $width = ['px' => $r(1, 4000), 'rem' => $r(1, 250), '%' => $r(1, 100), 'vw' => $r(1, 100)];
        self::assertEquals($width, StyleSchema::literalUnits('width'));
        self::assertEquals($width, StyleSchema::literalUnits('layout.content_width'));
        $space = ['px' => $r(0, 1000), 'rem' => $r(0, 60), 'em' => $r(0, 60)];
        foreach (['top', 'right', 'bottom', 'left'] as $side) {
            self::assertEquals($space, StyleSchema::literalUnits("spacing.padding.{$side}"));
        }
        self::assertEquals($space, StyleSchema::literalUnits('layout.gap.column'));
        self::assertEquals($space, StyleSchema::literalUnits('layout.gap.row'));
        $margin = ['px' => $r(-1000, 1000), 'rem' => $r(-60, 60), 'em' => $r(-60, 60)];
        self::assertEquals($margin, StyleSchema::literalUnits('spacing.margin.top'));
        self::assertEquals($margin, StyleSchema::literalUnits('spacing.margin.bottom'));
        self::assertEquals(
            ['px' => $r(0, 1000), 'rem' => $r(0, 60), '%' => $r(0, 50)],
            StyleSchema::literalUnits('radius'),
        );
        foreach (['aside.padding.top', 'marker.padding', 'marker.radius', 'layout.gutter', 'feature.gap'] as $path) {
            self::assertNull(StyleSchema::literalUnits($path), $path);
        }
    }

    public function testCustomIsNeverATokenOrChoiceValue(): void
    {
        foreach (StyleSchema::properties() as $path => $def) {
            self::assertNotContains('custom', $def->choices ?? [], $path);
        }
        foreach (Vocabulary::all() as $token) {
            self::assertFalse(str_ends_with($token, '.custom'), $token);
        }
    }

    public function testVersionIs24(): void
    {
        self::assertSame(24, StyleSchema::VERSION);
    }
}
