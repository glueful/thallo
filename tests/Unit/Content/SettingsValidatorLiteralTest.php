<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Content;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\StyleCapabilities;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Core\Content\Style\SettingsValidator;

/** Custom lengths on a block's style (custom values spec §1, §4, §4.1). */
final class SettingsValidatorLiteralTest extends TestCase
{
    private static function lit(int|float $number, string $unit): array
    {
        return ['type' => 'literal', 'number' => $number, 'unit' => $unit];
    }

    /** @return array{0: array<string,mixed>, 1: array<string,string>} */
    private static function validate(array $style, bool $literals = true): array
    {
        return (new SettingsValidator())->validate(['style' => $style], StyleCapabilities::all(), literals: $literals);
    }

    /** @return iterable<string, array{string, string, float}> */
    public static function bounds(): iterable
    {
        foreach (StyleSchema::LITERAL_PATHS as $path) {
            foreach ((array) StyleSchema::literalUnits($path) as $unit => ['min' => $min, 'max' => $max]) {
                yield "{$path} {$unit} min" => [$path, $unit, $min];
                yield "{$path} {$unit} max" => [$path, $unit, $max];
            }
        }
    }

    /** @dataProvider bounds */
    public function testAcceptsEachUnitAtItsBounds(string $path, string $unit, float $number): void
    {
        $def = StyleSchema::property($path);
        $value = self::lit($number, $unit);
        [$clean, $errors] = self::validate(self::nest($path, $def?->responsive ? ['base' => $value] : $value));
        self::assertSame([], $errors, $path);
        self::assertNotSame([], $clean);
    }

    public function testRejectsOutOfBounds(): void
    {
        [, $errors] = self::validate(['spacing' => ['padding' => ['top' => ['base' => self::lit(-1, 'px')]]]]);
        self::assertArrayHasKey('settings.style.spacing.padding.top.base', $errors);
        [, $errors] = self::validate(['layout' => ['min_height' => ['base' => self::lit(101, 'vh')]]]);
        self::assertArrayHasKey('settings.style.layout.min_height.base', $errors);
    }

    public function testRejectsAUnitThePropertyDoesNotTake(): void
    {
        [, $errors] = self::validate(['layout' => ['min_height' => ['base' => self::lit(50, '%')]]]);
        self::assertStringContainsString('px, rem, vh, svh, dvh', $errors['settings.style.layout.min_height.base']);
        [, $errors] = self::validate(['spacing' => ['padding' => ['top' => ['base' => self::lit(5, 'vw')]]]]);
        self::assertArrayHasKey('settings.style.spacing.padding.top.base', $errors);
    }

    public function testRejectsMalformedShapes(): void
    {
        foreach (
            [
            ['type' => 'literal', 'number' => '420', 'unit' => 'px'],
            ['type' => 'literal', 'value' => '420px'],
            ['type' => 'literal', 'number' => 4, 'unit' => 'px', 'extra' => true],
            ] as $bad
        ) {
            [, $errors] = self::validate(['spacing' => ['padding' => ['top' => ['base' => $bad]]]]);
            self::assertArrayHasKey('settings.style.spacing.padding.top.base', $errors);
        }
    }

    public function testNormalisesRoundingAndNegativeZero(): void
    {
        [$clean, $errors] = self::validate(['spacing' => [
            'padding' => ['top' => ['base' => self::lit(1.23456, 'rem')]],
            'margin' => ['top' => ['base' => self::lit(-0.0, 'px')]],
        ]]);
        self::assertSame([], $errors);
        self::assertSame(self::lit(1.235, 'rem'), $clean['style']['spacing']['padding']['top']['base']);
        self::assertSame(self::lit(0, 'px'), $clean['style']['spacing']['margin']['top']['base']);
    }

    public function testRejectsLiteralWithoutBlockContext(): void
    {
        [, $errors] = self::validate(['spacing' => ['padding' => ['top' => ['base' => self::lit(12, 'px')]]]], false);
        self::assertSame('custom values are for blocks', $errors['settings.style.spacing.padding.top.base']);
    }

    public function testAPathOutsideTheSpecStillRejectsLiteral(): void
    {
        [, $errors] = self::validate(['aside' => ['padding' => ['top' => ['base' => self::lit(12, 'px')]]]]);
        self::assertSame('expects a token', $errors['settings.style.aside.padding.top.base']);
    }

    public function testAResponsiveMapMixesKinds(): void
    {
        $map = ['base' => self::lit(420, 'px'), 'md' => ['type' => 'choice', 'value' => 'screen']];
        [$clean, $errors] = self::validate(['layout' => ['min_height' => $map]]);
        self::assertSame([], $errors);
        self::assertSame($map, $clean['style']['layout']['min_height']);
    }

    public function testANonResponsivePathTakesASingleLiteral(): void
    {
        [$clean, $errors] = self::validate(['radius' => self::lit(6, 'px')]);
        self::assertSame([], $errors);
        self::assertSame(self::lit(6, 'px'), $clean['style']['radius']);
    }

    /**
     * Letter spacing does not change with width: a custom value at a breakpoint is refused as its
     * presets are, and a bare one is kept (custom type values design, review focus 4).
     */
    public function testLetterSpacingRefusesABreakpointMap(): void
    {
        foreach ([['md' => self::lit(-1, 'px')], ['base' => self::lit(-0.02, 'em')]] as $map) {
            [, $errors] = self::validate(['typography' => ['letter_spacing' => $map]]);
            self::assertSame(['settings.style.typography.letter_spacing' => 'is not responsive'], $errors);
        }
        [$clean, $errors] = self::validate(['typography' => ['letter_spacing' => self::lit(-1, 'px')]]);
        self::assertSame([], $errors);
        self::assertSame(self::lit(-1, 'px'), $clean['style']['typography']['letter_spacing']);
    }

    /** @return array<string,mixed> */
    private static function nest(string $path, mixed $value): array
    {
        $out = $value;
        foreach (array_reverse(explode('.', $path)) as $key) {
            $out = [$key => $out];
        }
        return $out;
    }
}
