<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Core\Tests\Support\ThemeStoreFolder;
use Thallo\Render\Themes\Store\ThemeCopy;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;

/**
 * The site and a terminal may run as two system users. What waits is each one's own; what is installed is
 * shared through the group of themes/; and a copy has the rights of anything else that is made in themes/.
 */
final class ThemeSharedFolderTest extends TestCase
{
    use ThemeStoreFolder;

    public function testWhatWaitsIsInAFolderOfItsOwnUsersWhoeverMayWriteToThemes(): void
    {
        foreach ([0755, 0775, 02775, 01775, 0777, 01777, 0707] as $themes) {
            exec('rm -rf ' . escapeshellarg($this->themes) . '/.in*');
            chmod($this->themes, $themes);
            $this->under(0, fn () => self::open(new ThemeIncoming($this->themes)));
            self::assertSame(['.', '..', self::incoming()], scandir($this->themes));
            self::assertSame(
                ['700', '700'],
                [$this->rights(self::incoming()), $this->rights(self::incoming() . '/reviews')],
                decoct($themes),
            );
        }
    }

    /** As after a `chmod -R` on themes/. */
    public function testOneThatWasOpenedIsClosedAgain(): void
    {
        $incoming = new ThemeIncoming($this->themes);
        self::open($incoming);
        exec('chmod -R 777 ' . escapeshellarg($this->themes));
        self::open($incoming);
        self::assertSame('700', $this->rights(self::incoming()));
        self::assertSame('700', $this->rights(self::incoming() . '/reviews'));
    }

    /** Whatever else has the name is passed over, as it is, and the next name is free. */
    public function testALinkOrAFileIsPassedOver(): void
    {
        $old = str_repeat('a', 32);
        $this->file("private/{$old}/theme.json");
        chmod($this->base . '/private', 0755);
        symlink($this->base . '/private', $this->themes . '/' . self::incoming());
        $this->file('themes/' . self::incoming() . '-2');
        $incoming = new ThemeIncoming($this->themes);
        self::assertFalse($incoming->isUsable());
        $incoming->sweep(time() + 7200);
        self::open($incoming);
        self::assertSame($this->themes . '/' . self::incoming() . '-3', $incoming->path());
        self::assertTrue($incoming->isUsable());
        self::assertSame(['.', '..', $old], scandir($this->base . '/private'));
        self::assertSame('755', $this->rights('../private'));
    }

    /** The one with something in it, whatever has become of the names before it. */
    public function testOneThatIsInUseStaysInUse(): void
    {
        $first = $this->file('themes/' . self::incoming());
        $incoming = new ThemeIncoming($this->themes);
        self::open($incoming);
        unlink($first);
        self::assertSame($this->themes . '/' . self::incoming() . '-2', $incoming->path());
    }

    public function testWhereEveryNameIsTakenItSaysWhatToDo(): void
    {
        $this->file('themes/' . self::incoming());
        for ($i = 2; $i <= ThemeIncoming::MOST; $i++) {
            $this->file('themes/' . self::incoming() . "-{$i}");
        }
        self::assertSame(
            '"themes/' . self::incoming() . '" on the server is where the site keeps what waits for a decision. It is '
                . 'a file, so it was not used and nothing was changed. Every other name the site could take for it is '
                . 'taken as well. Delete the file, and what else has a name that starts the same, and try again.',
            $this->child('wait', ''),
        );
    }

    /** What a killed process left, or looks like it, is never taken for a folder in use, nor the other way. */
    public function testNamesAreNotMistaken(): void
    {
        $new = self::incoming() . '-new-0123456789abcdef';
        mkdir("{$this->themes}/{$new}");
        $this->file('themes/' . self::incoming());
        $incoming = new ThemeIncoming($this->themes);
        $copy = $incoming->newCopy();
        self::assertSame($this->themes . '/' . self::incoming() . '-2', dirname($copy));
        $incoming->sweep();
        self::assertDirectoryExists("{$this->themes}/{$new}");
        $incoming->sweep(time() + 7200);
        self::assertDirectoryDoesNotExist("{$this->themes}/{$new}");
    }

    /** As a deploy that gives the whole site to one user leaves them. */
    public function testWhatWasHandedToThisUserIsSweptAndGoesOnceItIsEmpty(): void
    {
        $name = str_repeat('a', 32);
        foreach (['.incoming-4711', '.incoming-4711-2', self::incoming() . '-2'] as $dir) {
            $this->file("themes/{$dir}/{$name}/theme.json");
            $this->file("themes/{$dir}/reviews/{$name}.json");
        }
        $notes = $this->file('themes/.incoming-4712/notes.txt');
        // In one that was somebody else's anything may be a link.
        $private = $this->file("private/{$name}.json");
        $this->file('themes/.incoming-4713/x');
        unlink($this->themes . '/.incoming-4713/x');
        symlink($this->base . '/private', $this->themes . '/.incoming-4713/reviews');
        $not = $this->file("themes/.incoming-backup/{$name}/theme.json");
        $incoming = new ThemeIncoming($this->themes);
        $incoming->sweep();
        self::assertFileExists("{$this->themes}/.incoming-4711/{$name}/theme.json");
        $incoming->sweep(time() + 7200);
        self::assertEqualsCanonicalizing(
            ['.incoming-4712', '.incoming-4713', '.incoming-backup'],
            array_values(preg_grep('/^\.in/', scandir($this->themes) ?: []) ?: []),
        );
        self::assertFileExists($notes);
        self::assertFileExists($private);
        self::assertFileExists($not);
    }

    public function testOneWithNothingLeftInItIsRemoved(): void
    {
        $incoming = new ThemeIncoming($this->themes);
        $incoming->tidy();
        $copy = $incoming->newCopy();
        $incoming->tidy();
        self::assertDirectoryExists($copy);
        rmdir($copy);
        $review = $this->file('themes/' . self::incoming() . '/reviews/' . str_repeat('a', 32) . '.json');
        $incoming->tidy();
        self::assertFileExists($review);
        unlink($review);
        $incoming->tidy();
        self::assertSame(['.', '..'], scandir($this->themes));
    }

    /** Another process of this user may find the folder empty and remove it at any moment. */
    public function testWhatIsMadeInItIsMadeAgainWhereItWentMeanwhile(): void
    {
        $incoming = new ThemeIncoming($this->themes);
        $times = 0;
        $made = $incoming->in(static function (string $dir) use (&$times, $incoming): ?string {
            $times++ > 0 ?: $incoming->tidy();
            return @mkdir($dir . '/made') ? $dir . '/made' : null;
        });
        self::assertSame(2, $times);
        self::assertDirectoryExists($made);
        $this->expectException(\RuntimeException::class);
        $incoming->in(static fn (string $dir) => null);
    }

    public function testProcessesOfOneUserDoNotGetInEachOthersWay(): void
    {
        $children = [];
        foreach ([1, 2, 3, 4] as $i) {
            $children[$i] = popen($this->command('busy', ''), 'r');
        }
        $said = array_map(static fn ($child): string => (string) stream_get_contents($child), $children);
        array_map(pclose(...), $children);
        self::assertSame(array_fill_keys([1, 2, 3, 4], "300 made, 0 failed\n"), $said);
        self::assertSame(['.', '..'], scandir($this->themes));
    }

    /** @return iterable<string, array{string, string}> */
    public static function disks(): iterable
    {
        $mine = '.incoming-' . posix_geteuid();
        yield 'somebody else\'s' => ['others', "{$mine}-2\n"];
        yield 'where everything belongs to one user' => ['one-owner', ".incoming-4712\n"];
        yield 'where PHP does not know the user' => ['no-posix', "{$mine}\n"];
    }

    #[DataProvider('disks')]
    public function testWhoseAFolderIs(string $disk, string $expected): void
    {
        if ($disk === 'others') {
            mkdir($this->themes . '/' . self::incoming());
        }
        // The second time it is there already.
        foreach ([1, 2] as $time) {
            self::assertStringStartsWith($expected, $this->child('wait', $disk) . "\n", "time {$time}");
        }
    }

    public function testTheFolderOfAnotherUserIsLeftAloneWithoutAWord(): void
    {
        $name = str_repeat('a', 32);
        $theirs = $this->file("themes/.incoming-4711/{$name}/theme.json");
        $this->file('themes/' . self::incoming() . "-2/{$name}/theme.json");
        // Nothing is lost with one that is empty.
        mkdir($this->themes . '/.incoming-4712/reviews', 0755, true);
        self::assertSame('', $this->child('sweep', 'others'));
        self::assertFileExists($theirs);
        self::assertSame(['.', '..', '.incoming-4711'], scandir($this->themes));
    }

    /** With a sticky bit each user of the group only changes what is their own in themes/. */
    public function testWhatIsInstalledIsSharedWithAGroupThatMayChangeWhatIsInThemes(): void
    {
        $cases = [
            0755 => '755', 0750 => '755', 0775 => '775', 0770 => '775', 0777 => '775', 0707 => '755',
            01775 => '755', 01777 => '755',
        ];
        foreach ($cases as $themes => $rights) {
            exec('rm -rf ' . escapeshellarg($this->themes) . '/.installed');
            chmod($this->themes, $themes);
            $this->under(0077, $this->install(...));
            self::assertSame(
                [$rights, '644'],
                [$this->rights('.installed'), $this->rights('.installed/aurora.json')],
                decoct($themes),
            );
            self::assertSame(filegroup($this->themes), filegroup($this->themes . '/.installed'));
        }
    }

    /** The group is the one of themes/, also where the system would give a new folder the user's own. */
    public function testTheGroupIsTheOneOfThemes(): void
    {
        $this->giveThemesAnotherGroup();
        chmod($this->themes, 0775);
        $this->install();
        clearstatcache(true);
        self::assertSame(filegroup($this->themes), filegroup("{$this->themes}/.installed"));
        self::assertSame('775', $this->rights('.installed'));
    }

    /** Made before, when only its owner could write there. */
    public function testOneThatIsThereAlreadyIsOpenedToTheGroup(): void
    {
        mkdir($this->themes . '/.installed', 0755);
        chmod($this->themes, 0775);
        $this->install();
        self::assertSame('775', $this->rights('.installed'));
    }

    /** Somebody gave it those rights, and this user cannot give it better ones. */
    public function testOneWhoseGroupCannotBeSetStaysAsItIs(): void
    {
        chmod($this->themes, 0775);
        mkdir($this->themes . '/.installed');
        foreach ([0775, 0755, 0700] as $rights) {
            chmod($this->themes . '/.installed', $rights);
            self::assertSame('written', $this->child('install', 'no-group'));
            self::assertSame(decoct($rights), $this->rights('.installed'));
        }
    }

    /** It may lead to anything of this user's. */
    public function testWhatALinkLeadsToIsNotOpened(): void
    {
        mkdir($this->base . '/private', 0700);
        symlink($this->base . '/private', $this->themes . '/.installed');
        chmod($this->themes, 0775);
        $this->install();
        self::assertSame('700', $this->rights('../private'));
    }

    /** @return iterable<string, array{int, int}> */
    public static function umasks(): iterable
    {
        foreach ([0022, 0002, 0077, 0] as $umask) {
            foreach ([0755, 0775, 02775, 0777, 02777] as $themes) {
                yield sprintf('umask %03o, themes/ %04o', $umask, $themes) => [$umask, $themes];
            }
        }
    }

    /** Also where the folder for what waits was made before themes/ was as it is now. */
    #[DataProvider('umasks')]
    public function testACopyHasTheRightsOfWhatIsMadeInThemes(int $umask, int $themes): void
    {
        self::open(new ThemeIncoming($this->themes));
        chmod($this->themes, $themes);
        $this->under($umask, $this->copyBothWays(...));
        self::assertSame($this->about('plain'), $this->about('copy'));
    }

    public function testACopyHasTheGroupOfWhatIsMadeInThemes(): void
    {
        self::open(new ThemeIncoming($this->themes));
        $this->giveThemesAnotherGroup();
        chmod($this->themes, 02775);
        $this->copyBothWays();
        self::assertSame($this->about('plain'), $this->about('copy'));
        self::assertStringEndsWith(':' . filegroup($this->themes), $this->about('copy')['assets/a.css']);
    }

    /** With one the system goes by that list, and not by the umask. */
    public function testACopyHasTheAccessListThatThemesHandsOn(): void
    {
        foreach (['before' => false, 'after' => true] as $when => $isThere) {
            exec('rm -rf ' . escapeshellarg($this->themes) . '/.in* ' . escapeshellarg($this->themes) . '/*');
            !$isThere ?: self::open(new ThemeIncoming($this->themes));
            exec('setfacl -d -m u:65534:rwX ' . escapeshellarg($this->themes) . ' 2>&1', result_code: $failed);
            if ($failed !== 0) {
                self::markTestSkipped('There are no access lists here.');
            }
            $this->copyBothWays();
            foreach (['', '/assets', '/assets/a.css', '/theme.json'] as $path) {
                $lists = [];
                foreach (['plain', 'copy'] as $name) {
                    $lists[] = shell_exec('getfacl -cpn ' . escapeshellarg("{$this->themes}/{$name}{$path}"));
                }
                self::assertStringContainsString('user:65534:rw', (string) $lists[0]);
                self::assertSame($lists[0], $lists[1], "{$when}: {$path}");
            }
            exec('setfacl -b ' . escapeshellarg($this->themes));
        }
    }

    /** What was copied has to be what was reviewed, also where the copy is as true as can be. */
    public function testACopyOfWhatWasNotReviewedIsNotTrue(): void
    {
        $this->file('source/theme.json', '{"name": "source"}');
        $this->file('source/a.css', 'reviewed');
        $source = $this->base . '/source';
        $reviewed = ThemeFiles::fingerprint($source, true);
        $incoming = new ThemeIncoming($this->themes);
        self::assertTrue(ThemeCopy::ofTheme($incoming, $source, 'source', 'copy')->isTrueTo($source, $reviewed));
        $this->file('source/a.css', 'another');
        $copy = ThemeCopy::ofTheme($incoming, $source, 'source', 'copy');
        self::assertFalse($copy->isTrueTo($source, $reviewed));
        // It is back as it was, and the copy is not of that.
        $this->file('source/a.css', 'reviewed');
        self::assertFalse($copy->isTrueTo($source, $reviewed));
        self::assertFalse($copy->isTrueTo($source, null));
    }

    private function install(): void
    {
        (new ThemeRecords($this->themes))->write(ThemeRecord::installed('aurora', ThemeRecord::newId()));
    }

    /** As `plain` is how every copy was made before there was a folder for what waits. */
    private function copyBothWays(): void
    {
        $this->file('source/theme.json', '{}');
        $this->file('source/assets/a.css');
        chmod($this->base . '/source/assets/a.css', 0600);
        $plain = $this->themes . '/plain';
        mkdir($plain, 0755);
        mkdir($plain . '/assets', 0755);
        foreach (['theme.json', 'assets/a.css'] as $file) {
            copy("{$this->base}/source/{$file}", "{$plain}/{$file}");
        }
        ThemeCopy::ofTheme(new ThemeIncoming($this->themes), $this->base . '/source', 'source', 'copy')
            ->moveTo($this->themes . '/copy');
    }

    /** @return array<string, string> rights, the setgid bit among them, and the group */
    private function about(string $name): array
    {
        clearstatcache(true);
        $about = [];
        foreach (['', 'assets', 'assets/a.css', 'theme.json'] as $path) {
            $is = stat("{$this->themes}/{$name}/{$path}") ?: [];
            $about[$path] = decoct($is['mode'] & 07777) . ':' . $is['gid'];
        }
        return $about;
    }

    private function giveThemesAnotherGroup(): void
    {
        $others = array_diff(posix_getgroups(), [filegroup($this->themes)]);
        if ($others === [] || !@chgrp($this->themes, (int) end($others))) {
            self::markTestSkipped('This user is in one group only.');
        }
    }

    private function under(int $umask, \Closure $do): void
    {
        $was = umask($umask);
        try {
            $do();
        } finally {
            umask($was);
        }
    }

    /** A process of its own, which finds another disk than this one. */
    private function child(string $do, string $disk): string
    {
        return trim((string) shell_exec($this->command($do, $disk)));
    }

    private function command(string $do, string $disk): string
    {
        $command = [PHP_BINARY, dirname(__DIR__, 2) . '/fixtures/theme_folder_child.php', $do, $this->themes, $disk];
        return implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1';
    }

    private function rights(string $path): string
    {
        clearstatcache(true);
        return decoct((int) fileperms("{$this->themes}/{$path}") & 0777);
    }
}
