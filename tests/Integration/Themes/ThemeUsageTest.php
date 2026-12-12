<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Settings\ThemeSettingProvider;
use Thallo\Contracts\Themes\ThemeChangeAuthority;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\ActiveThemeSource;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeConfigError;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\Store\ThemeRecord;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeUsage;
use Thallo\Tenancy\System\SystemFlags;

/** Who uses a theme, on a site without workspaces: the site itself, or nobody. */
final class ThemeUsageTest extends AppTestCase
{
    use InstalledThemes;

    protected function tearDown(): void
    {
        $this->removeInstalledThemes();
        $this->container()->get(SettingsStore::class)->clearCache();
        parent::tearDown();
    }

    public function testAStoredChoiceWithNoFolderStillCounts(): void
    {
        $this->choose('aurora');
        $usage = $this->usage('default');

        self::assertSame([['chose' => true, 'live' => false]], self::uses($usage, 'aurora'));
        self::assertSame([], self::uses($usage, 'birch'));
        self::assertSame([['default', 'aurora']], self::effects($usage, 'aurora', true));
        self::assertSame([], self::effects($usage, 'aurora', false));
        self::assertFalse($usage->isRenderTheme('aurora'));
    }

    public function testAWorkspaceWithNoChoiceIsLiveOnRenderTheme(): void
    {
        $theme = $this->theme();
        $usage = $this->usage($theme);
        foreach ([null, ''] as $none) {
            $this->choose($none);
            self::assertSame([['chose' => false, 'live' => true]], self::uses($usage, $theme));
            self::assertSame([[$theme, 'default']], self::effects($usage, $theme, false));
        }
        self::assertTrue($usage->isRenderTheme($theme));

        $this->choose('default');
        self::assertSame([], self::uses($usage, $theme), 'a choice wins over RENDER_THEME');
        self::assertSame([['chose' => true, 'live' => true]], self::uses($usage, 'default'));
        self::assertSame([], self::effects($usage, $theme, true));
    }

    public function testAnotherCaseOfTheNameCounts(): void
    {
        $this->choose('Aurora');
        self::assertSame([['chose' => true, 'live' => false]], self::uses($this->usage('default'), 'aurora'));
        self::assertSame([['default', 'aurora']], self::effects($this->usage('default'), 'aurora', true));
        self::assertTrue($this->usage('Aurora')->isRenderTheme('aurora'));

        $theme = $this->installed()->name;
        $this->choose(strtoupper($theme));
        self::assertSame([['chose' => true, 'live' => true]], self::uses($this->usage('default'), $theme));
    }

    public function testAWorkspaceThatFellBackFromABrokenChoiceReturnsWhenItIsValid(): void
    {
        $fallback = $this->theme();
        $broken = $this->theme([], ['settings' => ['sidebar' => true]]);
        $this->choose($broken);
        $usage = $this->usage($fallback);

        self::assertSame([['chose' => true, 'live' => false]], self::uses($usage, $broken));
        self::assertSame([['chose' => false, 'live' => true]], self::uses($usage, $fallback));
        self::assertSame([[$fallback, $broken]], self::effects($usage, $broken, true));
        self::assertSame([[$fallback, 'default']], self::effects($usage, $fallback, false));
    }

    public function testAMissingRenderThemeIsLiveOnceInstalled(): void
    {
        foreach (['aurora', 'Aurora', 'aurora/', './aurora', '../themes/aurora'] as $given) {
            $usage = $this->usage($given);
            self::assertTrue($usage->isRenderTheme('aurora'), $given);
            self::assertSame([], self::uses($usage, 'aurora'), $given);
            self::assertSame([['default', 'aurora']], self::effects($usage, 'aurora', true), $given);
            self::assertFalse($usage->isRenderTheme('birch'), $given);
        }
        self::assertFalse($this->usage('../aurora')->isRenderTheme('aurora'));
        self::assertSame([], self::effects($this->usage('../aurora'), 'aurora', true));
    }

    /**
     * The site's own answer, from its own classes, for every pair of a choice and a RENDER_THEME: as
     * things are, and as they are once the theme asked about has come, been repaired, or gone.
     */
    public function testItAgreesWithTheSite(): void
    {
        $good = $this->theme();
        $broken = $this->theme([], ['settings' => ['sidebar' => true]]);
        $stored = $this->installed()->name;
        $gone = 'gone' . bin2hex(random_bytes(4));
        $names = [$good, $broken, $stored, $gone];
        $choices = [null, '', 'default', 'Default', ...$names, strtoupper($good), strtoupper($stored), "./{$good}"];
        $given = [
            'default', '', '../no-such-folder', '../config', ...$names,
            strtoupper($stored), "{$good}/", "./{$broken}", "./{$stored}", "{$gone}/",
        ];

        // Every case, once each: what the site does, and what is said of it.
        $each = function (callable $check) use ($choices, $given): void {
            foreach ($choices as $choice) {
                $this->choose($choice);
                foreach ($given as $renderTheme) {
                    $check($renderTheme, (string) json_encode([$choice, $renderTheme]));
                }
            }
        };

        $seen = [];
        $each(function (string $renderTheme, string $case) use ($names, &$seen): void {
            $live = $this->liveOn($renderTheme, $names);
            $seen[$live ?? 'none'] = true;
            foreach ($names as $name) {
                $uses = self::uses($this->usage($renderTheme), $name);
                self::assertSame($live === $name, $uses !== [] && $uses[0]['live'], "{$name} {$case}");
                foreach ([true, false] as $valid) {
                    $before = self::effects($this->usage($renderTheme), $name, $valid)[0][0] ?? null;
                    self::assertSame($live === $name, $before === $name, "{$name} {$case}");
                }
            }
        });
        self::assertCount(4, $seen, 'each of the three there, and none of them, was live somewhere');

        $changes = [
            [$gone, true, fn () => $this->record(ThemeRecord::installed($gone, $this->version($gone)))],
            [$broken, true, function () use ($broken): void {
                $was = ThemeRecord::installed($broken, ThemeRecord::FOLDER);
                $this->record($was->replacedBy($this->version($broken)));
            }],
            [$stored, false, fn () => $this->record(
                ThemeRecord::installed($stored, ThemeRecord::newId())->markDeleted(),
            )],
            [$good, false, fn () => $this->record(ThemeRecord::installed($good, ThemeRecord::FOLDER)->markDeleted())],
        ];
        foreach ($changes as [$name, $valid, $change]) {
            $foretold = $happened = [];
            $each(function (string $renderTheme, string $case) use ($name, $valid, &$foretold): void {
                $after = self::effects($this->usage($renderTheme), $name, $valid)[0][1] ?? null;
                $foretold[$case] = $after === $name;
            });
            $change();
            $this->nextRequest();
            $each(function (string $renderTheme, string $case) use ($name, &$happened): void {
                $happened[$case] = $this->liveOn($renderTheme, [$name]) === $name;
            });
            self::assertSame($happened, $foretold);
            self::assertSame($valid, in_array(true, $happened, true));
        }
    }

    /** The site says so on every page and serves nothing else, so a repair would change what is live. */
    public function testARenderThemeWithABrokenRecordIsStillTheOneInEffect(): void
    {
        $theme = $this->installed()->name;
        file_put_contents("{$this->themesDir()}/.installed/{$theme}.json", '{');
        $this->nextRequest();

        self::assertSame([['chose' => false, 'live' => true]], self::uses($this->usage($theme), $theme));
        self::assertSame([[$theme, $theme]], self::effects($this->usage($theme), $theme, true));
        $this->choose($theme);
        self::assertSame([['chose' => true, 'live' => false]], self::uses($this->usage('default'), $theme));
    }

    public function testItReadsWhatIsStoredNow(): void
    {
        $store = $this->container()->get(SettingsStore::class);
        self::assertNull($store->get('theme'));
        $this->connection()->table('settings')->insert(['key' => 'theme', 'value' => 'aurora']);

        self::assertNull($store->get('theme'), 'the request remembers what it read before');
        $usage = $this->container()->get(ThemeUsage::class);
        self::assertSame([['chose' => true, 'live' => false]], self::uses($usage, 'aurora'));
        self::assertTrue($usage->isRenderTheme('default'));
    }

    public function testASingleSiteIsNotAskedForAccessAny(): void
    {
        self::assertTrue($this->container()->get(ThemeChangeAuthority::class)->allows(new Request()));
    }

    public function testOverridesKeepTheNameTheyWereSavedUnder(): void
    {
        $templates = new TemplateRepository($this->connection());
        $b = $templates->save('Birch', 'b.twig', 'one', null)['version_uuid'];
        $b = $templates->save('Birch', 'b.twig', 'two', null)['version_uuid'];
        $a = $templates->save('Birch', 'a.twig', 'a', null)['version_uuid'];
        $templates->save('Birch', 'off.twig', 'off', null);
        $templates->deactivate('Birch', 'off.twig');
        $templates->save('aurora', 'c.twig', 'c', null);
        $path = $templates->save('./maple', 'd.twig', 'd', null)['version_uuid'];
        $usage = $this->usage('./maple');

        self::assertSame(['' => ['a.twig' => $a, 'b.twig' => $b]], $usage->overrides('birch'));
        self::assertSame(['a.twig' => 'a', 'b.twig' => 'two'], $usage->overrideSources('birch', ''));
        self::assertSame(['' => ['d.twig' => $path]], $usage->overrides('maple'));
        self::assertSame([], $usage->overrides('oak'));
        self::assertSame([], $usage->overrideSources('oak', ''));
    }

    /** Both sets are there, and the site renders with the one under the spelling it uses. */
    public function testOfTwoSpellingsTheOneInUseWins(): void
    {
        $templates = new TemplateRepository($this->connection());
        $templates->save('Birch', 'a.twig', 'capital', null);
        $templates->save('birch', 'a.twig', 'small', null);
        $templates->save('birch', 'b.twig', 'small only', null);

        $this->choose('Birch');
        self::assertSame(
            ['a.twig' => 'capital', 'b.twig' => 'small only'],
            $this->usage('default')->overrideSources('birch', ''),
        );
        $this->choose(null);
        self::assertSame('capital', $this->usage('Birch')->overrideSources('birch', '')['a.twig']);
        self::assertSame('small', $this->usage('default')->overrideSources('birch', '')['a.twig']);
        $this->choose('birch');
        self::assertSame('small', $this->usage('Birch')->overrideSources('birch', '')['a.twig']);
    }

    /** @param list<string> $names @return ?string the one of them the site would serve its next page with */
    private function liveOn(string $renderTheme, array $names): ?string
    {
        $themes = $this->container()->get(ThemeResolver::class);
        $this->container()->get(SettingsStore::class)->clearCache();
        $active = new ActiveThemeSource(
            $this->container()->get(ThemeSettingProvider::class),
            $this->container()->get(PreviewThemeValidator::class),
            $renderTheme,
            null,
            $themes,
        );
        $name = $active->nameNow();
        try {
            $dir = (new ThemeLocator($name, $this->themesDir(), null, [], $themes))->themeDir();
        } catch (ThemeConfigError) {
            $dir = (string) $themes->resolve($name)?->dir; // a broken RENDER_THEME, which the site does not leave
        }
        foreach ($names as $candidate) {
            $folder = $themes->resolve($candidate)?->dir;
            if ($folder !== null && fileinode($folder) === fileinode($dir)) {
                return $candidate;
            }
        }
        return null;
    }

    private function choose(?string $theme): void
    {
        $settings = $this->connection()->table('settings');
        $settings->where(['key' => 'theme'])->delete();
        if ($theme !== null) {
            $this->connection()->table('settings')->insert(['key' => 'theme', 'value' => $theme]);
        }
    }

    private function usage(string $renderTheme): ThemeUsage
    {
        return new ThemeUsage(
            $this->connection(),
            $this->container()->get(SystemFlags::class),
            $this->container()->get(PreviewThemeValidator::class),
            $this->container()->get(ThemeResolver::class),
            $renderTheme,
        );
    }

    /** @return list<array{chose:bool, live:bool}> */
    private static function uses(ThemeUsage $usage, string $name): array
    {
        return array_map(static function ($use): array {
            self::assertSame([null, null, true], [$use->uuid, $use->name, $use->active]);
            return ['chose' => $use->chose, 'live' => $use->live];
        }, $usage->of($name));
    }

    /** @return list<array{string, string}> before and after */
    private static function effects(ThemeUsage $usage, string $name, bool $valid): array
    {
        return array_map(
            static fn ($effect): array => [$effect->before, $effect->after],
            $usage->effects($name, $valid),
        );
    }
}
