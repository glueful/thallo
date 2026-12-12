<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Core\Tests\Support\ThemeStoreFolder;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeLease;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * Which folder a theme's name means. A theme with no record is found as it always was; one with a
 * record is whatever the record says, and stays that for the whole request or job.
 */
final class ThemeResolverTest extends TestCase
{
    use ThemeStoreFolder;

    private const A = 'aaaaaaaaaaaaaaaa';
    private const B = 'bbbbbbbbbbbbbbbb';
    private const C = 'cccccccccccccccc';

    private function resolver(): ThemeResolver
    {
        $this->file('pack/default/theme.json', '{}');
        return new ThemeResolver($this->themes . '/', $this->base . '/pack/');
    }

    private function write(ThemeRecord $record): ThemeRecord
    {
        (new ThemeRecords($this->themes))->write($record);
        return $record;
    }

    /** @return array{string, string, ?string, ?string, string} */
    private static function facts(?ResolvedTheme $theme): array
    {
        self::assertNotNull($theme);
        return [$theme->name, $theme->dir, $theme->revision, $theme->version, $theme->source];
    }

    public function testAFolderWithNoRecordHasNoRevision(): void
    {
        $this->file('themes/aurora/theme.json');
        $resolver = $this->resolver();
        self::assertSame(
            ['aurora', $this->themes . '/aurora', null, null, 'folder'],
            self::facts($resolver->resolve('aurora')),
        );
        self::assertNull($resolver->resolve('birch'));
        self::assertNull($resolver->resolveRevision('aurora', self::A));
    }

    /** As ThemeLocator does: the shipped theme is the shipped theme, whatever the site's folder holds. */
    public function testDefaultIsAlwaysThePacks(): void
    {
        $this->file('themes/default/theme.json');
        $this->file('themes/.installed/default.json', 'not even a record');
        $this->file('pack/other/theme.json');
        $resolver = $this->resolver();
        self::assertSame(
            ['default', $this->base . '/pack/default', null, null, 'pack'],
            self::facts($resolver->resolve('default')),
        );
        self::assertNull($resolver->resolve('other'), 'no other theme is looked for in the pack');
        self::assertSame(['default'], $resolver->names());
    }

    /** RENDER_THEME is not held to the admin's naming rule today, and a theme may be a link. */
    public function testAFolderIsFoundUnderAnyNameTheSiteServesToday(): void
    {
        $this->file('themes/My Theme.v2/theme.json');
        $this->file('themes/clients/acme/theme.json');
        $this->file('elsewhere/theme.json');
        symlink($this->base . '/elsewhere', $this->themes . '/linked');
        $resolver = $this->resolver();
        foreach (['My Theme.v2', 'clients/acme', 'linked'] as $name) {
            self::assertSame(
                [$name, $this->themes . '/' . $name, null, null, 'folder'],
                self::facts($resolver->resolve($name)),
            );
        }
        self::assertSame(['default', 'My Theme.v2', 'clients', 'linked'], $resolver->names());
    }

    /** @return iterable<string, array{string}> */
    public static function hidden(): iterable
    {
        yield 'nothing' => [''];
        yield 'the installed versions' => ['.installed'];
        yield 'one of them' => ['.installed/aurora/' . self::A];
        yield 'one by a way round' => ['aurora/../.installed/aurora/' . self::A];
        yield 'the folder above' => ['..'];
        yield 'a hidden theme by its slash' => ['aurora/'];
        yield 'and by two' => ['/aurora'];
        yield 'a null byte' => ["aurora\0"];
    }

    #[DataProvider('hidden')]
    public function testAFolderNoRecordNamesIsNeverResolved(string $name): void
    {
        $this->version('aurora', self::A);
        $this->file('themes/aurora/theme.json');
        self::assertNull($this->resolver()->resolve($name));
    }

    public function testAVersionNoRecordNamesDoesNotHideTheFolderOfThatName(): void
    {
        $this->version('aurora', self::A);
        $this->version('birch', self::A);
        $this->file('themes/aurora/theme.json');
        $resolver = $this->resolver();
        self::assertSame('folder', $resolver->resolve('aurora')?->source);
        self::assertNull($resolver->resolve('birch'));
        self::assertSame(['default', 'aurora'], $resolver->names());
    }

    public function testARecordWinsOverAFolderOfTheSameName(): void
    {
        $this->file('themes/aurora/theme.json');
        $dir = $this->version('aurora', self::A);
        $record = $this->write(ThemeRecord::installed('aurora', self::A));
        $resolver = $this->resolver();
        self::assertSame($dir, $resolver->versionDir('aurora', self::A));
        self::assertSame(
            ['aurora', $dir, $record->revision, self::A, 'installed'],
            self::facts($resolver->resolve('aurora')),
        );
        self::assertSame(['default', 'aurora'], $resolver->names());
    }

    public function testADeletedRecordHidesTheFolder(): void
    {
        $this->file('themes/aurora/theme.json');
        $this->version('aurora', self::A);
        $record = ThemeRecord::installed('aurora', self::A);
        $this->write($record->markDeleted());
        $resolver = $this->resolver();
        self::assertNull($resolver->resolve('aurora'));
        self::assertNull($resolver->resolveRevision('aurora', $record->revision));
        self::assertSame(['default'], $resolver->names());
    }

    public function testABrokenRecordIsLoudAndNotTheFolder(): void
    {
        $this->file('themes/aurora/theme.json');
        $this->file('themes/.installed/aurora.json', '{');
        $resolver = $this->resolver();
        self::assertSame(['default', 'aurora'], $resolver->names(), 'one broken record does not hide the others');
        $asks = [fn () => $resolver->resolve('aurora'), fn () => $resolver->resolveRevision('aurora', self::A)];
        foreach ($asks as $ask) {
            try {
                $ask();
                self::fail('it served the folder');
            } catch (ThemeConfigError $e) {
                self::assertStringContainsString('.installed/aurora.json', $e->getMessage());
            }
        }
    }

    public function testARecordWhoseVersionIsNotOnDiskIsLoud(): void
    {
        $this->file('themes/aurora/theme.json');
        $this->write(ThemeRecord::installed('aurora', self::A));
        $this->expectException(ThemeConfigError::class);
        $this->expectExceptionMessage('.installed/aurora.json');
        $this->resolver()->resolve('aurora');
    }

    public function testNamesAreMatchedWithoutRegardToCase(): void
    {
        $dir = $this->version('aurora', self::A);
        $this->file('themes/Aurora/theme.json');
        $record = $this->write(ThemeRecord::installed('aurora', self::A));
        $resolver = $this->resolver();
        self::assertSame(['aurora', $dir], [$resolver->resolve('AURORA')?->name, $resolver->resolve('AURORA')?->dir]);
        self::assertSame($dir, $resolver->resolveRevision('Aurora', $record->revision)?->dir);
        self::assertSame(['default', 'aurora'], $resolver->names());

        $this->write($record->markDeleted());
        $resolver->forget();
        self::assertNull($resolver->resolve('Aurora'), 'its folder is hidden in any case');
    }

    public function testARestoredFolderIsTheFolderWithARevision(): void
    {
        $this->file('themes/Aurora/theme.json');
        $this->version('aurora', self::A);
        $record = $this->write(
            ThemeRecord::installed('aurora', ThemeRecord::FOLDER)->replacedBy(self::A)->restored(),
        );
        $resolver = $this->resolver();
        [$name, $dir, $revision, $version, $source] = self::facts($resolver->resolve('aurora'));
        self::assertSame(['aurora', $record->revision, null, 'folder'], [$name, $revision, $version, $source]);
        self::assertSame('aurora', strtolower(basename($dir)));
        self::assertFileExists($dir . '/theme.json');
        self::assertSame(['default', 'aurora'], $resolver->names());

        exec('rm -rf ' . escapeshellarg($this->themes . '/Aurora'));
        $resolver->forget();
        self::assertNull($resolver->resolve('aurora'), 'a folder that is gone is gone, as with no record');
        self::assertSame(['default'], $resolver->names());
    }

    public function testTheResolverRemembersUntilForgotten(): void
    {
        $first = $this->version('aurora', self::A);
        $second = $this->version('aurora', self::B);
        $old = $this->write(ThemeRecord::installed('aurora', self::A));
        $resolver = $this->resolver();
        $unit = $resolver->unit();
        self::assertSame($first, $resolver->resolve('aurora')?->dir);
        self::assertNull($resolver->resolve('birch'));

        $new = $this->write($old->replacedBy(self::B));
        $this->file('themes/birch/theme.json');
        self::assertSame($first, $resolver->resolve('aurora')?->dir);
        self::assertSame($first, $resolver->resolve('Aurora')?->dir, 'and by any case of its name');
        self::assertNull($resolver->resolve('birch'));
        self::assertSame($unit, $resolver->unit());

        $resolver->forget();
        self::assertNotSame($unit, $resolver->unit());
        self::assertSame($second, $resolver->resolve('aurora')?->dir);
        self::assertSame($new->revision, $resolver->resolve('aurora')?->revision);
        self::assertSame('folder', $resolver->resolve('birch')?->source);
    }

    public function testARevisionIsServedFromTheVersionItNamed(): void
    {
        $a = $this->version('aurora', self::A);
        $b = $this->version('aurora', self::B);
        $c = $this->version('aurora', self::C);
        $one = ThemeRecord::installed('aurora', self::A);
        $two = $one->replacedBy(self::B);
        $three = $two->replacedBy(self::C);
        $this->write($three);
        $resolver = $this->resolver();
        foreach ([[$one, $a, self::A], [$two, $b, self::B], [$three, $c, self::C]] as [$record, $dir, $version]) {
            self::assertSame(
                ['aurora', $dir, $record->revision, $version, 'installed'],
                self::facts($resolver->resolveRevision('aurora', $record->revision)),
            );
        }
        foreach (['ffffffffffffffff', '', '../' . self::A] as $unknown) {
            self::assertNull($resolver->resolveRevision('aurora', $unknown));
        }
        $this->write($three->without(self::A));
        $resolver->forget();
        self::assertNull($resolver->resolveRevision('aurora', $one->revision));
    }

    public function testForgettingReleasesTheLease(): void
    {
        $a = $this->version('aurora', self::A);
        $b = $this->version('aurora', self::B);
        $old = ThemeRecord::installed('aurora', self::A);
        $this->write($old->replacedBy(self::B));
        $resolver = $this->resolver();
        $resolver->resolve('aurora');
        self::assertTrue(ThemeLease::heldByAnyone($b));
        self::assertFalse(ThemeLease::heldByAnyone($a));
        $resolver->resolveRevision('aurora', $old->revision);
        self::assertTrue(ThemeLease::heldByAnyone($a));
        $resolver->forget();
        self::assertFalse(ThemeLease::heldByAnyone($a));
        self::assertFalse(ThemeLease::heldByAnyone($b));
    }

    /**
     * Cleanup's order is: the record without the version, then its folder. A reader that had read the
     * old record and then waited for the lease must not be given the folder that is going.
     */
    public function testAVersionDroppedWhileWaitingForItsLeaseIsNotServed(): void
    {
        $this->version('aurora', self::A);
        $b = $this->version('aurora', self::B);
        $this->write(ThemeRecord::installed('aurora', self::A));
        $script = dirname(__DIR__, 2) . '/fixtures/theme_store_child.php';
        $child = proc_open(
            [PHP_BINARY, $script, 'drop', $this->themes, 'aurora', self::A, self::B],
            [['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($child);
        try {
            self::assertSame("alone\n", fgets($pipes[1]));
            self::assertSame($b, $this->resolver()->resolve('aurora')?->dir);
        } finally {
            proc_terminate($child, 9);
            proc_close($child);
        }
    }

    /** A lost lease file does not take the site down: the version is named and whole. */
    public function testAVersionWithNoLeaseFileIsStillServed(): void
    {
        $dir = $this->version('aurora', self::A);
        unlink($dir . '.lease');
        $this->write(ThemeRecord::installed('aurora', self::A));
        self::assertSame($dir, $this->resolver()->resolve('aurora')?->dir);
    }

    #[DataProvider('unsafeVersions')]
    public function testVersionDirBuildsNoPathFromAnythingElse(string $name, string $version): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->resolver()->versionDir($name, $version);
    }

    /** @return iterable<string, array{string, string}> */
    public static function unsafeVersions(): iterable
    {
        yield 'a name that climbs' => ['..', self::A];
        yield 'a version that climbs' => ['aurora', '..'];
        yield 'the hand-copied folder is not a version' => ['aurora', 'folder'];
    }
}
