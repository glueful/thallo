<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Content;

use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\StarterBlockTypeSeeder;
use Thallo\Core\Content\Layouts\LayoutRepository;
use Thallo\Core\Content\Layouts\LayoutWriteLock;
use Thallo\Core\Content\Patterns\SavedSectionRepository;
use Thallo\Core\Content\Regions\RegionRepository;
use Thallo\Core\Content\Repositories\ContentTypeRepository;
use Thallo\Core\Content\Repositories\EntryRepository;
use Thallo\Core\Content\Repositories\VersionRepository;
use Thallo\Core\Content\Style\Conversion\ConversionTables;
use Thallo\Core\Content\Style\Conversion\DecisionsFile;
use Thallo\Core\Content\Style\Conversion\SettingsConversion;
use Thallo\Core\Content\Validation\FieldValidator;
use Thallo\Core\Content\Schema\ContentTypeSchema;
use Thallo\Core\Providers\CoreServiceProvider;
use Thallo\Core\Tests\Support\AppTestCase;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;
use Thallo\Render\TwigFactory;
use Thallo\Render\RenderContextExtension;
use Thallo\Render\ThemeLocator;

/**
 * Overlay control spec, Part 3, through provision's conversion path: every live Container moves its
 * Content-tab Overlay into its own style where that is proven to draw the same, and keeps it
 * (reported, never blocking) where it is not. History is not rewritten. The field definitions
 * leave the Container type only when no Container anywhere still carries the fields and the
 * definitions are the ones this release shipped.
 */
final class OverlayConversionTest extends AppTestCase
{
    use SyncsBlockStyleDeclarations;

    private string $type = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->container()->get(StarterBlockTypeSeeder::class)->seedMissing();
        $this->syncBlockStyleDeclarations();
        $this->type = (new ContentTypeRepository($this->connection()))->create([
            'slug' => 'page',
            'name' => 'Page',
            'public_delivery' => true,
            'schema' => [
                ['name' => 'title', 'type' => 'string', 'required' => true],
                ['name' => 'body', 'type' => 'blocks'],
            ],
        ]);
        $this->installLegacyContainer();
    }

    /** The Container type as an install upgraded from the previous release has it. */
    private function installLegacyContainer(?array $overlay = null): void
    {
        $repo = $this->container()->get(BlockTypeRepository::class);
        $row = $repo->findBySlug('container');
        self::assertNotNull($row);
        $schema = array_values(array_filter(
            (array) $row['schema'],
            static fn (array $f): bool => !in_array($f['name'] ?? null, ['overlay', 'overlay_opacity'], true),
        ));
        $legacy = ConversionTables::overlayLegacyDefinitions();
        if ($overlay !== null) {
            $legacy[0] = $overlay;
        }
        array_splice($schema, count($schema) - 1, 0, $legacy);
        $repo->applyMigratedSchema((string) $row['uuid'], $schema);
    }

    /** @return list<string> the Container type's field names */
    private function containerFields(): array
    {
        $row = $this->container()->get(BlockTypeRepository::class)->findBySlug('container');
        return array_column((array) $row['schema'], 'name');
    }

    private static function block(string $id, array $data, array $style = []): array
    {
        return [
            'id' => $id,
            'type' => 'container',
            'data' => $data + ['content' => []],
            'settings' => $style === [] ? [] : ['style' => $style],
        ];
    }

    private static function darkSeventyFive(string $id): array
    {
        return self::block($id, ['overlay' => 'dark', 'overlay_opacity' => '75']);
    }

    private static function choice(string $v): array
    {
        return ['type' => 'choice', 'value' => $v];
    }

    /** Provision's conversion, built as the container builds it (fresh: another suite may pin its own). */
    private function conversion(): SettingsConversion
    {
        return CoreServiceProvider::makeSettingsConversion($this->container());
    }

    /** Provision's conversion step: evaluate, refuse on unresolved, apply. */
    private function provision(): array
    {
        $evaluation = $this->conversion()->evaluate(new DecisionsFile());
        self::assertSame(0, $evaluation['unresolved'], 'a retained block never stops provision');
        $result = $this->conversion()->apply($evaluation);
        return ['evaluation' => $evaluation, 'result' => $result];
    }

    private function entries(): EntryRepository
    {
        $types = new ContentTypeRepository($this->connection());
        return new EntryRepository($this->connection(), $this->appContext(), $types);
    }

    private function versions(): VersionRepository
    {
        return new VersionRepository($this->connection());
    }

    /** An entry whose draft holds `$draft` and whose published version holds `$published`. */
    private function entry(array $draft, array $published, ?array $older = null): string
    {
        $uuid = $this->entries()->createEntry($this->type, 'en', 1, 'user1');
        $this->entries()->saveDraft($uuid, 'en', ['title' => 'T', 'body' => $draft], 1, 0, 'user1');
        $versions = $this->versions();
        if ($older !== null) {
            $versions->appendVersion($uuid, 'en', $versions->reserveNextVersionNumber($uuid, 'en'), [
                'title' => 'T', 'body' => $older,
            ], 1, 'user1');
        }
        $version = $versions->appendVersion($uuid, 'en', $versions->reserveNextVersionNumber($uuid, 'en'), [
            'title' => 'T', 'body' => $published,
        ], 1, 'user1');
        $versions->pin($uuid, 'en', $version, 'user1');
        return $uuid;
    }

    private function region(array $blocks): void
    {
        (new RegionRepository($this->connection()))->save('header', $blocks, [], 'user1');
    }

    private function section(array $block): string
    {
        return $this->container()->get(SavedSectionRepository::class)
            ->create('Hero', 'Saved', null, $block, null, null);
    }

    private function layout(array $blocks): void
    {
        $this->container()->get(LayoutWriteLock::class)->within('entry', 'page', fn (): int => $this->container()
            ->get(LayoutRepository::class)->saveExpected('entry', 'page', $blocks, [], 0, null));
    }

    private function draftBlocks(string $uuid): array
    {
        return $this->entries()->findDraft($uuid, 'en')['fields']['body'];
    }

    private function publishedBlocks(string $uuid): array
    {
        $pin = $this->versions()->findPublication($uuid, 'en');
        return $this->versions()->findVersionByUuid((string) $pin['version_uuid'])['fields']['body'];
    }

    private function regionBlocks(): array
    {
        $row = $this->connection()->table('regions')->where('slug', '=', 'header')->first();
        return json_decode((string) $row['blocks'], true);
    }

    private function sectionBlock(string $id): array
    {
        return $this->container()->get(SavedSectionRepository::class)->find($id)['block'];
    }

    private function layoutBlocks(): array
    {
        return $this->container()->get(LayoutRepository::class)->find('entry', 'page')['blocks'];
    }

    /** The block moved: Dark/75 in its own style at base, no Content fields left. */
    private static function assertMoved(array $block): void
    {
        self::assertArrayNotHasKey('overlay', $block['data']);
        self::assertArrayNotHasKey('overlay_opacity', $block['data']);
        self::assertSame(self::choice('dark'), $block['settings']['style']['overlay']['tone']['base']);
        self::assertSame(self::choice('75'), $block['settings']['style']['overlay']['opacity']['base']);
    }

    /** @return array<string,mixed> every revision counter a write would move */
    private function counters(string $uuid, string $section): array
    {
        return [
            'draft' => $this->entries()->findDraft($uuid, 'en')['lock_version'],
            'versions' => $this->connection()->table('entry_versions')->where('entry_uuid', '=', $uuid)->count(),
            'publication' => $this->versions()->findPublication($uuid, 'en')['version_uuid'],
            'region' => $this->connection()->table('regions')->where('slug', '=', 'header')->first()['lock_version'],
            'section' => $this->container()->get(SavedSectionRepository::class)->find($section)['lock_version'],
            'layout' => $this->container()->get(LayoutRepository::class)->version('entry', 'page'),
        ];
    }

    public function testADraftAPublicationARegionASavedSectionAndALayoutEachConvert(): void
    {
        $uuid = $this->entry([self::darkSeventyFive('draftblock01')], [self::darkSeventyFive('pubblock0001')]);
        $this->region([self::darkSeventyFive('regionblock1')]);
        $section = $this->section(self::darkSeventyFive('sectblock001'));
        $this->layout([self::darkSeventyFive('layoutblock1')]);

        $run = $this->provision();
        self::assertSame(5, $run['result']['converted']);
        self::assertSame([], $run['result']['kept_definitions']);
        self::assertMoved($this->draftBlocks($uuid)[0]);
        self::assertMoved($this->publishedBlocks($uuid)[0]);
        self::assertMoved($this->regionBlocks()[0]);
        self::assertMoved($this->sectionBlock($section));
        self::assertMoved($this->layoutBlocks()[0]);
        self::assertNotContains('overlay', $this->containerFields());
        self::assertNotContains('overlay_opacity', $this->containerFields());
    }

    public function testAConvertedPublicationKeepsItsPublicationDateAndPublisher(): void
    {
        $uuid = $this->entry([self::darkSeventyFive('draftblock01')], [
            self::block('pubnone00001', ['overlay' => 'none', 'overlay_opacity' => '50']),
        ]);
        $this->connection()->table('entry_publications')->where('entry_uuid', '=', $uuid)
            ->update(['published_at' => '2026-07-01 09:00:00', 'published_by' => 'user1']);
        $before = $this->versions()->findPublication($uuid, 'en');

        $this->provision();

        $after = $this->versions()->findPublication($uuid, 'en');
        self::assertNotSame($before['version_uuid'], $after['version_uuid'], 'the conversion wrote a new version');
        self::assertArrayNotHasKey('overlay', $this->publishedBlocks($uuid)[0]['data']);
        self::assertStringStartsWith('2026-07-01 09:00:00', (string) $after['published_at']);
        self::assertSame('user1', $after['published_by']);
    }

    public function testATrashedEntryConvertsSoARestoreKeepsItsOverlay(): void
    {
        $uuid = $this->entry([self::darkSeventyFive('draftblock01')], [self::darkSeventyFive('pubblock0001')]);
        $this->entries()->softDelete($uuid);

        $this->provision();

        self::assertMoved($this->draftBlocks($uuid)[0]);
        self::assertMoved($this->publishedBlocks($uuid)[0]);
        self::assertNotContains('overlay', $this->containerFields(), 'nothing carries the fields');
        self::assertSame(0, $this->connection()->table('entry_references')
            ->where('source_entry_uuid', '=', $uuid)->count(), 'a trashed entry gains no references');
    }

    public function testOnceTheFieldsAreRetiredAWorkspaceIsNoLongerScanned(): void
    {
        $this->entry([self::darkSeventyFive('draftblock01')], [self::darkSeventyFive('pubblock0001')]);
        $this->provision();
        self::assertNotContains('overlay', $this->containerFields());
        // Written after retirement (the API still accepts the keys this cycle): drawn through the
        // template's fallback, and not worth a scan of every document on every provision.
        $this->entry([self::darkSeventyFive('lateblock001')], [self::darkSeventyFive('latepub00001')]);
        self::assertSame(0, $this->conversion()->evaluate(new DecisionsFile())['pending']);
    }

    public function testARunThatOnlyKeepsBlocksOverwritesOneReport(): void
    {
        $reset = self::block('resetblock01', ['overlay' => 'dark', 'overlay_opacity' => '75'], [
            'overlay' => ['opacity' => ['base' => ['type' => 'reset']]],
        ]);
        $this->entry([$reset, self::darkSeventyFive('movedblock01')], [$reset]);
        $first = $this->conversion()->evaluate(new DecisionsFile());
        self::assertMatchesRegularExpression(
            '~^/site/storage/conversion/report-\d{8}-\d{6}\.jsonl$~',
            SettingsConversion::reportPath($first, '/site'),
        );
        $this->conversion()->apply($first);
        $again = $this->conversion()->evaluate(new DecisionsFile());
        self::assertGreaterThan(0, $again['pending'], 'the kept block is still read');
        self::assertSame('/site/storage/conversion/retained.jsonl', SettingsConversion::reportPath($again, '/site'));
    }

    public function testANestedContainerConverts(): void
    {
        $outer = self::block('outerblock01', ['content' => [self::darkSeventyFive('innerblock01')]]);
        $uuid = $this->entry([$outer], [$outer]);
        $this->provision();
        self::assertMoved($this->draftBlocks($uuid)[0]['data']['content'][0]);
    }

    public function testARetainedEntryVersionKeepsItsData(): void
    {
        $uuid = $this->entry(
            [self::darkSeventyFive('draftblock01')],
            [self::darkSeventyFive('pubblock0001')],
            [self::darkSeventyFive('oldblock0001')],
        );
        $this->provision();
        $rows = $this->connection()->table('entry_versions')->where('entry_uuid', '=', $uuid)
            ->orderBy('version', 'ASC')->get();
        $oldest = json_decode((string) $rows[0]['fields'], true);
        self::assertSame('dark', $oldest['body'][0]['data']['overlay'], 'history is not rewritten');
        self::assertSame('75', $oldest['body'][0]['data']['overlay_opacity']);
    }

    public function testOneRetainedBlockKeepsTheFieldDefinitionsAndIsReported(): void
    {
        $reset = self::block('resetblock01', ['overlay' => 'dark', 'overlay_opacity' => '75'], [
            'overlay' => ['opacity' => ['base' => ['type' => 'reset']]],
        ]);
        $uuid = $this->entry([$reset, self::darkSeventyFive('movedblock01')], [$reset]);

        $run = $this->provision();
        $draft = $this->draftBlocks($uuid);
        self::assertSame('dark', $draft[0]['data']['overlay'], 'a retained block keeps its fields');
        self::assertSame(['type' => 'reset'], $draft[0]['settings']['style']['overlay']['opacity']['base']);
        self::assertMoved($draft[1]);
        self::assertContains('overlay', $this->containerFields());
        self::assertContains('overlay_opacity', $this->containerFields());

        $retained = array_values(array_filter(
            $run['evaluation']['report']->lines(),
            static fn (array $l): bool => $l['status'] === 'retained',
        ));
        self::assertNotEmpty($retained);
        self::assertSame('resetblock01', $retained[0]['block_id']);
        self::assertSame('reset', $retained[0]['reason']);
        self::assertSame([[
            'workspace' => null, 'block_type' => 'container', 'fields' => ['overlay', 'overlay_opacity'],
            'reason' => 'in_use',
        ]], $run['result']['kept_definitions'], 'the migration reports the definitions it kept');
    }

    public function testACustomisedDefinitionStays(): void
    {
        $this->installLegacyContainer(['name' => 'overlay', 'type' => 'enum',
            'enum' => ['none', 'light', 'dark', 'sepia'], 'group' => 'Background']);
        $uuid = $this->entry([self::darkSeventyFive('draftblock01')], [self::darkSeventyFive('pubblock0001')]);
        $run = $this->provision();
        self::assertMoved($this->draftBlocks($uuid)[0]);
        self::assertContains('overlay', $this->containerFields());
        self::assertContains('overlay_opacity', $this->containerFields());
        self::assertSame([[
            'workspace' => null, 'block_type' => 'container', 'fields' => ['overlay', 'overlay_opacity'],
            'reason' => 'customised',
        ]], $run['result']['kept_definitions'], 'the migration reports the definitions it kept');
        self::assertSame(
            ['The container block type keeps its overlay and overlay_opacity fields: their definitions were '
                . 'customised, so they are left for you to remove.'],
            SettingsConversion::keptDefinitionLines($run['result']['kept_definitions']),
        );
    }

    public function testRetainedThenMoreContentConvertsTheNewAndKeepsTheDefinitions(): void
    {
        $reset = self::block('resetblock01', ['overlay' => 'dark'], [
            'overlay' => ['tone' => ['md' => ['type' => 'reset'], 'base' => self::choice('light')]],
        ]);
        $this->entry([$reset], [$reset]);
        $this->provision();

        $later = $this->entry([self::darkSeventyFive('laterblock01')], [self::darkSeventyFive('laterpub0001')]);
        $run = $this->provision();
        self::assertMoved($this->draftBlocks($later)[0]);
        self::assertContains('overlay', $this->containerFields());
        $retained = array_column(array_filter(
            $run['evaluation']['report']->lines(),
            static fn (array $l): bool => $l['status'] === 'retained',
        ), 'block_id');
        self::assertContains('resetblock01', $retained, 'the retained block is listed again');
    }

    public function testASecondProvisionWritesNothing(): void
    {
        $uuid = $this->entry([self::darkSeventyFive('draftblock01')], [self::darkSeventyFive('pubblock0001')]);
        $this->region([self::darkSeventyFive('regionblock1')]);
        $section = $this->section(self::darkSeventyFive('sectblock001'));
        $this->layout([self::darkSeventyFive('layoutblock1')]);
        $this->provision();
        $before = $this->counters($uuid, $section);

        $run = $this->provision();
        self::assertSame(0, $run['evaluation']['pending']);
        self::assertSame(0, $run['result']['converted']);
        self::assertSame($before, $this->counters($uuid, $section));
    }

    public function testAnUnconvertedDocumentWithNoContainerIsNeverWritten(): void
    {
        $heading = ['id' => 'headblock001', 'type' => 'heading', 'data' => ['text' => 'Hi'], 'settings' => []];
        $uuid = $this->entry([$heading], [$heading]);
        $section = $this->section($heading);
        $this->region([$heading]);
        $this->layout([$heading]);
        $before = $this->counters($uuid, $section);
        $run = $this->provision();
        self::assertSame(0, $run['evaluation']['pending']);
        self::assertSame($before, $this->counters($uuid, $section));
    }

    public function testAfterRetirementTheContentApiStillAcceptsTheFieldsAndTheTemplateDrawsThem(): void
    {
        $this->entry([self::darkSeventyFive('draftblock01')], [self::darkSeventyFive('pubblock0001')]);
        $this->provision();
        self::assertNotContains('overlay', $this->containerFields());

        $validator = $this->container()->get(FieldValidator::class);
        $clean = $validator->validate(
            ContentTypeSchema::fromArray([['name' => 'body', 'type' => 'blocks']]),
            ['body' => [self::darkSeventyFive('apiblock0001')]],
        );
        self::assertSame('dark', $clean['body'][0]['data']['overlay']);
        self::assertSame('75', $clean['body'][0]['data']['overlay_opacity']);

        $base = $this->appContext()->getBasePath();
        $html = (new TwigFactory(
            new ThemeLocator('default', $base . '/themes'),
            $this->container()->get(RenderContextExtension::class),
            $base . '/storage/cache/twig',
        ))->environment()->createTemplate('{{ blocks(list) }}')->render(['list' => $clean['body']]);
        self::assertStringContainsString('thallo-block-container--overlay-dark', $html);
        self::assertStringContainsString('thallo-block-container--overlay-75', $html);
        self::assertStringContainsString('thallo-block-container__overlay', $html);
    }

    public function testAnInvalidLegacyValueIsRefusedAfterRetirement(): void
    {
        $this->entry([self::darkSeventyFive('draftblock01')], [self::darkSeventyFive('pubblock0001')]);
        $this->provision();
        $this->expectException(\Thallo\Core\Content\Validation\ValidationException::class);
        $this->container()->get(FieldValidator::class)->validate(
            ContentTypeSchema::fromArray([['name' => 'body', 'type' => 'blocks']]),
            ['body' => [self::block('apiblock0001', ['overlay' => 'purple'])]],
        );
    }

    public function testAWorkspaceStarterSyncKeepsTheFieldsTheConversionHasNotRetired(): void
    {
        // An untouched Container upgraded by `tenant:sync` takes the new definition: the two
        // fields it dropped stay until the conversion retires them, never a refused update.
        $kind = $this->container()->get(\Thallo\Core\Content\Starter\Kinds\BlockTypeKind::class);
        $definition = null;
        foreach ($kind->definitions() as $candidate) {
            if ($candidate->definitionKey === 'container') {
                $definition = $candidate;
            }
        }
        self::assertNotNull($definition);
        $kind->updateTo($definition, 'container', new \Thallo\Core\Content\Starter\SeedContext('t', 'T', 'en', null));
        self::assertContains('overlay', $this->containerFields());
        self::assertContains('overlay_opacity', $this->containerFields());
    }

    public function testAContainerStillCarryingTheFieldsIsNotCustomisedToStarterSync(): void
    {
        // A workspace that kept a block keeps the fields for good; its Container must still match
        // its starter definition, or starter sync marks it customised and it misses every later
        // starter update.
        $kind = $this->container()->get(\Thallo\Core\Content\Starter\Kinds\BlockTypeKind::class);
        foreach ($kind->definitions() as $candidate) {
            if ($candidate->definitionKey === 'container') {
                self::assertContains('overlay', $this->containerFields());
                self::assertSame($kind->fingerprint($candidate), $kind->locateExact('container')['fingerprint']);
            }
        }
        // A customised definition of a retired field is no longer the starter's to judge either.
        $this->installLegacyContainer(['name' => 'overlay', 'type' => 'enum',
            'enum' => ['none', 'light', 'dark', 'sepia'], 'group' => 'Background']);
        foreach ($kind->definitions() as $candidate) {
            if ($candidate->definitionKey === 'container') {
                self::assertSame($kind->fingerprint($candidate), $kind->locateExact('container')['fingerprint']);
            }
        }
    }
}
