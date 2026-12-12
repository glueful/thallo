<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Core\Tests\Support\ThemeStoreFolder;
use Thallo\Render\Themes\Store\ThemeFiles;

/** A theme's files as a whole: what they are, a copy of them, and taking them away. */
final class ThemeFilesTest extends TestCase
{
    use ThemeStoreFolder;

    private function theme(string $name = 'aurora'): string
    {
        $this->file("{$name}/theme.json", '{"name":"aurora"}');
        $this->file("{$name}/templates/page.twig", 'page');
        $this->file("{$name}/assets/css/site.css", 'body{}');
        $this->file("{$name}/assets/10", 'ten');
        $this->file("{$name}/assets/9", 'nine');
        return $this->base . '/' . $name;
    }

    public function testAFingerprintChangesWithAByteAPathOrAMissingFile(): void
    {
        $dir = $this->theme();
        $first = ThemeFiles::fingerprint($dir);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $first);

        $time = (int) filemtime($dir . '/templates/page.twig');
        file_put_contents($dir . '/templates/page.twig', 'pagf');
        touch($dir . '/templates/page.twig', $time);
        self::assertNotSame($first, ThemeFiles::fingerprint($dir), 'a byte, with the same size and time');
        file_put_contents($dir . '/templates/page.twig', 'page');
        self::assertSame($first, ThemeFiles::fingerprint($dir), 'only the files count, never their times');

        rename($dir . '/templates/page.twig', $dir . '/templates/pages.twig');
        self::assertNotSame($first, ThemeFiles::fingerprint($dir), 'a path');
        rename($dir . '/templates/pages.twig', $dir . '/templates/page.twig');
        unlink($dir . '/assets/9');
        self::assertNotSame($first, ThemeFiles::fingerprint($dir), 'a missing file');
    }

    public function testTheSameFilesHaveOneFingerprintWhereverTheyAre(): void
    {
        $dir = $this->theme();
        ThemeFiles::copy($dir, $this->base . '/deep/er/copy');
        self::assertSame(ThemeFiles::fingerprint($dir), ThemeFiles::fingerprint($this->base . '/deep/er/copy/'));
        self::assertSame('nine', file_get_contents($this->base . '/deep/er/copy/assets/9'));
    }

    public function testALinkInsideIsRefused(): void
    {
        $dir = $this->theme();
        $secret = $this->file('outside/secret.txt', 'secret');
        foreach ([$secret, dirname($secret), $this->base . '/nowhere'] as $target) {
            symlink($target, $dir . '/assets/link');
            foreach (
                [
                    static fn () => ThemeFiles::fingerprint($dir),
                    fn () => ThemeFiles::copy($dir, $this->base . '/copy'),
                ] as $read
            ) {
                try {
                    $read();
                    self::fail('a link was read');
                } catch (\RuntimeException $e) {
                    self::assertStringContainsString('assets/link', $e->getMessage());
                }
            }
            self::assertDirectoryDoesNotExist($this->base . '/copy');
            unlink($dir . '/assets/link');
        }
    }

    /** A hand-copied theme may itself be a link, and is served through it. */
    public function testAFolderReachedThroughALinkIsTheFolder(): void
    {
        $dir = $this->theme();
        symlink($dir, $this->base . '/linked');
        self::assertSame(ThemeFiles::fingerprint($dir), ThemeFiles::fingerprint($this->base . '/linked'));
    }

    public function testWhatCannotBeReadIsAnErrorNotAnotherFingerprint(): void
    {
        $dir = $this->theme();
        try {
            ThemeFiles::fingerprint($this->base . '/nowhere');
            self::fail('a folder that is not there has no fingerprint');
        } catch (\RuntimeException) {
        }
        $this->forbid($dir . '/theme.json', 0, is_readable(...));
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('theme.json');
        ThemeFiles::fingerprint($dir);
    }

    public function testACopyNeverLandsOnWhatIsThereAndLeavesNoHalf(): void
    {
        $dir = $this->theme();
        $there = $this->theme('birch');
        $this->file('birch/mine.txt');
        try {
            ThemeFiles::copy($dir, $there);
            self::fail('it was copied over');
        } catch (\RuntimeException) {
        }
        self::assertFileExists($there . '/mine.txt');

        $this->forbid($dir . '/theme.json', 0, is_readable(...));
        try {
            ThemeFiles::copy($dir, $this->base . '/copy');
            self::fail('it said nothing');
        } catch (\RuntimeException) {
        }
        self::assertDirectoryDoesNotExist($this->base . '/copy');
    }

    public function testRemoveDoesNotFollowALink(): void
    {
        $dir = $this->theme();
        $secret = $this->file('outside/secret.txt');
        symlink(dirname($secret), $dir . '/assets/folder');
        symlink($secret, $dir . '/assets/file');
        symlink($this->base . '/nowhere', $dir . '/assets/dangling');
        ThemeFiles::remove($dir);
        self::assertDirectoryDoesNotExist($dir);
        self::assertFileExists($secret);

        symlink(dirname($secret), $this->base . '/linked');
        ThemeFiles::remove($this->base . '/linked/');
        self::assertFalse(is_link($this->base . '/linked'));
        self::assertFileExists($secret, 'the folder itself was a link');
        ThemeFiles::remove($this->base . '/linked');
    }

    public function testRemoveGoesOnPastWhatItCannotRemoveAndSaysSo(): void
    {
        $dir = $this->theme();
        $this->forbid($dir . '/assets/css', 0555, is_writable(...));
        try {
            ThemeFiles::remove($dir);
            self::fail('it said nothing');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('assets/css/site.css', $e->getMessage());
        }
        self::assertFileDoesNotExist($dir . '/templates/page.twig');
        self::assertFileDoesNotExist($dir . '/theme.json');
    }
}
