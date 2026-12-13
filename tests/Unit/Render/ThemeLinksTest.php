<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Core\Tests\Support\ThemeStoreFolder;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeLinks;
use Thallo\Render\Themes\Store\ThemeRights;

/** What other themes would lose with a theme, and whether its folder can be removed as a whole. */
final class ThemeLinksTest extends TestCase
{
    use ThemeStoreFolder;

    /** @return iterable<string, array{array<string,string>, string}> links by their path from themes/, what is said */
    public static function leading(): iterable
    {
        yield 'a theme that is one' => [['beech' => 'aurora'], '"beech" is a link'];
        yield 'to a part of it' => [['beech' => 'aurora/templates'], '"beech" is a link'];
        yield 'through another link' => [['beech' => 'cedar', 'cedar' => 'aurora'], '"beech" is a link'];
        yield 'a part of a theme' => [['dogwood/templates' => '../aurora/templates'], '("templates")'];
        yield 'a file deep in one' => [['dogwood/assets/img/a.png' => '../../../aurora/a.png'], '("assets/img/a.png")'];
        yield 'by a way round' => [['dogwood/templates' => '../birch/../aurora/templates'], '("templates")'];
        yield 'by the whole path' => [['dogwood/templates' => '{themes}/aurora/templates'], '("templates")'];
        yield 'out of it again' => [['dogwood/templates' => '../aurora/../birch/templates'], '("templates")'];
        yield 'what is not there yet' => [['dogwood/templates' => '../aurora/not/there'], '("templates")'];
        yield 'in a linked folder' => [
            ['dogwood/shared' => '../../shared', '../shared/more' => '{themes}/aurora'],
            '("shared/more")',
        ];
        yield 'to one of its versions' => [
            ['.installed/aurora/x' => '.', 'dogwood/templates' => '../.installed/aurora/x'],
            '("templates")',
        ];
        yield 'of an installed theme' => [['.installed/birch' => '../aurora'], '"birch" is a link'];
        yield 'to the link that it is' => [
            ['aurora2' => '../shared', 'dogwood/x' => '../aurora2/templates'],
            '("x")',
            'aurora2',
        ];
    }

    /** @param array<string,string> $links */
    #[DataProvider('leading')]
    public function testItNamesTheThemeAndTheLink(array $links, string $says, string $name = 'aurora'): void
    {
        $this->someThemes();
        $this->links($links);
        $said = (new ThemeLinks($this->themes))->into($name, 'default');
        self::assertNotSame([], $said);
        self::assertStringContainsString($says, implode(' ', $said));
        self::assertStringNotContainsString($this->base, implode($said));
    }

    /** @return iterable<string, array{array<string,string>}> */
    public static function notLeading(): iterable
    {
        yield 'nothing' => [[]];
        yield 'its own links' => [['aurora/templates/x' => '..', 'aurora/y' => '../birch']];
        yield 'to another theme' => [['dogwood/templates' => '../birch/templates']];
        yield 'in a circle' => [['dogwood/a' => 'b', 'dogwood/b' => 'a', 'dogwood/c' => '.']];
        yield 'to a name that begins the same' => [['dogwood/templates' => '../aurora-2/templates']];
        yield 'to where the theme leads' => [
            ['aurora2' => '../shared', 'dogwood/templates' => '../../shared/templates'],
            'aurora2',
        ];
        yield 'of what waits' => [['.incoming-7/x' => '../aurora']];
    }

    /** @param array<string,string> $links */
    #[DataProvider('notLeading')]
    public function testItSaysNothingWhereNobodyNeedsIt(array $links, string $name = 'aurora'): void
    {
        $this->someThemes();
        $this->file('themes/aurora-2/templates/a.twig');
        mkdir("{$this->themes}/.incoming-7");
        $this->links($links);
        self::assertSame([], (new ThemeLinks($this->themes))->into($name, 'default'));
    }

    /** It is followed as it is given, also where it ends at another theme, with a record or without. */
    public function testRenderThemeIsFollowedAsItIsGiven(): void
    {
        $this->someThemes();
        $this->file('outside/theme.json');
        symlink($this->themes . '/aurora/assets', "{$this->base}/outside/assets");
        symlink($this->themes, "{$this->base}/round");
        $leading = ['../outside', 'aurora/../birch', '../round/aurora/../birch', '../themes/aurora', 'aurora'];
        foreach ($leading as $given) {
            $said = (new ThemeLinks($this->themes))->into('aurora', $given);
            self::assertStringContainsString('RENDER_THEME', implode($said), $given);
        }
        foreach (['', 'default', 'birch', '../round/birch', '../nowhere', 'nothing'] as $given) {
            self::assertSame([], (new ThemeLinks($this->themes))->into('aurora', $given), $given);
        }
    }

    /** What cannot be read is not taken for nothing. */
    public function testWhatCannotBeReadIsSaid(): void
    {
        $this->someThemes();
        $this->file('closed/in/a');
        $this->links(['dogwood/templates' => '../../closed/in']);
        self::assertSame([], (new ThemeLinks($this->themes))->into('aurora', 'default'));
        $this->forbid("{$this->base}/closed", 0, is_readable(...));
        $said = (new ThemeLinks($this->themes))->into('aurora', 'default');
        self::assertStringContainsString('"dogwood" has something that cannot be read ("templates")', implode($said));
        chmod("{$this->base}/closed", 0755);
        chmod("{$this->themes}/birch", 0);
        $said = (new ThemeLinks($this->themes))->into('aurora', 'default');
        self::assertStringContainsString('"birch" has a folder that cannot be read', implode($said));
        chmod("{$this->themes}/birch", 0755);
        mkdir("{$this->themes}/.installed");
        chmod("{$this->themes}/.installed", 0);
        self::assertCount(1, (new ThemeLinks($this->themes))->into('aurora', 'default'));
        chmod("{$this->themes}/.installed", 0755);
        chmod($this->themes, 0311);
        self::assertCount(1, (new ThemeLinks($this->themes))->into('aurora', 'default'));
    }

    /** A disk may take a name in any case, and another tells them apart. */
    public function testTheThemesFolderCountsInAnyCase(): void
    {
        $this->file('themes/Aurora/templates/a.twig');
        $this->links(['birch' => 'Aurora']);
        self::assertCount(1, (new ThemeLinks($this->themes))->into('aurora', 'default'));
    }

    public function testWhatKeepsAFolderFromBeingRemovedIsFoundFirst(): void
    {
        $this->file('themes/aurora/a/b/c.txt');
        mkdir("{$this->themes}/aurora/empty", 0555);
        $this->file('outside/x');
        chmod("{$this->base}/outside", 0555);
        symlink("{$this->base}/outside", "{$this->themes}/aurora/a/link");
        self::assertNull(ThemeRights::whyNotRemovable("{$this->themes}/aurora"));
        $this->forbid("{$this->themes}/aurora/a/b", 0555, is_writable(...));
        $closed = ["{$this->themes}/aurora/a/b", 'closed'];
        self::assertSame($closed, ThemeRights::whyNotRemovable("{$this->themes}/aurora"));
        chmod("{$this->themes}/aurora/a/b", 0755);
        chmod($this->themes, 0555);
        self::assertSame([$this->themes, 'closed'], ThemeRights::whyNotRemovable("{$this->themes}/aurora"));
        chmod($this->themes, 0755);
        ThemeFiles::remove("{$this->themes}/aurora");
        self::assertFileExists("{$this->base}/outside/x");
    }

    private function someThemes(): void
    {
        foreach (['themes/aurora', 'themes/birch', 'themes/dogwood', 'shared'] as $dir) {
            $this->file("{$dir}/theme.json");
        }
        foreach (['themes/aurora', 'themes/birch', 'shared'] as $dir) {
            $this->file("{$dir}/templates/a.twig");
        }
        mkdir("{$this->themes}/aurora/assets");
        $this->file('themes/aurora/a.png');
    }

    /** @param array<string,string> $links */
    private function links(array $links): void
    {
        foreach ($links as $link => $target) {
            @mkdir(dirname("{$this->themes}/{$link}"), 0755, true);
            symlink(str_replace('{themes}', $this->themes, $target), "{$this->themes}/{$link}");
        }
    }
}
