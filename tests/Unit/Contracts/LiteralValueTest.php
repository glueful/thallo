<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Contracts;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\LiteralValue;

/** One rule set for a custom length, on write and on read (custom values spec §1, §4). */
final class LiteralValueTest extends TestCase
{
    private static function lit(float|int $number, string $unit): array
    {
        return ['type' => 'literal', 'number' => $number, 'unit' => $unit];
    }

    public function testAUnitValidOnOnePropertyIsInvalidOnAnother(): void
    {
        self::assertNull(LiteralValue::check('width', self::lit(50, '%'))[1]);
        self::assertNotNull(LiteralValue::check('spacing.padding.top', self::lit(50, '%'))[1]);
    }

    public function testNegativeOnlyOnMarginAndLetterSpacing(): void
    {
        self::assertNull(LiteralValue::check('spacing.margin.top', self::lit(-12, 'px'))[1]);
        self::assertNull(LiteralValue::check('typography.letter_spacing', self::lit(-1, 'px'))[1]);
        self::assertNotNull(LiteralValue::check('spacing.padding.top', self::lit(-12, 'px'))[1]);
        self::assertNotNull(LiteralValue::check('typography.size', self::lit(-12, 'px'))[1]);
    }

    public function testUnitlessLineHeight(): void
    {
        [$value, $error] = LiteralValue::check('typography.line_height', self::lit(1.4, ''));
        self::assertNull($error);
        self::assertSame(self::lit(1.4, ''), $value);
        self::assertSame('1.4', LiteralValue::css($value));
    }

    public function testUnitlessOnlyOnLineHeight(): void
    {
        self::assertSame(
            'a custom font size takes one of: px, rem, em',
            LiteralValue::check('typography.size', self::lit(18, ''))[1],
        );
    }

    public function testUnitlessRangeMessage(): void
    {
        self::assertSame(
            'a custom line height must be between 0.5 and 5',
            LiteralValue::check('typography.line_height', self::lit(6, ''))[1],
        );
    }

    public function testLineHeightUnitList(): void
    {
        self::assertSame(
            'a custom line height takes one of: a plain number, px, rem',
            LiteralValue::check('typography.line_height', self::lit(120, '%'))[1],
        );
    }

    public function testNegativeLetterSpacing(): void
    {
        $tight = LiteralValue::check('typography.letter_spacing', self::lit(-0.02, 'em'))[0];
        self::assertSame(self::lit(-0.02, 'em'), $tight);
        self::assertSame(self::lit(-1, 'px'), LiteralValue::check('typography.letter_spacing', self::lit(-1, 'px'))[0]);
        self::assertSame(
            'a custom letter spacing must be between -0.5 and 1 em',
            LiteralValue::check('typography.letter_spacing', self::lit(-0.6, 'em'))[1],
        );
    }

    public function testMarkerSize(): void
    {
        self::assertSame(self::lit(2, 'em'), LiteralValue::check('marker.size', self::lit(2, 'em'))[0]);
        self::assertSame(
            'a custom marker size must be between 0.1 and 25 rem',
            LiteralValue::check('marker.size', self::lit(0.05, 'rem'))[1],
        );
    }

    public function testAPathThatNeverAdmittedLiteralRefusesIt(): void
    {
        self::assertNotNull(LiteralValue::check('aside.padding.top', self::lit(12, 'px'))[1]);
    }

    public function testNormalisation(): void
    {
        $rounded = LiteralValue::check('spacing.padding.top', self::lit(1.23456, 'rem'))[0];
        self::assertSame(self::lit(1.235, 'rem'), $rounded);
        self::assertSame(self::lit(0, 'px'), LiteralValue::check('spacing.margin.top', self::lit(-0.0, 'px'))[0]);
        self::assertSame(self::lit(420, 'px'), LiteralValue::check('layout.min_height', self::lit(420, 'px'))[0]);
    }

    public function testAUnitOrRangeRefusalNamesTheSetting(): void
    {
        self::assertSame(
            'a custom minimum height takes one of: px, rem, vh, svh, dvh',
            LiteralValue::check('layout.min_height', self::lit(4, 'pt'))[1],
        );
        self::assertSame(
            'a custom top padding must be between 0 and 1000 px',
            LiteralValue::check('spacing.padding.top', self::lit(1001, 'px'))[1],
        );
        self::assertSame(
            'a custom corner radius must be between 0 and 50 %',
            LiteralValue::check('radius', self::lit(60, '%'))[1],
        );
        self::assertSame(
            'a custom row gap takes one of: px, rem, em',
            LiteralValue::check('layout.gap.row', self::lit(4, 'vw'))[1],
        );
    }

    /** @return iterable<string, array{mixed}> */
    public static function malformed(): iterable
    {
        yield 'string number' => [['type' => 'literal', 'number' => '420', 'unit' => 'px']];
        yield 'combined value' => [['type' => 'literal', 'value' => '420px']];
        yield 'extra key' => [['type' => 'literal', 'number' => 4, 'unit' => 'px', 'x' => 1]];
        yield 'unknown unit' => [['type' => 'literal', 'number' => 4, 'unit' => 'pt']];
        yield 'upper-case unit' => [['type' => 'literal', 'number' => 4, 'unit' => 'PX']];
        yield 'nan' => [['type' => 'literal', 'number' => NAN, 'unit' => 'px']];
        yield 'inf' => [['type' => 'literal', 'number' => INF, 'unit' => 'px']];
        yield 'out of bounds' => [['type' => 'literal', 'number' => 1001, 'unit' => 'px']];
        yield 'not a literal' => [['type' => 'token', 'value' => 'spacing.lg']];
        yield 'not an array' => ['12px'];
    }

    /** @dataProvider malformed */
    public function testMalformedIsRefusedWithAMessage(mixed $value): void
    {
        [$clean, $error] = LiteralValue::check('spacing.padding.top', $value);
        self::assertNull($clean);
        self::assertIsString($error);
    }
}
