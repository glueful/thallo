<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocksLive;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Console\ReviewedThemeCommand;
use Thallo\Render\Console\ThemeCloneCommand;
use Thallo\Render\Console\ThemeInstallCommand;
use Thallo\Render\Console\ThemeReplaceCommand;
use Thallo\Render\Console\ThemeRestoreCommand;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReviews;

/** The same question in a terminal, which shows all of it and takes `--hide-blocks` for an answer. */
final class LiveThemeLossCommandsTest extends AppTestCase
{
    use HidingThemes;

    private string $zip = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->aSiteWithACard();
        $this->zip = sys_get_temp_dir() . '/zip-' . bin2hex(random_bytes(6)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($this->zip, \ZipArchive::CREATE);
        $files = ['theme.json' => ThemeFixture::json('whatever'), 'templates/index.twig' => 'new',
            'assets/site.css' => '.a {}'];
        foreach ($files as $file => $contents) {
            $zip->addFromString($file, $contents);
        }
        $zip->close();
    }

    protected function tearDown(): void
    {
        unlink($this->zip);
        $this->removeHidingThemes();
        parent::tearDown();
    }

    #[DataProvider('actions')]
    public function testYesDoesNotStandInForHideBlocks(string $action): void
    {
        $name = $this->readyFor($action);
        $was = $this->stateOf($name);

        [$exit, $said] = $this->runs($action, $name, ['--live' => true, '--yes' => true]);

        self::assertSame(1, $exit);
        self::assertStringContainsString('1 place that visitors see, 0 drafts and 0 saved sections:', $said);
        self::assertStringContainsString("\n  Footer: Card\n", $said);
        self::assertStringContainsString('Visitors would lose content in 1 place, listed above', $said);
        self::assertStringContainsString('add --hide-blocks.', $said);
        self::assertSame($was, $this->stateOf($name));
        // Nor does it stand in for the others.
        self::assertSame(1, $this->runs($action, $name, ['--live' => true, '--hide-blocks' => true])[0]);
        self::assertSame(1, $this->runs($action, $name, ['--yes' => true, '--hide-blocks' => true])[0]);
        self::assertSame($was, $this->stateOf($name));

        [$exit, $said] = $this->runs($action, $name, ['--live' => true, '--yes' => true, '--hide-blocks' => true]);
        self::assertSame(0, $exit, $said);
        self::assertStringContainsString("\n  Footer: Card\n", $said);
        self::assertNotSame($was, $this->stateOf($name));
    }

    public function testBeforeTheMigrationsItSaysToFinishTheUpdate(): void
    {
        $name = $this->readyFor('replace');
        $sql = $this->connection()->getPDO();
        $sql->exec('ALTER TABLE block_searches RENAME TO block_searches_later');
        try {
            [$exit, $said] = $this->runs('replace', $name, ['--live' => true, '--yes' => true]);
        } finally {
            $sql->exec('ALTER TABLE block_searches_later RENAME TO block_searches');
        }
        self::assertSame(1, $exit);
        self::assertStringContainsString('Finish the update first: run the migrations.', $said);
        self::assertStringContainsString('php glueful migrate:run', (string) preg_replace('/\s+/', ' ', $said));
        self::assertSame('old', $this->homeOf($name));
    }

    public function testItIsAQuestionOfItsOwn(): void
    {
        $name = $this->readyFor('replace');
        foreach ([['no'], ['yes', 'no']] as $answers) {
            [$exit, $said] = $this->runs('replace', $name, ['--live' => true], $answers);
            self::assertSame(1, $exit);
            self::assertStringContainsString('Nothing was changed.', $said);
            self::assertSame('old', $this->homeOf($name));
        }
        self::assertMatchesRegularExpression('/Do you trust.*Hide the content listed above/s', $said);
        [$exit, $said] = $this->runs('replace', $name, ['--live' => true], ['yes', 'yes']);
        self::assertSame(0, $exit, $said);
        self::assertSame('new', $this->homeOf($name));
    }

    /** Every place is printed, not only those of the first answer, and drafts as what they are. */
    public function testEveryPlaceIsPrinted(): void
    {
        $name = $this->readyFor('replace');
        for ($i = 0; $i < 60; $i++) {
            [$entry] = $this->entry();
            $this->saveBody($entry, [self::card()], "Page number {$i}.");
        }
        $this->section(self::card());
        [, $said] = $this->runs('replace', $name, ['--live' => true, '--yes' => true]);
        self::assertStringContainsString('1 place that visitors see, 60 drafts and 1 saved section:', $said);
        for ($i = 0; $i < 60; $i++) {
            self::assertStringContainsString("\n  Page number {$i}. (en): Card, a draft\n", $said);
        }
        self::assertStringContainsString("\n  Section: Card, a saved section\n", $said);
    }

    /** What is confirmed is what was printed. */
    public function testContentPublishedAfterItWasPrintedIsNotHidden(): void
    {
        $name = $this->readyFor('replace');
        $command = new ThemeReplaceCommand(
            fn () => $this->container()->get(\Thallo\Render\Themes\ThemeUploads::class),
            fn (): ThemeReviews => $this->services()->reviews(),
            function (): ThemeChanges {
                $this->region('header', [self::card()]);
                return $this->services()->changes();
            },
            $this->themesDir(),
        );
        $input = ['name' => $name, 'zip' => $this->zip, '--live' => true, '--yes' => true, '--hide-blocks' => true];
        [$exit, $said] = $this->tell($command, $input, []);
        self::assertSame(1, $exit);
        self::assertStringContainsString('has changed since it was listed', $said);
        self::assertStringContainsString('Run the command again.', $said);
        self::assertSame('old', $this->homeOf($name));
    }

    /** A page of the list cannot be read any more: the only one that has anything, or the second of two. */
    public function testAListThatWasNotPrintedToItsEndIsNotConfirmed(): void
    {
        $name = $this->readyFor('replace');
        for ($i = 0; $i < 200; $i++) {
            $this->draft([self::card()]);
        }
        foreach ([1, 2] as $missing) {
            $pages = 0;
            $hidden = $this->services()->hidden($this->searching(
                static function (string $what) use (&$pages, $missing): ?bool {
                    return $what === 'find' && ++$pages === $missing ? false : null;
                },
            ));
            $command = new ThemeReplaceCommand(
                fn () => $this->container()->get(\Thallo\Render\Themes\ThemeUploads::class),
                fn (): ThemeReviews => $this->services()->reviews(hidden: $hidden),
                fn (): ThemeChanges => $this->services()->changes(),
                $this->themesDir(),
            );
            $input = ['name' => $name, 'zip' => $this->zip, '--live' => true, '--yes' => true,
                '--hide-blocks' => true];
            [$exit, $said] = $this->tell($command, $input, []);
            self::assertGreaterThanOrEqual($missing, $pages);
            self::assertSame(1, $exit, $said);
            self::assertStringContainsString('could not be listed to its end', $said);
            self::assertSame('old', $this->homeOf($name));
        }
    }

    public function testWhereNobodySeesTheBlockNothingIsAsked(): void
    {
        $name = $this->readyFor('replace');
        $this->region('footer', []);
        [$exit, $said] = $this->runs('replace', $name, ['--live' => true, '--yes' => true]);
        self::assertSame(0, $exit, $said);
        self::assertStringContainsString('No content uses them.', $said);
        self::assertSame('new', $this->homeOf($name));
    }

    public function testTheHelpSaysWhatIsPrinted(): void
    {
        foreach ([ThemeInstallCommand::class, ThemeReplaceCommand::class, ThemeRestoreCommand::class] as $command) {
            $option = $this->container()->get($command)->getDefinition()->getOption('hide-blocks');
            self::assertStringContainsString('from every workspace', $option->getDescription());
        }
    }

    /**
     * @param array<string,mixed> $options
     * @param list<string> $answers
     * @return array{int, string}
     */
    private function runs(string $action, string $name, array $options, array $answers = []): array
    {
        [$command, $input] = match ($action) {
            'install' => [ThemeInstallCommand::class, ['zip' => $this->zip, '--name' => $name]],
            'duplicate' => [ThemeCloneCommand::class, ['name' => $name, '--from' => $this->theme()]],
            'replace' => [ThemeReplaceCommand::class, ['name' => $name, 'zip' => $this->zip]],
            'restore' => [ThemeRestoreCommand::class, ['name' => $name]],
        };
        return $this->tell($this->container()->get($command), $input + $options, $answers);
    }

    /**
     * @param array<string,mixed> $input
     * @param list<string> $answers
     * @return array{int, string}
     */
    private function tell(ReviewedThemeCommand $command, array $input, array $answers): array
    {
        $this->nextRequest();
        $tester = new CommandTester($command);
        $tester->setInputs($answers);
        $exit = $tester->execute($input, ['interactive' => $answers !== []]);
        // A block is broken into lines where the terminal ends.
        return [$exit, (string) preg_replace('/ *\n {9}/', ' ', $tester->getDisplay())];
    }
}
