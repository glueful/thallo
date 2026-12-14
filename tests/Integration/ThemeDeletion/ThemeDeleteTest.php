<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeDeletion;

use Glueful\Events\EventService;
use Psr\Log\AbstractLogger;
use Thallo\Contracts\Settings\ThemeChanged;
use Thallo\Contracts\Tenancy\WriteBarrier;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Contracts\Themes\ThemeFilesChanged;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\HeldThemeLock;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Themes\OverrideSwitch;
use Thallo\Render\Themes\Store\DeletedFolder;
use Thallo\Render\Themes\Store\ThemeCleanup;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeReviews;

/** Deleting a theme that nobody uses, and everything that keeps one from being deleted. */
final class ThemeDeleteTest extends AppTestCase
{
    use DeletedThemes;

    /** @var list<string> */
    private array $outside = [];

    protected function tearDown(): void
    {
        $this->choose(null);
        $this->removeReviewedThemes();
        foreach ($this->outside as $dir) {
            exec('rm -rf ' . escapeshellarg($dir));
        }
        $this->connection()->table('render_templates')->where('theme', 'LIKE', '%check%')->delete();
        parent::tearDown();
    }

    public function testAnUnusedThemeIsGoneWithItsCardAndFolder(): void
    {
        $other = $this->copiedByHand('another');
        $installed = $this->installNamed('one')->name;
        $this->replaceWith($installed, 'two');
        $copied = $this->copiedByHand('by hand');
        $replaced = $this->copiedByHand('hidden');
        $this->replaceWith($replaced, 'installed over it');
        foreach ([$installed, $copied, $replaced] as $name) {
            self::assertTrue($this->isShown($name));
            $compiled = $this->appContext()->getBasePath() . "/storage/cache/twig/{$name}/ab/x.php";
            mkdir(dirname($compiled), 0755, true);
            touch($compiled);
            $review = $this->deleteReview(strtoupper($name));
            self::assertTrue($review->installable());
            self::assertSame(['delete', $name], [$review->action, $review->destination]);
            self::assertSame([], $review->toArray()['goes_live_on']);
            $this->services()->changes()->delete($review->token, self::ADA);
            $this->assertNothingLeft($name);
            self::assertSame([], $this->versionsOnDisk($name));
            if ($name !== $installed) {
                self::assertFileDoesNotExist($compiled, 'a later theme may have older files');
            }
        }
        self::assertSame('another', $this->homeOf($other));
        self::assertFileDoesNotExist($this->incoming());
    }

    public function testTheReviewNamesTheFolderThatGoesToo(): void
    {
        self::assertSame([], $this->deleteReview($this->installNamed('one')->name)->toArray()['notices']);
        $name = $this->copiedByHand('hidden');
        $this->replaceWith($name, 'two');
        $shown = $this->deleteReview($name)->toArray();
        self::assertSame(
            ["The folder \"themes/{$name}\" on the server is deleted too, with everything in it."],
            $shown['notices'],
        );
        self::assertSame($name, $shown['card']['name']);
        $again = $this->services()->reviews()->again($this->deleteReview($name));
        self::assertSame('delete', $again->action);
    }

    public function testItIsToldAndAudited(): void
    {
        $told = [];
        $live = 0;
        $events = $this->container()->get(EventService::class);
        $events->addListener(ThemeFilesChanged::class, static function (ThemeFilesChanged $e) use (&$told): void {
            $told[] = [$e->action, $e->theme, $e->userUuid, $e->liveOn];
        });
        $events->addListener(ThemeChanged::class, static function () use (&$live): void {
            $live++;
        });
        $name = $this->copiedByHand('x');
        $this->delete($name);
        self::assertSame([['deleted', $name, self::ADA, []]], $told);
        self::assertSame(0, $live, 'nobody had it');
        $this->assertAudited($name, 'theme.deleted', []);
    }

    public function testAThemeInUseIsRefusedAndNamesTheWorkspace(): void
    {
        $name = $this->installNamed('one')->name;
        $this->choose(strtoupper($name));
        $review = $this->deleteReview($name);
        self::assertFalse($review->installable());
        self::assertSame(['It is the chosen theme of this site.'], $review->toArray()['in_use']);
        $e = $this->refusal(
            ThemeChangeRefused::IN_USE,
            fn () => $this->services()->changes()->delete($review->token, self::ADA),
        );
        self::assertStringContainsString('this site', $e->getMessage());
        self::assertSame('one', $this->homeOf($name));

        $this->choose(null);
        $review = $this->deleteReview($name);
        $this->choose($name);
        $e = $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->delete($review->token, self::ADA),
        );
        self::assertStringContainsString("The site now uses \"{$name}\" as its theme.", $e->getMessage());
        self::assertSame('one', $this->homeOf($name));
    }

    /** Chosen and broken it is shown to nobody, and it would come back once it is mended. */
    public function testAChosenThemeThatDoesNotWorkIsRefusedToo(): void
    {
        $name = $this->copiedByHand('x', ['templates/a.twig' => '{% broken']);
        $this->choose($name);
        self::assertSame(['It is the chosen theme of this site.'], $this->deleteReview($name)->toArray()['in_use']);
    }

    public function testRenderThemesThemeIsRefused(): void
    {
        $name = $this->copiedByHand('one');
        foreach ([$name, strtoupper($name), "./{$name}", "../themes/{$name}/"] as $given) {
            $review = $this->deleteReview($name, $given);
            $e = $this->refusal(
                ThemeChangeRefused::IN_USE,
                fn () => $this->services($given)->changes()->delete($review->token, self::ADA),
            );
            self::assertContains('RENDER_THEME names it on the server.', $e->list, $given);
        }
        self::assertSame('one', $this->homeOf($name));
    }

    public function testAThemeLiveThroughALinkIsRefused(): void
    {
        $name = $this->copiedByHand('one');
        $link = $this->link($name);
        $this->choose($link);
        $review = $this->deleteReview($name);
        $e = $this->refusal(
            ThemeChangeRefused::IN_USE,
            fn () => $this->services()->changes()->delete($review->token, self::ADA),
        );
        self::assertSame(
            ['This site shows it to visitors.', "\"{$link}\" is a link that leads into its folder."],
            $e->list,
        );
        // Also when a version of its own has hidden the folder, which the link goes on serving.
        $this->replaceWith($name, 'two');
        self::assertContains('This site shows it to visitors.', $this->deleteReview($name)->toArray()['in_use']);
        self::assertSame('one', $this->homeOf($link));
    }

    public function testAThemeAnotherThemeLinksIntoIsRefused(): void
    {
        $name = $this->copiedByHand('one', ['templates/partials/a.twig' => 'a']);
        $other = $this->copiedByHand('other', ['theme.json' => ThemeFixture::json('x')]);
        exec('rm -rf ' . escapeshellarg($this->themeDir($other) . '/templates'));
        symlink("../{$name}/templates", $this->themeDir($other) . '/templates');
        $review = $this->deleteReview($name);
        $e = $this->refusal(
            ThemeChangeRefused::IN_USE,
            fn () => $this->services()->changes()->delete($review->token, self::ADA),
        );
        self::assertSame(["\"{$other}\" has a link that leads into its folder (\"templates\")."], $e->list);
        self::assertSame('one', $this->homeOf($other));

        // One that comes between the review and the confirmation.
        unlink($this->themeDir($other) . '/templates');
        $review = $this->deleteReview($name);
        self::assertTrue($review->installable());
        symlink("../{$name}/templates", $this->themeDir($other) . '/templates');
        $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->delete($review->token, self::ADA),
        );
        self::assertSame('one', $this->homeOf($other));
    }

    /** RENDER_THEME may be a path to a folder that has only links into themes/. */
    public function testAFolderOutsideThatLinksIntoItIsRefusedToo(): void
    {
        $name = $this->copiedByHand('one');
        $outside = $this->outside();
        exec('rm -rf ' . escapeshellarg("{$outside}/assets"));
        symlink($this->themeDir($name) . '/assets', "{$outside}/assets");
        $given = '../../../../../../../../../../../..' . $outside;
        $review = $this->deleteReview($name, $given);
        self::assertSame(
            ['The theme that RENDER_THEME names on the server has a link that leads into its folder ("assets").'],
            $review->toArray()['in_use'],
        );
        self::assertTrue($this->deleteReview($name)->installable());

        // One that comes in the last moment.
        unlink("{$outside}/assets");
        $review = $this->deleteReview($name, $given);
        $changes = $this->services($given)->changes(fn (string $at) => $at !== 'recorded'
            ?: symlink($this->themeDir($name) . '/assets', "{$outside}/assets"));
        $changes->delete($review->token, self::ADA);
        self::assertDirectoryExists("{$outside}/assets/");
        unlink("{$outside}/assets");
        $this->nextOperation();
        $this->assertNothingLeft($name);
    }

    public function testDeletingALinkLeavesWhatItLeadsTo(): void
    {
        $outside = $this->outside(['templates/index.twig' => 'outside']);
        $link = $this->free();
        symlink($outside, $this->themeDir($link));
        $theme = $this->copiedByHand('a theme');
        $second = $this->link($theme);
        $was = [self::allOf($outside), self::allOf($this->themeDir($theme))];
        foreach ([$link, $second] as $name) {
            $review = $this->deleteReview($name);
            self::assertStringContainsString('Only the link is deleted', $review->toArray()['notices'][0]);
            $this->services()->changes()->delete($review->token, self::ADA);
            $this->assertNothingLeft($name);
        }
        self::assertSame($was, [self::allOf($outside), self::allOf($this->themeDir($theme))]);
    }

    /** Once the disk is back it would be the theme again, which an installed version had hidden. */
    public function testALinkThatLeadsNowhereNowGoesWithTheTheme(): void
    {
        $outside = $this->outside(['templates/index.twig' => 'outside']);
        $name = $this->free();
        symlink($outside, $this->themeDir($name));
        $this->replaceWith($name, 'two');
        rename($outside, "{$outside}-away");
        $this->outside[] = "{$outside}-away";
        $this->nextRequest();
        $review = $this->deleteReview($name);
        self::assertStringContainsString('Only the link is deleted', $review->toArray()['notices'][0] ?? '');
        $this->services()->changes()->delete($review->token, self::ADA);
        rename("{$outside}-away", $outside);
        $this->assertNothingLeft($name);
        self::assertStringEqualsFile("{$outside}/templates/index.twig", 'outside');
    }

    public function testALinkInTheThemeGoesAndWhatItLeadsToStays(): void
    {
        $outside = $this->outside(['assets/a.css' => 'a', 'assets/deep/b.css' => 'b']);
        $name = $this->copiedByHand('one');
        symlink("{$outside}/assets", $this->themeDir($name) . '/linked');
        symlink("{$outside}/assets/a.css", $this->themeDir($name) . '/a.css');
        symlink("{$outside}/nothing", $this->themeDir($name) . '/broken');
        symlink('.', $this->themeDir($name) . '/itself');
        $was = self::allOf($outside);
        $this->delete($name);
        $this->assertNothingLeft($name);
        self::assertSame($was, self::allOf($outside));
    }

    public function testDefaultCannotBeDeleted(): void
    {
        foreach (['default', 'Default'] as $name) {
            self::assertStringContainsString('which cannot be deleted', $this->notReviewed($name));
        }
    }

    public function testOnlyAThemeThatIsThereCanBeDeleted(): void
    {
        $deleted = $this->copiedByHand('x');
        $this->record(ThemeRecord::installed($deleted, ThemeRecord::FOLDER)->markDeleted());
        foreach ([$this->free(), $deleted, '../themes', 'a/b', '', '.installed', '..'] as $name) {
            $this->notReviewed($name);
        }
        $broken = $this->installNamed('one')->name;
        file_put_contents("{$this->themesDir()}/.installed/{$broken}.json", '{');
        self::assertStringContainsString("themes/.installed/{$broken}.json", $this->notReviewed($broken));
        self::assertCount(1, $this->versionsOnDisk($broken));
    }

    /** It could be replaced, so it can go as well: that its version is gone helps nobody. */
    public function testAThemeWhoseVersionIsGoneCanBeDeleted(): void
    {
        $theme = $this->installNamed('one');
        exec('rm -rf ' . escapeshellarg($theme->dir));
        $this->nextRequest();
        $this->delete($theme->name);
        $this->assertNothingLeft($theme->name);
    }

    public function testAFileThatCannotBeReadRefusesIt(): void
    {
        $name = $this->copiedByHand('one', ['assets/closed.css' => 'x']);
        $review = $this->deleteReview($name);
        $this->close($name, 'assets/closed.css');
        $said = $this->notReviewed($name);
        self::assertStringContainsString('closed.css', $said);
        self::assertStringNotContainsString($this->themesDir(), $said);
        $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->delete($review->token, self::ADA),
        );
        self::assertSame('one', $this->homeOf($name));
    }

    /** Found before anything is written, so the theme stays whole. */
    public function testAFolderThatCannotBeEmptiedRefusesIt(): void
    {
        $name = $this->copiedByHand('one', ['assets/deep/a.css' => 'x']);
        $was = self::allOf($this->themeDir($name));
        $closed = $this->themeDir($name) . '/assets/deep';
        chmod($closed, 0555);
        clearstatcache();
        if (is_writable($closed)) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        $e = $this->refusal(ThemeChangeRefused::UNWRITABLE, fn () => $this->delete($name));
        self::assertStringContainsString("\"themes/{$name}/assets/deep\"", $e->getMessage());
        self::assertNull($this->recordOf($name));
        self::assertSame($was, self::allOf($this->themeDir($name)));
        chmod($closed, 0755);
        $this->delete($name);
        $this->assertNothingLeft($name);
    }

    public function testARecordThatCannotBeWrittenRefusesIt(): void
    {
        $name = $this->installNamed('one')->name;
        $installed = "{$this->themesDir()}/.installed";
        $review = $this->deleteReview($name);
        $changes = $this->services()->changes(static fn (string $at) => $at !== 'checked' ?: chmod($installed, 0555));
        if (posix_geteuid() === 0) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        $e = $this->refusal(ThemeChangeRefused::UNWRITABLE, fn () => $changes->delete($review->token, self::ADA));
        self::assertStringContainsString('"themes/.installed"', $e->getMessage());
        chmod($installed, 0755);
        self::assertSame('one', $this->homeOf($name));

        $name = $this->copiedByHand('by hand');
        $review = $this->deleteReview($name);
        $this->refusal(ThemeChangeRefused::UNWRITABLE, fn () => $changes->delete($review->token, self::ADA));
        chmod($installed, 0755);
        self::assertSame('by hand', $this->homeOf($name));
        self::assertFileDoesNotExist($this->themeDir($name) . '/' . DeletedFolder::MARK);
    }

    public function testItsOverridesAreSwitchedOffAndKeepTheirHistory(): void
    {
        $name = $this->copiedByHand('one');
        $other = $this->copiedByHand('other');
        $this->edit($name, 'index.twig', 'first');
        $this->edit($name, 'index.twig', 'second');
        $this->edit(strtoupper($name), 'layout.twig', 'in capitals');
        $this->edit($other, 'index.twig', 'stays');
        $versions = fn (): int => (int) $this->connection()->getPDO()
            ->query('SELECT count(*) FROM render_template_versions')->fetchColumn();
        $before = $versions();
        $review = $this->deleteReview($name);
        self::assertSame(['index.twig', 'layout.twig'], $review->toArray()['overridden'][0]['files']);
        $this->services()->changes()->delete($review->token, self::ADA);
        self::assertSame(['index.twig' => false], $this->editsOf($name));
        self::assertSame(['layout.twig' => false], $this->editsOf(strtoupper($name)));
        self::assertSame(['index.twig' => true], $this->editsOf($other));
        self::assertSame($before, $versions());
    }

    public function testAnEditMadeAfterTheReviewIsSwitchedOffAndKeptAsWell(): void
    {
        $name = $this->copiedByHand('one');
        $this->edit($name, 'index.twig', 'first');
        $review = $this->deleteReview($name);
        $this->edit($name, 'index.twig', 'second');
        $this->services()->changes()->delete($review->token, self::ADA);
        self::assertSame(['index.twig' => false], $this->editsOf($name));
    }

    public function testAThemeThatWasChangedAfterTheReviewStays(): void
    {
        $name = $this->copiedByHand('one');
        $review = $this->deleteReview($name);
        $this->put($name, 'templates/new.twig', 'work of the last minute');
        $confirm = fn () => $this->services()->changes()->delete($review->token, self::ADA);
        $e = $this->refusal(ThemeChangeRefused::CHANGED, $confirm);
        self::assertStringContainsString('files', $e->getMessage());

        $review = $this->deleteReview($name);
        $this->replaceWith($name, 'two');
        $e = $this->refusal(ThemeChangeRefused::CHANGED, $confirm);
        self::assertStringContainsString('was replaced by someone else', $e->getMessage());
        self::assertSame('two', $this->homeOf($name));
    }

    /** Where the disk tells capitals apart its name in small letters finds no folder. */
    public function testAFolderInCapitalsIsDeletedAsAnyOther(): void
    {
        $small = $this->copiedByHand('one');
        $name = ucfirst($small);
        $this->themeDirs[] = $this->themeDir($name);
        rename($this->themeDir($small), $this->themeDir("{$small}-"));
        rename($this->themeDir("{$small}-"), $this->themeDir($name));
        $review = $this->deleteReview($name);
        self::assertStringContainsString("\"themes/{$name}\"", $review->toArray()['notices'][0]);
        $this->put($name, 'templates/new.twig', 'x');
        $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->delete($review->token, self::ADA),
        );
        self::assertSame('one', $this->homeOf($name));
        $this->delete($name);
        $this->assertNothingLeft($small);
        self::assertFalse(@lstat($this->themeDir($name)));
    }

    /** In the moment between the checks and the mark. Whoever has a shell waits for no lock. */
    public function testWhatChangesInTheLastMomentIsFound(): void
    {
        $name = $this->copiedByHand('one');
        foreach (
            [fn () => $this->choose($name),
            fn () => $this->put($name, 'assets/new.css', 'x'),
            fn () => $this->link($name)] as $change
        ) {
            $review = $this->deleteReview($name);
            $changes = $this->services()->changes(static fn (string $at) => $at !== 'checked' ?: $change());
            $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->delete($review->token, self::ADA));
            self::assertSame('one', $this->homeOf($name));
            $this->choose(null);
        }
    }

    public function testAReviewIsForItsOwnActionAndUserAndOnce(): void
    {
        $name = $this->copiedByHand('one');
        $theirs = $this->deleteReview($name);
        $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->delete($theirs->token, 'grace-uuid'),
        );
        $copy = $this->services()->reviews()->duplicate($name, self::ADA, $this->free());
        $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->delete($copy->token, self::ADA),
        );
        self::assertSame('one', $this->homeOf($name));
        $second = $this->deleteReview($name);
        $this->services()->changes()->delete($theirs->token, self::ADA);
        $e = $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->delete($theirs->token, self::ADA),
        );
        self::assertStringContainsString('may be gone already', $e->getMessage());
        $e = $this->refusal(
            ThemeChangeRefused::TAKEN,
            fn () => $this->services()->changes()->delete($second->token, self::ADA),
        );
        self::assertStringContainsString('deleted already', $e->getMessage());
    }

    public function testAFolderThatComesBackIsAnOrdinaryTheme(): void
    {
        $name = $this->copiedByHand('one');
        $this->replaceWith($name, 'two');
        $this->edit($name, 'index.twig', 'edited');
        $kept = $this->outside();
        ThemeFiles::copy($this->themeDir($name), "{$kept}/theme");
        $this->delete($name);
        self::assertNull($this->now($name));

        ThemeFiles::copy("{$kept}/theme", $this->themeDir($name));
        self::assertTrue($this->isShown($name));
        self::assertSame('one', $this->homeOf($name));
        self::assertSame([], $this->services()->usage()->overrides($name));
        $this->nextOperation();
        $this->cleanUpLater();
        self::assertSame('one', $this->homeOf($name));
        $this->choose($name);
        self::assertSame($name, $this->services()->usage()->inEffect($name));
    }

    /** Without the lock nobody could be kept from choosing it. */
    public function testWithoutTheLockNothingIsDeleted(): void
    {
        $name = $this->copiedByHand('one');
        $review = $this->deleteReview($name);
        $none = $this->createStub(ThemeChangeLock::class);
        $none->method('exclusive')->willThrowException(new ThemeChangeLockUnavailable());
        try {
            $this->services()->changes(lock: $none)->delete($review->token, self::ADA);
            self::fail('it went on');
        } catch (ThemeChangeLockUnavailable) {
        }
        self::assertSame('one', $this->homeOf($name));
        self::assertNull($this->recordOf($name));
    }

    public function testALockLostBeforeTheMarkLeavesItWholeAndAfterItChangesNothing(): void
    {
        $name = $this->installNamed('one')->name;
        $lock = new HeldThemeLock();
        $review = $this->deleteReview($name);
        foreach (['checked', 'named'] as $step) {
            $lock->lostAfter = null;
            $changes = $this->services()->changes(
                static fn (string $at) => $at !== $step ?: $lock->lostAfter = 0,
                $lock,
            );
            try {
                $changes->delete($review->token, self::ADA);
                self::fail('it went on');
            } catch (ThemeChangeLockLost) {
            }
            self::assertSame('one', $this->homeOf($name));
        }

        $lock->lostAfter = null;
        $changes = $this->services()->changes(
            static fn (string $at) => $at !== 'recorded' ?: $lock->lostAfter = 0,
            $lock,
        );
        $changes->delete($review->token, self::ADA);
        $this->assertGoneForEverybody($name);
        self::assertCount(1, $this->versionsOnDisk($name), 'nothing is removed without the lock');
        $this->nextOperation();
        $this->assertNothingLeft($name);
    }

    /** It must not stand in the way of other themes, however long it lasts. */
    public function testEditsThatCannotBeSwitchedOffAreLeftForTheNextTime(): void
    {
        $name = $this->copiedByHand('one');
        $this->edit($name, 'index.twig', 'edited');
        $pdo = $this->connection()->getPDO();
        $pdo->exec("CREATE FUNCTION no_update() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RAISE ''no''; END'");
        $pdo->exec('CREATE TRIGGER no_update BEFORE UPDATE ON render_templates EXECUTE FUNCTION no_update()');
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = (string) $message;
            }
        };
        try {
            $review = $this->deleteReview($name);
            $this->services()->changes(logger: $logger)->delete($review->token, self::ADA);
            self::assertStringContainsString("The theme {$name} was deleted", $logger->lines[0]);
            $this->assertGoneForEverybody($name);
            self::assertSame(['index.twig' => true], $this->editsOf($name));
            self::assertTrue($this->recordOf($name)?->deleted, 'or a later theme would get the edits');
            self::assertSame('two', $this->homeOf($this->installNamed('two')->name));
        } finally {
            $pdo->exec('DROP TRIGGER no_update ON render_templates');
            $pdo->exec('DROP FUNCTION no_update()');
        }
        $this->nextOperation();
        $this->assertNothingLeft($name);
        self::assertSame(['index.twig' => false], $this->editsOf($name));
    }

    /** While a workspace is moved, say. Other themes are cleared away all the same. */
    public function testEditsThatMayNotBeWrittenNowKeepOnlyTheirOwnTheme(): void
    {
        $names = [$this->free(), $this->free()];
        sort($names);
        [$first, $second] = $names;
        $this->edit($first, 'index.twig', 'edited');
        foreach ($names as $name) {
            $this->record(ThemeRecord::installed($name, ThemeRecord::FOLDER)->markDeleted());
        }
        $barrier = $this->createStub(WriteBarrier::class);
        $barrier->method('runWritable')->willThrowException(new \Exception('not now'));
        $overrides = new OverrideSwitch($this->connection(), $this->services()->usage(), null, $barrier);
        $incoming = $this->container()->get(ThemeIncoming::class);
        $lock = new HeldThemeLock();
        (new ThemeCleanup($this->themesDir(), '', $incoming, $lock, null, $overrides))->run();
        self::assertSame(['index.twig' => true], $this->editsOf($first));
        self::assertTrue($this->recordOf($first)?->deleted);
        self::assertNull($this->recordOf($second));
        $this->nextOperation();
        self::assertSame(['index.twig' => false], $this->editsOf($first));
        self::assertNull($this->recordOf($first));
    }

    /** As the container makes it, edits and all. */
    public function testTheSitesOwnServicesDeleteATheme(): void
    {
        $name = $this->copiedByHand('one');
        $this->edit($name, 'index.twig', 'edited');
        $review = $this->container()->get(ThemeReviews::class)->delete($name, self::ADA);
        $this->container()->get(ThemeChanges::class)->delete($review->token, self::ADA);
        $this->assertNothingLeft($name);
        self::assertSame(['index.twig' => false], $this->editsOf($name));
    }

    private function notReviewed(string $name): string
    {
        try {
            $this->services()->reviews()->delete($name, self::ADA);
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }
        self::fail("{$name} was reviewed");
    }

    private function link(string $name): string
    {
        $link = $this->free();
        symlink($name, $this->themeDir($link));
        return $link;
    }

    /** @param array<string,string> $files */
    private function outside(array $files = []): string
    {
        $dir = (string) realpath(sys_get_temp_dir()) . '/thallo-outside-' . bin2hex(random_bytes(4));
        $this->outside[] = $dir;
        ThemeFixture::write($dir, 'outside');
        foreach ($files as $path => $contents) {
            @mkdir(dirname("{$dir}/{$path}"), 0755, true);
            file_put_contents("{$dir}/{$path}", $contents);
        }
        return $dir;
    }
}
