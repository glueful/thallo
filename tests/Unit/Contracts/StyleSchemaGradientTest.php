<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Contracts;

use PHPUnit\Framework\TestCase;
use Thallo\Contracts\Style\StyleCapabilities;
use Thallo\Contracts\Style\StyleSchema;
use Thallo\Contracts\Style\ValueKind;

/** Gradient backgrounds spec: six settings riding on Background, one value for every width. */
final class StyleSchemaGradientTest extends TestCase
{
    private const PATHS = [
        'gradient.to', 'gradient.from_opacity', 'gradient.to_opacity',
        'gradient.direction', 'gradient.from_stop', 'gradient.to_stop',
    ];

    public function testGradientPathsAreAnchoredToBackground(): void
    {
        self::assertSame(self::PATHS, StyleSchema::GRADIENT_PATHS);
        $paths = StyleCapabilities::fromDeclaration(['colors'])->paths();
        $surface = array_search('colors.surface', $paths, true);
        self::assertIsInt($surface);
        foreach (self::PATHS as $path) {
            $at = array_search($path, $paths, true);
            self::assertIsInt($at, $path);
            self::assertGreaterThan($surface, $at, $path);
        }
        self::assertSame([], StyleCapabilities::fromDeclaration(['gradient'])->paths());
        self::assertNotContains('gradient.to', StyleCapabilities::fromDeclaration(['colors.text'])->paths());
        self::assertContains('gradient.to', StyleCapabilities::fromDeclaration(['colors.surface'])->paths());
    }

    public function testGradientKindsAndUnits(): void
    {
        $to = StyleSchema::property('gradient.to');
        self::assertSame('color', $to?->tokenDomain);
        self::assertSame([ValueKind::Token, ValueKind::Reset], $to->kinds);
        self::assertNotContains('gradient.to', StyleSchema::LITERAL_PATHS);

        $direction = StyleSchema::property('gradient.direction');
        self::assertSame(['up', 'down', 'across', 'diagonal', 'radial'], $direction?->choices);
        self::assertContains(ValueKind::Literal, $direction->kinds);
        self::assertContains(ValueKind::Choice, $direction->kinds);
        self::assertSame(['deg' => ['min' => 0.0, 'max' => 360.0]], StyleSchema::literalUnits('gradient.direction'));

        foreach (['gradient.from_opacity', 'gradient.to_opacity', 'gradient.from_stop', 'gradient.to_stop'] as $path) {
            $def = StyleSchema::property($path);
            self::assertSame([ValueKind::Reset, ValueKind::Literal], $def?->kinds, $path);
            self::assertSame(['%' => ['min' => 0.0, 'max' => 100.0]], StyleSchema::literalUnits($path), $path);
        }
        foreach (self::PATHS as $path) {
            self::assertFalse(StyleSchema::property($path)?->responsive, $path);
            self::assertSame('gradient', StyleSchema::property($path)?->group, $path);
        }
    }
}
