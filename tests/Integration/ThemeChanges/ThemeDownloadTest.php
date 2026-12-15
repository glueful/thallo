<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\Themes\Archive\ThemeArchiveReader;
use Thallo\Render\Themes\Archive\ThemeArchiveWriter;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeLease;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\Themes\ThemeUploads;

/** A theme of the site as a zip that another site takes, or that says why one would not. */
final class ThemeDownloadTest extends AppTestCase
{
    use ReviewedThemes;

    /** A folder of the test's own, so that whatever is left beside the zip is seen. */
    private string $out;

    protected function setUp(): void
    {
        parent::setUp();
        $this->out = (string) realpath(sys_get_temp_dir()) . '/thallo-download-' . bin2hex(random_bytes(4));
        mkdir($this->out . '/private', 0755, true);
        file_put_contents($this->out . '/private/secret.css', 'SECRET');
        file_put_contents($this->out . '/private/secret.twig', 'SECRET');
    }

    protected function tearDown(): void
    {
        exec('chmod -R u+rwX ' . escapeshellarg($this->out) . ' && rm -rf ' . escapeshellarg($this->out));
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    public function testOverridesAreWrittenOverTheFiles(): void
    {
        $name = $this->theme(['templates/index.twig' => 'on disk', 'templates/entry.twig' => 'on disk']);
        $this->edit($name, 'index.twig', 'edited');
        $this->edit($name, 'partials/new.twig', 'made in the editor');
        $this->edit($name, 'entry.twig', 'switched off');
        (new TemplateRepository($this->connection()))->deactivate($name, 'entry.twig');

        $answer = $this->write($name, $this->services()->usage()->overrideSources($name, ''));
        self::assertSame(['leftOut' => [], 'problems' => []], $answer);
        $files = $this->files();
        self::assertSame('edited', $files['templates/index.twig']);
        self::assertSame('made in the editor', $files['templates/partials/new.twig']);
        self::assertSame('on disk', $files['templates/entry.twig']);
        self::assertStringEqualsFile($this->themeDir($name) . '/templates/index.twig', 'on disk');
    }

    public function testWithoutThemTheFilesAreAsOnDisk(): void
    {
        $name = $this->theme(['templates/index.twig' => 'on disk', 'templates/a/b.twig' => '', 'LICENSE' => 'mine']);
        $this->edit($name, 'index.twig', 'edited');
        self::assertSame(['leftOut' => [], 'problems' => []], $this->write($name));
        $paths = ['LICENSE', 'assets/site.css', 'templates/a/b.twig', 'templates/index.twig', 'theme.json'];
        self::assertSame($paths, array_keys($this->files()));
        foreach ($this->files() as $path => $contents) {
            self::assertStringEqualsFile($this->themeDir($name) . '/' . $path, $contents);
        }
    }

    public function testDownloadReportsTheSameBadStarterPageAsUpload(): void
    {
        $files = ['pages/bad.json' => '{"format":1,"label":"Broken","blocks":[{"type":"missing"}]}'];
        $review = $this->services()->reviews()->install($this->upload($files), self::ADA, $this->free());
        self::assertFalse($review->installable());
        $written = $this->write($this->theme($files));
        self::assertSame(['pages/bad.json'], array_column($written['problems'], 'file'));
        self::assertSame($review->toArray()['check']['problems'][0]['message'], $written['problems'][0]->message);
    }

    public function testThemeFilesRoundTripThroughTheInstalledReaders(): void
    {
        $files = [
            'blocks/shop_tile.json' => '{"format":1,"label":"Tile","fields":[{"name":"title","type":"string"}]}',
            'templates/blocks/shop_tile.twig' => '{{ data.title }}',
            'pages/shop.json' => '{"format":1,"label":"Shop","blocks":[{"type":"shop_tile","data":{},"settings":{}}]}',
        ];
        $name = $this->theme($files);
        $this->write($name);
        mkdir($this->out . '/unpacked');
        $this->container()->get(ThemeArchiveReader::class)->extract($this->out . '/a.zip', $this->out . '/unpacked');
        $reader = $this->container()->get(ThemePartsReader::class);
        $parts = $reader->read($this->out . '/unpacked');
        self::assertSame([], $parts->problems);
        self::assertSame(['shop_tile'], array_keys($parts->blocks));
        self::assertSame(['shop'], array_keys($parts->pages));
        self::assertSame($reader->read($this->themeDir($name))->digest, $parts->digest);
    }

    public function testCustomCssIsLeftOut(): void
    {
        $name = $this->theme();
        $this->edit($name, 'custom.css', '.mine {}');
        $answer = $this->write($name, $this->services()->usage()->overrideSources($name, ''));
        self::assertSame(
            ['"custom.css" is your site\'s own CSS, which is not part of a theme.'],
            $answer['leftOut'],
        );
        self::assertSame(['assets/site.css', 'theme.json'], array_keys($this->files()));
    }

    #[DataProvider('names')]
    public function testAThemeNamedOtherwiseOrWithNoVersionStillGetsAFileName(
        string $name,
        mixed $version,
        string $file,
    ): void {
        $there = $this->theme();
        $this->put($there, 'theme.json', (string) json_encode(['version' => $version]));
        $theme = new ResolvedTheme($name, $this->themeDir($there), null, null, 'folder');
        self::assertSame($file, $this->services()->writer()->fileName($theme));
    }

    /** @return iterable<string, array{string, mixed, string}> */
    public static function names(): iterable
    {
        yield 'both' => ['aurora', '1.2.0', 'aurora-1.2.0.zip'];
        yield 'no version' => ['aurora', null, 'aurora.zip'];
        yield 'a version that is no text' => ['aurora', ['1'], 'aurora.zip'];
        yield 'a version with nothing to keep' => ['aurora', ' ü/"', 'aurora.zip'];
        yield 'unsafe characters' => ["Au r\"o\r\nra", "1.0\"; x=../é\0", 'Aurora-1.0x...zip'];
        yield 'a path' => ['../shared/..aurora', '1', 'aurora-1.zip'];
        yield 'nothing to keep' => ['été…', null, 't.zip'];
        yield 'nothing at all' => ['..', null, 'theme.zip'];
        yield 'too long' => [str_repeat('a', 300), '1', str_repeat('a', 100) . '-1.zip'];
    }

    public function testALinkedFileAndALinkedFolderAreLeftOutAndListed(): void
    {
        $name = $this->theme(['templates/index.twig' => 'a']);
        $dir = $this->themeDir($name);
        symlink($this->out . '/private/secret.css', $dir . '/assets/linked.css');
        symlink($this->out . '/private', $dir . '/templates/partials');
        symlink($this->out . '/gone', $dir . '/assets/gone.css');
        symlink($dir . '/templates/index.twig', $dir . '/templates/own.twig');

        $answer = $this->write($name, ['own.twig' => 'edited']);
        $why = ' is a link. A zip of a theme may not hold one: put what it leads to in its place.';
        self::assertSame(
            ["\"assets/gone.css\"{$why}", "\"assets/linked.css\"{$why}", "\"templates/partials\"{$why}"],
            $answer['leftOut'],
        );
        $files = $this->files();
        self::assertSame(
            ['assets/site.css', 'templates/index.twig', 'templates/own.twig', 'theme.json'],
            array_keys($files),
        );
        self::assertSame('edited', $files['templates/own.twig'], 'an edit takes the place of a link');
        $this->assertNothingIsLeft();
    }

    /** A common way to deploy one. */
    public function testAThemeFolderThatIsItselfALinkIsFollowed(): void
    {
        $name = $this->free();
        rename($this->themeDir($this->theme(['templates/index.twig' => 'there'])), $this->out . '/release');
        symlink($this->out . '/release', $this->themeDir($name));
        self::assertSame(['leftOut' => [], 'problems' => []], $this->write($name));
        self::assertSame('there', $this->files()['templates/index.twig']);
    }

    /** What was a file or a folder when it was looked at, and is a link when it is read. */
    #[DataProvider('whatIsSwapped')]
    public function testNothingIsReadThroughALinkPutThereMeanwhile(string $path, string $target, bool $goesBack): void
    {
        $name = $this->theme(['templates/partials/secret.twig' => 'mine', 'assets/secret.css' => '.mine {}']);
        $place = $this->themeDir($name) . '/' . $path;
        $writer = $this->services()->writer(function (string $at) use ($place, $target, $goesBack): void {
            if ($at === 'looked' && !is_link($place)) {
                rename($place, $this->out . '/kept');
                symlink($this->out . '/private' . $target, $place);
            } elseif ($at === 'copied' && $goesBack && is_link($place)) {
                unlink($place);
                rename($this->out . '/kept', $place);
            }
        });
        $answer = $writer->write($this->resolved($name), [], $this->out . '/a.zip');
        self::assertStringNotContainsString('SECRET', implode($this->files()));
        self::assertCount(1, $answer['leftOut']);
        self::assertStringStartsWith("\"{$path}", $answer['leftOut'][0]);
    }

    /** At the one moment when nothing is read again after it. */
    public function testNotEvenTheLastTimeItIsRead(): void
    {
        $name = $this->theme(['templates/partials/secret.twig' => 'mine', 'assets/log.txt' => '0']);
        $place = $this->themeDir($name) . '/templates/partials';
        $looked = 0;
        $writer = $this->services()->writer(function (string $at) use ($name, $place, &$looked): void {
            if ($at === 'copied') {
                file_put_contents($this->themeDir($name) . '/assets/log.txt', '.', FILE_APPEND);
            } elseif ($at === 'looked' && ++$looked === 3) {
                rename($place, $this->out . '/kept');
                symlink($this->out . '/private', $place);
            }
        });
        $answer = $writer->write($this->resolved($name), [], $this->out . '/a.zip');
        self::assertSame(3, $looked);
        self::assertStringNotContainsString('SECRET', implode($this->files()));
        self::assertContains('"templates/partials/secret.twig" cannot be read.', $answer['leftOut']);
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function whatIsSwapped(): iterable
    {
        foreach ([false, true] as $goesBack) {
            $when = $goesBack ? ', each time for a moment' : '';
            yield "a file{$when}" => ['assets/secret.css', '/secret.css', $goesBack];
            yield "a folder{$when}" => ['templates/partials', '', $goesBack];
        }
    }

    public function testAFileAnUploadWouldRefuseIsLeftOutAndListed(): void
    {
        $name = $this->theme([
            'templates/index.twig' => 'a',
            'templates/blocks/html.twig' => 'x',
            'templates/notes.txt' => 'x',
            'assets/design.psd' => 'x',
            'assets/evil.php.css' => 'x',
            'assets/my photo.png' => 'x',
            'custom.css' => 'x',
            'node_modules/a/b.js' => 'x',
            'node_modules/a/c.js' => 'x',
            '.git/config' => 'x',
            'assets/.DS_Store' => 'x',
        ]);
        $answer = $this->write($name, ['../../x.twig' => 'x', 'blocks/shortcode.twig' => 'x']);
        self::assertSame([], $answer['problems']);
        self::assertSame(['assets/site.css', 'templates/index.twig', 'theme.json'], array_keys($this->files()));
        $said = $answer['leftOut'];
        foreach (
            [
                'assets/design.psd' => 'is not a kind of file a theme may hold.',
                'assets/evil.php.css' => 'is a PHP file.',
                'assets/my photo.png' => 'has a character in its name',
                'custom.css' => 'is not part of a theme.',
                // Once, and not for each file in it. What is hidden is left out without a word, as ever.
                'node_modules' => 'is not part of a theme.',
                'templates/../../x.twig' => 'leads out of',
                'templates/blocks/html.twig' => 'is one that a site never takes from a theme',
                'templates/blocks/shortcode.twig' => 'is one that a site never takes from a theme',
                'templates/notes.txt' => 'is not a template.',
            ] as $path => $why
        ) {
            self::assertStringStartsWith("\"{$path}\" {$why}", (string) array_shift($said));
        }
        self::assertSame([], $said);
    }

    public function testWhatCannotBeReadIsLeftOutAndListed(): void
    {
        $name = $this->theme(['assets/a.txt' => 'a', 'assets/closed/b.txt' => 'b']);
        $this->close($name, 'assets/a.txt');
        $this->close($name, 'assets/closed');
        try {
            $answer = $this->write($name);
        } finally {
            chmod($this->themeDir($name) . '/assets/closed', 0755);
        }
        self::assertSame(['"assets/a.txt" cannot be read.', '"assets/closed" cannot be read.'], $answer['leftOut']);
        self::assertSame(['assets/site.css', 'theme.json'], array_keys($this->files()));
    }

    /** Where a disk ignores capitals there would be one of the two. The theme's own stays. */
    public function testOfTwoNamesThatClashTheThemesOwnIsKept(): void
    {
        $name = $this->theme(['templates/index.twig' => 'own']);
        $answer = $this->write($name, ['Index.twig' => 'x', 'index.twig/a.twig' => 'x', 'entry.twig' => 'new']);
        self::assertCount(2, $answer['leftOut']);
        self::assertStringStartsWith('"templates/Index.twig" differs only in capitals', $answer['leftOut'][0]);
        self::assertStringStartsWith('"templates/index.twig/a.twig" needs a folder', $answer['leftOut'][1]);
        self::assertSame(['own', 'new'], [
            $this->files()['templates/index.twig'],
            $this->files()['templates/entry.twig'],
        ]);
        self::assertSame([], $answer['problems']);
    }

    /** It is the owner's theme, so they get it all the same. */
    #[DataProvider('whatIsRefused')]
    public function testWhatAnotherSiteWouldRefuseIsSaidAndTheZipIsMade(string $says, array $files, array $limits): void
    {
        $name = $this->theme($files);
        $writer = $this->services()->writer(reader: new ThemeArchiveReader(...$limits));
        $answer = $writer->write($this->resolved($name), [], $this->out . '/a.zip');
        self::assertCount(count($files) + 2, $this->files());
        self::assertCount(1, $answer['problems']);
        $problem = $answer['problems'][0];
        self::assertStringContainsString($says, "{$problem->file}, line {$problem->line}: {$problem->message}");
    }

    /** @return iterable<string, array{string, array<string,string>, array{int, int, int}}> */
    public static function whatIsRefused(): iterable
    {
        $files = ['assets/a.txt' => random_bytes(3000), 'templates/b.twig' => str_repeat('b', 50_000)];
        yield 'too many files' => ['more than 3 files', $files, [1_000_000, 1_000_000, 3]];
        yield 'too large' => ['The theme is too large', $files, [1_000_000, 40_000, 100]];
        yield 'too large a zip' => ['The zip is too large', $files, [3000, 1_000_000, 100]];
        yield 'a template that needs another' => [
            'templates/index.twig, line 2: ',
            ['templates/index.twig' => "\n{% include 'gone.twig' %}"],
            [1_000_000, 1_000_000, 100],
        ];
    }

    public function testAThemeJsonTooLargeForAnUploadIsSaid(): void
    {
        $name = $this->theme(['templates/a.twig' => 'a'], ['notes' => str_repeat('n', 1024 * 1024)]);
        $answer = $this->write($name);
        self::assertCount(1, $answer['problems']);
        self::assertStringContainsString('"theme.json" is too large', $answer['problems'][0]->message);
        self::assertArrayHasKey('theme.json', $this->files());
    }

    /** It works on a site, so it comes back as it was. */
    public function testAThemeOfCssAloneComesBackThroughAnInstall(): void
    {
        $name = $this->theme();
        self::assertSame(['leftOut' => [], 'problems' => []], $this->write($name));
        self::assertSame(['assets/site.css', 'theme.json'], array_keys($this->files()));

        $copy = $this->free();
        $services = $this->services();
        $upload = $this->container()->get(ThemeUploads::class)->stage($this->out . '/a.zip', self::ADA);
        $review = $services->reviews()->install($upload, self::ADA, $copy);
        self::assertSame([], $review->toArray()['check']['problems']);
        self::assertSame(0, $review->toArray()['check']['counts']['templates']);
        $services->changes()->install($review->token, self::ADA, false);

        $theme = $this->resolved($copy);
        self::assertDirectoryExists($theme->dir . '/templates');
        self::assertNotNull($this->container()->get(ThemeGallery::class)->card($copy));
    }

    public function testAFolderThatIsNoThemeIsStillGiven(): void
    {
        $name = $this->free();
        mkdir($this->themeDir($name));
        $answer = $this->write($name);
        self::assertStringContainsString('has no theme.json', $answer['problems'][0]->message);
        self::assertSame([], $this->files());

        $this->put($name, 'assets/a.css', '.a {}');
        self::assertStringContainsString('has no theme.json', $this->write($name)['problems'][0]->message);
        self::assertSame(['assets/a.css'], array_keys($this->files()));
    }

    /** A theme that came from somewhere else may have anything in it. */
    public function testAProblemIsTextForTheOwner(): void
    {
        $long = "{% include '" . str_repeat('n', 5000) . "' %}";
        $name = $this->theme(['templates/index.twig' => $long], ['stylesheets' => ['assets/gone.css']]);
        $problems = $this->write($name)['problems'];
        self::assertCount(2, $problems);
        foreach ($problems as $problem) {
            self::assertStringNotContainsString($this->out, $problem->message);
            self::assertLessThanOrEqual(500, mb_strlen($problem->message));
        }
    }

    /** Somebody saves a file just then: the zip has it as it was, or as it is, and what belongs to it. */
    #[DataProvider('changes')]
    public function testAThemeThatIsChangedMeanwhileIsReadAgain(string $path): void
    {
        $name = $this->theme(['templates/index.twig' => 'before']);
        $isChanged = false;
        $writer = $this->services()->writer(function (string $at) use ($name, $path, &$isChanged): void {
            if ($at === 'copied' && !$isChanged) {
                $this->put($name, $path, 'after.');
                $isChanged = true;
            }
        });
        $answer = $writer->write($this->resolved($name), [], $this->out . '/a.zip');
        self::assertSame(['leftOut' => [], 'problems' => []], $answer);
        self::assertSame('after.', $this->files()[$path]);
    }

    /** @return array<string, array{string}> */
    public static function changes(): array
    {
        return ['a file, of the same size' => ['templates/index.twig'], 'a new one' => ['templates/new.twig']];
    }

    /** What was read twice was not the same, so it may be half of one and half of the other. */
    public function testAFileThatKeepsChangingIsLeftOutAndSaid(): void
    {
        $name = $this->theme(['templates/index.twig' => 'a', 'assets/log.txt' => '0']);
        $writer = $this->services()->writer(function (string $at) use ($name): void {
            $at !== 'copied' ?: file_put_contents($this->themeDir($name) . '/assets/log.txt', '.', FILE_APPEND);
        });
        $answer = $writer->write($this->resolved($name), [], $this->out . '/a.zip');
        self::assertSame(['"assets/log.txt" was being changed while the zip was made.'], $answer['leftOut']);
        self::assertStringContainsString('Download it again', $answer['problems'][0]->message);
        self::assertSame(['assets/site.css', 'templates/index.twig', 'theme.json'], array_keys($this->files()));
    }

    /** Also where the request has let go of what it resolved. */
    public function testAVersionIsKeptUntilItIsWritten(): void
    {
        $record = $this->installed(['templates/index.twig' => 'a']);
        $dir = $this->versionDir($record);
        $theme = $this->resolved($record->name);
        $this->nextRequest();
        self::assertFalse(ThemeLease::heldByAnyone($dir));
        $held = [];
        $writer = $this->services()->writer(static function (string $at) use ($dir, &$held): void {
            $held[$at] = ThemeLease::heldByAnyone($dir);
        });
        $writer->write($theme, [], $this->out . '/a.zip');
        self::assertSame(['looked' => true, 'copied' => true, 'zipped' => true], $held);
        self::assertFalse(ThemeLease::heldByAnyone($dir));
    }

    public function testTheSameThemeMakesTheSameZip(): void
    {
        $name = $this->theme(['templates/index.twig' => 'a']);
        $this->write($name, ['b.twig' => 'b', 'a.twig' => 'a']);
        $first = (string) file_get_contents($this->out . '/a.zip');
        touch($this->themeDir($name) . '/templates/index.twig', 1_600_000_000);
        $this->write($name, ['a.twig' => 'a', 'b.twig' => 'b']);
        self::assertStringEqualsFile($this->out . '/a.zip', $first);
        $zip = new \ZipArchive();
        $zip->open($this->out . '/a.zip');
        self::assertSame('1980-01-01', date('Y-m-d', (int) ($zip->statIndex(0)['mtime'] ?? 0)));
        $zip->close();
        self::assertSame('600', self::rights($this->out . '/a.zip'), 'it holds templates nobody has seen yet');
        $this->assertNothingIsLeft();
    }

    /** Every file of 50 MB in 2,000 files, and never all of it. */
    public function testALargeThemeIsNotHeldInMemory(): void
    {
        $name = $this->theme(['templates/index.twig' => 'a']);
        $some = random_bytes(26_000);
        mkdir($this->themeDir($name) . '/assets/many');
        for ($i = 0; $i < 1990; $i++) {
            file_put_contents($this->themeDir($name) . "/assets/many/{$i}.woff2", $i . $some);
        }
        $theme = $this->resolved($name);
        $writer = $this->services()->writer(reader: new ThemeArchiveReader(100_000_000, 52_428_800, 2000));
        memory_reset_peak_usage();
        $before = memory_get_usage();
        self::assertSame(['leftOut' => [], 'problems' => []], $writer->write($theme, [], $this->out . '/a.zip'));
        self::assertLessThan(15_000_000, memory_get_peak_usage() - $before);
        self::assertGreaterThan(50_000_000, filesize($this->out . '/a.zip'));
    }

    /** As when the disk is full: what was there stays, and nothing is added. */
    #[DataProvider('faults')]
    public function testAFaultOfTheDiskLeavesNothing(string $step, string $what): void
    {
        $name = $this->theme(['templates/index.twig' => 'a']);
        file_put_contents($this->out . '/a.zip', 'the one before');
        $writer = $this->services()->writer(function (string $at) use ($step, $what): void {
            if ($at === $step) {
                $work = (glob($this->out . '/a.zip.*') ?: [''])[0];
                self::assertDirectoryExists($work);
                exec('rm -rf ' . escapeshellarg($work) . $what);
            }
        });
        try {
            $writer->write($this->resolved($name), [], $this->out . '/a.zip');
            self::fail('it was made');
        } catch (\RuntimeException) {
            self::assertStringEqualsFile($this->out . '/a.zip', 'the one before');
            $this->assertNothingIsLeft();
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function faults(): iterable
    {
        yield 'it cannot be copied' => ['looked', ''];
        yield 'it cannot be zipped' => ['copied', '/theme/templates'];
        yield 'it cannot be put in its place' => ['zipped', ''];
    }

    public function testWhereNothingCanBeWrittenItThrows(): void
    {
        $theme = $this->resolved($this->theme());
        $this->expectException(\RuntimeException::class);
        $this->services()->writer()->write($theme, [], $this->out . '/nowhere/a.zip');
    }

    public function testAThemeThatIsNotThereThrows(): void
    {
        $theme = new ResolvedTheme('gone', $this->out . '/gone', null, null, 'folder');
        try {
            $this->services()->writer()->write($theme, [], $this->out . '/a.zip');
            self::fail('it was made');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('"gone"', $e->getMessage());
            self::assertSame(['private'], array_values(array_diff(scandir($this->out) ?: [], ['.', '..'])));
        }
    }

    public function testTheSiteHasOne(): void
    {
        self::assertInstanceOf(ThemeArchiveWriter::class, $this->container()->get(ThemeArchiveWriter::class));
    }

    /**
     * @param array<string,string> $overrides
     * @return array{leftOut: list<string>, problems: list<ThemeProblem>}
     */
    private function write(string $name, array $overrides = []): array
    {
        return $this->services()->writer()->write($this->resolved($name), $overrides, $this->out . '/a.zip');
    }

    private function resolved(string $name): ResolvedTheme
    {
        $this->nextRequest();
        $theme = $this->container()->get(ThemeResolver::class)->resolve($name);
        self::assertNotNull($theme);
        return $theme;
    }

    /** @return array<string,string> what is in the zip, in its order */
    private function files(): array
    {
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($this->out . '/a.zip', \ZipArchive::RDONLY | \ZipArchive::CHECKCONS));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        return $files;
    }

    private function assertNothingIsLeft(): void
    {
        self::assertSame(['a.zip', 'private'], array_values(array_diff(scandir($this->out) ?: [], ['.', '..'])));
    }
}
