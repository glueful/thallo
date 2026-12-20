# Blocks and Starter Pages in a Theme: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A theme zip carries its own blocks and starter pages, gives them to a workspace all or none, never hides published content unasked, and can be written from the admin (Part 2).

**Architecture:** Themes stay plain data in `blocks/*.json` and `pages/*.json`. Render reads the files and runs the change under the lock on theme changes; core owns block types, content and their locks; they meet only through `thallo-contracts`. The database commit is the moment a theme goes live: a new version waits in the theme's record until a row written by that transaction confirms it. Every writer of live content and every change that could hide something meet on one PostgreSQL advisory lock.

**Tech Stack:** PHP 8.4, Twig 3, PostgreSQL, PHPUnit, Vue 3 + TypeScript (vitest), Playwright (`admin/e2e`).

**Spec:** `docs/internal/superpowers/specs/2026-12-14-theme-blocks-and-pages-design.md` (direction approved 2026-12-14; the six corrections, and the eight amendments to this plan, are worked in). Where this plan and the spec differ, the spec wins.

## Global Constraints

- **Main rule: no site that works today may behave worse.** A theme with neither kind of file makes the same pages, bytes and query count as before. Every task that touches drawing, publishing or the delivery API proves it.
- **Order:** 1A → 1B → 1C → 1D → 1E → 2A → 2B. Each checkpoint ends with the whole run, an independent review of the whole checkpoint, and a report. **Everything is built before a beta is cut** (the user, 2026-12-14): nothing is released in between, and each checkpoint goes on to the next after its report. The beta waits for 2B and the user's word.
- **The boundary:** `packages/thallo-render` never imports `Thallo\Core\`, and core never imports `Thallo\Render\` (`scripts/check-pack-boundaries.php`). What crosses is an interface or value object in `packages/thallo-contracts/src/`.
- **Lock order:** theme changes (outside any transaction) → palette row → **live content** → document locks → rows. `docs/internal/palette-lock-order.md` is the authority and is updated in the same commit as the code.
- **Nothing decided under a lock uses a value read before it.**
- **A transaction here writes only to the database**, because `Connection::transaction()` runs its callback again after a deadlock and after a lost connection. Files are moved before it and settled after it. The one exception goes through `LiveContentLock::changeFilesWhileNobodyWrites()`, which never repeats anything (Tasks 1 and 5).
- **A public request never writes** and never repairs.
- **Limits:** 100 block files, 50 page files, 262144 bytes each, 500 blocks in a page, `BlockDepth::MAX` nesting. Wait for the live content lock: 10 s. List shown: 50 rows.
- **`default`:** only with `required: true`, only on `string`, `text` (plain), `number`, `boolean`, `datetime`, `enum`, never with `multiple`. "No value" = absent, null, `''`, `[]`. `false` and `0` are values. Never written to content.
- **Existing constructor signatures keep working.** New dependencies are trailing optional parameters; about 60 test files build these classes by hand.
- **Permissions:** nothing new. Titles and links of content need `content.view` in that workspace; content in a zip needs it on every request. Never trust an id or a review token for that.
- **Never bring back or remove anything of the owner's silently**: no block they deleted, no field they migrated away, no content, ever.
- **Tests:** new integration tests go in `tests/Integration/ThemeBlocks/` (new `INTEGRATION_SHARD_N`) and, from Task 11, `tests/Integration/ThemeBlocksLive/` (new `INTEGRATION_SHARD_O`) in `.github/workflows/ci.yml`, with the coverage guard there. Time both after each checkpoint; keep each under three minutes locally.
- **Repo rules:** `export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH`. Never two gates at once; judge by exit code, phpcs included. Admin: `pnpm type-check`, lint, vitest, `npx oxfmt` on touched files only, no `pnpm build`. Runtime-browser fixtures after a template change. Docs tests after doc edits. Changelog bullet under `[Unreleased]` in the same commit, in plain words, with no links to repo files. OpenAPI: generate with `CACHE_DRIVER=array`, splice in only the changed operations.
- **Git:** local commits on `dev` only. No trailers. Pushes, tags, releases and the split are the user's.

## Review Focus

Likely to bite someone, and each pinned by a test in the named task:

1. A publish that lands in the instant between the last look and the commit, also one that the scheduler has claimed already (Task 4).
2. PHP killed, or the database gone, between noting a waiting version and the commit, with visitors arriving (Task 12).
3. Going A → B → A after somebody published under B without A's required field (Task 11).
4. Somebody with `templates.manage` alone reading the title of a draft out of a review, or a page out of a zip (Tasks 5, 20).
5. A site whose webspace gives each request few database connections: saving an ordinary theme must still work without the lock (Task 4).
6. An old cached page or a browser holding an `ETag` after a default changes (Task 7).

## File Structure

| Where | File | Responsibility |
|---|---|---|
| contracts `Content/` | `LiveContentLock`, `LiveContentBusy`, `LiveContentLost` | The lock both sides meet on |
| contracts `Themes/` | `ThemeBlockLoss`, `ContentLossSearch`, `ContentLoss`, `ContentWouldDisappear` | What a change would hide, and its confirmation |
| contracts `ThemeBlocks/` | `BlockDefinition`, `StarterPage`, `ThemeParts`, `ThemePartsReader`, `BlockRegistry`, `BlockPlan`, `BlockConflict`, `BlockDefaults`, `ThemeBlocksOfChoice`, `ThemeBlockOffer`, `ThemeInEffect`, `ContentExport` | What a theme brings, and what core does with it |
| core `Content/Live/` | `PgLiveContentLock` | The lock |
| core `Content/Blocks/Loss/` | `BlockPlaceSearch`, `SearchRepository`, `DbContentLossSearch` | Looking through all content, in steps |
| core `Content/Blocks/` | `BlockDefaultResolver` | Defaults, in one place |
| core `Content/Blocks/Theme/` | `BlockUpdateRules`, `BlockShape`, `ThemeBlockRepository`, `ThemeBlockPlanner`, `ThemeBlockWriter`, `ThemeBlockRepair`, `RunThemeBlockRepairJob` | Ownership, the contract, writing, repairing |
| core `Content/Patterns/` | `ThemePages`, `StarterPageInserter` | The library and the copy into a workspace |
| core `Content/Export/` | `ExportableContent`, `PagePortability`, `WorkspaceIds` | Part 2's reading side |
| render `Themes/Parts/` | `BlockFile`, `PageFile`, `ThemePartsReaderFromFiles`, `IdShapes` | Reading and judging the two formats |
| render `Themes/` | `BlockTemplates`, `TemplateBlockLoss` | Which blocks a theme draws, before and after |
| render `Themes/Store/` | `WaitingVersion`, `WaitingVersions` | The waiting version and its settling |
| render `Themes/Archive/` | `ThemePartsWriter` | Part 2's writing side |
| core migrations | `051_CreateBlockSearchesTable`, `052_CreateThemeBlockTables`, `053_CreateThemeConfirmationsTable`, `054_CreateThemePageImagesTable` | One each in Tasks 2, 11, 12 and 17 |

---

# Part 1

## Checkpoint 1A: before content disappears

### Task 1: The lock on live content

**Files:**
- Create: `packages/thallo-contracts/src/Content/LiveContentLock.php`, `LiveContentBusy.php`, `LiveContentLost.php`; `core/src/Content/Live/PgLiveContentLock.php`
- Modify: `VersionRepository` (`pin`, `repoint`, `unpin`), `RegionRepository` (`saveExpected`, `save`), `RegionKind` (its own `update`), `LayoutRepository` (every write), `ScheduleRepository::schedule`, `EntryRepository` (`saveDraft`, `createLocaleDraft` with and without `$overwrite`, `discardDraft`), `ContentImporter` (every record: one of an entry can also take it out of the trash), `BackfillRunner`'s own draft update, `RegionsSource::persist`, `LayoutsSource::persist`, `EntryDraftsSource::persist`, `EntryVersionsSource::persist` (rewrites a version in place); `PublishService::publishInternal`, `rollback`, `unpublish`, `RegionSaver`, `LayoutSaver`, `BackfillRunner`, `BlockBackfillRunner` (first in their transaction); `docs/internal/palette-lock-order.md`; `.github/workflows/ci.yml` (shard N)
- Test: `tests/Integration/ThemeBlocks/LiveContentLockTest.php`; extend `tests/Unit/Content/Palette/LockOrderDocTest.php`

**Interfaces, produces:**

```php
interface LiveContentLock
{
    /** Shared. Opens a transaction when none is open; held until the outermost one ends. Taken again: nothing. */
    public function whileWriting(callable $write): mixed;
    /**
     * Exclusive, until the outermost transaction ends. Opens one when none is open.
     * @throws LiveContentBusy after 10 s; @throws \LogicException when this transaction already holds it shared
     */
    public function whileNobodyWrites(callable $work): mixed;
    /**
     * For a change that is a file. Holds it exclusively in a transaction of its own that writes nothing, and
     * NEVER repeats anything: `$check` runs once, the database is asked whether the lock is still held, and
     * `$change` runs at most once. Lost before `$change`: LiveContentLost, nothing changed. Lost during or
     * after it: the change stands, its answer is returned, and `$wasLost` is called.
     * @throws LiveContentBusy; @throws LiveContentLost; @throws \LogicException when a transaction is open
     */
    public function changeFilesWhileNobodyWrites(callable $check, callable $change, ?callable $wasLost = null): mixed;
}
```

Key `crc32('thallo:live-content') & 0x7FFFFFFF`, with no tenant in it, like the region lock. `whileWriting` uses `pg_advisory_xact_lock_shared`; `whileNobodyWrites` polls `pg_try_advisory_xact_lock` every 100 ms, so that a waiting change never holds up a publish. The storage classes take it themselves, so a writer cannot forget it; the writers take it first as well, so that the order holds.

`changeFilesWhileNobodyWrites` uses `getTransactionManager()->begin()`, `commit()` and `rollback()` directly. `Connection::transaction()` would repeat the callback after a deadlock or a reconnect.

**Every draft write takes it shared, with or without a schedule.** Skipping it for a draft without one would be a decision that a schedule made in the same moment proves wrong. It costs one statement and waits only while a theme change commits. So there is nothing left to coordinate. The only exception is `createEntry()`: nobody can schedule an entry that is not committed yet.

- [ ] **Step 1: Write the failing tests** (two real connections through `ChildProcesses`)

```php
public function testWritersDoNotWaitForOneAnother(): void
public function testAnExclusiveHolderKeepsEveryWriterWaiting(string $writer): void  // provider: every writer in the inventory that is marked "live"
public function testAWriterInTheMiddleMakesTheChangeBusyAfterTheWait(): void         // LiveContentBusy; nothing written
public function testItIsTakenAfterThePaletteRowAndBeforeDocumentLocks(string $writer): void // order of statements, read with CountingPdoStatement
public function testADraftIsSavedWithOneStatementMoreThanBefore(): void
public function testAScheduleAndADraftWriteInEitherOrderAreBothKeptOut(string $write, string $first): void // save, overwrite, discard × which of the two starts first
public function testAFileChangeRunsOnceWhateverFails(string $when): void // the connection lost before the check, after it, in the change, at the commit; a deadlock in the check
public function testSharedThenExclusiveInOneTransactionIsALogicException(): void
```

In `LockOrderDocTest`: each row of the writer inventory has a **Live content** column with `yes`, or `no` and a reason; a class that writes `entry_publications`, `regions` or `layouts` and says `no` without a reason fails.

- [ ] **Step 2:** Run both. Expected: FAIL, interface not found.
- [ ] **Step 3:** Implement, bind it in `CoreServiceProvider`, inject as a trailing optional parameter (null = not locked, for hand-built tests). Add level **1b** and the column to the lock order document.
- [ ] **Step 4:** Run the two, then `tests/Integration/Content`, `Pipeline`, `Scheduling`, `ImportExport`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(content): one lock that every change to live content takes`.

### Task 2: Looking through all content

**Files:**
- Create: `core/src/Content/Blocks/Loss/BlockPlaceSearch.php`, `SearchRepository.php`; migration `051_CreateBlockSearchesTable.php`
- Modify: `BlockUsageScanner` (layouts, regions, saved sections), `BlockTypeController::usage`, the Usage panel (`admin/src`, the block type page), the tenant table classification that its guard test asks for
- Test: `tests/Integration/ThemeBlocks/BlockPlaceSearchTest.php`, `tests/Integration/Blocks/BlockUsageScannerTest.php`

**Interfaces:**
- Consumes: `BlockDocumentSources`, `BlockInstanceWalker::slugsIn()`.
- Produces: `BlockPlaceSearch::go(SearchState $state, float $seconds): SearchState`; `SearchState` has `marks` (place ⇒ what was read, below), `places` (`{source, id, locale, version, blocks, seen, scheduled_for}`), `at`, `complete`, `progress` (0–100). `BlockPlaceSearch::marks(): array<string,string>` (no content read). `SearchRepository::{create, find, save, expire}`; a row lives 3600 s and belongs to one user.

Sources: `entry_published`, `entry_draft`, `layout`, `region`, `saved_section`. `seen` is true for the first, for `layout` and `region`, and for a draft whose publish is **`pending` or `processing`**: `ScheduleRepository::claimDuePending()` commits `processing` before the publish starts.

**A mark says which row was read and whether it has been written since**, never only a version's uuid or a `lock_version`: an import rewrites a published version under its uuid, `EntryVersionsSource` too, and a draft that was discarded and made again has the same `lock_version`. It is the row's `id` and PostgreSQL's `xmin` (every write to a row gives it another), which needs no new column and reads no content:

| Place | Mark |
|---|---|
| `entry_published` | publication `id` and `version_uuid`, the version row's `id` and `xmin`, the entry's status |
| `entry_draft` | draft `id` and `xmin`, the entry's status, and `uuid`, status and `run_at` of each publish that is `pending` or `processing` |
| `layout`, `region`, `saved_section` | `id` and `xmin` |

The mark and the content of a document come from **one statement**, so that they belong together, and a draft's schedule comes from it as well. Ordered by source and id, so that a step can go on after the last one read.

`block_searches`: `uuid`, `user_uuid`, `about` (what change it is for), `state` (json), `created_at`. `BlockUsageScanner::usage()` keeps its keys and adds `layouts`, `regions`, `saved_sections` (counts) to `total`.

- [ ] **Step 1: Write the failing tests**

```php
public function testItFindsABlockNestedThreeDeepInTheSecondLanguage(string $source): void // all five sources
public function testAScheduledDraftIsSeenAndAnotherIsNot(string $status): void // pending, processing: seen; done, failed, canceled: not
#[DataProvider('silent')] // an import over the same version uuid; a version rewritten in place; a draft scheduled, unscheduled, claimed; discarded and made again at the same lock_version; repointed; unpublished; trashed
public function testEachChangeGivesAnotherMark(string $change): void
public function testWhatDidNotChangeKeepsItsMark(): void               // after a VACUUM as well
public function testStepsOfNoTimeStillEndAndFindTheSameAsOne(): void    // seconds: 0.0 → at least one document each step
public function testTrashedEntriesAndOldVersionsAreNotPlaces(): void
public function testABlockUsedOnlyInAFooterCannotBeDeleted(): void      // 409 BLOCK_TYPE_IN_USE
public function testMarksReadNoContent(): void                          // no statement selects `fields`, `blocks` or `settings`
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run, with `tests/Integration/Blocks`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(blocks): usage counts layouts, the header and footer, and saved sections`, with its changelog bullet.

### Task 3: Which blocks a change takes away

**Files:**
- Create: `packages/thallo-contracts/src/Themes/ThemeBlockLoss.php`; `packages/thallo-render/src/Themes/BlockTemplates.php`, `TemplateBlockLoss.php`
- Test: `tests/Integration/ThemeBlocks/TemplateBlockLossTest.php`

**Interfaces, produces:**

```php
interface ThemeBlockLoss
{
    /** @return list<string> slugs this workspace draws now and would not with this choice ('' = none chosen) */
    public function onChoosing(string $theme): array;
}
// render
BlockTemplates::of(?string $themeDir, array $overrides): array               // list<string> slugs with a blocks/{slug}.twig, through TemplateLayers
TemplateBlockLoss::onChange(string $name, ?string $dirAfter, array $effects): array // workspace uuid ('' on a single site) => list<string>
```

A name in `blocks/` starting with `_` is no block. Overrides come from `ThemeUsage::overrideSources()` for the theme and the spelling that will be in effect; a theme may be live before and after (Replace), or only after (a choice).

- [ ] **Step 1: Write the failing tests**

```php
public function testAnOverrideOfOneThemeIsLostWithIt(): void
public function testABlockTheDefaultThemeOrAPackDrawsIsNotLost(): void
public function testAVersionWithoutATemplateLosesItOnEveryWorkspaceThatUsesIt(): void
public function testAChoiceThatDoesNotWorkIsComparedWithWhatIsServedInstead(): void // RENDER_THEME, then default
public function testAPackThatIsSwitchedOffDrawsNothing(): void
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement and bind. **Step 4:** PASS, and `php scripts/check-pack-boundaries.php`.
- [ ] **Step 5:** Commit `feat(themes): which blocks a change of theme takes away`.

### Task 4: The confirmation, on the Appearance page and over the API

**Files:**
- Create: `packages/thallo-contracts/src/Themes/{ContentLossSearch,ContentLoss,ContentWouldDisappear}.php`; `core/src/Content/Blocks/Loss/DbContentLossSearch.php`; `core/src/Content/Http/Controllers/ContentLossController.php`; `admin/src/queries/contentLoss.ts`; `admin/src/components/ContentLossNotice.vue`
- Modify: `GeneralSettingsController`, `UpdateGeneralSettingsData` (`hide_blocks`), `core/routes/admin.php`, `TemplatesAdminController::whileNoThemeChanges`, `admin/src/pages/appearance/index.vue`, `admin/src/composables/useAppearanceChanges.ts`, OpenAPI
- Test: `tests/Integration/ThemeBlocks/ContentLossTest.php`, `ContentLossRaceTest.php`; `admin/src/__tests__/contentLoss.spec.ts`; e2e `admin/e2e/tests/appearance-page.spec.ts`

**Interfaces, produces:**

```php
interface ContentLossSearch
{
    /** @param array<string,list<string>> $lost workspace ('' = this one) => slugs. Goes on for $seconds. */
    public function start(string $user, string $about, array $lost, float $seconds = 5.0): ContentLoss;
    public function resume(string $search, string $user, float $seconds = 5.0): ?ContentLoss;
    /**
     * Under the exclusive lock on live content. Only READS: compares all marks, reads again what changed (at most 200
     * documents; more means "search again"), and never starts a search. Can be repeated with its transaction.
     * @param bool $isConfirmed whether the owner ticked it; without, a complete search that asks nothing is enough
     * @throws ContentWouldDisappear not complete, for another change or user, or no longer true. It holds the state in
     *         memory; nothing is stored
     */
    public function assertConfirmed(string $search, bool $isConfirmed, string $user, string $about, array $lost): void;
    /**
     * After the refused transaction has ENDED: stores what the refusal found as a new search, goes on with it for
     * $seconds, and answers what to show. @throws \LogicException inside a transaction
     */
    public function keep(ContentWouldDisappear $refusal, float $seconds = 5.0): ContentLoss;
}
ContentLoss: search, complete, progress, blocks (slug => label), totals {seen, drafts, saved_sections}, rows (≤ 50), asks (bool)
```

Routes, `content_permission:content.manage,templates.manage` (either): `POST /v1/admin/content-loss/{search}/continue`, `GET /v1/admin/content-loss/{search}?offset=&limit=`. A row's `title` and `link` are null without `content.view` in its workspace; that is decided for each request and never stored.

**The save.** `PUT /settings/general` takes `hide_blocks: string|null`, the search. Without it, where content that visitors see would go: 409, `{"code": "CONTENT_WOULD_DISAPPEAR", "loss": {…}}`. 

1. **Before any transaction**, where `onChoosing()` names a block: `resume()` the confirmed search, or `start()` one. It is stored at once, in a transaction of its own. Not complete, or it asks and nobody confirmed: 409 with it, and nothing else is run.
2. **In the transaction** of the save, under the lock: `assertConfirmed()`, which stores nothing.
3. **Where that refuses**, the transaction is rolled back and ends, and only then `keep()` stores the new search that the 409 names. So the search an answer names is always there.

The theme's key moves into `$first`, the transaction that already refuses a whole save, after the palette and the locale: `whileNobodyWrites` → `assertConfirmed` → save the theme. So a refusal stores nothing. `paletteFence->within($first)` runs whenever the theme changes as well. Where nothing is lost, the theme is saved there under `whileWriting` and no content is read. `LiveContentBusy` → 409 "Content is being published just now. Nothing was saved; try again."

**Without the lock on theme changes** (`ThemeChangeLockUnavailable`): the save goes on as today only if `onChoosing()` is empty; otherwise 409 *"The theme cannot be changed safely just now. Try again."* (Task 13 adds the rule about blocks, here and for `whileNoThemeChanges`.)

- [ ] **Step 1: Write the failing tests**

```php
public function testEachPlaceAloneAsks(string $place): void       // published page, layout, header, footer, scheduled draft; each nested, in a second language
public function testADraftOrASavedSectionIsListedAndNotAskedAbout(): void
public function testARefusedSaveStoresNothingAtAll(): void        // send a new colour, language, logo and theme together
public function testTheWholeWayOverHttp(string $refusedAt): void  // before the transaction, inside it: 409 → continue the search it names until complete → confirm → 200, with the colour, language and logo of the first request stored too
public function testAnImportThatAddsTheBlockUnderTheSameVersionAsksAgain(): void // between the list and the tick
public function testADraftScheduledAfterTheListAsksAgain(): void
public function testTheAnswerToAnotherThemeOrUserOrAnHourOldDoesNotCount(): void
public function testAnIncompleteSearchIsNoConfirmation(): void
public function testOneMorePageBeyondTheFirstFiftyAsksAgain(): void
public function testThereAndBackGivesTheSameBytesAndTouchesNoContentRow(): void
public function testNothingLostReadsNoContent(): void             // and the same statements as before, but for the lock
public function testWithoutALockAnOrdinaryThemeIsStillSaved(): void
public function testWithoutALockALossIsRefused(): void
public function testTitlesNeedContentView(): void                 // the raw JSON contains none
// ContentLossRaceTest, two processes, stopped at `looked` (after assertConfirmed) and before it:
public function testAWriterBeforeTheLookMakesItAskAgain(string $writer): void
public function testAWriterAfterTheLookWaitsAndIsPublishedUnderTheNewTheme(string $writer): void
// writers: publish, scheduled publish, rollback, repoint, layout save, region save, import, save, overwrite and discard of a scheduled draft, schedule
public function testASchedulerStoppedRightAfterItsClaimIsCounted(): void // `processing`, not published yet: it asks; let go of after the change, it publishes under the new theme
public function testADraftSaveAndAScheduleInEitherOrderNeverSlipThrough(string $first): void
public function testABrandColourPublishAndAThemeChangeDoNotDeadlock(): void
```

Admin: the notice lists the rows with links, the totals and **Show all**; a progress line while `complete` is false, with Save off; the tick **Hide these blocks from visitors** only where `asks`; a 409 after the tick replaces the list and clears the tick; other unsaved settings stay in the form.

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** Run them, `tests/Integration/Settings`, `Themes`, vitest, type-check, and the e2e proof. Expected: PASS.
- [ ] **Step 5:** Commit `feat(appearance): ask before a theme hides published content`, with its bullet, which says that a script that switches themes may now be refused.

### Task 5: The same for a live theme's files

**Files:**
- Modify: `ThemeReviewFacts`, `ThemeReviews`, `ThemeReview`, `ThemeChanges` (`useUploadNow`, `restoreNow`, `duplicateNow`, `deleteNow`), `ThemesAdminController`, `ThemeReplaceCommand`, `ThemeRestoreCommand`, `ThemeInstallCommand`, `ThemeReviewPrinter`, `ThemeReviewPanel.vue`, `ThemeActionDialog.vue`, `ThemeUploadDialog.vue`, `admin/src/queries/themes.ts`
- Test: `tests/Integration/ThemeBlocks/LiveThemeLossTest.php`; `admin/src/__tests__/theme-changes.spec.ts`

**Interfaces:** A review's `toArray()` gains `disappears: ?ContentLoss`. `ThemeChanges::{install,replace,restore,duplicate,delete}()` gain a trailing `?string $hideBlocks = null`. `ThemeChangeRefused::WOULD_HIDE`. The body key is `hide_blocks`; commands take `--hide-blocks`, which runs the search to its end, prints all of it and confirms what it printed. `--yes` alone does not.

Where something is lost, the change is made by `changeFilesWhileNobodyWrites($check, $change, $wasLost)`: `$check` is `assertConfirmed()` and the lock on theme changes' `assertHeld()`; `$change` is the one step that is the change today, the rename of the record (`ThemeRecords::write`) or of a copy's folder. `useUploadNow` moves the version's folder into place **before** it, as now, where nobody sees it. Where nothing is lost, as now. Files are never written inside `Connection::transaction()` or `whileNobodyWrites()`.

A refusal is answered like the save's: `keep()` after it has ended, and a new review with it. After `$change` the change stands whatever the connection does, as `ThemeChanges` promises today; `$wasLost` logs it and adds to the answer that content may have been published in that moment, and to look at the pages.

- [ ] **Step 1: Write the failing tests**

```php
public function testEachActionAsksOnEveryWorkspaceItReaches(string $action): void
public function testNothingIsReplacedWithoutTheTick(): void            // record, folder and revision unchanged
public function testAPagePublishedSinceTheReviewAsksAgain(): void
public function testTemplatesManageAloneSeesNumbersAndNoTitles(): void // raw JSON of the review and of the rows
public function testALostConnectionMakesOneChangeOrNone(string $action, string $when): void // lost before the check, after it, right after the write, at the commit: one write of the record, one new revision, or none and the old one; the answer says which
public function testADeadlockInTheCheckRefusesAndWritesNothing(): void
public function testTheSearchARefusalNamesCanBeContinued(): void
public function testYesDoesNotStandInForHideBlocks(): void
public function testAReplacementThatLosesNothingReviewsAsBefore(): void // the same JSON but for disappears: null
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** Run with `ThemeChanges`, `ThemeReplacement`, `ThemeDeletion`, `ThemeOperations` one after the other. Expected: PASS.
- [ ] **Step 5:** Commit `feat(themes): replacing a live theme asks before it hides content`.

### Task 6: Editing a block the theme cannot show

**Files:**
- Modify: `RenderContextExtension::blocks()` (only while annotating), the preview's stylesheet, `admin/src/editor/stage/` where a block's box is found, `core/src/Setup/Doctor/Doctor.php`, `docs/guides/01-appearance.md`, `docs/guides/13-make-a-theme.md`, `CHANGELOG.md`
- Test: `tests/Integration/ThemeBlocks/UndrawnBlockTest.php`; e2e `admin/e2e/tests/undrawn-block.spec.ts`

While annotating: `<div class="thallo-undrawn" …the same id attributes as a drawn block…>{Label}: the current theme cannot show this block</div>`. Otherwise the HTML comment stays byte for byte. `Doctor` gains a check, *Published blocks the theme cannot show*, a warning with counts for each workspace.

- [ ] **Step 1: Write the failing tests**

```php
public function testTheStageGetsALabelledBoxAndAVisitorTheSameCommentAsBefore(): void
public function testAPageWithOneOpensSavesAndPublishes(): void
public function testDoctorCountsThem(): void // after a deleted Theme editor template and a switched-off extension too
```

e2e: select the box, edit a field in the panel, move it, delete it.

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit `feat(editor): a block the theme cannot show can still be edited`.

**Checkpoint 1A:** whole run, time shard N, whole-checkpoint review by a fresh reviewer, fixes, report, then go on.

---

## Checkpoint 1B: the files and the check

### Task 7: Defaults for required fields

**Files:**
- Create: `packages/thallo-contracts/src/ThemeBlocks/BlockDefaults.php`; `core/src/Content/Blocks/BlockDefaultResolver.php`
- Modify: `FieldDefinition`, `ContentTypeSchema`, `BlockTypeRepository` (one row memo, shared with `EngineBlockStyleRegistry`), `FieldValidator`, `BlockFactory`, `RenderContextExtension::blocks()`, `DeliveryItemShaper`, `EnginePublishedEntryBlocksReader`, `DeliveryController` and `DeliveryEtag`, `FieldDefinitionData` (constructor and `toArray()`), `RenderPageCache`, `ShopPageCache`, `BlockTypeController::update`, the admin's field form and block inspector, `admin/src/queries/blockFactory.ts`
- Test: `tests/Unit/Content/FieldDefaultTest.php`, `tests/Integration/ThemeBlocks/BlockDefaultsTest.php`; `admin/src/__tests__/block-defaults.spec.ts`

**Interfaces, produces:**

```php
interface BlockDefaults
{
    /** The data with a default for each required field that has no value. The same array when there is none. */
    public function fill(string $type, array $data): array;
    /** Of the given types' defaults; '' when none has one. Part of cache identities. */
    public function fingerprint(array $types): string;
}
FieldDefinition::$default (mixed, null = none)   // a content type's own fields refuse the key: block fields only
DeliveryEtag::forItem(…, string $defaults = '')  // '' gives the validator of today, byte for byte; forList likewise
BlockTypeDefaultsChanged (event, core)           // purges thallo:render:page, thallo:shop:catalog and thallo:type:{slug} for the types that hold the block
```

`FieldValidator` with `$strict`: a required field without a value is satisfied by its default, and **the cleaned payload does not get it**. `fill()` is applied for each block at every depth, in `blocks()` before `$env->render` and in the delivery reader, and nowhere else. `FieldDefinitionData` takes `mixed $default = null` and gives the key back only when it was sent: the array of a field without one stays as it is.

**A page that is being drawn while a default changes.** It would be put back after the purge with the old value. So both page caches have a mark of the workspace's defaults in their key, read before anything of the page: `''` where no block has a default, which gives the key of today, otherwise a new random value, written to the cache after each commit that changes one and worked out from the database where the cache has none. A drawing that began before the change is stored under the old mark, which nobody reads again.

The inspector shows `Default: {value}` as the placeholder, and for a choice as a first entry that stores nothing.

- [ ] **Step 1: Write the failing tests**

```php
#[DataProvider('refused')] // rich text, blocks, asset, reference, json, box, token, multiple, not required, a value the field refuses
public function testADefaultThatIsNotAllowedIsRefused(array $field): void
#[DataProvider('empty')]  // absent, null, '', []
public function testItStandsInForNoValueOnThePageInTheApiAndAtPublish(mixed $stored): void // and the stored version has no such key
public function testFalseAndZeroAreValues(): void
public function testANewBlockLeavesAChoiceWithADefaultEmpty(): void // default = the second option; shown second on page and API
public function testANewBlockStillTakesTheFirstOptionWithoutOne(): void
public function testAChangedDefaultReachesACachedPageAndAnOldEtag(): void // 200 with the new value, not 304; nothing published
public function testADefaultSetInTheAdminIsStoredAndReadBack(): void    // through HTTP, and one that is not sent stays away
public function testAShopPageShowsAChangedDefault(): void
public function testADrawingThatEndsAfterTheChangeIsNotServedAgain(string $cache): void // page, shop; stopped between reading the block and storing the page
public function testWithoutDefaultsTheCacheKeysAreTheSameAsBefore(): void
public function testWithoutDefaultsTheEtagIsTheSameAsBefore(): void       // the literal value, taken before the change
public function testTheSameQueriesAsBeforeWithoutDefaults(): void         // shipped default theme's pages, counted with CountingPdoStatement
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. If the count goes up for any page in the last test, report it at the checkpoint with the page and number; do not hide it behind a cache.
- [ ] **Step 4:** Run with `tests/Integration/Content`, `DeliveryFlowTest`, `Render`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(blocks): a required field can have a default`.

### Task 8: Reading the two files

**Files:**
- Create: contracts `ThemeBlocks/{BlockDefinition,StarterPage,ThemeParts,ThemePartsReader,BlockRegistry}.php`; render `Themes/Parts/{BlockFile,PageFile,ThemePartsReaderFromFiles,IdShapes}.php`
- Modify: `ThemeArchiveRules` (`blocks/{slug}.json`, `pages/{name}.json`, directly in those folders), `ThemeArchiveReader`, `config/render.php`
- Test: `tests/Unit/Render/ThemePartsReaderTest.php`, `ThemeArchiveReaderTest.php`

**Interfaces, produces:**

```php
ThemePartsReader::read(string $dir): ThemeParts            // never throws over a file's content
ThemeParts: blocks (slug => BlockDefinition), pages (name => StarterPage), problems (list<{file, message}>), digest (sha256 of all the files)
BlockDefinition::toArray(): array                          // canonical: same meaning, same array
    slug, label, fields, icon, category, description, styleCapabilities, styleTargets, flags, starterContent
StarterPage: name, label, category, description, preview, needs, placeholders, blocks
IdShapes::in(array $value, array $fields): list<string>    // paths in it that hold an id of some site
```

Read with a size cap before `json_decode(…, depth: 64)`; a pattern is compiled only after `TemplateLimits`' length cap; fields go through the same parsing as `BlockTypeRepository::assertBlockSchema()`, reached through a contract: `BlockRegistry` starts here with `assertFields(array $fields): void` alone, implemented in core. Task 9 adds `reservedSlugs()`, and Task 11 the rest. `slug`: `/\A[a-z][a-z0-9_-]*\z/`. A page name: the theme name rule. A placeholder is `{"at": [0, "data", "content", 2, "data", "link"], "kind": "link", "label": "Where to buy"}`, with a path that exists in `blocks`.

`IdShapes` knows an id by its field (`reference`, `asset`, a style class list, a product, category, menu or form option) and, in `json` and nested settings, by form: 12 characters of `[A-Za-z0-9_-]` mixed as the id maker does, or a UUID. A block file is searched whole: `starter_content`, each `default`, each field's settings.

> **Revised 2026-12-19 (spec "`pages/{name}.json`"):** no check by form. `IdShapes` refuses by place only — in data: reference, picture (unless only `theme_asset`/`alt`) and site-options fields (products, categories, menus, forms, tags); in settings: `classes` and uploaded typefaces; nested blocks only where a field holds blocks. Thallo's and the packs' fields by name, held both ways by a test over every contributor. `PagePortability` empties by the same rules. Text of any form passes; the export's `WorkspaceIds` is what keeps this workspace's ids out.

- [ ] **Step 1: Write the failing tests**

```php
public function testGoodFilesReadAsTheyAre(): void                 // with every key; canonical whatever the order of keys
#[DataProvider('bad')]  // unknown key, slug key, format 2, over 256 KB, 101 files, 501 blocks, too deep, an id on a block, an unknown placeholder, a path to nowhere, layout_only
public function testEachFaultNamesItsFileAndLeavesTheRest(array $files, string $file, string $says): void
#[DataProvider('ids')]  // an id in a page's asset, reference, style class and json; in a block's starter_content, default, field settings, nested settings
public function testAnIdOfASiteIsAFault(array $files, string $path): void
public function testHostileFilesEndInTimeAndMemory(): void         // 10 000 levels, a pattern that backtracks, 5 MB on one line: < 1 s, < 32 MB more
public function testTheZipRulesTakeThemAndStillRefuseOthers(): void // blocks/a.txt, pages/a/b.json, blocks/a.twig
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit `feat(themes): block and page files in a theme`.

### Task 9: The check and the review

**Files:**
- Modify: `BlockRegistry` and its implementation, `ThemeCheck`, `ThemeCheckResult`, `TemplateLinter::lint` (an optional type that stands in for the stored one), `SlotLint`, `TargetLint`, `TemplatesAdminController` (a warning for a kept field or setting), `ThemeReviewFacts`, `ThemeCheckCommand`, `ThemeReviewPrinter`, `ThemeReviewPanel.vue`
- Test: `tests/Integration/ThemeBlocks/ThemePartsCheckTest.php`; `admin/src/__tests__/theme-upload.spec.ts`

**Interfaces:** Consumes `ThemePartsReader::read`. Produces `ThemeCheckResult::$parts` (`{blocks: list<{slug,label}>, pages: list<{name,label}>}`) and `TemplateLinter::lint(string $source, string $name, ?BlockDefinition $as = null)`.

A reserved slug is one that a `StarterBlockTypeDefinition` or `StarterBlockTypes` holds, hidden ones included (`BlockRegistry::reservedSlugs(): list<string>`). A page is validated as a save does, each `theme_asset` standing in for a valid media id. Messages are the spec's. For a hand-copied folder the problems of these files never enter `stops`.

- [ ] **Step 1: Write the failing tests**

```php
#[DataProvider('refusals')] // one for each of the spec's problems
public function testEachProblemIsFoundAndNamesItsFile(array $theme, string $file, string $says): void
public function testATemplateIsHeldToTheThemesOwnDefinition(): void  // the stored type has one more inner-blocks field: no problem
public function testALiveFolderWithABadBlockFileStaysLive(): void    // pages as before; the block and page left out; the card says so
public function testTodaysZipsReviewAsBefore(): void                 // every theme fixture: same JSON but for `parts` and the new notice
public function testAPageThatNeedsAMissingPackIsANotice(): void
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** Run with `Themes`, `ThemeChanges`, `Templates`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(themes): the check and the review know a theme's blocks and pages`.

**Checkpoint 1B:** whole run, review, report.

---

## Checkpoint 1C: going live

### Task 10: The update rules

**Files:**
- Create: `core/src/Content/Blocks/Theme/{BlockUpdateRules,BlockShape}.php`; contracts `ThemeBlocks/{BlockPlan,BlockConflict}.php`
- Test: `tests/Unit/Content/Blocks/BlockUpdateRulesTest.php`

A pure class: no database and no files. It holds the whole contract of the spec's *Updates*, *When a theme goes live…* and *Going back to a theme*.

**Interfaces, produces:**

```php
BlockUpdateRules::apply(BlockShape $now, BlockDefinition $wanted, ?BlockDefinition $lastApplied, string $theme, array $migratedAway): BlockPlan|BlockConflict
BlockShape: BlockDefinition $stored, ?BlockDefinition $byThemes, array<string,string> $setBy  // part => theme, e.g. 'field.title.required' => 'logright'
BlockPlan: BlockDefinition $stored, BlockShape $shape, list<string> $notices, bool $changes
BlockConflict: string $block, ?string $field, string $why, bool $ownerCanMigrate
```

`$lastApplied` null = this theme meets the block for the first time; not null = it updates or returns, and only what differs between `$lastApplied` and `$wanted` is held to the rules for changes. `$migratedAway` = field names that a completed migration deleted or renamed since then.

A part of the stored block counts as the **site's** when it differs from `$byThemes`.

- [ ] **Step 1: Write the failing tests**

```php
#[DataProvider('contract')] // one row for each line of the spec's Updates table × {untouched, changed by the site}
public function testTheContract(…): void
public function testReturningNeverFailsBecauseOfAnotherTheme(): void
// A: title required, no default. B: no title; other label, icon, default and option. A again: title required, A's label and icon,
// B's option and field kept, B's default kept where A has none.
public function testWhatTheSiteSetStaysThroughThereAndBack(): void   // the same, with the owner changing one of each kind
public function testAReturnWithAChangedFileIsHeldToTheRulesForThatChangeAlone(): void
public function testAFieldMigratedAwayStaysAwayUnlessItIsDeclaredDifferently(): void
public function testItIsStable(): void                               // applying the result again changes nothing
public function testASiteMadeBlockGetsOnlyFieldsAndOptions(): void
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit `feat(blocks): the rules for a block that a theme changes`.

### Task 11: Ownership, planning and writing

**Files:**
- Create: migration `052_CreateThemeBlockTables.php`; `core/src/Content/Blocks/Theme/{ThemeBlockRepository,ThemeBlockPlanner,ThemeBlockWriter}.php`
- Modify: `ThalloTenantTables`, the adoption step for the first workspace, `BlockTypeController::destroy` (declined), `BlockTypeKind` and `StarterBlockTypeSync` (leave a theme's block alone), `Doctor`; `ci.yml` (shard O)
- Test: `tests/Integration/ThemeBlocksLive/ThemeBlockWriterTest.php`

**Tables**, both a workspace's: `theme_blocks` (`theme`, `slug`, `introduced` bool, `original` json, `applied` json, `applied_at`, `declined` bool; unique `theme, slug`) and `theme_block_shapes` (`slug`, `shape` json, `set_by` json; unique `slug`). `theme` is lower-cased.

**Interfaces, produces** (`BlockRegistry`, complete):

```php
/** Reads only. @return array{plans: list<BlockPlan>, conflicts: list<BlockConflict>, lacking: array<string,int>} in the workspace in effect */
public function plan(string $theme, ThemeParts $parts, bool $restoreDeclined): array;
/** In the caller's transaction. Locks the rows, plans again. @throws BlocksChangedMeanwhile when the plan is not the same */
public function write(string $theme, ThemeParts $parts, array $plan): void;
public function assertFields(array $fields): void;
public function reservedSlugs(): array;
/** Whether the theme has blocks here, or a record of them */
public function knows(string $theme): bool;
```

`lacking`: for a theme that returns, how many published pages hold a block without a value for a field that becomes required again. `write` raises `BlockTypeDefaultsChanged` after the commit where it applies. A migration of one of the blocks that runs or has failed is a conflict.

- [ ] **Step 1: Write the failing tests**

```php
public function testEachLineOfTheTableOfWhatIsThere(): void        // nothing, Thallo's, a switched-off pack's, another theme's, the site's same, the site's other
public function testThereAndBackWithAPagePublishedMeanwhile(): void // not refused; page still published and drawn; publishing it asks for the field; lacking = 1
public function testTwoThemesOnOneBlockAndEitherDeleted(): void
public function testABlockTheOwnerDeletedStaysDeletedUntilTheThemeIsChosenAgain(): void
public function testAnEditBetweenPlanAndWriteStopsIt(): void
public function testTurningWorkspacesOnKeepsTheRecordsWithTheFirst(): void
public function testAPackThatComesLaterLeavesTheThemesBlock(): void // and doctor names the clash
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** Run with `Tenancy`, `Blocks`, `Setup`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(blocks): who a theme's block belongs to`.

### Task 12: The waiting version

**Files:**
- Create: migration `053_CreateThemeConfirmationsTable.php` (`theme_confirmations`: `uuid`, `theme`, `version`, `confirmed_at`; the installation's, no tenant); `packages/thallo-render/src/Themes/Store/{WaitingVersion,WaitingVersions}.php`
- Modify: `ThemeRecord`, `ThemeRecords`, `ThemeResolver`, `ThemePlacement`, `ThemeCleanup`, `ThemeLock::exclusive`, `RenderServiceProvider`
- Test: `tests/Unit/Render/ThemeRecordsTest.php`, `ThemeResolverTest.php`; `tests/Integration/ThemeBlocksLive/WaitingVersionTest.php`, `WaitingVersionCrashTest.php`

**Interfaces, produces:**

```php
WaitingVersion: theme, version, revision, id, isCopied (bool: its folder was made for this change), since
                                                     // a file of its own: themes/.installed/{name}.waiting.json
ThemeRecord::withWaiting(?self $record, WaitingVersion $waiting): self // replacedBy(), restored() or the first record, with the waiting revision
WaitingVersions::confirm(string $id, string $theme, string $version): void   // the caller's transaction writes the row
WaitingVersions::isConfirmed(string $id): ?bool      // on a connection of its own; null = the database cannot be asked
WaitingVersions::settle(): list<string>              // under the exclusive lock; themes it settled
new ThemeResolver($themesDir, $packThemesDir, ?\Closure $isConfirmed = null)
```

- **The note is a file beside the record, and the record is not touched until it is settled.** `ThemeRecord::fromArray()` refuses a record that is not deleted and has no `current`, so a first installation could not be noted in one, and a record marked as deleted would have an older Thallo clear the theme away and switch off its edits. An older Thallo does not know the file, and serves what the record says.
- The resolver reads the note **before** the record: settling writes the record first and removes the note last, so whoever finds no note reads a settled record.
- It asks only where there is a note, once for each unit of work. True → the waiting version and its revision. False, null or no closure → what the record says, and without a record there is no theme. `resolveRevision()` knows the waiting revision only when it is confirmed. A confirmed version whose folder is gone is not served, and doctor says so.
- `isConfirmed` never uses the site's connection while that has a transaction open: it would see its own row.
- `ThemeLock::exclusive()` settles first, before the work. Settling a confirmed one writes the record, then removes the note, then the row. Settling one that is **known not to be** confirmed removes the note, then clears its folder under its lease, but only where `isCopied` is true and the record names the version nowhere. **A Restore's version was installed before: its folder always stays**, to be restored again.
- **An answer that could not be had is no answer.** Where `isConfirmed()` is null, note, record, row and folder all stay, whatever is asked next: the theme change that wanted to settle is refused with "The database cannot say yet whether the last change of this theme was made. Try again.", and the scheduled run tries again.
- `ThemeCleanup` never takes a waiting version's folder.

- [ ] **Step 1: Write the failing tests**

```php
public function testAThemeWithNothingWaitingIsReadAsTodayAndAsksNothing(): void
public function testARequestBetweenTheNoteAndTheCommitGetsTheOldVersionWhole(string $what): void // page, cached page, asset, delivery answer
public function testOneRightAfterTheCommitGetsTheNewOneThoughNothingIsSettled(string $what): void
public function testWithNoDatabaseTheLastConfirmedVersionIsServed(): void
#[DataProvider('steps')] // moved, noted, locked, looked, written, committed, settled
public function testKilledAtEachStepIsWholeAndTheNextChangeSettlesIt(string $step, bool $isNew): void
public function testARequestKeepsItsAnswerThroughTheCommit(): void
public function testSettlingTwiceAtOnceIsOne(): void
public function testAnOlderThalloServesWhatItServedBefore(string $what): void // a first installation, a Replace, a Restore, each waiting; with the record classes of beta.122 kept as a fixture
public function testAFailedRestoreKeepsThePreviousVersionAndCanBeRepeated(string $step): void
public function testADatabaseThatDoesNotAnswerSettlesNothing(string $who): void // the next change, the scheduled run; afterwards each outcome is settled as the database has it
public function testACommitNobodyCanConfirmEndsAsTheDatabaseHasIt(bool $wasCommitted): void
public function testADeadlockRepeatsTheTransactionAndMovesNoFile(): void
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** Run with `ThemeReplacement`, `ThemeChanges`, `Themes`, one after the other. Expected: PASS.
- [ ] **Step 5:** Commit `feat(themes): a new version waits until its change is committed`.

### Task 13: All or nothing

**Files:**
- Create: `packages/thallo-render/src/Themes/ThemeGoingLive.php`; contracts `ThemeBlocks/ThemeBlocksOfChoice.php`, with its `ThemeChoicePlan` (for core's settings save)
- Modify: `GeneralSettingsController`, `ThemeChanges`, `ThemeReviewFacts`, `TemplatesAdminController::whileNoThemeChanges`, `TenantContextRunner` use as in `ThemeUsage`
- Test: `tests/Integration/ThemeBlocksLive/GoingLiveTest.php`, `GoingLiveCrashTest.php`

**Interfaces, produces:**

```php
// render; used by Install, Replace and Restore
ThemeGoingLive::plan(string $name, string $dir, array $effects): ThemeGoingLivePlan   // needsDatabase(), conflicts, notices, lacking, skipped (workspaces that are not active)
ThemeGoingLive::commit(ThemeGoingLivePlan $plan, ThemeReview $review, ?string $hideBlocks, \Closure $note): void
// contract; used by the settings save, inside its one transaction
ThemeBlocksOfChoice::plan(string $theme): ThemeChoicePlan; ::write(ThemeChoicePlan $plan): void; ::concerns(string $theme): bool
```

Order in `commit`: note the waiting version → transaction { `whileNobodyWrites` where something is lost, else `whileWriting` → `assertConfirmed` → for each workspace, as that workspace: `BlockRegistry::write` → `assertHeld()` → `WaitingVersions::confirm` } → settle → the rest of `finish()`. A plan with no block change takes the way of today.

Refusals, each with nothing changed: a conflict (`{workspace, block, field, why}` for all of them, not the first), a running migration, Duplicate of a theme with blocks under a name that would be live at once, `LiveContentBusy`.

Without the lock on theme changes: refused when `concerns()` is true for the theme before or after. The Theme editor's save: refused when the theme has blocks.

- [ ] **Step 1: Write the failing tests**

```php
public function testAConflictInTheLastOfThreeWorkspacesChangesNothingAnywhere(string $action): void // block types, records, choice, theme record, folders, cache keys: compared whole
public function testAFailureAtEachStepChangesNothing(string $step): void
public function testKilledAtEachStepOfASaveAndOfAReplace(string $action, string $step): void
public function testInstallingWithoutGoingLiveWritesNoRow(): void
public function testASuspendedWorkspaceIsNamedAndLeftAlone(): void
public function testWithoutTheLockAThemeWithBlocksIsRefusedAndStoresNothing(string $way): void // choose, leave, Theme editor
public function testWithoutTheLockAThemeWithoutBlocksIsSavedAsToday(): void
public function testDuplicateUnderALiveNameIsRefusedWithBlocks(): void
public function testChoosingShowsTheBlocksInTheNextListOfBlockTypes(): void
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS, with `Settings` and `ThemeOperations`.
- [ ] **Step 5:** Commit `feat(themes): a theme brings its blocks, to every workspace or none`.

### Task 14: What is offered, and what Settings says

**Files:**
- Create: contracts `ThemeBlocks/ThemeBlockOffer.php`, implemented in render over `BlockTemplates`
- Modify: `BlockTypeController` (`index`, `present`), the editor's block list and allowed-block pickers, `admin/src/pages` block types
- Test: `tests/Integration/ThemeBlocksLive/BlockOfferTest.php`; `admin/src/__tests__/theme-block-offer.spec.ts`

**Interfaces:** `ThemeBlockOffer::isDrawn(string $slug): bool`, for the theme in effect. A block type row gains `theme: ?{name, label, changed_here: bool}` and `offered: bool`. `offered` is false only for a block that a theme introduced and the theme in effect does not draw. The row is still in the list: an existing block must open.

- [ ] **Step 1: Write the failing tests:** hidden after a switch and back after switching back, with no row written; a template in the Theme editor offers it again; a site-made block is always offered; a theme that draws another theme's shared block offers it; `active` is never touched; Settings shows *From the theme "Logright"* and *Changed here*; the block's own Active switch still works.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit `feat(blocks): a theme's blocks are offered while the theme can draw them`.

### Task 15: The repair, and its warning

**Files:**
- Create: `core/src/Content/Blocks/Theme/{ThemeBlockRepair,RunThemeBlockRepairJob}.php`; `packages/thallo-render/src/Console/ThemeBlocksCommand.php`; `admin/src/components/ThemeBlockWarning.vue`
- Modify: `ProvisionCommand`, the workspace created and restored events, `BlockTypeController::index`, a provision step `core/src/Content/Blocks/Theme/ThemeBlocksScheduleStep.php` (below), `Doctor` (conflicts, and a version that has waited for more than 15 minutes), the admin's shell, `docs/guides/13-make-a-theme.md`, `docs/guides/01-appearance.md`
- Test: `tests/Integration/ThemeBlocksLive/ThemeBlockRepairTest.php`; `admin/src/__tests__/theme-block-warning.spec.ts`

**Interfaces:** `ThemeBlockRepair::run(bool $restoreDeleted = false, bool $dryRun = false): RepairResult{added, changed, conflicts}` for the workspace in effect. It takes the lock on theme changes `shared`, and gives up quietly when it is busy. What it did last is kept as `theme, digest, applied_at, conflicts` in the workspace's cache, with the tables as the truth. `GET /v1/admin/block-types/theme-warning` → `{conflicts: [{block, with, why, solve}]}`, for `content.manage` or `templates.manage`.

**The schedule reaches every installation.** A task in `config/schedule.php` would not reach a site that keeps its own copy of that file. `ThemeBlocksScheduleStep` does what `DocsSyncScheduleStep` does, from `thallo:provision`: it registers `theme_blocks` (`*/5 * * * *`, `RunThemeBlockRepairJob`, which also settles waiting versions) with `JobScheduler::registerInDatabase()`. That is idempotent, and keeps a task that an operator switched off as it is. Without the scheduler's database storage it registers nothing and provision says: *"A theme's blocks are repaired only by provision, the admin's block list and `render:theme:blocks`: the scheduler's database store is off (SCHEDULE_DATABASE_STORE)."* The task is in neither `config/schedule.php` nor the skeleton, so it cannot run twice.

- [ ] **Step 1: Write the failing tests**

```php
public function testProvisionRegistersTheTaskOnceOnASiteWithItsOwnSchedule(): void // twice → one row, the same uuid
public function testATaskThatAnOperatorSwitchedOffStaysOff(): void
public function testWithoutTheSchedulersStoreProvisionSaysWhatRemains(): void
#[DataProvider('ways')] // RENDER_THEME, a changed folder, a new workspace, one that returns × provision, schedule, block list, command
public function testItAddsWhatIsMissing(string $cause, string $runner): void
public function testAListWithNothingToDoCostsNoQueryMore(): void
public function testAConflictWritesNothingAndWarnsUntilItIsSolved(): void   // a workspace that returns; each block, what it clashes with, how to solve it
public function testItNeverFailsTheListADeployOrAPage(): void
public function testItDoesNotBringBackADeletedBlockOrAMigratedField(): void // nor with --dry-run; the block with --restore-deleted
public function testItWaitsForARunningMigration(): void
public function testAPublicRequestNeverRepairs(): void
public function testTheScheduleSettlesAWaitingVersion(): void
```

Admin: the warning is on every page, has no close button, and goes once it is solved; it is not there for an author.

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS, with `Setup`, `Tenancy`, and `composer test:skeleton` (MAMP PHP first on PATH).
- [ ] **Step 5:** Commit `feat(themes): themes that go live by themselves get their blocks`.

**Checkpoint 1C:** whole run, time N and O, review by a fresh reviewer with the crash and race tests in focus, report.

---

## Checkpoint 1D: updates

### Task 16: Replace and Restore by the contract

**Files:**
- Modify: `ThemeChanges::{useUploadNow,restoreNow}`, `ThemeReviewFacts`, `TemplateBlockLoss` (inner-blocks fields), `BlockPlaceSearch` (a block in a given field of a given block), `ThemeReviewPanel.vue`, `ThemeReviewPrinter`
- Test: `tests/Integration/ThemeBlocksLive/ThemeBlockUpdateTest.php`; `admin/src/__tests__/theme-changes.spec.ts`

**Interfaces:** Consumes `BlockUpdateRules`, `ThemeGoingLive`. `ContentLossSearch`'s `$lost` takes `slug` and `slug.field` (the blocks in that field). The review gains `blocks: {added, changed: [{slug, label, notices}], conflicts, lacking, migrated_away}`.

A refusal names the block, the field and both ways out, in the spec's words; where the owner's way deletes what is in the field, it says so.

- [ ] **Step 1: Write the failing tests**

```php
public function testEachLineOfTheContractThroughARealReplace(…): void // the provider of Task 10, against a live block with content
public function testOneTwoOneTwoKeepsAndShowsEverything(): void        // new fields filled in under 2; also an inner-blocks field added, and one dropped
public function testADroppedInnerBlocksFieldInUseAsksAndOneNotInUseDoesNot(): void
public function testADroppedRequiredFieldDoesNotStopANewBlockFromBeingPublished(): void
public function testARefusalSaysWhatTheMigrationWouldDelete(): void
public function testAfterTheOwnersMigrationTheVersionInstalls(string $op): void // delete, rename; the repair ran in between
public function testRestoreLeavesOutWhatWasMigratedAwayAndSaysSo(): void
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit `feat(themes): updating a theme updates its blocks and keeps what was entered`.

**Checkpoint 1D:** whole run, review, report.

---

## Checkpoint 1E: starter pages

### Task 17: The library and the copy

**Files:**
- Create: `core/src/Content/Patterns/{ThemePages,StarterPageInserter}.php`; a contract `ThemeBlocks/ThemeInEffect.php` (`parts(): ?ThemeParts`, `asset(string $path): ?string`), implemented in render
- Modify: `PatternLibrary::all()`, `PatternController`, `core/routes/admin.php`; migration `054_CreateThemePageImagesTable.php` (`sha256`, `blob_uuid`; a workspace's, so in `ThalloTenantTables`; unique `sha256`)
- Test: `tests/Integration/ThemeBlocks/StarterPagesTest.php`

**Interfaces, produces:** library slug `theme:{theme}:{name}`, `kind: 'page'`, `insert: true`, `placeholders`. `POST /v1/admin/patterns/{slug}/insert` (`content.edit`) → `{blocks, placeholders, without_pictures: bool}`, blocks without ids.

An image goes through the framework's upload path (`FileUploader::uploadMedia`), on a temporary copy, with the same type, size and permission rules. It is used again while its blob is active. All images are copied before anything is answered. A page whose `needs` is not switched on, or that the site cannot validate, is left out; the second is logged once.

- [ ] **Step 1: Write the failing tests**

```php
public function testItIsInTheLibraryOfItsWorkspaceOnlyAndAfterThePacks(): void
public function testInsertingMakesNoEntryAndGivesValidBlocks(): void
public function testTwiceGivesOneCopyOfEachPicture(): void        // and another after the first was deleted from the library
public function testReplacingRestoringAndDeletingTheThemeLeavesPageAndPicturesAlone(): void
public function testWithoutTheRightToUploadItComesWithoutPictures(): void
public function testAFullDiskInsertsNothingAndTheNextTryUsesWhatWasCopied(): void
public function testItAppearsWhenWhatItNeedsIsSwitchedOn(): void
public function testABrokenPageFileNeverFailsTheLibrary(): void
public function testASlugOfAnotherThemeOrAPathIs404(): void
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit `feat(editor): a theme's starter pages in the Templates library`.

### Task 18: Choosing one in the editor

**Files:**
- Modify: `admin/src/queries/patterns.ts` (`insertStarterPage(slug)`), `admin/src/editor/stage/useStageEditor.ts`, the library's card, a new `admin/src/editor/PlaceholderList.vue`
- Test: `admin/src/queries/patterns.spec.ts`, `admin/src/__tests__/starter-pages.spec.ts`; e2e `admin/e2e/tests/pattern-library.spec.ts` with rebuilt fixtures

The card shows the `preview`. Choosing asks the server, then `allocateIds` as for every pattern. The list of placeholders takes the author to each field, marks it done once it has a value, and goes when the page is left. It is not stored.

- [ ] **Step 1: Write the failing tests:** fresh ids at every depth; two inserts share none; a failed copy inserts nothing and says why; each placeholder selects its block and field after other blocks were moved; undo takes the whole page out at once; a page with a required placeholder cannot be published and says which field.
- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** vitest, type-check, lint, and the e2e proof: PASS.
- [ ] **Step 5:** Commit `feat(editor): what to fill in after choosing a starter page`.

### Task 19: The docs for Part 1

**Files:** `docs/guides/13-make-a-theme.md` (both files with a complete small example, the update contract, prefixes, why a field is never renamed), `docs/guides/01-appearance.md` (blocks a theme brings, the tick, updates, the warning), the template reference, the spec's *Limits to document*, `CHANGELOG.md`.

- [ ] **Step 1:** Add a test that builds the guide's example from the Markdown itself, checks it with `render:theme:check` and installs it. Expected: FAIL.
- [ ] **Step 2:** Write the docs. **Step 3:** Run it and `tests/Unit/Docs`. Expected: PASS. **Step 4:** Commit `docs(themes): blocks and starter pages in a theme`.

**Checkpoint 1E, and the end of Part 1:** whole run, every Playwright proof, `composer test:skeleton`, a review of all of Part 1 by a fresh reviewer, report. Then go on with Part 2.

---

# Part 2: writing the files from the admin

## Checkpoint 2A: the export

### Task 20: What may be chosen, and by whom

**Files:**
- Create: contracts `ThemeBlocks/ContentExport.php`; `core/src/Content/Export/ExportableContent.php`
- Modify: `ThemesAdminController` (routes `GET /themes/{name}/export/content`, `POST /themes/{name}/export/review`, `POST /themes/{name}/export`)
- Test: `tests/Integration/ThemeBlocks/ExportPermissionTest.php`

**Interfaces, produces:**

```php
ContentExport::choices(Request $request): ExportChoices       // pages {uuid, title, locale, draft}, blocks {slug, label}; empty without the right
ContentExport::read(Request $request, ExportSelection $s): ExportedContent // @throws NotFoundHttpException for whatever may not be read
ExportSelection: pages (uuid => {name, label, locale}), blocks (slugs)
ExportedContent::$sources     // what was read, each with a sha256: page versions, draft revisions, block definitions, template edits, pictures
```

`templates.manage` on each route **and** `content.view` in the workspace, asked in the code for each request, for every page, block and picture. The review gives a token for the selection **and for everything that was reviewed** (Task 22); the zip reads and asks everything again. The plain `GET /themes/{name}/download` is not touched.

- [ ] **Step 1: Write the failing tests**

```php
public function testThePlainDownloadIsAsItWas(): void              // the same bytes for templates.manage alone
#[DataProvider('things')] // published page, draft, picture of a page, block as the site has it, a page of another workspace, a trashed page
public function testWithoutContentViewEachIsAsIfItWereNotThere(string $thing, string $route): void // 404, and neither title nor id in the answer
public function testARightTakenAwayAfterTheReviewStopsTheZip(): void
public function testAForgedSelectionGetsNothing(): void
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit `feat(themes): choosing blocks and pages to put in a theme's zip`.

### Task 21: What each dependency becomes

**Files:**
- Create: `core/src/Content/Export/{PagePortability,WorkspaceIds}.php`
- Test: `tests/Integration/ThemeBlocks/PagePortabilityTest.php`

**Interfaces, produces:**

```php
PagePortability::page(array $blocks, …): PortablePage        // {blocks, placeholders, images (path => blob), notes: list<{place, kind, what, becomes}>}
PagePortability::block(array $row): PortableBlock            // {definition, notes}; starter content, defaults, field settings, all nested
WorkspaceIds::in(string $json): list<{kind, id, at}>         // every entry, media, style class, menu, product, category and form id of the workspace
```

It walks by field type, then searches what it does not know. A style class goes through `DetachTransformation`, one class after the other in their order. An image's name is `img/{first 16 of its sha256}.{ext}`.

- [ ] **Step 1: Write the failing tests**

```php
#[DataProvider('dependencies')] // one for each line of the spec's table, at the top and three levels deep
public function testWhatEachBecomes(…): void
#[DataProvider('planted')] // each kind of id × {page: json, rich text, setting; block: starter content, default, field setting, nested setting; template}
public function testAnIdLeftAnywhereIsFoundAndNamed(string $kind, string $place): void
public function testAnOrdinaryWordOfTwelveLettersIsNoId(): void    // only ids the workspace has
public function testAPageMadeOfClassesLooksTheSameWithoutThem(): void // computed styles in tools/style-proofs
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit `feat(themes): what a page depends on, made portable`.

### Task 22: The zip and the dialog

**Files:**
- Create: `packages/thallo-render/src/Themes/Archive/ThemePartsWriter.php`
- Modify: `ThemeArchiveWriter`, `ThemesAdminController`, `ThemeDownloadDialog.vue`, `admin/src/queries/themes.ts`, OpenAPI, both guides
- Test: `tests/Integration/ThemeBlocks/ThemeExportTest.php`; `admin/src/__tests__/theme-export.spec.ts`

**The zip is what was reviewed.** The review makes every file that the zip would have and stores, with its token, the sha256 of each of them and of each source: the page version or the draft's content, each block definition, each template with its edits, each picture's bytes, and the theme's own files. The zip is made from one snapshot of the database (`REPEATABLE READ`), and compared before a byte is sent. Anything else than before: 409 `EXPORT_CHANGED`, which names what changed, and the dialog opens a new review. No zip is sent.

`WorkspaceIds::in()` runs over every file made for the zip, as the last thing before it is closed; one that is found stops it with its place. Then `ThemeCheck` over the folder, whose problems are said as Download says them. Nothing is written to the theme on the server.

The dialog: **Blocks and pages** only with the right and for the theme in effect; a block that a page uses is ticked and cannot be left out; the review lists every note with its page or block; a name and label for each page; the reminder that words and pictures go to whoever gets the zip. With nothing ticked, the zip is today's.

- [ ] **Step 1: Write the failing tests**

```php
public function testTheZipPassesThisSitesOwnCheck(): void
public function testWithNothingChosenTheBytesAreTodays(): void
#[DataProvider('sources')] // a page published again, a draft saved, a block's label and field, a Theme editor template, a picture replaced, a theme replaced
public function testWhatChangedSinceTheReviewNeedsANewOne(string $source): void // 409, no zip, and it names it
public function testABlockInTheAdminBecomesAFileWithItsTemplate(): void  // edits of the Theme editor included; without a template: refused
public function testTheThemeOnTheServerIsUntouched(): void
public function testAnIdThatIsLeftStopsTheZip(): void
public function testTheSizeLimitCountsThePictures(): void
public function testExportedThenInsertedLooksTheSame(): void             // pixel for pixel, a page without placeholders
```

- [ ] **Step 2:** FAIL. **Step 3:** Implement. **Step 4:** PASS. **Step 5:** Commit `feat(themes): download a theme with the blocks and pages made here`.

**Checkpoint 2A:** whole run, review with permissions and ids in focus, report.

## Checkpoint 2B: the acceptance test

### Task 23: From one installation to a fresh one

**Files:**
- Create: `scripts/theme-parts-proof` (like `scripts/theme-upload-proof`, for two sites), `admin/e2e/tests/theme-parts-journey.spec.ts`
- Modify: `.github/workflows/builder-proofs.yml`

Installation A is the repository's site on `app_test`. Installation B is made from the packages as `composer test:skeleton` does it, with a database `app_b_test`, folders and media of its own, and no address or file of A. The zip is what Playwright downloaded. The script refuses any database whose name does not end in `_test`.

- [ ] **Step 1:** Write the spec's six steps as one test, in a real browser. In step 5, search all of B's tables and files for every id of A.
- [ ] **Step 2:** Run it. Whatever fails is a finding: fix it in the task that owns it, with a test there.
- [ ] **Step 3:** Run it three times in a row locally, then the whole run and every proof. Expected: PASS.
- [ ] **Step 4:** Commit `test(themes): a theme with blocks and a page, from one site to a fresh one`.

**Checkpoint 2B, the end:** an independent review of the whole, the docs read through once as an author and once as an owner, report. Cutting a beta is the user's word.
