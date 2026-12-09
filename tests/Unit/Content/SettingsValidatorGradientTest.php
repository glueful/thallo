<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Content;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\StyleCapabilities;
use Thallo\Core\Content\Style\SettingsValidator;

/** Gradient backgrounds spec: what a block's style takes, and where the group is refused. */
final class SettingsValidatorGradientTest extends TestCase
{
    private static function lit(int|float $number, string $unit): array
    {
        return ['type' => 'literal', 'number' => $number, 'unit' => $unit];
    }

    private static function token(string $value): array
    {
        return ['type' => 'token', 'value' => $value];
    }

    /** @return array{0: array<string,mixed>, 1: array<string,string>} */
    private static function validate(array $style, bool $literals = true): array
    {
        return (new SettingsValidator())->validate(['style' => $style], StyleCapabilities::all(), literals: $literals);
    }

    public function testABlockTakesAWholeGradient(): void
    {
        $style = [
            'colors' => ['surface' => self::token('color.brand-1')],
            'gradient' => [
                'to' => self::token('color.transparent'),
                'from_opacity' => self::lit(30, '%'),
                'direction' => self::lit(135, 'deg'),
                'from_stop' => self::lit(20, '%'),
                'to_stop' => self::lit(70, '%'),
            ],
        ];
        [$clean, $errors] = self::validate($style);
        self::assertSame([], $errors);
        self::assertSame($style['gradient'], $clean['style']['gradient']);
    }

    public function testFramesRefuseEveryGradientPath(): void
    {
        [, $errors] = self::validate(['gradient' => [
            'to' => self::token('color.accent'),
            'direction' => ['type' => 'choice', 'value' => 'down'],
        ]], false);
        self::assertSame('custom values are for blocks', $errors['settings.style.gradient.to'] ?? null);
        self::assertSame('custom values are for blocks', $errors['settings.style.gradient.direction'] ?? null);
    }

    public function testStopOrderIsCheckedPerRecordOnly(): void
    {
        [$clean, $errors] = self::validate(['gradient' => [
            'from_stop' => self::lit(80, '%'), 'to_stop' => self::lit(20, '%'),
        ]]);
        self::assertSame('must not be before the blend start', $errors['settings.style.gradient.to_stop'] ?? null);
        self::assertArrayNotHasKey('to_stop', $clean['style']['gradient'] ?? []);

        [, $errors] = self::validate(['gradient' => ['from_stop' => self::lit(80, '%')]]);
        self::assertSame([], $errors);
        [, $errors] = self::validate(['gradient' => ['to_stop' => self::lit(20, '%')]]);
        self::assertSame([], $errors);
        [, $errors] = self::validate(['gradient' => [
            'from_stop' => self::lit(40, '%'), 'to_stop' => self::lit(40, '%'),
        ]]);
        self::assertSame([], $errors);
    }

    public function testGradientRefusalsNameTheSetting(): void
    {
        [, $errors] = self::validate(['gradient' => ['from_opacity' => self::lit(150, '%')]]);
        self::assertStringContainsString('from opacity', $errors['settings.style.gradient.from_opacity'] ?? '');
        [, $errors] = self::validate(['gradient' => ['direction' => self::lit(90, '%')]]);
        self::assertStringContainsString('takes one of: deg', $errors['settings.style.gradient.direction'] ?? '');
    }

    public function testGradientIsNotPerScreenSize(): void
    {
        [, $errors] = self::validate(['gradient' => ['to' => ['base' => self::token('color.accent')]]]);
        self::assertArrayHasKey('settings.style.gradient.to', $errors);
    }
}
