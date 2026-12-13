<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Core\Tests\Support\ThemeStoreFolder;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeRights;

/**
 * What the administrator of the server makes in themes/ belongs to whoever has themes/, so that the site can
 * replace and delete it. All but the first need the administrator: as root in a container.
 */
final class ThemeHandOverTest extends TestCase
{
    use ThemeStoreFolder;

    private const OWNER = 12345;
    private const GROUP = 12346;

    public function testForAnybodyElseNothingChanges(): void
    {
        if (posix_geteuid() === 0) {
            self::markTestSkipped('This is about a user who is not root.');
        }
        $version = $this->version('aurora', str_repeat('a', 16));
        $cwd = getcwd();
        $before = $this->owners($version);
        ThemeRights::handOver($version, $this->themes);
        self::assertSame($before, $this->owners($version));
        self::assertSame($cwd, getcwd());
    }

    public function testAVersionGoesWithEverythingInIt(): void
    {
        $this->asRoot();
        $version = $this->version('aurora', str_repeat('a', 16));
        $this->file("themes/.installed/aurora/{$this->id()}/assets/img/a.png");
        $cwd = getcwd();
        ThemeRights::handOver($version, $this->themes);

        $owners = $this->owners($version);
        self::assertCount(5, $owners);
        self::assertSame([self::OWNER . ':' . self::GROUP], array_values(array_unique($owners)));
        self::assertSame(['0:0'], array_values($this->owners($version . '.lease')), 'only what was asked for');
        self::assertSame($cwd, getcwd());
    }

    /** Not a link, nor what it leads to, nor another user's file, nor one that has a second name. */
    public function testItGivesAwayNothingThatWasNotMadeHere(): void
    {
        $this->asRoot();
        $version = $this->version('aurora', $this->id());
        $secret = $this->file('private/secret');
        $named = $this->file('private/named');
        symlink(dirname($secret), $version . '/folder');
        symlink($secret, $version . '/file');
        link($named, $version . '/second');
        chown($this->file("themes/.installed/aurora/{$this->id()}/theirs"), 777);
        ThemeRights::handOver($version, $this->themes);

        self::assertSame(['0:0'], array_values(array_unique($this->owners($this->base . '/private'))));
        self::assertSame(0, lstat($version . '/folder')['uid']);
        self::assertSame(0, lstat($version . '/file')['uid']);
        self::assertSame(777, lstat($version . '/theirs')['uid']);
        self::assertSame(self::OWNER, lstat($version . '/theme.json')['uid']);

        symlink($version, $this->base . '/to-it');
        chown($version . '/theme.json', 0);
        ThemeRights::handOver($this->base . '/to-it', $this->themes);
        self::assertSame(0, lstat($version . '/theme.json')['uid']);
    }

    public function testAFolderGoesWhenItWasMadeJustNow(): void
    {
        $this->asRoot();
        $cwd = getcwd();
        $new = $this->themes . '/.installed/aurora';
        $there = $this->themes . '/.installed/borealis';
        mkdir($there, 0755, true);
        chown(dirname($new), self::OWNER);
        ThemeRights::haveFolderOfTheSite($new, $this->themes);
        ThemeRights::haveFolderOfTheSite($there, $this->themes);

        self::assertSame([$new => self::OWNER . ':' . self::GROUP], $this->owners($new));
        self::assertSame([$there => '0:0'], $this->owners($there));
        self::assertSame($cwd, getcwd());
    }

    /** Where the folder it is made in is the administrator's, so is what is made there. */
    public function testAFolderThatALinkPutsAmongTheAdministratorsIsNotGivenAway(): void
    {
        $this->asRoot();
        $private = dirname($this->file('private/secret'));
        symlink($private, $this->themes . '/.installed');
        ThemeRights::haveFolderOfTheSite($this->themes . '/.installed/aurora', $this->themes);

        self::assertSame(['0:0'], array_values(array_unique($this->owners($private))));
    }

    public function testAnybodyElseMakesTheFolderAsWell(): void
    {
        $dir = $this->themes . '/.installed';
        ThemeRights::haveFolderOfTheSite($dir, $this->themes);
        self::assertDirectoryExists($dir);
        $this->expectExceptionMessage("Cannot create {$dir}/a/b.");
        ThemeRights::haveFolderOfTheSite($dir . '/a/b', $this->themes);
    }

    public function testARecordGoesAsWell(): void
    {
        $this->asRoot();
        $records = new ThemeRecords($this->themes);
        $record = ThemeRecord::installed('aurora', $this->id());
        $records->write($record);
        $records->write($record->replacedBy(str_repeat('b', 16)));

        $dir = $this->themes . '/.installed';
        self::assertSame(
            [$dir => self::OWNER . ':' . self::GROUP, "{$dir}/aurora.json" => self::OWNER . ':' . self::GROUP],
            $this->owners($dir),
        );
    }

    private function id(): string
    {
        return str_repeat('a', 16);
    }

    private function asRoot(): void
    {
        if (posix_geteuid() !== 0) {
            self::markTestSkipped('Only root can give files away.');
        }
        chown($this->themes, self::OWNER);
        chgrp($this->themes, self::GROUP);
    }

    /** @return array<string,string> path => user:group, of it and everything in it, no link followed */
    private function owners(string $path): array
    {
        clearstatcache(true);
        $is = lstat($path);
        self::assertIsArray($is);
        $owners = [$path => "{$is['uid']}:{$is['gid']}"];
        foreach (is_dir($path) && !is_link($path) ? array_diff(scandir($path) ?: [], ['.', '..']) : [] as $entry) {
            $owners += $this->owners("{$path}/{$entry}");
        }
        return $owners;
    }
}
