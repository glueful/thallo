<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\ThemeBlocks;

use Glueful\Extensions\ImportExport\Support\ImportBatch;
use Glueful\Extensions\ImportExport\Support\ImportContext;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Content\Backfill\BackfillRunner;
use Thallo\Core\Content\Blocks\BlockTypeRepository;
use Thallo\Core\Content\Blocks\Migration\BlockBackfillRunner;
use Thallo\Core\Content\Blocks\Migration\BlockMigrationService;
use Thallo\Core\Content\Blocks\Sources\BlockDocumentSource;
use Thallo\Core\Content\Blocks\Sources\DocumentRef;
use Thallo\Core\Content\Blocks\Sources\EntryDraftsSource;
use Thallo\Core\Content\Blocks\Sources\EntryVersionsSource;
use Thallo\Core\Content\Blocks\Sources\PublishedEntriesSource;
use Thallo\Core\Content\Blocks\Sources\RegionsSource;
use Thallo\Core\Content\Enums\ScheduleAction;
use Thallo\Core\Content\Http\Controllers\ContentTypeController;
use Thallo\Core\Content\ImportExport\ContentImporter;
use Thallo\Core\Content\Layouts\LayoutRepository;
use Thallo\Core\Content\Layouts\LayoutSaver;
use Thallo\Core\Content\Palette\Sources\RegionSettingsSource;
use Thallo\Core\Content\Preview\LayoutPreviewToken;
use Thallo\Core\Content\Regions\RegionRepository;
use Thallo\Core\Content\Regions\RegionSaver;
use Thallo\Core\Content\Repositories\ScheduleRepository;
use Thallo\Core\Content\Repositories\VersionRepository;
use Thallo\Core\Content\Services\MigrationService;
use Thallo\Core\Content\Services\PublishService;
use Thallo\Core\Content\Starter\Kinds\RegionKind;
use Thallo\Core\Content\Starter\StarterDefinition;
use Thallo\Core\Content\Starter\StarterTransaction;
use Thallo\Core\Tests\Support\Palette\PaletteFixtures;
use Thallo\Core\Tests\Support\Palette\PaletteReplaceFixtures;
use Thallo\Core\Tests\Support\SyncsBlockStyleDeclarations;

/**
 * One real write for each writer that docs/internal/palette-lock-order.md says takes the lock on live
 * content, under the name it has there; what follows a # tells two writes of one writer apart. Every
 * document names a brand colour, so that a fenced writer takes the palette row too.
 */
trait LiveContentWriters
{
    use PaletteFixtures;
    use PaletteReplaceFixtures;
    use SyncsBlockStyleDeclarations;

    private const GOLD = 'color.brand-1';
    private const USER = 'user00000001';

    /** @return array<string,array{string}> */
    public static function writers(): array
    {
        $names = [
            // The writers.
            'Editor draft save', 'Locale copy', 'Locale copy#overwrite', 'Draft discard', 'Entry delete',
            'Publish / publishStarter', 'Unpublish', 'Rollback', 'Schedule', 'Schedule#again',
            'Region save', 'Layout save', 'Layout save#removal', 'Layout rebinding', 'Content type delete',
            'Content bundle import: entry_draft', 'Content bundle import: entry_version',
            'Content bundle import: entry_publication', 'Content bundle import: any other record',
            'Block-type migration', 'Content-type migration#draft', 'Content-type migration#published',
            'Tenant seed / starter sync',
            // What stores for them, called on its own.
            'VersionRepository#pin', 'VersionRepository#repoint', 'VersionRepository#unpin',
            'EntryDraftsSource', 'EntryVersionsSource', 'PublishedEntriesSource', 'RegionsSource',
            'RegionSettingsSource', 'RegionRepository', 'RegionKind', 'LayoutRepository#blocks',
            'LayoutRepository#settings', 'LayoutRepository#move',
        ];
        return array_combine($names, array_map(static fn (string $name): array => [$name], $names));
    }

    /** Stores what the writer needs, and returns its one write, ready to be made. */
    private function writer(string $name): \Closure
    {
        return match ($name) {
            'Editor draft save' => $this->draftSave(),
            'Locale copy' => $this->localeCopy(false),
            'Locale copy#overwrite' => $this->localeCopy(true),
            'Draft discard' => $this->withDraft(fn (string $e) => $this->repo()->discardDraft($e, 'en')),
            'Entry delete' => $this->withDraft(fn (string $e) => $this->repo()->softDelete($e)),
            'Publish / publishStarter' => $this->withDraft(
                fn (string $e) => $this->publisher()->publish($e, 'en', self::USER),
            ),
            'Unpublish' => $this->withPublished(fn (string $e) => $this->publisher()->unpublish($e, 'en')),
            'Rollback' => $this->rollback(),
            'Schedule' => $this->withDraft(fn (string $e) => $this->schedule($e)),
            'Schedule#again' => $this->scheduledAgain(),
            'Region save' => fn () => $this->container()->get(RegionSaver::class)->save(
                ['header' => ['blocks' => [], 'settings' => self::gold()]],
                ['header' => null, 'footer' => null],
                self::USER,
            ),
            'Layout save' => fn () => $this->container()->get(LayoutSaver::class)
                ->save($this->layoutClaims(), self::body(), self::gold(), 0, null, self::USER),
            'Layout save#removal' => $this->withLayout(fn () => $this->container()->get(LayoutSaver::class)
                ->remove($this->layoutClaims(), 1, self::USER)),
            'Layout rebinding' => $this->withLayout(fn () => $this->renameBody()),
            'Content type delete' => $this->withLayout(fn () => $this->container()->get(ContentTypeController::class)
                ->destroy(Request::create('/'), 'pfrep')),
            'Content bundle import: entry_draft' => $this->withDraft(fn (string $e) => $this->import('entry_draft', [
                'entry_uuid' => $e, 'locale' => 'fr', 'fields' => self::page(), 'schema_version' => 1,
                'lock_version' => 0, 'updated_at' => '2026-12-14 10:00:00',
            ])),
            'Content bundle import: entry_version' => $this->withPublished(
                fn (string $e) => $this->import('entry_version', [
                    'uuid' => $this->publishedVersionUuid($e), 'entry_uuid' => $e, 'locale' => 'en',
                    'fields' => self::page('Imported'),
                ]),
            ),
            'Content bundle import: entry_publication' => $this->importedPointer(),
            'Content bundle import: any other record' => $this->restoredByImport(),
            'Block-type migration' => $this->blockMigration(),
            'Content-type migration#draft' => $this->typeMigration(false),
            'Content-type migration#published' => $this->typeMigration(true),
            'Tenant seed / starter sync' => fn () => $this->container()->get(StarterTransaction::class)->run(
                fn () => $this->regionStyleNaming('footer', self::GOLD),
            ),
            'VersionRepository#pin' => $this->withTwoVersions(
                fn (string $e, string $old) => $this->versions()->pin($e, 'en', $old, self::USER),
            ),
            'VersionRepository#repoint' => $this->withTwoVersions(
                fn (string $e, string $old) => $this->versions()->repoint($e, 'en', $old),
            ),
            'VersionRepository#unpin' => $this->withPublished(fn (string $e) => $this->versions()->unpin($e, 'en')),
            'EntryDraftsSource' => $this->withDraft(fn () => $this->persist(EntryDraftsSource::class)),
            'EntryVersionsSource' => $this->withPublished(fn () => $this->persist(EntryVersionsSource::class)),
            'PublishedEntriesSource' => $this->withPublished(fn () => $this->persist(PublishedEntriesSource::class)),
            'RegionsSource' => $this->withRegion(fn () => $this->persist(RegionsSource::class, ['blocks' => []])),
            'RegionSettingsSource' => $this->withRegion(
                fn () => $this->persist(RegionSettingsSource::class, ['settings' => []]),
            ),
            'RegionRepository' => fn () => $this->regionStyleNaming('footer', self::GOLD),
            'RegionKind' => $this->withRegion(fn () => $this->container()->get(RegionKind::class)
                ->rename(new StarterDefinition('region:bottom', 'bottom', []), 'footer')),
            'LayoutRepository#blocks' => $this->withLayout(
                fn () => $this->layouts()->persistBlocks('entry', 'pfrep', 1, []),
            ),
            'LayoutRepository#settings' => $this->withLayout(
                fn () => $this->layouts()->persistSettings('entry', 'pfrep', 1, []),
            ),
            'LayoutRepository#move' => $this->withLayout(
                fn () => $this->layouts()->move('entry', 'pfrep', 'moved', self::USER),
            ),
        };
    }

    private function draftSave(): \Closure
    {
        return $this->withDraft(fn (string $e) => $this->repo()
            ->saveDraft($e, 'en', self::page('Changed'), 1, 1, self::USER));
    }

    private function localeCopy(bool $isOverwrite): \Closure
    {
        $entry = $this->draftNaming(self::GOLD);
        if ($isOverwrite) {
            $this->repo()->createLocaleDraft($entry, 'fr', 1, self::USER);
        }
        return fn () => $this->repo()->createLocaleDraft($entry, 'fr', 1, self::USER, 'en', $isOverwrite);
    }

    private function rollback(): \Closure
    {
        return $this->withTwoVersions(
            fn (string $e, string $old) => $this->publisher()->rollback($e, 'en', $old, self::USER),
        );
    }

    private function scheduledAgain(): \Closure
    {
        $entry = $this->draftNaming(self::GOLD);
        $this->schedule($entry, '2031-01-01T00:00:00Z');
        return fn () => $this->schedule($entry);
    }

    private function schedule(string $entry, string $at = '2030-01-01T00:00:00Z'): void
    {
        $this->container()->get(ScheduleRepository::class)
            ->schedule($entry, 'en', ScheduleAction::Publish, $at, self::USER);
    }

    private function importedPointer(): \Closure
    {
        return $this->withTwoVersions(fn (string $e, string $old) => $this->import('entry_publication', [
            'entry_uuid' => $e, 'locale' => 'en', 'version_uuid' => $old, 'published_at' => '2026-12-14 10:00:00',
        ]));
    }

    private function restoredByImport(): \Closure
    {
        [$entry] = $this->publishedEntryNaming(self::GOLD);
        $this->repo()->softDelete($entry);
        return fn () => $this->import('entry', ['uuid' => $entry, 'status' => 'active']);
    }

    private function blockMigration(): \Closure
    {
        $types = $this->container()->get(BlockTypeRepository::class);
        $types->create(['slug' => 'pfcard', 'label' => 'Card', 'schema' => [['name' => 'title', 'type' => 'string']]]);
        $types->resetSchemaMemo();
        [$entry] = $this->entry();
        $this->saveBody($entry, [['id' => 'card00000001', 'type' => 'pfcard', 'data' => ['title' => 'Hi']]]);
        $migration = $this->container()->get(BlockMigrationService::class)->migrate(
            (string) $types->findBySlug('pfcard')['uuid'],
            [['op' => 'rename', 'from' => 'title', 'to' => 'heading']],
            self::USER,
        );
        return fn () => $this->container()->get(BlockBackfillRunner::class)->run($migration);
    }

    /** Only the one, so that its write is the only transaction. */
    private function typeMigration(bool $isPublished): \Closure
    {
        [$entry] = $this->publishedEntryNaming(self::GOLD);
        $isPublished ? $this->repo()->discardDraft($entry, 'en') : $this->publisher()->unpublish($entry, 'en');
        $migration = $this->renameBody();
        return fn () => $this->container()->get(BackfillRunner::class)->run($migration);
    }

    private function renameBody(): string
    {
        return $this->container()->get(MigrationService::class)
            ->migrate($this->replaceType, [['op' => 'rename', 'from' => 'body', 'to' => 'content']], self::USER);
    }

    private function withDraft(\Closure $write): \Closure
    {
        $entry = $this->draftNaming(self::GOLD);
        return static fn () => $write($entry);
    }

    private function withPublished(\Closure $write): \Closure
    {
        [$entry] = $this->publishedEntryNaming(self::GOLD);
        return static fn () => $write($entry);
    }

    /** @param \Closure $write takes the entry and the version that was published before */
    private function withTwoVersions(\Closure $write): \Closure
    {
        [$entry] = $this->publishedEntryNaming(self::GOLD);
        $old = $this->retainedVersionNaming($entry, self::GOLD);
        return static fn () => $write($entry, $old);
    }

    private function withRegion(\Closure $write): \Closure
    {
        $this->container()->get(RegionRepository::class)
            ->save('footer', [self::heading(self::GOLD)], self::gold(), self::USER);
        return $write;
    }

    private function withLayout(\Closure $write): \Closure
    {
        $this->layoutFrameNaming('entry', 'pfrep', self::GOLD);
        return $write;
    }

    /**
     * Writes the one document the source has.
     *
     * @param class-string<BlockDocumentSource> $source
     * @param array<string,mixed>|null $fields
     */
    private function persist(string $source, ?array $fields = null): void
    {
        $source = $this->container()->get($source);
        $refs = [];
        $source->each(static function (DocumentRef $ref) use (&$refs): void {
            $refs[] = $ref;
        });
        self::assertCount(1, $refs);
        self::assertTrue($source->persist($refs[0], $fields ?? self::page('Rewritten')));
    }

    /** @param array<string,mixed> $data */
    private function import(string $kind, array $data): void
    {
        $path = tempnam(sys_get_temp_dir(), 'live-content-');
        file_put_contents($path, json_encode(['kind' => $kind, 'data' => $data]) . "\n");
        $job = bin2hex(random_bytes(6));
        $now = gmdate('Y-m-d H:i:s');
        $this->connection()->table('import_export_jobs')->insert([
            'uuid' => $job, 'type' => 'import', 'adapter' => 'thallo.content', 'status' => 'queued', 'mode' => 'commit',
            'source_disk' => 'storage', 'source_path' => 'imports/x.ndjson', 'total_records' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->connection()->table('import_export_files')->insert([
            'uuid' => $job, 'job_uuid' => $job, 'role' => 'source', 'disk' => 'storage', 'path' => $path,
            'mime_type' => 'application/x-ndjson', 'size_bytes' => filesize($path), 'created_at' => $now,
        ]);
        try {
            $result = $this->container()->get(ContentImporter::class)
                ->process(new ImportBatch($job, $job, 1, 0, 1), new ImportContext($this->appContext(), $job, 'commit'));
        } finally {
            unlink($path);
        }
        if ($result->errors !== []) {
            throw new \RuntimeException($result->errors[0]['message']);
        }
    }

    private function layoutClaims(): LayoutPreviewToken
    {
        $token = LayoutPreviewToken::mint('sess00000001', 'entry', 'pfrep', null, 'en', time() + 600, 'k');
        return LayoutPreviewToken::verify($token, 'k', time());
    }

    private function publisher(): PublishService
    {
        return $this->container()->get(PublishService::class);
    }

    private function versions(): VersionRepository
    {
        return $this->container()->get(VersionRepository::class);
    }

    private function layouts(): LayoutRepository
    {
        return $this->container()->get(LayoutRepository::class);
    }

    /** @return array<string,mixed> */
    private static function page(string $title = 'Page'): array
    {
        return ['title' => $title, 'body' => [self::heading(self::GOLD)]];
    }

    /** @return list<array<string,mixed>> */
    private static function body(): array
    {
        return [['id' => 'laybody00001', 'type' => 'entry_content', 'data' => ['field' => 'body'], 'settings' => []]];
    }

    /** @return array<string,mixed> */
    private static function gold(): array
    {
        return ['style' => ['colors' => ['surface' => self::tok(self::GOLD)]]];
    }
}
