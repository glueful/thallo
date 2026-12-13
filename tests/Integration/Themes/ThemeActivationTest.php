<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Events\EventService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Settings\ThemeChanged;
use Thallo\Contracts\Style\StyleArtifactCompiler;
use Thallo\Contracts\Themes\ThemeActivationCheck;
use Thallo\Contracts\Themes\ThemeChangeLock;
use Thallo\Contracts\Themes\ThemeChangeLockUnavailable;
use Thallo\Core\Content\Palette\PaletteFence;
use Thallo\Core\Content\Palette\PaletteMutations;
use Thallo\Core\Http\Controllers\GeneralSettingsController;
use Thallo\Core\Http\DTOs\UpdateGeneralSettingsData;
use Thallo\Core\Settings\GeneralSettings;
use Thallo\Core\Settings\PaletteSettings;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\ChildProcess;
use Thallo\Core\Tests\Support\ChildProcesses;
use Thallo\Render\Http\Controllers\TemplatesAdminController;
use Thallo\Render\Templates\TemplateCatalog;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeGallery;
use Thallo\Render\Themes\ThemeLock;

/** Choosing a theme with what was edited for it in the Theme editor, and the lock both sides take. */
final class ThemeActivationTest extends AppTestCase
{
    use ChildProcesses;
    use InstalledThemes;

    private const NEEDS_GONE = "{% include 'partials/gone.twig' %}";
    private const BUSY = 'Another theme change is running. Try again in a moment.';

    /** @var list<ChildProcess> */
    private array $children = [];

    protected function tearDown(): void
    {
        foreach ($this->children as $child) {
            $child->kill();
        }
        $this->removeInstalledThemes();
        self::resetSharedRepositoryConnection();
        $this->container()->get(SettingsStore::class)->clearCache();
        parent::tearDown();
    }

    public function testChoosingAThemeWithAConflictIsRefusedAndSavesNothingElse(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);
        $before = $this->stored();

        $answer = $this->save(theme: $theme, site_name: 'New name', theme_dark_base: 'zinc', theme_accent: 'violet');

        self::assertSame(422, $answer->getStatusCode());
        $said = "The theme \"{$theme}\" does not work with changes saved for it in the Theme editor: "
            . '"entry/page.twig" (line 1) needs "partials/gone.twig", which the theme does not have.'
            . ' Correct or remove them there, then save again.';
        $body = self::json($answer);
        self::assertSame(['theme' => $said], $body['error']['details']);
        self::assertSame($said, $body['message'], 'what the admin shows of a refusal');
        self::assertSame($before, $this->stored());
    }

    public function testALongListOfConflictsIsCut(): void
    {
        $theme = $this->theme();
        foreach (range(1, 7) as $n) {
            $this->edit($theme, "entry/page{$n}.twig", self::NEEDS_GONE);
        }

        $said = self::json($this->save(theme: $theme))['message'];
        self::assertStringContainsString('"entry/page5.twig"', $said);
        self::assertStringNotContainsString('"entry/page6.twig"', $said);
        self::assertStringContainsString('; and 2 more.', $said);
    }

    /** The whole way, as the admin goes it: RENDER_THEME has the fault, and the choice hid it. */
    public function testClearingTheChoiceChecksRenderTheme(): void
    {
        $fallback = $this->theme();
        $this->edit($fallback, 'entry/page.twig', self::NEEDS_GONE);
        $this->choose('default');
        $container = self::bootAppWithConfigOverride('render', ['theme' => $fallback])->getContainer();
        $controller = $container->get(GeneralSettingsController::class);

        $answer = $controller->update(new UpdateGeneralSettingsData(theme: ''));
        self::assertSame(422, $answer->getStatusCode());
        self::assertStringContainsString("The theme \"{$fallback}\" does not work", self::json($answer)['message']);
        self::assertSame('default', $this->choice());

        (new TemplateRepository($this->connection()))->deactivate($fallback, 'entry/page.twig');
        self::assertSame(200, $controller->update(new UpdateGeneralSettingsData(theme: ''))->getStatusCode());
        self::assertNull($this->choice());
    }

    public function testSavingWithTheThemeUnchangedIgnoresAnOldConflict(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);
        $this->choose($theme);

        self::assertSame(200, $this->save(theme: $theme, site_name: 'New name')->getStatusCode());
        self::assertSame(['site_name' => 'New name', 'theme' => $theme], $this->stored());

        // The page shows RENDER_THEME until something is chosen, and sends it back: the same theme.
        $this->choose(null);
        $this->edit('default', 'entry/page.twig', self::NEEDS_GONE);
        self::assertSame(200, $this->save(theme: 'default')->getStatusCode());
        self::assertSame('default', $this->choice());
    }

    /** The Appearance page sends the theme it shows with every save, working or not. */
    public function testAThemeThatStoppedWorkingDoesNotStopTheOtherSettings(): void
    {
        $broken = $this->theme([], ['settings' => ['sidebar' => true]]);
        $this->choose($broken);
        self::assertSame(200, $this->save(theme: $broken, site_name: 'One')->getStatusCode());
        self::assertSame(['site_name' => 'One', 'theme' => $broken], $this->stored());

        $this->choose(null);
        foreach (['no-such-theme', '../no-such-folder'] as $renderTheme) {
            $container = self::bootAppWithConfigOverride('render', ['theme' => $renderTheme])->getContainer();
            $answer = $container->get(GeneralSettingsController::class)
                ->update(new UpdateGeneralSettingsData(theme: $renderTheme, site_name: 'Two'));
            self::assertSame(200, $answer->getStatusCode(), $renderTheme);
            self::assertSame(['site_name' => 'Two'], $this->stored(), 'and it is not made the choice');
        }

        // Choosing one is refused, as ever.
        $this->choose('default');
        self::assertSame(['theme' => 'unknown theme'], self::json($this->save(theme: $broken))['error']['details']);
    }

    public function testFixingTheOverrideLetsItThrough(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);
        self::assertSame(422, $this->save(theme: $theme)->getStatusCode());

        $this->edit($theme, 'partials/gone.twig', 'here it is');
        self::assertSame(200, $this->save(theme: $theme)->getStatusCode());
        self::assertSame($theme, $this->choice());
    }

    public function testADeactivatedOverrideDoesNotCount(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);
        (new TemplateRepository($this->connection()))->deactivate($theme, 'entry/page.twig');

        self::assertSame(200, $this->save(theme: $theme)->getStatusCode());
    }

    /** The same theme, and another set of edits. */
    public function testAChoiceThatChangesOnlyItsCapitalsIsChecked(): void
    {
        $theme = $this->installed()->name;
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);
        $this->choose(strtoupper($theme));

        self::assertSame(422, $this->save(theme: $theme)->getStatusCode());
        $this->choose($theme);
        self::assertSame(200, $this->save(theme: strtoupper($theme))->getStatusCode());
    }

    /** What the rest of the request, and whoever hears of the change, reads. */
    public function testTheNewThemeIsWhatTheRequestReadsAfterIt(): void
    {
        $theme = $this->theme();
        $container = self::bootAppWithConfigOverride('render', ['theme' => 'default'])->getContainer();
        $locator = $container->get(ThemeLocator::class);
        self::assertSame('default', $locator->activePaths()['name']);
        $heard = [];
        $container->get(EventService::class)->addListener(
            ThemeChanged::class,
            static function (ThemeChanged $event) use (&$heard, $locator): void {
                $heard[] = [$event->theme, $locator->activePaths()['name']];
            },
        );
        $controller = $container->get(GeneralSettingsController::class);

        $answer = $controller->update(new UpdateGeneralSettingsData(theme: $theme));
        self::assertSame($theme, self::json($answer)['data']['settings']['theme']);
        self::assertSame([[$theme, $theme]], $heard);
        $controller->update(new UpdateGeneralSettingsData(theme: $theme));
        self::assertCount(1, $heard, 'nothing changed');
    }

    public function testABusyLockIsA409(): void
    {
        $theme = $this->theme();
        $this->lock(2.0)->exclusive(function () use ($theme): void {
            $answer = $this->save(theme: $theme, site_name: 'New name');
            self::assertSame([409, self::BUSY], [$answer->getStatusCode(), self::json($answer)['message']]);
            self::assertSame([], $this->stored());

            // A save that chooses no other theme has nothing to wait for.
            self::assertSame(200, $this->save(site_name: 'New name')->getStatusCode());
            $this->choose($theme);
            self::assertSame(200, $this->save(theme: $theme, site_name: 'Newer name')->getStatusCode());
        });
    }

    /** Another request chose the same theme during the wait, so this one changes nothing. */
    public function testTheChoiceIsReadAgainOnceItsTurnComes(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);
        $meanwhile = new class (fn () => $this->choose($theme)) implements ThemeChangeLock {
            public function __construct(private readonly \Closure $first)
            {
            }

            public function exclusive(callable $work): mixed
            {
                ($this->first)();
                return $work();
            }

            public function shared(callable $work): mixed
            {
                throw new \LogicException();
            }

            public function assertHeld(): void
            {
                throw new \LogicException();
            }
        };

        self::assertSame(200, $this->save(lock: $meanwhile, theme: $theme)->getStatusCode());
    }

    public function testAnOverrideSaveWaitsForAThemeChange(): void
    {
        $theme = $this->theme();
        $this->answersAfterAThemeChange('save', $theme, fn (): ?string => $this->source($theme, 'index.twig'));
        self::assertSame('saved by the child', $this->source($theme, 'index.twig'));
    }

    public function testRemovingAnOverrideWaitsForAThemeChange(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'index.twig', 'still here');
        $this->answersAfterAThemeChange('delete', $theme, fn (): ?string => $this->source($theme, 'index.twig'));
        self::assertNull($this->source($theme, 'index.twig'));
    }

    /** Had it not waited, it would have found the edit that is being removed, and refused. */
    public function testTheOverrideCheckWaitsForARemoval(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);
        $this->child('removing', $theme, 'entry/page.twig', '600')->waitFor('held');

        self::assertSame(200, $this->save(lock: $this->lock(8.0), theme: $theme)->getStatusCode());
        self::assertNull($this->source($theme, 'entry/page.twig'));
    }

    /** Each of the admin's ways to change an edit, and nothing else in Thallo changes one. */
    public function testEveryOverrideWriterTakesTheLock(): void
    {
        $base = $this->appContext()->getBasePath();
        $named = [];
        $callers = [];
        $dirs = glob("{$base}/packages/*/{src,migrations,routes}", GLOB_BRACE) ?: [];
        foreach ([...$dirs, "{$base}/core", "{$base}/database"] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $path = substr($file->getPathname(), strlen($base) + 1);
                $code = (string) file_get_contents($file->getPathname());
                foreach (token_get_all($code) as $token) {
                    $isText = in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true);
                    if ($isText && preg_match('/\brender_template(s|_versions)\b/', $token[1]) === 1) {
                        $named[$path] = true;
                    }
                }
                $calls = preg_match_all('/->(?:save|deactivate)\(/', $code);
                if (str_contains($code, 'TemplateRepository') && $calls > 0) {
                    $callers[$path] = $calls;
                }
            }
        }
        // Whatever names the tables could write them. A new one here takes the lock, or only reads.
        self::assertEqualsCanonicalizing([
            'packages/thallo-render/migrations/001_CreateRenderTemplatesTable.php',
            'packages/thallo-render/migrations/002_CreateRenderTemplateVersionsTable.php',
            'packages/thallo-render/src/Schema/RenderSchemaVerifier.php', // whether they are there
            'packages/thallo-render/src/Templates/TemplateRepository.php', // whose callers are below
            'packages/thallo-render/src/Themes/OverrideSwitch.php', // only where ThemeCleanup holds the lock
            'packages/thallo-render/src/Themes/ThemeUsage.php', // reads
            // For turning workspaces on, and for deleting one with all it has.
            'packages/thallo-tenancy/src/ThalloTenantTables.php',
        ], array_keys($named));
        self::assertSame(
            ['packages/thallo-render/src/Http/Controllers/TemplatesAdminController.php' => 3],
            $callers,
        );

        $theme = $this->theme();
        $this->edit($theme, 'index.twig', 'first');
        $version = (new TemplateRepository($this->connection()))->versions($theme, 'index.twig')[0]['uuid'];
        $this->edit($theme, 'index.twig', 'second');
        $api = $this->editor($this->lock(0.2));
        $this->lock(2.0)->exclusive(function () use ($api, $theme, $version): void {
            $answers = [
                $api->save(self::request($theme, 'third'), 'index.twig'),
                $api->restore(self::request($theme), 'index.twig', $version),
                $api->delete(self::request($theme), 'index.twig'),
            ];
            foreach ($answers as $answer) {
                self::assertSame([409, self::BUSY], [$answer->getStatusCode(), self::json($answer)['message']]);
            }
            self::assertSame('second', $this->source($theme, 'index.twig'));
        });
        self::assertSame(200, $api->restore(self::request($theme), 'index.twig', $version)->getStatusCode());
        self::assertSame('first', $this->source($theme, 'index.twig'));
    }

    /** It is asked for before the wait, and the theme may be deleted during it. */
    public function testAnEditOfAThemeThatWentAwayMeanwhileIsNotSaved(): void
    {
        $theme = $this->installed();
        $themes = $this->container()->get(ThemeResolver::class);
        self::assertNotNull($themes->resolve($theme->name));
        $this->record($theme->markDeleted());

        $answer = $this->editor($this->lock(0.2))->save(self::request($theme->name, 'too late'), 'index.twig');
        self::assertSame(404, $answer->getStatusCode());
        self::assertNull($this->source($theme->name, 'index.twig'));
    }

    /** One connection more is more than the database may allow, and these saves worked without it. */
    public function testWithNoConnectionForTheLockTheSavesGoOn(): void
    {
        $lock = new class implements ThemeChangeLock {
            public function exclusive(callable $work): mixed
            {
                throw new ThemeChangeLockUnavailable();
            }

            public function shared(callable $work): mixed
            {
                throw new ThemeChangeLockUnavailable();
            }

            public function assertHeld(): void
            {
                throw new \LogicException();
            }
        };
        $theme = $this->theme();
        $api = $this->editor($lock);

        self::assertSame(200, $api->save(self::request($theme, self::NEEDS_GONE), 'index.twig')->getStatusCode());
        self::assertSame(self::NEEDS_GONE, $this->source($theme, 'index.twig'));
        self::assertSame(422, $this->save(lock: $lock, theme: $theme)->getStatusCode(), 'it is still checked');
        self::assertSame(200, $api->delete(self::request($theme), 'index.twig')->getStatusCode());
        self::assertSame(200, $this->save(lock: $lock, theme: $theme)->getStatusCode());
        self::assertSame($theme, $this->choice());
    }

    /** @param callable(): mixed $read what the child is about to change */
    private function answersAfterAThemeChange(string $mode, string $theme, callable $read): void
    {
        $child = $this->child($mode, $theme, 'index.twig');
        $child->waitFor('ready');
        $before = $read();
        $this->lock(2.0)->exclusive(static function () use ($child, $read, $before): void {
            $child->signal('go');
            $child->waitFor('asking');
            usleep(500_000);
            self::assertSame($before, $read(), 'it did not wait');
            self::assertFalse($child->isFinished(), 'it did not wait');
        });
        $child->waitFor('200');
    }

    private function child(string ...$args): ChildProcess
    {
        return $this->children[] = $this->startChild('theme_edit_child.php', array_values($args));
    }

    private function lock(float $wait): ThemeLock
    {
        return new ThemeLock($this->connection(), $this->container()->get(ThemeResolver::class), null, $wait);
    }

    /** A save of these settings, as the container's controller does it but for the wait. */
    private function save(?ThemeChangeLock $lock = null, mixed ...$settings): Response
    {
        $from = $this->container();
        $controller = new GeneralSettingsController(
            $from->get(GeneralSettings::class),
            $from->get(ApplicationContext::class),
            themeValidator: $from->get(PreviewThemeValidator::class),
            events: $from->get(EventService::class),
            styleCompiler: $from->get(StyleArtifactCompiler::class),
            palette: $from->get(PaletteSettings::class),
            paletteMutations: $from->get(PaletteMutations::class),
            paletteFence: $from->get(PaletteFence::class),
            themeLock: $lock ?? $this->lock(0.2),
            themeActivation: $from->get(ThemeActivationCheck::class),
        );
        return $controller->update(new UpdateGeneralSettingsData(...$settings));
    }

    private function editor(ThemeChangeLock $lock): TemplatesAdminController
    {
        $from = $this->container();
        return new TemplatesAdminController(
            $from->get(TemplateRepository::class),
            $from->get(TemplateLinter::class),
            $from->get(TemplateCatalog::class),
            $from->get(PreviewThemeValidator::class),
            $from->get(ThemeLocator::class),
            $from->get(EventService::class),
            $from->get(ApplicationContext::class),
            $from->get(ThemeGallery::class),
            themeLock: $lock,
        );
    }

    private static function request(string $theme, string $source = ''): Request
    {
        $body = (string) json_encode(['source' => $source]);
        return Request::create('/x?' . http_build_query(['theme' => $theme]), 'PUT', content: $body);
    }

    private function edit(string $theme, string $path, string $source): void
    {
        (new TemplateRepository($this->connection()))->save($theme, $path, $source, null);
    }

    private function source(string $theme, string $path): ?string
    {
        return (new TemplateRepository($this->connection()))->findCurrentSource($theme, $path)['source'] ?? null;
    }

    /** As another request does it: past what this one remembers. */
    private function choose(?string $theme): void
    {
        $this->connection()->table('settings')->where(['key' => 'theme'])->delete();
        if ($theme !== null) {
            $this->connection()->table('settings')->insert(['key' => 'theme', 'value' => $theme]);
        }
    }

    private function choice(): ?string
    {
        return $this->stored()['theme'] ?? null;
    }

    /** @return array<string,string> */
    private function stored(): array
    {
        $rows = $this->connection()->table('settings')->get();
        $stored = array_column(array_map(static fn ($row): array => (array) $row, $rows), 'value', 'key');
        ksort($stored);
        return $stored;
    }

    /** @return array<string,mixed> */
    private static function json(Response $answer): array
    {
        return (array) json_decode((string) $answer->getContent(), true);
    }
}
