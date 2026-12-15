<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Core\Tests\Support\ThemeStoreFolder;
use Thallo\Render\RenderThemeValidator;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeLease;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\Store\WaitingVersion;

/**
 * Which folder a theme's name means. A theme with no record is found as it always was; one with a
 * record is whatever the record says, and stays that for the whole request or job.
 */
final class ThemeResolverTest extends TestCase
{
    use ChildProcesses;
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

    public function testAThemeWithNothingWaitingIsReadAsTodayAndAsksNothing(): void
    {
        $this->version('aurora', self::A);
        $a = $this->write(ThemeRecord::installed('aurora', self::A));
        $themes = new ThemeResolver($this->themes, '', static fn () => self::fail('Unexpected confirmation query.'));
        self::assertSame(self::A, $themes->resolve('aurora')?->version);
        self::assertSame(self::A, $themes->resolveRevision('aurora', $a->revision)?->version);
        self::assertNull($themes->resolve('nothing'));
        self::assertContains('aurora', $themes->names());
    }

    public function testARequestKeepsItsAnswerThroughTheCommit(): void
    {
        $this->version('aurora', self::A);
        $this->version('aurora', self::B);
        $a = $this->write(ThemeRecord::installed('aurora', self::A));
        $new = $a->replacedBy(self::B);
        $note = WaitingVersion::fromRecord($new, true);
        $records = new ThemeRecords($this->themes);
        $records->note($note);
        $answer = false;
        $calls = 0;
        $resolver = new ThemeResolver($this->themes, '', function ($id) use ($note, &$answer, &$calls): bool {
            self::assertSame($note->id, $id);
            $calls++;
            return $answer;
        });
        self::assertNull($resolver->resolveRevision('aurora', $new->revision));
        $answer = true;
        self::assertSame(self::A, $resolver->resolve('AURORA')?->version);
        self::assertNull($resolver->previous('aurora'));
        self::assertSame(1, $calls);
        $resolver->forget();
        self::assertSame(self::B, $resolver->resolveRevision('aurora', $new->revision)?->version);
        self::assertSame(self::A, $resolver->previous('aurora')?->version);
        self::assertSame($new->revision, $resolver->resolve('aurora')?->revision);
        self::assertSame(2, $calls);
        self::assertEquals($a, $records->read('aurora'));
    }

    public function testWithNoDatabaseTheLastConfirmedVersionIsServed(): void
    {
        $this->version('aurora', self::A);
        $this->version('aurora', self::B);
        $a = $this->write(ThemeRecord::installed('aurora', self::A));
        $new = $a->replacedBy(self::B);
        (new ThemeRecords($this->themes))->note(WaitingVersion::fromRecord($new, true));
        foreach ([null, static fn () => null] as $ask) {
            $resolver = new ThemeResolver($this->themes, '', $ask);
            self::assertSame(self::A, $resolver->resolve('aurora')?->version);
            self::assertNull($resolver->resolveRevision('aurora', $new->revision));
        }
    }

    public function testAFirstInstallIsListedOnlyOnceConfirmed(): void
    {
        $this->version('aurora', self::A);
        $a = ThemeRecord::installed('aurora', self::A);
        (new ThemeRecords($this->themes))->note(WaitingVersion::fromRecord($a, true));
        foreach ([false, true] as $answer) {
            $resolver = new ThemeResolver($this->themes, '', static fn () => $answer);
            self::assertSame($answer, in_array('aurora', $resolver->names(), true));
            self::assertSame($answer, $resolver->hasRecord('aurora'));
            self::assertSame($answer ? self::A : null, $resolver->resolve('aurora')?->version);
        }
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

    /** RENDER_THEME may be any path that is a folder. It has no record, so nothing about it changes. */
    public function testAPathInRenderThemeGoesOnWorking(): void
    {
        $this->file('shared/theme.json');
        $this->file('themes/.mine/theme.json');
        $this->file('themes/aurora/theme.json');
        $this->version('birch', self::A);
        $resolver = $this->resolver();
        foreach (['../shared', '.mine', './aurora', 'aurora/', 'aurora/../../shared'] as $name) {
            self::assertSame(
                [$name, $this->themes . '/' . $name, null, null, 'folder'],
                self::facts($resolver->resolve($name)),
            );
        }
        self::assertNull($resolver->resolve('../nowhere'));
        self::assertNull($resolver->resolve("aurora\0"));
        self::assertSame(['default', 'aurora'], $resolver->names(), 'and it is not offered');
    }

    /** @return iterable<string, array{string}> */
    public static function hidden(): iterable
    {
        yield 'the installed versions' => ['.installed'];
        yield 'in other letters, where the disk allows it' => ['.INSTALLED/aurora'];
        yield 'one of them' => ['.installed/aurora/' . self::A];
        yield 'one by a way round' => ['aurora/../.installed/aurora/' . self::A];
        yield 'by a longer way' => ['../themes/./.installed//aurora/' . self::A . '/'];
        yield 'through a link' => ['linked'];
        yield 'what waits to be installed' => ['.incoming-33/1/theme'];
        yield 'of another system user' => ['.incoming-1000/1/theme'];
        yield 'in other letters' => ['.Incoming-33/1/theme'];
        yield 'on its way there' => ['.incoming-33-0123456789abcdef'];
        yield 'out of it again' => ['.installed/../aurora'];
        yield 'out of it by a link' => ['.installed/out'];
        yield 'through a link to a link out of it' => ['via'];
        yield 'through a link that names it on its way' => ['round'];
    }

    #[DataProvider('hidden')]
    public function testAFolderNoRecordNamesIsNeverResolved(string $name): void
    {
        symlink($this->version('aurora', self::A), $this->themes . '/linked');
        $this->file('themes/aurora/theme.json');
        $this->file('themes/.incoming-33/1/theme/theme.json');
        $this->file('themes/.incoming-1000/1/theme/theme.json');
        $this->file('themes/.incoming-33-0123456789abcdef/theme.json');
        $this->file('elsewhere/theme.json');
        symlink($this->base . '/elsewhere', $this->themes . '/.installed/out');
        symlink('.installed/out', $this->themes . '/via');
        symlink('.incoming-33/../../elsewhere', $this->themes . '/round');
        self::assertNull($this->resolver()->resolve($name));
    }

    /** Only in themes/ does the name mean anything. */
    public function testAFolderElsewhereMayBeCalledThat(): void
    {
        $this->file('.incoming-2025/aurora/theme.json');
        self::assertNotNull($this->resolver()->resolve('../.incoming-2025/aurora'));
    }

    /** The folders may themselves be links to storage elsewhere, and are closed by that way too. */
    public function testInstalledVersionsKeptElsewhereAreNotResolvedThere(): void
    {
        $this->file('storage/installed/aurora/' . self::A . '/theme.json');
        symlink($this->base . '/storage/installed', $this->themes . '/.installed');
        self::assertNull($this->resolver()->resolve('../storage/installed/aurora/' . self::A));
        self::assertNotNull($this->resolver()->resolve('../storage'));
        self::assertNull($this->resolver()->resolve('.installed/../installed'), 'nor by going through the link');
    }

    /** A link that goes round in circles is no theme, and does not hold the site up. */
    public function testALinkThatLeadsNowhereIsNoTheme(): void
    {
        $this->version('aurora', self::A);
        symlink('two', $this->themes . '/one');
        symlink('one', $this->themes . '/two');
        self::assertNull($this->resolver()->resolve('one'));
    }

    /** What an owner chooses is held to a plain name, however loadable the theme a path leads to. */
    public function testAThemeChosenInTheAdminCannotBeAPath(): void
    {
        ThemeFixture::write($this->base . '/shared', 'shared');
        ThemeFixture::write($this->themes . '/aurora', 'aurora');
        $validator = new RenderThemeValidator($this->themes);
        self::assertTrue($validator->isValidTheme('aurora'));
        foreach (['../shared', 'aurora/../../shared', 'aurora/', './aurora', '.installed', "aurora\n"] as $path) {
            self::assertFalse($validator->isValidTheme($path), $path);
        }
    }

    #[DataProvider('unusable')]
    public function testAnUnusableRecordsFolderNeverServesTheHandCopiedFolder(string $how): void
    {
        $this->file('themes/aurora/theme.json');
        $this->spoilRecordsFolder($how);
        $resolver = $this->resolver();
        foreach ([fn () => $resolver->resolve('aurora'), fn () => $resolver->names()] as $ask) {
            try {
                $ask();
                self::fail('it served or listed the folder');
            } catch (ThemeConfigError $e) {
                self::assertStringContainsString($this->themes . '/.installed', $e->getMessage());
            }
        }
        self::assertSame('pack', $resolver->resolve('default')?->source, 'the shipped theme needs no record');
    }

    /** @return iterable<string, array{string}> */
    public static function unusable(): iterable
    {
        return ThemeRecordsTest::unusable();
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
        self::assertSame(['default', 'Aurora'], $resolver->names(), 'listed as its overrides were saved');

        $this->write($record->markDeleted());
        $resolver->forget();
        self::assertNull($resolver->resolve('Aurora'), 'its folder is hidden in any case');
    }

    /** A Replace has to reach the theme however RENDER_THEME spells its folder. */
    public function testAPathThatIsAThemesFolderIsThatTheme(): void
    {
        $this->file('themes/aurora/templates/index.twig');
        $this->file('themes/birch/theme.json');
        $this->file('shared/theme.json');
        symlink($this->themes . '/aurora', $this->base . '/current');
        symlink($this->themes . '/aurora', $this->themes . '/linked');
        $dir = $this->version('aurora', self::A);
        $record = $this->write(ThemeRecord::installed('aurora', self::A));
        $resolver = $this->resolver();
        $spellings = [
            'aurora/', './aurora', 'aurora/.', './Aurora', '../themes//aurora', 'birch/../aurora',
            'aurora/templates/..', '../current',
        ];
        foreach ($spellings as $name) {
            self::assertSame($dir, $resolver->resolve($name)?->dir, $name);
            self::assertSame('aurora', $resolver->resolve($name)?->name, $name);
            self::assertSame($dir, $resolver->resolveRevision($name, $record->revision)?->dir, $name);
        }
        foreach (['linked', './linked', 'birch/', '../shared', 'aurora/templates', '.', ''] as $name) {
            self::assertSame($this->themes . '/' . $name, $resolver->resolve($name)?->dir, $name);
        }
    }

    public function testAPathFindsAThemeThatWasNeverAFolder(): void
    {
        $dir = $this->version('aurora', self::A);
        $record = $this->write(ThemeRecord::installed('aurora', self::A));
        $resolver = $this->resolver();
        self::assertSame($dir, $resolver->resolve('./aurora')?->dir);
        self::assertSame($dir, $resolver->resolve('aurora/')?->dir);

        $this->file('themes/aurora/theme.json');
        $this->write($record->markDeleted());
        $resolver->forget();
        self::assertNull($resolver->resolve('./aurora'), 'a deleted theme is not served by another spelling');
    }

    public function testThePathOfAnAppThemeCalledDefaultIsNoRecords(): void
    {
        $this->file('themes/default/theme.json');
        $this->file('themes/.installed/default.json', '{');
        self::assertSame($this->themes . '/./default', $this->resolver()->resolve('./default')?->dir);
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
        self::assertSame(['default', 'Aurora'], $resolver->names());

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
        self::assertSame('folder', $resolver->resolve('birch')?->source, 'one that was not there can be made');
        exec('rm -rf ' . escapeshellarg($this->themes . '/birch'));
        self::assertSame('folder', $resolver->resolve('birch')?->source, 'and is then remembered too');
        self::assertSame($unit, $resolver->unit());

        $resolver->forget();
        self::assertNotSame($unit, $resolver->unit());
        self::assertSame($second, $resolver->resolve('aurora')?->dir);
        self::assertSame($new->revision, $resolver->resolve('aurora')?->revision);
        self::assertNull($resolver->resolve('birch'));
    }

    /** Whether or not it is there: a name is spoken for before anything is installed under it. */
    public function testItTellsWhichNameASpellingMeans(): void
    {
        $resolver = new ThemeResolver($this->themes, $this->base . '/pack');
        self::assertTrue($resolver->means('aurora/', 'aurora'), 'no themes folder yet');
        self::assertTrue($resolver->means('./aurora', 'aurora'), 'no themes folder yet');

        $this->file('themes/birch/theme.json');
        $this->file('shared/theme.json');
        $this->file('outside/theme.json');
        symlink($this->base . '/outside', $this->themes . '/linked');
        symlink($this->themes . '/birch', $this->base . '/way-in');
        foreach (['aurora', 'birch'] as $name) {
            $other = $name === 'aurora' ? 'birch' : 'aurora';
            foreach ([$name, ucfirst($name), "{$name}/", "./{$name}", "../themes/{$name}/.", "./{$name}//"] as $given) {
                self::assertTrue($resolver->means($given, $name), $given);
                self::assertTrue($resolver->means($given, ucfirst($name)), $given);
                self::assertFalse($resolver->means($given, $other), $given);
            }
        }
        self::assertTrue($resolver->means('../way-in', 'birch'));
        foreach (['../shared', '../outside', '', '.', '..', 'aurora/inner', 'aurora-2', '../aurora'] as $given) {
            foreach (['aurora', 'birch', 'shared', 'linked'] as $name) {
                self::assertFalse($resolver->means($given, $name), "{$given} is not {$name}");
            }
        }
        // The pack's theme goes by one spelling only; Default would be a folder of the site's.
        self::assertTrue($resolver->means('default', 'default'));
        foreach (['Default', 'default/', './default'] as $given) {
            self::assertFalse($resolver->means($given, 'default'), $given);
        }
    }

    /** The way there counts, not where it ends: without the folder a link by way of it leads nowhere. */
    public function testItTellsWhoseFolderALinkLeadsThrough(): void
    {
        $this->file('themes/aurora/theme.json');
        $this->file('themes/aurora/inner/theme.json');
        $this->file('themes/birch/theme.json');
        $this->file('shared/theme.json');
        symlink('aurora', $this->themes . '/one');
        symlink('../themes/./one/', $this->themes . '/two');
        symlink('aurora/../birch', $this->themes . '/round');
        symlink($this->base . '/shared', $this->themes . '/maple');
        symlink('maple', $this->themes . '/by-maple');
        symlink('oak', $this->themes . '/dangling');
        symlink('loop', $this->themes . '/loop');
        $resolver = new ThemeResolver($this->themes, $this->base . '/pack');

        foreach (['one', 'one/', '../themes/one/', 'two', './two', 'aurora/inner', 'round'] as $given) {
            self::assertTrue($resolver->isServedThrough($given, 'aurora'), $given);
            self::assertTrue($resolver->isServedThrough($given, 'Aurora'), $given);
        }
        self::assertTrue($resolver->isServedThrough('two', 'one'));
        self::assertTrue($resolver->isServedThrough('round', 'birch'));
        self::assertTrue($resolver->isServedThrough('by-maple', 'maple'));
        $not = [
            ['one', 'two'], ['one', 'birch'], ['../shared', 'maple'], ['by-maple', 'aurora'], ['dangling', 'oak'],
            ['loop', 'aurora'], ['gone', 'aurora'], ['default', 'aurora'], ['one', 'default'], ['one', ''],
        ];
        foreach ($not as [$given, $name]) {
            self::assertFalse($resolver->isServedThrough($given, $name), "{$given} is not by way of {$name}");
        }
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

    /**
     * Cleanup's whole protocol, with nothing retired for an hour first: alone on the lease, the record
     * without the version, its folder, its lease file, let go. Readers resolve and read throughout.
     */
    public function testNoReaderLosesItsFolderWhileThemesAreChangedAndCleaned(): void
    {
        $readers = [];
        for ($i = 0; $i < 3; $i++) {
            $readers[] = $this->startChild('theme_store_child.php', ['read', $this->themes, 'aurora']);
        }
        $records = new ThemeRecords($this->themes);
        $removed = 0;
        try {
            $waiting = [];
            $record = $this->write(ThemeRecord::installed('aurora', $this->markedVersion()));
            foreach ($readers as $reader) {
                $reader->waitFor('reading');
            }
            $until = microtime(true) + 2;
            for ($round = 1; microtime(true) < $until || $removed < 20; $round++) {
                self::assertLessThan($until + 30, microtime(true), 'nothing was ever free to remove');
                if ($round % 10 === 0) {
                    $record = $this->write($record->markDeleted());
                    $waiting = [...$waiting, ...array_unique(array_values($record->revisions))];
                } elseif ($round % 3 === 0 && $record->previous !== null) {
                    $record = $this->write($record->restored());
                } else {
                    $record = $this->write($record->replacedBy($this->markedVersion()));
                }
                foreach ([...array_keys($record->retired), ...$waiting] as $version) {
                    $dir = $this->themes . '/.installed/aurora/' . $version;
                    $lease = ThemeLease::takeAlone($dir);
                    if ($lease === null) {
                        continue;
                    }
                    $record = $this->write($record->without((string) $version));
                    exec('rm -rf ' . escapeshellarg($dir));
                    unlink($dir . '.lease');
                    $lease->release();
                    $waiting = array_diff($waiting, [$version]);
                    $removed++;
                }
                if ($record->deleted) {
                    $records->remove('aurora');
                    $record = $this->write(ThemeRecord::installed('aurora', $this->markedVersion()));
                }
            }
        } finally {
            foreach ($readers as $reader) {
                $reader->signal('stop');
            }
            $said = array_map(static fn ($reader): string => $reader->finish(), $readers);
        }
        foreach ($said as $lines) {
            self::assertMatchesRegularExpression('/\Areading\n[1-9]\d* reads, 0 lost\n\z/', $lines);
        }
    }

    /** A version whose one file holds its own id. */
    private function markedVersion(): string
    {
        $version = ThemeRecord::newId();
        $this->version('aurora', $version);
        $this->file("themes/.installed/aurora/{$version}/theme.json", $version);
        return $version;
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
