<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocks;

use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\ThemeBlocks\ThemePartsReader;
use Thallo\Contracts\Themes\ThemeBlockLoss;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Tests\Integration\Themes\InstalledThemes;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\CapabilityBaseline;
use Thallo\Core\Tests\Support\CountingPdoStatement;
use Thallo\Render\Contribution\RenderContributionRegistry;
use Thallo\Render\Templates\DatabaseTemplateLoader;
use Thallo\Render\Templates\RenderTemplateLoader;
use Thallo\Render\Templates\TemplateLimits;
use Thallo\Render\Templates\TemplateLinter;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\BlockTemplates;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\TemplateBlockLoss;
use Thallo\Render\Themes\ThemeUsage;
use Thallo\Tenancy\System\SystemFlags;
use Twig\Loader\FilesystemLoader;

/** Which blocks a site draws now and would not after a change of theme, or of its files. */
final class TemplateBlockLossTest extends AppTestCase
{
    use InstalledThemes;

    private const CARD = ['templates/blocks/losscard.twig' => 'card'];

    /** The template rules allow no call of a PHP function. */
    private const REFUSED = "{{ ['b']|sort('strcmp')|join }}";

    /** @var list<string> */
    private array $links = [];

    /** @var list<string> folders that nobody may list */
    private array $closed = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->blockTypes('losscard', 'lossnote', 'hero');
    }

    protected function tearDown(): void
    {
        CountingPdoStatement::$sql = null;
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [\PDOStatement::class]);
        array_map(static fn (string $dir): bool => chmod($dir, 0755), $this->closed);
        array_map(unlink(...), $this->links);
        $this->removeInstalledThemes();
        $this->container()->get(SettingsStore::class)->clearCache();
        parent::tearDown();
    }

    public function testAnOverrideOfOneThemeIsLostWithIt(): void
    {
        $mine = $this->theme();
        $other = $this->theme();
        $this->edit($mine, 'lossnote', 'note');
        $this->edit($mine, 'losscard', 'card');
        $this->edit($mine, 'hero', 'another hero');
        $this->choose($mine);

        self::assertSame(['losscard', 'lossnote'], $this->loss()->onChoosing($other));
        self::assertSame(['losscard', 'lossnote'], $this->loss()->onChoosing(''));
        self::assertSame([], $this->loss()->onChoosing($mine));

        $this->edit($other, 'losscard', 'the other has one too');
        self::assertSame(['lossnote'], $this->loss()->onChoosing($other));
        (new TemplateRepository($this->connection()))->deactivate($mine, 'blocks/lossnote.twig');
        self::assertSame([], $this->loss()->onChoosing($other), 'it was switched off before');
    }

    /** The site finds an edit by the exact name the theme goes by there. */
    public function testOnlyEditsUnderTheSpellingInUseCount(): void
    {
        $theme = $this->installed()->name;
        $this->choose($theme);
        $this->edit(strtoupper($theme), 'losscard', 'card');
        self::assertSame([], $this->loss()->onChoosing('default'));

        $this->edit($theme, 'lossnote', 'note');
        self::assertSame(['lossnote'], $this->loss()->onChoosing(strtoupper($theme)));
        $this->choose(strtoupper($theme));
        self::assertSame(['losscard'], $this->loss()->onChoosing($theme));
        self::assertSame(['losscard'], $this->loss()->onChoosing('default'));
        // Replaced by the same files, the site keeps the spelling it has.
        self::assertSame([], $this->onChange($theme, $this->themeDir('.installed/' . $theme . '/'
            . $this->version($theme))));
    }

    /** The site has no such template then, or draws the file of that name. */
    public function testAnEditThatTheTemplateRulesRefuseIsNoTemplate(): void
    {
        $theme = $this->theme(['templates/blocks/lossnote.twig' => 'note']);
        $this->edit($theme, 'losscard', self::REFUSED);
        $this->edit($theme, 'lossnote', self::REFUSED);

        $this->choose($theme);
        self::assertSame(['lossnote'], $this->loss()->onChoosing('default'));
        $with = $this->theme(self::CARD + ['templates/blocks/lossnote.twig' => '']);
        $this->choose($with);
        self::assertSame(['losscard'], $this->loss()->onChoosing($theme));
    }

    /** The site reads it and may refuse it. Reading it here could end PHP, so the doubt ends in asking. */
    public function testAnEditOverASizeLimitIsDrawnBeforeAndNotAfter(): void
    {
        $large = self::REFUSED . str_repeat(' ', TemplateLimits::MAX_BYTES);
        $with = $this->theme(self::CARD);
        $theme = $this->theme();
        $this->edit($theme, 'losscard', $large);

        $this->choose($with);
        self::assertFalse($this->siteLoader($theme)->exists('blocks/losscard.twig'));
        self::assertSame(['losscard'], $this->loss()->onChoosing($theme));
        $this->choose($theme);
        self::assertSame(['losscard'], $this->loss()->onChoosing('default'));
        $this->edit($with, 'losscard', $large);
        self::assertSame([], $this->loss()->onChoosing($with), 'there is a file');
    }

    /** Twig asks for a template by its name, and that needs no list. */
    public function testAFolderThatCannotBeListedStillHasItsTemplates(): void
    {
        $theme = $this->theme(self::CARD);
        $this->closed[] = $dir = $this->themeDir($theme) . '/templates/blocks';
        chmod($dir, 0311);
        clearstatcache();
        if (is_readable($dir)) {
            self::markTestSkipped('This user can read everything.');
        }
        self::assertTrue($this->siteLoader($theme)->exists('blocks/losscard.twig'));

        $this->choose($theme);
        self::assertSame(['losscard'], $this->loss()->onChoosing('default'));
        $this->choose($this->theme(self::CARD));
        self::assertSame([], $this->loss()->onChoosing($theme));
    }

    public function testTheTemplateRulesAreSetUpOnceAndOnlyForBlocksOfTheWorkspace(): void
    {
        $built = 0;
        $linter = function () use (&$built): TemplateLinter {
            $built++;
            return $this->container()->get(TemplateLinter::class);
        };
        $default = $this->appContext()->getBasePath() . '/packages/thallo-render/themes/default';
        $loss = $this->loss(templates: new BlockTemplates([], $default, $linter));
        $theme = $this->theme();
        $this->choose($theme);

        $this->edit($theme, 'hero', 'x');
        self::assertSame([], $loss->onChoosing('default'));
        self::assertSame(0, $built);
        $this->edit($theme, 'losscard', 'x');
        $this->edit($theme, 'lossnote', 'x');
        self::assertSame(['losscard', 'lossnote'], $loss->onChoosing('default'));
        self::assertSame(1, $built);
    }

    public function testEditsTheSiteDoesNotRenderDoNotCount(): void
    {
        $mine = $this->theme();
        $this->edit($mine, 'losscard', 'card');
        $this->choose($mine);
        $off = self::bootAppWithConfigOverride('render', ['db_templates' => false])->getContainer();

        self::assertSame(['losscard'], $this->loss()->onChoosing('default'));
        self::assertSame([], $off->get(ThemeBlockLoss::class)->onChoosing('default'));
    }

    public function testABlockTheDefaultThemeOrAPackDrawsIsNotLost(): void
    {
        $this->withCommerce();
        $this->blockTypes('product-grid');
        $files = [
            'templates/blocks/hero.twig' => 'its own', 'templates/blocks/product-grid.twig' => 'its own',
            // None of these is a block.
            'templates/blocks/_lossnote.twig' => 'x', 'templates/blocks/more/losscard.twig' => 'x',
            'templates/blocks/Losscard.txt' => 'x', 'templates/lossnote.twig' => 'x',
        ];
        $theme = $this->theme($files);
        $this->choose($theme);

        self::assertSame([], $this->loss()->onChoosing('default'));
        self::assertSame([], $this->onChange($theme, null));
    }

    /** Content can still have it, and the site draws it as long as there is a template. */
    public function testABlockWhoseTypeWasDeletedIsLostLikeTheOthers(): void
    {
        $theme = $this->installed(self::CARD + ['templates/blocks/lossgone.twig' => 'gone',
            'templates/blocks/lossstays.twig' => 'stays'])->name;
        $this->edit($theme, 'lossedited', 'edited');
        $this->edit($theme, 'lossoff', 'switched off');
        (new TemplateRepository($this->connection()))->deactivate($theme, 'blocks/lossoff.twig');
        $other = $this->theme(self::CARD + ['templates/blocks/lossstays.twig' => 'stays']);
        $this->choose($theme);

        self::assertSame(['lossedited', 'lossgone'], $this->loss()->onChoosing($other));
        self::assertSame(['losscard', 'lossedited', 'lossgone', 'lossstays'], $this->loss()->onChoosing('default'));
        self::assertSame(['' => ['lossgone']], $this->onChange($theme, $this->themeDir($other)), 'the edit stays');
        $this->choose($other);
        self::assertSame([], $this->loss()->onChoosing($theme));
    }

    /** What is in it is not known then, and the block types there are still count. */
    public function testAFolderThatCannotBeListedNamesNoBlocks(): void
    {
        $theme = $this->theme(self::CARD + ['templates/blocks/lossgone.twig' => 'gone']);
        $this->closed[] = $dir = $this->themeDir($theme) . '/templates/blocks';
        chmod($dir, 0311);
        clearstatcache();
        if (is_readable($dir)) {
            self::markTestSkipped('This user can read everything.');
        }
        $this->choose($theme);
        self::assertSame(['losscard'], $this->loss()->onChoosing('default'));
    }

    public function testAVersionWithoutATemplateLosesItOnEveryWorkspaceThatUsesIt(): void
    {
        $theme = $this->installed(self::CARD + ['templates/blocks/lossnote.twig' => 'note']);
        $without = $this->themeDir($this->theme(['templates/blocks/lossnote.twig' => '']));

        self::assertSame([], $this->onChange($theme->name, $without), 'nobody uses it');
        $this->choose($theme->name);
        self::assertSame(['' => ['losscard']], $this->onChange($theme->name, $without), 'empty is there');
        self::assertSame(['' => ['losscard', 'lossnote']], $this->onChange($theme->name, null));
        self::assertSame([], $this->onChange($theme->name, $this->versionDir($theme)));

        $this->edit($theme->name, 'losscard', 'edited');
        self::assertSame([], $this->onChange($theme->name, $without), 'the edit stays, and draws it');
        self::assertSame(['' => ['losscard', 'lossnote']], $this->onChange($theme->name, null));
    }

    public function testAFieldOfInnerBlocksThatTheNewFilesDropIsLostLikeATemplate(): void
    {
        $theme = $this->installed(self::tile(['extras', 'items']));
        $this->choose($theme->name);

        self::assertSame(
            ['' => ['losstile.extras']],
            $this->onChange($theme->name, $this->themeDir($this->theme(self::tile(['items'])))),
        );
        self::assertSame([], $this->onChange($theme->name, $this->versionDir($theme)), 'the same files');
    }

    public function testABlockFileThatCannotBeReadLosesEveryFieldOfInnerBlocks(): void
    {
        $theme = $this->installed(self::tile(['extras']));
        $this->choose($theme->name);
        $broken = ['blocks/losstile.json' => '{"format": 1,'] + self::tile([]);

        self::assertSame(
            ['' => ['losstile.extras']],
            $this->onChange($theme->name, $this->themeDir($this->theme($broken))),
            'nobody can say that it keeps the field, so it is asked about',
        );
    }

    public function testABlockTheNewFilesNoLongerBringKeepsItsFields(): void
    {
        $theme = $this->installed(self::tile(['extras']));
        $this->choose($theme->name);
        $without = self::tile(['extras']);
        unset($without['blocks/losstile.json']);

        self::assertSame([], $this->onChange($theme->name, $this->themeDir($this->theme($without))));
    }

    public function testAnEditOfTheBlockThatStillDrawsTheFieldLosesNothing(): void
    {
        $theme = $this->installed(self::tile(['extras']));
        $this->choose($theme->name);
        $this->edit($theme->name, 'losstile', "<i{{ slot_attrs('extras') }}>{{ blocks(data.extras) }}</i>");

        self::assertSame([], $this->onChange($theme->name, $this->themeDir($this->theme(self::tile([])))));
    }

    /** A folder of a name that was chosen before it was there goes live at once. */
    public function testAThemeThatGoesLiveIsComparedWithWhatWasServedUntilThen(): void
    {
        $render = $this->theme(self::CARD);
        $name = 'loss' . bin2hex(random_bytes(4));
        $this->choose($name);
        $dir = $this->themeDir($this->theme());

        $loss = $this->loss($render);
        self::assertSame(['' => ['losscard']], $loss->onChange(
            $name,
            $dir,
            $this->usage($render)->effects($name, true),
        ));
    }

    public function testAChoiceThatDoesNotWorkIsComparedWithWhatIsServedInstead(): void
    {
        $mine = $this->theme(self::CARD + ['templates/blocks/lossnote.twig' => 'note']);
        $render = $this->theme(self::CARD);
        $broken = $this->theme(self::CARD, ['settings' => ['sidebar' => true]]);
        $this->choose($mine);

        foreach (['no-such-theme', $broken, ''] as $choice) {
            self::assertSame(['lossnote'], $this->loss($render)->onChoosing($choice), $choice);
            self::assertSame(['losscard', 'lossnote'], $this->loss()->onChoosing($choice), $choice);
            self::assertSame(['losscard', 'lossnote'], $this->loss('no-such')->onChoosing($choice), $choice);
        }
        $effects = $this->usage($render)->effects($mine, false);
        self::assertSame(['' => ['lossnote']], $this->loss($render)->onChange($mine, null, $effects));
        // A version that does not work is as good as none.
        $effects = $this->usage($render)->effects($mine, true);
        self::assertSame(['' => ['lossnote']], $this->loss($render)->onChange($mine, null, $effects));

        $this->choose($broken);
        self::assertSame([], $this->loss()->onChoosing('default'), 'its blocks are not drawn now');
    }

    /** It is the same theme in other letters, and each spelling has edits of its own. */
    public function testAVersionThatRepairsTheChoiceBringsTheEditsOfItsSpelling(): void
    {
        $theme = $this->theme([], ['settings' => ['sidebar' => true]]);
        $this->choose(strtoupper($theme));
        $this->edit($theme, 'losscard', 'as RENDER_THEME');
        $this->edit(strtoupper($theme), 'lossnote', 'as chosen');
        $effects = $this->usage($theme)->effects($theme, true);

        self::assertSame(
            ['' => ['losscard']],
            $this->loss($theme)->onChange($theme, $this->themeDir($this->theme()), $effects),
        );
    }

    /** The site says so on every page. What the theme has cannot be known, so only the rest counts. */
    public function testARenderThemeWithABrokenRecordHasNoTemplatesOfItsOwn(): void
    {
        $mine = $this->theme(self::CARD);
        $render = $this->installed(self::CARD)->name;
        $this->choose($mine);
        self::assertSame([], $this->loss($render)->onChoosing(''));

        file_put_contents("{$this->themesDir()}/.installed/{$render}.json", '{');
        $this->nextRequest();
        self::assertSame(['losscard'], $this->loss($render)->onChoosing(''));
    }

    public function testAPackThatIsSwitchedOffDrawsNothing(): void
    {
        $this->withCommerce();
        $this->blockTypes('product-grid');
        $theme = $this->theme(['templates/blocks/product-grid.twig' => 'its own']);
        $this->choose($theme);
        $off = self::bootAppWithConfigOverride('thallo', [
            'capabilities' => ['thallo.commerce' => false, 'thallo.accounts' => false],
        ])->getContainer();

        self::assertSame([], $this->loss()->onChoosing('default'));
        self::assertSame(['product-grid'], $off->get(ThemeBlockLoss::class)->onChoosing('default'));
    }

    /** It is hidden from the picker alone, and pages may hold it. */
    public function testABlockTypeThatIsNotActiveCounts(): void
    {
        $this->connection()->getPDO()->exec("UPDATE block_types SET active = FALSE WHERE slug = 'losscard'");
        $this->choose($this->theme(self::CARD));

        self::assertSame(['losscard'], $this->loss()->onChoosing('default'));
    }

    /** The same names as the loader that blocks() asks, whatever is in the folder. */
    public function testItFindsWhatTheSiteFinds(): void
    {
        $theme = $this->theme([
            'templates/blocks/losscard.twig' => '',
            'templates/blocks/lossbroken.twig' => '{% if %}',
            'templates/blocks/LossUpper.twig' => 'x',
            'templates/blocks/lossdir.twig/inside.twig' => 'x',
            'templates/blocks/deep/lossdeep.twig' => 'x',
            'templates/blocks/losstext.txt' => 'x',
            'templates/blocks/lossfile.twig.bak' => 'x',
        ]);
        $this->edit($theme, 'lossedit', 'x');
        $this->edit($theme, 'lossrefused', self::REFUSED);
        $this->edit($theme, 'losssyntax', '{% if %}');
        $this->edit($theme, 'LossCapital', 'x');
        // A theme that somebody shares its blocks with, by a link.
        $linked = $this->theme();
        $this->links[] = $this->themeDir($linked) . '/templates/blocks';
        @mkdir($this->themeDir($linked) . '/templates');
        symlink($this->themeDir($theme) . '/templates/blocks', $this->links[0]);

        $slugs = ['losscard', 'lossbroken', 'lossupper', 'lossdir', 'lossdeep', 'inside', 'losstext', 'lossfile',
            'lossedit', 'lossrefused', 'losssyntax', 'losscapital', 'hero', 'html', 'shortcode', 'lossnone'];
        $templates = $this->container()->get(BlockTemplates::class);
        foreach ([$theme, $linked, 'default'] as $name) {
            $found = $templates->of(
                $name === 'default' ? null : $this->themeDir($name),
                $this->usage('default')->overrideSources($name, '', $name),
                $slugs,
            );
            $site = $this->siteLoader($name);
            $expected = array_filter($slugs, static fn (string $slug): bool => $site->exists("blocks/{$slug}.twig"));
            self::assertEqualsCanonicalizing($expected, $found, $name);
            self::assertNotContains('lossdir', $found);
            $sorted = $found;
            sort($sorted, SORT_STRING);
            self::assertSame($sorted, $found);
        }
    }

    /** The usual case: every block is drawn by files that stay. */
    public function testWhereNothingIsLostNoTemplateEditIsReadAndNoContent(): void
    {
        $this->connection()->getPDO()->exec("DELETE FROM block_types WHERE slug LIKE 'loss%'");
        $mine = $this->theme(['templates/blocks/hero.twig' => 'its own']);
        $this->edit($mine, 'hero', 'edited');
        $this->choose($mine);
        $loss = $this->loss();
        CountingPdoStatement::$sql = [];
        $this->connection()->getPDO()->setAttribute(\PDO::ATTR_STATEMENT_CLASS, [CountingPdoStatement::class]);

        self::assertSame([], $loss->onChoosing('default'));
        $read = implode("\n", CountingPdoStatement::$sql);
        self::assertStringContainsString('block_types', $read);
        // Which blocks have an edit is asked, because one may have no block type any more.
        self::assertDoesNotMatchRegularExpression('/render_template_versions|source/', $read);
        self::assertDoesNotMatchRegularExpression('/entries|entry_|layouts|regions|saved_sections/', $read);

        CountingPdoStatement::$sql = [];
        self::assertSame([], $loss->onChoosing($mine));
        self::assertStringNotContainsString('block_types', implode("\n", CountingPdoStatement::$sql), 'no change');
    }

    private function siteLoader(string $theme): RenderTemplateLoader
    {
        $paths = (new ThemeLocator(
            $theme,
            $this->themesDir(),
            null,
            $this->container()->get(RenderContributionRegistry::class)->frozenTemplatePaths(),
            $this->container()->get(ThemeResolver::class),
        ))->activePaths();
        return new RenderTemplateLoader(
            new DatabaseTemplateLoader(
                new TemplateRepository($this->connection()),
                $this->container()->get(TemplateLinter::class),
                $paths['name'],
            ),
            new FilesystemLoader($paths['templates']),
        );
    }

    private function withCommerce(): void
    {
        if (in_array('thallo.commerce', CapabilityBaseline::off(), true)) {
            self::markTestSkipped('This run leaves Commerce off.');
        }
    }

    private function blockTypes(string ...$slugs): void
    {
        $types = $this->container()->get(BlockTypeRepository::class);
        foreach ($slugs as $slug) {
            $types->create(['slug' => $slug, 'label' => $slug, 'schema' => [['name' => 'title', 'type' => 'string']]]);
        }
    }

    private function edit(string $theme, string $block, string $source): void
    {
        (new TemplateRepository($this->connection()))->save($theme, "blocks/{$block}.twig", $source, null);
    }

    private function choose(string $theme): void
    {
        $this->container()->get(SettingsStore::class)->putMany(['theme' => $theme]);
    }

    /** @return array<string,list<string>> */
    private function onChange(string $name, ?string $dirAfter): array
    {
        return $this->loss()->onChange(
            $name,
            $dirAfter,
            $this->usage('default')->effects($name, $dirAfter !== null),
        );
    }

    private function loss(string $renderTheme = 'default', ?BlockTemplates $templates = null): TemplateBlockLoss
    {
        return new TemplateBlockLoss(
            $this->usage($renderTheme),
            $this->container()->get(ThemeResolver::class),
            $templates ?? $this->container()->get(BlockTemplates::class),
            static fn (): string => '',
            $this->container()->get(ThemePartsReader::class),
        );
    }

    /** @param list<string> $fields the fields of inner blocks */
    private static function tile(array $fields): array
    {
        return [
            'blocks/losstile.json' => json_encode(['format' => 1, 'label' => 'Tile', 'fields' => [
                ['name' => 'title', 'type' => 'string'],
                ...array_map(static fn (string $name): array => ['name' => $name, 'type' => 'blocks'], $fields),
            ]]),
            'templates/blocks/losstile.twig' => 'tile' . implode('', array_map(
                static fn (string $name): string => "<i{{ slot_attrs('{$name}') }}>{{ blocks(data.{$name}) }}</i>",
                $fields,
            )),
        ];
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
}
