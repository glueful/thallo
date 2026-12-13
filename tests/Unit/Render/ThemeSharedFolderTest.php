<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\TestCase;
use Thallo\Core\Tests\Support\ThemeStoreFolder;
use Thallo\Render\Themes\Store\ThemeCopy;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;

/**
 * Who may use what Thallo keeps in themes/: its owner, and whoever may write to themes/ through its group,
 * as where a deploy user and the site's own user share one.
 */
final class ThemeSharedFolderTest extends TestCase
{
    use ThemeStoreFolder;

    public function testOnlyAGroupThatMayWriteToThemesIsLetIn(): void
    {
        $cases = [
            0755 => '700', 0750 => '700', 0775 => '770', 0770 => '770', 01777 => '770', 01707 => '700',
        ];
        foreach ($cases as $themes => $rights) {
            exec('rm -rf ' . escapeshellarg($this->themes . '/.incoming'));
            chmod($this->themes, $themes);
            $umask = umask(0077);
            (new ThemeIncoming($this->themes))->make();
            umask($umask);
            $why = decoct($themes);
            self::assertSame($rights, $this->rights('.incoming'), $why);
            self::assertSame($rights, $this->rights('.incoming/reviews'), $why);
            self::assertSame(filegroup($this->themes), filegroup($this->themes . '/.incoming'), $why);
        }
    }

    /**
     * Where anybody may write to themes/ anybody can put another .incoming, or another theme, in the place of
     * the one that is there: closing it keeps nobody out but the site's other user. What is installed stays
     * its owner's, and its group's.
     */
    public function testWhereEverybodyMayWriteToThemesEverybodyCanUseWhatWaits(): void
    {
        foreach ([0777, 0707] as $themes) {
            exec('rm -rf ' . escapeshellarg($this->themes) . '/.in*');
            chmod($this->themes, $themes);
            $umask = umask(0077);
            try {
                $incoming = new ThemeIncoming($this->themes);
                $incoming->make();
                $this->file('source/theme.json', '{}');
                $this->file('source/assets/a.css');
                $copy = ThemeCopy::ofTheme($incoming, $this->base . '/source', 'source', 'copy');
                (new ThemeRecords($this->themes))->write(ThemeRecord::installed('aurora', ThemeRecord::newId()));
                $dir = '.incoming/' . basename($copy->dir);
                self::assertSame(
                    ['777', '777', '777', '777', '666', $themes === 0777 ? '775' : '755', '644'],
                    array_map($this->rights(...), [
                        '.incoming', '.incoming/reviews', $dir, "{$dir}/assets", "{$dir}/assets/a.css",
                        '.installed', '.installed/aurora.json',
                    ]),
                );
                // In its place it has the rights that a copy always had.
                $copy->makeReadable($this->themes);
                self::assertSame(
                    ['755', '755', '644'],
                    array_map($this->rights(...), [$dir, "{$dir}/assets", "{$dir}/assets/a.css"]),
                );
            } finally {
                umask($umask);
            }
        }
    }

    /** Made by hand, or by an earlier run. Its owner opens it by using it. */
    public function testOneThatIsThereAlreadyIsOpenedToEverybody(): void
    {
        foreach ([0700, 0755] as $was) {
            exec('rm -rf ' . escapeshellarg($this->themes . '/.incoming'));
            mkdir($this->themes . '/.incoming/reviews', $was, true);
            chmod($this->themes . '/.incoming', $was);
            chmod($this->themes, 0777);
            (new ThemeIncoming($this->themes))->make();
            self::assertSame(['777', '777'], [$this->rights('.incoming'), $this->rights('.incoming/reviews')]);
        }
    }

    /** The group is the one of themes/, also where the system would give a new folder the user's own. */
    public function testTheGroupIsTheOneOfThemes(): void
    {
        $others = array_diff(posix_getgroups(), [filegroup($this->themes)]);
        if ($others === [] || !@chgrp($this->themes, (int) end($others))) {
            self::markTestSkipped('This user is in one group only.');
        }
        chmod($this->themes, 0775);
        (new ThemeIncoming($this->themes))->make();
        (new ThemeRecords($this->themes))->write(ThemeRecord::installed('aurora', ThemeRecord::newId()));
        clearstatcache(true);
        foreach (['.incoming' => '770', '.incoming/reviews' => '770', '.installed' => '775'] as $dir => $rights) {
            self::assertSame(end($others), filegroup("{$this->themes}/{$dir}"), $dir);
            self::assertSame($rights, $this->rights($dir), $dir);
        }
    }

    /** Made before, when only its owner could look inside. */
    public function testOneThatIsThereAlreadyIsOpenedToTheGroup(): void
    {
        mkdir($this->themes . '/.incoming/reviews', 0700, true);
        mkdir($this->themes . '/.installed', 0755);
        chmod($this->themes, 0775);
        (new ThemeIncoming($this->themes))->make();
        (new ThemeRecords($this->themes))->write(ThemeRecord::installed('aurora', ThemeRecord::newId()));
        self::assertSame(
            ['770', '770', '775'],
            array_map($this->rights(...), ['.incoming', '.incoming/reviews', '.installed']),
        );
    }

    /** It may lead to anything of this user's. */
    public function testWhatALinkLeadsToIsNotOpened(): void
    {
        mkdir($this->base . '/private/reviews', 0700, true);
        chmod($this->base . '/private', 0700);
        symlink($this->base . '/private', $this->themes . '/.incoming');
        chmod($this->themes, 0775);
        (new ThemeIncoming($this->themes))->make();
        self::assertSame(['700', '700'], [$this->rights('../private'), $this->rights('../private/reviews')]);
    }

    private function rights(string $path): string
    {
        clearstatcache(true);
        return decoct((int) fileperms("{$this->themes}/{$path}") & 0777);
    }
}
