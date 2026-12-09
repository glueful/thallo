<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Render\Style\ElementStyle;
use Thallo\Render\Style\GradientComposer;

/**
 * Gradient backgrounds spec: an element's style sources are combined per setting — the highest
 * source that states one wins, a reset included — and only then is it decided whether a gradient
 * draws, in which direction, and whether Background Opacity's class steps aside.
 */
final class GradientComposerTest extends TestCase
{
    private static function tok(string $v): array
    {
        return ['type' => 'token', 'value' => $v];
    }

    private static function lit(int|float $n, string $unit): array
    {
        return ['type' => 'literal', 'number' => $n, 'unit' => $unit];
    }

    private static function choice(string $v): array
    {
        return ['type' => 'choice', 'value' => $v];
    }

    /** @param array<string, array<string,mixed>|null> $gradient */
    private static function source(array $gradient, array $classes = [], array $opacity = []): ElementStyle
    {
        return new ElementStyle([...$classes, ...$opacity], [], [], $gradient, $opacity);
    }

    public function testOneSourceDraws(): void
    {
        $out = GradientComposer::compose([self::source(
            ['gradient.to' => self::tok('color.accent'), 'gradient.direction' => self::lit(45, 'deg')],
            ['thallo-x'],
        )]);
        self::assertSame(['thallo-x', 't-gto-accent', 't-gdir-custom'], $out->classes);
        self::assertSame(['--t-custom-gdir' => '45deg'], $out->variables);
    }

    public function testTheOpacitiesAndStopsBecomeVariables(): void
    {
        $out = GradientComposer::compose([self::source([
            'gradient.to' => self::tok('color.transparent'),
            'gradient.from_opacity' => self::lit(30, '%'),
            'gradient.to_opacity' => self::lit(0, '%'),
            'gradient.from_stop' => self::lit(40, '%'),
            'gradient.to_stop' => self::lit(40, '%'),
        ])]);
        self::assertSame(['t-gto-transparent', 't-gdir-down'], $out->classes);
        self::assertSame([
            '--t-custom-gfop' => '30%', '--t-custom-gtop' => '0%', '--t-custom-gfs' => '40%', '--t-custom-gts' => '40%',
        ], $out->variables);
    }

    public function testNoDirectionDrawsDown(): void
    {
        $out = GradientComposer::compose([self::source(['gradient.to' => self::tok('color.accent')])]);
        self::assertSame(['t-gto-accent', 't-gdir-down'], $out->classes);
    }

    public function testWithoutFadeToNothingDraws(): void
    {
        $out = GradientComposer::compose([self::source(
            ['gradient.direction' => self::choice('radial'), 'gradient.from_stop' => self::lit(20, '%')],
            ['t-bg-surface'],
            ['t-bgo-50'],
        )]);
        self::assertSame(['t-bg-surface', 't-bgo-50'], $out->classes);
        self::assertSame([], $out->variables);
    }

    public function testActiveDropsOpacityFromEverySource(): void
    {
        $out = GradientComposer::compose([
            self::source([], ['t-bg-surface'], ['t-bgo-50']),
            self::source(['gradient.to' => self::tok('color.accent')]),
        ]);
        self::assertSame(['t-bg-surface', 't-gto-accent', 't-gdir-down'], $out->classes);
    }

    public function testHigherSourceOverridesOnlyWhatItStates(): void
    {
        $out = GradientComposer::compose([
            self::source(['gradient.to' => self::tok('color.accent'), 'gradient.direction' => self::choice('radial')]),
            self::source(['gradient.to' => self::tok('color.brand-2')]),
        ]);
        self::assertSame(['t-gto-brand-2', 't-gdir-radial'], $out->classes);
    }

    public function testHigherSourceResetTurnsItOff(): void
    {
        $out = GradientComposer::compose([
            self::source(
                ['gradient.to' => self::tok('color.accent'), 'gradient.direction' => self::choice('radial')],
                [],
                ['t-bgo-50'],
            ),
            self::source(['gradient.to' => null]),
        ]);
        self::assertSame(['t-bgo-50'], $out->classes);
    }

    public function testHigherSourceUnavailableColourFallsThrough(): void
    {
        // The higher source's brand colour was stripped before it reported: it states nothing.
        $out = GradientComposer::compose([
            self::source(['gradient.to' => self::tok('color.accent'), 'gradient.direction' => self::choice('radial')]),
            self::source([]),
        ]);
        self::assertSame(['t-gto-accent', 't-gdir-radial'], $out->classes);
    }

    public function testVariablesAndAttributesOfTheSourcesAreKept(): void
    {
        $a = new ElementStyle(['t-custom-pt'], ['--t-custom-pt' => '12px'], ['id' => 'x']);
        $out = GradientComposer::compose([$a, self::source(['gradient.to' => self::tok('color.accent')])]);
        self::assertSame(['--t-custom-pt' => '12px'], $out->variables);
    }
}
