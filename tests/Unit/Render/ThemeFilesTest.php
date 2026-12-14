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

    public function testACopysFingerprintIsKnownBeforeItIsMade(): void
    {
        $dir = $this->theme();
        $this->file('aurora/10', 'a number for a name');
        symlink($this->file('outside/linked.css', 'linked'), $dir . '/assets/linked.css');
        symlink($this->base . '/outside', $dir . '/assets/folder');
        ThemeFiles::copy($dir, $this->base . '/copy', true);
        $copy = ThemeFiles::fingerprint($this->base . '/copy');
        self::assertSame([ThemeFiles::fingerprint($dir, true), $copy], ThemeFiles::fingerprints($dir));
        self::assertSame(['assets/folder'], ThemeFiles::linkedFolders($dir));

        file_put_contents($this->base . '/copy/10', 'another');
        self::assertNotSame($copy, ThemeFiles::fingerprint($this->base . '/copy'));
        $instead = ['10' => 'a number for a name'];
        self::assertSame($copy, ThemeFiles::fingerprint($this->base . '/copy', instead: $instead));
        symlink('nowhere', $dir . '/assets/broken');
        $this->expectException(\RuntimeException::class);
        ThemeFiles::fingerprints($dir);
    }

    public function testEverythingInItGetsTheRights(): void
    {
        $dir = $this->theme();
        chmod($dir . '/theme.json', 0600);
        chmod($dir . '/assets/css/site.css', 0777);
        chmod($dir . '/assets', 0700);
        chmod($dir . '/templates', 0777);
        $rights = static function () use ($dir): array {
            clearstatcache(true);
            return array_map(
                static fn (string $path): string => decoct((int) fileperms($dir . $path) & 0777),
                ['', '/assets', '/templates', '/theme.json', '/assets/css/site.css'],
            );
        };
        ThemeFiles::give($dir, 0755, 0644, null);
        self::assertSame(['755', '755', '755', '644', '644'], $rights());
        ThemeFiles::give($dir, 0775, 0664, filegroup($dir) ?: null);
        self::assertSame(['775', '775', '775', '664', '664'], $rights());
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

    /** A hand-copied theme may hold links. They are counted and copied as Duplicate copies them. */
    public function testLinksInAHandCopiedThemeAreCountedByTargetAndContents(): void
    {
        $dir = $this->theme();
        $plain = ThemeFiles::fingerprint($dir);
        self::assertSame($plain, ThemeFiles::fingerprint($dir, true), 'with no link there is no difference');

        $shared = $this->file('outside/logo.svg', 'logo');
        $print = function (string $target) use ($dir): string {
            @unlink($dir . '/assets/link');
            symlink($target, $dir . '/assets/link');
            return ThemeFiles::fingerprint($dir, true);
        };
        $file = $print($shared);
        self::assertSame($file, $print($shared));
        file_put_contents($shared, 'LOGO');
        self::assertNotSame($file, $print($shared), 'what a linked file holds');
        file_put_contents($shared, 'logo');
        $this->file('outside/same.svg', 'logo');
        self::assertNotSame($file, $print($this->base . '/outside/same.svg'), 'where it points');

        $folder = $print($this->base . '/outside');
        $this->file('outside/more.txt');
        self::assertSame($folder, $print($this->base . '/outside'), 'a linked folder is not entered');
        self::assertNotSame($print('nowhere'), $print('elsewhere'), 'a broken link is its target');

        unlink($dir . '/assets/link');
        $this->file('aurora/assets/link', 'logo');
        self::assertNotSame($file, ThemeFiles::fingerprint($dir, true), 'a link is never the file it points to');
    }

    /** A target may hold any character but a null, a line break included. */
    public function testALinksTargetNeverReadsAsAnotherEntry(): void
    {
        foreach ([['one', "t\nb", 'c'], ['two', 't', "b\nc"]] as [$name, $target, $path]) {
            mkdir("{$this->base}/{$name}");
            symlink($target, "{$this->base}/{$name}/a");
            symlink('x', "{$this->base}/{$name}/{$path}");
        }
        self::assertNotSame(
            ThemeFiles::fingerprint($this->base . '/one', true),
            ThemeFiles::fingerprint($this->base . '/two', true),
        );
    }

    public function testACopyOfAHandCopiedThemeHoldsNoLinks(): void
    {
        $dir = $this->theme();
        $this->file('outside/logo.svg', 'logo');
        symlink('../../outside/logo.svg', $dir . '/assets/logo.svg');
        symlink('../../outside', $dir . '/assets/folder');
        $copy = $this->base . '/copy';
        ThemeFiles::copy($dir, $copy, true);
        self::assertFalse(is_link($copy . '/assets/logo.svg'));
        self::assertSame('logo', file_get_contents($copy . '/assets/logo.svg'));
        self::assertFalse(is_link($copy . '/assets/folder'));
        self::assertSame(['.', '..'], scandir($copy . '/assets/folder'));
        self::assertNotSame('', ThemeFiles::fingerprint($copy));

        ThemeFiles::remove($copy);
        symlink('nowhere', $dir . '/assets/broken');
        try {
            ThemeFiles::copy($dir, $copy, true);
            self::fail('a broken link was copied');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('assets/broken', $e->getMessage());
        }
        self::assertDirectoryDoesNotExist($copy);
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
