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
            ['dogwood/templates' => '../../shared', '../shared/more' => '{themes}/aurora'],
            '("templates/more")',
        ];
        yield 'to one of its versions' => [
            ['.installed/aurora/x' => '.', 'dogwood/templates' => '../.installed/aurora/x'],
            '("templates")',
        ];
        yield 'of a version' => [
            ['.installed/birch/bbbbbbbbbbbbbbbb/assets' => '../../../aurora/assets'],
            '"birch" has a link that leads into its folder ("assets").',
        ];
        yield 'its theme.json' => [['cedar/theme.json' => '../aurora/theme.json'], '("theme.json")'];
        yield 'a stylesheet beside its assets' => [['dogwood/css' => '../aurora/assets'], '("css/site.css")'];
        yield 'of an installed theme' => [['.installed/birch' => '../aurora'], '"birch" is a link'];
        yield 'to the link that it is' => [
            ['aurora2' => '../shared', 'dogwood/assets' => '../aurora2/templates'],
            '("assets")',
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
        yield 'in a circle' => [['dogwood/assets/a' => 'b', 'dogwood/assets/b' => 'a', 'dogwood/assets/c' => '.']];
        yield 'to a name that begins the same' => [['dogwood/templates' => '../aurora-2/templates']];
        yield 'to where the theme leads' => [
            ['aurora2' => '../shared', 'dogwood/templates' => '../../shared/templates'],
            'aurora2',
        ];
        yield 'from what no theme serves' => [['dogwood/node_modules' => '../aurora', 'dogwood/a.txt' => '../aurora']];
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

    /** One that links to the whole server is the one that is named, and others are looked through all the same. */
    public function testOnlyTheThemeWithTooManyFilesIsNamed(): void
    {
        $this->someThemes();
        for ($i = 0; $i < 12; $i++) {
            $this->file("themes/birch/assets/{$i}.css");
            $i > 9 ?: $this->file("themes/dogwood/assets/{$i}.css");
            $this->file("themes/cedar/node_modules/{$i}/{$i}.js");
        }
        self::assertSame([], (new ThemeLinks($this->themes, 20))->into('aurora', 'default'));
        self::assertSame(
            ['"birch" has, or links to, so many files ("assets") that nobody can tell whether it needs this theme.'],
            (new ThemeLinks($this->themes, 12))->into('aurora', 'default'),
        );
    }

    public function testEachThemeIsNamedOnceWithItsFirstLink(): void
    {
        $this->someThemes();
        $this->links([
            'birch/assets/a.css' => '../../aurora/a.png',
            'birch/assets/b.css' => '../../aurora/a.png',
            '.installed/birch/bbbbbbbbbbbbbbbb/assets' => '../../../aurora/assets',
            'dogwood/templates' => '../aurora/templates',
        ]);
        self::assertSame(
            ['"birch" has a link that leads into its folder ("assets/a.css"), and 2 more.',
                '"dogwood" has a link that leads into its folder ("templates").'],
            (new ThemeLinks($this->themes))->into('aurora', 'birch'),
        );
    }

    /** A later theme has the name by then, and only its versions are the old one's. */
    public function testTheFolderMayBeLeftOut(): void
    {
        $this->someThemes();
        mkdir("{$this->themes}/.installed/aurora", 0755, true);
        $this->links(['dogwood/templates' => '../aurora/templates']);
        $links = new ThemeLinks($this->themes);
        self::assertCount(1, $links->into('aurora', 'default'));
        self::assertSame([], $links->into('aurora', 'default', false));
        $this->links(['dogwood/assets' => '../.installed/aurora']);
        self::assertCount(1, $links->into('aurora', 'default', false));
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
        self::assertStringContainsString('"birch" has something that cannot be read', implode($said));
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

    /** What says which folder it is goes last, so what is left is never taken for another. */
    public function testWhatIsKeptForTheEndStaysWhileAnythingIsThere(): void
    {
        foreach (['z/a', 'b', 'first', 'last'] as $path) {
            $this->file("themes/aurora/{$path}");
        }
        $this->forbid("{$this->themes}/aurora/z", 0555, is_writable(...));
        try {
            ThemeFiles::remove("{$this->themes}/aurora", ['first', 'last']);
            self::fail('it went');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('aurora/z/a', $e->getMessage());
        }
        self::assertSame(['first', 'last', 'z'], array_slice(scandir("{$this->themes}/aurora"), 2));
        chmod("{$this->themes}/aurora/z", 0755);
        ThemeFiles::remove("{$this->themes}/aurora", ['first', 'last']);
        self::assertFileDoesNotExist("{$this->themes}/aurora");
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
        file_put_contents("{$this->themes}/dogwood/theme.json", '{"stylesheets": ["css/site.css"]}');
        $this->file('themes/aurora/assets/site.css');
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
