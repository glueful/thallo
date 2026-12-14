<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Contribution\RenderContributionRegistry;
use Thallo\Render\Contribution\StylesheetContributor;
use Thallo\Render\Style\ThemeStylesheetArtifacts;
use Thallo\Render\ThemeAppearanceSource;
use Thallo\Render\ThemeLocator;

/**
 * Visual builder spec §2.4: editing a manifest stylesheet or a contributed package stylesheet
 * changes the theme artifact hash and the render cache's appearance fingerprint even when the
 * vocabulary is unchanged.
 */
final class ThemeArtifactFingerprintTest extends TestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/thallo-artifact-fp-' . uniqid('', true);
        mkdir($this->tmp . '/themes', 0755, true);
        mkdir($this->tmp . '/cache', 0755, true);
        ThemeFixture::write($this->tmp . '/themes/mine', 'mine');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->tmp));
    }

    private function fingerprint(?StylesheetContributor $contributor = null): string
    {
        $registry = new RenderContributionRegistry();
        if ($contributor !== null) {
            $registry->registerStylesheets($contributor);
        }
        $artifacts = new ThemeStylesheetArtifacts($this->tmp . '/cache', $registry);
        $locator = new ThemeLocator('mine', $this->tmp . '/themes');
        $source = new ThemeAppearanceSource(
            null,
            new NullLogger(),
            static fn (): string => $artifacts->forTheme($locator)->hash,
        );
        return $source->fingerprint();
    }

    public function testAThemeStylesheetEditChangesTheFingerprintWithTheVocabularyUnchanged(): void
    {
        $before = $this->fingerprint();
        self::assertMatchesRegularExpression('/\Ablue-slate-round-sans-plain-t[0-9a-f]{8}\z/', $before);

        file_put_contents($this->tmp . '/themes/mine/assets/site.css', ':root { --fixture: edited; }');
        self::assertNotSame($before, $this->fingerprint());
    }

    public function testAContributedStylesheetChangesTheFingerprint(): void
    {
        file_put_contents($this->tmp . '/pack.css', '.pack { color: red; }');
        $contributor = new class ($this->tmp . '/pack.css') implements StylesheetContributor {
            public function __construct(private string $file)
            {
            }
            public function contributorId(): string
            {
                return 'test.pack';
            }
            public function priority(): int
            {
                return 0;
            }
            public function stylesheets(): array
            {
                return [$this->file];
            }
        };
        $without = $this->fingerprint();
        $with = $this->fingerprint($contributor);
        self::assertNotSame($without, $with);

        file_put_contents($this->tmp . '/pack.css', '.pack { color: blue; }');
        self::assertNotSame($with, $this->fingerprint($contributor), 'a package stylesheet edit re-keys');
    }

    /** @return array{ThemeStylesheetArtifacts, ThemeLocator, AbstractLogger} */
    private function artifacts(): array
    {
        $logger = new class () extends AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = "{$level}: {$message}";
            }
        };
        return [
            new ThemeStylesheetArtifacts($this->tmp . '/cache', null, $logger),
            new ThemeLocator('mine', $this->tmp . '/themes'),
            $logger,
        ];
    }

    private function close(string $file): void
    {
        chmod($file, 0);
        if (is_readable($file)) {
            self::markTestSkipped('This user can read everything.');
        }
    }

    /** A file that cannot be read now may be read by the next request, so nothing is kept of it. */
    public function testAStylesheetThatCannotBeReadIsLoggedAndTriedAgain(): void
    {
        $sheet = $this->tmp . '/themes/mine/assets/site.css';
        [$artifacts, $theme] = $this->artifacts();
        $good = $artifacts->forTheme($theme);
        $empty = $this->emptyHash($sheet);

        $this->close($sheet);
        [$artifacts, $theme, $logger] = $this->artifacts();
        $partial = $artifacts->forTheme($theme);
        self::assertSame($partial->hash, $artifacts->forTheme($theme)->hash);
        self::assertCount(1, $logger->lines, 'once per build');
        self::assertStringContainsString($sheet, $logger->lines[0]);
        self::assertStringStartsWith('warning: ', $logger->lines[0]);
        self::assertNotSame($good->hash, $partial->hash);
        self::assertNotSame($empty, $partial->hash, 'never taken for a stylesheet with nothing in it');
        // The page that links it asks for it in a request of its own.
        self::assertSame($partial->css, $this->artifacts()[0]->read($partial->hash));
        self::assertStringStartsWith('@layer theme {', $partial->css);

        chmod($sheet, 0644);
        self::assertSame($good->hash, $artifacts->forTheme($theme)->hash, 'the same process tries again');
        self::assertSame($good->css, $artifacts->forTheme($theme)->css);
        self::assertSame($good->hash, $this->artifacts()[0]->forTheme($theme)->hash);
        self::assertCount(1, $logger->lines);
    }

    /** What every page cache is keyed by. */
    public function testTheFingerprintComesBackWithTheFile(): void
    {
        $sheet = $this->tmp . '/themes/mine/assets/site.css';
        $good = $this->fingerprint();
        $this->close($sheet);
        $partial = $this->fingerprint();
        chmod($sheet, 0644);

        self::assertNotSame($good, $partial);
        self::assertSame($good, $this->fingerprint());
    }

    /** Answering with an empty stylesheet would let a browser keep it for a year. */
    public function testAStoredStylesheetThatCannotBeReadIsNotServedEmpty(): void
    {
        [$artifacts, $theme] = $this->artifacts();
        $hash = $artifacts->forTheme($theme)->hash;
        $this->close("{$this->tmp}/cache/theme-{$hash}.css");

        self::assertNull($this->artifacts()[0]->read($hash));
    }

    private function emptyHash(string $sheet): string
    {
        $css = (string) file_get_contents($sheet);
        file_put_contents($sheet, '');
        [$artifacts, $theme] = $this->artifacts();
        $hash = $artifacts->forTheme($theme)->hash;
        file_put_contents($sheet, $css);
        return $hash;
    }
}
