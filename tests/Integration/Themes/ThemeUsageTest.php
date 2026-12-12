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

    /** Its pages come out of the theme's own folder, under another name. */
    public function testAThemeServedThroughALinkIsInUse(): void
    {
        $theme = $this->theme();
        $link = $this->link($theme);
        $chain = $this->link($link);
        $this->choose(null);
        foreach ([$link, "../themes/{$link}/", $chain, strtoupper($link)] as $given) {
            if (!is_dir("{$this->themesDir()}/{$given}")) {
                continue; // this disk tells capitals apart
            }
            $this->assertServedByLink($this->usage($given), $theme, $given, 'default', $given);
            self::assertTrue($this->usage($given)->isRenderTheme($theme), $given);
        }
        self::assertTrue($this->usage($chain)->isRenderTheme($link), 'the link it goes by on the way');
        self::assertFalse($this->usage($link)->isRenderTheme($chain));

        foreach ([$link, $chain] as $choice) {
            $this->choose($choice);
            $other = $this->theme();
            $this->assertServedByLink($this->usage($other), $theme, $choice, $other, $choice);
            self::assertFalse($this->usage($other)->isRenderTheme($theme));
            self::assertSame([['chose' => true, 'live' => true]], self::uses($this->usage($other), $choice));
            // Both ways to the one folder go with it.
            self::assertSame([[$theme, 'default']], self::effects($this->usage($link), $theme, false));
        }
    }

    /** The record hides the folder from the theme's own name, not from the link. */
    public function testALinkGoesOnServingTheFolderAReplaceHides(): void
    {
        $theme = $this->theme();
        $link = $this->link($theme);
        $was = ThemeRecord::installed($theme, ThemeRecord::FOLDER);
        $this->record($was->replacedBy($this->version($theme)));
        $this->nextRequest();

        $this->assertServedByLink($this->usage($link), $theme, $link, 'default', 'RENDER_THEME');
        // A link with a record of its own, put back to what it was before its theme was replaced.
        $this->record(ThemeRecord::installed($link, ThemeRecord::FOLDER));
        $this->nextRequest();
        $this->assertServedByLink($this->usage($link), $theme, $link, 'default', 'with a record');
    }

    public function testALinkThatLeadsElsewhereIsNoUseOfATheme(): void
    {
        $theme = $this->theme();
        $outside = "{$this->appContext()->getBasePath()}/storage/outside" . bin2hex(random_bytes(4));
        $this->themeDirs[] = $outside;
        rename($this->themeDir($this->theme()), $outside);
        $out = $this->link($outside);
        $dangling = $this->link('gone' . bin2hex(random_bytes(4)));
        $this->choose(null);

        foreach ([$out, $dangling] as $given) {
            self::assertSame([], self::uses($this->usage($given), $theme), $given);
            self::assertSame([], self::effects($this->usage($given), $theme, false), $given);
            self::assertFalse($this->usage($given)->isRenderTheme($theme), $given);
        }
        self::assertSame([['chose' => false, 'live' => true]], self::uses($this->usage($out), $out));
        self::assertSame([], self::uses($this->usage($dangling), $dangling));
        // Deleting a link leaves the folder it led to, and whoever is served from there.
        self::assertSame([], self::uses($this->usage("../storage/" . basename($outside)), $out));
        self::assertSame([], self::effects($this->usage($theme), $this->link($theme), false));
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
        $link = $this->link($good);
        $chain = $this->link($link);
        $names = [$good, $broken, $stored, $gone];
        $choices = [
            null, '', 'default', 'Default', ...$names,
            strtoupper($good), strtoupper($stored), "./{$good}", $link, $chain,
        ];
        $given = [
            'default', '', '../no-such-folder', '../config', ...$names,
            strtoupper($stored), "{$good}/", "./{$broken}", "./{$stored}", "{$gone}/",
            $link, "../themes/{$link}/", $chain,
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
                $before = self::effects($this->usage($renderTheme), $name, false)[0][0] ?? null;
                self::assertSame($live === $name, $before === $name, "{$name} {$case}");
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
            [$good, true, function () use ($good): void {
                $was = ThemeRecord::installed($good, ThemeRecord::FOLDER);
                $this->record($was->replacedBy($this->version($good)));
            }],
            [$good, false, function () use ($good): void {
                $this->record(ThemeRecord::installed($good, ThemeRecord::FOLDER)->markDeleted());
                exec('rm -rf ' . escapeshellarg($this->themeDir($good)));
            }],
        ];
        foreach ($changes as [$name, $valid, $change]) {
            $foretold = $happened = [];
            $each(function (string $renderTheme, string $case) use ($name, $valid, &$foretold): void {
                $after = self::effects($this->usage($renderTheme), $name, $valid)[0][1] ?? null;
                $foretold[$case] = $after ?? $this->served($renderTheme, $name);
            });
            $change();
            $this->nextRequest();
            $each(function (string $renderTheme, string $case) use ($name, &$happened): void {
                $happened[$case] = $this->served($renderTheme, $name);
            });
            self::assertSame($happened, $foretold, $name);
            self::assertSame($valid, in_array($name, $happened, true));
        }
    }

    /** To the letter: it is the name the site looks for the Theme editor's edits under. */
    public function testTheNameInEffectIsTheOneTheSiteRendersUnder(): void
    {
        $good = $this->theme();
        $broken = $this->theme([], ['settings' => ['sidebar' => true]]);
        $stored = $this->installed()->name;
        $link = $this->link($good);
        $upper = strtoupper($stored);
        $themes = $this->container()->get(ThemeResolver::class);
        $choices = ['', 'default', 'gone', $good, $broken, $stored, $upper, $link, "./{$good}"];
        $renderThemes = ['default', '', 'gone', $good, $broken, $upper, "./{$stored}", $link, "../themes/{$link}/"];
        foreach ($choices as $choice) {
            foreach ($renderThemes as $given) {
                $this->choose($choice === '' ? null : $choice);
                $active = $this->active($given);
                try {
                    $site = (new ThemeLocator($active, $this->themesDir(), null, [], $themes))->activePaths()['name'];
                } catch (ThemeConfigError) {
                    $site = $active;
                }
                $this->choose('default'); // what is stored does not count, only what is asked about
                $case = "{$choice} / {$given}";
                self::assertSame($site, $this->usage($given)->inEffect($choice), $case);
            }
        }
    }

    /** The one the site will render with, when a save is about to change it. */
    public function testTheCallerMayNameTheSpellingThatCounts(): void
    {
        $templates = new TemplateRepository($this->connection());
        $templates->save('Birch', 'a.twig', 'capital', null);
        $templates->save('birch', 'b.twig', 'small', null);
        $templates->save('../Shared', 'c.twig', 'by its path', null);
        $this->choose('Birch');
        $usage = $this->usage('default');

        self::assertSame(['a.twig' => 'capital'], $usage->overrideSources('birch', '', 'Birch'));
        self::assertSame(['b.twig' => 'small'], $usage->overrideSources('birch', '', 'birch'));
        self::assertSame([], $usage->overrideSources('birch', '', 'BIRCH'));
        self::assertSame(['c.twig' => 'by its path'], $usage->overrideSources('../Shared', '', '../Shared'));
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

    /**
     * Live on the theme, left alone when it is replaced, and without it when it is deleted.
     *
     * @param string $given the link, as the workspace has it
     */
    private function assertServedByLink(
        ThemeUsage $usage,
        string $theme,
        string $given,
        string $without,
        string $case,
    ): void {
        self::assertSame([['chose' => false, 'live' => true]], self::uses($usage, $theme), $case);
        self::assertSame([], self::effects($usage, $theme, true), "{$case}: {$given} stays on the old folder");
        self::assertSame([[$theme, $without]], self::effects($usage, $theme, false), $case);
    }

    /** A link in themes/ to what is there under this name, or to a path. */
    private function link(string $to): string
    {
        $name = 'link' . bin2hex(random_bytes(4));
        $this->themeDirs[] = $this->themeDir($name);
        symlink($to, $this->themeDir($name));
        return $name;
    }

    /** What the site calls the theme of its next page; the one asked about by the name it was asked under. */
    private function served(string $renderTheme, string $name): string
    {
        $themes = $this->container()->get(ThemeResolver::class);
        $active = $this->active($renderTheme);
        try {
            $served = (new ThemeLocator($active, $this->themesDir(), null, [], $themes))->activePaths()['name'];
        } catch (ThemeConfigError) {
            $served = $active;
        }
        return $themes->means($served, $name) ? $name : $served;
    }

    /**
     * A choice that does not work, and a RENDER_THEME that is the same theme in other letters: what
     * counts is the spelling the site renders with once the theme works, which is the choice's.
     */
    public function testOfABrokenChoiceAndRenderThemeTheChoicesSpellingCounts(): void
    {
        $theme = $this->theme([], ['settings' => ['sidebar' => true]]);
        $choice = strtoupper($theme);
        $templates = new TemplateRepository($this->connection());
        $templates->save($choice, 'a.twig', 'as chosen', null);
        $templates->save($theme, 'a.twig', 'as RENDER_THEME', null);
        $this->choose($choice);
        self::assertSame($theme, $this->active($theme), 'the choice does not work');
        $foretold = $this->usage($theme)->overrideSources($theme, '');

        $this->record(ThemeRecord::installed($theme, ThemeRecord::FOLDER)->replacedBy($this->version($theme)));
        $this->nextRequest();
        self::assertSame($choice, $this->active($theme), 'the repair brings the choice back');
        self::assertSame(['a.twig' => 'as chosen'], $foretold);
    }

    /** @param list<string> $names @return ?string the one of them the site would serve its next page with */
    private function liveOn(string $renderTheme, array $names): ?string
    {
        $themes = $this->container()->get(ThemeResolver::class);
        $name = $this->active($renderTheme);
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

    private function active(string $renderTheme): string
    {
        $this->container()->get(SettingsStore::class)->clearCache();
        return (new ActiveThemeSource(
            $this->container()->get(ThemeSettingProvider::class),
            $this->container()->get(PreviewThemeValidator::class),
            $renderTheme,
            null,
            $this->container()->get(ThemeResolver::class),
        ))->nameNow();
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
