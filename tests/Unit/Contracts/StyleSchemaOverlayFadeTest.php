<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Contracts;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\LiteralValue;
use Thallo\Contracts\Style\StyleSchema;

/** Overlay fade spec: a Container's overlay fades to clear, per width; Up joins the direction picker. */
final class StyleSchemaOverlayFadeTest extends TestCase
{
    public function testOverlayFadePathsAreResponsiveOverlayChoices(): void
    {
        $expected = [
            'overlay.fade' => ['none', 'linear'],
            'overlay.direction' => ['up', 'down', 'across', 'diagonal'],
            'overlay.fade_end' => ['50', '75', '100'],
        ];
        foreach ($expected as $path => $choices) {
            $def = StyleSchema::property($path);
            self::assertNotNull($def, $path);
            self::assertSame('overlay', $def->group, $path);
            self::assertTrue($def->responsive, $path);
            self::assertSame($choices, $def->choices, $path);
        }
    }

    public function testOverlayDirectionAndEndTakeCustomValues(): void
    {
        self::assertSame(['deg' => ['min' => 0.0, 'max' => 360.0]], StyleSchema::literalUnits('overlay.direction'));
        self::assertSame(['%' => ['min' => 0.0, 'max' => 100.0]], StyleSchema::literalUnits('overlay.fade_end'));
        self::assertNull(StyleSchema::literalUnits('overlay.fade'));
        self::assertNotNull(
            LiteralValue::check('overlay.direction', ['type' => 'literal', 'number' => 400, 'unit' => 'deg'])[1],
        );
        $end = LiteralValue::check('overlay.fade_end', ['type' => 'literal', 'number' => 30, 'unit' => '%']);
        self::assertSame(30, $end[0]['number'] ?? null);
    }

    public function testGradientDirectionOffersUpFirst(): void
    {
        self::assertSame(
            ['up', 'down', 'across', 'diagonal', 'radial'],
            StyleSchema::property('gradient.direction')?->choices,
        );
    }

    public function testOverlayOpacityTakesACustomPercentage(): void
    {
        // Overlay control spec, Part 1: Opacity takes 0–100% per width, beside 25 / 50 / 75.
        self::assertContains('literal', array_map(
            static fn ($k) => $k->value,
            StyleSchema::property('overlay.opacity')?->kinds ?? [],
        ));
        self::assertSame(['%' => ['min' => 0.0, 'max' => 100.0]], StyleSchema::literalUnits('overlay.opacity'));
        $refused = LiteralValue::check('overlay.opacity', ['type' => 'literal', 'number' => 101, 'unit' => '%'])[1];
        self::assertNotNull($refused);
        self::assertStringContainsString('overlay opacity', (string) $refused);
        $ok = LiteralValue::check('overlay.opacity', ['type' => 'literal', 'number' => 33, 'unit' => '%']);
        self::assertSame(33, $ok[0]['number'] ?? null);
    }

    public function testFadeToIsOneColourForEveryWidth(): void
    {
        // Overlay control spec, Part 2: Fade to is a palette colour, one for every width, as
        // every colour setting is; Clear is the token color.transparent.
        $def = StyleSchema::property('overlay.to');
        self::assertNotNull($def);
        self::assertSame('overlay', $def->group);
        self::assertFalse($def->responsive);
        self::assertSame('color', $def->tokenDomain);
        self::assertSame(['token', 'reset'], array_map(static fn ($k) => $k->value, $def->kinds));
    }

    public function testFadeToOpacityAndStartAreResponsivePercentages(): void
    {
        $expected = [
            'overlay.to_opacity' => [['25', '50', '75', '100'], 'overlay fade-to opacity'],
            'overlay.fade_start' => [['0', '25', '50'], 'overlay fade start'],
        ];
        foreach ($expected as $path => [$choices, $name]) {
            $def = StyleSchema::property($path);
            self::assertNotNull($def, $path);
            self::assertSame('overlay', $def->group, $path);
            self::assertTrue($def->responsive, $path);
            self::assertSame($choices, $def->choices, $path);
            $kinds = array_map(static fn ($k) => $k->value, $def->kinds);
            sort($kinds);
            self::assertSame(['choice', 'literal', 'reset'], $kinds, $path);
            self::assertSame(['%' => ['min' => 0.0, 'max' => 100.0]], StyleSchema::literalUnits($path), $path);
            $refused = LiteralValue::check($path, ['type' => 'literal', 'number' => 101, 'unit' => '%'])[1];
            self::assertStringContainsString($name, (string) $refused, $path);
        }
    }

    public function testSettingsVersionIs29(): void
    {
        self::assertSame(29, StyleSchema::VERSION);
    }
}
