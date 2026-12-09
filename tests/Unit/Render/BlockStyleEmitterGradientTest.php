<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\BrandSlot;
use Thallo\Contracts\Style\Palette;
use Thallo\Contracts\Style\StyleTargets;
use Thallo\Render\Style\BlockStyleEmitter;
use Thallo\Render\Style\ElementStyle;

/**
 * Gradient backgrounds spec: each style source reports the gradient settings it states — after
 * palette resolution, within the target's capabilities — and draws none of them; the element's
 * sources are combined before anything is decided (GradientComposer).
 */
final class BlockStyleEmitterGradientTest extends TestCase
{
    private static function tok(string $v): array
    {
        return ['type' => 'token', 'value' => $v];
    }

    private static function lit(int|float $n, string $unit): array
    {
        return ['type' => 'literal', 'number' => $n, 'unit' => $unit];
    }

    private static function targets(): StyleTargets
    {
        return StyleTargets::fromDeclaration(StyleTargets::root('box', ['colors', 'backdrop', 'hover']));
    }

    /** Brand 2 configured, brand 1 not. */
    private static function palette(): Palette
    {
        return new Palette(brands: [1 => null, 2 => new BrandSlot('Noir', '#11100f'), 3 => null]);
    }

    /** @param list<array{id: string, style: array<string,mixed>}> $classes */
    private static function element(
        array $settings,
        array $classes = [],
        string $target = 'root',
        ?StyleTargets $targets = null,
    ): ElementStyle {
        return (new BlockStyleEmitter())->elementFor(
            $settings,
            $targets ?? self::targets(),
            $target,
            $classes,
            null,
            self::palette(),
        );
    }

    public function testASourceReportsItsGradientSettings(): void
    {
        $el = self::element(['style' => ['gradient' => [
            'to' => self::tok('color.accent'),
            'direction' => self::lit(45, 'deg'),
            'from_opacity' => self::lit(30, '%'),
        ]]]);
        self::assertSame([
            'gradient.to' => self::tok('color.accent'),
            'gradient.from_opacity' => self::lit(30, '%'),
            'gradient.direction' => self::lit(45, 'deg'),
        ], $el->gradient);
        foreach ($el->classes as $class) {
            self::assertDoesNotMatchRegularExpression('/^t-g(to|dir)-/', $class);
        }
        self::assertSame([], array_filter(
            array_keys($el->variables),
            static fn (string $v): bool => str_starts_with($v, '--t-custom-g'),
        ));
    }

    public function testAResetIsReported(): void
    {
        $classes = [['id' => 'c1', 'style' => ['gradient' => ['to' => self::tok('color.accent')]]]];
        $el = self::element(['classes' => ['c1'], 'style' => ['gradient' => ['to' => ['type' => 'reset']]]], $classes);
        self::assertArrayHasKey('gradient.to', $el->gradient);
        self::assertNull($el->gradient['gradient.to']);
    }

    public function testCompositionIsPerSettingWithinOneSource(): void
    {
        $radial = ['type' => 'choice', 'value' => 'radial'];
        $classes = [['id' => 'c1', 'style' => ['gradient' => ['direction' => $radial]]]];
        $own = ['gradient' => ['to' => self::tok('color.brand-2')]];
        $el = self::element(['classes' => ['c1'], 'style' => $own], $classes);
        self::assertSame(self::tok('color.brand-2'), $el->gradient['gradient.to'] ?? null);
        self::assertSame(['type' => 'choice', 'value' => 'radial'], $el->gradient['gradient.direction'] ?? null);
    }

    public function testAnUnavailableFadeToFallsThroughToALowerLayer(): void
    {
        $classes = [['id' => 'c1', 'style' => ['gradient' => ['to' => self::tok('color.accent')]]]];
        $settings = ['classes' => ['c1'], 'style' => ['gradient' => ['to' => self::tok('color.brand-1')]]];
        $gradient = self::element($settings, $classes)->gradient;
        self::assertSame(self::tok('color.accent'), $gradient['gradient.to'] ?? null);
        $alone = self::element(['style' => ['gradient' => ['to' => self::tok('color.brand-1')]]]);
        self::assertArrayNotHasKey('gradient.to', $alone->gradient);
    }

    public function testOnlyTheTargetsCapabilitiesResolve(): void
    {
        $targets = StyleTargets::fromDeclaration([
            'targets' => ['root' => ['kind' => 'box'], 'title' => ['kind' => 'text']],
            'map' => ['colors' => 'root', 'typography' => 'title'],
        ]);
        $radial = ['type' => 'choice', 'value' => 'radial'];
        $classes = [['id' => 'c1', 'style' => ['gradient' => ['direction' => $radial]]]];
        $settings = ['classes' => ['c1'], 'style' => ['gradient' => ['to' => self::tok('color.accent')]]];
        self::assertSame([], self::element($settings, $classes, 'title', $targets)->gradient);
        self::assertSame(
            ['gradient.to' => self::tok('color.accent'), 'gradient.direction' => $radial],
            self::element($settings, $classes, 'root', $targets)->gradient,
        );
    }

    public function testStyleClassesReportsNothing(): void
    {
        $settings = ['style' => [
            'colors' => ['surface' => self::tok('color.surface')],
            'gradient' => ['to' => self::tok('color.accent'), 'direction' => ['type' => 'choice', 'value' => 'down']],
        ]];
        $classes = (new BlockStyleEmitter())->classesFor($settings, self::targets(), 'root');
        self::assertSame(['t-bg-surface'], $classes);
    }

    public function testOpacityClassesAreMarked(): void
    {
        $el = self::element(['style' => ['colors' => ['surface_opacity' => ['type' => 'choice', 'value' => '50']]]]);
        self::assertSame(['t-bgo-50'], $el->opacityClasses);
        self::assertContains('t-bgo-50', $el->classes);
    }
}
