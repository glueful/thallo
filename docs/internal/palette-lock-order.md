# Palette lock order and writer inventory

Custom palette spec §4.3–§4.6. Every path that takes the palette row takes it FIRST in its
transaction. The lock on theme changes is taken before the transaction starts.

## Lock order

0. Theme changes: `pg_try_advisory_xact_lock(crc32('thallo:themes') & 0x7FFFFFFF)`, or its `_shared` form
   (ThemeLock). Held by a transaction that does nothing else, on a database connection of its own, and
   let go of by its commit. A lock of the session would stay behind a pooler in transaction mode. The
   work inside it runs its own transactions on the site's connection, and each takes the locks below as
   usual. It is never taken while the site's connection has a transaction open (`LogicException`), so it
   can never come after one of them. It waits ten seconds at
   most. Inside its own work it is not taken again, and shared work cannot ask for it exclusively.
   The outer exclusive holder settles waiting theme versions before starting work. The change writes
   its note before the transaction and inserts its installation-wide `theme_confirmations` row in the
   transaction with the block changes. Readers check for that row on a separate connection. Settlement
   runs outside the transaction, still under (0). It tries the same unique change ID on its own
   connection and always rolls that probe back. The unique index waits for a pending insert. A lock
   wait over 500 ms or another database error leaves the files untouched until the next attempt.
1. `palette_state` row: `UPDATE palette_state SET generation = generation` (PaletteState::lock()), or
   `generation = generation + 1` for a palette mutation (PaletteState::bump()).
1b. Live content: `pg_advisory_xact_lock_shared(crc32('thallo:live-content') & 0x7FFFFFFF)`
   (PgLiveContentLock). One key for every workspace. Everything that changes what visitors see takes it
   shared, so writers never wait for one another. A change of theme that could hide something takes it
   exclusively, with `pg_try_advisory_xact_lock` every 100 ms for ten seconds at most: one that stood in
   line for it would hold up every writer behind it. The storage classes take it themselves, so that no
   writer can forget it; a writer that takes any of the locks below takes it before them as well
   (`LiveWrite::under()`). Taking it again costs a statement and changes nothing. Asking for it
   exclusively in a transaction that holds it shared is refused (`LogicException`). A rollback to a
   savepoint lets go of what was taken after it, so nobody remembers having it: the database is asked.
   When a choice brings blocks, the settings transaction writes the workspace's blocks before
   saving the choice. For a version that changes blocks, ThemeGoingLive notes the waiting files
   once before taking the live content lock. The transaction checks the loss again, writes each
   active workspace's blocks under the row locks below, checks the exclusive theme lock and
   confirms the version immediately. Settlement runs outside the transaction while the theme
   lock is still held. A retry repeats only the database work.
   A change that is a file holds it in a transaction of its own that writes nothing and is never repeated
   (`changeFilesWhileNobodyWrites()`), and in which the connection may stand idle for two minutes at most. No
   other `Connection` of the process may have a transaction open then: where this one is lost, the framework
   rolls back all that it knows of. The connection of (0) is not one of them.
   Whoever takes it exclusively reads as READ COMMITTED, whatever `default_transaction_isolation` says on the
   host: otherwise the snapshot of the transaction's first query is older than the wait, and a page published
   during it is invisible to the last look. `PgLiveContentLock` sets that level, and refuses a transaction in which
   it is too late (`LogicException`). A save that takes the palette row first has `PaletteFence::within()` set it
   before the row (`seesOthers`). Writers keep the host's level.
   A workspace's seed holds it shared from its first row to its last, because all of it is one transaction. A
   change of theme that could hide something waits for it like for any writer, and is refused after ten seconds.
2. Advisory document locks, each path's existing order unchanged:
   - entry versions: `pg_advisory_xact_lock(thallo:entry_versions:{entry}:{locale})` (VersionRepository::reserveNextVersionNumber)
   - regions: `pg_advisory_xact_lock(crc32('thallo:regions'))` (RegionWriteLock)
   - layouts: type `thallo:layouts:type:{slug}` then layout `thallo:layouts:{surface}:{target}` (LayoutWriteLock)
3. `style_classes` rows (StyleClassReferenceGuard; StyleClassRepository::bump()).
4. Document rows: `entry_drafts` / `entry_versions` / `entry_publications` / `regions` / `layouts` /
   `saved_sections` conditional updates.
   Theme block writes take the live content lock before locking the affected rows in
   `block_types`, `theme_blocks` and `theme_block_shapes`, in that order and ordered by slug and id.
   The writer reads the definitions and ownership again before it changes anything. Deleting a
   block type takes the same row locks and records the owner's decision in the same transaction.
5. `style_generations` row (SiteStyleGeneration::incrementWithin).

`PaletteFence` refuses to take (1) inside a transaction that has not already taken it
(`LogicException`), so a path that would take (1) after (1b)–(5) fails in tests, not in production.
Settings writes (`settings` table, `AppearanceLock`) are never taken while (1) is held, except three that
commit together in one transaction (`GeneralSettingsController::store()`): the palette mutations' own, the
default language, and then the chosen theme. The first two take no other lock.

The chosen theme takes (1b), and nothing after it: shared where no block loses its template, exclusively
where one does. Under it the lost blocks are worked out again, each time the transaction runs. One that is
found only under the shared lock refuses the save, because others may be writing. Under the exclusive one the
content is looked at again, and the choice is stored only if its owner has confirmed what is there now
(`ContentLossSearch::assertConfirmed()`). It may wait ten seconds for (1b). So it takes (1) only in a save
that also changes the palette or the default language; such a save can hold up everybody who writes a brand
colour for that long, and any other does not.

A change to the files of a theme that is in use (`ThemeChanges`) takes (0), and then (1b) exclusively where a
block loses its template in an active workspace, around its last look and the one rename that is the change. The
content is looked at first and the workspaces and their blocks last, right before the rename.
Everything slow comes before (1b): the copies, the checks, the version's folder. Where no block is lost it takes
no more than (0).

The repair of a theme's blocks (`ThemeBlockRepair`: provision, the `theme_blocks` task, the block list, a
block type saved or deleted, a workspace that is new or back, `render:theme:blocks`) takes (0) shared, reads
the theme in effect again under it, and writes in one transaction on the site's connection that takes (1b)
shared and then the theme block rows in the order of (4). It waits ten seconds at most for (0); a repair that
does not get it is remembered as busy for a minute and tried again later. The `theme_blocks` task takes (0)
exclusively first, with no work, only so that its holder settles a waiting theme version, and lets it go
before the repair.

A search through the content runs without any of these locks, (0) included. Where it finds nothing that
visitors see, the save or the change takes (0) once more and works everything out again; it never does so a
second time.

## Writer inventory

**Live content** says whether the writer takes lock 1b: `yes`, `yes, through` the rows that take it for it, or
`no` with the reason. `LockOrderDocTest` finds the classes that write live content in the source and fails
for one that is in no row, or whose row does not say what the class does. It looks at each method too: one that
writes without `LiveWrite::under()` needs a row of its own that names it (`Class::method`) and says why. `LiveContentLockTest` makes one
write for every `yes`.

| Writer | Path | Fenced | Live content | Basis on mismatch | Notes |
|---|---|---|---|---|---|
| Editor draft save | EntryController::saveDraft → EntryRepository::saveDraft | yes | yes | current draft ∪ the draft's persisted restore_basis | Task 10, 12; returns palette_rewrites, palette_replacements and palette_generation |
| Authoring engine | EngineContentWriter::createDraft / EngineContentUpserter::updateDraft → saveDraft | yes (via saveDraft) | yes, through Editor draft save | current draft | importers: CSV, Markdown, WordPress, Markdown folder |
| Locale copy | EntryRepository::createLocaleDraft | yes (+ CAS on overwrite) | yes | source draft, re-read | Task 10 |
| Publish / publishStarter | PublishService::publishInternal | yes | yes | the draft, re-read | Task 10 |
| Scheduled publish | ScheduleRunner::fire → PublishService::publish | yes (via publish) | yes, through Publish / publishStarter, Unpublish | the draft, re-read | claim transaction commits first |
| Rollback | PublishService::rollback | yes | yes | the version, server-loaded | changed fields force append-a-version |
| Restore to draft | POST /entries/{uuid}/draft/{locale}/restore (new) | yes | yes, through Editor draft save | current draft ∪ the version, server-loaded; persists the server-derived restore_basis on the draft | Task 12 |
| Region save | RegionSaver::save / RegionRepository::saveExpected | yes | yes | current regions | Task 11 |
| Region save (unconditional) | RegionRepository::save | no | yes, through RegionRepository | — | RegionKind / RetireAccountLinkCommand: reads and writes under the region lock; starter payloads have no brand token |
| Layout save | LayoutSaver::save | yes | yes | current layout | Task 11 |
| Layout rebinding | LayoutBindings (content-type migrations) | no | yes | — | renames/deletes bindings only; under layout locks |
| Saved section create | SavedSectionController::store | yes | no: a saved section is on no page until somebody inserts it | none (new) | Task 11 |
| Saved section block | SavedSectionRepository::replaceBlock | yes | no: a saved section is on no page until somebody inserts it | current section | Task 11 |
| Style class save | StyleClassController::store / update | yes | no: changes how blocks look, not which are there | current class | Task 11 |
| Style class detach job | StyleClassJobRunner::process (detach) | yes | yes, through EntryDraftsSource, PublishedEntriesSource, EntryVersionsSource, RegionsSource, LayoutsSource | current document | copies class values into blocks — Task 11 |
| Style class remove job | StyleClassJobRunner::process (remove) | no | yes, through EntryDraftsSource, PublishedEntriesSource, EntryVersionsSource, RegionsSource, LayoutsSource | — | removes a class reference, adds no value; CAS |
| Content bundle import: entry_draft | ContentImporter::upsert | yes | yes | stored draft | per-record refusal — Task 11 |
| Content bundle import: entry_version | ContentImporter::upsert | yes when it is the current publication; history stored as given | yes | the stored version | Task 11 |
| Content bundle import: entry_publication | ContentImporter::upsert | yes (a pointer change is a rollback) | yes | the referenced version, server-loaded; a changed one is appended and pinned | Task 11 |
| Content bundle import: any other record | ContentImporter::upsert | no | yes | — | an entry's record can take it out of the trash |
| Block-type migration | BlockBackfillRunner::process | no | yes | — | Delete/Rename on data fields; CAS persist |
| Content-type migration | BackfillRunner::processDraft / processPublished | no | yes | — | DeleteField/RenameField; CAS / pin re-check |
| Settings converter | SettingsConversion::apply | no | yes, through EntryDraftsSource, PublishedEntriesSource, EntryVersionsSource, RegionsSource, LayoutsSource | — | the one shipped stage (`overlay-content-fields`) writes only choices, never a brand token; CAS persist through each source (drafts, publications, regions, saved sections, layouts) |
| Tenant seed / starter sync | TenantSeeder / StarterSync kinds | no | yes | — | starter payloads carry no brand token (pinned) |
| Entry create | EntryRepository::createEntry | no | no: nobody can publish or schedule an entry that is not committed yet | — | writes no style values |
| Draft discard | EntryRepository::discardDraft | no | yes | — | writes no style values |
| Entry delete | EntryRepository::softDelete | no | yes | — | writes no style values |
| Unpublish | PublishService::unpublish | no | yes | — | writes no style values |
| Schedule | ScheduleRepository::schedule | no | yes | — | writes no style values; visitors will see the draft as it is then |
| Schedule cancelled, claimed, finished | ScheduleRepository::cancel / claimDuePending / reclaimStale / markOutcome | no | no: shows nothing new, and a draft that is being published still counts as seen | — | writes no style values |
| Content type delete | ContentTypeController::destroy → LayoutBindings::tombstoneType | no | yes | — | writes no style values |
| Old versions pruned | VersionPruner::deleteGuarded | no | no: deletes only versions that are not published | — | writes no style values |
| Version appended | VersionRepository::appendVersion | no | no: a version is on no page until it is pinned, and `pin()` and `repoint()` take the lock | — | its callers hold the lock already, because they pin it in the same transaction |
| Version annotated | VersionRepository::annotate | no | no: writes only the note that says what appended a version, never its content | — | the replace job |
| Workspace deleted or moved | TablesPurgeHandler / TableRebuilder / AdditiveRetrofit | no | no: the workspace is gone, or its rows stay as they are | — | writes no style values |
| Replace job | PaletteReplaceRunner (queued as RunPaletteReplaceJob, inside its workspace) | yes (forced, job id asserted; every status change a guarded transition) | yes, through EntryDraftsSource, PublishedEntriesSource, EntryVersionsSource, RegionsSource, LayoutsSource, RegionSettingsSource, LayoutRepository | current document | Task 14 |
| Palette mutations | PaletteMutations (configure, rename, re-colour, clear, reset) | takes and bumps the row | no: changes colours, not which blocks are there | — | Task 13 |

## Storage classes

The classes that issue the writes for the rows above. A storage class takes no palette lock of its
own: the writer row that calls it decides whether the write is fenced. The lock on live content it takes
itself.

| Class | Writes | Live content | Called by |
|---|---|---|---|
| EntryRepository | entry_drafts | yes | editor draft save, authoring engine, locale copy, restore to draft |
| VersionRepository | entry_versions, entry_publications | yes | publish, rollback, content-type migrations, PublishedEntriesSource |
| EntryDraftsSource | entry_drafts (CAS) | yes | block-type migrations, style class jobs, the settings converter, the replace job |
| EntryVersionsSource | entry_versions (CAS, in place) | yes | style class jobs, the settings converter (never the replace job: history is not rewritten) |
| PublishedEntriesSource | entry_versions + entry_publications (append-and-repin) | yes | block-type migrations, style class jobs, the replace job |
| RegionsSource | regions.blocks (CAS) | yes | block-type migrations, style class jobs, the replace job |
| RegionSettingsSource | regions.settings (CAS, under the region lock) | yes | the replace job |
| LayoutSettingsSource | layouts.settings (CAS, through LayoutRepository::persistSettings) | yes, through LayoutRepository | the replace job |
| StyleClassesSource | style_classes (versioned, through StyleClassRepository::update) | no: changes how blocks look, not which are there | the replace job |
| RegionRepository | regions | yes | region save, RegionKind, RetireAccountLinkCommand |
| LayoutRepository | layouts | yes | layout save, LayoutBindings, LayoutsSource |
| LayoutsSource | layouts.blocks (CAS) | yes, through LayoutRepository | block-type migrations, style class jobs, the replace job |
| SavedSectionRepository | saved_sections | no: a saved section is on no page until somebody inserts it | saved section create, SavedSectionsSource |
| StyleClassRepository | style_classes | no: changes how blocks look, not which are there | style class save, style class jobs, the replace job |
| ContentImporter | entry_drafts, entry_versions, entry_publications | yes | content bundle import |
| BackfillRunner | entry_drafts, entry_versions, entry_publications | yes | content-type migrations |
| ScheduleRepository | entry_schedules | yes | schedule |
| RegionKind | regions (renames a starter region) | yes | starter sync |
