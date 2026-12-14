<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeReplacement;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcess;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeUploads;

/** A replacement or a restore that ends in the middle, and visitors who come while there are many. */
final class ThemeCrashTest extends AppTestCase
{
    use ChildProcesses;
    use ReplacedThemes;

    private const REPLACE = ['copied', 'locked', 'cleaned', 'checked', 'leased', 'placed'];
    private const RESTORE = ['found', 'locked', 'cleaned', 'checked'];
    private const AFTER = ['recorded', 'kept', 'used', 'let go', 'told', 'noted'];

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

    /** @return iterable<string, array{string, string, bool}> */
    public static function steps(): iterable
    {
        foreach (['replace' => self::REPLACE, 'restore' => self::RESTORE] as $action => $before) {
            foreach ($before as $step) {
                yield "{$action}, {$step}" => [$action, $step, false];
            }
            foreach (self::AFTER as $step) {
                yield "{$action}, {$step}" => [$action, $step, true];
            }
        }
    }

    #[DataProvider('steps')]
    public function testKilledAtEachStepLeavesOneCompleteThemeAndARestorablePrevious(
        string $action,
        string $step,
        bool $isChanged,
    ): void {
        [$review, $files] = $this->about($action);
        $child = $this->confirm($review, $step);
        $child->waitFor($step);
        $child->kill();
        $this->assertWhole($review, $files, $isChanged);

        // Whoever never got an answer sends it again.
        $again = fn () => $this->services()->changes()->$action($review->token, self::ADA, true);
        if ($isChanged) {
            $this->refusal(
                in_array($step, ['recorded', 'kept'], true) ? ThemeChangeRefused::TAKEN : ThemeChangeRefused::CHANGED,
                $again,
            );
        } else {
            $again();
        }
        $this->assertWhole($review, $files, true);
        $this->assertBothCanBeHad($review, $files);
    }

    /** Nothing can be made, moved or removed where the versions and their records are, from that step on. */
    #[DataProvider('steps')]
    public function testAWriteFailureAtEachStepDoesToo(string $action, string $step, bool $isChanged): void
    {
        [$review, $files] = $this->about($action);
        $closed = ["{$this->themesDir()}/.installed/{$review->destination}", "{$this->themesDir()}/.installed"];
        $open = static function () use ($closed): void {
            foreach (array_reverse($closed) as $dir) {
                chmod($dir, 0755);
            }
        };
        $changes = $this->services()->changes(static function (string $at) use ($step, $closed): void {
            if ($at === $step) {
                array_map(static fn (string $dir): bool => chmod($dir, 0555), $closed);
            }
        });
        $confirm = fn () => $changes->$action($review->token, self::ADA, true);
        try {
            if ($isChanged) {
                $confirm();
            } elseif (posix_geteuid() === 0) {
                self::markTestSkipped('This user is not held back by file permissions.');
            } else {
                $e = $this->refusal(ThemeChangeRefused::UNWRITABLE, $confirm);
                self::assertStringContainsString('"themes/.installed"', $e->getMessage());
            }
            $this->assertWhole($review, $files, $isChanged);
        } finally {
            $open();
        }
        $isChanged ?: $this->services()->changes()->$action($review->token, self::ADA, true);
        $this->assertWhole($review, $files, true);
        $this->assertBothCanBeHad($review, $files);
    }

    /** Whatever else fails between one step and the next. */
    #[DataProvider('steps')]
    public function testAnyOtherFailureAtEachStepDoesToo(string $action, string $step, bool $isChanged): void
    {
        [$review, $files] = $this->about($action);
        $changes = $this->services()->changes(static function (string $at) use ($step): void {
            if ($at === $step && $at !== 'recorded') {
                throw new \LogicException('failed');
            }
        });
        try {
            $changes->$action($review->token, self::ADA, true);
            self::assertTrue($isChanged);
        } catch (\LogicException $e) {
            self::assertSame([false, 'failed'], [$isChanged, $e->getMessage()]);
        }
        $this->assertWhole($review, $files, $isChanged);
        self::assertSame([], $this->copies());
        self::assertCount($action === 'replace' && $isChanged ? 3 : 2, $this->versionsOnDisk($review->destination));
        $isChanged ?: $this->services()->changes()->$action($review->token, self::ADA, true);
        $this->assertBothCanBeHad($review, $files);
    }

    /** @return array<string, array{string, bool}> */
    public static function disks(): array
    {
        return [
            'no room' => ['full', false],
            'nothing can be copied' => ['no-copy', false],
            '.installed is on another disk' => ['no-move', true],
            'and what comes there is not what it was' => ['altered', false],
            'rights cannot be changed' => ['no-chmod', true],
        ];
    }

    #[DataProvider('disks')]
    public function testADiskThatFailsLeavesTheSiteAsItWas(string $disk, bool $works): void
    {
        [$review, $files] = $this->about('replace');
        $said = $this->confirm($review, '', $disk)->finish();
        self::assertStringContainsString($works ? "\ndone\n" : "\nunwritable: ", $said);
        $this->assertWhole($review, $files, $works);
        self::assertCount($works ? 3 : 2, $this->versionsOnDisk($review->destination));
        $works ?: $this->services()->changes()->replace($review->token, self::ADA, true);
        $this->assertBothCanBeHad($review, $files);
    }

    /** @return array<string, array{string, int}> the second: how many versions a kill there leaves */
    public static function leftovers(): array
    {
        return ['copied' => ['copied', 2], 'leased' => ['leased', 2], 'placed' => ['placed', 3],
            'recorded' => ['recorded', 3]];
    }

    /** What is left is cleared away an hour later, by whichever change comes first. */
    #[DataProvider('leftovers')]
    public function testTheNextOperationCleansUp(string $step, int $versions): void
    {
        [$review] = $this->about('replace');
        $name = $review->destination;
        $child = $this->confirm($review, $step);
        $child->waitFor($step);
        $child->kill();
        self::assertCount($versions, $this->versionsOnDisk($name));

        $next = $this->copiedByHand('another theme');
        $this->replaceWith($next, 'two');
        self::assertCount($versions, $this->versionsOnDisk($name), 'they may still be in use');

        // An hour later, for the record and for what is on the disk.
        $file = "{$this->themesDir()}/.installed/{$name}.json";
        $record = json_decode((string) file_get_contents($file));
        foreach ((array) $record->retired as $version => $when) {
            $record->retired->$version = $when - 3600;
        }
        file_put_contents($file, json_encode($record));
        self::assertStringContainsString(
            "\ndone\n",
            $this->confirm($this->services()->reviews()->restore($next, self::ADA), '', 'an-hour-later')->finish(),
        );
        self::assertCount(2, $this->versionsOnDisk($name));
        self::assertCount(2, glob("{$this->themesDir()}/.installed/{$name}/*.lease") ?: []);
        self::assertSame([], $this->copies());
        $now = $this->homeOf($name);
        $this->putBack($name);
        self::assertNotSame($now, $this->homeOf($name));
        self::assertNotSame('', $this->homeOf($name));
    }

    /** The first page is of a hand-copied theme, whose address says nothing of a version. */
    public function testRequestsDuringRepeatedReplacementsSeeOneVersionEach(): void
    {
        $version = static fn (int $i): array => [
            'templates/index.twig' => "{$i}|{% include 'part.twig' %}|{{ asset('a.js') }}|{{ theme_stylesheet_url() }}",
            'templates/part.twig' => (string) $i,
            'assets/a.js' => (string) $i,
            'assets/site.css' => ".is-{$i} { color: red }",
        ];
        $name = $this->copiedByHand('', $version(0));
        $this->choose($name);
        $visitors = [];
        foreach ([0, 1, 2] as $i) {
            $visitors[$i] = $this->children[] = $this->startChild('theme_change_child.php', ['visit']);
        }
        foreach ($visitors as $visitor) {
            $visitor->waitFor('visited');
        }
        for ($i = 1; $i <= 12; $i++) {
            $i % 4 === 0 ? $this->putBack($name) : $this->replaceWith($name, '', $version($i));
        }
        foreach ($visitors as $visitor) {
            $visitor->signal('stop');
            $said = $visitor->finish();
            self::assertMatchesRegularExpression('/^(\d+) visits, (\d+) versions, 0 wrong$/m', $said);
            preg_match('/^(\d+) visits, (\d+) versions/m', $said, $seen);
            self::assertGreaterThan(3, (int) $seen[2], $said);
        }
    }

    /**
     * A chosen theme with a version and one before it, and the review of what is to come.
     *
     * @return array{ThemeReview, array<string,array<string,string>>} the files of what
     *         is served (before), of what will be (after), and of what can be gone back to now (previous)
     */
    private function about(string $action): array
    {
        $zero = $this->installNamed('zero');
        $one = $this->replaceWith($zero->name, 'one', ['templates/partials/a.twig' => 'a', 'assets/a.js' => 'one']);
        $this->choose($zero->name);
        $was = ['before' => self::filesOf($one->dir), 'previous' => self::filesOf($zero->dir)];
        if ($action === 'restore') {
            $review = $this->services()->reviews()->restore($zero->name, self::ADA);
            return [$review, $was + ['after' => $was['previous']]];
        }
        $review = $this->replaceReview($zero->name, 'two', ['templates/partials/b.twig' => 'b']);
        $upload = (string) $this->container()->get(ThemeUploads::class)->dir((string) $review->upload, self::ADA);
        return [$review, $was + ['after' => self::filesOf($upload)]];
    }

    /** @param array<string,array<string,string>> $files */
    private function assertWhole(ThemeReview $review, array $files, bool $isChanged): void
    {
        $name = $review->destination;
        $now = $this->now($name);
        self::assertNotNull($now);
        self::assertSame($files[$isChanged ? 'after' : 'before'], self::filesOf($now->dir));
        $previous = $this->recordOf($name)?->previous;
        self::assertNotSame(ThemeRecord::FOLDER, $previous);
        self::assertSame(
            $files[$isChanged ? 'before' : 'previous'],
            self::filesOf("{$this->themesDir()}/.installed/{$name}/{$previous}"),
        );
        self::assertSame($name, $this->services()->usage()->inEffect($name));
    }

    /**
     * Of a change that is made.
     *
     * @param array<string,array<string,string>> $files
     */
    private function assertBothCanBeHad(ThemeReview $review, array $files): void
    {
        foreach (['before', 'after'] as $which) {
            $this->cleanUpLater();
            $this->putBack($review->destination);
            $now = $this->now($review->destination);
            self::assertSame($files[$which], self::filesOf((string) $now?->dir));
        }
        self::assertSame([], $this->copies());
        self::assertCount(2, $this->versionsOnDisk($review->destination));
    }

    /** @return array<string,string> path => hash; but for theme.json, which gets the name of the theme */
    private static function filesOf(string $dir): array
    {
        $files = [];
        $all = new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($all) as $path => $file) {
            $files[substr((string) $path, strlen($dir) + 1)] = (string) hash_file('sha256', (string) $path);
        }
        unset($files['theme.json']);
        ksort($files);
        self::assertNotSame([], $files);
        return $files;
    }

    private function confirm(ThemeReview $review, string $at, string $disk = ''): ChildProcess
    {
        $args = [$review->action, $review->token, self::ADA, '1', $this->smallDefault(), $at, '', $disk];
        return $this->children[] = $this->startChild('theme_change_child.php', $args);
    }
}
