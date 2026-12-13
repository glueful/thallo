<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeOperations;

use Symfony\Component\Console\Tester\CommandTester;
use Thallo\Core\Tests\Integration\ThemeReplacement\ReplacedThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Console\ThemeDeleteCommand;
use Thallo\Render\Console\ThemeReplaceCommand;
use Thallo\Render\Console\ThemeRestoreCommand;
use Thallo\Render\Themes\Store\ThemeLease;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUploads;

/** Themes replaced, put back and deleted from a terminal: `render:theme:replace`, `:restore` and `:delete`. */
final class ThemeOperationsCommandsTest extends AppTestCase
{
    use ReplacedThemes;

    private const LIVE = ['--live' => true];
    private const YES = ['--yes' => true];

    /** @var list<string> */
    private array $zips = [];

    protected function tearDown(): void
    {
        array_map(static fn (string $zip): bool => @unlink($zip), $this->zips);
        $this->choose(null);
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    public function testAThemeIsReplacedAfterTheWarningAndAnAnswer(): void
    {
        $name = $this->copiedByHand('old');
        $zip = $this->zip('new', ['templates/b.twig' => '<script>x</script>'], ['author' => 'Grace']);
        [$exit, $said] = $this->replace($name, $zip, [], ['no']);
        self::assertSame(1, $exit);
        self::assertStringContainsString('Nothing was changed.', $said);
        self::assertSame('old', $this->homeOf($name));

        [$exit, $said] = $this->replace($name, $zip, [], ['yes']);
        self::assertSame(0, $exit, $said);
        self::assertStringStartsWith("A theme can run code in your visitors' browsers.", trim($said));
        $shown = "/by Grace, in the place of \"{$name}\".*b\\.twig:1 <script> tag.*Do you trust.*replace \"{$name}\"/s";
        self::assertMatchesRegularExpression($shown, $said);
        self::assertStringContainsString("Theme '{$name}' was replaced.", $said);
        self::assertStringContainsString("render:theme:restore {$name}", $said);
        self::assertSame('new', $this->homeOf($name));
        $this->assertNothingWaits();
        $this->assertAudited($name, 'theme.replaced', ['live_at_once' => false, 'from' => 'cli']);
    }

    public function testAThemeIsPutBackAfterAnAnswer(): void
    {
        $name = $this->copiedByHand('old');
        $this->replaceWith($name, 'new');
        $this->connection()->table('audit_logs')->where(['target_label' => $name])->delete();
        self::assertSame(1, $this->restore($name, [], ['no'])[0]);
        self::assertSame('new', $this->homeOf($name));
        [$exit, $said] = $this->restore($name, [], ['yes']);
        self::assertSame(0, $exit, $said);
        self::assertStringNotContainsString('run code in your visitors', $said);
        self::assertStringContainsString("the previous version of \"{$name}\"", $said);
        self::assertStringContainsString("Theme '{$name}' is back at its previous version.", $said);
        self::assertSame('old', $this->homeOf($name));
        $this->assertNothingWaits();
        $this->assertAudited($name, 'theme.restored', ['live_at_once' => false, 'from' => 'cli']);
        self::assertSame(0, $this->restore($name, self::YES)[0]);
        self::assertSame('new', $this->homeOf($name));
    }

    public function testAThemeIsDeletedAfterItSaysWhatGoes(): void
    {
        $name = $this->copiedByHand('old');
        $this->replaceWith($name, 'new');
        $this->edit($name, 'index.twig', 'edited');
        $this->connection()->table('audit_logs')->where(['target_label' => $name])->delete();
        [$exit, $said] = $this->delete($name, [], ['no']);
        self::assertSame(1, $exit);
        self::assertStringContainsString('cannot be undone', $said);
        self::assertStringContainsString('every version of it', $said);
        self::assertStringContainsString("The folder \"themes/{$name}\" on the server is deleted too", $said);
        self::assertMatchesRegularExpression('/switched off.*:\s+index\.twig \(in this site\)/', $said);
        self::assertSame('new', $this->homeOf($name));

        [$exit, $said] = $this->delete($name, [], ['yes']);
        self::assertSame(0, $exit, $said);
        self::assertStringContainsString("Theme '{$name}' is deleted.", $said);
        self::assertNull($this->now($name));
        self::assertDirectoryDoesNotExist($this->themeDir($name));
        $this->assertNothingWaits();
        $this->assertAudited($name, 'theme.deleted', ['from' => 'cli']);
    }

    public function testWithNobodyToAskEachTakesYes(): void
    {
        $name = $this->copiedByHand('old');
        $zip = $this->zip('new');
        $commands = [
            fn (array $options): array => $this->replace($name, $zip, $options),
            fn (array $options): array => $this->restore($name, $options),
            fn (array $options): array => $this->delete($name, $options),
        ];
        foreach ($commands as $command) {
            $was = [$this->homeOf($name), $this->recordOf($name)?->revision];
            [$exit, $said] = $command([]);
            self::assertSame(1, $exit);
            self::assertStringContainsString('add --yes', $said);
            self::assertSame($was, [$this->homeOf($name), $this->recordOf($name)?->revision]);
            $this->assertNothingWaits();
            [$exit, $said] = $command(self::YES);
            self::assertSame(0, $exit, $said);
            $this->assertNothingWaits();
        }
        self::assertNull($this->now($name));
    }

    public function testALiveThemeTakesLiveAndAnAnswer(): void
    {
        $name = $this->copiedByHand('old');
        $this->choose($name);
        $zip = $this->zip('new');
        $commands = [
            'new' => fn (array $options, array $answers = []): array => $this->replace($name, $zip, $options, $answers),
            'old' => fn (array $options, array $answers = []): array => $this->restore($name, $options, $answers),
        ];
        foreach ($commands as $after => $command) {
            $before = $this->homeOf($name);
            foreach ([[], self::YES] as $options) {
                [$exit, $said] = $command($options, ['yes']);
                self::assertSame(1, $exit);
                self::assertStringContainsString('what visitors see on this site', $said);
                self::assertStringContainsString('add --live', $said);
            }
            [$exit, $said] = $command(self::LIVE);
            self::assertSame(1, $exit);
            self::assertMatchesRegularExpression('/live at once on:\s+this site/', $said);
            self::assertStringContainsString('add --yes', $said);
            self::assertSame(1, $command(self::LIVE, ['no'])[0]);
            self::assertSame($before, $this->homeOf($name));
            self::assertSame(0, $command(self::LIVE + self::YES)[0]);
            self::assertSame($after, $this->homeOf($name));
        }
        $this->assertNothingWaits();
    }

    /** RENDER_THEME names it, and the site shows another: no visitor sees a difference, so nobody is asked for more. */
    public function testAThemeThatIsOnlyNamedIsReplacedWithoutLive(): void
    {
        $name = $this->copiedByHand('old');
        $this->choose($this->copiedByHand('another'));
        $tester = new CommandTester(new ThemeReplaceCommand(
            fn (): ThemeUploads => $this->container()->get(ThemeUploads::class),
            fn (): ThemeReviews => $this->services($name)->reviews(),
            fn (): ThemeChanges => $this->services($name)->changes(),
            $this->themesDir(),
        ));
        $input = ['name' => $name, 'zip' => $this->zip('new')] + self::YES;
        self::assertSame(0, $tester->execute($input, ['interactive' => false]), $tester->getDisplay());
        self::assertStringNotContainsString('live at once', $tester->getDisplay());
        self::assertSame('new', $this->homeOf($name));
    }

    public function testAThemeInUseIsNotDeletedAndSaysByWhom(): void
    {
        $name = $this->copiedByHand('old');
        $this->choose($name);
        [$exit, $said] = $this->delete($name, self::YES, ['yes']);
        self::assertSame(1, $exit);
        self::assertStringContainsString('It is the chosen theme of this site.', $said);
        self::assertStringContainsString('cannot be deleted. Nothing was changed.', $said);
        self::assertStringNotContainsString('Delete "', $said, 'it does not ask');
        self::assertSame('old', $this->homeOf($name));
        $this->assertNothingWaits();
    }

    public function testWhatDoesNotWorkIsNotPutThere(): void
    {
        $name = $this->copiedByHand('old');
        [$exit, $said] = $this->replace($name, $this->zip('{{ a|raw }}'), self::YES);
        self::assertSame(1, $exit);
        self::assertStringContainsString('templates/index.twig:1', $said);
        self::assertStringContainsString('1 problem, listed above', $said);

        $this->choose($name);
        $this->edit($name, 'index.twig', "{% include 'part.twig' %}");
        [$exit, $said] = $this->replace($name, $this->zip('new'), self::YES + self::LIVE);
        self::assertSame(1, $exit);
        self::assertStringContainsString('index.twig:1', $said);
        self::assertStringContainsString('(in this site)', $said);
        self::assertStringContainsString('in the Theme editor does not work with this theme', $said);
        self::assertSame('old', $this->homeOf($name));
        $this->assertNothingWaits();
    }

    public function testOnlyAThemeThatIsThereAndNeverDefault(): void
    {
        $name = $this->copiedByHand('old');
        $zip = $this->zip('new');
        $bad = ['no-such' => 'There is no theme', 'default' => 'own theme', '../x' => 'small letters'];
        foreach ($bad as $of => $why) {
            foreach (
                [
                    $this->replace($of, $zip, self::YES),
                    $this->restore($of, self::YES),
                    $this->delete($of, self::YES),
                ] as [$exit, $said]
            ) {
                self::assertSame(1, $exit);
                self::assertStringContainsString($why, $said);
            }
        }
        [$exit, $said] = $this->restore($name, self::YES);
        self::assertSame(1, $exit);
        self::assertStringContainsString('no previous version', $said);
        [$exit, $said] = $this->replace($name, '/no/such.zip', self::YES);
        self::assertSame(1, $exit);
        self::assertStringContainsString('There is no file', $said);
        self::assertStringContainsString('not a zip', $this->replace($name, __FILE__, self::YES)[1]);
        $this->assertNothingWaits();
    }

    public function testWhatADeleteLeavesBehindIsSaid(): void
    {
        $theme = $this->installNamed('one');
        $this->nextRequest();
        $lease = ThemeLease::hold($theme->dir);
        try {
            [$exit, $said] = $this->delete($theme->name, self::YES);
        } finally {
            $lease?->release();
        }
        self::assertSame(0, $exit, 'the theme is gone');
        self::assertStringContainsString("Theme '{$theme->name}' is deleted, but not all of its files.", $said);
        self::assertStringContainsString('still on the server', $said);
    }

    public function testDeleteHasNoLiveOption(): void
    {
        $definition = $this->container()->get(ThemeDeleteCommand::class)->getDefinition();
        self::assertFalse($definition->hasOption('live'));
        self::assertTrue($definition->hasOption('yes'));
    }

    /**
     * @param array<string,mixed> $options
     * @param list<string> $answers none: there is nobody to ask
     * @return array{int, string}
     */
    private function replace(string $name, string $zip, array $options = [], array $answers = []): array
    {
        return $this->command(ThemeReplaceCommand::class, ['name' => $name, 'zip' => $zip] + $options, $answers);
    }

    /**
     * @param array<string,mixed> $options
     * @param list<string> $answers
     * @return array{int, string}
     */
    private function restore(string $name, array $options = [], array $answers = []): array
    {
        return $this->command(ThemeRestoreCommand::class, ['name' => $name] + $options, $answers);
    }

    /**
     * @param array<string,mixed> $options
     * @param list<string> $answers
     * @return array{int, string}
     */
    private function delete(string $name, array $options = [], array $answers = []): array
    {
        return $this->command(ThemeDeleteCommand::class, ['name' => $name] + $options, $answers);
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
        self::assertStringNotContainsString($this->themesDir(), $tester->getDisplay());
        // A block is broken into lines where the terminal ends.
        return [$exit, (string) preg_replace('/ *\n {9}/', ' ', $tester->getDisplay())];
    }

    /**
     * Of a theme that says this on its home page.
     *
     * @param array<string,string> $files
     * @param array<string,mixed> $json
     */
    private function zip(string $says, array $files = [], array $json = []): string
    {
        $path = sys_get_temp_dir() . '/zip-' . bin2hex(random_bytes(6)) . '.zip';
        $this->zips[] = $path;
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $files += [
            'theme.json' => ThemeFixture::json('whatever', $json),
            'templates/index.twig' => $says,
            'assets/site.css' => '.a {}',
        ];
        foreach ($files as $file => $contents) {
            $zip->addFromString($file, $contents);
        }
        $zip->close();
        return $path;
    }

    private function assertNothingWaits(): void
    {
        self::assertFileDoesNotExist($this->incoming());
    }
}
