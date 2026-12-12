<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Thallo\Core\Tests\Support\ThemeFixture;

/** Theme folders for a test, removed after it. */
trait ThemeFolders
{
    /** @var list<string> */
    private array $themeDirs = [];

    /**
     * A loadable theme in the app's own `themes/`, under a name no other test has used: Twig keeps
     * a compiled template for the life of the process.
     *
     * @param array<string,string> $files path in the theme => contents
     * @param array<string,mixed> $json on top of a complete theme.json
     */
    private function theme(array $files = [], array $json = []): string
    {
        $name = 'check' . bin2hex(random_bytes(4));
        $this->themeDirs[] = $this->themeDir($name);
        foreach ($files as $path => $contents) {
            $this->put($name, $path, $contents);
        }
        ThemeFixture::write($this->themeDir($name), $name, $json);
        return $name;
    }

    private function put(string $theme, string $path, string $contents): void
    {
        $file = $this->themeDir($theme) . '/' . $path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }
        file_put_contents($file, $contents);
    }

    /** Takes away the right to read one of its files; skips the test for a user who reads everything. */
    private function close(string $theme, string $path): void
    {
        $file = $this->themeDir($theme) . '/' . $path;
        chmod($file, 0);
        clearstatcache(true, $file);
        if (is_readable($file)) {
            self::markTestSkipped('This user can read everything.');
        }
    }

    private function themeDir(string $theme): string
    {
        return $this->appContext()->getBasePath() . '/themes/' . $theme;
    }

    private function removeThemes(): void
    {
        $base = $this->appContext()->getBasePath();
        foreach ($this->themeDirs as $dir) {
            exec('rm -rf ' . escapeshellarg($dir) . ' '
                . escapeshellarg($base . '/storage/cache/twig/' . basename($dir)));
        }
        $this->themeDirs = [];
    }
}
