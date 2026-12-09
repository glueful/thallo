<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\StyleTargets;
use Thallo\Render\Style\BlockStyleEmitter;
use Thallo\Render\Style\ElementStyle;
use Thallo\Render\Style\PageStyle;

/**
 * Custom lengths (custom style values spec §3.3–3.5, §4): one resolution yields an element's
 * classes and its variables; every path but `elementFor()` strips literals before resolving.
 */
final class BlockStyleEmitterLiteralTest extends TestCase
{
    private static function lit(int|float $number, string $unit): array
    {
        return ['type' => 'literal', 'number' => $number, 'unit' => $unit];
    }

    private static function targets(): StyleTargets
    {
        return StyleTargets::fromDeclaration([
            'targets' => ['root' => ['kind' => 'stack'], 'control' => ['kind' => 'box']],
            'map' => [
                'spacing' => 'root', 'layout.min_height' => 'root', 'width' => 'root', 'radius' => 'control',
                'advanced.anchor' => 'root',
            ],
        ]);
    }

    /** @param list<array{id: string, style: array<string,mixed>}> $classes */
    private static function element(
        array $settings,
        ?StyleTargets $targets = null,
        string $target = 'root',
        array $classes = [],
    ): ElementStyle {
        return (new BlockStyleEmitter())->elementFor($settings, $targets ?? self::targets(), $target, $classes);
    }

    private static function minHeight(array $map): array
    {
        return ['style' => ['layout' => ['min_height' => $map]]];
    }

    private static function paddingTop(array $map): array
    {
        return ['style' => ['spacing' => ['padding' => ['top' => $map]]]];
    }

    public function testABaseLiteralOnAResolvedPropertyCarriesAVariableAtEveryBreakpoint(): void
    {
        $element = self::element(self::minHeight(['base' => self::lit(420, 'px')]));
        self::assertSame(['t-minh-custom', 'md:t-minh-custom', 'lg:t-minh-custom'], $element->classes);
        self::assertSame(
            ['--t-custom-minh' => '420px', '--t-custom-minh-md' => '420px', '--t-custom-minh-lg' => '420px'],
            $element->variables,
        );
        self::assertSame(
            '--t-custom-minh:420px;--t-custom-minh-md:420px;--t-custom-minh-lg:420px',
            $element->styleAttribute(),
        );
    }

    public function testUnitlessLineHeightVariable(): void
    {
        $targets = StyleTargets::fromDeclaration([
            'targets' => ['root' => ['kind' => 'text']],
            'map' => ['typography' => 'root'],
        ]);
        $settings = ['style' => ['typography' => ['line_height' => [
            'base' => self::lit(1.4, ''), 'md' => self::lit(24, 'px'),
        ]]]];
        $element = self::element($settings, $targets);
        self::assertContains('t-leading-custom', $element->classes);
        self::assertContains('md:t-leading-custom', $element->classes);
        self::assertSame('1.4', $element->variables['--t-custom-leading'] ?? null);
        self::assertSame('24px', $element->variables['--t-custom-leading-md'] ?? null);
    }

    public function testAnExactOnlyPropertyCarriesItOnlyWhereDeclared(): void
    {
        $element = self::element(self::paddingTop(['md' => self::lit(18, 'px')]));
        self::assertSame(['md:t-pt-custom'], $element->classes);
        self::assertSame(['--t-custom-pt-md' => '18px'], $element->variables);
    }

    public function testAPresetAtMdStopsTheVariableThere(): void
    {
        $screen = ['type' => 'choice', 'value' => 'screen'];
        $settings = self::minHeight(['base' => self::lit(420, 'px'), 'md' => $screen]);
        $element = self::element($settings);
        self::assertSame(['t-minh-custom', 'md:t-minh-screen', 'lg:t-minh-screen'], $element->classes);
        self::assertSame(['--t-custom-minh' => '420px'], $element->variables);
    }

    public function testAStyleClassLiteralResolvesOntoTheElement(): void
    {
        $classes = [['id' => 'band', 'style' => self::paddingTop(['base' => self::lit(12, 'px')])['style']]];
        $element = self::element(['style' => []], classes: $classes);
        self::assertSame(['t-pt-custom'], $element->classes);
        self::assertSame(['--t-custom-pt' => '12px'], $element->variables);
    }

    public function testABlockPresetBeatsAClassLiteral(): void
    {
        $classes = [['id' => 'band', 'style' => self::paddingTop(['base' => self::lit(12, 'px')])['style']]];
        $settings = self::paddingTop(['base' => ['type' => 'token', 'value' => 'spacing.sm']]);
        $element = self::element($settings, classes: $classes);
        self::assertSame(['t-pt-sm'], $element->classes);
        self::assertSame([], $element->variables);
    }

    public function testAResetCarriesNoVariable(): void
    {
        $classes = [['id' => 'band', 'style' => self::paddingTop(['base' => self::lit(12, 'px')])['style']]];
        $reset = self::paddingTop(['base' => ['type' => 'reset']]);
        $element = self::element($reset, classes: $classes);
        self::assertSame(['t-pt-reset'], $element->classes);
        self::assertSame([], $element->variables);
    }

    public function testAnInvalidStoredLiteralRendersNothing(): void
    {
        $invalid = [
            self::lit(9999, 'vh'),
            ['type' => 'literal', 'unit' => 'pt'],
            ['type' => 'literal', 'value' => '1px'],
        ];
        foreach ($invalid as $bad) {
            $element = self::element(self::minHeight(['base' => $bad]));
            self::assertSame([], $element->classes, json_encode($bad));
            self::assertSame([], $element->variables);
        }
    }

    public function testAStoredLiteralValidElsewhereRendersNothingHere(): void
    {
        foreach ([self::lit(50, '%'), self::lit(-12, 'px')] as $value) {
            $element = self::element(self::paddingTop(['base' => $value]));
            self::assertSame([], $element->classes, json_encode($value));
        }
        // Control: the same values where they are valid.
        $width = self::element(['style' => ['width' => ['base' => self::lit(50, '%')]]]);
        self::assertSame(['--t-custom-w' => '50%'], $width->variables);
        $margin = self::element(['style' => ['spacing' => ['margin' => ['top' => ['base' => self::lit(-12, 'px')]]]]]);
        self::assertSame(['--t-custom-mt' => '-12px'], $margin->variables);
    }

    public function testAPathThatNeverTookALiteralIgnoresOne(): void
    {
        $targets = StyleTargets::fromDeclaration([
            'targets' => ['root' => ['kind' => 'stack']], 'map' => ['aside' => 'root'],
        ]);
        $element = self::element(
            ['style' => ['aside' => ['padding' => ['top' => ['base' => self::lit(12, 'px')]]]]],
            $targets,
            'root',
        );
        self::assertSame([], $element->classes);
        self::assertSame([], $element->variables);
    }

    public function testClassesForNeverEmitsCustomAndTheLayerBeneathShowsThrough(): void
    {
        $token = ['type' => 'token', 'value' => 'spacing.lg'];
        $classes = [['id' => 'band', 'style' => self::paddingTop(['base' => $token])['style']]];
        $settings = self::paddingTop(['base' => self::lit(12, 'px')]);
        $emitted = (new BlockStyleEmitter())->classesFor($settings, self::targets(), 'root', $classes);
        self::assertSame(['t-pt-lg'], $emitted);
    }

    public function testAPageStyleIgnoresLiterals(): void
    {
        $literal = ['spacing' => ['padding' => ['top' => ['base' => self::lit(12, 'px')]]]];
        self::assertStringNotContainsString('custom', PageStyle::classes($literal));
        // Control: the same record with a token resolves, so the assertion above is not vacuous.
        $token = ['spacing' => ['padding' => ['top' => ['base' => ['type' => 'token', 'value' => 'spacing.lg']]]]];
        self::assertSame('t-pt-lg', PageStyle::classes($token));
    }

    public function testElementForCarriesTheTargetsAttributes(): void
    {
        $element = self::element(['advanced' => ['anchor' => 'pricing']]);
        self::assertSame(['id' => 'pricing'], $element->attributes);
    }

    public function testSerialisation(): void
    {
        self::assertSame('4.5rem', BlockStyleEmitter::serialise('spacing.padding.top', self::lit(4.5, 'rem')));
        self::assertSame('0.125rem', BlockStyleEmitter::serialise('spacing.padding.top', self::lit(0.125, 'rem')));
        self::assertSame('0px', BlockStyleEmitter::serialise('spacing.margin.top', self::lit(-0.0, 'px')));
        self::assertSame('0.001px', BlockStyleEmitter::serialise('spacing.padding.top', self::lit(1e-3, 'px')));
        self::assertNull(BlockStyleEmitter::serialise('spacing.padding.top', self::lit(50, '%')));
    }
}
