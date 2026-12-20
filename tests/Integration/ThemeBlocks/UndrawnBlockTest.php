<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocks;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Bootstrap\ConfigurationLoader;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Contracts\Content\BlockTypeLabels;
use Thallo\Contracts\Delivery\EntryTargetResolver;
use Thallo\Contracts\Delivery\PreviewThemeValidator;
use Thallo\Contracts\Themes\UndrawnBlocks;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Loss\BlockPlaceSearch;
use Thallo\Core\Content\Blocks\Loss\LossWorkspaces;
use Thallo\Core\Content\Blocks\StarterBlockTypeSeeder;
use Thallo\Core\Content\Enums\ScheduleAction;
use Thallo\Core\Content\Http\Controllers\EntryController;
use Thallo\Core\Content\Http\DTOs\ApplyPreviewData;
use Thallo\Core\Content\Http\DTOs\SaveDraftData;
use Thallo\Core\Content\Preview\PreviewMinter;
use Thallo\Core\Content\Regions\RegionRepository;
use Thallo\Core\Content\Repositories\RouteRepository;
use Thallo\Core\Content\Repositories\ScheduleRepository;
use Thallo\Core\Content\Validation\ValidationException;
use Thallo\Core\Http\Controllers\RegionPreviewController;
use Thallo\Core\Http\DTOs\RegionSessionData;
use Thallo\Core\Settings\SettingsStore;
use Thallo\Core\Setup\Console\DoctorCommand;
use Thallo\Core\Setup\Doctor\Check;
use Thallo\Core\Setup\Doctor\UndrawnBlocksCheck;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\CapabilityBaseline;
use Thallo\Render\Http\Controllers\RenderController;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\Style\CompiledStyleArtifacts;
use Thallo\Render\Style\StyleCompiler;
use Thallo\Render\Templates\TemplateRepository;
use Thallo\Render\ThemeLocator;
use Thallo\Render\Themes\BlockTemplates;
use Thallo\Render\Themes\Store\ThemeResolver;
use Thallo\Render\Themes\ThemeUndrawnBlocks;
use Thallo\Render\Themes\ThemeUsage;
use Thallo\Render\TwigFactory;
use Thallo\Tenancy\System\SystemFlags;

/** A block that the theme has no template for: the editor's stage, what visitors get, and the doctor. */
final class UndrawnBlockTest extends AppTestCase
{
    use LostBlocks;

    /** Neither the default theme nor a pack has a template for `lostcard` and `lostnest`. */
    private const CARD = '<div class="thallo-preview-block" data-thallo-block="card00000001">'
        . '<div class="thallo-undrawn">Card: the current theme cannot show this block</div></div>';
    private const NEST = '<div class="thallo-preview-block" data-thallo-block="nest00000001">'
        . '<div class="thallo-undrawn">Nest: the current theme cannot show this block</div></div>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->blocksToLose();
        $this->container()->get(StarterBlockTypeSeeder::class)->seedMissing();
    }

    protected function tearDown(): void
    {
        $this->container()->get(\Glueful\Cache\CacheStore::class)->deletePattern('render:*');
        $this->container()->get(SettingsStore::class)->clearCache();
        parent::tearDown();
    }

    public function testTheStageGetsALabelledBoxAndAVisitorTheSameCommentAsBefore(): void
    {
        $entry = $this->publishedPage([self::card(), self::text()]);

        $stage = $this->stage($entry);
        self::assertStringContainsString(self::CARD, $stage);
        self::assertStringContainsString('data-thallo-block="text00000001"', $stage);
        self::assertStringNotContainsString('Missing block template', $stage);

        $public = (string) $this->handle(Request::create('/pfrep/undrawn'))->getContent();
        $review = $this->stage($entry, false);
        foreach ([$public, $review] as $html) {
            self::assertStringContainsString('Words', $html);
            self::assertStringNotContainsString('thallo-undrawn', $html);
            self::assertStringNotContainsString('cannot show', $html);
        }

        $comment = '<!-- thallo: no template for block "lostcard" -->';
        $marker = '<div style="border:1px dashed red;padding:.5rem">Missing block template: '
            . 'blocks/lostcard.twig</div>';
        self::assertSame($comment, $this->blocks('none', [self::card()]));
        self::assertSame($marker, $this->blocks('none', [self::card()], true));
        self::assertSame(self::CARD, $this->blocks('entry', [self::card()]));
        self::assertSame(self::CARD, $this->blocks('entry', [self::card()], true));
    }

    public function testABlockInsideOneHasNoPlaceOnTheStageAndIsNotMentioned(): void
    {
        self::assertSame(self::NEST, $this->blocks('entry', [self::nested()]));
    }

    /** Without an id there is nothing to select, and the stage has what it had. */
    public function testABlockWithoutAnIdGetsNoBox(): void
    {
        $block = self::card();
        unset($block['id']);
        self::assertSame(
            '<!-- thallo: no template for block "lostcard" -->',
            $this->blocks('entry', [$block]),
        );
    }

    public function testTheLabelIsEscapedAndATypeThatIsGoneGoesByItsSlug(): void
    {
        $this->rename('lostcard', 'Till & <b>"Co"</b>');
        self::assertStringContainsString(
            '<div class="thallo-undrawn">Till &amp; &lt;b&gt;&quot;Co&quot;&lt;/b&gt;: the current theme cannot',
            $this->blocks('entry', [self::card()]),
        );

        $this->types()->deleteBySlug('lostcard');
        self::assertStringContainsString(
            '<div class="thallo-undrawn">lostcard: the current theme cannot show this block</div>',
            $this->blocks('entry', [self::card()]),
        );
        self::assertStringContainsString(
            '>lostcard: the current theme cannot show this block<',
            $this->blocks('entry', [self::card()], false, false),
            'without anybody to ask for the labels',
        );
    }

    /** One that is only hidden from the picker is drawn by its template as always. */
    public function testASwitchedOffBlockTypeGetsTheBoxOnlyWithoutATemplate(): void
    {
        $text = $this->blocks('entry', [self::text()]);
        $this->connection()->getPDO()
            ->exec("UPDATE block_types SET active = FALSE WHERE slug IN ('lostcard', 'rich_text')");

        self::assertSame(self::CARD, $this->blocks('entry', [self::card()]));
        self::assertSame($text, $this->blocks('entry', [self::text()]));
        self::assertStringContainsString('Words', $text);
    }

    public function testABlockOfASwitchedOffExtensionGetsTheBox(): void
    {
        $off = $this->withoutCommerce();
        $grid = ['id' => 'grid00000001', 'type' => 'product-grid', 'data' => [], 'settings' => []];
        $extension = $off->get(RenderContextExtension::class);
        $extension->resetPerRenderState();
        $extension->setAnnotationScope('entry');
        try {
            $html = $extension->blocks($off->get(TwigFactory::class)->environment(), [], [$grid]);
        } finally {
            $extension->setAnnotationScope('none');
        }
        self::assertMatchesRegularExpression(
            '~^<div class="thallo-preview-block" data-thallo-block="grid00000001">'
                . '<div class="thallo-undrawn">[^<]+: the current theme cannot show this block</div></div>$~',
            $html,
        );
    }

    public function testTheHeadersStageHasItTooAndItsPageHasNot(): void
    {
        $page = $this->publishedPage([['id' => 'card00000009'] + self::card()]);
        $this->container()->get(RegionRepository::class)->save('header', [self::card()], [], self::USER);
        $session = $this->container()->get(RegionPreviewController::class)->session(new RegionSessionData($page));
        $token = json_decode((string) $session->getContent(), true)['data']['token'];

        $stage = $this->rendered("/_preview/{$token}?canvas=1", $token);
        self::assertStringContainsString(self::CARD, $stage);
        self::assertSame(1, substr_count($stage, 'thallo-undrawn'), 'the page is only shown there');
        self::assertStringNotContainsString('thallo-undrawn', $this->stage($page, false));
        self::assertSame(1, substr_count($this->stage($page), 'thallo-undrawn'), 'and here the header');
    }

    public function testAPageWithOneOpensSavesAndPublishes(): void
    {
        $entry = $this->publishedPage([self::card(), self::nest()]);
        $token = $this->container()->get(PreviewMinter::class)->mint($entry, 'en');
        $editor = $this->container()->get(EntryController::class);
        $request = Request::create('/');
        $request->attributes->set('user', ['uuid' => self::USER]);

        $opened = json_decode((string) $editor->getDraft($request, $entry, 'en')->getContent(), true)['data'];
        $fields = $opened['draft']['fields'] ?? $opened['fields'];
        self::assertSame('lostcard', $fields['body'][0]['type']);

        $fields['body'][0]['data']['title'] = 'Edited';
        $fields['body'] = array_reverse($fields['body']);
        $applied = $editor->applyPreview(new ApplyPreviewData($token, $fields), $request, $entry, 'en');
        self::assertSame(200, $applied->getStatusCode(), (string) $applied->getContent());
        $stage = $this->rendered("/_preview/{$token}?canvas=1", $token);
        self::assertStringContainsString(self::NEST . self::CARD, $stage);

        $saved = $editor->saveDraft(
            new SaveDraftData($fields, $this->lockOf($entry)),
            $request,
            $entry,
            'en',
        );
        self::assertSame(200, $saved->getStatusCode(), (string) $saved->getContent());
        $this->publisher()->publish($entry, 'en', self::USER);
        $stored = json_decode((string) $this->row(
            'entry_versions',
            ['uuid' => $this->publishedVersionUuid($entry)],
        )['fields'], true);
        self::assertSame('Edited', $stored['body'][1]['data']['title']);
        self::assertSame('card00000002', $stored['body'][0]['data']['inner'][0]['data']['inner'][0]['id']);
    }

    public function testDoctorStillReportsPublishedBlocksBeforeTheOwnershipMigration(): void
    {
        $this->publishedPage([self::card()]);
        $this->connection()->transaction(function (): void {
            $pdo = $this->connection()->getPDO();
            $pdo->exec('ALTER TABLE theme_blocks RENAME TO pending_theme_blocks');
            $check = $this->doctor();
            $pdo->exec('ALTER TABLE pending_theme_blocks RENAME TO theme_blocks');

            self::assertSame(Check::WARN, $check->status);
            self::assertStringContainsString(
                'Published blocks the theme cannot show: 1 place (Card).',
                $check->message,
            );
        });
    }

    public function testDoctorCountsThem(): void
    {
        self::assertSame(Check::OK, $this->doctor()->status);

        // The Theme editor's template is what draws it, until somebody deletes that.
        $templates = new TemplateRepository($this->connection());
        $templates->save('default', 'blocks/lostcard.twig', 'card', null);
        $this->publishedPage([self::card()]);
        $this->region('footer', [self::nested()]);
        $this->layout('pfrep', [['id' => 'card00000003'] + self::card(), ...self::body()]);
        $check = $this->doctor();
        self::assertSame(Check::WARN, $check->status);
        self::assertStringContainsString('1 place (Nest)', $check->message);

        $templates->deactivate('default', 'blocks/lostcard.twig');
        $check = $this->doctor();
        self::assertSame('undrawn-blocks', $check->name);
        self::assertSame(Check::WARN, $check->status);
        self::assertStringContainsString(
            'Published blocks the theme cannot show: 3 places (Card, Nest).',
            $check->message,
        );
        self::assertStringNotContainsString('not all content', $check->message);

        $command = new CommandTester(new DoctorCommand($this->container(), self::$app));
        self::assertSame(0, $command->execute([]), $command->getDisplay());
        self::assertStringContainsString('undrawn-blocks', $command->getDisplay());
    }

    public function testDoctorCountsTheBlocksOfASwitchedOffExtension(): void
    {
        $off = $this->withoutCommerce();
        $grid = ['id' => 'grid00000001', 'type' => 'product-grid', 'data' => [], 'settings' => []];
        $this->region('footer', [$grid]);

        self::assertSame(Check::OK, $this->doctor()->status);
        $check = $off->get(UndrawnBlocksCheck::class)->run();
        self::assertSame(Check::WARN, $check->status);
        self::assertStringContainsString(': 1 place (', $check->message);
    }

    /** What nobody will see is no warning: a draft that is not scheduled, and a saved section. */
    public function testDoctorCountsWhatVisitorsSeeOrWillSee(): void
    {
        $entry = $this->draft([self::card()]);
        $this->section(self::card());
        $check = $this->doctor();
        self::assertSame(Check::OK, $check->status);
        self::assertStringStartsWith('The theme shows every published block.', $check->message);

        $this->container()->get(ScheduleRepository::class)
            ->schedule($entry, 'en', ScheduleAction::Publish, '2030-01-01T00:00:00Z', self::USER);
        $check = $this->doctor();
        self::assertSame(Check::WARN, $check->status);
        self::assertStringContainsString(': 1 place (Card), 1 of them a scheduled draft.', $check->message);
    }

    /** Drafts that nobody sees take none of the time: here it is enough for one document. */
    public function testDoctorLooksAtNoDraftThatNobodySees(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->draft([['id' => "card0000001{$i}"] + self::card()]);
        }
        $this->region('footer', [self::card()]);
        $check = $this->slowDoctor()->run(0.5);
        self::assertStringContainsString('1 place (Card)', $check->message);
    }

    /** The database says that a block is there, and the time ends before its place is found. */
    public function testDoctorWarnsOfBlocksItHadNoTimeToFind(): void
    {
        $this->publishedPage([self::text()]);
        $this->region('footer', [self::card()]);

        $check = $this->slowDoctor()->run(0.5);
        self::assertSame(Check::WARN, $check->status, $check->message);
        self::assertStringContainsString('may be in published content: Card.', $check->message);
        self::assertStringContainsString('not all content was looked at', $check->message);
    }

    public function testDoctorNamesTheWorkspacesItDidNotReach(): void
    {
        $check = $this->slowDoctor([
            ['uuid' => '', 'name' => 'First', 'active' => true],
            ['uuid' => 'second000001', 'name' => 'Second', 'active' => true],
            ['uuid' => 'third0000001', 'name' => 'Third', 'active' => true],
        ])->run(0.5);
        self::assertStringContainsString('Not reached: Second, Third.', $check->message);
        self::assertStringNotContainsString('First', $check->message);
    }

    /** A site without pages of its own shows no block, and nothing is wrong with it. */
    public function testDoctorHasNoRowWhereTheSiteRendersNoPages(): void
    {
        $this->publishedPage([self::card()]);
        $app = self::bootAppWithConfigOverride('thallo', ['capabilities' => ['thallo.render' => false]]);
        $command = new CommandTester(new DoctorCommand($app->getContainer(), $app));
        $command->execute([]);
        self::assertStringNotContainsString('undrawn-blocks', $command->getDisplay());
        self::assertStringNotContainsString('cannot show', $command->getDisplay());
    }

    public function testDoctorSaysWhenTheThemeCannotBeRead(): void
    {
        $this->publishedPage([self::card()]);
        $name = 'broken' . bin2hex(random_bytes(4));
        $records = $this->appContext()->getBasePath() . '/themes/.installed';
        $isNew = !is_dir($records);
        if ($isNew) {
            mkdir($records);
        }
        file_put_contents("{$records}/{$name}.json", '{');
        try {
            $check = $this->check(new ThemeUndrawnBlocks(
                new ThemeUsage(
                    $this->connection(),
                    $this->container()->get(SystemFlags::class),
                    $this->container()->get(PreviewThemeValidator::class),
                    $this->container()->get(ThemeResolver::class),
                    $name,
                ),
                $this->container()->get(ThemeResolver::class),
                $this->container()->get(BlockTemplates::class),
            ))->run();
        } finally {
            unlink("{$records}/{$name}.json");
            if ($isNew) {
                rmdir($records);
            }
        }
        self::assertSame(Check::WARN, $check->status);
        self::assertStringContainsString('could not tell', $check->message);
        self::assertStringNotContainsString('shows every', $check->message);
    }

    /** Content is not the deploy's business: an editor can change it at any time. */
    public function testTheRowNeverFailsTheCommand(): void
    {
        $this->publishedPage([self::card()]);
        $base = sys_get_temp_dir() . '/thallo-doctor-strict-' . bin2hex(random_bytes(4));
        mkdir("{$base}/storage/cache/style", 0755, true);
        mkdir("{$base}/config");
        $env = ['APP_ENV=testing', 'DB_DRIVER=pgsql', 'APP_KEY=x', 'TOKEN_SALT=x', 'JWT_KEY=x'];
        foreach (['HOST', 'PORT', 'DATABASE', 'USERNAME', 'PASSWORD', 'SCHEMA'] as $key) {
            $env[] = "DB_PGSQL_{$key}=" . (string) env("DB_PGSQL_{$key}", '');
        }
        file_put_contents("{$base}/.env", implode("\n", $env) . "\n");
        $vocabulary = (new ThemeLocator('default', "{$base}/themes"))->vocabulary();
        $artifact = "{$base}/storage/cache/style/"
            . CompiledStyleArtifacts::fileName(StyleCompiler::hash($vocabulary));
        touch($artifact);
        $context = new ApplicationContext($base);
        $context->setConfigLoader(new ConfigurationLoader($base, 'testing'));
        $command = new CommandTester(new DoctorCommand($this->container(), $context));
        try {
            $exit = $command->execute(['--strict' => true]);
            self::assertSame(0, $exit, $command->getDisplay());
            self::assertMatchesRegularExpression('/WARN \W*undrawn-blocks/u', $command->getDisplay());
            self::assertSame(1, substr_count($command->getDisplay(), 'WARN'), $command->getDisplay());

            unlink($artifact);
            self::assertSame(1, $command->execute(['--strict' => true]), $command->getDisplay());
            self::assertSame(2, substr_count($command->getDisplay(), 'WARN'));
            self::assertSame(0, $command->execute([]));
        } finally {
            exec('rm -rf ' . escapeshellarg($base));
        }
    }

    /** One whose type exists is edited and moved; one whose type is gone can only be taken out. */
    public function testABlockWhoseTypeIsGoneCanOnlyBeDeleted(): void
    {
        $entry = $this->draft([self::card(), self::text()]);
        $editor = $this->container()->get(EntryController::class);
        $request = Request::create('/');
        $request->attributes->set('user', ['uuid' => self::USER]);
        $save = fn (array $body): int => $editor->saveDraft(
            new SaveDraftData(['title' => 'A page', 'body' => $body], $this->lockOf($entry)),
            $request,
            $entry,
            'en',
        )->getStatusCode();
        $edited = self::card();
        $edited['data']['title'] = 'Edited';
        self::assertSame(200, $save([self::text(), $edited]));

        $this->types()->deleteBySlug('lostcard');
        $this->types()->resetSchemaMemo();
        try {
            $refused = $save([$edited, self::text()]);
        } catch (ValidationException) {
            $refused = 422;
        }
        self::assertSame(422, $refused);
        self::assertSame(200, $save([self::text()]));
    }

    /** Its type is deleted, and the place holds it still. */
    public function testDoctorCountsBlocksWhoseTypeIsGone(): void
    {
        $this->region('footer', [self::card(), self::text()]);
        $this->region('header', [self::nested()]);
        $this->types()->deleteBySlug('lostcard');
        $check = $this->doctor();
        self::assertStringContainsString('2 places (Nest, lostcard (deleted block type))', $check->message);

        // With a template it is drawn all the same.
        (new TemplateRepository($this->connection()))->save('default', 'blocks/lostcard.twig', 'card', null);
        self::assertStringContainsString('1 place (Nest)', $this->doctor()->message);
    }

    public function testDoctorSaysWhenItDidNotLookAtEverything(): void
    {
        $this->publishedPage([self::card()]);
        for ($i = 0; $i < 3; $i++) {
            $this->draft([['id' => "card0000001{$i}"] + self::card()]);
        }
        $check = $this->doctor(0.0);
        self::assertStringContainsString('not all content was looked at', $check->message);

        $check = $this->doctor(60.0);
        self::assertStringNotContainsString('not all content was looked at', $check->message);
    }

    private function doctor(float $seconds = 10.0): Check
    {
        $this->types()->resetSchemaMemo();
        return $this->container()->get(UndrawnBlocksCheck::class)->run($seconds);
    }

    private function check(UndrawnBlocks $undrawn): UndrawnBlocksCheck
    {
        return new UndrawnBlocksCheck(
            $this->connection(),
            $undrawn,
            $this->container()->get(BlockPlaceSearch::class),
            $this->types(),
            $this->container()->get(LossWorkspaces::class),
        );
    }

    /**
     * One whose question about the theme takes the rest of half a second: what comes after it has time for one
     * document.
     *
     * @param ?list<array{uuid: string, name: string, active: bool}> $workspaces
     */
    private function slowDoctor(?array $workspaces = null): UndrawnBlocksCheck
    {
        $this->types()->resetSchemaMemo();
        $real = $this->container()->get(UndrawnBlocks::class);
        return $this->check(new class ($real, $workspaces) implements UndrawnBlocks {
            public function __construct(private readonly UndrawnBlocks $real, private readonly ?array $workspaces)
            {
            }

            public function workspaces(): array
            {
                return $this->workspaces ?? $this->real->workspaces();
            }

            public function among(string $workspace, array $slugs): array
            {
                usleep(600_000);
                return $this->real->among($workspace, $slugs);
            }
        });
    }

    private function types(): BlockTypeRepository
    {
        return $this->container()->get(BlockTypeRepository::class);
    }

    private function rename(string $slug, string $label): void
    {
        $this->connection()->table('block_types')->where('slug', '=', $slug)->update(['label' => $label]);
    }

    private function withoutCommerce(): ContainerInterface
    {
        if (in_array('thallo.commerce', CapabilityBaseline::off(), true)) {
            self::markTestSkipped('This run leaves Commerce off.');
        }
        if ($this->types()->findBySlug('product-grid') === null) {
            $this->types()->create(['slug' => 'product-grid', 'label' => 'Product grid', 'schema' => []]);
        }
        return self::bootAppWithConfigOverride('thallo', [
            'capabilities' => ['thallo.commerce' => false, 'thallo.accounts' => false],
        ])->getContainer();
    }

    /** @param list<array<string,mixed>> $body */
    private function publishedPage(array $body): string
    {
        $entry = $this->draft($body);
        (new RouteRepository($this->connection()))->assign($entry, $this->replaceType, 'en', 'undrawn');
        $this->publisher()->publish($entry, 'en', self::USER);
        return $entry;
    }

    private function stage(string $entry, bool $isCanvas = true): string
    {
        $token = $this->container()->get(PreviewMinter::class)->mint($entry, 'en');
        return $this->rendered("/_preview/{$token}" . ($isCanvas ? '?canvas=1' : ''), $token);
    }

    private function rendered(string $uri, string $token): string
    {
        $answer = $this->container()->get(RenderController::class)->preview(Request::create($uri), $token);
        self::assertSame(200, $answer->getStatusCode());
        return (string) $answer->getContent();
    }

    /** @param list<array<string,mixed>> $blocks */
    private function blocks(string $scope, array $blocks, bool $isDebug = false, bool $hasLabels = true): string
    {
        $extension = new RenderContextExtension(
            null,
            $this->container()->get(EntryTargetResolver::class),
            debug: $isDebug,
            blockLabels: $hasLabels ? $this->container()->get(BlockTypeLabels::class) : null,
        );
        $extension->setAnnotationScope($scope);
        return $extension->blocks($this->container()->get(TwigFactory::class)->environment(), [], $blocks);
    }

    /** One in one in another, beside the card: no id may be there twice. @return array<string,mixed> */
    private static function nest(): array
    {
        $nested = self::nested();
        $nested['data']['inner'][0]['data']['inner'][0]['id'] = 'card00000002';
        return $nested;
    }

    /** @return array<string,mixed> */
    private static function text(): array
    {
        return ['id' => 'text00000001', 'type' => 'rich_text', 'data' => ['body' => '<p>Words</p>'],
            'settings' => []];
    }
}
