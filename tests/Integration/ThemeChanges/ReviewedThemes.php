<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Integration\Themes\InstalledThemes;
use Thallo\Core\Tests\Support\ThemeChangeServices;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeUploads;

/** Uploads, reviews and what is made of them, in the app's own themes/, removed after the test. */
trait ReviewedThemes
{
    use InstalledThemes;

    private const ADA = 'ada-uuid';

    /** The folder of a small theme in place of the shipped one. */
    private ?string $default = null;

    private function services(string $renderTheme = 'default', float $seconds = 20.0): ThemeChangeServices
    {
        return new ThemeChangeServices(
            $this->container(),
            $this->themesDir(),
            $this->smallDefault(),
            $renderTheme,
            $seconds,
        );
    }

    private function smallDefault(): string
    {
        return $this->default ??= $this->themeDir($this->theme(['templates/layout.twig' => 'x']));
    }

    /**
     * @param array<string,string> $files
     * @param array<string,mixed> $json
     */
    private function upload(array $files = [], array $json = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'theme');
        self::assertIsString($path);
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $files += [
            'theme.json' => ThemeFixture::json('whatever', $json),
            'templates/a.twig' => 'a',
            'assets/site.css' => '.a {}',
        ];
        foreach ($files as $file => $contents) {
            $zip->addFromString($file, $contents);
        }
        $zip->close();
        try {
            return $this->container()->get(ThemeUploads::class)->stage($path, self::ADA);
        } finally {
            unlink($path);
        }
    }

    /** A name nothing has; whatever a test makes under it is removed. */
    private function free(): string
    {
        $name = 'free' . bin2hex(random_bytes(4));
        $this->installed[] = $name;
        $this->themeDirs[] = $this->themeDir($name);
        return $name;
    }

    private function choose(?string $theme): void
    {
        $this->container()->get(SettingsStore::class)->putMany(['theme' => $theme]);
    }

    private function edit(string $theme, string $path, string $source): void
    {
        (new TemplateRepository($this->connection()))->save($theme, $path, $source, null);
    }

    private function fileOf(ThemeReview $review): string
    {
        return "{$this->themesDir()}/.incoming/reviews/{$review->token}.json";
    }

    /** @param ThemeChangeRefused::* $reason */
    private function refusal(string $reason, \Closure $confirm): ThemeChangeRefused
    {
        try {
            $confirm();
        } catch (ThemeChangeRefused $e) {
            self::assertSame($reason, $e->reason, $e->getMessage());
            self::assertStringNotContainsString($this->themesDir(), $e->getMessage() . implode(' ', $e->list));
            return $e;
        }
        self::fail('it was not refused');
    }

    /** @return list<string> the copies that operations have made and not put in their place */
    private function copies(): array
    {
        $isCopy = static fn (string $dir): bool => preg_match('~/[0-9a-f]{16}\z~', $dir) === 1;
        return array_values(array_filter(glob("{$this->themesDir()}/.incoming/*") ?: [], $isCopy));
    }

    private function removeReviewedThemes(): void
    {
        exec('chmod -R u+rwX ' . escapeshellarg($this->themesDir()) . ' && rm -rf '
            . escapeshellarg($this->themesDir() . '/.incoming'));
        $this->removeInstalledThemes();
        $this->connection()->table('audit_logs')->where(['category' => 'themes'])->delete();
        $this->container()->get(SettingsStore::class)->clearCache();
    }
}
