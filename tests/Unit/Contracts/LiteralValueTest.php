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

    public function testNegativeOnlyOnMargin(): void
    {
        self::assertNull(LiteralValue::check('spacing.margin.top', self::lit(-12, 'px'))[1]);
        self::assertNotNull(LiteralValue::check('spacing.padding.top', self::lit(-12, 'px'))[1]);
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
