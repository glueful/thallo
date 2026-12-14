<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Themes;

use PHPUnit\Framework\Attributes\DataProvider;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Themes\ThemeActivationCheck;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\Themes\Check\CheckTime;
use Thallo\Render\Themes\Check\TemplateGraph;
use Thallo\Render\Themes\OverrideCheck;
use Thallo\Render\Themes\OverrideConflict;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeUsage;
use Thallo\Tenancy\System\SystemFlags;

/** A theme's files with what was edited in the Theme editor on top. */
final class OverrideCheckTest extends AppTestCase
{
    use InstalledThemes;

    /** A small theme in place of the shipped one, which takes a moment to read. */
    private ?string $default = null;

    private const NEEDS_GONE = "<main>\n{% include 'partials/gone.twig' %}\n</main>";

    protected function tearDown(): void
    {
        $this->removeInstalledThemes();
        $this->container()->get(SettingsStore::class)->clearCache();
        parent::tearDown();
    }

    public function testAnOverrideThatNeedsAMissingPartialConflicts(): void
    {
        $theme = $this->theme(['templates/partials/there.twig' => 'x']);
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);
        $this->edit($theme, 'index.twig', "{% include 'partials/there.twig' %}{% include 'partials/mine.twig' %}");
        $this->edit($theme, 'partials/mine.twig', 'another edit');

        self::assertSame(
            ['"entry/page.twig" (line 2) needs "partials/gone.twig", which the theme does not have'],
            $this->check()->problems($theme),
        );
        $conflicts = $this->against($theme);
        self::assertSame(['entry/page.twig:2'], self::places($conflicts));
        self::assertNull($conflicts[0]->workspace->uuid);
    }

    public function testEditsThatLeadToEachOtherWithoutEndConflict(): void
    {
        $theme = $this->theme(['templates/a.twig' => "{% include 'b.twig' %}", 'templates/b.twig' => 'ends here']);
        $this->edit($theme, 'b.twig', "{% include 'a.twig' %}");

        self::assertSame(
            ['"a.twig" (line 1) never ends: a.twig > b.twig > a.twig'],
            $this->check()->problems($theme),
        );
    }

    /** Nothing in these can stop a page. */
    public function testAStylesheetAndATemplateThatMayDrawItselfDoNotConflict(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'custom.css', "a{} {% include 'partials/gone.twig' %}");
        $this->edit($theme, 'tree.twig', "{% if item %}{% include 'tree.twig' %}{% endif %}");
        $this->edit($theme, 'maybe.twig', "{% include 'partials/gone.twig' ignore missing %}");
        $this->edit($theme, 'named.twig', "{% set t = 'index.twig' %}{{ block('title', t) }}");

        self::assertSame([], $this->check()->problems($theme));
        self::assertSame([], $this->against($theme));
    }

    public function testAProblemTheThemeHasAnywayIsNotTheOverrides(): void
    {
        $theme = $this->theme([
            'templates/entry/page.twig' => "{% include 'partials/gone.twig' %}",
            'templates/other.twig' => "{% extends 'nowhere.twig' %}",
        ]);
        // The edit has the same fault, on another line.
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);

        self::assertSame([], $this->check()->problems($theme));
        self::assertSame([], $this->against($theme));
    }

    /** They are drawn as before, and only a new save is refused. Reading them as templates would end PHP. */
    public function testEditsOverALimitOfTheThemeEditorDoNotStopTheTheme(): void
    {
        $theme = $this->theme(['templates/a.twig' => "{% include 'b.twig' %}", 'templates/b.twig' => 'x']);
        $this->edit($theme, 'b.twig', str_repeat('{% if a %}', 6000) . str_repeat('{% endif %}', 6000));
        $this->edit($theme, 'entry/page.twig', str_repeat('{{ a }}', 300_000));

        self::assertSame([], $this->check()->problems($theme));
        self::assertSame([], $this->against($theme));
    }

    /**
     * The theme's own file is drawn in its place, or nothing, so what the edit would need is needed by
     * nobody. Who includes it by name needs it all the same.
     */
    public function testAnEditThatTheTemplateRulesRefuseIsNotTakenToBeDrawn(): void
    {
        $theme = $this->theme(['templates/a.twig' => 'x', 'templates/b.twig' => "{% include 'a.twig' %}"]);
        $refused = "{{ ['b']|sort('strcmp')|join }}{% include 'partials/gone.twig' %}";
        $this->edit($theme, 'a.twig', $refused);
        $this->edit($theme, 'entry/new.twig', $refused);
        $this->container()->get(SettingsStore::class)->putMany(['theme' => $theme]);
        self::assertSame([], $this->check()->problems($theme));
        self::assertSame([], $this->against($theme));

        $this->edit($theme, 'index.twig', "{% include 'entry/new.twig' %}");
        self::assertSame(['index.twig:1'], self::places($this->against($theme)));
        self::assertStringContainsString('needs "entry/new.twig"', $this->check()->problems($theme)[0]);
    }

    /**
     * The files hold a circle that no page reaches, so it is a notice there. An edit of the page that no
     * longer replaces the block, or cannot be read, does not make the circle its own.
     */
    #[DataProvider('editsOfThePageThatReplacesTheBlock')]
    public function testACircleInTheFilesIsNotTheOverridesWhateverBecomesOfThePage(string $edit): void
    {
        $theme = $this->theme([
            'templates/round.twig' => "{% block h %}{% include 'part.twig' %}{% endblock %}",
            'templates/part.twig' => "{% include 'round.twig' %}",
            'templates/page.twig' => "{% extends 'round.twig' %}{% block h %}x{% endblock %}",
        ]);
        $this->edit($theme, 'page.twig', $edit);

        self::assertSame([], $this->check()->problems($theme));
        self::assertSame([], $this->against($theme));
    }

    /** @return iterable<string, array{string}> */
    public static function editsOfThePageThatReplacesTheBlock(): iterable
    {
        yield 'it still does' => ["{% extends 'round.twig' %}{% block h %}y{% endblock %}"];
        yield 'it stands alone' => ['y'];
        yield 'it does not parse' => ['{% if %}'];
        yield 'it is over a limit' => [str_repeat('{% if a %}', 600)];
    }

    public function testItWarnsWhereTheThemeIsNotLiveAndRefusesWhereItIs(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);

        $conflicts = $this->against($theme);
        self::assertSame([false], array_column($conflicts, 'refuses'));
        self::assertSame([false, false], [$conflicts[0]->workspace->chose, $conflicts[0]->workspace->live]);

        $this->container()->get(SettingsStore::class)->putMany(['theme' => $theme]);
        self::assertSame([true], array_column($this->against($theme), 'refuses'));
        // It leaves the theme, so nothing there can break.
        $leaves = $this->usage('default')->effects($theme, false);
        self::assertCount(1, $leaves);
        $conflicts = $this->check()->against($this->themeDir($theme), $theme, $leaves);
        self::assertSame([false], array_column($conflicts, 'refuses'));
    }

    /** What nobody could look at cannot be said to work. Elsewhere it is looked at when the theme is chosen. */
    public function testWithNoTimeLeftItRefusesOnlyWhereTheThemeWouldBeLive(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'entry/page.twig', 'works');
        $effects = $this->usage('default')->effects($theme, true);
        $conflicts = $this->check()->against($this->themeDir($theme), $theme, $effects, new CheckTime(0.0));
        self::assertSame(['entry/page.twig:1'], self::places($conflicts));
        self::assertFalse($conflicts[0]->refuses);
        self::assertStringContainsString('not checked', $conflicts[0]->problem->message);

        $this->container()->get(SettingsStore::class)->putMany(['theme' => $theme]);
        $effects = $this->usage('default')->effects($theme, true);
        $conflicts = $this->check()->against($this->themeDir($theme), $theme, $effects, new CheckTime(0.0));
        self::assertSame(['entry/page.twig:1'], self::places($conflicts));
        self::assertTrue($conflicts[0]->refuses);
        self::assertStringContainsString('could not be checked', $conflicts[0]->problem->message);
    }

    /** The files are the ones given, not those the site has under the name. */
    public function testItChecksTheFilesItIsGiven(): void
    {
        $theme = $this->theme(['templates/partials/card.twig' => 'x']);
        $this->edit($theme, 'entry/page.twig', "{% include 'partials/card.twig' %}");
        $new = $this->theme();

        self::assertSame([], $this->against($theme));
        $effects = $this->usage('default')->effects($theme, true);
        self::assertSame(
            ['entry/page.twig:1'],
            self::places($this->check()->against($this->themeDir($new), $theme, $effects)),
        );
    }

    /** The site finds edits by the exact name the theme goes by there. */
    public function testOnlyEditsUnderTheNameThatWillBeInUseCount(): void
    {
        $theme = $this->installed()->name;
        $this->edit(strtoupper($theme), 'entry/page.twig', self::NEEDS_GONE);

        self::assertSame([], $this->check()->problems($theme));
        self::assertCount(1, $this->check()->problems(strtoupper($theme)));
        self::assertSame([], $this->check($theme)->problems(''));
        self::assertCount(1, $this->check(strtoupper($theme))->problems(''));
        $this->edit("./{$theme}", 'entry/page.twig', self::NEEDS_GONE);
        self::assertCount(1, $this->check("./{$theme}")->problems(''), 'RENDER_THEME may be a path');
    }

    /** A RENDER_THEME that is not there leaves the site on the default theme. */
    public function testWithNoChoiceTheThemeIsWhatRenderThemeLeadsTo(): void
    {
        $this->edit('default', 'entry/page.twig', self::NEEDS_GONE);
        $this->edit('no-such-theme', 'entry/page.twig', self::NEEDS_GONE . self::NEEDS_GONE);

        foreach (['default', 'no-such-theme'] as $renderTheme) {
            self::assertSame('default', $this->check($renderTheme)->inEffect(''), $renderTheme);
            self::assertCount(1, $this->check($renderTheme)->problems(''), $renderTheme);
        }
    }

    /** That is the theme's own fault, and the site says so on every page. */
    public function testAThemeThatCannotBeFoundIsNotReportedHere(): void
    {
        $theme = $this->installed()->name;
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);
        file_put_contents("{$this->themesDir()}/.installed/{$theme}.json", '{');
        $this->nextRequest();

        self::assertSame([], $this->check($theme)->problems(''));
    }

    /** With RENDER_DB_TEMPLATES off the site renders the files alone. */
    public function testEditsTheSiteDoesNotRenderDoNotCount(): void
    {
        $theme = $this->theme();
        $this->edit($theme, 'entry/page.twig', self::NEEDS_GONE);
        $container = self::bootAppWithConfigOverride('render', ['db_templates' => false])->getContainer();
        $check = $container->get(ThemeActivationCheck::class);
        self::assertInstanceOf(OverrideCheck::class, $check);

        self::assertSame([], $check->problems($theme));
        self::assertSame([], $check->against($this->themeDir($theme), $theme, []));
    }

    private function edit(string $theme, string $path, string $source): void
    {
        (new TemplateRepository($this->connection()))->save($theme, $path, $source, null);
    }

    private function check(string $renderTheme = 'default'): OverrideCheck
    {
        return new OverrideCheck(
            $this->usage($renderTheme),
            $this->container()->get(ThemeResolver::class),
            fn (): TemplateGraph => $this->container()->get(TemplateGraph::class),
            [],
            $this->themeDir($this->default ??= $this->theme(['templates/layout.twig' => 'x'])),
            static fn (): string => '',
            linter: $this->container()->get(TemplateLinter::class),
        );
    }

    /** @return list<OverrideConflict> */
    private function against(string $theme): array
    {
        return $this->check()
            ->against($this->themeDir($theme), $theme, $this->usage('default')->effects($theme, true));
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

    /** @param list<OverrideConflict> $conflicts @return list<string> */
    private static function places(array $conflicts): array
    {
        return array_map(
            static fn (OverrideConflict $conflict): string => "{$conflict->problem->file}:{$conflict->problem->line}",
            $conflicts,
        );
    }
}
