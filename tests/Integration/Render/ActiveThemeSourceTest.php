<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Render;

use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Settings\RefreshableThemeSettingProvider;
use Thallo\Contracts\Settings\ThemeSettingProvider;
use Thallo\Render\ActiveThemeSource;
use Thallo\Render\Themes\Store\ThemeResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * The theme resolution ladder (theme-setting spec §2): stored override wins
 * when valid; a stale override logs + falls back (never throws); no provider
 * bound = env verbatim; memoized per instance.
 */
final class ActiveThemeSourceTest extends TestCase
{
    /** @param list<string> $valid */
    private function validator(array $valid): PreviewThemeValidator
    {
        return new class ($valid) implements PreviewThemeValidator {
            /** @param list<string> $valid */
            public function __construct(private readonly array $valid)
            {
            }

            public function isValidTheme(string $name): bool
            {
                return in_array($name, $this->valid, true);
            }
        };
    }

    private function provider(?string $override): ThemeSettingProvider
    {
        return new class ($override) implements ThemeSettingProvider {
            public function __construct(private readonly ?string $override)
            {
            }

            public function themeOverride(): ?string
            {
                return $this->override;
            }
        };
    }

    public function testValidOverrideWinsOverEnv(): void
    {
        $source = new ActiveThemeSource($this->provider('corporate'), $this->validator(['corporate']), 'default');
        self::assertSame('corporate', $source->name());
    }

    public function testStaleOverrideLogsAndFallsBack(): void
    {
        $logged = [];
        $logger = new class ($logged) extends AbstractLogger {
            /** @param list<string> $logged */
            public function __construct(private array &$logged)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->logged[] = (string) $message;
            }
        };

        $source = new ActiveThemeSource($this->provider('gone'), $this->validator([]), 'default', $logger);
        self::assertSame('default', $source->name()); // no throw — never a 500 from a stale row
        self::assertCount(1, $logged);
        self::assertStringContainsString("'gone'", $logged[0]);
    }

    public function testNoProviderMeansEnvVerbatim(): void
    {
        $source = new ActiveThemeSource(null, $this->validator([]), 'envtheme');
        self::assertSame('envtheme', $source->name());
    }

    public function testNullAndEmptyOverridesFallThrough(): void
    {
        self::assertSame(
            'default',
            (new ActiveThemeSource($this->provider(null), $this->validator(['x']), 'default'))->name(),
        );
        self::assertSame(
            'default',
            (new ActiveThemeSource($this->provider(''), $this->validator(['x']), 'default'))->name(),
        );
    }

    public function testMemoizesWithinAnInstance(): void
    {
        $calls = 0;
        $provider = new class ($calls) implements ThemeSettingProvider {
            public function __construct(private int &$calls)
            {
            }

            public function themeOverride(): ?string
            {
                $this->calls++;
                return 'corporate';
            }
        };
        $source = new ActiveThemeSource($provider, $this->validator(['corporate']), 'default');
        $source->name();
        $source->name();
        self::assertSame(1, $calls);
    }

    /** In a worker: what cannot be read for this job is an error, never the choice of the last one. */
    public function testEachUnitOfWorkReadsTheChoiceAnewOrFails(): void
    {
        $provider = new class implements RefreshableThemeSettingProvider {
            public ?string $stored = 'aurora';
            private ?string $remembered = null;

            public function refresh(): void
            {
                $this->remembered = null;
            }

            public function themeOverride(): ?string
            {
                return $this->remembered ??= $this->stored ?? throw new \RuntimeException('no database');
            }
        };
        $themes = new ThemeResolver(sys_get_temp_dir() . '/no-themes', sys_get_temp_dir());
        $source = new ActiveThemeSource($provider, $this->validator(['aurora', 'birch']), 'default', null, $themes);
        self::assertSame('aurora', $source->name());
        $provider->stored = 'birch';
        self::assertSame('aurora', $source->name());
        $themes->forget();
        self::assertSame('birch', $source->name());

        $provider->stored = null;
        $themes->forget();
        foreach ([1, 2] as $ignored) {
            try {
                $source->name();
                self::fail('It answered with the theme of the unit before.');
            } catch (\RuntimeException $e) {
                self::assertSame('no database', $e->getMessage());
            }
        }
    }
}
