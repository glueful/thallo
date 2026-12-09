<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Thallo\Core\Tests\Support\AppTestCase;
use Psr\Log\NullLogger;
use Thallo\Contracts\Settings\ThemeAppearanceProvider;
use Thallo\Render\ThemeAppearanceSource;

final class ThemeAppearanceSourceTest extends AppTestCase
{
    private function provider(string $a, string $n): ThemeAppearanceProvider
    {
        return new class ($a, $n) implements ThemeAppearanceProvider {
            public function __construct(private string $a, private string $n)
            {
            }
            public function accent(): string
            {
                return $this->a;
            }
            public function neutral(): string
            {
                return $this->n;
            }
            public function radius(): string
            {
                return 'round';
            }
            public function font(): string
            {
                return 'sans';
            }
            public function background(): string
            {
                return 'plain';
            }
            public function fontFamilies(): array
            {
                return [];
            }
        };
    }

    public function testTheCustomNeutralPassesThroughWithoutAWarning(): void
    {
        $logged = [];
        $logger = new class ($logged) extends \Psr\Log\AbstractLogger {
            /** @param list<string> $logged */
            public function __construct(private array &$logged)
            {
            }
            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->logged[] = (string) $message;
            }
        };
        $src = new ThemeAppearanceSource($this->provider('blue', 'custom'), $logger);
        self::assertSame('custom', $src->neutral());
        self::assertSame([], $logged);
    }

    public function testReturnsSavedPair(): void
    {
        $src = new ThemeAppearanceSource($this->provider('emerald', 'zinc'), new NullLogger());
        self::assertSame('emerald', $src->accent());
        self::assertSame('zinc', $src->neutral());
    }

    public function testUnboundProviderFallsBackToDefault(): void
    {
        $src = new ThemeAppearanceSource(null, new NullLogger());
        self::assertSame('blue', $src->accent());
        self::assertSame('slate', $src->neutral());
    }

    public function testInvalidStoredValueFallsBackToDefault(): void
    {
        $src = new ThemeAppearanceSource($this->provider('banana', 'slate'), new NullLogger());
        self::assertSame('blue', $src->accent());
        self::assertSame('slate', $src->neutral());
    }

    public function testAnEmptyPaletteLeavesTheFingerprintUnchangedAndAPaletteEntersIt(): void
    {
        $palette = \Thallo\Contracts\Style\Palette::empty();
        $make = function () use (&$palette): ThemeAppearanceSource {
            return new ThemeAppearanceSource(
                $this->provider('blue', 'slate'),
                new NullLogger(),
                paletteFingerprint: static fn (): string => $palette->fingerprint(),
            );
        };
        $before = $make()->fingerprint();
        $without = new ThemeAppearanceSource($this->provider('blue', 'slate'), new NullLogger());
        self::assertSame($without->fingerprint(), $before);
        $palette = new \Thallo\Contracts\Style\Palette(
            brands: [1 => new \Thallo\Contracts\Style\BrandSlot('Gold', '#8a6a2a'), 2 => null, 3 => null],
        );
        $tag = '-p' . substr($palette->fingerprint(), 0, 8);
        self::assertStringContainsString($tag, $make()->fingerprint());
        self::assertStringContainsString($tag, $make()->appearanceFingerprint(), 'open stages refresh too');
    }

    public function testTheColourModeIsTheSitesChoiceElseTheInstallDefault(): void
    {
        $withMode = static fn (string $mode): ThemeAppearanceProvider
            => new class ($mode) implements ThemeAppearanceProvider, \Thallo\Contracts\Settings\ColorModeSetting {
                public function __construct(private string $mode)
                {
                }
                public function accent(): string
                {
                    return 'blue';
                }
                public function neutral(): string
                {
                    return 'slate';
                }
                public function radius(): string
                {
                    return 'round';
                }
                public function font(): string
                {
                    return 'sans';
                }
                public function background(): string
                {
                    return 'plain';
                }
                public function fontFamilies(): array
                {
                    return [];
                }
                public function colorMode(): string
                {
                    return $this->mode;
                }
            };

        // A provider written before the setting existed: the install default answers.
        $legacy = new ThemeAppearanceSource(
            $this->provider('blue', 'slate'),
            new NullLogger(),
            colorModeDefault: 'light',
        );
        self::assertSame('light', $legacy->colorMode());
        self::assertSame('system', (new ThemeAppearanceSource(null, new NullLogger()))->colorMode());

        self::assertSame('dark', (new ThemeAppearanceSource($withMode('dark'), new NullLogger()))->colorMode());
        // Junk reads as the default rather than breaking the page.
        self::assertSame(
            'light',
            (new ThemeAppearanceSource($withMode('sepia'), new NullLogger(), colorModeDefault: 'light'))->colorMode(),
        );

        // System keeps the fingerprint every page already has; a fixed mode re-keys the cache.
        $system = new ThemeAppearanceSource($withMode('system'), new NullLogger());
        $plain = new ThemeAppearanceSource($this->provider('blue', 'slate'), new NullLogger());
        self::assertSame($plain->fingerprint(), $system->fingerprint());
        self::assertStringContainsString('-mdark', (new ThemeAppearanceSource($withMode('dark'), new NullLogger()))
            ->fingerprint());
    }
}
