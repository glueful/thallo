<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcess;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Core\Tests\Support\HeldThemeLock;
use Thallo\Render\Themes\Store\ThemeCleanup;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\Themes\ThemeReview;

/** Two processes that change the themes at once, and one that is ended in the middle. */
final class ThemeChangeRaceTest extends AppTestCase
{
    use ChildProcesses;
    use ReviewedThemes;

    /** @var list<ChildProcess> */
    private array $children = [];

    protected function tearDown(): void
    {
        foreach ($this->children as $child) {
            $child->kill();
        }
        $this->removeReviewedThemes();
        parent::tearDown();
    }

    /** Both were free to install when they were reviewed. */
    public function testAConfirmationPausedBeforeTheLockAsksForAFreshReview(): void
    {
        $name = $this->free();
        $theirs = $this->review('install', $name, 'theirs');
        $mine = $this->review('install', $name, 'mine');
        $child = $this->confirm($theirs, 'copied');
        $child->waitFor('copied');
        $theme = $this->services()->changes()->install($mine->token, self::ADA, false);

        $child->signal('go');
        self::assertStringContainsString(
            "changed: Someone else made a theme called \"{$name}\" after you opened this review.",
            $child->finish(),
        );
        $this->nextRequest();
        self::assertEquals($theme, $this->container()->get(ThemeResolver::class)->resolve($name));
        self::assertStringEqualsFile($theme->dir . '/templates/a.twig', 'mine');
    }

    /** Whoever is first: either the choice waits for the theme, or the theme is not installed over it. */
    public function testChoosingAThemeAndInstallingItsNameDoNotCross(): void
    {
        $name = $this->free();
        $install = $this->confirm($this->review('install', $name), 'placed');
        $install->waitFor('placed');
        $choice = $this->child('ask', $name);
        $choice->waitFor('ready');
        $choice->signal('go');
        $choice->waitFor('asking');
        usleep(500_000); // it could only be too short to see a mistake
        self::assertFalse($choice->isFinished(), 'it did not wait');
        $install->signal('go');
        $install->waitFor('done');
        $choice->waitFor('200');
        self::assertSame($name, $this->services()->usage()->inEffect($this->choice()));

        $name = $this->free();
        $review = $this->review('install', $name);
        $choice = $this->child('choose', $name);
        $choice->waitFor('held');
        $install = $this->confirm($review, 'copied');
        $install->waitFor('copied');
        $install->signal('go');
        usleep(300_000);
        self::assertFalse($install->isFinished(), 'it did not wait');
        $choice->signal('go');
        $choice->waitFor('chosen');
        self::assertStringContainsString('changed: ', $install->finish());
        self::assertNull((new ThemeRecords($this->themesDir()))->read($name));
    }

    /** A double click. The other has the lock, or has been there already. */
    #[DataProvider('actions')]
    public function testOneReviewConfirmedTwiceAtOnceMakesOneTheme(string $action): void
    {
        $name = $this->free();
        $review = $this->review($action, $name);
        $two = [$this->confirm($review, 'copied'), $this->confirm($review, 'copied')];
        foreach ($two as $child) {
            $child->waitFor('copied');
        }
        foreach ($two as $child) {
            $child->signal('go');
        }
        $this->assertOneIsDone($two, "taken: \"{$name}\" is there already, with exactly the files you reviewed.");
        self::assertCount(1, $this->cardsOf($name));
        self::assertCount($action === 'install' ? 1 : 0, $this->versionsOf($name));
    }

    /** @return array<string, array{string}> */
    public static function actions(): array
    {
        return ['install' => ['install'], 'duplicate' => ['duplicate']];
    }

    /** Both have seen that the name is free, and stand right before the rename. */
    public function testWithoutTheLockTwoAtOnceStillMakeOneTheme(): void
    {
        $name = $this->free();
        $review = $this->review('duplicate', $name);
        $two = [$this->confirm($review, 'checked', 'no-lock'), $this->confirm($review, 'checked', 'no-lock')];
        foreach ($two as $child) {
            $child->waitFor('checked');
        }
        foreach ($two as $child) {
            $child->signal('go');
        }
        $this->assertOneIsDone($two, 'taken: ');
        self::assertCount(1, $this->cardsOf($name));
        self::assertStringEqualsFile($this->themeDir($name) . '/templates/a.twig', 'a');
        self::assertSame([], glob($this->themeDir($name) . '/*/theme.json'), 'one is not inside the other');
        self::assertSame([], $this->copies());
    }

    public function testADuplicateKilledWhileCopyingLeavesNoFolderAndNoCard(): void
    {
        $files = [];
        for ($i = 0; $i < 400; $i++) {
            $files["assets/{$i}.txt"] = str_repeat('x', 20_000);
        }
        $name = $this->free();
        $review = $this->services()->reviews()->duplicate($this->theme($files), self::ADA, $name);
        $child = $this->confirm($review, 'copied', started: false);
        $child->waitFor('ready');
        for ($end = microtime(true) + 20; $this->copies() === [] && microtime(true) < $end;) {
            usleep(500);
        }
        $child->kill();

        self::assertCount(1, $this->copies(), 'it had begun');
        self::assertFileDoesNotExist($this->themeDir($name));
        self::assertSame([], $this->cardsOf($name));
        self::assertSame($name, $this->services()->changes()->duplicate($review->token, self::ADA, false)->name);
        $this->assertTheRestIsClearedAway();
    }

    /** The same confirmation again, as from an owner who never got an answer. */
    #[DataProvider('steps')]
    public function testAfterAKillTheSiteIsAsBeforeOrAsAfter(string $action, string $step, bool $isMade): void
    {
        $name = $this->free();
        $review = $this->review($action, $name);
        $child = $this->confirm($review, $step);
        $child->waitFor($step);
        $child->kill();

        self::assertCount($isMade ? 1 : 0, $this->cardsOf($name));
        $confirm = fn () => $this->services()->changes()->$action($review->token, self::ADA, false);
        if (!$isMade) {
            self::assertSame($name, $confirm()->name);
        } elseif (in_array($step, ['recorded', 'placed'], true)) {
            $e = $this->refusal(ThemeChangeRefused::TAKEN, $confirm);
            self::assertStringContainsString('There is nothing left to do', $e->getMessage());
            self::assertNull($this->services()->reviews()->find($review->token, self::ADA, $action));
            self::assertSame([], glob("{$this->incoming()}/*/upload.json"), 'the upload is gone as well');
        } else {
            $this->refusal(ThemeChangeRefused::CHANGED, $confirm);
        }
        self::assertCount(1, $this->cardsOf($name));
        $this->assertTheRestIsClearedAway();
        self::assertCount($action === 'install' ? 1 : 0, $this->versionsOf($name));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function steps(): iterable
    {
        foreach (['copied', 'locked', 'cleaned', 'checked', 'leased', 'placed'] as $step) {
            yield "install, {$step}" => ['install', $step, false];
        }
        foreach (['copied', 'locked', 'cleaned', 'checked'] as $step) {
            yield "duplicate, {$step}" => ['duplicate', $step, false];
        }
        yield 'install, recorded' => ['install', 'recorded', true];
        yield 'duplicate, placed' => ['duplicate', 'placed', true];
        foreach (['used', 'let go', 'told', 'noted'] as $step) {
            yield "install, {$step}" => ['install', $step, true];
            yield "duplicate, {$step}" => ['duplicate', $step, true];
        }
    }

    /** Until its record names it, only the lease says that a version is somebody's. */
    public function testACleanupLeavesAVersionThatIsBeingInstalled(): void
    {
        $name = $this->free();
        $child = $this->confirm($this->review('install', $name), 'placed');
        $child->waitFor('placed');
        $this->cleanUpAnHourLater();
        self::assertCount(1, $this->versionsOf($name));
        $child->signal('go');
        $child->waitFor('done');
        self::assertFileExists($this->versionsOf($name)[0] . '/theme.json');
    }

    /** @param list<ChildProcess> $two */
    private function assertOneIsDone(array $two, string $other): void
    {
        $said = array_map(static fn (ChildProcess $child): string => $child->finish(), $two);
        $done = array_filter($said, static fn (string $all): bool => str_contains($all, "\ndone\n"));
        self::assertCount(1, $done, implode("\n--\n", $said));
        self::assertStringContainsString("\n{$other}", implode(array_diff_key($said, $done)));
    }

    private function assertTheRestIsClearedAway(): void
    {
        $this->cleanUpAnHourLater();
        self::assertSame([], $this->copies());
    }

    /** The lock is taken to be held. */
    private function cleanUpAnHourLater(): void
    {
        $twig = $this->appContext()->getBasePath() . '/storage/cache/twig';
        $incoming = $this->container()->get(ThemeIncoming::class);
        (new ThemeCleanup($this->themesDir(), $twig, $incoming, new HeldThemeLock()))->run(time() + 3700);
    }

    private function review(string $action, string $name, string $says = 'a'): ThemeReview
    {
        $files = ['templates/a.twig' => $says];
        return $action === 'install'
            ? $this->services()->reviews()->install($this->upload($files), self::ADA, $name)
            : $this->services()->reviews()->duplicate($this->theme($files), self::ADA, $name);
    }

    private function confirm(ThemeReview $review, string $at, string $lock = '', bool $started = true): ChildProcess
    {
        $args = [$review->action, $review->token, self::ADA, '0', $this->smallDefault(), $at, $lock];
        $child = $this->child(...$args);
        $started && $child->waitFor('ready');
        return $child;
    }

    private function child(string ...$args): ChildProcess
    {
        return $this->children[] = $this->startChild('theme_change_child.php', array_values($args));
    }

    private function choice(): ?string
    {
        $row = $this->connection()->table('settings')->where(['key' => 'theme'])->first();
        return $row === null ? null : (string) ((array) $row)['value'];
    }

    /** @return list<array<string,mixed>> */
    private function cardsOf(string $name): array
    {
        $this->nextRequest();
        $cards = array_map(static fn ($card): array => $card->toArray(), $this->container()
            ->get(ThemeGallery::class)->cards());
        return array_values(array_filter($cards, static fn (array $card): bool => $card['name'] === $name));
    }

    /** @return list<string> */
    private function versionsOf(string $name): array
    {
        return glob("{$this->themesDir()}/.installed/{$name}/*", GLOB_ONLYDIR) ?: [];
    }
}
