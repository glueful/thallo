<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Support;

use Thallo\Render\Themes\Store\ThemeIncoming;

/** A temporary themes folder for the store's own tests, removed after each. */
trait ThemeStoreFolder
{
    private string $base;
    private string $themes;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/thallo-theme-store-' . bin2hex(random_bytes(4));
        $this->themes = $this->base . '/themes';
        mkdir($this->themes, 0755, true);
    }

    protected function tearDown(): void
    {
        exec('chmod -R u+rwX ' . escapeshellarg($this->base) . ' && rm -rf ' . escapeshellarg($this->base));
    }

    private function file(string $path, string $contents = 'x'): string
    {
        $file = $this->base . '/' . $path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0755, true);
        }
        file_put_contents($file, $contents);
        return $file;
    }

    /** Where things wait that this system user has put there, from themes/. */
    private static function incoming(): string
    {
        return '.incoming-' . posix_geteuid();
    }

    /** Has the folder for what waits made, as whatever is put there does. */
    private static function open(ThemeIncoming $incoming): void
    {
        $incoming->in(static fn (string $dir): string => $dir);
    }

    /** A version folder with its lease file, as an install leaves them. */
    private function version(string $name, string $version): string
    {
        $this->file("themes/.installed/{$name}/{$version}/theme.json", '{}');
        $this->file("themes/.installed/{$name}/{$version}.lease", '');
        return "{$this->themes}/.installed/{$name}/{$version}";
    }

    /** Takes away a right; skips the test for a user whom that does not stop. */
    private function forbid(string $path, int $mode, callable $stillAllowed): void
    {
        chmod($path, $mode);
        clearstatcache();
        if ($stillAllowed($path)) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
    }

    /** Leaves themes/.installed there and of no use, in one of the ways it can be. */
    private function spoilRecordsFolder(string $how): void
    {
        $dir = $this->themes . '/.installed';
        if ($how === 'dangling') {
            symlink($this->base . '/not-mounted', $dir);
        } elseif ($how === 'file') {
            touch($dir);
        } else {
            mkdir($dir);
            $this->forbid($dir, $how === 'closed' ? 0 : 0311, is_readable(...));
        }
    }
}
