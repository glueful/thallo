<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Content\Style;

use PHPUnit\Framework\TestCase;
use Thallo\Core\Content\Style\Conversion\ConversionOutcome;
use Thallo\Core\Content\Style\Conversion\OverlayFieldMove;

/**
 * Overlay control spec, Part 3: a Container's Content-tab Overlay and its opacity move into its own
 * style at base only where the block draws the same at every width afterwards. A class that sets
 * the overlay, a stored reset or an unverified template keeps the fields where they are.
 */
final class OverlayFieldMoveTest extends TestCase
{
    private const BOTH = ['overlay', 'overlay_opacity'];

    /** @return array{type: string, value: string} */
    private static function choice(string $value): array
    {
        return ['type' => 'choice', 'value' => $value];
    }

    private static function decide(
        array $data,
        array $own = [],
        array $classes = [],
        bool $shipped = true,
    ): ConversionOutcome {
        return OverlayFieldMove::decide($data, $own, $classes, $shipped);
    }

    public function testDarkSeventyFiveWithNoStyleMovesBothToBase(): void
    {
        $out = self::decide(['overlay' => 'dark', 'overlay_opacity' => '75']);
        self::assertSame(ConversionOutcome::MOVED, $out->kind);
        self::assertSame([
            'overlay.tone' => ['base' => self::choice('dark')],
            'overlay.opacity' => ['base' => self::choice('75')],
        ], $out->settings);
        self::assertSame(self::BOTH, $out->removeFields);
    }

    public function testLightWithNoOpacityMovesTheTemplatesFifty(): void
    {
        $out = self::decide(['overlay' => 'light']);
        self::assertSame([
            'overlay.tone' => ['base' => self::choice('light')],
            'overlay.opacity' => ['base' => self::choice('50')],
        ], $out->settings);
    }

    public function testAnOpacityTheTemplateDoesNotKnowMovesAsFifty(): void
    {
        $out = self::decide(['overlay' => 'dark', 'overlay_opacity' => '90']);
        self::assertSame(self::choice('50'), $out->settings['overlay.opacity']['base']);
    }

    public function testDarkSeventyFiveWithAnExplicitBaseOpacityMovesTheToneOnly(): void
    {
        $own = ['overlay' => ['opacity' => ['base' => ['type' => 'literal', 'value' => 40, 'unit' => '%']]]];
        $out = self::decide(['overlay' => 'dark', 'overlay_opacity' => '75'], $own);
        self::assertSame(ConversionOutcome::MOVED, $out->kind);
        self::assertSame(['overlay.tone' => ['base' => self::choice('dark')]], $out->settings);
        self::assertSame(self::BOTH, $out->removeFields);
    }

    public function testAnExplicitBaseToneAndOpacityWriteNothingAndDropTheFields(): void
    {
        $own = ['overlay' => [
            'tone' => ['base' => self::choice('none')],
            'opacity' => ['base' => self::choice('25')],
        ]];
        $out = self::decide(['overlay' => 'dark', 'overlay_opacity' => '75'], $own);
        self::assertSame(ConversionOutcome::MOVED, $out->kind);
        self::assertSame([], $out->settings);
        self::assertSame(self::BOTH, $out->removeFields);
    }

    public function testAnExplicitValueAtMdOnlyStillMovesTheDataToBase(): void
    {
        $own = ['overlay' => ['tone' => ['md' => self::choice('light')]]];
        $out = self::decide(['overlay' => 'dark', 'overlay_opacity' => '75'], $own);
        self::assertSame(self::choice('dark'), $out->settings['overlay.tone']['base']);
        self::assertSame(['md' => self::choice('light')], $own['overlay']['tone'], 'md is the block\'s own and stays');
    }

    public function testDarkSeventyFiveWithAnOpacityResetAtBaseIsRetained(): void
    {
        $own = ['overlay' => ['opacity' => ['base' => ['type' => 'reset']]]];
        $out = self::decide(['overlay' => 'dark', 'overlay_opacity' => '75'], $own);
        self::assertSame(ConversionOutcome::RETAINED, $out->kind);
        self::assertSame('reset', $out->reason);
    }

    public function testAResetAtMdWithAnExplicitBaseValueIsRetained(): void
    {
        $own = ['overlay' => ['tone' => [
            'base' => self::choice('light'),
            'md' => ['type' => 'reset'],
        ]]];
        $out = self::decide(['overlay' => 'dark'], $own);
        self::assertSame(ConversionOutcome::RETAINED, $out->kind);
        self::assertSame('reset', $out->reason);
    }

    public function testOpacityWithOverlayNoneIsDroppedNotMoved(): void
    {
        $out = self::decide(['overlay' => 'none', 'overlay_opacity' => '75']);
        self::assertSame(ConversionOutcome::MOVED, $out->kind);
        self::assertSame([], $out->settings);
        self::assertSame(self::BOTH, $out->removeFields);
    }

    public function testOpacityWithNoOverlayIsDroppedNotMoved(): void
    {
        $out = self::decide(['overlay_opacity' => '25']);
        self::assertSame([], $out->settings);
        self::assertSame(self::BOTH, $out->removeFields);
    }

    public function testNoneWithAResetStillDropsTheFields(): void
    {
        $own = ['overlay' => ['tone' => ['base' => ['type' => 'reset']]]];
        $out = self::decide(['overlay' => 'none'], $own);
        self::assertSame(ConversionOutcome::MOVED, $out->kind, 'None draws nothing from data, reset or not');
    }

    public function testAClassSettingTheToneRetains(): void
    {
        $class = ['overlay' => ['tone' => ['lg' => self::choice('light')]]];
        $out = self::decide(['overlay' => 'dark'], [], [[], $class]);
        self::assertSame(ConversionOutcome::RETAINED, $out->kind);
        self::assertSame('class', $out->reason);
    }

    public function testAClassSettingTheOpacityRetains(): void
    {
        $class = ['overlay' => ['opacity' => ['base' => self::choice('25')]]];
        $out = self::decide(['overlay' => 'light'], [], [$class]);
        self::assertSame('class', $out->reason);
    }

    public function testAClassSettingOtherOverlayPathsDoesNotRetain(): void
    {
        $class = ['overlay' => ['fade' => ['base' => self::choice('linear')]], 'colors' => []];
        $out = self::decide(['overlay' => 'dark'], [], [$class]);
        self::assertSame(ConversionOutcome::MOVED, $out->kind);
    }

    public function testAnUnshippedTemplateRetains(): void
    {
        $out = self::decide(['overlay' => 'dark', 'overlay_opacity' => '75'], [], [], false);
        self::assertSame(ConversionOutcome::RETAINED, $out->kind);
        self::assertSame('template', $out->reason);
    }

    public function testAnUnshippedTemplateRetainsEvenWithOverlayNone(): void
    {
        $out = self::decide(['overlay' => 'none'], [], [], false);
        self::assertSame('template', $out->reason, 'an unverified template may read the field any way it likes');
    }
}
