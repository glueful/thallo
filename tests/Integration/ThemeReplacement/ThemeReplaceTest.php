<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeReplacement;

use Glueful\Application;
use Glueful\Cache\CacheStore;
use Glueful\Events\EventService;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Thallo\Contracts\Settings\ThemeChanged;
use Thallo\Contracts\Themes\ThemeChangeBusy;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Contracts\Themes\ThemeFilesChanged;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcess;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Core\Tests\Support\HeldThemeLock;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeConfirmations;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUploads;

/** A theme gets a newer version, and the one before it can always be had back. */
final class ThemeReplaceTest extends AppTestCase
{
    use ChildProcesses;
    use ReplacedThemes;

    private const NEEDS_CARD = "{% include 'partials/card.twig' %}";

    /** @var list<ChildProcess> */
    private array $children = [];

    protected function tearDown(): void
    {
        foreach ($this->children as $child) {
            $child->kill();
        }
        $this->removeReviewedThemes();
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        parent::tearDown();
    }

    public function testReplaceKeepsThePreviousAndRetiresTheOneBefore(): void
    {
        $one = $this->installNamed('one');
        $name = $one->name;
        $two = $this->replaceWith($name, 'two', live: false);

        self::assertSame([$name, 'installed'], [$two->name, $two->source]);
        self::assertEquals($two, $this->now($name));
        self::assertSame('two', $this->homeOf($name));
        $record = $this->recordOf($name);
        self::assertSame([$two->version, $one->version], [$record?->current, $record?->previous]);
        self::assertSame([], $record->retired);
        self::assertNotSame($one->revision, $two->revision);
        self::assertSame([], $this->copies());
        self::assertSame('0755', sprintf('%04o', (int) fileperms($two->dir) & 07777));

        $three = $this->replaceWith($name, 'three', live: false);
        $record = $this->recordOf($name);
        self::assertSame([$three->version, $two->version], [$record?->current, $record?->previous]);
        self::assertSame([$one->version], array_keys($record->retired ?? []));
        self::assertCount(3, $this->versionsOnDisk($name), 'the one before stays for an hour');

        $this->cleanUpLater();
        self::assertEqualsCanonicalizing([$two->version, $three->version], $this->versionsOnDisk($name));
        self::assertSame('three', $this->homeOf($name));
        $this->putBack($name, false);
        self::assertSame('two', $this->homeOf($name));
    }

    public function testRestoreSwapsAndCanBeUndone(): void
    {
        $one = $this->installNamed('one');
        $two = $this->replaceWith($one->name, 'two');
        $revisions = [$one->revision, $two->revision];
        foreach ([[$one, 'one'], [$two, 'two'], [$one, 'one']] as [$version, $says]) {
            $restored = $this->putBack($one->name);
            self::assertEquals($restored, $this->now($one->name));
            self::assertSame([$version->dir, $version->version], [$restored->dir, $restored->version]);
            self::assertSame($says, $this->homeOf($one->name));
            $revisions[] = $restored->revision;
        }
        self::assertSame($revisions, array_unique($revisions), 'each has a revision of its own');
    }

    /** Its name may have capitals, as the choices and edits saved for it do. */
    #[DataProvider('spellings')]
    public function testAHandCopiedFolderIsHiddenAndComesBackEditable(bool $inCapitals): void
    {
        $name = $this->copiedByHand('by hand');
        if ($inCapitals) {
            $capital = ucfirst($name);
            rename($this->themeDir($name), $this->themeDir("{$name}-"));
            rename($this->themeDir("{$name}-"), $this->themeDir($capital));
            $this->themeDirs[] = $this->themeDir($capital);
            $this->choose($capital);
            $this->edit($capital, 'entry/page.twig', 'edited');
        }
        $folder = $this->themeDir($inCapitals ? ucfirst($name) : $name);
        $files = ThemeFiles::fingerprint($folder);
        $two = $this->replaceWith(basename($folder), 'two');

        self::assertSame([$name, 'installed'], [$two->name, $two->source]);
        self::assertSame('two', $this->homeOf(basename($folder)));
        self::assertSame(ThemeRecord::FOLDER, $this->recordOf($name)?->previous);
        self::assertSame($files, ThemeFiles::fingerprint($folder), 'it is as it was');
        self::assertContains(basename($folder), $this->container()->get(ThemeResolver::class)->names());
        file_put_contents("{$folder}/templates/index.twig", 'edited while it was hidden');
        self::assertSame('two', $this->homeOf($name));

        $back = $this->putBack(basename($folder));
        self::assertSame([$folder, 'folder', null], [$back->dir, $back->source, $back->version]);
        self::assertSame('edited while it was hidden', $this->homeOf($name));
        file_put_contents("{$folder}/templates/index.twig", 'edited in its place');
        self::assertSame('edited in its place', $this->homeOf($name));
        if ($inCapitals) {
            self::assertSame(ucfirst($name), $this->services()->usage()->inEffect(ucfirst($name)));
            self::assertCount(1, $this->services()->usage()->overrides($name)['']);
        }
        $this->putBack($name);
        self::assertSame('two', $this->homeOf($name));
    }

    /** @return array<string, array{bool}> */
    public static function spellings(): array
    {
        return ['as a record has it' => [false], 'in capitals' => [true]];
    }

    public function testTwoReplacementsAndAnHourLeaveTheFolderOnDisk(): void
    {
        $name = $this->copiedByHand('by hand');
        $files = ThemeFiles::fingerprint($this->themeDir($name));
        $this->replaceWith($name, 'two');
        $this->replaceWith($name, 'three');
        $this->replaceWith($name, 'four');
        $this->cleanUpLater();

        self::assertSame($files, ThemeFiles::fingerprint($this->themeDir($name)));
        self::assertSame('four', $this->homeOf($name));
        self::assertCount(2, $this->versionsOnDisk($name));
    }

    public function testRepeatedRestoresThenCleanupLeaveBothVersions(): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        for ($i = 0; $i < 5; $i++) {
            $this->putBack($name);
        }
        $this->cleanUpLater();
        self::assertSame('one', $this->homeOf($name));
        $this->putBack($name);
        self::assertSame('two', $this->homeOf($name));
        self::assertCount(2, $this->versionsOnDisk($name));
    }

    public function testOverridesSurviveBoth(): void
    {
        $name = $this->copiedByHand('one');
        $this->choose($name);
        $this->edit($name, 'index.twig', 'edited');
        $edits = $this->services()->usage()->overrides($name);
        $review = $this->replaceReview($name, 'two');
        self::assertSame(['index.twig'], $review->toArray()['overridden'][0]['files']);
        $this->services()->changes()->replace($review->token, self::ADA, true);

        self::assertSame($edits, $this->services()->usage()->overrides($name));
        self::assertStringContainsString('edited', $this->page());
        $this->putBack($name);
        self::assertSame($edits, $this->services()->usage()->overrides($name));
        self::assertStringContainsString('edited', $this->page());
    }

    public function testDroppingAPartialALiveOverrideNeedsIsRefusedAndNamed(): void
    {
        $name = $this->installNamed('one', ['templates/partials/card.twig' => 'card'])->name;
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', self::NEEDS_CARD);
        $review = $this->replaceReview($name, 'two');
        self::assertFalse($review->installable());
        $e = $this->refusal(
            ThemeChangeRefused::CONFLICT,
            fn () => $this->services()->changes()->replace($review->token, self::ADA, true),
        );
        self::assertStringContainsString('entry/page.twig, line 1: ', $e->list[0]);
        self::assertStringContainsString('partials/card.twig', $e->list[0]);
        self::assertStringContainsString('(in this site)', $e->list[0]);
        self::assertSame('one', $this->homeOf($name));
        self::assertCount(1, $this->versionsOnDisk($name));

        $this->replaceWith($name, 'two', ['templates/partials/card.twig' => 'new card']);
        self::assertSame('two', $this->homeOf($name));
    }

    /** The same the other way: what the older version does not have. */
    public function testRestoringAVersionWithoutWhatALiveOverrideNeedsIsRefusedAndNamed(): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two', ['templates/partials/card.twig' => 'card']);
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', self::NEEDS_CARD);
        $e = $this->refusal(ThemeChangeRefused::CONFLICT, fn () => $this->putBack($name));
        self::assertStringContainsString('partials/card.twig', $e->list[0]);
        self::assertSame('two', $this->homeOf($name));

        (new TemplateRepository($this->connection()))->deactivate($name, 'entry/page.twig');
        $this->putBack($name);
        self::assertSame('one', $this->homeOf($name));
    }

    /** The site draws the theme's own file in place of it, so it needs nothing. */
    public function testAnEditThatTheTemplateRulesRefuseDoesNotStandInTheWay(): void
    {
        $name = $this->installNamed('one', ['templates/partials/card.twig' => 'card'])->name;
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', "{{ ['b']|sort('strcmp')|join }}" . self::NEEDS_CARD);
        $review = $this->replaceReview($name, 'two');
        self::assertSame([], $review->toArray()['conflicts']);
        $this->services()->changes()->replace($review->token, self::ADA, true);
        self::assertSame('two', $this->homeOf($name));
    }

    public function testElsewhereItWarnsAndReplaces(): void
    {
        $name = $this->installNamed('one', ['templates/partials/card.twig' => 'card'])->name;
        $this->edit($name, 'entry/page.twig', self::NEEDS_CARD);
        $review = $this->replaceReview($name, 'two');
        self::assertFalse($review->toArray()['conflicts'][0]['refuses']);
        self::assertTrue($review->installable());
        $this->services()->changes()->replace($review->token, self::ADA, false);
        self::assertSame('two', $this->homeOf($name));
    }

    #[DataProvider('actions')]
    public function testALiveThemeNeedsToBeConfirmedAsLive(string $action): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        $this->choose($name);
        $changed = $told = [];
        $events = $this->container()->get(EventService::class);
        $events->addListener(ThemeChanged::class, static function (ThemeChanged $e) use (&$changed): void {
            $changed[] = $e->theme;
        });
        $events->addListener(ThemeFilesChanged::class, static function (ThemeFilesChanged $e) use (&$told): void {
            $told[] = [$e->action, $e->theme, $e->userUuid, $e->source, $e->liveOn];
        });
        $review = $action === 'replace'
            ? $this->replaceReview($name, 'one')
            : $this->services()->reviews()->restore($name, self::ADA);
        self::assertSame([$name, $name], [
            $review->toArray()['goes_live_on'][0]['before'], $review->toArray()['goes_live_on'][0]['after'],
        ]);
        $changes = $this->services()->changes();
        $e = $this->refusal(ThemeChangeRefused::LIVE, fn () => $changes->$action($review->token, self::ADA, false));
        self::assertSame(['this site'], $e->list);
        self::assertStringContainsString('this site', $e->getMessage());
        self::assertSame('two', $this->homeOf($name));
        self::assertSame([], $told);

        $changes->$action($review->token, self::ADA, true);
        self::assertSame('one', $this->homeOf($name));
        self::assertSame([$name], $changed);
        self::assertSame([["{$action}d", $name, self::ADA, null, ['']]], $told);
    }

    /** @return array<string, array{string}> */
    public static function actions(): array
    {
        return ['replace' => ['replace'], 'restore' => ['restore']];
    }

    /** RENDER_THEME says so on the server: whoever has no choice of their own gets it. */
    public function testAThemeThatRenderThemeNamesIsLiveToo(): void
    {
        $name = $this->installNamed('one')->name;
        $services = $this->services($name);
        $review = $services->reviews()->replace($this->upload(), self::ADA, $name);
        $this->refusal(
            ThemeChangeRefused::LIVE,
            fn () => $services->changes()->replace($review->token, self::ADA, false),
        );
        $services->changes()->replace($review->token, self::ADA, true);
        self::assertSame('', $this->homeOf($name));
    }

    /** Whoever chose it fell back to another theme, and gets it again the moment it works. */
    public function testRepairingABrokenChosenThemeNeedsTheLiveConfirmationAndChecksOverrides(): void
    {
        $name = $this->copiedByHand('one');
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', self::NEEDS_CARD);
        file_put_contents($this->themeDir($name) . '/theme.json', '{');
        $this->nextRequest();
        self::assertSame('default', $this->services()->usage()->inEffect($name));

        $review = $this->replaceReview($name, 'two');
        self::assertSame(['default', $name], [$review->goesLiveOn[0]->before, $review->goesLiveOn[0]->after]);
        $changes = $this->services()->changes();
        $this->refusal(ThemeChangeRefused::CONFLICT, fn () => $changes->replace($review->token, self::ADA, true));
        $review = $this->replaceReview($name, 'two', ['templates/partials/card.twig' => 'card']);
        $this->refusal(ThemeChangeRefused::LIVE, fn () => $changes->replace($review->token, self::ADA, false));
        self::assertNull($this->recordOf($name));
        $changes->replace($review->token, self::ADA, true);
        $this->nextRequest();
        self::assertSame($name, $this->services()->usage()->inEffect($name));
    }

    public function testRestoringAWorkingVersionOverABrokenOneDoesToo(): void
    {
        $one = $this->installNamed('one');
        $name = $one->name;
        $two = $this->replaceWith($name, 'two', ['templates/partials/card.twig' => 'card']);
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', self::NEEDS_CARD);
        unlink($two->dir . '/theme.json');
        $this->nextRequest();
        self::assertSame('default', $this->services()->usage()->inEffect($name));

        $this->refusal(ThemeChangeRefused::CONFLICT, fn () => $this->putBack($name));
        (new TemplateRepository($this->connection()))->deactivate($name, 'entry/page.twig');
        $this->refusal(ThemeChangeRefused::LIVE, fn () => $this->putBack($name, false));
        $this->putBack($name);
        $this->nextRequest();
        self::assertSame($name, $this->services()->usage()->inEffect($name));
        self::assertSame('one', $this->homeOf($name));
    }

    /** Somebody removed its folder on the server. Nobody can go back to it, so what could be had back stays. */
    public function testReplacingAVersionThatIsGoneKeepsThePreviousOneAndSaysSo(): void
    {
        $one = $this->installNamed('one');
        $name = $one->name;
        $two = $this->replaceWith($name, 'two');
        self::assertSame([], $this->replaceReview($name, 'three')->toArray()['notices']);
        exec('rm -rf ' . escapeshellarg($two->dir));
        $this->nextRequest();
        $review = $this->replaceReview($name, 'three');
        self::assertCount(1, $review->toArray()['notices']);
        self::assertStringContainsString('no longer on the server', $review->toArray()['notices'][0]);
        self::assertStringContainsString('version 1.0.0', $review->toArray()['notices'][0]);
        $this->services()->changes()->replace($review->token, self::ADA, true);
        self::assertSame('three', $this->homeOf($name));
        self::assertSame($one->version, $this->recordOf($name)?->previous);
        $this->cleanUpLater();
        $this->putBack($name);
        self::assertSame('one', $this->homeOf($name));
    }

    /** What the admin says about going back goes by this, and the notice says why where it is false. */
    public function testAReviewSaysWhetherTheVersionOfNowIsKept(): void
    {
        $reviews = $this->services()->reviews();
        $says = function (ThemeReview $review, ?bool $keeps, ?string $notice = null): void {
            // As the confirmation reads it again, too.
            foreach ([$review, $this->services()->reviews()->find($review->token, self::ADA)] as $one) {
                $shown = $one?->toArray() ?? [];
                self::assertSame($keeps, $shown['keeps_current']);
                self::assertCount($notice === null ? 0 : 1, $shown['notices']);
                $notice === null ?: self::assertStringContainsString($notice, $shown['notices'][0]);
            }
        };
        $says($reviews->install($this->upload(), self::ADA, $this->free()), null);
        $says($reviews->duplicate($this->theme(), self::ADA, $this->free()), null);

        $name = $this->copiedByHand('one');
        $says($this->replaceReview($name, 'two'), true);
        $two = $this->replaceWith($name, 'two');
        $says($this->replaceReview($name, 'three'), true);
        $says($this->services()->reviews()->restore($name, self::ADA), true);
        self::assertNull($this->services()->reviews()->delete($name, self::ADA)->toArray()['keeps_current']);

        // Somebody removes the version of now from the server while a restore waits for its confirmation.
        $waiting = $this->services()->reviews()->restore($name, self::ADA);
        exec('rm -rf ' . escapeshellarg($two->dir));
        $this->nextRequest();
        $says($this->replaceReview($name, 'three'), false, 'goes back to the one before it');
        $says($this->services()->reviews()->restore($name, self::ADA), false, 'this cannot be undone');
        $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->restore($waiting->token, self::ADA, true),
        );
    }

    /** It is the only one there was. */
    public function testReplacingTheOnlyVersionOnceItIsGoneKeepsNothing(): void
    {
        $one = $this->installNamed('one');
        exec('rm -rf ' . escapeshellarg($one->dir));
        $this->nextRequest();
        $review = $this->replaceReview($one->name, 'two');
        self::assertFalse($review->toArray()['keeps_current']);
        self::assertStringContainsString('there is no version to go back to', $review->toArray()['notices'][0]);
        $this->services()->changes()->replace($review->token, self::ADA, true);
        self::assertSame('two', $this->homeOf($one->name));
        $this->expectException(\InvalidArgumentException::class);
        $this->services()->reviews()->restore($one->name, self::ADA);
    }

    /** Wrong rights after a deploy, say. It is the owner's version, and is whole again once they are mended. */
    #[DataProvider('unusable')]
    public function testAVersionThatCannotBeUsedNowIsStillThePreviousOne(string $at, \Closure $spoil): void
    {
        $name = $this->installNamed('one')->name;
        $two = $this->replaceWith($name, 'two');
        if ($at === '') {
            $this->choose($name);
            $spoil($two->dir);
        } // else a live site falls back at that moment, which is refused as a change
        $this->nextRequest();
        $review = $this->replaceReview($name, 'three');
        self::assertSame([[], true], [$review->toArray()['notices'], $review->toArray()['keeps_current']]);
        $this->services()->changes(static function (string $step) use ($at, $spoil, $two): void {
            if ($step === $at) {
                $spoil($two->dir);
            }
        })->replace($review->token, self::ADA, true);
        chmod($two->dir, 0755);
        chmod($two->dir . '/theme.json', 0644);

        self::assertSame('three', $this->homeOf($name));
        $record = $this->recordOf($name);
        self::assertSame($two->version, $record?->previous);
        self::assertNotContains($two->version, array_keys($record->retired));
        $this->cleanUpLater();
        self::assertStringEqualsFile($two->dir . '/templates/index.twig', 'two');
        if ((string) file_get_contents($two->dir . '/theme.json') !== '{') {
            $this->putBack($name);
            self::assertSame('two', $this->homeOf($name));
        }
    }

    /** @return iterable<string, array{string, \Closure(string): mixed}> the first: at which step; '' = before */
    public static function unusable(): iterable
    {
        $json = static fn (string $dir): bool => chmod("{$dir}/theme.json", 0);
        $folder = static fn (string $dir): bool => chmod($dir, 0);
        yield 'its theme.json cannot be read' => ['', $json];
        yield 'its folder cannot be read' => ['', $folder];
        yield 'its theme.json for a moment only' => ['placed', $json];
        yield 'its folder for a moment only' => ['placed', $folder];
        yield 'its theme.json is broken' => ['', static fn (string $dir): mixed
            => file_put_contents("{$dir}/theme.json", '{')];
    }

    /** Where the disk takes a name in any case, a folder that somebody renamed is the same one. */
    public function testAFolderOfVersionsRenamedInCapitalsHasNotGone(): void
    {
        $name = $this->copiedByHand('one');
        $two = $this->replaceWith($name, 'two');
        $versions = "{$this->themesDir()}/.installed/{$name}";
        $capital = dirname($versions) . '/' . ucfirst($name);
        rename($versions, "{$versions}-");
        rename("{$versions}-", $capital);
        if (!is_dir($versions)) {
            rename($capital, $versions);
            self::markTestSkipped('This disk tells capitals apart.');
        }
        $review = $this->replaceReview($name, 'three');
        self::assertSame([], $review->toArray()['notices']);
        $this->services()->changes()->replace($review->token, self::ADA, true);
        self::assertSame($two->version, $this->recordOf($name)?->previous);
        $this->putBack($name);
        self::assertSame('two', $this->homeOf($name));
    }

    /** There is nothing to be gained by naming the older one. */
    public function testWhereBothAreGoneTheLastOneIsThePrevious(): void
    {
        $one = $this->installNamed('one');
        $name = $one->name;
        $two = $this->replaceWith($name, 'two');
        exec('rm -rf ' . escapeshellarg($one->dir) . ' ' . escapeshellarg($two->dir));
        $this->nextRequest();
        $review = $this->replaceReview($name, 'three');
        self::assertFalse($review->toArray()['keeps_current']);
        self::assertStringEndsWith('there is no version to go back to.', $review->toArray()['notices'][0]);
        $this->services()->changes()->replace($review->token, self::ADA, true);
        self::assertSame($two->version, $this->recordOf($name)?->previous);
        self::assertSame('three', $this->homeOf($name));
    }

    /** Somebody removed the folder of all its versions, and the record stayed. The change makes it again. */
    public function testAThemeWhoseVersionsWereAllRemovedIsRepaired(): void
    {
        $name = $this->copiedByHand('by hand');
        $this->replaceWith($name, 'two');
        $this->choose($name);
        exec('rm -rf ' . escapeshellarg("{$this->themesDir()}/.installed/{$name}"));
        $this->nextRequest();
        $review = $this->replaceReview($name, 'three');
        self::assertCount(1, $review->toArray()['notices']);
        $this->services()->changes()->replace($review->token, self::ADA, true);
        self::assertSame('three', $this->homeOf($name));
        self::assertSame(ThemeRecord::FOLDER, $this->recordOf($name)?->previous);
        $this->putBack($name);
        self::assertSame('by hand', $this->homeOf($name));
        $this->putBack($name);
        self::assertSame('three', $this->homeOf($name));
    }

    /** The same of one that was installed: both its versions are gone. */
    public function testAnInstalledThemeWhoseVersionsWereAllRemovedIsRepaired(): void
    {
        $name = $this->installNamed('one')->name;
        $two = $this->replaceWith($name, 'two');
        exec('rm -rf ' . escapeshellarg("{$this->themesDir()}/.installed/{$name}"));
        $this->nextRequest();
        $this->replaceWith($name, 'three');
        self::assertSame('three', $this->homeOf($name));
        self::assertSame($two->version, $this->recordOf($name)?->previous);
    }

    /** Nobody can tell what is in it, so nothing in it counts as gone. */
    public function testAClosedFolderOfVersionsSaysNothingOfThem(): void
    {
        $name = $this->copiedByHand('by hand');
        $two = $this->replaceWith($name, 'two');
        $versions = dirname($two->dir);
        chmod($versions, 0300);
        if (is_readable($versions)) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        try {
            $this->nextRequest();
            $review = $this->replaceReview($name, 'three');
            self::assertSame([], $review->toArray()['notices']);
            $this->services()->changes()->replace($review->token, self::ADA, true);
        } finally {
            chmod($versions, 0755);
        }
        self::assertSame($two->version, $this->recordOf($name)?->previous);
        $this->cleanUpLater();
        $this->putBack($name);
        self::assertSame('two', $this->homeOf($name));
    }

    /** Where nobody could say what can be gone back to, nothing is taken to be gone. */
    public function testARecordThatCouldNotBeReadForAMomentRefusesTheChange(): void
    {
        $name = $this->installNamed('one')->name;
        $two = $this->replaceWith($name, 'two');
        $review = $this->replaceReview($name, 'three');
        $stored = json_decode((string) file_get_contents($this->fileOf($review)), true);
        $stored['binding']['previous'] = $stored['binding']['keeps_current'] = null; // as at such a moment
        file_put_contents($this->fileOf($review), json_encode($stored));
        $said = $this->child(
            'theme_change_child.php',
            'replace',
            $review->token,
            self::ADA,
            '1',
            $this->smallDefault(),
            '',
            '',
            'blinks',
        )->finish();
        self::assertStringContainsString("\nchecked\n", $said);
        self::assertStringContainsString("\nchanged: ", $said);
        self::assertSame($two->version, $this->recordOf($name)?->current);
    }

    /** The first version of all has none before it. */
    public function testAGoneFirstVersionCanBeReplaced(): void
    {
        $one = $this->installNamed('one');
        exec('rm -rf ' . escapeshellarg($one->dir));
        $this->nextRequest();
        $this->replaceWith($one->name, 'two');
        self::assertSame('two', $this->homeOf($one->name));
        self::assertSame($one->version, $this->recordOf($one->name)?->previous);
    }

    /** Which one can be had back is part of what was confirmed. */
    public function testAVersionThatGoesAfterTheReviewAsksAgain(): void
    {
        $name = $this->installNamed('one')->name;
        $two = $this->replaceWith($name, 'two');
        $review = $this->replaceReview($name, 'three');
        $changes = $this->services()->changes(static function (string $step) use ($two): void {
            $step !== 'checked' ?: exec('rm -rf ' . escapeshellarg($two->dir));
        });
        $e = $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $changes->replace($review->token, self::ADA, true),
        );
        self::assertStringContainsString('go back to', $e->getMessage());
        self::assertSame($two->version, $this->recordOf($name)?->current);
    }

    /** It was put back, and then removed by hand: the version that it had replaced is what there is. */
    public function testAHandCopiedFolderThatIsGoneIsNotThePreviousOne(): void
    {
        $name = $this->copiedByHand('by hand');
        $two = $this->replaceWith($name, 'two');
        $this->putBack($name);
        exec('rm -rf ' . escapeshellarg($this->themeDir($name)));
        $this->nextRequest();
        $this->replaceWith($name, 'three');
        self::assertSame($two->version, $this->recordOf($name)?->previous);
    }

    /** Somebody removed the folder that had been put back. The other version is what there is. */
    public function testAThemeWhoseFolderWasRemovedByHandCanBePutBackAndReplaced(): void
    {
        $name = $this->copiedByHand('by hand');
        $this->replaceWith($name, 'two');
        $this->putBack($name);
        exec('rm -rf ' . escapeshellarg($this->themeDir($name)));
        self::assertNull($this->now($name));
        $this->putBack($name);
        self::assertSame('two', $this->homeOf($name));
        $e = $this->notReviewed(fn () => $this->services()->reviews()->restore($name, self::ADA));
        self::assertStringContainsString('is not on the server any more', $e);
        $this->replaceWith($name, 'three');
        self::assertSame('three', $this->homeOf($name));
    }

    /** As Duplicate does: what the site uses already is not held to the rules for what comes from outside. */
    public function testAHandCopiedFolderComesBackHoweverItIsWritten(): void
    {
        $name = $this->copiedByHand('by hand', [
            'templates/odd.twig' => "{{ source('index.twig') }}{% include 'gone.twig' %}",
        ]);
        $this->choose($name);
        $this->replaceWith($name, 'two');
        $review = $this->services()->reviews()->restore($name, self::ADA);
        self::assertTrue($review->installable());
        self::assertNotSame([], $review->toArray()['check']['problems']);
        $this->services()->changes()->restore($review->token, self::ADA, true);
        self::assertSame('by hand', $this->homeOf($name));
    }

    /** One that the site cannot load is no way back. */
    public function testAFolderThatWasBrokenMeanwhileIsNotPutBack(): void
    {
        $name = $this->copiedByHand('by hand');
        $this->replaceWith($name, 'two');
        file_put_contents($this->themeDir($name) . '/theme.json', '{');
        $review = $this->services()->reviews()->restore($name, self::ADA);
        self::assertFalse($review->installable());
        $this->refusal(
            ThemeChangeRefused::PROBLEMS,
            fn () => $this->services()->changes()->restore($review->token, self::ADA, true),
        );
        self::assertSame('two', $this->homeOf($name));
    }

    public function testAThemeWithProblemsReplacesNothing(): void
    {
        $name = $this->installNamed('one')->name;
        $e = $this->refusal(
            ThemeChangeRefused::PROBLEMS,
            fn () => $this->replaceWith($name, "{% include 'gone.twig' %}"),
        );
        self::assertStringContainsString('templates/index.twig, line 1: ', $e->list[0]);
        self::assertSame('one', $this->homeOf($name));
        self::assertCount(1, $this->versionsOnDisk($name));
    }

    /** Git keeps no empty folder, so after a deploy its record is all that makes it load. */
    public function testAThemeOfOnlyStylesReplacesAndComesBack(): void
    {
        $name = $this->installNamed('one')->name;
        $this->choose($name);
        $upload = $this->upload(templates: false);
        $review = $this->services()->reviews()->replace($upload, self::ADA, $name);
        $styles = $this->services()->changes()->replace($review->token, self::ADA, true);
        rmdir($styles->dir . '/templates');
        foreach (['', 'one', ''] as $i => $says) {
            $i === 0 ?: $this->putBack($name);
            self::assertSame($says, $this->homeOf($name));
            self::assertSame($name, $this->services()->usage()->inEffect($name));
        }
    }

    /** Whoever is first: the choice waits, or the theme is not changed before it is asked about again. */
    #[DataProvider('actions')]
    public function testAChoiceOfTheThemeWaitsForItsChange(string $action): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        $review = $action === 'replace'
            ? $this->replaceReview($name, 'one')
            : $this->services()->reviews()->restore($name, self::ADA);
        $child = $this->child(
            'theme_change_child.php',
            $action,
            $review->token,
            self::ADA,
            '0',
            $this->smallDefault(),
            'checked',
        );
        $child->waitFor('checked');
        $choice = $this->child('theme_change_child.php', 'ask', $name);
        $choice->waitFor('ready');
        $choice->signal('go');
        $choice->waitFor('asking');
        usleep(300_000); // it could only be too short to see a mistake
        self::assertFalse($choice->isFinished(), 'it did not wait');
        $child->signal('go');
        $child->waitFor('done');
        $choice->waitFor('200');
        self::assertSame('one', $this->homeOf($name));

        $review = $this->services()->reviews()->restore($name, self::ADA);
        $choice = $this->child('theme_change_child.php', 'choose', 'default');
        $choice->waitFor('held');
        $child = $this->child(
            'theme_change_child.php',
            'restore',
            $review->token,
            self::ADA,
            '1',
            $this->smallDefault(),
            '',
        );
        $child->waitFor('found');
        $choice->signal('go');
        self::assertStringContainsString('changed: ', $child->finish());
        self::assertSame('one', $this->homeOf($name));
    }

    /** Nobody can say that it works, and visitors would get it at once. */
    #[DataProvider('actions')]
    public function testWithNoTimeToCheckItNothingIsChanged(string $action): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', 'works');
        $review = $action === 'replace'
            ? $this->replaceReview($name, 'three')
            : $this->services()->reviews()->restore($name, self::ADA);
        $late = $this->services(seconds: 0.0)->changes();
        $this->refusal(ThemeChangeRefused::PROBLEMS, fn () => $late->$action($review->token, self::ADA, true));
        self::assertSame('two', $this->homeOf($name));

        $folder = $this->copiedByHand('by hand');
        $this->edit($folder, 'entry/page.twig', 'works');
        $this->replaceWith($folder, 'two');
        $this->choose($folder);
        $review = $this->services()->reviews()->restore($folder, self::ADA);
        $e = $this->refusal(ThemeChangeRefused::CONFLICT, fn () => $late->restore($review->token, self::ADA, true));
        self::assertStringContainsString('could not be checked', $e->getMessage());
    }

    public function testAnOverrideRemovedDuringTheCheckWaits(): void
    {
        $name = $this->installNamed('one')->name;
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', 'edited');
        $review = $this->replaceReview($name, 'two');
        $child = $this->child('theme_edit_child.php', 'delete', $name, 'entry/page.twig');
        $child->waitFor('ready');
        $waited = false;
        $changes = $this->services()->changes(
            function (string $step) use ($child, $name, &$waited): void {
                if ($step === 'recorded') {
                    $waited = !$child->isFinished() && $this->services()->usage()->overrides($name) !== [];
                }
            },
            during: static function () use ($child): void {
                $child->signal('go');
                $child->waitFor('asking');
                usleep(300_000); // it could only be too short to see a mistake
            },
        );
        $changes->replace($review->token, self::ADA, true);
        self::assertTrue($waited);
        $child->waitFor('200');
        self::assertSame([], $this->services()->usage()->overrides($name));
        self::assertSame('two', $this->homeOf($name));
    }

    /** The other way round: the edit that was to be checked is gone by then, so it asks again. */
    public function testAReplacementWaitsForAnOverrideThatIsBeingRemoved(): void
    {
        $name = $this->installNamed('one')->name;
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', 'edited');
        $review = $this->replaceReview($name, 'two');
        $child = $this->child('theme_edit_child.php', 'removing', $name, 'entry/page.twig', '400');
        $child->waitFor('held');
        $e = $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->replace($review->token, self::ADA, true),
        );
        self::assertStringContainsString('Theme editor\'s changes', $e->getMessage());
        self::assertSame([], $this->services()->usage()->overrides($name));
        self::assertSame('one', $this->homeOf($name));
    }

    /** A job may take longer than an hour, and its theme stays until it ends. */
    public function testARunningJobKeepsTheVersionItStartedWith(): void
    {
        $one = $this->installNamed('one');
        $job = $this->child('theme_store_child.php', 'hold', $one->dir);
        $job->waitFor('held');
        $here = new ThemeResolver($this->themesDir(), dirname($this->smallDefault()));
        $its = $here->resolve($one->name);
        $this->replaceWith($one->name, 'two');
        $this->replaceWith($one->name, 'three');
        $this->cleanUpLater();

        self::assertEquals($one, $its);
        self::assertEquals($its, $here->resolve($one->name));
        self::assertStringEqualsFile($one->dir . '/templates/index.twig', 'one');
        $here->forget();
        $after = $here->resolve($one->name)?->dir;
        self::assertSame('three', file_get_contents($after . '/templates/index.twig'));
        $this->cleanUpLater();
        self::assertDirectoryExists($one->dir, 'the other process reads it');
        $job->signal('go');
        $job->finish();
        $this->cleanUpLater();
        self::assertDirectoryDoesNotExist($one->dir);
    }

    public function testDefaultCannotBeReplaced(): void
    {
        $upload = $this->upload();
        $reviews = $this->services()->reviews();
        foreach (['default', 'Default'] as $name) {
            foreach (
                [$this->notReviewed(fn () => $reviews->replace($upload, self::ADA, $name)),
                $this->notReviewed(fn () => $reviews->restore($name, self::ADA))] as $said
            ) {
                self::assertStringContainsString('Thallo\'s own theme', $said);
            }
        }
    }

    public function testOnlyAThemeThatIsThereCanBeReplacedOrPutBack(): void
    {
        $reviews = $this->services()->reviews();
        $upload = $this->upload();
        $free = $this->free();
        $one = $this->installNamed('one')->name;
        $copied = $this->copiedByHand('by hand');
        $gone = $this->installNamed('gone')->name;
        $this->record(($this->recordOf($gone) ?? self::fail())->markDeleted());
        $half = $this->copiedByHand('its folder is still being removed');
        $this->record(ThemeRecord::installed($half, ThemeRecord::FOLDER)->markDeleted());
        foreach ([$free, $gone, $half, '../x', 'a/b', ''] as $name) {
            $this->notReviewed(fn () => $reviews->replace($upload, self::ADA, $name));
            $this->notReviewed(fn () => $reviews->restore($name, self::ADA));
        }
        foreach ([$one, $copied] as $name) {
            $said = $this->notReviewed(fn () => $reviews->restore($name, self::ADA));
            self::assertStringContainsString('no previous version', $said);
        }
        $said = $this->notReviewed(fn () => $reviews->replace(str_repeat('0', 32), self::ADA, $one));
        self::assertStringContainsString('Upload the theme again', $said);
        self::assertNotNull($this->container()->get(ThemeUploads::class)->dir($upload, self::ADA));
    }

    /** Which versions it has, nobody can say. */
    public function testAThemeWhoseRecordCannotBeReadIsLeftAlone(): void
    {
        $name = $this->installNamed('one')->name;
        $replace = $this->replaceReview($name, 'two');
        $file = "{$this->themesDir()}/.installed/{$name}.json";
        $was = (string) file_get_contents($file);
        file_put_contents($file, '{');
        foreach (
            [$this->notReviewed(fn () => $this->replaceReview($name, 'two')),
            $this->notReviewed(fn () => $this->services()->reviews()->restore($name, self::ADA))] as $said
        ) {
            self::assertStringContainsString("themes/.installed/{$name}.json", $said);
            self::assertStringNotContainsString($this->themesDir(), $said);
        }
        $e = $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->replace($replace->token, self::ADA, true),
        );
        self::assertStringContainsString('cannot be read', $e->getMessage());
        self::assertStringEqualsFile($file, '{');
        file_put_contents($file, $was);
        self::assertSame('one', $this->homeOf($name));
    }

    /** One record would hide both, and Restore could bring back only one. */
    public function testTwoFoldersThatDifferOnlyInCapitalsAreLeftAlone(): void
    {
        $name = $this->copiedByHand('small');
        $other = $this->themeDir(ucfirst($name));
        if (is_dir($other)) {
            self::markTestSkipped('This disk takes a name in any case.');
        }
        ThemeFiles::copy($this->themeDir($name), $other);
        $this->themeDirs[] = $other;
        $said = $this->notReviewed(fn () => $this->replaceReview($name, 'x'));
        self::assertStringContainsString('only in capitals', $said);
    }

    public function testASecondAdminsReplacementAsksTheFirstForAFreshReview(): void
    {
        $name = $this->installNamed('one')->name;
        $first = $this->replaceReview($name, 'the first');
        $this->replaceWith($name, 'the second');
        $e = $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->replace($first->token, self::ADA, true),
        );
        self::assertStringContainsString('replaced by someone else', $e->getMessage());
        self::assertSame('the second', $this->homeOf($name));
        self::assertEquals($first, $e->review);
        $again = $this->services()->reviews()->again($first);
        self::assertSame('replace', $again->action);

        $back = $this->services()->reviews()->restore($name, self::ADA);
        $this->services()->changes()->replace($again->token, self::ADA, true);
        self::assertSame('the first', $this->homeOf($name));
        $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->restore($back->token, self::ADA, true),
        );
        self::assertSame('restore', $this->services()->reviews()->again($back)->action);
        self::assertSame('the first', $this->homeOf($name));
    }

    /** The first request has read the theme, copied its upload, and waits for the lock. */
    #[DataProvider('actions')]
    public function testARequestThatWaitedForTheLockAsksAgain(string $action): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        $review = $action === 'replace'
            ? $this->replaceReview($name, 'the first')
            : $this->services()->reviews()->restore($name, self::ADA);
        $child = $this->child(
            'theme_change_child.php',
            $action,
            $review->token,
            self::ADA,
            '1',
            $this->smallDefault(),
            $action === 'replace' ? 'copied' : 'found',
        );
        $child->waitFor($action === 'replace' ? 'copied' : 'found');
        $this->replaceWith($name, 'the second');
        $child->signal('go');
        self::assertStringContainsString(
            "changed: \"{$name}\" was replaced by someone else after you opened this review.",
            $child->finish(),
        );
        self::assertSame('the second', $this->homeOf($name));
    }

    /** Sent again by whoever never got the answer, or clicked twice. A second swap would undo the first. */
    #[DataProvider('actions')]
    public function testTheSameConfirmationTwiceChangesItOnce(string $action): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        $review = $action === 'replace'
            ? $this->replaceReview($name, 'three')
            : $this->services()->reviews()->restore($name, self::ADA);
        $says = $action === 'replace' ? 'three' : 'one';
        $two = [];
        foreach ([0, 1] as $i) {
            $step = $action === 'replace' ? 'copied' : 'found';
            $two[$i] = $this->child(
                'theme_change_child.php',
                $action,
                $review->token,
                self::ADA,
                '1',
                $this->smallDefault(),
                $step,
            );
            $two[$i]->waitFor($step);
        }
        $two[0]->signal('go');
        $two[1]->signal('go');
        $said = array_map(static fn (ChildProcess $child): string => $child->finish(), $two);
        self::assertCount(1, preg_grep('/^done$/m', $said) ?: [], implode("\n--\n", $said));
        self::assertStringContainsString('There is nothing left to do.', implode('', $said));
        self::assertSame($says, $this->homeOf($name));
        self::assertCount($action === 'replace' ? 3 : 2, $this->versionsOnDisk($name));

        $changes = $this->container()->get(ThemeChanges::class);
        $review = $this->container()->get(ThemeReviews::class)->restore($name, self::ADA);
        $theme = $changes->restore($review->token, self::ADA, true);
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->restore($review->token, self::ADA, true));
        $made = $this->container()->get(ThemeConfirmations::class)->made($review->token, self::ADA, 'restore');
        self::assertEquals($theme, $made);
    }

    public function testATokenIsForItsOwnActionUserAndOnce(): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        $replace = $this->replaceReview($name, 'three');
        $restore = $this->services()->reviews()->restore($name, self::ADA);
        $changes = $this->services()->changes();
        foreach (
            [['restore', $replace, self::ADA], ['install', $replace, self::ADA], ['replace', $replace, 'eve'],
            ['replace', $restore, self::ADA], ['restore', $restore, 'eve']] as [$action, $review, $user]
        ) {
            $e = $this->refusal(
                ThemeChangeRefused::CHANGED,
                fn () => $changes->$action($review->token, $user, true),
            );
            self::assertNull($e->review);
        }
        self::assertSame('two', $this->homeOf($name));
    }

    /** It goes with the replacement, unless somebody may still confirm another review of it. */
    public function testAnUploadGoesOnceItIsUsedByNoOtherReview(): void
    {
        $upload = $this->upload();
        $uploads = $this->container()->get(ThemeUploads::class);
        $reviews = $this->services()->reviews();
        [$one, $two] = [$this->installNamed('one')->name, $this->installNamed('two')->name];
        $first = $reviews->replace($upload, self::ADA, $one);
        $second = $reviews->replace($upload, self::ADA, $two);
        $third = $reviews->install($upload, self::ADA, $this->free());
        $changes = $this->services()->changes();
        $changes->replace($first->token, self::ADA, true);
        self::assertNotNull($uploads->dir($upload, self::ADA));
        $changes->install($third->token, self::ADA, true);
        self::assertNotNull($uploads->dir($upload, self::ADA));
        $changes->replace($second->token, self::ADA, true);
        self::assertNull($uploads->dir($upload, self::ADA));
        self::assertDirectoryDoesNotExist($this->incoming());
    }

    /** Somebody with a shell waits for no lock. Nothing that was not confirmed is changed. */
    #[DataProvider('whatChanges')]
    public function testWhatChangedSinceTheReviewIsRefused(
        string $action,
        bool $byHand,
        string $at,
        string $says,
        \Closure $change,
    ): void {
        $name = $byHand ? $this->copiedByHand('one') : $this->installNamed('one')->name;
        if ($action === 'restore') {
            $this->replaceWith($name, 'two');
        }
        $review = $action === 'replace'
            ? $this->replaceReview($name, 'new')
            : $this->services()->reviews()->restore($name, self::ADA);
        $after = null;
        $changes = $this->services()->changes(function (string $step) use ($at, $change, $name, &$after): void {
            if ($step === $at) {
                $change->call($this, $name);
                $after = @file_get_contents("{$this->themesDir()}/.installed/{$name}.json");
            }
        });
        $e = $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->$action($review->token, self::ADA, true));
        self::assertStringContainsString($says, $e->getMessage());
        self::assertSame($after, @file_get_contents("{$this->themesDir()}/.installed/{$name}.json"));
        self::assertSame([], $this->copies());
    }

    /** @return iterable<string, array{string, bool, string, string, \Closure}> */
    public static function whatChanges(): iterable
    {
        $file = function (string $name): void {
            file_put_contents($this->themeDir($name) . '/templates/index.twig', 'edited');
        };
        $folder = function (string $name): void {
            exec('rm -rf ' . escapeshellarg($this->themeDir($name)));
        };
        $record = function (string $name): void {
            unlink("{$this->themesDir()}/.installed/{$name}.json");
        };
        $version = function (string $name): void {
            $previous = $this->recordOf($name)?->previous;
            exec('rm -rf ' . escapeshellarg("{$this->themesDir()}/.installed/{$name}/{$previous}"));
        };
        $choose = function (string $name): void {
            $this->choose($name);
        };
        foreach (['replace' => 'copied', 'restore' => 'found'] as $action => $first) {
            yield "{$action}, the folder is edited" => [$action, true, $first, 'files of', $file];
            yield "{$action}, the folder is gone" => [$action, true, $first, '', $folder];
            yield "{$action}, the record is gone" => [$action, false, $first, 'was deleted', $record];
            yield "{$action}, the theme is chosen" => [$action, false, $first, 'would now use', $choose];
            yield "{$action}, the folder is gone during the check" => [$action, true, 'checked', '', $folder];
            yield "{$action}, the record is gone during the check" => [$action, false, 'checked', '', $record];
        }
        yield 'restore, the version is gone' => ['restore', false, 'found', 'previous version', $version];
        yield 'restore, the version is gone during the check' => ['restore', false, 'checked', '', $version];
        yield 'restore, the folder is edited during the check' => ['restore', true, 'checked', '', $file];
    }

    #[DataProvider('actions')]
    public function testWithoutTheLockNothingIsChanged(string $action): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        $review = $action === 'replace'
            ? $this->replaceReview($name, 'three')
            : $this->services()->reviews()->restore($name, self::ADA);
        $json = (string) json_encode($this->recordOf($name)?->toArray());
        $locks = [new HeldThemeLock(0)];
        foreach ([new ThemeChangeLockUnavailable(), new ThemeChangeBusy()] as $why) {
            $lock = $this->createStub(ThemeChangeLock::class);
            $lock->method('exclusive')->willThrowException($why);
            $locks[] = $lock;
        }
        foreach ($locks as $lock) {
            try {
                $this->services()->changes(lock: $lock)->$action($review->token, self::ADA, true);
                self::fail('it went on');
            } catch (ThemeChangeLockLost | ThemeChangeLockUnavailable | ThemeChangeBusy) {
                self::assertSame($json, json_encode($this->recordOf($name)?->toArray()));
                self::assertCount(2, $this->versionsOnDisk($name));
            }
        }
        $this->services()->changes()->$action($review->token, self::ADA, true);
        self::assertNotSame('two', $this->homeOf($name));
    }

    /** What comes after the change cannot undo it, nor say that it failed. */
    #[DataProvider('actions')]
    public function testAFailureAfterwardsLeavesItChanged(string $action): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        $this->choose($name);
        $review = $action === 'replace'
            ? $this->replaceReview($name, 'one')
            : $this->services()->reviews()->restore($name, self::ADA);
        $log = $this->createMock(LoggerInterface::class);
        $log->expects(self::exactly(4))->method('error')
            ->with(self::stringContains("The theme {$name} was {$action}d, but"));
        $changes = $this->services()->changes(logger: $log, step: static function (string $at): void {
            if (in_array($at, ['kept', 'used', 'told', 'noted'], true)) {
                throw new \LogicException("{$at} failed");
            }
        });
        $theme = $changes->$action($review->token, self::ADA, true);
        self::assertEquals($theme, $this->now($name));
        self::assertSame('one', $this->homeOf($name));
    }

    /** Nor can a log that cannot be written, as on a full disk. */
    #[DataProvider('afterwards')]
    public function testALogThatFailsChangesNothing(string $action, string $at): void
    {
        $name = $this->free();
        $this->choose($name);
        if ($action !== 'install') {
            $upload = $this->upload();
            $first = $this->services()->reviews()->install($upload, self::ADA, $name);
            $this->services()->changes()->install($first->token, self::ADA, true);
            $this->replaceWith($name, 'two');
        }
        $this->connection()->table('audit_logs')->where(['target_label' => $name])->delete();
        $reviews = $this->services()->reviews();
        $upload = $action === 'restore' ? null : $this->upload();
        $review = match ($action) {
            'install' => $reviews->install((string) $upload, self::ADA, $name),
            'replace' => $reviews->replace((string) $upload, self::ADA, $name),
            default => $reviews->restore($name, self::ADA),
        };
        $told = [];
        $this->container()->get(EventService::class)->addListener(
            ThemeChanged::class,
            static function (ThemeChanged $e) use (&$told): void {
                $told[] = $e->theme;
            },
        );
        $log = $this->createMock(LoggerInterface::class);
        $log->expects(self::once())->method('error')->willThrowException(new \RuntimeException('no room'));
        $changes = $this->services()->changes(logger: $log, step: static function (string $step) use ($at): void {
            $step !== $at ?: throw new \LogicException('failed');
        });
        $theme = $changes->$action($review->token, self::ADA, true);

        self::assertEquals($theme, $this->now($name));
        self::assertNull($reviews->find($review->token, self::ADA, $action), 'the token is spent');
        $left = $upload === null ? null : $this->container()->get(ThemeUploads::class)->dir($upload, self::ADA);
        self::assertNull($left);
        self::assertSame([$name], $told);
        $this->assertAudited($name, "theme.{$action}" . ($action === 'install' ? 'ed' : 'd'), ['live_at_once' => true]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function afterwards(): iterable
    {
        foreach (['install', 'replace', 'restore'] as $action) {
            yield "{$action}, kept" => [$action, 'kept'];
            yield "{$action}, let go" => [$action, 'let go'];
        }
    }

    /** Whoever is told of it looks at the theme as it is now. */
    #[DataProvider('actions')]
    public function testWhoeverIsToldGetsTheNewVersion(string $action): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        $this->choose($name);
        $review = $action === 'replace'
            ? $this->replaceReview($name, 'three')
            : $this->services()->reviews()->restore($name, self::ADA);
        $seen = null;
        $this->container()->get(EventService::class)->addListener(
            ThemeFilesChanged::class,
            function (ThemeFilesChanged $e) use (&$seen): void {
                $seen = $this->container()->get(ThemeResolver::class)->resolve($e->theme);
            },
        );
        self::assertEquals($this->services()->changes()->$action($review->token, self::ADA, true), $seen);
    }

    /** What stood in its way then was confirmed by nobody, also where nothing is found now. */
    #[DataProvider('actions')]
    public function testOneThatCouldNotBeCheckedAtTheReviewAsksAgain(string $action): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        $reviews = $this->services(seconds: 0.0)->reviews();
        $review = $action === 'replace'
            ? $reviews->replace($this->upload(), self::ADA, $name)
            : $reviews->restore($name, self::ADA);
        self::assertFalse($review->installable());
        $e = $this->refusal(
            ThemeChangeRefused::CHANGED,
            fn () => $this->services()->changes()->$action($review->token, self::ADA, true),
        );
        self::assertStringContainsString('could not be used when you opened this review', $e->getMessage());
        self::assertSame('two', $this->homeOf($name));
    }

    public function testBothAreInTheAuditLog(): void
    {
        $name = $this->installNamed('one')->name;
        $this->connection()->table('audit_logs')->where(['target_label' => $name])->delete();
        $this->choose($name);
        $reviews = $this->container()->get(ThemeReviews::class);
        $changes = $this->container()->get(ThemeChanges::class);
        $changes->replace($reviews->replace($this->upload(), self::ADA, $name)->token, self::ADA, true);
        $row = $this->assertAudited($name, 'theme.replaced', ['live_at_once' => true]);
        self::assertSame(self::ADA, $row['actor_uuid']);
        $this->connection()->table('audit_logs')->where(['target_label' => $name])->delete();

        $cli = ThemeChanges::TERMINAL;
        $changes->restore($reviews->restore($name, $cli)->token, $cli, true);
        $row = $this->assertAudited($name, 'theme.restored', ['live_at_once' => true, 'from' => 'cli']);
        self::assertNull($row['actor_uuid']);
    }

    /** A command that another user ran left them. */
    #[DataProvider('closed')]
    public function testAFolderOfAnotherUserIsNamedBeforeAnythingChanges(string $action, string $closed): void
    {
        $name = $this->installNamed('one')->name;
        $this->replaceWith($name, 'two');
        $review = $action === 'replace'
            ? $this->replaceReview($name, 'three')
            : $this->services()->reviews()->restore($name, self::ADA);
        $dir = $this->themesDir() . str_replace('{name}', $name, $closed);
        $was = json_encode($this->recordOf($name)?->toArray());
        chmod($dir, 0555);
        if (is_writable($dir)) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        try {
            $e = $this->refusal(
                ThemeChangeRefused::UNWRITABLE,
                fn () => $this->services()->changes()->$action($review->token, self::ADA, true),
            );
        } finally {
            chmod($dir, 0755);
        }
        self::assertStringContainsString('"themes' . str_replace('{name}', $name, $closed) . '"', $e->getMessage());
        self::assertStringContainsString('has to stay', $e->getMessage());
        self::assertSame($was, json_encode($this->recordOf($name)?->toArray()));
        self::assertCount(2, $this->versionsOnDisk($name));
        self::assertSame('two', $this->homeOf($name));
        $this->services()->changes()->$action($review->token, self::ADA, true);
        self::assertNotSame('two', $this->homeOf($name));
    }

    /** @return iterable<string, array{string, string}> */
    public static function closed(): iterable
    {
        yield 'replace, where the records are' => ['replace', '/.installed'];
        yield 'replace, where the versions are' => ['replace', '/.installed/{name}'];
        yield 'restore, where the records are' => ['restore', '/.installed'];
    }

    /** The whole of a card's life, as the gallery shows it. */
    public function testTheCardIsOfTheVersionThatIsServed(): void
    {
        $name = $this->copiedByHand('by hand');
        $title = function () use ($name): ?string {
            $this->nextRequest();
            $cards = $this->container()->get(ThemeGallery::class)->cards();
            $own = array_filter($cards, static fn ($card): bool => $card->toArray()['name'] === $name);
            self::assertCount(1, $own);
            return array_values($own)[0]->toArray()['title'];
        };
        $upload = $this->upload(json: ['title' => 'Aurora 2']);
        $review = $this->services()->reviews()->replace($upload, self::ADA, $name);
        self::assertSame('Aurora 2', $review->toArray()['card']['title']);
        $this->services()->changes()->replace($review->token, self::ADA, false);
        self::assertSame('Aurora 2', $title());
        $review = $this->services()->reviews()->restore($name, self::ADA);
        $was = $review->toArray()['card']['title'];
        $this->services()->changes()->restore($review->token, self::ADA, false);
        self::assertSame($was, $title());
    }

    private function page(): string
    {
        $this->nextRequest();
        return (string) self::ask(new Application($this->appContext()), '/')->getContent();
    }

    private function notReviewed(\Closure $review): string
    {
        try {
            $review();
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }
        self::fail('it was reviewed');
    }

    private function child(string $fixture, string ...$args): ChildProcess
    {
        return $this->children[] = $this->startChild($fixture, array_values($args));
    }
}
