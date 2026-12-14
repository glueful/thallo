<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeDeletion;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcess;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Store\DeletedFolder;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeReview;

/** A Delete that ends in the middle, others that change themes at the same moment, and themes that come later. */
final class ThemeDeleteCrashTest extends AppTestCase
{
    use ChildProcesses;
    use DeletedThemes;

    private const BEFORE = ['found', 'locked', 'cleaned', 'checked', 'named'];
    private const AFTER = ['recorded', 'switched off', 'taken away', 'versions gone', 'record gone', 'files gone',
        'kept', 'used', 'let go', 'told', 'noted'];

    /** @var list<ChildProcess> */
    private array $children = [];

    protected function tearDown(): void
    {
        foreach ($this->children as $child) {
            $child->kill();
        }
        $this->choose(null);
        $this->removeReviewedThemes();
        $this->connection()->table('render_templates')->where('theme', 'LIKE', 'check%')->delete();
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function before(): array
    {
        return array_combine(self::BEFORE, array_map(static fn (string $step): array => [$step], self::BEFORE));
    }

    /** @return array<string, array{string}> */
    public static function after(): array
    {
        return array_combine(self::AFTER, array_map(static fn (string $step): array => [$step], self::AFTER));
    }

    #[DataProvider('before')]
    public function testKilledBeforeTheMarkLeavesItIntact(string $step): void
    {
        $name = $this->both();
        $was = $this->filesOf($name);
        $review = $this->deleteReview($name);
        $this->killAt($review, $step);

        self::assertSame('installed', $this->homeOf($name));
        self::assertTrue($this->isShown($name));
        self::assertSame(['index.twig' => true], $this->editsOf($name));
        $this->nextOperation();
        self::assertSame($was, $this->filesOf($name));
        $this->services()->changes()->delete($review->token, self::ADA);
        $this->assertNothingLeft($name);
    }

    #[DataProvider('after')]
    public function testKilledAfterTheMarkItIsGoneAndTheNextOperationFinishes(string $step): void
    {
        $name = $this->both();
        $review = $this->deleteReview($name);
        $this->killAt($review, $step);
        $this->assertGoneForEverybody($name);
        if (in_array($step, ['recorded', 'switched off'], true)) {
            self::assertDirectoryExists($this->themeDir($name));
        }

        $this->installNamed('another');
        $this->assertNothingLeft($name);
        self::assertSame(['index.twig' => false], $this->editsOf($name));
        // Whoever never got an answer sends it again.
        $this->refusal(
            in_array($step, ['used', 'let go', 'told', 'noted'], true)
                ? ThemeChangeRefused::CHANGED
                : ThemeChangeRefused::TAKEN,
            fn () => $this->services()->changes()->delete($review->token, self::ADA),
        );
    }

    /** Half of its files are gone then, and nobody must ever find the other half as a theme. */
    public function testKilledAmongItsFilesItIsGoneAndTheNextOperationFinishes(): void
    {
        $files = [];
        for ($i = 0; $i < 10; $i++) {
            $files["assets/{$i}.css"] = (string) $i;
        }
        $copied = $this->copiedByHand('x', $files);
        $installed = $this->installNamed('y', $files)->name;
        foreach ([$copied, $installed] as $name) {
            $said = $this->confirm($this->deleteReview($name), '', 'dies')->finish();
            self::assertStringContainsString("\nswitched off\n", $said);
            self::assertStringNotContainsString("\nfiles gone\n", $said);
            $this->assertGoneForEverybody($name);
            self::assertDirectoryDoesNotExist($this->themeDir($name));
            $this->nextOperation();
            $this->assertNothingLeft($name);
        }
    }

    /** The folder of an image in a container, say. Its files can go all the same. */
    public function testAFolderThatCannotBeMovedIsEmptiedWhereItIs(): void
    {
        foreach (['', 'recorded'] as $killedAt) {
            $name = $this->both();
            $review = $this->deleteReview($name);
            if ($killedAt !== '') {
                $this->killAt($review, $killedAt);
                $review = $this->deleteReview($this->copiedByHand('another'));
            }
            self::assertStringContainsString("\ndone\n", $this->confirm($review, '', 'stuck')->finish());
            $this->assertNothingLeft($name);
        }
        $link = $this->free();
        symlink($this->copiedByHand('a theme'), $this->themeDir($link));
        $this->confirm($this->deleteReview($link), '', 'stuck')->finish();
        $this->assertNothingLeft($link);
    }

    public function testKilledWhileItIsEmptiedWhereItIsItStaysGone(): void
    {
        $name = $this->copiedByHand('x', ['a.txt' => 'a', 'assets/1.css' => '1', 'assets/2.css' => '2',
            'assets/3.css' => '3', 'assets/4.css' => '4', 'assets/5.css' => '5']);
        $review = $this->deleteReview($name);
        $this->killAt($review, 'recorded');
        $this->nextRequest();
        $other = $this->deleteReview($this->copiedByHand('another'));
        $said = $this->confirm($other, '', 'stuck, dies')->finish();
        self::assertStringNotContainsString("\ncleaned\n", $said);
        self::assertFileDoesNotExist($this->themeDir($name) . '/a.txt');
        self::assertFileExists($this->themeDir($name) . '/theme.json');
        $this->assertGoneForEverybody($name);
        $this->nextOperation();
        $this->assertNothingLeft($name);
    }

    /** The last moment of that: neither its files nor what says that it is the deleted one are there. */
    public function testAnEmptyFolderThatIsLeftOfItGoes(): void
    {
        $name = $this->copiedByHand('x');
        $this->killAt($this->deleteReview($name), 'recorded');
        exec('rm -rf ' . escapeshellarg($this->themeDir($name)));
        mkdir($this->themeDir($name));
        $this->nextOperation();
        $this->assertNothingLeft($name);
    }

    /** Nobody can say whose an empty folder is, so only an empty one may go. */
    public function testWhatArrivesInAnEmptyFolderAtThatMomentIsKept(): void
    {
        $name = $this->copiedByHand('x');
        $this->killAt($this->deleteReview($name), 'recorded');
        exec('rm -rf ' . escapeshellarg($this->themeDir($name)));
        mkdir($this->themeDir($name));
        $other = $this->deleteReview($this->copiedByHand('another'));
        self::assertStringContainsString("\ndone\n", $this->confirm($other, '', 'arrives')->finish());
        self::assertStringEqualsFile($this->themeDir($name) . '/theme.json', 'new');
        self::assertNull($this->recordOf($name), 'it is a later theme, which nothing hides');
        self::assertSame([], $this->takenAway());
    }

    /** It stays hidden and its name taken, until somebody lets it go. */
    public function testAFolderThatCannotBeRemovedKeepsTheNameTaken(): void
    {
        $name = $this->copiedByHand('x');
        $delete = $this->confirm($this->deleteReview($name), 'recorded', 'stuck');
        $delete->waitFor('recorded');
        $closed = $this->themeDir($name) . '/templates';
        chmod($closed, 0555);
        clearstatcache();
        if (is_writable($closed)) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        $delete->signal('go');
        $said = $delete->finish();
        self::assertStringContainsString("\ndone\n", $said);
        self::assertStringContainsString('left behind: Not everything of it could be cleared away on the', $said);
        self::assertStringContainsString('Until then no other theme can have its name.', $said);
        $this->assertGoneForEverybody($name);
        self::assertFileExists($this->themeDir($name) . '/theme.json');
        self::assertTrue($this->recordOf($name)?->deleted);
        $review = $this->services()->reviews()->install($this->upload(), self::ADA, $name);
        self::assertNotNull($review->toArray()['taken']);
        chmod($closed, 0755);
        $this->nextOperation();
        $this->assertNothingLeft($name);
    }

    /** It is out of the way then, and the name is free, but the disk has its files still. */
    public function testAFolderThatIsTakenAwayAndCannotBeRemovedIsSaid(): void
    {
        $name = $this->copiedByHand('x');
        $review = $this->deleteReview($name);
        $close = function (string $step) use ($name): void {
            $step !== 'recorded' ?: chmod($this->themeDir($name) . '/templates', 0555);
        };
        $left = $this->services()->changes($close)->delete($review->token, self::ADA);
        $taken = $this->takenAway();
        if ($taken === []) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        self::assertStringContainsString('still on the server', (string) $left);
        self::assertNull($this->recordOf($name));
        self::assertDirectoryDoesNotExist($this->themeDir($name));
        chmod($taken[0] . '/templates', 0755);
        $this->nextOperation();
        $this->assertNothingLeft($name);
    }

    /** Nobody removes what is not Thallo's, so nobody may promise it. */
    public function testAFileOfSomebodyElseAmongTheVersionsIsSaidAndStays(): void
    {
        $name = $this->installNamed('x')->name;
        $file = "{$this->themesDir()}/.installed/{$name}/notes.txt";
        file_put_contents($file, 'mine');
        $review = $this->deleteReview($name);
        $this->nextRequest();
        $left = $this->services()->changes()->delete($review->token, self::ADA);
        $this->nextOperation();
        self::assertStringEqualsFile($file, 'mine');
        unlink($file);
        rmdir(dirname($file));
        self::assertStringEndsWith('A later change of a theme tries again.', (string) $left);
    }

    /** Whoever has a shell waits for no lock, and the site may show that theme by now. */
    #[DataProvider('needed')]
    public function testAThemeThatNeedsItByNowKeepsItsFolder(string $at, string $part): void
    {
        $name = $part === 'only version' ? $this->installNamed('installed')->name : $this->both();
        $other = $this->copiedByHand('other');
        exec('rm -rf ' . escapeshellarg($this->themeDir($other) . '/templates'));
        $need = function () use ($name, $other, $part): void {
            $version = $this->recordOf($name)?->revisions ?? [];
            $to = $part === 'folder' ? $name : ".installed/{$name}/" . end($version);
            symlink("../{$to}/templates", $this->themeDir($other) . '/templates');
        };
        $review = $this->deleteReview($name);
        if ($at === 'killed') {
            $this->killAt($review, 'recorded');
            $need();
        } else {
            $left = $this->services()->changes(static fn (string $step) => $step !== $at ?: $need())
                ->delete($review->token, self::ADA);
            self::assertStringContainsString('still on the server', (string) $left);
            self::assertStringContainsString("\"{$other}\" has a link that leads into its folder", (string) $left);
            self::assertStringNotContainsString($this->themesDir(), (string) $left);
        }
        $this->choose($other);
        $says = $part === 'folder' ? 'by hand' : 'installed';
        for ($i = 0; $i < 2; $i++) {
            self::assertSame($says, $this->homeOf($other));
            self::assertSame($other, $this->services()->usage()->inEffect($other));
            self::assertTrue($this->recordOf($name)?->deleted);
            $this->assertGoneForEverybody($name);
            $this->nextOperation();
        }
        unlink($this->themeDir($other) . '/templates');
        $this->nextOperation();
        $this->assertNothingLeft($name);
    }

    /** @return array<string, array{string, string}> */
    public static function needed(): array
    {
        return [
            'after a kill' => ['killed', 'folder'],
            'in the same Delete' => ['recorded', 'folder'],
            'its version, after a kill' => ['killed', 'version'],
            'its version, where it has no folder' => ['killed', 'only version'],
        ];
    }

    /** What links into a later theme of that name needs nothing of the old one. */
    public function testALaterFolderThatAnotherThemeNeedsDoesNotKeepTheOldOne(): void
    {
        foreach (['recorded', 'taken away'] as $step) {
            $name = $this->both();
            $this->killAt($this->deleteReview($name), $step);
            exec('rm -rf ' . escapeshellarg($this->themeDir($name)));
            rename($this->themeDir($this->copiedByHand('new')), $this->themeDir($name));
            $link = $this->free();
            symlink($name, $this->themeDir($link));
            $this->nextOperation();
            self::assertNull($this->recordOf($name));
            self::assertSame([], $this->takenAway());
            self::assertSame(['new', 'new'], [$this->homeOf($name), $this->homeOf($link)]);
        }
    }

    /** It is this folder that was deleted, whatever is in it by now. */
    public function testADeletedFolderThatChangesDoesNotComeBack(): void
    {
        $outside = $this->copiedByHand('outside', ['assets/a.css' => 'a']);
        $name = $this->both();
        symlink("../{$outside}/assets/a.css", $this->themeDir($name) . '/a.css');
        $link = $this->free();
        symlink($outside, $this->themeDir($link));
        $changes = [
            [$name, fn () => $this->put($name, '.DS_Store', 'x')],
            [$link, fn () => $this->put($outside, 'templates/index.twig', 'changed')],
        ];
        foreach ($changes as [$deleted, $change]) {
            $this->killAt($this->deleteReview($deleted), 'recorded');
            $change();
            $this->put($outside, 'assets/a.css', 'changed');
            $this->nextOperation();
            $this->assertNothingLeft($deleted);
            self::assertSame([], $this->services()->usage()->overrides($deleted));
        }
        self::assertSame('changed', $this->homeOf($outside));
    }

    /** The file that names the folder for the Delete means nothing without the mark, and is nobody's business. */
    public function testWhatAKilledDeleteWroteInTheFolderIsNoPartOfTheTheme(): void
    {
        $name = $this->copiedByHand('x');
        $was = ThemeFiles::fingerprint($this->themeDir($name));
        $this->killAt($this->deleteReview($name), 'named');
        $mark = $this->themeDir($name) . '/' . DeletedFolder::MARK;
        self::assertFileExists($mark);
        self::assertSame($was, ThemeFiles::fingerprint($this->themeDir($name)));
        $check = $this->container()->get(ThemeCheck::class)->check($this->themeDir($name), $name);
        self::assertSame([], $check->problems);
        $review = $this->services()->reviews()->duplicate($name, self::ADA, $this->free());
        $copy = $this->services()->changes()->duplicate($review->token, self::ADA, false);
        self::assertFileExists("{$copy->dir}/theme.json");
        self::assertFileDoesNotExist("{$copy->dir}/" . DeletedFolder::MARK);

        // Nor may a link of that name have anything written elsewhere.
        unlink($mark);
        $outside = $this->themeDir($copy->name) . '/theme.json';
        $json = file_get_contents($outside);
        symlink($outside, $mark);
        $this->killAt($this->deleteReview($name), 'named');
        self::assertFalse(is_link($mark));
        self::assertStringEqualsFile($outside, (string) $json);
        $this->delete($name);
        $this->assertNothingLeft($name);
    }

    public function testAVersionAJobIsReadingOutlivesTheDeleteAndTheNameIsFree(): void
    {
        $theme = $this->installNamed('one');
        $job = $this->reader($theme->dir);
        $this->delete($theme->name);
        $this->assertGoneForEverybody($theme->name);
        self::assertNull($this->recordOf($theme->name));
        self::assertStringEqualsFile("{$theme->dir}/templates/index.twig", 'one');
        self::assertNull($this->services()->reviews()->install($this->upload(), self::ADA, $theme->name)
            ->toArray()['taken']);
        $this->cleanUpLater();
        self::assertFileExists("{$theme->dir}/templates/index.twig");
        $job->signal('go');
        $job->finish();
        $this->cleanUpLater();
        $this->assertNothingLeft($theme->name);
    }

    public function testADuplicateUnderADeletedNameSurvivesTheOldLeaseAndCleanup(): void
    {
        $this->assertALaterThemeSurvives(function (string $name): void {
            $review = $this->services()->reviews()->duplicate($this->copiedByHand('new'), self::ADA, $name);
            $this->services()->changes()->duplicate($review->token, self::ADA, false);
        });
    }

    public function testAnInstallUnderADeletedNameDoesToo(): void
    {
        $this->assertALaterThemeSurvives(function (string $name): void {
            $upload = $this->upload(['templates/index.twig' => 'new']);
            $review = $this->services()->reviews()->install($upload, self::ADA, $name);
            $this->services()->changes()->install($review->token, self::ADA, false);
        });
    }

    /** @return iterable<string, array{string, string}> */
    public static function later(): iterable
    {
        foreach (['recorded', 'switched off', 'taken away', 'versions gone', 'record gone'] as $step) {
            foreach (['duplicate', 'install'] as $action) {
                yield "{$step}, {$action}" => [$step, $action];
            }
        }
    }

    #[DataProvider('later')]
    public function testADuplicateAfterAKilledDeleteSurvivesCleanup(string $step, string $action): void
    {
        $name = $this->both();
        $this->killAt($this->deleteReview($name), $step);
        // Reviewed once the name is free: until then the folder is there.
        $this->nextOperation();
        $reviews = $this->services()->reviews();
        $review = $action === 'install'
            ? $reviews->install($this->upload(['templates/index.twig' => 'new']), self::ADA, $name)
            : $reviews->duplicate($this->copiedByHand('new'), self::ADA, $name);
        $theme = $this->services()->changes()->$action($review->token, self::ADA, false);
        $was = self::allOf($theme->dir);
        $this->nextOperation();
        $this->cleanUpLater();
        self::assertSame('new', $this->homeOf($name));
        self::assertSame($was, self::allOf($theme->dir));
        self::assertSame([], $this->services()->usage()->overrides($name));
    }

    /** @return array<string, array{string, string}> the second: what comes back */
    public static function comeBack(): array
    {
        return [
            'another, before its own went' => ['recorded', 'new'],
            'the same files, before its own went' => ['recorded', 'by hand'],
            'another, after it went' => ['taken away', 'new'],
            'the same files, after it went' => ['taken away', 'by hand'],
        ];
    }

    /** By hand or by a deploy, before any other operation. */
    #[DataProvider('comeBack')]
    public function testAFolderPutThereAfterAKilledDeleteIsKept(string $step, string $says): void
    {
        $name = $this->both();
        $deploy = $this->copiedByHand('new');
        if ($says !== 'new') {
            exec('rm -rf ' . escapeshellarg($this->themeDir($deploy)));
            ThemeFiles::copy($this->themeDir($name), $this->themeDir($deploy));
        }
        $this->killAt($this->deleteReview($name), $step);
        exec('rm -rf ' . escapeshellarg($this->themeDir($name)));
        rename($this->themeDir($deploy), $this->themeDir($name));
        $was = self::allOf($this->themeDir($name));
        $this->nextOperation();
        $this->cleanUpLater();
        self::assertSame($says, $this->homeOf($name));
        self::assertSame($was, self::allOf($this->themeDir($name)));
        self::assertTrue($this->isShown($name));
        self::assertNull($this->recordOf($name));
        self::assertSame([], $this->takenAway());
    }

    public function testALinkPutThereAfterAKilledDeleteIsKept(): void
    {
        $theme = $this->copiedByHand('a theme');
        $link = $this->free();
        symlink($theme, $this->themeDir($link));
        touch($this->themeDir($theme));
        $this->killAt($this->deleteReview($link), 'recorded');
        sleep(1); // as the disk may give it the same number again
        unlink($this->themeDir($link));
        symlink($theme, $this->themeDir($link));
        $this->nextOperation();
        self::assertNull($this->recordOf($link));
        self::assertSame('a theme', $this->homeOf($link));
    }

    /** Whoever is first: the theme is chosen and stays, or it goes and cannot be chosen. */
    public function testChoosingItWhileItIsDeletedEndsWithOneRefused(): void
    {
        $name = $this->copiedByHand('one');
        $delete = $this->confirm($this->deleteReview($name), 'checked');
        $delete->waitFor('checked');
        $choice = $this->child('ask', $name);
        $choice->waitFor('ready');
        $choice->signal('go');
        $choice->waitFor('asking');
        usleep(500_000); // it could only be too short to see a mistake
        self::assertFalse($choice->isFinished(), 'it did not wait');
        $delete->signal('go');
        $delete->waitFor('done');
        $choice->waitFor('422');
        $this->assertNothingLeft($name);

        $name = $this->copiedByHand('two');
        $review = $this->deleteReview($name);
        $choice = $this->child('choose', $name);
        $choice->waitFor('held');
        $delete = $this->confirm($review, 'found');
        $delete->waitFor('found');
        $delete->signal('go');
        usleep(300_000);
        self::assertFalse($delete->isFinished(), 'it did not wait');
        $choice->signal('go');
        $choice->waitFor('chosen');
        self::assertStringContainsString("changed: The site now uses \"{$name}\"", $delete->finish());
        self::assertSame('two', $this->homeOf($name));
        self::assertSame($name, $this->services()->usage()->inEffect($name));
    }

    /** A double click, and a replacement that was reviewed at the same time. */
    public function testTwoOperationsOnItAtOnceMakeOneChange(): void
    {
        $name = $this->installNamed('one')->name;
        $review = $this->deleteReview($name);
        $replace = $this->replaceReview($name, 'two');
        $three = [$this->confirm($review, 'found'), $this->confirm($review, 'found'),
            $this->confirm($replace, 'copied')];
        foreach ([0 => 'found', 1 => 'found', 2 => 'copied'] as $i => $step) {
            $three[$i]->waitFor($step);
        }
        foreach ($three as $child) {
            $child->signal('go');
        }
        $said = array_map(static fn (ChildProcess $child): string => $child->finish(), $three);
        $done = array_filter($said, static fn (string $all): bool => str_contains($all, "\ndone\n"));
        self::assertCount(1, $done, implode("\n--\n", $said));
        self::assertStringNotContainsString('rror', implode($said));
        isset($done[2]) ? self::assertSame('two', $this->homeOf($name)) : $this->assertNothingLeft($name);
    }

    /** @param \Closure(string): void $make */
    private function assertALaterThemeSurvives(\Closure $make): void
    {
        $old = $this->installNamed('old');
        $this->edit($old->name, 'index.twig', 'edited');
        $job = $this->reader($old->dir);
        $this->delete($old->name);
        $make($old->name);
        $was = self::allOf((string) $this->now($old->name)?->dir);
        self::assertFileExists($old->dir . '/theme.json');
        $this->cleanUpLater();
        self::assertFileExists($old->dir . '/theme.json', 'it is still being read');
        $job->signal('go');
        $job->finish();
        $this->cleanUpLater();

        self::assertDirectoryDoesNotExist($old->dir);
        self::assertTrue($this->isShown($old->name));
        self::assertSame('new', $this->homeOf($old->name));
        self::assertSame($was, self::allOf((string) $this->now($old->name)?->dir));
        self::assertSame([], $this->services()->usage()->overrides($old->name));
        $this->choose($old->name);
        self::assertSame($old->name, $this->services()->usage()->inEffect($old->name));
    }

    /** A theme with a hand-copied folder, two versions over it, and an edit. */
    private function both(): string
    {
        $name = $this->copiedByHand('by hand');
        $this->replaceWith($name, 'first');
        $this->replaceWith($name, 'installed');
        $this->edit($name, 'index.twig', 'edited');
        return $name;
    }

    /** @return array<string,string> */
    private function filesOf(string $name): array
    {
        $files = self::allOf($this->themeDir($name));
        unset($files['/' . DeletedFolder::MARK]); // of a Delete that never reached its mark
        foreach ($this->versionsOnDisk($name) as $version) {
            $dir = "{$this->themesDir()}/.installed/{$name}/{$version}";
            foreach (self::allOf($dir) as $path => $contents) {
                $files[$version . $path] = $contents;
            }
        }
        return $files + ['record' => json_encode($this->recordOf($name)?->toArray())];
    }

    private function reader(string $version): ChildProcess
    {
        $this->nextRequest();
        $job = $this->children[] = $this->startChild('theme_store_child.php', ['hold', $version]);
        $job->waitFor('held');
        return $job;
    }

    private function killAt(ThemeReview $review, string $step): void
    {
        $child = $this->confirm($review, $step);
        $child->waitFor($step);
        $child->kill();
    }

    private function confirm(ThemeReview $review, string $at, string $disk = ''): ChildProcess
    {
        $this->nextRequest(); // this process must not count as a reader
        return $this->child($review->action, $review->token, self::ADA, '0', $this->smallDefault(), $at, '', $disk);
    }

    private function child(string ...$args): ChildProcess
    {
        return $this->children[] = $this->startChild('theme_change_child.php', array_values($args));
    }
}
