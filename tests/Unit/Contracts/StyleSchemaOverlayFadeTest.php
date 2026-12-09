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

    public function testSettingsVersionIs27(): void
    {
        self::assertSame(27, StyleSchema::VERSION);
    }
}
