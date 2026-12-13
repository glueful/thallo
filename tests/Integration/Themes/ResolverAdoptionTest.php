<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Glueful\Application;
use Glueful\Cache\CacheStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Settings\ThemeSettingProvider;
use Thallo\Contracts\Style\StyleArtifactCompiler;
use Thallo\Core\Content\Preview\PreviewMinter;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Setup\Doctor\Check;
use Thallo\Core\Setup\Doctor\Doctor;
use Thallo\Core\Tests\Integration\Seo\Concerns\SeedsPublishedContent;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\ActiveThemeSource;
use Thallo\Render\Console\ThemeCheckCommand;
use Thallo\Render\Console\ThemeCloneCommand;
use Thallo\Render\Http\Controllers\TemplatesAdminController;
use Thallo\Render\Templates\TemplateCatalog;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeCard;
use Thallo\Render\Themes\ThemeChangeRefused;
use Thallo\Render\Themes\ThemeChanges;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\Themes\ThemeReviews;

/**
 * Whatever shows, serves, lists, copies or checks a theme finds one that only a record names, and one
 * that has no record as it always did.
 */
final class ResolverAdoptionTest extends AppTestCase
{
    use InstalledThemes;
    use SeedsPublishedContent;

    private const PNG = "\x89PNG\r\n\x1a\n";

    protected function tearDown(): void
    {
        $this->removeInstalledThemes();
        $this->container()->get(SettingsStore::class)->clearCache();
        $this->container()->get(CacheStore::class)->deletePattern('render:*');
        self::resetSharedRepositoryConnection();
        self::restoreSharedPermissionProvider();
        parent::tearDown();
    }

    public function testItHasACardAScreenshotAndAPreview(): void
    {
        $theme = $this->installed(
            ['screenshot.png' => self::PNG, 'assets/a.css' => 'a{}', 'templates/index.twig' => 'previewed'],
            ['title' => 'Aurora'],
        );
        $this->seedBilingualPublishedEntry();
        $app = new Application($this->appContext());

        $card = $this->card($theme->name);
        self::assertSame('Aurora', $card['title']);
        $shot = self::ask($app, (string) $card['screenshot_url']);
        self::assertSame([200, self::PNG], [$shot->getStatusCode(), $shot->getContent()]);

        self::assertTrue($this->container()->get(PreviewThemeValidator::class)->isValidTheme($theme->name));
        $entry = (string) $this->connection()->table('entries')->first()['uuid'];
        $token = $this->container()->get(PreviewMinter::class)->mint($entry, 'en', null, $theme->name);
        $page = self::ask($app, '/', ['thallo_preview' => $token]);
        self::assertStringContainsString('previewed', (string) $page->getContent());
        $asset = self::ask($app, "/_thallo/preview-assets/{$token}/a.css");
        self::assertInstanceOf(BinaryFileResponse::class, $asset);
        self::assertSame($this->versionDir($theme) . '/assets/a.css', $asset->getFile()->getPathname());
    }

    public function testItRendersItsOwnTemplatesAndAssets(): void
    {
        $theme = $this->installed([
            'templates/index.twig' => "its home {{ asset('a.css') }}",
            'assets/a.css' => 'a{}',
        ]);
        foreach ([['theme' => $theme->name], ['theme' => "./{$theme->name}"]] as $config) {
            $app = new Application(self::bootAppWithConfigOverride('render', $config));
            $page = self::ask($app, '/');
            self::assertSame(200, $page->getStatusCode());
            self::assertStringContainsString(
                "its home /theme-assets/~{$theme->name}/{$theme->revision}/a.css?t=",
                (string) $page->getContent(),
            );
            self::assertSame('a{}', self::ask($app, '/theme-assets/a.css')->getContent());
        }

        $this->container()->get(SettingsStore::class)->putMany(['theme' => $theme->name]);
        $context = self::bootAppWithConfigOverride('render', ['theme' => 'default']);
        self::assertStringContainsString('its home', (string) self::ask(new Application($context), '/')->getContent());
        $compiler = $context->getContainer()->get(StyleArtifactCompiler::class);
        self::assertSame($compiler->compile(), $compiler->compile($theme->name));
    }

    public function testTheEditorListsItsFiles(): void
    {
        $theme = $this->installed(['templates/only-here.twig' => 'mine', 'assets/a.css' => 'a{}']);
        $catalog = $this->container()->get(TemplateCatalog::class);

        self::assertSame('theme', array_column($catalog->list($theme->name), 'origin', 'path')['only-here.twig'] ?? '');
        self::assertSame(['source' => 'mine', 'origin' => 'theme'], $catalog->readFile($theme->name, 'only-here.twig'));
        $readOnly = array_column($catalog->listReadOnly($theme->name), 'origin', 'path');
        self::assertSame(['theme', 'theme'], [$readOnly['assets/a.css'] ?? '', $readOnly['theme.json']]);
        self::assertSame(
            ['source' => 'a{}', 'origin' => 'theme'],
            $catalog->readReadOnlyFile($theme->name, 'assets/a.css'),
        );
    }

    public function testDuplicateCanCopyIt(): void
    {
        $theme = $this->installed(['templates/only-here.twig' => 'mine']);
        $copy = $theme->name . 'copy';
        $this->themeDirs[] = $this->themeDir($copy);

        self::assertSame(0, $this->clone($copy, $theme->name));
        self::assertStringEqualsFile($this->themeDir($copy) . '/templates/only-here.twig', 'mine');
        $said = json_decode((string) file_get_contents($this->themeDir($copy) . '/theme.json'), true);
        self::assertSame("A copy of the {$theme->name} theme.", $said['description']);
    }

    /** The site is set to a theme it does not have, and the owner makes it: the answer lists it. */
    #[DataProvider('waysToChooseATheme')]
    public function testAThemeMadeUnderTheMissingNameTheSiteIsSetToIsListedAtOnce(bool $isStored): void
    {
        $name = 'made' . bin2hex(random_bytes(4));
        $this->themeDirs[] = $this->themeDir($name);
        if ($isStored) {
            $this->container()->get(SettingsStore::class)->putMany(['theme' => $name]);
        }
        $container = self::bootAppWithConfigOverride('render', ['theme' => $isStored ? 'default' : $name])
            ->getContainer();
        self::assertSame('default', $container->get(ThemeLocator::class)->activePaths()['name']);

        $review = $container->get(ThemeReviews::class)->duplicate('default', 'ada', $name);
        try {
            $container->get(ThemeChanges::class)->duplicate($review->token, 'ada', false);
            self::fail('nobody makes a theme live by giving it a name');
        } catch (ThemeChangeRefused) {
            self::assertDirectoryDoesNotExist($this->themeDir($name));
        }
        $container->get(ThemeChanges::class)->duplicate($review->token, 'ada', true);
        $answer = $container->get(TemplatesAdminController::class)->index(Request::create('/x'));
        $data = json_decode((string) $answer->getContent(), true)['data'];
        self::assertSame($name, $data['theme']);
        self::assertContains($name, $data['themes']);
    }

    /** @return array<string,array{bool}> */
    public static function waysToChooseATheme(): array
    {
        return ['RENDER_THEME' => [false], 'the stored choice' => [true]];
    }

    /** The folder would be hidden by the record. A deleted theme's is cleared away first. */
    public function testACopyIsNotMadeUnderANameThatHasARecord(): void
    {
        $theme = $this->installed();
        $this->nextRequest();
        self::assertSame(1, $this->clone($theme->name), 'it would make a folder nobody sees');
        self::assertDirectoryDoesNotExist($this->themeDir($theme->name));

        $this->record($theme->markDeleted());
        $this->nextRequest();
        $this->themeDirs[] = $this->themeDir($theme->name);
        self::assertSame(0, $this->clone($theme->name));
        $this->nextRequest();
        $resolved = $this->container()->get(ThemeResolver::class)->resolve($theme->name);
        self::assertSame($this->themeDir($theme->name), $resolved?->dir, 'the copy is seen');
    }

    /** With the command, as an owner does. */
    private function clone(string $name, string $from = 'default'): int
    {
        return (new CommandTester($this->container()->get(ThemeCloneCommand::class)))
            ->execute(['name' => $name, '--from' => $from], ['interactive' => false]);
    }

    public function testTheDoctorFindsIt(): void
    {
        $theme = $this->installed();
        $command = [$this->container()->get(ThemeCheckCommand::class), $theme->name];
        self::assertSame([Check::OK, 0], [$this->doctor($theme->name)->status, $this->check(...$command)[0]]);

        $this->record($theme->markDeleted());
        $this->nextRequest();
        $row = $this->doctor($theme->name);
        self::assertSame(Check::FAIL, $row->status);
        self::assertStringContainsString("has no theme.json at themes/{$theme->name}/theme.json", $row->message);
        self::assertSame(1, $this->check(...$command)[0]);
    }

    /** One theme cannot be used: the others are there, and what looks at that one says why. */
    public function testABrokenRecordTakesOnlyItsOwnThemeAway(): void
    {
        $good = $this->installed()->name;
        $theme = $this->installed(['templates/index.twig' => 'never shown']);
        $file = "{$this->themesDir()}/.installed/{$theme->name}.json";
        file_put_contents($file, '{');
        // A hand-copied folder its record had hidden is not served in its place.
        $this->put($theme->name, 'theme.json', '{}');
        $this->themeDirs[] = $this->themeDir($theme->name);

        $names = array_column($this->cards(), 'name');
        self::assertContains($good, $names);
        self::assertNotContains($theme->name, $names);
        self::assertNull($this->container()->get(ThemeGallery::class)->card($theme->name));

        $row = $this->doctor($theme->name);
        self::assertSame(Check::FAIL, $row->status);
        self::assertStringContainsString($file, $row->message);
        self::assertSame(Check::WARN, $this->doctor('default', $theme->name, 'theme-fallback')->status);
        [$exit, $said] = $this->check($this->container()->get(ThemeCheckCommand::class), $theme->name);
        self::assertSame(1, $exit);
        self::assertStringContainsString(' is broken: ', $said);

        $this->assertTheSiteFallsBack($theme->name, $file);
    }

    public function testACurrentVersionThatIsNotOnDiskFallsBackAndTheLogSaysWhy(): void
    {
        $theme = $this->installed();
        exec('rm -rf ' . escapeshellarg($this->versionDir($theme)));
        $this->assertTheSiteFallsBack($theme->name, 'which is not on disk');
    }

    public function testAnUnusableRecordsFolderLeavesTheShippedTheme(): void
    {
        $copied = $this->theme();
        self::assertDirectoryDoesNotExist($this->themesDir() . '/.installed');
        touch($this->themesDir() . '/.installed');
        try {
            $this->nextRequest();
            self::assertSame(['default'], array_column($this->cards(), 'name'));
            $this->assertTheSiteFallsBack($copied, $this->themesDir() . '/.installed');
            self::assertSame(Check::FAIL, $this->doctor($copied)->status);
        } finally {
            unlink($this->themesDir() . '/.installed');
        }
    }

    /** RENDER_THEME itself is as loud about its record as it is about its theme.json. */
    public function testRenderThemeWithABrokenRecordIsLoud(): void
    {
        $theme = $this->installed();
        file_put_contents("{$this->themesDir()}/.installed/{$theme->name}.json", '{');
        $this->expectException(ThemeConfigError::class);
        $this->expectExceptionMessage('is broken');
        new ThemeLocator($theme->name, $this->themesDir());
    }

    /** What was saved for a hand-copied theme was saved under the folder's own spelling. */
    public function testAThemeWithACapitalKeepsItsNameAndItsOverridesOnceItHasARecord(): void
    {
        $name = 'Birch' . bin2hex(random_bytes(4));
        $this->themeDirs[] = $this->themeDir($name);
        $this->put($name, 'templates/index.twig', 'copied');
        \Thallo\Core\Tests\Support\ThemeFixture::write($this->themeDir($name), $name);
        $this->container()->get(SettingsStore::class)->putMany(['theme' => $name]);
        $this->container()->get(TemplateRepository::class)->save($name, 'index.twig', 'the saved override', null);

        $first = ThemeRecord::installed(strtolower($name), ThemeRecord::FOLDER);
        $replaced = $first->replacedBy($this->version($name, ['templates/index.twig' => 'replaced']));
        foreach ([null, $first, $replaced, $replaced->restored()] as $record) {
            if ($record !== null) {
                $this->record($record);
            }
            $this->nextRequest();
            self::assertContains($name, array_column($this->cards(), 'name'));
            $context = self::bootAppWithConfigOverride('render', ['theme' => 'default']);
            self::assertSame($name, $context->getContainer()->get(ThemeLocator::class)->activePaths()['name']);
            self::assertStringContainsString(
                'the saved override',
                (string) self::ask(new Application($context), '/')->getContent(),
            );
        }
    }

    /** Where each place that turned a name into a folder by itself now asks. */
    public function testNoSourceFileBuildsAThemesPathItself(): void
    {
        $root = $this->appContext()->getBasePath();
        $mayBuild = [
            // The one place.
            'packages/thallo-render/src/Themes/Store/ThemeResolver.php',
            'packages/thallo-render/src/Themes/Store/ThemeRecords.php',
            // Makes the folder of a new theme.
            'packages/thallo-render/src/Templates/ThemeCloner.php',
            // Where uploads, copies and reviews wait: none of them is a theme, and the resolver opens none.
            'packages/thallo-render/src/Themes/Store/ThemeIncoming.php',
            // Removes versions that no record names, which the resolver cannot find. It serves nothing.
            'packages/thallo-render/src/Themes/Store/ThemeCleanup.php',
            // Says which folder is the one that was deleted, which the resolver gives nobody.
            'packages/thallo-render/src/Themes/Store/DeletedFolder.php',
            // Looks at what is in every folder there, for links, and serves nothing.
            'packages/thallo-render/src/Themes/Store/ThemeLinks.php',
            // Puts a copy in its place as themes/{name}, where there is nothing to resolve yet.
            'packages/thallo-render/src/Themes/ThemeChanges.php',
            // Says which of the folders cannot be written to.
            'packages/thallo-render/src/Themes/ThemeChangeRefused.php',
            // Says which record cannot be read.
            'packages/thallo-render/src/Themes/ThemeReviewFacts.php',
        ];
        $found = [];
        $dirs = [...(glob($root . '/packages/*/src') ?: []), $root . '/core/src'];
        foreach ($dirs as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir)) as $file) {
                $path = substr((string) $file, strlen($root) + 1);
                if (!str_ends_with($path, '.php') || in_array($path, $mayBuild, true)) {
                    continue;
                }
                $code = php_strip_whitespace((string) $file);
                // /themes/ with a name after it, or a themes folder it was given with one; a pack's
                // own default theme is no site's, and the admin API's addresses are no folders.
                $builds = preg_match(
                    '~(?<!/admin/render)/themes/(?!default)|[tT]hemesDir(?:, \'/\'|\))* ?\. ?[\'"]/(?!default)~',
                    $code,
                );
                if ($builds === 1 || str_contains($code, '/.installed') || str_contains($code, '/.incoming')) {
                    $found[] = $path;
                }
            }
        }
        sort($found);
        self::assertSame([], $found);
    }

    private function assertTheSiteFallsBack(string $theme, string $why): void
    {
        $this->nextRequest();
        self::assertFalse($this->container()->get(PreviewThemeValidator::class)->isValidTheme($theme));
        $settings = $this->createStub(ThemeSettingProvider::class);
        $settings->method('themeOverride')->willReturn($theme);
        $log = new class extends AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = "{$level}: {$message}";
            }
        };
        $source = new ActiveThemeSource(
            $settings,
            $this->container()->get(PreviewThemeValidator::class),
            'default',
            $log,
            $this->container()->get(ThemeResolver::class),
        );
        self::assertSame('default', $source->name());
        self::assertCount(1, $log->lines);
        self::assertStringContainsString("Stored theme '{$theme}' is no longer valid", $log->lines[0]);
        self::assertStringContainsString($why, $log->lines[0]);

        $this->container()->get(SettingsStore::class)->putMany(['theme' => $theme]);
        $app = new Application(self::bootAppWithConfigOverride('render', ['theme' => 'default']));
        self::assertSame(200, self::ask($app, '/')->getStatusCode());
    }

    /** @return list<array<string,mixed>> */
    private function cards(): array
    {
        return array_map(
            static fn (ThemeCard $card): array => $card->toArray(),
            $this->container()->get(ThemeGallery::class)->cards(),
        );
    }

    /** @return array<string,mixed> */
    private function card(string $name): array
    {
        $cards = array_column($this->cards(), null, 'name');
        self::assertArrayHasKey($name, $cards);
        return $cards[$name];
    }

    private function doctor(string $chosen, string $envTheme = 'default', string $row = 'theme-vocabulary'): Check
    {
        $doctor = new Doctor(
            $this->appContext()->getBasePath(),
            '8.3.0',
            ['pdo_pgsql'],
            storedTheme: $chosen,
            environment: static fn (string $key): ?string => $key === 'RENDER_THEME' ? $envTheme : null,
        );
        foreach ($doctor->preflight() as $check) {
            if ($check->name === $row) {
                return $check;
            }
        }
        self::fail("there is no {$row} row");
    }

    /** @return array{int, string} the exit code and what it printed */
    private function check(ThemeCheckCommand $command, string $theme): array
    {
        $tester = new CommandTester($command);
        return [$tester->execute(['name' => $theme]), (string) preg_replace('/\s+/', ' ', $tester->getDisplay())];
    }
}
