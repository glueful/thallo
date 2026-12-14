<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Console\ThemeCheckCommand;
use Thallo\Render\Console\ThemeCloneCommand;
use Thallo\Render\Console\ThemeInstallCommand;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReviews;

/** Themes from a terminal: `render:theme:install`, `render:theme:clone`, and `render:theme:check` of a zip. */
final class ThemeCommandsTest extends AppTestCase
{
    use ChildProcesses;
    use ReviewedThemes;

    private const LIVE = ['--live' => true];
    private const YES = ['--yes' => true];

    /** @var list<string> */
    private array $zips = [];

    protected function tearDown(): void
    {
        array_map(static fn (string $zip): bool => @unlink($zip), $this->zips);
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    public function testAThemeIsInstalledAfterTheWarningAndAnAnswer(): void
    {
        $name = $this->free();
        $zip = $this->zip($name, ['templates/b.twig' => '<script>x</script>'], ['author' => 'Grace']);
        [$exit, $said] = $this->install($zip, [], ['yes']);
        self::assertSame(0, $exit, $said);
        self::assertStringStartsWith("A theme can run code in your visitors' browsers.", trim($said));
        $shown = "/by Grace, as \"{$name}\".*b\\.twig:1 <script> tag.*Do you trust/s";
        self::assertMatchesRegularExpression($shown, $said);
        self::assertSame('installed', $this->resolve($name)?->source);
        $this->assertNothingWaits();
        $this->assertAudited($name, 'theme.installed', ['live_at_once' => false, 'from' => 'cli']);
    }

    public function testANoChangesNothing(): void
    {
        $name = $this->free();
        [$exit, $said] = $this->install($this->zip($name), [], ['no']);
        self::assertSame(1, $exit);
        self::assertStringContainsString('Nothing was changed.', $said);
        self::assertNull($this->resolve($name));
        $this->assertNothingWaits();
    }

    public function testWithNobodyToAskItTakesYes(): void
    {
        $name = $this->free();
        [$exit, $said] = $this->install($this->zip($name));
        self::assertSame(1, $exit);
        self::assertStringContainsString('--yes', $said);
        self::assertNull($this->resolve($name));
        $this->assertNothingWaits();

        self::assertSame(0, $this->install($this->zip($name), self::YES)[0]);
        self::assertNotNull($this->resolve($name));
    }

    public function testItIsInstalledUnderTheNameThatIsAskedFor(): void
    {
        [$taken, $name] = [$this->theme(), $this->free()];
        $zip = $this->zip($taken);
        [$exit, $said] = $this->install($zip, self::YES);
        self::assertSame(1, $exit);
        self::assertStringContainsString("There is already a theme called \"{$taken}\"", $said);
        self::assertStringContainsString('--name=', $said);
        self::assertSame(0, $this->install($zip, self::YES + ['--name' => $name])[0]);
        self::assertNotNull($this->resolve($name));

        foreach (['default', 'Not One', ''] as $bad) {
            self::assertSame(1, $this->install($zip, self::YES + ['--name' => $bad])[0]);
        }
        $this->installed[] = $long = str_repeat('a', 65);
        [$exit, $said] = $this->install($zip, self::YES + ['--name' => $long]);
        self::assertSame(1, $exit);
        self::assertStringContainsString('64 characters at most. Use --name=another-name.', $said);
        [$exit, $said] = $this->copy($long);
        self::assertSame(1, $exit);
        self::assertStringContainsString('64 characters at most.', $said);
        self::assertStringContainsString('render:theme:clone another-name', $said);
        $this->assertNothingWaits();
    }

    public function testANameInUseTakesLiveAndAnAnswer(): void
    {
        $name = $this->free();
        $this->choose($name);
        $zip = $this->zip($name);
        foreach ([[], self::YES] as $options) {
            [$exit, $said] = $this->install($zip, $options, ['yes']);
            self::assertSame(1, $exit, $said);
            self::assertStringContainsString('the chosen theme of this site', $said);
            self::assertStringContainsString('add --live', $said);
        }
        [$exit, $said] = $this->install($zip, self::LIVE);
        self::assertSame(1, $exit);
        self::assertMatchesRegularExpression('/live at once on:\s+this site/', $said);
        self::assertSame(1, $this->install($zip, self::LIVE, ['no'])[0]);
        self::assertNull($this->resolve($name));

        self::assertSame(0, $this->install($zip, self::LIVE + self::YES)[0]);
        self::assertNotNull($this->resolve($name));
        $this->assertNothingWaits();
    }

    /** @return iterable<string, array{array<string,string>, string}> */
    public static function badZips(): iterable
    {
        yield 'a theme with problems' => [['templates/b.twig' => '{{ a|raw }}'], 'templates/b.twig:1'];
        yield 'what is not allowed in one' => [['evil.php' => '<?php'], 'evil.php'];
    }

    /** @param array<string,string> $files */
    #[DataProvider('badZips')]
    public function testABadZipIsNotInstalled(array $files, string $says): void
    {
        $name = $this->free();
        [$exit, $said] = $this->install($this->zip($name, $files), self::YES);
        self::assertSame(1, $exit);
        self::assertStringContainsString($says, $said);
        self::assertNull($this->resolve($name));
        $this->assertNothingWaits();
    }

    public function testAFileThatIsNotThere(): void
    {
        foreach (['/no/such.zip', sys_get_temp_dir(), ''] as $zip) {
            [$exit, $said] = $this->install($zip, self::YES);
            self::assertSame(1, $exit);
            self::assertStringContainsString('There is no file', $said);
        }
        self::assertStringContainsString('not a zip', $this->install(__FILE__, self::YES)[1]);
    }

    /** What a stranger wrote is printed as text: no styles of the console, nothing the terminal acts on. */
    public function testTheThemesOwnTextIsPrintedAsText(): void
    {
        $evil = "<error>a</error>\e[2J\e]0;x\x07\u{9b}31m\u{202e}b";
        $name = $this->free();
        $zip = $this->zip($name, ['templates/b.twig' => "{% include '{$evil}' %}"], [
            'title' => $evil . '\\', 'author' => $evil, 'version' => $evil,
        ]);
        foreach ([ThemeInstallCommand::class => 'zip', ThemeCheckCommand::class => 'name'] as $command => $argument) {
            $tester = new CommandTester($this->container()->get($command));
            $tester->execute([$argument => $zip], ['interactive' => false, 'decorated' => true]);
            $said = $tester->getDisplay();
            self::assertStringContainsString('<error>a</error>', $said);
            self::assertDoesNotMatchRegularExpression('/\e\[2J|\e\]|\x07|\x{9b}|\x{202e}/u', $said);
        }
    }

    /** Where the folders are another user's, it says whose, and from here. */
    public function testAFolderThatCannotBeWrittenIsNamed(): void
    {
        $name = $this->free();
        $this->installed();
        chmod($this->themesDir() . '/.installed', 0555);
        try {
            [$exit, $said] = $this->install($this->zip($name), self::YES);
        } finally {
            chmod($this->themesDir() . '/.installed', 0755);
        }
        if ($exit === 0) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        self::assertStringContainsString('This command cannot write to the folder "themes/.installed"', $said);
        self::assertStringNotContainsString($this->themesDir(), $said);
        $this->assertNothingWaits();
    }

    public function testACopyIsMadeWithoutAskingWhereNothingGoesLive(): void
    {
        [$source, $name] = [$this->theme(['templates/mine.twig' => 'mine']), $this->free()];
        [$exit, $said] = $this->copy($name, ['--from' => $source]);
        self::assertSame(0, $exit, $said);
        self::assertStringContainsString("Theme '{$name}' created at", $said);
        self::assertStringEqualsFile($this->themeDir($name) . '/templates/mine.twig', 'mine');
        $this->assertNothingWaits();

        [$exit, $said] = $this->copy($name, ['--from' => $source]);
        self::assertSame(1, $exit);
        self::assertStringContainsString('There is already a theme', $said);
        $broken = $this->theme([], ['settings' => ['sidebar' => true]]);
        [$exit, $said] = $this->copy($this->free(), ['--from' => $broken]);
        self::assertSame(1, $exit);
        self::assertStringContainsString("render:theme:check {$broken}", $said);
        self::assertSame(1, $this->copy($this->free(), ['--from' => 'no-such'])[0]);
        self::assertSame(1, $this->copy('Not A Name', ['--from' => $source])[0]);
        $this->assertNothingWaits();
    }

    /** As at a host's limit on connections. */
    public function testACopyIsMadeWithoutTheLock(): void
    {
        $none = new class implements ThemeChangeLock {
            public function exclusive(callable $work): mixed
            {
                throw new ThemeChangeLockUnavailable();
            }

            public function shared(callable $work): mixed
            {
                throw new ThemeChangeLockUnavailable();
            }

            public function assertHeld(): void
            {
                throw new \LogicException();
            }
        };
        [$source, $name] = [$this->theme(), $this->free()];
        $tester = new CommandTester(new ThemeCloneCommand(
            fn (): ThemeReviews => $this->services()->reviews(),
            fn (): ThemeChanges => $this->services()->changes(lock: $none),
            $this->themesDir(),
        ));
        self::assertSame(0, $tester->execute(['name' => $name, '--from' => $source], ['interactive' => false]));
        self::assertDirectoryExists($this->themeDir($name));
    }

    public function testACopyUnderANameInUseTakesLiveAndAnAnswer(): void
    {
        [$source, $name] = [$this->theme(), $this->free()];
        $this->choose($name);
        $from = ['--from' => $source];
        foreach ([$from, $from + self::YES] as $options) {
            [$exit, $said] = $this->copy($name, $options, ['yes']);
            self::assertSame(1, $exit);
            self::assertStringContainsString('add --live', $said);
        }
        self::assertSame(1, $this->copy($name, $from + self::LIVE)[0]);
        self::assertSame(1, $this->copy($name, $from + self::LIVE, ['no'])[0]);
        self::assertDirectoryDoesNotExist($this->themeDir($name));
        self::assertSame(0, $this->copy($name, $from + self::LIVE, ['yes'])[0]);
        self::assertDirectoryExists($this->themeDir($name));
        exec('rm -rf ' . escapeshellarg($this->themeDir($name)));
        self::assertSame(0, $this->copy($name, $from + self::LIVE + self::YES)[0]);
        $this->assertNothingWaits();
    }

    public function testAZipIsCheckedAndNothingIsLeft(): void
    {
        $before = $this->temporary();
        $tester = new CommandTester($this->container()->get(ThemeCheckCommand::class));
        self::assertSame(0, $tester->execute(['name' => $this->zip('Aurora')]), $tester->getDisplay());
        self::assertStringContainsString('1 template, 1 stylesheet', $tester->getDisplay());
        self::assertSame(1, $tester->execute(['name' => $this->zip('x', ['templates/b.twig' => '{{ a|raw }}'])]));
        self::assertStringContainsString('templates/b.twig:1', $tester->getDisplay());
        self::assertStringContainsString('cannot be installed', $tester->getDisplay());
        self::assertStringNotContainsString('keeps its card', $tester->getDisplay());
        self::assertSame(1, $tester->execute(['name' => $this->zip('x', ['evil.php' => ''])]));
        self::assertStringContainsString('evil.php', $tester->getDisplay());
        self::assertSame(1, $tester->execute(['name' => '/no/such.zip']));
        self::assertSame($before, $this->temporary());
        $this->assertNothingWaits();
    }

    /** @return iterable<string, array{string}> */
    public static function ends(): iterable
    {
        yield 'a fatal error' => ['memory'];
        if (function_exists('pcntl_signal')) {
            yield 'Ctrl-C' => [(string) \SIGINT];
            yield 'a stop' => [(string) \SIGTERM];
        }
    }

    #[DataProvider('ends')]
    public function testACheckOfAZipThatIsCutOffLeavesNothing(string $how): void
    {
        $before = $this->temporary();
        $child = $this->startChild('theme_change_child.php', ['check', $this->zip('Aurora'), $how]);
        $said = $child->finish();
        self::assertMatchesRegularExpression('/unpacked [1-9]/', $said);
        self::assertStringNotContainsString('passes', $said);
        self::assertSame($before, $this->temporary());
    }

    public function testATemporaryFolderThatCannotBeWrittenIsSaid(): void
    {
        $closed = sys_get_temp_dir() . '/closed-' . bin2hex(random_bytes(6));
        mkdir($closed, 0500);
        $was = getenv('TMPDIR');
        $zip = $this->zip('Aurora');
        putenv("TMPDIR={$closed}");
        try {
            $said = $this->startChild('theme_change_child.php', ['check', $zip, 'well'])->finish();
        } finally {
            putenv($was === false ? 'TMPDIR' : "TMPDIR={$was}");
            rmdir($closed);
        }
        $said = (string) preg_replace('/\s+/', ' ', $said);
        self::assertStringContainsString('temporary folder cannot be written to, or is full', $said);
        self::assertStringNotContainsString($closed, $said);
        self::assertStringNotContainsString('Exception', $said);
    }

    /** A copied theme with such a template stays on the site; one from a zip never gets there. */
    public function testTheTemplateRulesAreSaidToStopAnInstall(): void
    {
        $zip = $this->zip($name = $this->free(), ['templates/b.twig' => '{{ a|raw }}']);
        $check = new CommandTester($this->container()->get(ThemeCheckCommand::class));
        $check->execute(['name' => $zip]);
        foreach ([$check->getDisplay(), $this->install($zip)[1]] as $said) {
            self::assertStringContainsString('Template rules (a theme that breaks one cannot be installed):', $said);
            self::assertStringContainsString('templates/b.twig:1 Filter "raw" is not allowed.', $said);
            self::assertStringNotContainsString('do not take', $said);
        }
        $check->execute(['name' => $this->theme(['templates/b.twig' => '{{ a|raw }}'])]);
        self::assertStringContainsString('do not take a copied theme off the site', $check->getDisplay());
    }

    /**
     * @param array<string,mixed> $options
     * @param list<string> $answers none: there is nobody to ask
     * @return array{int, string}
     */
    private function install(string $zip, array $options = [], array $answers = []): array
    {
        return $this->command(ThemeInstallCommand::class, ['zip' => $zip] + $options, $answers);
    }

    /**
     * @param array<string,mixed> $options
     * @param list<string> $answers
     * @return array{int, string}
     */
    private function copy(string $name, array $options = [], array $answers = []): array
    {
        return $this->command(ThemeCloneCommand::class, ['name' => $name] + $options, $answers);
    }

    /**
     * @param class-string $command
     * @param array<string,mixed> $input
     * @param list<string> $answers
     * @return array{int, string}
     */
    private function command(string $command, array $input, array $answers): array
    {
        $this->nextRequest();
        $tester = new CommandTester($this->container()->get($command));
        $tester->setInputs($answers);
        $exit = $tester->execute($input, ['interactive' => $answers !== []]);
        // A block is broken into lines where the terminal ends.
        return [$exit, (string) preg_replace('/ *\n {9}/', ' ', $tester->getDisplay())];
    }

    /**
     * @param array<string,string> $files
     * @param array<string,mixed> $json
     */
    private function zip(string $name, array $files = [], array $json = []): string
    {
        $path = sys_get_temp_dir() . '/zip-' . bin2hex(random_bytes(6)) . '.zip';
        $this->zips[] = $path;
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $files += [
            'theme.json' => ThemeFixture::json($name, $json),
            'templates/a.twig' => 'a',
            'assets/site.css' => '.a {}',
        ];
        foreach ($files as $file => $contents) {
            $zip->addFromString($file, $contents);
        }
        $zip->close();
        return $path;
    }

    private function resolve(string $name): ?ResolvedTheme
    {
        $this->nextRequest();
        return $this->container()->get(ThemeResolver::class)->resolve($name);
    }

    private function assertNothingWaits(): void
    {
        self::assertFileDoesNotExist($this->incoming());
    }

    /** @return list<string> */
    private function temporary(): array
    {
        return glob(sys_get_temp_dir() . '/thallo-*') ?: [];
    }
}
