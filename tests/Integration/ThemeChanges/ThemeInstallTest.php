<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeChanges;

use Glueful\Application;
use Glueful\Cache\CacheStore;
use Glueful\Events\EventService;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Thallo\Contracts\Settings\ThemeChanged;
use Thallo\Contracts\Themes\ThemeChangeBusy;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockLost;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Contracts\Themes\ThemeFilesChanged;
use Thallo\Core\Tests\Integration\Seo\Concerns\SeedsPublishedContent;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\HeldThemeLock;
use Thallo\Core\Tests\Support\ThemeFixture;
use Thallo\Render\Templates\TemplateCatalog;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\Check\ThemeCheck;
use Thallo\Render\Themes\Check\ThemeProblem;
use Thallo\Render\Themes\Store\ResolvedTheme;
use Thallo\Render\Themes\Store\ThemeFiles;
use Thallo\Render\Themes\Store\ThemeIncoming;
use Thallo\Render\Themes\Store\ThemeLease;
use Thallo\Render\Themes\Store\ThemeRecords;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\Themes\ThemeReview;
use Thallo\Render\Themes\ThemeReviews;
use Thallo\Render\Themes\ThemeUploads;

/** A confirmed upload becomes a theme of the site, whole or not at all, and never live by accident. */
final class ThemeInstallTest extends AppTestCase
{
    use ReviewedThemes;
    use SeedsPublishedContent;

    protected function tearDown(): void
    {
        $this->removeReviewedThemes();
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        parent::tearDown();
    }

    public function testAnInstalledThemeHasACardAndIsNotLive(): void
    {
        $name = $this->free();
        $live = $this->services()->usage()->inEffect('');
        $umask = umask(0077);
        try {
            $theme = $this->install($this->review($name, ['templates/index.twig' => 'mine'], ['title' => 'Aurora']));
        } finally {
            umask($umask);
        }

        self::assertSame([$name, 'installed'], [$theme->name, $theme->source]);
        self::assertEquals($theme, $this->container()->get(ThemeResolver::class)->resolve($name));
        self::assertStringEqualsFile($theme->dir . '/templates/index.twig', 'mine');
        self::assertSame('Aurora', $this->cards()[$name]['title'] ?? null);
        self::assertSame($live, $this->services()->usage()->inEffect(''));
        self::assertSame([], $this->services()->usage()->of($name));
        self::assertNotNull(ThemeLease::hold($theme->dir), 'it has a lease file');
        // Whatever the umask: the web user reads it, and only its owner writes it.
        foreach (
            ['' => 0755, '/templates' => 0755, '/theme.json' => 0644, '/templates/index.twig' => 0644,
            '.lease' => 0644, '/..' => 0755, '/../..' => 0755] as $path => $rights
        ) {
            self::assertSame(decoct($rights), decoct((int) fileperms($theme->dir . $path) & 0777), $path);
        }
        self::assertSame([], $this->copies(), 'nothing is left of the copy');
    }

    /** Only the name is another, and everything else in it is there to the letter. */
    public function testTheRewrittenManifestIsWhatWasChecked(): void
    {
        $name = $this->free();
        $json = substr(ThemeFixture::json('Something Else'), 0, -2)
            . ",\n\t\"x-tool\" : {\"n\": 1.0, \"big\": 12345678901234567890, \"t\": \"Z\\u00fcrich é \\/\"}\n}\n\n";
        $theme = $this->install($this->review($name, ['theme.json' => $json]));

        self::assertStringEqualsFile(
            $theme->dir . '/theme.json',
            str_replace('"Something Else"', "\"{$name}\"", $json),
        );
    }

    #[DataProvider('spellings')]
    public function testANameAWorkspaceChoseIsRefusedAndPagesDoNotChange(bool $inCapitals): void
    {
        $name = $this->free();
        $this->choose($inCapitals ? strtoupper($name) : $name);
        $e = $this->refusal(ThemeChangeRefused::LIVE, fn () => $this->install($this->review($name)));

        self::assertStringContainsString('the chosen theme of this site', $e->getMessage());
        self::assertSame(['this site'], $e->list);
        $this->assertNothingIsInstalled($name);
        self::assertSame('default', $this->services()->usage()->inEffect($name));
    }

    /** @return array<string, array{bool}> */
    public static function spellings(): array
    {
        return ['as it is' => [false], 'in capitals' => [true]];
    }

    /** Also where every workspace has a choice of its own, so that it would not be live today. */
    public function testARenderThemeNameIsRefused(): void
    {
        $name = $this->free();
        $services = $this->services($name);
        foreach ([null, basename($this->smallDefault())] as $choice) {
            $this->choose($choice);
            $review = $services->reviews()->install($this->upload(), self::ADA, $name);
            $e = $this->refusal(
                ThemeChangeRefused::LIVE,
                fn () => $services->changes()->install($review->token, self::ADA, false),
            );
            self::assertStringContainsString('RENDER_THEME', $e->getMessage());
            $this->assertNothingIsInstalled($name);
        }
        $review = $services->reviews()->install($this->upload(), self::ADA, $name);
        self::assertSame($name, $services->changes()->install($review->token, self::ADA, true)->name);
    }

    /** The page that visitors got before is kept, and is not what they get from then on. */
    public function testLiveMakesItLiveAndSaysWhere(): void
    {
        $name = $this->free();
        $this->choose($name);
        $this->nextRequest();
        $this->seedBilingualPublishedEntry();
        $app = new Application($this->appContext());
        $before = self::ask($app, '/');
        self::assertSame(200, $before->getStatusCode());

        $changed = $told = [];
        $events = $this->container()->get(EventService::class);
        $events->addListener(ThemeChanged::class, static function (ThemeChanged $e) use (&$changed): void {
            $changed[] = $e->theme;
        });
        $events->addListener(ThemeFilesChanged::class, static function (ThemeFilesChanged $e) use (&$told): void {
            $told[] = [$e->action, $e->theme, $e->userUuid, $e->source, $e->liveOn];
        });
        $review = $this->review($name, ['templates/index.twig' => 'the new home']);
        self::assertSame($name, $review->toArray()['goes_live_on'][0]['after']);
        $this->install($review, true);

        self::assertStringContainsString('the new home', (string) self::ask($app, '/')->getContent());
        self::assertStringNotContainsString('the new home', (string) $before->getContent());
        self::assertSame([$name], $changed);
        self::assertSame([['installed', $name, self::ADA, null, ['']]], $told);
    }

    /** Git keeps no empty folder, so after a deploy a theme with only CSS has no templates/ any more. */
    public function testAThemeWithOnlyCssWorksWithoutItsEmptyTemplatesFolder(): void
    {
        $name = $this->free();
        $upload = $this->upload(
            ['assets/site.css' => '.only-css { color: teal; }'],
            ['stylesheets' => ['assets/site.css']],
            templates: false,
        );
        $review = $this->services()->reviews()->install($upload, self::ADA, $name);
        $theme = $this->install($review);
        self::assertSame(['.', '..'], scandir($theme->dir . '/templates'));
        $files = ThemeFiles::fingerprint($theme->dir);
        rmdir($theme->dir . '/templates');
        $this->nextRequest();

        self::assertSame($files, ThemeFiles::fingerprint($theme->dir));
        self::assertSame($name, $this->cards()[$name]['name'] ?? null);
        self::assertTrue($this->container()->get(ThemeCheck::class)->check($theme->dir, $name)->passes());
        $paths = array_column($this->container()->get(TemplateCatalog::class)->list($name), 'origin', 'path');
        self::assertSame('default', $paths['entry.twig'] ?? null);

        $this->choose($name);
        $this->nextRequest();
        $this->seedBilingualPublishedEntry();
        $page = self::ask(new Application($this->appContext()), '/blog/hello');
        self::assertSame(200, $page->getStatusCode());
        self::assertSame($name, $this->container()->get(ThemeLocator::class)->activePaths()['name']);
        self::assertStringContainsString("/~{$name}/{$theme->revision}/theme-", (string) $page->getContent());
        $this->choose(null);

        $zip = sys_get_temp_dir() . "/{$name}.zip";
        try {
            $answer = $this->services()->writer()->write($theme, [], $zip);
            self::assertSame(['leftOut' => [], 'problems' => []], $answer);
        } finally {
            @unlink($zip);
        }
    }

    /** The copy is a folder in themes/, which needs one: also where it goes live at once. */
    public function testACopyOfAThemeWithoutItsEmptyTemplatesFolderHasOne(): void
    {
        $upload = $this->upload(templates: false);
        $theme = $this->install($this->services()->reviews()->install($upload, self::ADA, $this->free()));
        rmdir($theme->dir . '/templates');
        foreach ([false, true] as $live) {
            $name = $this->free();
            $this->choose($live ? $name : null);
            $review = $this->services()->reviews()->duplicate($theme->name, self::ADA, $name);
            $copy = $this->services()->changes()->duplicate($review->token, self::ADA, $live);
            self::assertSame(['.', '..'], scandir($copy->dir . '/templates'));
            self::assertSame(self::rights($copy->dir . '/assets'), self::rights($copy->dir . '/templates'));
            self::assertArrayHasKey($name, $this->cards());
        }
    }

    /** Somebody made it by hand and is not done: as before. */
    public function testAFolderInThemesWithoutTemplatesIsStillNoTheme(): void
    {
        $name = $this->theme();
        rmdir($this->themeDir($name) . '/templates');
        $this->nextRequest();
        self::assertArrayNotHasKey($name, $this->cards());
        self::assertSame(
            ['templates is missing.'],
            array_map(
                static fn (ThemeProblem $problem): string => "{$problem->file} {$problem->message}",
                $this->container()->get(ThemeCheck::class)->check($this->themeDir($name))->problems,
            ),
        );
    }

    /** With the services as the site has them. */
    public function testItIsInTheAuditLogWithWhoDidIt(): void
    {
        $name = $this->free();
        $changes = $this->container()->get(ThemeChanges::class);
        $review = $this->container()->get(ThemeReviews::class)->install($this->upload(), self::ADA, $name);
        $changes->install($review->token, self::ADA, false);

        $this->assertAudited($name, 'theme.installed', ['live_at_once' => false]);
        $row = (array) $this->connection()->table('audit_logs')->where(['target_label' => $name])->first();
        self::assertSame(
            ['theme.installed', 'themes', 'theme', self::ADA],
            [$row['action'], $row['category'], $row['target_type'], $row['actor_uuid']],
        );
    }

    public function testTheAuditLogSaysWhatWentLiveAndFromATerminal(): void
    {
        $name = $this->free();
        $this->choose($name);
        $upload = $this->upload(user: ThemeChanges::TERMINAL);
        $review = $this->container()->get(ThemeReviews::class)->install($upload, ThemeChanges::TERMINAL, $name);
        $this->container()->get(ThemeChanges::class)->install($review->token, ThemeChanges::TERMINAL, true);
        $row = $this->assertAudited($name, 'theme.installed', ['live_at_once' => true, 'from' => 'cli']);
        self::assertNull($row['actor_uuid']);
    }

    public function testTwoTabsReviewingOneUploadEachInstallWhatTheyShowed(): void
    {
        $upload = $this->upload();
        [$one, $two] = [$this->free(), $this->free()];
        $reviews = $this->services()->reviews();
        $first = $reviews->install($upload, self::ADA, $one);
        $second = $reviews->install($upload, self::ADA, $two);

        self::assertSame($one, $this->install($first)->name);
        self::assertTrue($this->isWaiting($upload), 'the other tab needs it');
        self::assertSame($two, $this->install($second)->name);
        self::assertFalse($this->isWaiting($upload));
        foreach ([$one, $two] as $name) {
            $dir = (string) $this->container()->get(ThemeResolver::class)->resolve($name)?->dir;
            self::assertSame($name, json_decode((string) file_get_contents($dir . '/theme.json'), true)['name']);
        }
    }

    /** Where a deploy gives everything to another user, nobody would ever clear it away. */
    public function testAnUploadGoesOnceItIsInstalled(): void
    {
        $this->install($this->review($this->free()));
        self::assertDirectoryDoesNotExist($this->incoming());
    }

    /** One for a name that was taken, before the owner chose another, and one that was left open. */
    public function testAReviewThatCannotBeConfirmedDoesNotKeepTheUpload(): void
    {
        $upload = $this->upload();
        $reviews = $this->services()->reviews();
        self::assertFalse($reviews->install($upload, self::ADA, $this->theme())->installable());
        $old = $this->fileOf($reviews->install($upload, self::ADA, $this->free()));
        $json = (string) file_get_contents($old);
        file_put_contents($old, preg_replace_callback(
            '/"created":(\d+)/',
            static fn (array $found): string => '"created":' . ((int) $found[1] - ThemeIncoming::LIFETIME),
            $json,
        ));
        $this->install($reviews->install($upload, self::ADA, $this->free()));
        self::assertFalse($this->isWaiting($upload));
    }

    public function testAnUploadThatCannotBeRemovedDoesNotUndoTheInstall(): void
    {
        $name = $this->free();
        $review = $this->review($name);
        $folder = "{$this->incoming()}/{$review->upload}";
        chmod($folder, 0500);
        if (is_writable($folder)) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        $log = $this->createMock(LoggerInterface::class);
        $log->expects(self::once())->method('error')->with(self::stringContains("{$name} was installed, but"));
        $changes = $this->services()->changes(logger: $log);
        self::assertSame($name, $changes->install($review->token, self::ADA, false)->name);
        $this->nextRequest();
        self::assertNotNull($this->container()->get(ThemeResolver::class)->resolve($name));
    }

    public function testATokenIsForItsOwnActionUserAndOnce(): void
    {
        $name = $this->free();
        $review = $this->review($name);
        $changes = $this->services()->changes();
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->duplicate($review->token, self::ADA, false));
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->install($review->token, 'eve', false));
        $e = $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->install('../x', self::ADA, false));
        self::assertNull($e->review);
        $this->assertNothingIsInstalled($name);

        $this->install($review);
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $this->install($review));
    }

    public function testOldOverridesOnAFreeNameAreListedAndChecked(): void
    {
        $name = $this->free();
        $this->edit($name, 'entry/page.twig', "{% include 'partials/mine.twig' %}");
        $review = $this->review($name);
        self::assertSame(['entry/page.twig'], $review->toArray()['overridden'][0]['files']);
        self::assertFalse($review->toArray()['conflicts'][0]['refuses']);
        self::assertSame($name, $this->install($review)->name, 'nobody uses it, so it is a warning');
    }

    public function testGoingLiveOverAConflictIsRefused(): void
    {
        $name = $this->free();
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', "{% include 'partials/mine.twig' %}");
        $e = $this->refusal(ThemeChangeRefused::CONFLICT, fn () => $this->install($this->review($name), true));

        self::assertCount(1, $e->list);
        self::assertStringContainsString('entry/page.twig, line 1: ', $e->list[0]);
        self::assertStringContainsString('(in this site)', $e->list[0]);
        $this->assertNothingIsInstalled($name);

        (new TemplateRepository($this->connection()))->deactivate($name, 'entry/page.twig');
        self::assertSame($name, $this->install($this->review($name), true)->name);
    }

    /** Nobody can say that they work, and it would go live with them. */
    public function testGoingLiveWithEditsThereWasNoTimeToCheckIsRefused(): void
    {
        $name = $this->free();
        $source = $this->theme();
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', 'works');
        $review = $this->services()->reviews()->duplicate($source, self::ADA, $name);
        $late = $this->services(seconds: 0.0)->changes();
        $e = $this->refusal(ThemeChangeRefused::CONFLICT, fn () => $late->duplicate($review->token, self::ADA, true));
        self::assertStringContainsString('could not be checked', $e->getMessage());
        self::assertDirectoryDoesNotExist($this->themeDir($name));
        $review = $this->review($name);
        $this->refusal(ThemeChangeRefused::PROBLEMS, fn () => $late->install($review->token, self::ADA, true));
    }

    public function testAThemeWithProblemsIsRefusedAndTheyAreNamed(): void
    {
        $name = $this->free();
        $review = $this->review($name, ['templates/index.twig' => "{% include 'gone.twig' %}"]);
        $e = $this->refusal(ThemeChangeRefused::PROBLEMS, fn () => $this->install($review));
        self::assertStringContainsString('templates/index.twig, line 1: ', $e->list[0]);
        $this->assertNothingIsInstalled($name);
        self::assertEquals($review, $e->review);
    }

    /** Somebody with a shell, say. What is installed is what was reviewed, or nothing. */
    #[DataProvider('moments')]
    public function testACopyThatIsChangedOnTheWayIsRefused(string $step, string $file): void
    {
        $name = $this->free();
        $review = $this->review($name);
        $changes = $this->services()->changes(function (string $at) use ($step, $file): void {
            if ($at === $step) {
                file_put_contents($this->copies()[0] . '/' . $file, "\n", FILE_APPEND);
            }
        });
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->install($review->token, self::ADA, false));
        $this->assertNothingIsInstalled($name);
        self::assertSame([], $this->copies());
    }

    /** The check takes a while, and what becomes the theme is what was checked. */
    public function testACopyThatIsChangedDuringTheCheckIsRefused(): void
    {
        $name = $this->free();
        $this->choose($name);
        $this->edit($name, 'entry/page.twig', 'works');
        $review = $this->review($name);
        $changes = $this->services()->changes(during: function (): void {
            file_put_contents($this->copies()[0] . '/templates/a.twig', 'another');
        });
        $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->install($review->token, self::ADA, true));
        $this->assertNothingIsInstalled($name);
    }

    /** The owner was told that it cannot be used, so nobody has confirmed it as it is now. */
    public function testWhatCouldNotBeUsedAtTheReviewIsReviewedAgain(): void
    {
        $name = $this->free();
        $review = $this->services(seconds: 0.0)->reviews()->install($this->upload(), self::ADA, $name);
        self::assertFalse($review->installable());
        $e = $this->refusal(ThemeChangeRefused::CHANGED, fn () => $this->install($review));
        self::assertStringContainsString('when you opened this review', $e->getMessage());
        self::assertSame($name, $this->install($this->services()->reviews()->again($review))->name);
    }

    /**
     * Whoever may write to themes/ through its group may change what is installed, as another user too. What
     * waits is nobody else's.
     */
    public function testWhereThemesIsSharedSoIsWhatIsInstalled(): void
    {
        $name = $this->free();
        $was = (int) fileperms($this->themesDir()) & 07777;
        exec('rm -rf ' . escapeshellarg($this->incoming()));
        chmod($this->themesDir(), 0775);
        $umask = umask(0077);
        try {
            $upload = $this->upload();
            $review = $this->services()->reviews()->install($upload, self::ADA, $name);
            foreach (
                ['' => '700', '/reviews' => '700', "/reviews/{$review->token}.json" => '600',
                "/{$upload}" => '700', "/{$upload}/upload.json" => '600', "/{$upload}/theme/templates" => '700',
                "/{$upload}/theme/templates/a.twig" => '600'] as $path => $rights
            ) {
                self::assertSame($rights, self::rights($this->incoming() . $path), $path);
            }
            $theme = $this->install($review);
            foreach (
                ['' => '775', '/templates' => '775', '/theme.json' => '644', '.lease' => '644', '/..' => '775',
                '/../..' => '775', "/../../{$name}.json" => '644'] as $path => $rights
            ) {
                self::assertSame($rights, self::rights($theme->dir . $path), $path);
            }
        } finally {
            umask($umask);
            chmod($this->themesDir(), $was);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function moments(): iterable
    {
        yield 'a file, before the lock' => ['copied', 'templates/a.twig'];
        yield 'theme.json, before the lock' => ['copied', 'theme.json'];
        yield 'a new file, under it' => ['cleaned', 'assets/new.js'];
    }

    #[DataProvider('whatChanges')]
    public function testWhatChangedSinceTheReviewIsRefused(string $says, \Closure $change): void
    {
        $name = $this->free();
        $review = $this->review($name);
        $changes = $this->services()->changes(function (string $at) use ($change, $name, $review): void {
            if ($at === 'copied') {
                $change->call($this, $name, $review);
            }
        });
        $e = $this->refusal(ThemeChangeRefused::CHANGED, fn () => $changes->install($review->token, self::ADA, true));
        self::assertStringContainsString($says, $e->getMessage());
        self::assertNull((new ThemeRecords($this->themesDir()))->read($name));
    }

    /** @return iterable<string, array{string, \Closure}> */
    public static function whatChanges(): iterable
    {
        yield 'a hand-made folder, with nothing in it' => [
            'Someone else made',
            function (string $name): void {
                mkdir($this->themeDir($name));
            },
        ];
        yield 'the name is chosen' => ['would now use', function (string $name): void {
            $this->choose($name);
        }];
        yield 'the upload is another' => ['not the ones you reviewed', function (string $name, ThemeReview $r): void {
            $dir = $this->container()->get(ThemeUploads::class)->dir((string) $r->upload, self::ADA);
            file_put_contents($dir . '/templates/a.twig', 'b');
        }];
        yield 'the review is gone' => ['already used', function (string $name, ThemeReview $r): void {
            unlink($this->fileOf($r));
        }];
    }

    /** Lost before the record is written, so there is none. */
    public function testALostLockWritesNothing(): void
    {
        $name = $this->free();
        $review = $this->review($name);
        $changes = $this->services()->changes(lock: new HeldThemeLock(0));
        try {
            $changes->install($review->token, self::ADA, false);
            self::fail('it went on');
        } catch (ThemeChangeLockLost) {
            $this->assertNothingIsInstalled($name);
        }
        self::assertSame($name, $this->install($review)->name, 'and it can be confirmed again');
    }

    /** Install has no way around the lock. */
    public function testWithoutTheLockNothingIsInstalled(): void
    {
        $name = $this->free();
        $review = $this->review($name);
        foreach ([new ThemeChangeLockUnavailable(), new ThemeChangeBusy()] as $why) {
            $lock = $this->createStub(ThemeChangeLock::class);
            $lock->method('exclusive')->willThrowException($why);
            try {
                $this->services()->changes(lock: $lock)->install($review->token, self::ADA, false);
                self::fail('it went on');
            } catch (\RuntimeException $e) {
                self::assertSame($why, $e);
            }
            $this->assertNothingIsInstalled($name);
            self::assertSame([], $this->copies());
        }
    }

    /** What comes after the change cannot undo it, nor say that it failed. */
    public function testAFailureAfterwardsLeavesTheThemeInstalled(): void
    {
        $name = $this->free();
        $this->choose($name);
        $log = new class extends AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = "{$level}: {$message}";
            }
        };
        $changes = $this->services()->changes(logger: $log, step: static function (string $at): void {
            if (in_array($at, ['used', 'told', 'noted'], true)) {
                throw new \LogicException("{$at} failed");
            }
        });
        $review = $this->review($name);
        $theme = $changes->install($review->token, self::ADA, true);

        self::assertEquals($theme, $this->container()->get(ThemeResolver::class)->resolve($name));
        self::assertNull($this->services()->reviews()->find($review->token, self::ADA, 'install'));
        self::assertCount(3, $log->lines);
        self::assertStringStartsWith("error: [Thallo] The theme {$name} was installed, but", $log->lines[0]);
    }

    /** A command that was run as root first leaves such folders. */
    #[DataProvider('folders')]
    public function testAFolderOfAnotherUserIsNamed(string $folder, string $advice): void
    {
        $name = $this->free();
        $review = $this->review($name);
        $dir = $this->themesDir() . '/' . $folder;
        is_dir($dir) || mkdir($dir);
        chmod($dir, 0555);
        if (is_writable($dir)) {
            self::markTestSkipped('This user is not held back by file permissions.');
        }
        try {
            $e = $this->refusal(ThemeChangeRefused::UNWRITABLE, fn () => $this->install($review));
        } finally {
            chmod($dir, 0755);
        }
        self::assertStringContainsString("\"themes/{$folder}\"", $e->getMessage());
        self::assertStringContainsString($advice, $e->getMessage());
        self::assertStringNotContainsString($this->themesDir(), $e->getMessage());
        $me = posix_getpwuid(posix_geteuid())['name'] ?? '';
        self::assertStringContainsString("\"{$me}\"", $e->getMessage(), 'whose it is');
        $this->assertNothingIsInstalled($name);
        self::assertSame($name, $this->install($review)->name);
    }

    /** @return iterable<string, array{string, string}> */
    public static function folders(): iterable
    {
        yield 'for what waits' => ['.incoming-' . posix_geteuid(), 'delete it'];
        yield 'for what is installed' => ['.installed', 'has to stay'];
    }

    /** An error of the disk at any step before the record leaves the site as it was. */
    #[DataProvider('stepsBefore')]
    public function testAFailureAtAnyStepBeforeTheRecordLeavesNothing(string $step): void
    {
        $name = $this->free();
        $review = $this->review($name);
        $changes = $this->services()->changes(static function (string $at) use ($step): void {
            if ($at === $step) {
                throw new \RuntimeException('No space left on device');
            }
        });
        try {
            $changes->install($review->token, self::ADA, false);
            self::fail('it went on');
        } catch (\RuntimeException) {
            $this->assertNothingIsInstalled($name);
            self::assertDirectoryDoesNotExist("{$this->themesDir()}/.installed/{$name}");
            self::assertSame([], $this->copies());
        }
        self::assertSame($name, $this->install($review)->name);
    }

    /** @return iterable<string, array{string}> */
    public static function stepsBefore(): iterable
    {
        foreach (['copied', 'locked', 'cleaned', 'checked', 'leased', 'placed'] as $step) {
            yield $step => [$step];
        }
    }

    /**
     * @param array<string,string> $files
     * @param array<string,mixed> $json
     */
    private function review(string $name, array $files = [], array $json = []): ThemeReview
    {
        return $this->services()->reviews()->install($this->upload($files, $json), self::ADA, $name);
    }

    private function install(ThemeReview $review, bool $live = false): ResolvedTheme
    {
        return $this->services()->changes()->install($review->token, self::ADA, $live);
    }

    private function isWaiting(string $upload): bool
    {
        return $this->container()->get(ThemeUploads::class)->dir($upload, self::ADA) !== null;
    }

    private function assertNothingIsInstalled(string $name): void
    {
        $this->nextRequest();
        self::assertNull($this->container()->get(ThemeResolver::class)->resolve($name));
        self::assertNull((new ThemeRecords($this->themesDir()))->read($name));
        self::assertArrayNotHasKey($name, $this->cards());
        self::assertSame([], glob("{$this->themesDir()}/.installed/{$name}/*") ?: []);
    }

    /** @return array<string,array<string,mixed>> */
    private function cards(): array
    {
        $cards = [];
        foreach ($this->container()->get(ThemeGallery::class)->cards() as $card) {
            $cards[$card->toArray()['name']] = $card->toArray();
        }
        return $cards;
    }
}
