# Theme Upload and Download Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An owner checks a theme (Part 1), installs one from a zip and downloads one (Part 2), and replaces, restores and deletes one (Part 3), without the live site ever serving half a theme.

**Architecture:** Uploaded themes live in immutable version folders under `themes/.installed/{name}/{version}/`. One JSON record per theme names the current and previous version, and an atomic rename of that record is the commit. One resolver turns a name into a folder and a revision; the revision joins every cache identity. One PostgreSQL session lock serialises theme changes, and everything a commit depends on is read again under it. `ThemeCheck` runs the site's own validation, plus a template dependency walk that can be layered with a workspace's overrides.

**Tech Stack:** PHP 8.4, Twig 3, PostgreSQL, PHPUnit, Vue 3 + TypeScript (vitest), Playwright (`admin/e2e`).

**Spec:** `docs/internal/superpowers/specs/2026-12-12-theme-upload-design.md` (approved at `4725e7bbc`).

## Global Constraints

- **Order:** Part 1 → Part 2 → Part 3. Each part has its own commits, tests, docs and changelog bullets under `[Unreleased]` (same commit as the change), and ships alone. **Stop and report at each checkpoint.** Cutting a beta, the split, tags, pushes and publishing are the user's.
- **Limits** (`config/render.php`, key `themes`): `max_zip_bytes` 20971520, `max_unpacked_bytes` 52428800, `max_files` 2000. Constants: upload lifetime 3600 s; retired version kept 3600 s; resolver memory in a long-lived process 600 s; lock wait 10 s; nesting limit 128.
- **Names:** `/\A[a-z0-9][a-z0-9_-]*\z/`, never `default`. Reserved-name, folder and record lookups compare lower-cased.
- **Nothing decided under the lock uses a value read before it.** Every operation starts its locked section with `ThemeResolver::forget()` and `clearstatcache(true)`.
- **The lock is outermost:** never acquired inside a transaction (`LogicException`), taken before the palette, region and layout locks.
- **A theme with no record keeps its exact cache keys and asset URLs.**
- **Existing constructor signatures keep working:** about 60 test files build `ThemeLocator`, `TwigFactory`, `RenderThemeValidator`, `ThemeGallery`, `ThemeCloner` and `TemplateCatalog` by hand. New dependencies are trailing optional parameters.
- **Permissions:** `templates.manage` on every route here. With `SystemFlags::enforcementActive()`, changing themes (Upload, Install, Duplicate, Replace, Restore, Delete) also needs `tenancy.access_any`. Download does not. A single site is never asked for `tenancy.access_any`.
- All routes sit inside the existing `whenEnabled('render.db_templates')` group.
- **No preview, no URL, no execution** of anything in `.incoming/`.
- **Copy:** use the spec's wording for the warning ("A theme can run code in your visitors' browsers."), the tick box ("I trust where this theme came from."), "Make it live on: {workspaces}" and "Replace live theme".
- **Tests:** new integration tests go in `tests/Integration/Themes/`, assigned to `INTEGRATION_SHARD_G` in `.github/workflows/ci.yml` (Task 3; the coverage guard fails otherwise). Time shard G after each part and keep it under three minutes.
- **Repo rules:** MAMP PHP first on PATH (`export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH`). Never run gates concurrently; judge by exit code, phpcs included. `composer test:reset-db && composer test:migrate` after DB use. Admin: `pnpm type-check`, `npx oxfmt` on touched files only. `vendor/bin/phpunit tests/Unit/Docs` after doc edits. No repo-file links in CHANGELOG. No commit trailers. Never push.

## Review Focus

Inputs the spec implies that are most likely to bite someone, each pinned by a test in the named task:

1. A zip made by macOS Finder or Windows Explorer: wrapper folder, `__MACOSX`, `.DS_Store`, backslash paths (Task 8).
2. An upload larger than PHP's own limit, which reaches the controller with no file at all: say "too large", not "no file" (Task 12).
3. A theme whose `theme.json` `name` differs from its folder, or is missing a `version`: the download name and card still work (Task 11).
4. Files left by the terminal user that PHP cannot delete: cleanup logs and goes on; the operation still succeeds (Task 9).
5. A theme that only follows the pack's defaults for most templates: the dependency walk must not report what the fallback supplies (Task 2).

## File Structure

All under `packages/thallo-render/src/` unless noted.

| File | Responsibility |
|---|---|
| `Twig/RenderDepthExtension.php`, `Twig/RenderDepthNodeVisitor.php`, `Twig/EnterTemplateNode.php`, `Twig/LeaveTemplateNode.php` | The nesting limit |
| `Themes/ThemeSettingsBlock.php` | The `settings` rules, moved out of `ThemeLocator` |
| `Themes/Check/TemplateLayers.php`, `TemplateDependencies.php`, `TemplateGraph.php` | Which template a name means, what it needs, what is wrong |
| `Themes/Check/ThemeCheck.php`, `ThemeProblem.php`, `ThemeCheckResult.php`, `ThemeScripts.php` | The whole check and its answer |
| `Themes/Store/ThemeRecord.php`, `ThemeRecords.php`, `ThemeResolver.php`, `ResolvedTheme.php`, `ThemeFiles.php` | Records, name → folder, hashing, copying and removing |
| `Themes/Store/ThemeCleanup.php` | Expired uploads, retired and unnamed versions |
| `Themes/ThemeLock.php`, `Themes/ThemeUsage.php`, `Themes/OverrideCheck.php` | The lock, who uses a theme, files against overrides |
| `Themes/Archive/ThemeArchiveRules.php`, `ThemeArchiveReader.php`, `ThemeArchiveWriter.php` | The zip, both directions |
| `Themes/ThemeReview.php`, `ThemeUploads.php`, `ThemeChanges.php` | Staging, the bound confirmation, the operations |
| `Http/Controllers/ThemesAdminController.php`, `Console/Theme*Command.php` | The admin API and the terminal |
| `packages/thallo-contracts/src/Themes/{ThemeChangeLock,ThemeActivationCheck,ThemeChangeAuthority}.php` | What core needs from render, and render from core |
| `core/src/Content/Authorization/WorkspaceThemeAuthority.php` | The permission rule |
| `admin/src/queries/themes.ts`, `admin/src/pages/appearance/components/{ThemeUploadDialog,ThemeCardMenu}.vue` | The admin side |

---

# Part 1 — The check

### Task 1: The nesting limit

**Files:** Create the four `Twig/` files. Modify `TwigFactory.php`. Test: `tests/Unit/Render/RenderDepthTest.php`, `tests/Integration/Render/RenderDepthServedTest.php`.

**Interfaces — Produces:** `RenderDepthExtension::LIMIT = 128`; `__construct(int $limit = self::LIMIT)`; `enter(string $what): void` (throws `Twig\Error\RuntimeError`); `leave(): void`; `depth(): int`.

The visitor follows Twig's own `ProfilerNodeVisitor`: on leaving a `ModuleNode` it puts `EnterTemplateNode` first in `display_start` and `LeaveTemplateNode` last in `display_end`; on a `BlockNode` or `MacroNode` it wraps `body`. Enter compiles to `…->enter('<template>[#name]'); try {` and leave to `} finally { …->leave(); }`, so a throw never leaves the counter high. Both nodes carry `#[YieldReady]`. Put `enter()`'s call before the `try`, so a refused entry is not popped.

**Register it in `TwigFactory` only, as its own extension, never through `RenderContextExtension`:** `TemplateLinter` adds that one to its scratch environment, and its default-deny would refuse the new nodes in every template.

- [ ] **Step 1: Write the failing unit tests** (an `ArrayLoader` with a cache directory and `TwigFactory`'s options)

```php
public function testAFiniteNestedMenuRenders(): void        // 40 levels through `{% for k in i.kids %}{% include 'm.twig' … %}`
{ self::assertSame(40, substr_count($html, 'x')); self::assertSame(0, $depth->depth()); }

#[DataProvider('endless')] // conditional include, two includes per level, self-calling macro, block('b') in b, extends circle
public function testATemplateThatNeverEndsIsStopped(array $templates, string $named): void
{ // RuntimeError; message contains "nests more than 128 deep" and $named; depth() === 0 afterwards; a later render works
}
public function testTheLimitNamesTheTemplatesGoingRound(): void // message ends "_tree.twig > _tree.twig > _tree.twig"
```

- [ ] **Step 2:** Run `vendor/bin/phpunit tests/Unit/Render/RenderDepthTest.php`. Expected: FAIL, class not found.
- [ ] **Step 3:** Implement the four classes and add the extension in `TwigFactory::environment()`.
- [ ] **Step 4:** Write `RenderDepthServedTest`: a fixture theme's `index.twig`, and separately a Theme editor override of it, each hold `{% if true %}{% include 'index.twig' %}{% endif %}`. `GET /` answers 500 with the themed error page, and the logged `error` contains `index.twig > index.twig`.
- [ ] **Step 5:** Run both files, then `tests/Integration/Render`. Expected: PASS, with no golden changed (the guard adds no output).
- [ ] **Step 6: Commit** `feat(render): a template that never ends is stopped, and the log names it`

### Task 2: Template dependencies

**Files:** Create the three `Themes/Check/Template*.php`. Test: `tests/Unit/Render/TemplateGraphTest.php`.

**Interfaces — Produces:**

```php
final class ThemeProblem { public function __construct(
    public readonly string $file, public readonly int $line, public readonly string $message,
    public readonly bool $refuses = true) {} public function toArray(): array; }

/** Overrides (path => source) over the theme, over the packs, over the default: what the site loads. */
final class TemplateLayers {
    /** @param list<string> $contributedDirs @param array<string,string> $overrides */
    public function __construct(?string $themeDir, array $contributedDirs, string $defaultDir, array $overrides = []) {}
    /** @return list<string> */ public function names(): array;
    /** @return array{source:string,layer:'override'|'theme'|'package'|'default'}|null */ public function get(string $name): ?array;
    public function withOverrides(array $overrides): self; }

final class TemplateDependencies {
    public function __construct(RenderContextExtension $extension) {}
    /** @return list<array{kind:'extends'|'include'|'block',target:?string,line:int,optional:bool,conditional:bool}> */
    public function of(string $source, string $name): array; }

final class TemplateGraph {
    public function __construct(TemplateDependencies $dependencies) {}
    /** @return list<ThemeProblem> */ public function problems(TemplateLayers $layers): array; }
```

Rules the code must encode:

- `target` null means not constant. An array target (`include ['a','b']`) is not constant, as the linter already says.
- `optional` is `ignore missing` on the tag, or a constant true `ignore_missing` on the function (named, or fourth positional).
- `conditional` is true inside `if`, `for`, a macro body, a ternary or `and`/`or`/`??`, and always for `block()`, which draws one block and not the template.
- Overrides for `TemplatePolicy::DISK_ONLY_TEMPLATES` are dropped, as the loader drops them, and those two templates are never walked.
- A non-constant or missing target is a problem in the `theme` and `override` layers. In `package` and `default` a non-constant target is skipped; a missing one is still a problem, because a theme file may have caused it.
- A circle made only of `extends` and unconditional includes refuses. A circle with a conditional step is a notice (`refuses: false`): "draws itself again; the renderer stops it at 128 levels".
- Each circle is reported once, at its alphabetically first template.

- [ ] **Step 1: Write the failing tests**, one per rule, with real temporary folders:

```php
testAMissingIncludeNamesFileAndLine(); testAMissingParentIsAProblem(); testAMissingBlockTemplateIsAProblem();
testAVariableBlockTemplateInAThemeIsAProblem(); testIgnoreMissingIsOptionalAsATagAndAsAFunction();
testATemplateTheDefaultSuppliesIsNotMissing(); testATemplateAPackSuppliesIsNotMissing();
testAnExtendsCircleThroughAPackTemplateRefuses(); testAnUnconditionalSelfIncludeRefuses();
testAConditionalSelfIncludeIsANotice(); testAnOverrideThatNeedsARemovedPartialNamesTheOverride();
testTheShippedDefaultThemeHasNoProblems(); // with every pack's real template folder contributed
```

- [ ] **Step 2:** Run them. Expected: FAIL, class not found.
- [ ] **Step 3:** Implement. Parse as `TemplateLinter::parse()` does (scratch environment plus the extension); an unparsable source lists nothing, since the linter reports it.
- [ ] **Step 4:** Run them. Expected: PASS.
- [ ] **Step 5: Commit** `feat(render): know which templates a theme needs, through the site's own fallback`

### Task 3: ThemeCheck, the stricter validator and `render:theme:check`

**Files:** Create `Themes/ThemeSettingsBlock.php`, `Themes/Check/{ThemeCheck,ThemeCheckResult,ThemeScripts}.php`, `Console/ThemeCheckCommand.php`. Modify `ThemeLocator.php`, `RenderThemeValidator.php`, `RenderServiceProvider.php`, `.github/workflows/ci.yml`. Docs: `docs/guides/13-make-a-theme.md`, `docs/reference/01-cli.md`, `CHANGELOG.md`. Test: `tests/Integration/Themes/{ThemeCheckTest,ThemeCheckCommandTest,StricterThemeValidatorTest}.php`.

**Interfaces**

- Consumes: Task 2; `TemplateLinter::lint()`; `ThemeVocabulary::fromThemeJson()`; `ThemeStylesheetArtifact::build()`; `StyleCompiler::compile()`.
- Produces:

```php
ThemeSettingsBlock::validate(mixed $raw, string $themeName): array            // same messages as today, throws ThemeConfigError
final class ThemeCheckResult { /** @var list<ThemeProblem> */ public readonly array $problems;
    /** @var list<ThemeProblem> */ public readonly array $notices;
    /** @var list<array{file:string,line:int,what:string}> */ public readonly array $scripts;
    /** @var list<string> */ public readonly array $diskOnly;
    /** @var array{templates:int,stylesheets:int,fonts:int} */ public readonly array $counts;
    public function passes(): bool; public function toArray(): array; }
final class ThemeCheck { public function check(string $dir): ThemeCheckResult;
    /** @return list<string> the first two steps only: what makes a theme unloadable */ public function loadErrors(string $dir): array; }
```

- `loadErrors()` is what `RenderThemeValidator` calls, through a trailing optional `?CacheStore`. Its key is `theme:loads:` plus a hash of the folder and the modification time and size of `theme.json` and every listed stylesheet. With no cache it runs each time.
- `ThemeScripts` lists `.js`/`.mjs` assets, `<script` other than one whose `src` is `runtime_script()`, `on*=` attributes and `javascript:` in templates, and SVGs holding `<script` or `on*=`.

- [ ] **Step 1: Write the failing tests**

```php
// ThemeCheckTest
testTheShippedDefaultThemePasses();              // passes(), diskOnly = the two paths, counts.templates > 80
testAnUnknownSettingIsAProblemInThemeJson(); testImportantOnAManagedPropertyNamesStylesheetAndLine();
testALinterViolationNamesTemplateAndLine(); testAMissingPartialIsReported(); testEveryProblemIsListedNotOnlyTheFirst();
testScriptsAreListed(); testTheRuntimeScriptIsNotListed(); testAnSvgWithAScriptIsListed();
// StricterThemeValidatorTest
testABadSettingsKeyLosesTheCard(); testABadStylesheetRuleLosesTheCard(); testFixingTheFileRestoresIt(); // same request cache, new mtime
testAChosenThemeThatNowFailsFallsBackToRenderTheme(); testABrokenRenderThemeStillThrows();
testABadTemplateDoesNotLoseTheCard();            // steps 3 and 4 never apply to hand-copied themes
// ThemeCheckCommandTest: exit 0 and "passes"; exit 1 with "templates/index.twig:3"; unknown name exits 1
```

- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement. `ThemeLocator` calls `ThemeSettingsBlock`; its messages stay byte-identical (`ThemeLadderTest` pins them).
- [ ] **Step 4:** Add `tests/Integration/Themes` to `INTEGRATION_SHARD_G`.
- [ ] **Step 5:** Document the command and the nesting limit; add two changelog bullets (a theme that would break the site is no longer offered; a template that never ends is stopped).
- [ ] **Step 6:** Run the new tests, `tests/Unit/Render`, `tests/Integration/Render`, `tests/Integration/Templates`, `tests/Unit/Docs`. Expected: PASS.
- [ ] **Step 7: Commit** `feat(themes): check a theme the way the site loads it`

**Checkpoint 1.** Full gates (phpcs, Unit, shards A–I in sequence). Stop and report.

---

# Part 2 — Upload, install and download

### Task 4: Records and the resolver

**Files:** Create `Themes/Store/{ThemeRecord,ThemeRecords,ThemeResolver,ResolvedTheme,ThemeFiles}.php`. Test: `tests/Unit/Render/{ThemeRecordsTest,ThemeResolverTest,ThemeFilesTest}.php`.

**Interfaces — Produces:**

```php
final class ResolvedTheme { public readonly string $name, $dir; public readonly ?string $revision, $version;
    /** @var 'pack'|'folder'|'installed' */ public readonly string $source; }
final class ThemeRecord { // immutable; with…() return copies
    public const FOLDER = 'folder';                 // in place of a version id: the hand-copied themes/{name}/
    public readonly string $name; public readonly ?string $current, $previous; public readonly string $revision;
    /** @var array<string,string> version id|'folder' => the last revision it served under */ public readonly array $revisions;
    /** @var array<string,int> version id => when it was retired */ public readonly array $retired;
    public readonly bool $deleted;
    public static function installed(string $name, string $version): self;
    public function replacedBy(string $version): self;  // current→previous, previous→retired unless it is FOLDER
    public function restored(): self;                   // swaps, new revision, both off the retired list
    public function markDeleted(): self; }
final class ThemeRecords { public function __construct(string $themesDir) {}
    public function read(string $name): ?ThemeRecord; public function write(ThemeRecord $r): void; // temp, flush, fsync, rename, 0644
    public function remove(string $name): void; /** @return list<string> */ public function names(): array; }
final class ThemeResolver { public function __construct(string $themesDir, string $packThemesDir, ?int $memorySeconds = null) {}
    public function resolve(string $name): ?ResolvedTheme;            // null: no such theme, or deleted
    public function resolveRevision(string $name, string $revision): ?ResolvedTheme; // previous and kept retired versions too
    /** @return list<string> */ public function names(): array; public function forget(): void;
    public function versionDir(string $name, string $version): string; }
final class ThemeFiles { public static function fingerprint(string $dir): string; // sha256 over sorted path, size, sha256; links refused
    public static function copy(string $from, string $to): void; public static function remove(string $dir): void; } // remove never follows a link
```

- Revisions and version ids are 16 hex characters from `random_bytes(8)`. Every `with` that changes what is served draws a new revision.
- An unreadable record throws `ThemeConfigError` naming the file. It is never treated as absent: that would silently serve an old folder.
- `$memorySeconds` null means for the life of the object (a web request). The provider passes 600 when `PHP_SAPI === 'cli'`.
- `names()` skips names that start with a dot.
- The render pack cannot use core's `Updater\AtomicFile`; `ThemeRecords` does the same steps itself.

- [ ] **Step 1: Write the failing tests**

```php
testAFolderWithNoRecordHasNoRevision(); testARecordWinsOverAFolderOfTheSameName(); testADeletedRecordHidesTheFolder();
testRestoreSwapsAndDrawsANewRevision(); testRestoringTwiceNeverReusesARevision();
testRepeatedRestoresNeverPutCurrentOrPreviousOnTheRetiredList(); testTheFolderIsNeverRetired();
testAWriteThatFailsLeavesTheOldRecord();          // an unwritable .installed
testABrokenRecordIsLoud(); testNamesAreMatchedWithoutRegardToCase();
testTheResolverRemembersUntilForgotten(); testInALongProcessItRemembersForTenMinutes(); // injected clock
testAFingerprintChangesWithAByteAPathOrAMissingFile(); testRemoveDoesNotFollowALink();
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): version folders, and one record that names the current one`

### Task 5: Everything reads through the resolver, with the revision

**Files:** Modify `ThemeLocator`, `RenderThemeValidator`, `TwigFactory`, `RenderContextExtension` (`asset()`), `ThemeAppearanceSource`, `Style/{ThemeStylesheetArtifacts,CompiledStyleArtifacts,ThemeStyleArtifactCompiler}`, `Http/Controllers/{RenderController,ThemeScreenshotController}`, `Templates/{TemplateCatalog,ThemeCloner,BlockTemplateTargetChecker}`, `Themes/{ThemeGallery,ThemeCard}`, `RenderServiceProvider`, `core/src/Setup/Doctor/Doctor.php`. Test: `tests/Integration/Themes/{ResolverAdoptionTest,ThemeRevisionTest}.php`.

**Interfaces**

- Consumes: Task 4.
- Produces: `ThemeLocator::__construct(…, ?ThemeResolver $resolver = null)` and `ThemeLocator::revision(): ?string`; every other reader takes the same trailing parameter. The container shares one `ThemeResolver`.

Where the revision goes, only when there is one:

| Place | Form |
|---|---|
| Twig cache folder | `{name}@{revision}` (today `{name}`) |
| The two stylesheet memos | key `{name}@{revision}` |
| `ThemeAppearanceSource::segments()` | a last segment, `v` plus the revision's first 12 characters |
| `asset()` | `&r={revision}` after `&v=` |
| Screenshot URL | `&r={revision}` |

`themeAsset` reads `r`: when it names the previous or a kept retired version of the active theme, the file comes from that version; unknown or absent, from the current one. The preview asset route does the same.

- [ ] **Step 1: Write the failing tests**

```php
// ResolverAdoptionTest: an installed theme (record written by the test) …
testItHasACardAScreenshotAndAPreview(); testItRendersItsOwnTemplatesAndAssets(); testTheEditorListsItsFiles();
testDuplicateCanCopyIt(); testTheDoctorFindsIt(); testNoSourceFileBuildsAThemesPathItself(); // greps packages/*/src and core/src
// ThemeRevisionTest
testAHandCopiedThemesCacheKeyAndAssetUrlsAreUnchanged();   // literal expected strings captured before this task
testANewRevisionChangesThePageErrorAndShopKeys(); testANewRevisionServesTemplatesOlderThanTheCompiledOnes();
testAnAssetAskedForByThePreviousRevisionComesFromIt(); testOneRequestUsesOneRevisionThroughout(); // the record changes mid-render
```

- [ ] **Step 2:** Capture the literal keys and URLs on the current code and put them in the test. Run. Expected: the rest FAIL.
- [ ] **Step 3:** Implement. **Step 4:** Run these, `tests/Unit/Render`, shard A, `tests/Integration/Shop` and `tests/Unit/Setup/DoctorTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): one place decides which folder a theme is, and caches know its revision`

### Task 6: The lock, who uses a theme, and the permission

**Files:** Create the three contracts, `Themes/{ThemeLock,ThemeUsage}.php`, `core/src/Content/Authorization/WorkspaceThemeAuthority.php`, `tests/fixtures/theme_lock_child.php`. Modify both providers, `docs/internal/palette-lock-order.md`. Test: `tests/Integration/Themes/{ThemeLockTest,ThemeUsageTest}.php`, `tests/Integration/Tenancy/ThemeUsageTenancyTest.php`.

**Interfaces — Produces:**

```php
interface ThemeChangeLock { /** @template T @param callable():T $work @return T @throws ThemeChangeBusy */
    public function exclusive(callable $work): mixed; public function shared(callable $work): mixed; }
interface ThemeChangeAuthority { public function allows(Request $request): bool; }
interface ThemeActivationCheck { /** @return list<string> why this workspace cannot serve it; '' = RENDER_THEME */
    public function problems(string $theme): array; }
final class WorkspaceUse { public readonly ?string $uuid, $name; public readonly bool $active, $chose, $live; }
final class ThemeUsage { /** @return list<WorkspaceUse> chose it or live on it, inactive included */ public function of(string $name): array;
    public function isRenderTheme(string $name): bool;
    /** @return array<string,array<string,string>> workspace uuid ('' on a single site) => path => version uuid */
    public function overrides(string $name): array; /** @return array<string,string> path => source */ public function overrideSources(string $name, string $workspace): array; }
```

- The lock polls `pg_try_advisory_lock` / `_shared` on key `crc32('thallo:themes') & 0x7FFFFFFF` every 100 ms for 10 s, then throws `ThemeChangeBusy`; it unlocks in `finally`. Inside a transaction it throws `LogicException`. `exclusive()` calls `ThemeResolver::forget()` and `clearstatcache(true)` after acquiring, and `forget()` again on the way out.
- `ThemeUsage` reads `settings`, `render_templates` and `tenants` directly with SQL under `TenantContextRunner::runAsSystem()`, never through `SettingsStore` (it memoises) nor `forEachTenant()` (it skips inactive workspaces). A choice is valid by `ThemeCheck::loadErrors()`; an invalid or absent one is live on `RENDER_THEME`.
- The authority: `!enforcementActive()` → true; otherwise `PermissionManager::can($uuid, 'tenancy.access_any', 'thallo', $context)`, as `TenancyAccessController` asks it.

- [ ] **Step 1: Write the failing tests**

```php
testTwoProcessesNeverHoldItTogether(); testSharedHoldersCoexistAndBlockExclusive(); testItGivesUpAfterTheWait(); // 1 s in the test
testAKilledHolderReleasesIt(); testItRefusesInsideATransaction(); testThePaletteFenceRunsInsideIt();
testAStoredChoiceWithNoFolderStillCounts(); testAWorkspaceWithNoChoiceIsLiveOnRenderTheme(); testAnotherCaseOfTheNameCounts();
// tenancy: testASuspendedWorkspaceCounts(); testOverridesAreListedPerWorkspace(); testAccessAnyDecidesWithWorkspacesOn();
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement and add the lock as item 0 of the lock order. **Step 4:** Run. Expected: PASS (tenancy suites with `THALLO_TENANCY_DEV_LINK=1`, as the existing ones).
- [ ] **Step 5: Commit** `feat(themes): one lock for theme changes, and who uses a theme`

### Task 7: The override check, and activation

**Files:** Create `Themes/OverrideCheck.php`. Modify `core/src/Http/Controllers/GeneralSettingsController.php`, `Http/Controllers/TemplatesAdminController.php` (save and restore run inside `shared()`), `RenderServiceProvider.php`, `CHANGELOG.md`. Test: `tests/Integration/Themes/{OverrideCheckTest,ThemeActivationTest}.php`, `tests/Integration/Tenancy/ThemeActivationTenancyTest.php`.

**Interfaces**

- Consumes: Tasks 2, 6.
- Produces: `OverrideCheck implements ThemeActivationCheck`, with `against(string $dir, string $name, list<string> $goingLive = []): list<OverrideConflict>`. `OverrideConflict` carries `workspace: WorkspaceUse`, `problem: ThemeProblem` and `refuses` (live there, or its uuid is in `$goingLive`). Only problems the overrides **add** are reported: compute the graph with and without them and subtract.

`update()` when `$input->theme !== null`:

1. Wrap everything from validation to the last save in `ThemeChangeLock::exclusive()`.
2. Inside, work out the theme in effect before and after ('' → `RENDER_THEME`). If it changes, validate, compile, then ask `problems()`. Any answer is a 422 `{theme: "…"}` naming the files, **before the palette transaction**, so nothing is stored.
3. `ThemeChangeBusy` is a 409: "Another theme change is running. Try again in a moment."

With the contracts unbound (no render pack) it behaves as today.

- [ ] **Step 1: Write the failing tests**

```php
testAnOverrideThatNeedsAMissingPartialConflicts(); testAProblemTheThemeHasAnywayIsNotTheOverrides();
testItWarnsWhereTheThemeIsNotLiveAndRefusesWhereItIs();
testChoosingAThemeWithAConflictIsRefusedAndSavesNothingElse();  // site_name in the same PUT stays
testClearingTheChoiceChecksRenderTheme(); testSavingWithTheThemeUnchangedIgnoresAnOldConflict();
testFixingTheOverrideLetsItThrough(); testADeactivatedOverrideDoesNotCount();
testABusyLockIsA409(); testAnOverrideSaveWaitsForAThemeChange();
// tenancy: testOnlyThisWorkspacesOverridesDecideItsActivation();
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run these, `tests/Integration/Settings`, `tests/Integration/Templates`. Expected: PASS.
- [ ] **Step 5: Commit** `fix(themes): choosing a theme checks the Theme editor changes it would run with`

### Task 8: Archive rules and the reader

**Files:** Create `Themes/Archive/{ThemeArchiveRules,ThemeArchiveReader,ThemeArchiveRefused}.php`. Modify `config/render.php`. Test: `tests/Unit/Render/ThemeArchiveReaderTest.php`.

**Interfaces — Produces:** `ThemeArchiveRules::{refusal(string $path): ?string, passedOver(string $path): bool}`, `ThemeArchiveReader::extract(string $zip, string $into): list<string>` (throws `ThemeArchiveRefused`, leaving `$into` empty). Limits come through the constructor.

Links are entries whose external attributes carry Unix mode `0120000`. Bytes are counted as read, as `MarkdownZip` does. Every name is checked before anything is written. The wrapper is one shared top folder holding `theme.json`; with no `theme.json` at the root or in it, refuse with "This is not a Thallo theme: it has no theme.json."

- [ ] **Step 1: Write the failing tests:** `#[DataProvider('hostile')]` climbing, absolute, drive-letter, backslash-climbing, symlink, encrypted, case twins, bad characters, `.php`, `templates/x.php`, a lying size, too many files. Each asserts the message names the entry and that nothing exists outside `$into` nor inside it. Then `testAFinderZipWorks()`, `testAnExplorerZipWithBackslashesWorks()`, `testDocumentationAndLicencesAreAllowedUnderAssets()`, `testMarkdownUnderTemplatesIsRefused()`, `testTheDiskOnlyTemplatesAreLeftOut()`.
- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): read a theme zip, and refuse what does not belong in one`

### Task 9: Uploads and the bound review

**Files:** Create `Themes/{ThemeUploads,ThemeReview}.php`, `Themes/Store/ThemeCleanup.php`. Test: `tests/Integration/Themes/{ThemeUploadsTest,ThemeReviewTest}.php`.

**Interfaces**

- Consumes: Tasks 3–8.
- Produces:

```php
final class ThemeUploads { /** @return string upload id (32 hex) */ public function stage(string $zip, string $userUuid): string;
    public function review(string $id, string $userUuid, string $action, string $destination): ThemeReview; // writes the binding beside the upload
    /** Under the lock only. Null: still as reviewed. Otherwise why not. */
    public function changedSince(string $id, string $userUuid, string $action, string $destination): ?string;
    public function dir(string $id): string; public function discard(string $id): void; }
final class ThemeReview { public function toArray(): array; // card, check, conflicts, overridden (by workspace), uses, reserved, goesLiveOn,
    // screenshot as a data: URI, destination, action, installable
    /** @return array what the confirmation is tied to */ public function binding(): array; }
final class ThemeCleanup { public function run(?int $now = null): void; }
```

- The binding: user, created-at, the staged folder's `ThemeFiles::fingerprint()`, action, destination, the destination's revision or `absent`, its folder's fingerprint when it has one, and the sorted workspaces using it with each one's override version ids. `changedSince()` rebuilds it from disk and database and compares.
- The screenshot is re-checked with `getimagesize()` and sent only as PNG, JPEG or WebP. No field holds a path or URL.
- Cleanup re-reads each record and removes only: uploads older than an hour, retired versions older than an hour that are neither current nor previous, version folders no record names, and unfinished deletes. With a version go the Twig cache folders of the revisions it served under. A failure to remove is logged and skipped.

- [ ] **Step 1: Write the failing tests**

```php
testAReviewNamesProblemsConflictsAndScripts(); testItHoldsNoUrlIntoTheUpload(); testAFakePngIsNotShown();
testAnotherUserAnExpiredAndAnAlteredUploadAreRefused(); testAnotherDestinationNeedsItsOwnReview();
testATakenNameANewRevisionAnEditedFolderANewUserAndANewOverrideEachChangeTheBinding();
testCleanupKeepsCurrentAndPreviousWhateverTheRetiredListSays(); testCleanupRemovesAVersionNoRecordNames();
testCleanupGoesOnPastAFileItCannotRemove();
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): hold an upload, review it, and tie the confirmation to what was reviewed`

### Task 10: Install, and Duplicate under the same rules

**Files:** Create `Themes/{ThemeChanges,ThemeChangeRefused}.php`, `tests/fixtures/theme_change_child.php`. Modify `Templates/ThemeCloner.php`, `Console/ThemeCloneCommand.php`, `RenderServiceProvider.php`. Test: `tests/Integration/Themes/{ThemeInstallTest,ThemeDuplicateTest,ThemeChangeRaceTest}.php`, `tests/Integration/Tenancy/ThemeInstallTenancyTest.php`.

**Interfaces**

- Consumes: Task 9.
- Produces: `ThemeChanges::install(string $uploadId, string $userUuid, string $name, bool $goLive): ResolvedTheme` and `duplicate(string $name, string $from, bool $goLive, ?string $userUuid): ResolvedTheme`. Both throw `ThemeChangeRefused` (`reason`: `changed`, `taken`, `reserved`, `problems`, `conflict`, `unwritable`; plus the list to show). `?callable $step` on the constructor is called with each step's name, for the crash tests.

The locked part of Install, in order: cleanup → `changedSince()` → name free → reserved names need `$goLive` → write the name into the staged `theme.json` → `ThemeCheck` → `OverrideCheck` (`$goingLive` = the workspaces that chose it) → rename to the version folder → write the record → `ThemeChanged` → audit (`theme.installed`). Duplicate copies into `.incoming/` before the lock, and its commit is the rename to `themes/{name}/`. It keeps the two disk-only templates.

- [ ] **Step 1: Write the failing tests**

```php
testAnInstalledThemeHasACardAndIsNotLive(); testTheRewrittenManifestIsWhatWasChecked();
testANameAWorkspaceChoseIsRefusedAndPagesDoNotChange(); testARenderThemeNameIsRefused(); testGoLiveMakesItLiveAndSaysWhere();
testOldOverridesOnAFreeNameAreListedAndChecked(); testGoingLiveOverAConflictIsRefused();
testDuplicateFollowsTheSameRules(); testADuplicateKilledWhileCopyingLeavesNoFolderAndNoCard();
// ThemeChangeRaceTest, real processes: the child resolves the name, pauses before the lock; the parent installs that name; the child
// answers "changed" and the parent's theme is untouched
testAConfirmationPausedBeforeTheLockAsksForAFreshReview(); testChoosingAThemeAndInstallingItsNameDoNotCross();
// tenancy: testASuspendedWorkspacesChoiceReservesTheName();
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run these and `ThemeClonerTest`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): install an uploaded theme, and never make one live by accident`

### Task 11: Download

**Files:** Create `Themes/Archive/ThemeArchiveWriter.php`. Test: `tests/Integration/Themes/{ThemeDownloadTest,DefaultThemeRoundTripTest}.php`.

**Interfaces — Produces:** `ThemeArchiveWriter::write(ResolvedTheme $theme, array $overrides, string $to): array{leftOut: list<string>, problems: list<ThemeProblem>}`; `fileName(ResolvedTheme $theme): string` (`{name}-{version}.zip`, `{name}.zip` with no version, unsafe characters dropped). It applies `ThemeArchiveRules` to every path, uses `lstat`, and never follows a link to a file or a folder.

- [ ] **Step 1: Write the failing tests**

```php
testOverridesAreWrittenOverTheFiles(); testWithoutThemTheFilesAreAsOnDisk(); testCustomCssIsLeftOut();
testAThemeNamedOtherwiseOrWithNoVersionStillGetsAFileName();
testALinkedFileAndALinkedFolderAreLeftOutAndListed(); testAFileAnUploadWouldRefuseIsLeftOutAndListed();
// DefaultThemeRoundTripTest: the shipped default theme, PROVENANCE.md and OFL.txt included, with an override of entry.twig →
// write → stage → review → install as "copy" → choose → the home page, an entry page and a 404 equal the originals once asset
// URLs, hashes and the theme name are normalised; both documents are in the installed folder
testTheShippedDefaultThemeSurvivesTheRoundTrip();
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): download a theme, with the Theme editor's changes in it`

### Task 12: The admin API and the terminal

**Files:** Create `Http/Controllers/ThemesAdminController.php`, `Console/{ThemeInstallCommand,ThemeReviewPrinter}.php`. Modify `routes/admin-routes.php`, `TemplatesAdminController.php` (`themes()` and `createTheme()` only), `ThemeCheckCommand.php` (accept a `.zip`), the OpenAPI document (array cache, then splice only the changed operations). Test: `tests/Integration/Themes/{ThemesApiTest,ThemeCommandsTest}.php`, `tests/Integration/Tenancy/ThemesApiTenancyTest.php`.

**Interfaces — Produces** (prefix `/v1/admin/render`):

| Route | Body | Answer |
|---|---|---|
| `POST /themes/uploads` | multipart `file` | 201 `{upload, review}` (action `install`, the manifest's name as destination) |
| `POST /themes/uploads/{id}/review` | `{action, name}` | 200 `{review}` |
| `POST /themes/uploads/{id}/install` | `{name, trust, go_live}` | 200 `{theme, themes}`; 409 `{reason, message, review}` when changed; 422 otherwise |
| `DELETE /themes/uploads/{id}` | | 200 |
| `GET /themes/{name}/download?overrides=1` | | the zip |
| `GET /themes/{name}/download/check?overrides=1` | | 200 `{left_out, problems}` |

- `trust` must be `true` or 422. `GET /themes` gains `manage: {allowed, writable, reason, max_bytes, command}` and, per card, `source`, `revision`, `has_previous`, `hidden_folder`.
- `POST /themes` (Duplicate) takes `go_live` and answers the reserved-name refusal as `{reason: 'reserved', workspaces}`.
- With no `file` and a `Content-Length` over `post_max_size` or `upload_max_filesize`, answer "too large" with the real limit.
- `render:theme:install <zip> [--name=] [--live] [--yes]` prints the review, warning first, and asks. Not interactive without `--yes`: exit 1, nothing changed.

- [ ] **Step 1: Write the failing tests:** the happy path; each refusal's status and shape; without `templates.manage` 403; `trust` absent; a stale confirmation answers 409 with a new review; `RENDER_DB_TEMPLATES=false` gives 404; an upload over PHP's limit; unwritable `themes/`. Tenancy: `templates.manage` alone is 403 for upload, install and Duplicate, and 200 for download; a single-site administrator may Duplicate and upload. Commands: install, taken name, reserved without and with `--live`, no `--yes`.
- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run, plus the route-coverage and OpenAPI tests. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): upload, review, install and download over the API and the terminal`

### Task 13: The Appearance page

**Files:** Create `admin/src/queries/themes.ts`, `components/{ThemeUploadDialog,ThemeCardMenu,ThemeReviewPanel}.vue`. Modify `components/ThemeGallery.vue`, `pages/appearance/index.vue`, `pages/templates/index.vue` (Duplicate's reserved-name step). Test: `admin/src/__tests__/{theme-upload,theme-gallery,appearancePage,templatesPage}.spec.ts`, `admin/e2e/tests/theme-upload.spec.ts`.

- The menu is not inside the radio button, nor a child of the `radiogroup` that `onKeydown` walks by index. Move each card and its menu into a wrapper, and find the next radio with `querySelectorAll('[role=radio]')`.
- The panel renders every string from the theme as text, never `v-html`.
- A 409 replaces the review and shows its message; the tick box is cleared.

- [ ] **Step 1: Write the failing vitest specs:** Upload disabled with its reason; problems hide Install; Install needs the tick; changing the name re-reviews before Install enables; a reserved name shows "Make it live on: Shop"; a 409 shows the fresh review and clears the tick; arrow keys still move between cards with menus present; a title holding `<img onerror>` shows as text; Download offers the overrides choice and lists what is left out.
- [ ] **Step 2:** Run `pnpm vitest run` on them. Expected: FAIL. **Step 3:** Implement.
- [ ] **Step 4:** Run vitest, `pnpm type-check`, `npx oxfmt` on touched files, then rebuild the e2e fixtures and run the e2e spec (upload the default theme's download, install, choose, save, open the site).
- [ ] **Step 5: Commit** `feat(admin): upload and download themes on the Appearance page`

### Task 14: Part 2's docs

**Files:** `docs/guides/{01-appearance,13-make-a-theme}.md`, `docs/concepts/{04-themes,08-workspaces}.md`, `docs/operations/{04-backups,06-security}.md`, `docs/reference/{01-cli,02-configuration,06-permissions}.md`, `CHANGELOG.md`.

- [ ] **Step 1:** Write them: uploading and what the check refuses; packaging a theme; the trust warning in plain words; the workspace rule, and that Duplicate now needs it too; the limits from the spec (one server, mirrored deploys, backups); the new settings and command.
- [ ] **Step 2:** Run `vendor/bin/phpunit tests/Unit/Docs`. Expected: PASS.
- [ ] **Step 3: Commit** `docs(themes): uploading, installing and downloading a theme`

**Checkpoint 2.** Full gates, admin gates, admin e2e, shard G timed. Stop and report.

---

# Part 3 — Replace, restore and delete

### Task 15: Replace and Restore

**Files:** Modify `Themes/{ThemeChanges,ThemeUploads}.php`, `Themes/Store/ThemeCleanup.php`. Test: `tests/Integration/Themes/{ThemeReplaceTest,ThemeFreshnessTest,ThemeCrashTest}.php`.

**Interfaces — Produces:**

```php
ThemeChanges::replace(string $uploadId, string $userUuid, string $name, bool $live): ResolvedTheme;
ThemeChanges::reviewRestore(string $name, string $userUuid): ThemeReview;       // its binding is returned as an opaque token
ThemeChanges::restore(string $name, string $userUuid, string $token, bool $live): ResolvedTheme;
```

- `$live` must be true when the theme is live anywhere, else refused with reason `live` and the workspaces.
- Replace: the locked order of Install, with `replacedBy()`. For a hand-copied theme the record starts with `previous: 'folder'`.
- Restore checks the previous version and its override conflicts before the one record write. Bindings for Restore and Delete are stored like uploads, under `.incoming/{id}.json`.
- The record write is the last thing that can fail. Events, audit and cleanup come after it, and their failure is logged, not thrown.

- [ ] **Step 1: Write the failing tests**

```php
// ThemeReplaceTest
testReplaceKeepsThePreviousAndRetiresTheOneBefore(); testRestoreSwapsAndCanBeUndone();
testAHandCopiedFolderIsHiddenAndComesBackEditable(); testTwoReplacementsAndAnHourLeaveTheFolderOnDisk();
testRepeatedRestoresThenCleanupLeaveBothVersions(); testOverridesSurviveBoth();
testDroppingAPartialALiveOverrideNeedsIsRefusedAndNamed(); testElsewhereItWarnsAndReplaces();
testALiveThemeNeedsToBeConfirmedAsLive(); testDefaultCannotBeReplaced();
testASecondAdminsReplacementAsksTheFirstForAFreshReview();      // sequential, and a child paused before the lock
// ThemeFreshnessTest, each for Replace and for Restore
testIdenticalCssStillShowsTheNewTemplates(); testTemplatesOlderThanTheOldOnesAreUsed();
testAChangedScriptGetsANewUrl(); testARenderThatStartedBeforeIsNeverServedAfter(); // store under the old key, then GET
// ThemeCrashTest: theme_change_child.php is SIGKILLed at each named step of Replace and Restore; a write failure is injected at each
testKilledAtEachStepLeavesOneCompleteThemeAndARestorablePrevious(); testAWriteFailureAtEachStepDoesToo();
testTheNextOperationCleansUp(); testRequestsDuringRepeatedReplacementsSeeOneVersionEach(); // page marker, partial marker and script agree
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run. Expected: PASS, three runs in a row for the race and crash files.
- [ ] **Step 5: Commit** `feat(themes): replace a theme with a newer version, and put the old one back`

### Task 16: Delete

**Files:** Modify `Themes/ThemeChanges.php`, `Themes/Store/ThemeCleanup.php`. Test: `tests/Integration/Themes/ThemeDeleteTest.php`, `tests/Integration/Tenancy/ThemeDeleteTenancyTest.php`.

**Interfaces — Produces:** `reviewDelete(string $name, string $userUuid): ThemeReview` and `delete(string $name, string $userUuid, string $token): void`.

Order under the lock: binding → refused while an active workspace chose it or `RENDER_THEME` names it → write the record marked deleted → deactivate its overrides in every workspace (SQL under `runAsSystem`, versions kept) → remove the version folders and the hand-copied folder → remove the record. Cleanup finishes any record still marked deleted, from the deactivation on; each step can be repeated.

- [ ] **Step 1: Write the failing tests**

```php
testAnUnusedThemeIsGoneWithItsCardAndFolder(); testAThemeInUseIsRefusedAndNamesTheWorkspace(); testRenderThemesThemeIsRefused();
testDefaultCannotBeDeleted(); testItsOverridesAreSwitchedOffAndKeepTheirHistory();
testKilledBeforeTheMarkLeavesItIntact(); testKilledAfterTheMarkItIsGoneAndTheNextOperationFinishes();
testAFolderThatComesBackIsAnOrdinaryTheme(); testChoosingItWhileItIsDeletedEndsWithOneRefused(); // both orders, real processes
// tenancy: testASuspendedWorkspaceIsWarnedAboutNotRefused(); testEveryWorkspacesOverridesAreSwitchedOff();
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): delete a theme nobody uses`

### Task 17: API, terminal, admin and docs for Part 3

**Files:** Modify the Task 12 and Task 13 files and the Task 14 docs. Create `Console/{ThemeReplaceCommand,ThemeRestoreCommand,ThemeDeleteCommand}.php`, `admin/src/pages/appearance/components/ThemeActionDialog.vue`. Test: extend the Task 12 and 13 test files.

| Route | Body |
|---|---|
| `POST /themes/{name}/replace` | `{upload, trust, live}` |
| `POST /themes/{name}/restore/review`, `POST /themes/{name}/restore` | — / `{token, live}` |
| `POST /themes/{name}/delete/review`, `DELETE /themes/{name}` | — / `{token}` |

- Every mutation answers a stale confirmation with the Task 12 409 shape. All five need the theme-change permission.
- Commands: `render:theme:replace <name> <zip>`, `render:theme:restore <name>`, `render:theme:delete <name>`, each with `--yes`, and `--live` where the live site changes.
- Card menu: Replace… (opens the file picker for that card; the review's title is "Replace Aurora"), Restore previous (only with `has_previous`), Delete… (with Download first). A card with `hidden_folder` says: "Your own copy in themes/aurora/ is kept, but not used."

- [ ] **Step 1: Write the failing tests:** each route's success, refusals and permission; commands with and without `--live`; vitest for the three dialogs, the "Replace live theme" button and its workspace list, and the overridden files by workspace; e2e: replace the live theme, see the change, restore it.
- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run all of Task 12's and 13's checks and the docs tests. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): replace, restore and delete from the admin and the terminal`

**Checkpoint 3.** Full gates, admin gates, e2e, shard G timed, then one whole-change review by a fresh reviewer, given the spec, this plan and Review Focus. Stop and report.
