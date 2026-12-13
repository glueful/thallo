<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Themes\ThemeChangeBusy;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Core\Tests\Support\HeldThemeLock;
use Thallo\Render\Console\ThemeCloneCommand;
use Thallo\Render\Http\Controllers\TemplatesAdminController;
use Thallo\Render\Templates\ThemeCloner;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;

/** A copy of a theme, as Duplicate always made it, under the same rules as an installed one. */
final class ThemeDuplicateTest extends AppTestCase
{
    use ChildProcesses;
    use ReviewedThemes;

    protected function tearDown(): void
    {
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    public function testDuplicateFollowsTheSameRules(): void
    {
        $source = $this->theme(['templates/a.twig' => 'a']);
        $name = $this->free();
        $this->choose($name);
        $review = $this->review($source, $name);
        self::assertSame($name, $review->toArray()['goes_live_on'][0]['after']);
        $e = $this->refusal(ThemeChangeRefused::LIVE, fn () => $this->duplicate($review));
        self::assertSame(['this site'], $e->list);
        self::assertDirectoryDoesNotExist($this->themeDir($name));

        $this->edit($name, 'entry/page.twig', "{% include 'partials/mine.twig' %}");
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $this->duplicate($review, true));
        $this->refusal(
            ThemeChangeRefused::CONFLICT,
            fn () => $this->duplicate($this->review($source, $name), true),
        );

        $this->edit($name, 'entry/page.twig', 'works');
        $theme = $this->duplicate($this->review($source, $name), true);
        self::assertSame([$name, $this->themeDir($name), 'folder'], [$theme->name, $theme->dir, $theme->source]);
        self::assertSame($name, $this->services()->usage()->inEffect($name));
        $this->refusal(ThemeChangeRefused::TAKEN, fn () => $this->duplicate($this->review($source, $name), true));
        self::assertSame([], $this->copies());
    }

    /** So a deploy that gives the whole site to another user most often finds nothing of this one's. */
    public function testNothingIsLeftWhereNothingElseWaits(): void
    {
        $name = $this->free();
        $this->duplicate($this->review($this->theme(), $name));
        self::assertDirectoryDoesNotExist($this->incoming());
        // Nor where it was not made.
        $review = $this->review($this->theme(), $name = $this->free());
        self::assertDirectoryExists($this->incoming());
        $changes = $this->services()->changes(function () use ($review): void {
            @unlink($this->fileOf($review));
        });
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->duplicate($review->token, self::ADA, false));
        self::assertDirectoryDoesNotExist($this->incoming());
        self::assertDirectoryDoesNotExist($this->themeDir($name));
        // Nobody can confirm a review that was made and refused in one call.
        $this->choose($name);
        self::assertSame(422, $this->create($name, 'default')['status']);
        self::assertDirectoryDoesNotExist($this->incoming());
    }

    /** As where a deploy gave the folder away between the two: what waited is gone, and it starts again. */
    public function testWhereTheFolderWentSinceTheReviewItStartsAgain(): void
    {
        $name = $this->free();
        $source = $this->theme();
        $review = $this->review($source, $name);
        exec('rm -rf ' . escapeshellarg($this->incoming()));
        touch($this->incoming());
        $e = $this->refusal(ThemeChangeRefused::CHANGED, fn () => $this->duplicate($review));
        self::assertStringEndsWith('Start again.', $e->getMessage());
        self::assertSame($name, $this->duplicate($this->review($source, $name))->name);
    }

    public function testTheCopyIsWhatItAlwaysWas(): void
    {
        $source = $this->theme(
            ['templates/a.twig' => 'a', 'assets/deep/b.js' => 'b', '.hidden' => 'h'],
            ['title' => 'T', 'author' => 'A', 'tags' => ['x']],
        );
        $outside = $this->theme(['templates/linked.twig' => 'linked', 'assets/in/c.js' => 'c']);
        symlink($this->themeDir($outside) . '/templates/linked.twig', $this->themeDir($source) . '/templates/l.twig');
        symlink($this->themeDir($outside) . '/assets/in', $this->themeDir($source) . '/assets/in');
        $name = $this->free();
        $umask = umask(0077);
        try {
            $dir = $this->duplicate($this->review($source, $name))->dir;
        } finally {
            umask($umask);
        }
        self::assertStringEqualsFile($dir . '/templates/a.twig', 'a');
        self::assertStringEqualsFile($dir . '/assets/deep/b.js', 'b');
        self::assertStringEqualsFile($dir . '/.hidden', 'h');
        self::assertFalse(is_link($dir . '/templates/l.twig'));
        self::assertStringEqualsFile($dir . '/templates/l.twig', 'linked');
        self::assertFalse(is_link($dir . '/assets/in'));
        self::assertSame(['.', '..'], scandir($dir . '/assets/in'), 'of a linked folder there is the folder');
        $json = json_decode((string) file_get_contents($dir . '/theme.json'), true);
        self::assertSame([$name, "A copy of the {$source} theme."], [$json['name'], $json['description']]);
        self::assertSame([], array_intersect_key($json, ['title' => 1, 'author' => 1, 'tags' => 1]));
        self::assertSame(
            [0700, 0700, 0600],
            array_map(static fn (string $path): int => fileperms($dir . $path) & 0777, ['', '/assets', '/theme.json']),
        );
    }

    /** As it always was: of a linked folder the copy has the folder alone, also where a stylesheet is in it. */
    public function testAThemeWithItsStylesheetsInALinkedFolderIsCopiedAndTheReviewSaysWhatIsLeftOut(): void
    {
        $outside = $this->theme(['assets/css/main.css' => '.a {}']);
        $source = $this->theme(['templates/a.twig' => 'a'], ['stylesheets' => ['assets/css/main.css']]);
        symlink($this->themeDir($outside) . '/assets/css', $this->themeDir($source) . '/assets/css');
        $name = $this->free();
        $review = $this->review($source, $name);
        self::assertTrue($review->installable(), json_encode($review->toArray()['check']) ?: '');
        $this->services()->changes()->duplicate($review->token, self::ADA, false);
        self::assertSame(['.', '..'], scandir($this->themeDir($name) . '/assets/css'));
        self::assertFileExists($this->themeDir($name) . '/templates/a.twig');
        self::assertSame(
            ['"assets/css" is a link to a folder. The copy gets that folder with nothing in it.'],
            $review->toArray()['notices'],
        );
        self::assertSame([], $this->review($outside, $this->free())->toArray()['notices']);

        // Where visitors would get it at once, it has to work.
        $name = $this->free();
        $this->choose($name);
        $review = $this->review($source, $name);
        $this->refusal(ThemeChangeRefused::PROBLEMS, fn () => $this->duplicate($review, true));
        self::assertDirectoryDoesNotExist($this->themeDir($name));
    }

    /** As the message always did. */
    public function testAFileThatCannotBeReadIsNamedByTheReview(): void
    {
        $source = $this->theme(['templates/a.twig' => 'a']);
        $this->close($source, 'templates/a.twig');
        try {
            $this->review($source, $this->free());
            self::fail('it was reviewed');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('templates/a.twig', $e->getMessage());
            self::assertStringNotContainsString($this->themesDir(), $e->getMessage());
        }
    }

    /** Others wait for the lock, for ten seconds. */
    public function testTheSourceIsReadOnceUnderTheLock(): void
    {
        $source = $this->theme(['assets/counted.txt' => 'a']);
        $review = $this->review($source, $this->free());
        $said = $this->child($review, 'reads');
        self::assertStringContainsString("\ndone\n", $said);
        $underTheLock = substr($said, (int) strpos($said, "\nlocked\n"));
        self::assertSame(1, substr_count($underTheLock, "read {$source}\n"), $said);
    }

    /** As on a mount that belongs to another user. Everything can be read all the same. */
    public function testRightsThatCannotBeChangedDoNotStopIt(): void
    {
        $name = $this->free();
        self::assertStringContainsString("\ndone\n", $this->child($this->review($this->theme(), $name), 'no-chmod'));
        self::assertFileExists($this->themeDir($name) . '/theme.json');
        $name = $this->free();
        $review = $this->services()->reviews()->install($this->upload(), self::ADA, $name);
        self::assertStringContainsString("\ndone\n", $this->child($review, 'no-chmod'));
        $this->nextRequest();
        self::assertNotNull($this->container()->get(ThemeResolver::class)->resolve($name));
    }

    /** Also where that has the same files by name, as after a fault of the disk. */
    public function testAVersionThatIsNotWhatWasCopiedIsNotUsed(): void
    {
        $name = $this->free();
        $review = $this->services()->reviews()->install($this->upload(), self::ADA, $name);
        self::assertStringContainsString("\nunwritable: ", $this->child($review, 'altered'));
        $this->nextRequest();
        self::assertNull($this->container()->get(ThemeResolver::class)->resolve($name));
        self::assertDirectoryDoesNotExist("{$this->themesDir()}/.installed/{$name}");
    }

    public function testADiskIsOnlyCalledFullWhereItIs(): void
    {
        $name = $this->free();
        $review = $this->review($this->theme(), $name);
        $said = $this->child($review, 'no-copy');
        self::assertStringContainsString("\nunwritable: The server could not write the theme to its disk. ", $said);
        self::assertStringNotContainsString('full', $said);
        self::assertStringContainsString('which is full or nearly full', $this->child($review, 'full'));
        self::assertFileDoesNotExist($this->themeDir($name));
    }

    /** Where .installed is on another disk. The web user reads it there too, whatever the umask. */
    public function testAVersionThatCannotBeMovedIsCopied(): void
    {
        $name = $this->free();
        $review = $this->services()->reviews()->install($this->upload(), self::ADA, $name);
        $umask = umask(0077);
        try {
            self::assertStringContainsString("\ndone\n", $this->child($review, 'no-move'));
        } finally {
            umask($umask);
        }
        $this->nextRequest();
        $dir = (string) $this->container()->get(ThemeResolver::class)->resolve($name)?->dir;
        self::assertStringEqualsFile($dir . '/templates/a.twig', 'a');
        self::assertSame(['755', '755', '644'], array_map(
            static fn (string $path): string => self::rights($dir . $path),
            ['', '/templates', '/templates/a.twig'],
        ));
        // A copy's one step is the rename.
        $name = $this->free();
        $said = $this->child($this->review($this->theme(), $name), 'no-move');
        self::assertStringContainsString('unwritable: The finished copy could not be moved', $said);
        self::assertStringNotContainsString('disk', $said);
        self::assertFileDoesNotExist($this->themeDir($name));
    }

    public function testAServerWhoseUsersShareAGroupKeepsThat(): void
    {
        $umask = umask(0002);
        try {
            $dir = $this->duplicate($this->review($this->theme(), $this->free()))->dir;
        } finally {
            umask($umask);
        }
        self::assertSame(['755', '664'], [self::rights($dir), self::rights($dir . '/theme.json')]);
    }

    /** Its record would hide the copy, and is cleared away first, under the same lock. */
    public function testTheNameOfADeletedThemeIsFree(): void
    {
        $theme = $this->installed();
        $this->record($theme->markDeleted());
        $this->themeDirs[] = $this->themeDir($theme->name);
        self::assertSame('folder', $this->duplicate($this->review($this->theme(), $theme->name))->source);
    }

    public function testItIsInTheAuditLog(): void
    {
        $source = $this->theme();
        $name = $this->free();
        $review = $this->container()->get(ThemeReviews::class)->duplicate($source, self::ADA, $name);
        $this->container()->get(ThemeChanges::class)->duplicate($review->token, self::ADA, false);
        $row = $this->assertAudited($name, 'theme.duplicated', ['copy_of' => $source, 'live_at_once' => false]);
        self::assertSame(self::ADA, $row['actor_uuid']);
    }

    /** One of them was never looked into before there were reviews, so nothing new is asked of it. */
    public function testAThemeThatWouldNotPassTheWholeCheckIsStillCopied(): void
    {
        $source = $this->theme(['templates/index.twig' => "{% include 'gone.twig' %}"], ['version' => null]);
        $review = $this->review($source, $this->free());
        self::assertNotSame([], $review->toArray()['check']['problems']);
        self::assertFileExists($this->duplicate($review)->dir . '/templates/index.twig');
    }

    public function testAThemeWithABrokenLinkIsNotCopiedAndItIsNamed(): void
    {
        $source = $this->theme();
        symlink('nowhere', $this->themeDir($source) . '/templates/gone.twig');
        $name = $this->free();
        $e = $this->refusal(
            ThemeChangeRefused::PROBLEMS,
            fn () => $this->duplicate($this->review($source, $name)),
        );
        self::assertStringContainsString('templates/gone.twig', $e->getMessage());
        self::assertDirectoryDoesNotExist($this->themeDir($name));
        self::assertSame([], $this->copies());
    }

    /** The copy would be served wherever the link is chosen. */
    public function testDuplicateRefusesANameADanglingLinkPointsAt(): void
    {
        $source = $this->theme();
        $name = $this->free();
        $link = $this->free();
        $early = $this->review($source, $name);
        symlink($name, $this->themeDir($link));
        $review = $this->review($source, $name);
        self::assertStringContainsString($link, $review->toArray()['taken']);
        $e = $this->refusal(ThemeChangeRefused::TAKEN, fn () => $this->duplicate($review));
        self::assertStringContainsString($link, $e->getMessage());
        // Made after the review, it is found under the lock.
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $this->duplicate($early, true));
        self::assertDirectoryDoesNotExist($this->themeDir($name));

        // An installed theme is not in a folder that the link leads to.
        $install = $this->services()->reviews()->install($this->upload(), self::ADA, $name);
        self::assertSame($name, $this->services()->changes()->install($install->token, self::ADA, false)->name);
        unlink($this->themeDir($link));
    }

    public function testAnInstallTokenDoesNotDuplicate(): void
    {
        $name = $this->free();
        $review = $this->services()->reviews()->install($this->upload(), self::ADA, $name);
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $this->duplicate($review));
        self::assertDirectoryDoesNotExist($this->themeDir($name));
    }

    public function testAWorkspaceChoosingTheNameAfterDuplicatesWarningRefusesIt(): void
    {
        $source = $this->theme();
        $name = $this->free();
        $review = $this->review($source, $name);
        $changes = $this->services()->changes(function (string $at) use ($name): void {
            $at === 'copied' && $this->choose($name);
        });
        $e = $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $changes->duplicate($review->token, self::ADA, true),
        );
        self::assertStringContainsString('would now use', $e->getMessage());
        self::assertDirectoryDoesNotExist($this->themeDir($name));
    }

    /** Between the review and the copy, between the copy and the look at it, and after that. */
    public function testASourceThatChangesOnTheWayIsRefused(): void
    {
        foreach (['', 'copied', 'locked'] as $when) {
            $source = $this->theme(['templates/a.twig' => 'a']);
            $name = $this->free();
            $review = $this->review($source, $name);
            $change = fn () => $this->put($source, 'templates/a.twig', 'another');
            $when !== '' ?: $change();
            $changes = $this->services()->changes(static function (string $at) use ($when, $change): void {
                $at === $when && $change();
            });
            $e = $this->refusal(
                ThemeChangeRefused::CHANGED,
                fn () => $changes->duplicate($review->token, self::ADA, false),
            );
            self::assertStringContainsString($source, $e->getMessage());
            self::assertDirectoryDoesNotExist($this->themeDir($name));
        }
    }

    /** The copy is what becomes the theme, so it is looked at as well. */
    public function testACopyThatIsNotItsSourceIsRefused(): void
    {
        $name = $this->free();
        $review = $this->review($this->theme(['templates/a.twig' => 'a']), $name);
        $changes = $this->services()->changes(function (string $at): void {
            $at === 'copied' && file_put_contents($this->copies()[0] . '/templates/a.twig', 'another');
        });
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->duplicate($review->token, self::ADA, false));
        self::assertDirectoryDoesNotExist($this->themeDir($name));
    }

    /** Somebody with a shell, in the last moment. */
    public function testWhatIsPutThereInTheLastMomentStays(): void
    {
        $source = $this->theme();
        foreach (['mkdir' => null, 'symlink' => null, 'touch' => null] as $make => $_) {
            $name = $this->free();
            $dir = $this->themeDir($name);
            $review = $this->review($source, $name);
            $changes = $this->services()->changes(static function (string $at) use ($make, $dir): void {
                $at === 'checked' && ($make === 'symlink' ? symlink('nowhere', $dir) : $make($dir));
            });
            $this->refusal(
                ThemeChangeRefused::TAKEN,
                fn () => $changes->duplicate($review->token, self::ADA, false),
            );
            self::assertFileDoesNotExist($dir . '/theme.json');
            self::assertNotFalse(lstat($dir));
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }

    public function testALostLockWritesNothing(): void
    {
        $name = $this->free();
        $review = $this->review($this->theme(), $name);
        try {
            $this->services()->changes(lock: new HeldThemeLock(0))->duplicate($review->token, self::ADA, false);
            self::fail('it went on');
        } catch (ThemeChangeLockLost) {
            self::assertDirectoryDoesNotExist($this->themeDir($name));
            self::assertSame([], $this->copies());
        }
    }

    /** A host may allow no connection more, and Duplicate worked there. */
    public function testWithoutTheLockAFreeNameIsStillCopiedTo(): void
    {
        $name = $this->free();
        $review = $this->review($this->theme(['templates/a.twig' => 'a']), $name);
        $changes = $this->services()->changes(lock: self::noLock(new ThemeChangeLockUnavailable()));
        $theme = $changes->duplicate($review->token, self::ADA, false);

        self::assertStringEqualsFile($theme->dir . '/templates/a.twig', 'a');
        self::assertNull($this->services()->reviews()->find($review->token, self::ADA, 'duplicate'));
        self::assertSame([], $this->copies());
    }

    /** Nobody can be kept from changing it meanwhile, so nothing goes live that way. */
    #[DataProvider('whatIsNotDoneWithoutTheLock')]
    public function testWithoutTheLockNothingElseIs(string $reason, ?string $renderTheme, \Closure $before): void
    {
        $name = $this->free();
        $services = $this->services($renderTheme === null ? 'default' : strtoupper($name));
        $before->call($this, $name);
        $review = $services->reviews()->duplicate($this->theme(), self::ADA, $name);
        $changes = $services->changes(lock: self::noLock(new ThemeChangeLockUnavailable()));
        $e = $this->refusal($reason, fn () => $changes->duplicate($review->token, self::ADA, true));

        self::assertStringContainsString('could also not keep other theme changes out', $e->getMessage());
        self::assertStringContainsString('try another name, or try again later', $e->getMessage());
        self::assertFileDoesNotExist($this->themeDir($name) . '/theme.json');
    }

    /** @return iterable<string, array{string, ?string, \Closure}> */
    public static function whatIsNotDoneWithoutTheLock(): iterable
    {
        yield 'a chosen name' => [ThemeChangeRefused::LIVE, null, function (string $name): void {
            $this->choose($name);
        }];
        yield 'chosen in capitals' => [ThemeChangeRefused::LIVE, null, function (string $name): void {
            $this->choose(strtoupper($name));
        }];
        yield 'RENDER_THEME in capitals' => [ThemeChangeRefused::LIVE, 'it', function (): void {
        }];
        yield 'a folder' => [ThemeChangeRefused::TAKEN, null, function (string $name): void {
            mkdir($this->themeDir($name));
        }];
        yield 'a deleted theme not cleared away yet' => [ThemeChangeRefused::TAKEN, null, function (string $n): void {
            $record = ThemeRecord::installed($n, $this->version($n));
            $this->record($record->markDeleted());
        }];
    }

    public function testWithoutTheLockAChoiceInTheLastMomentRefusesIt(): void
    {
        $name = $this->free();
        $review = $this->review($this->theme(), $name);
        $changes = $this->services()->changes(
            fn (string $at) => $at === 'copied' && $this->choose($name),
            self::noLock(new ThemeChangeLockUnavailable()),
        );
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->duplicate($review->token, self::ADA, true));
        self::assertDirectoryDoesNotExist($this->themeDir($name));
    }

    /** Another change is running, so the lock is there, and is respected. */
    public function testWhileTheLockIsTakenNothingIsCopied(): void
    {
        $name = $this->free();
        $review = $this->review($this->theme(), $name);
        $changes = $this->services()->changes(lock: self::noLock(new ThemeChangeBusy()));
        try {
            $changes->duplicate($review->token, self::ADA, false);
            self::fail('it went on');
        } catch (ThemeChangeBusy) {
            self::assertDirectoryDoesNotExist($this->themeDir($name));
        }
    }

    /** The command and the admin's action review and confirm in one call. */
    public function testTheCommandAndTheAdminStillCopyInOneCall(): void
    {
        $command = new CommandTester(new ThemeCloneCommand($this->container()->get(ThemeCloner::class)));
        $one = $this->free();
        self::assertSame(0, $command->execute(['name' => $one]), $command->getDisplay());
        self::assertFileExists($this->themeDir($one) . '/templates/layout.twig');

        $two = $this->free();
        $answer = $this->create($two, $one);
        self::assertSame(200, $answer['status'], json_encode($answer) ?: '');
        self::assertSame($two, $answer['data']['theme']);
        self::assertContains($two, $answer['data']['themes']);

        $three = $this->free();
        $this->choose($three);
        $answer = $this->create($three, $one);
        self::assertSame(422, $answer['status']);
        self::assertStringContainsString('the chosen theme of this site', $answer['message']);
        self::assertSame(1, $command->execute(['name' => $three]));
        self::assertStringContainsString('the chosen theme', $command->getDisplay());
        self::assertDirectoryDoesNotExist($this->themeDir($three));
    }

    /** It worked before the tables were made, so nobody can have chosen a theme or edited one. */
    public function testItCopiesBeforeTheDatabaseIsSetUp(): void
    {
        $name = $this->free();
        $schema = getenv('DB_PGSQL_SCHEMA');
        putenv('DB_PGSQL_SCHEMA=no_tables_' . bin2hex(random_bytes(4)));
        try {
            $child = $this->startChild('theme_change_child.php', ['clone', $name]);
        } finally {
            putenv($schema === false ? 'DB_PGSQL_SCHEMA' : "DB_PGSQL_SCHEMA={$schema}");
        }
        self::assertStringContainsString("made {$name}\n", $child->finish());
        self::assertFileExists($this->themeDir($name) . '/theme.json');
    }

    /** Everything that a process says which confirms it, with such a disk. */
    private function child(ThemeReview $review, string $disk): string
    {
        $args = [$review->action, $review->token, self::ADA, '0', $this->smallDefault(), '', '', $disk];
        return $this->startChild('theme_change_child.php', $args)->finish();
    }

    /** @return array<string,mixed> */
    private function create(string $name, string $from): array
    {
        $this->nextRequest();
        $answer = $this->container()->get(TemplatesAdminController::class)->createTheme(
            Request::create('/x', 'POST', content: (string) json_encode(['name' => $name, 'from' => $from])),
        );
        return ['status' => $answer->getStatusCode()] + json_decode((string) $answer->getContent(), true);
    }

    private function review(string $source, string $name): ThemeReview
    {
        return $this->services()->reviews()->duplicate($source, self::ADA, $name);
    }

    private function duplicate(ThemeReview $review, bool $live = false): ResolvedTheme
    {
        $theme = $this->services()->changes()->duplicate($review->token, self::ADA, $live);
        self::assertEquals($theme, $this->container()->get(ThemeResolver::class)->resolve($theme->name));
        return $theme;
    }

    private static function noLock(\RuntimeException $why): ThemeChangeLock
    {
        return new class ($why) implements ThemeChangeLock {
            public function __construct(private readonly \RuntimeException $why)
            {
            }

            public function exclusive(callable $work): mixed
            {
                throw $this->why;
            }

            public function shared(callable $work): mixed
            {
                throw $this->why;
            }

            public function assertHeld(): void
            {
                throw new \LogicException();
            }
        };
    }
}
