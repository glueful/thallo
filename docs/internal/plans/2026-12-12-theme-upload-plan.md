# Theme Upload and Download Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task-by-task (chosen 2026-12-12), with an independent whole-part review at each checkpoint. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An owner checks a theme (Part 1), installs one from a zip and downloads one (Part 2), and replaces, restores and deletes one (Part 3), without the live site ever serving half a theme.

**Architecture:** Uploaded themes live in immutable version folders under `themes/.installed/{name}/{version}/`. One JSON record per theme names the current and previous version, and an atomic rename of that record is the commit. One resolver turns a name into a folder and a revision; the revision joins every cache identity. One PostgreSQL advisory lock, on a connection of its own, serialises theme changes, and everything a commit depends on is read again under it. `ThemeCheck` runs the site's own validation, plus a template dependency walk that can be layered with a workspace's overrides.

**Tech Stack:** PHP 8.4, Twig 3, PostgreSQL, PHPUnit, Vue 3 + TypeScript (vitest), Playwright (`admin/e2e`).

**Spec:** `docs/internal/superpowers/specs/2026-12-12-theme-upload-design.md` (approved; third review's corrections folded in).

## Global Constraints

- **Order:** Part 1 → Part 2 → Part 3. Each part has its own commits, tests, docs and changelog bullets under `[Unreleased]` (same commit as the change), and ships alone. **One beta, after Part 3** (owner's decision, 2026-12-12): checkpoints 1 and 2 run their gates and review, report, and go on; stop at checkpoint 3. Cutting a beta, the split, tags, pushes and publishing are the user's.
- **Limits** (`config/render.php`, key `themes`): `max_zip_bytes` 20971520, `max_unpacked_bytes` 52428800, `max_files` 2000. Constants: upload lifetime 3600 s; retired version kept 3600 s and while leased; lock wait 10 s; nesting limit 128.
- **Names:** `/\A[a-z0-9][a-z0-9_-]*\z/`, never `default`. Reserved-name, folder and record lookups compare lower-cased.
- **Nothing decided under the lock uses a value read before it.** Every operation starts its locked section with `ThemeResolver::forget()` and `clearstatcache(true)`.
- **The lock is outermost:** never acquired inside a transaction (`LogicException`), taken before the palette, region and layout locks.
- **A theme with no record keeps its exact cache keys and asset URLs.**
- **Existing constructor signatures keep working:** about 60 test files build `ThemeLocator`, `TwigFactory`, `RenderThemeValidator`, `ThemeGallery`, `ThemeCloner` and `TemplateCatalog` by hand. New dependencies are trailing optional parameters.
- **Permissions:** `templates.manage` on every route here. With `SystemFlags::enforcementActive()`, changing themes (Upload, Install, Duplicate, Replace, Restore, Delete) also needs `tenancy.access_any`. Download does not. A single site is never asked for `tenancy.access_any`.
- All routes sit inside the existing `whenEnabled('render.db_templates')` group.
- **`GET /themes` keeps `content.manage`**, which Appearance users hold without `templates.manage`.
- **A review is never changed once written.** Every confirmation takes one review's token, and no operation takes a `name` or `action` of its own.
- **No preview, no URL, no execution** of anything in a waiting folder. That is `themes/.incoming-{uid}/`, one for each system user (`ThemeIncoming`), since Task 10's review. Where this plan says `.incoming/`, it means that folder.
- **Copy:** use the spec's wording for the warning ("A theme can run code in your visitors' browsers."), the tick box ("I trust where this theme came from."), "Make it live on: {workspaces}" and "Replace live theme".
- **Tests:** new integration tests go in `tests/Integration/Themes/`, in their own `INTEGRATION_SHARD_J` since Task 9 (`INTEGRATION_SHARD_G` before) in `.github/workflows/ci.yml` (Task 3; the coverage guard fails otherwise). Time shard J after each part and keep it under three minutes.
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
| `Themes/Check/ThemeLoadCheck.php` | What makes a theme unloadable, from its folder alone |
| `Themes/Check/ThemeCheck.php`, `ThemeProblem.php`, `ThemeCheckResult.php`, `ThemeScripts.php` | The whole check and its answer |
| `Themes/Store/ThemeRecord.php`, `ThemeRecords.php`, `ThemeResolver.php`, `ResolvedTheme.php`, `ThemeFiles.php` | Records, name → folder, hashing, copying and removing |
| `Themes/Store/ThemeLease.php`, `Themes/JobBoundaryMonitor.php` | Protect a version being read; start each job afresh |
| `Themes/Store/ThemeCleanup.php` | Expired uploads, retired and unnamed versions |
| `Themes/ThemeLock.php`, `Themes/ThemeUsage.php`, `Themes/OverrideCheck.php` | The lock, who uses a theme, files against overrides |
| `Themes/Archive/ThemeArchiveRules.php`, `ThemeArchiveReader.php`, `ThemeArchiveWriter.php` | The zip, both directions |
| `Themes/ThemeReview.php`, `ThemeReviews.php`, `ThemeUploads.php`, `ThemeChanges.php` | Reviews and their tokens, staging, the operations |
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

**Files:** Create `Themes/ThemeSettingsBlock.php`, `Themes/Check/{ThemeLoadCheck,ThemeCheck,ThemeCheckResult,ThemeScripts}.php`, `Console/ThemeCheckCommand.php`. Modify `ThemeLocator.php`, `RenderThemeValidator.php`, `RenderServiceProvider.php`, `.github/workflows/ci.yml`. Docs: `docs/guides/13-make-a-theme.md`, `docs/reference/01-cli.md`, `CHANGELOG.md`. Test: `tests/Integration/Themes/{ThemeCheckTest,ThemeCheckCommandTest,StricterThemeValidatorTest,ThemeContainerBootTest}.php`.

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
/** Steps 1 and 2: what makes a theme unloadable, from its folder alone. */
final class ThemeLoadCheck { public function __construct(?CacheStore $cache = null) {}
    /** @return list<ThemeProblem> */ public function problems(string $dir): array; }
final class ThemeCheck { public function __construct(ThemeLoadCheck $load, TemplateLinter $linter, TemplateGraph $graph, /* template folders */) {}
    public function check(string $dir): ThemeCheckResult; }
```

- **`ThemeLoadCheck` must not reach the linter, `RenderContextExtension`, `ThemeLocator` or `ActiveThemeSource`**, directly or through the container. `TemplateLinter` → `RenderContextExtension` → `ThemeLocator` → `ActiveThemeSource` → the validator, so anything else is a cycle. It calls `ThemeSettingsBlock`, `ThemeVocabulary`, `ThemeStylesheetArtifact::build()` with the theme's own files only (a pack's CSS is not the theme's fault), and `StyleCompiler`.
- `RenderThemeValidator` takes it as a trailing optional parameter, `ThemeCheck` as a required one. Nothing the validator is needed by may consume `ThemeCheck`.
- Its cache key is `theme:loads:` plus a hash of the folder and the modification time and size of `theme.json` and every listed stylesheet. With no cache it runs each time.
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
// ThemeContainerBootTest: a fresh application boot, theme_json on disk, the `theme` setting naming it. For each entry point in a new
// container: ActiveThemeSource, PreviewThemeValidator, ThemeLocator, TemplateLinter, ThemeCheck, TwigFactory, ThemeGallery
testEveryThemeServiceResolvesWithANonDefaultThemeChosen(); testTheHomePageRendersWithIt();
// ThemeCheckCommandTest: exit 0 and "passes"; exit 1 with "templates/index.twig:3"; unknown name exits 1
```

- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement. `ThemeLocator` calls `ThemeSettingsBlock`; its messages stay byte-identical (`ThemeLadderTest` pins them).
- [ ] **Step 4:** Add `tests/Integration/Themes` to `INTEGRATION_SHARD_G`.
- [ ] **Step 5:** Document the command and the nesting limit; add two changelog bullets (a theme that would break the site is no longer offered; a template that never ends is stopped).
- [ ] **Step 6:** Run the new tests, `tests/Unit/Render`, `tests/Integration/Render`, `tests/Integration/Templates`, `tests/Unit/Docs`. Expected: PASS.
- [ ] **Step 7: Commit** `feat(themes): check a theme the way the site loads it`

**Make the CSS rules safe for a large file** (moved here from Task 9 by the re-review: provision and the Appearance page now run them, and 3 MB of ordinary CSS exhausts 128 MB of memory). `ThemeCssLint` takes 12 s on 100 KB and 47 s on 200 KB of hostile CSS, and a 2 MB comment makes its comment pattern fail, which it reads as "no problems". Scan in linear time and walk rules one at a time, never collecting them all, treat a failed pattern as a problem and never as a pass, and cap both the number of problems and the length of a quoted selector. Tests: the reviewer's four slow shapes at 2 MB each in under a few seconds, 5 MB of ordinary rules within 128 MB, a 2 MB comment before an `!important`, and unchanged answers for every existing case. Its own commit: `fix(render): check a very large stylesheet quickly, and never pass one it could not read`.

### Addition to Part 1: CSS warnings, and the small issues (owner's decision, 2026-12-12)

**CSS the check misses today: warnings first.** `render:theme:check` warns about an `!important` the runtime rules miss on a property Thallo manages: before a nested rule, written `! important`, after a brace or `/*` in a string, in an unclosed last block, or with an escaped property name. Warnings come from a separate reader that follows CSS's own rules for comments, strings and escapes. `ThemeCssLint`, the validator, the site's stylesheet build, the doctor, provision and the command's exit code do not change. Stricter rules for new uploads are a separate, later decision.

**The eight small issues:**
1. The script list also finds `data:` documents in frames, objects and embeds, a meta refresh to `javascript:` or `data:`, a script inside an SVG's `<style>`, scripts in a UTF-16 SVG, and a `javascript:` link joined from parts in Twig. What cannot be read for certain is listed as such.
2. A linked template file in a copied theme is mentioned as a note that an upload refuses links. It keeps its card.
3. A templates folder, or a folder inside it, that cannot be opened is reported, never passed over.
4. `block(...) is defined` gives no notice.
5. The doctor reads `RENDER_THEME` and `RENDER_CACHE_ENABLED` as the application does, the server's own environment included. Provision must not newly stop because of it.
6. When the chosen theme is broken and `RENDER_THEME`'s folder is missing, the doctor says the site is on the default theme.
7. With workspaces on, a broken `RENDER_THEME` theme that no workspace uses is a warning; one that a workspace uses is a failure. Provision is unchanged.
8. The stylesheet build logs a stylesheet it cannot read, and never keeps the result as if it were good. A page that renders today still renders. Such a theme keeps its card too: the check, the doctor and provision warn.

**Checkpoint 1.** Full gates (phpcs, Unit, shards A–I in sequence), then an independent review of the whole part. Report, then go on.

---

# Part 2 — Upload, install and download

### Task 4: Records and the resolver

**Files:** Create `Themes/Store/{ThemeRecord,ThemeRecords,ThemeResolver,ResolvedTheme,ThemeFiles,ThemeLease}.php`. Test: `tests/Unit/Render/{ThemeRecordsTest,ThemeResolverTest,ThemeFilesTest,ThemeLeaseTest}.php`.

**Interfaces — Produces:**

```php
final class ResolvedTheme { public readonly string $name, $dir; public readonly ?string $revision, $version;
    /** @var 'pack'|'folder'|'installed' */ public readonly string $source; }
final class ThemeRecord { // immutable; with…() return copies
    public const FOLDER = 'folder';                 // in place of a version id: the hand-copied themes/{name}/
    public readonly string $name; public readonly ?string $current, $previous; public readonly string $revision;
    /** @var array<string,string> revision => version id|'folder', every one of a version still on disk */ public readonly array $revisions;
    /** @var array<string,int> version id => when it was retired */ public readonly array $retired;
    public readonly bool $deleted;
    public static function installed(string $name, string $version): self;
    public function replacedBy(string $version): self;  // current→previous, previous→retired unless it is FOLDER
    public function restored(): self;                   // swaps, new revision, both off the retired list
    public function markDeleted(): self;
    public function without(string $version): self; }  // cleanup: drops it and its revisions; LogicException for current or previous
final class ThemeRecords { public function __construct(string $themesDir) {}
    public function read(string $name): ?ThemeRecord; public function write(ThemeRecord $r): void; // temp, flush, fsync, rename, 0644
    public function remove(string $name): void; /** @return list<string> */ public function names(): array; }
final class ThemeResolver { public function __construct(string $themesDir, string $packThemesDir) {}
    public function resolve(string $name): ?ResolvedTheme;            // null: no such theme, or deleted
    public function resolveRevision(string $name, string $revision): ?ResolvedTheme; // previous and kept retired versions too
    /** @return list<string> */ public function names(): array;
    public function forget(): void;                                  // drops what it remembers and its leases, and counts a new unit
    public function unit(): int;                                     // changes with every forget()
    public function versionDir(string $name, string $version): string; }
final class ThemeLease { // flock on .installed/{name}/{version}.lease, opened for reading
    public static function hold(string $versionDir): ?self; public function release(): void;
    public static function takeAlone(string $versionDir): ?self; // LOCK_EX | LOCK_NB: cleanup removes a version only while it holds this. Makes a missing lease file; null only when held or it cannot be opened
    public static function heldByAnyone(string $versionDir): bool; }
final class ThemeFiles { public static function fingerprint(string $dir, bool $links = false): string; // sha256 over sorted path, size, sha256; links refused unless $links: a hand-copied folder's, each hashed as path, target, and a linked file's contents
    public static function copy(string $from, string $to, bool $links = false): void; // $links: as Duplicate copies today, a linked file by its contents, a linked folder empty
    public static function remove(string $dir): void; } // remove never follows a link
```

- Revisions and version ids are 16 hex characters from `random_bytes(8)`. Every `with` that changes what is served draws a new revision.
- An unreadable record throws `ThemeConfigError` naming the file. It is never treated as absent: that would silently serve an old folder.
- The resolver remembers until `forget()`, with no clock. Task 5 calls it at every job boundary.
- `replacedBy()` and `restored()` add the new revision to `revisions` and keep every older one. Entries go only with their version, through `without()`.
- `resolve()` takes a lease on an installed version, kept until `forget()`, and reads the record again after taking it: if the version is no longer named or on disk it starts over. The installer creates the lease file before the record names the version. Locks die with the process. The hour a retired version is kept covers the moment between reading the record and taking the lease.
- A version folder no record names is never resolved, whatever else has that name.
- `names()` skips names that start with a dot.
- The render pack cannot use core's `Updater\AtomicFile`; `ThemeRecords` does the same steps itself.

- [ ] **Step 1: Write the failing tests**

```php
testAFolderWithNoRecordHasNoRevision(); testARecordWinsOverAFolderOfTheSameName(); testADeletedRecordHidesTheFolder();
testRestoreSwapsAndDrawsANewRevision(); testRestoringTwiceNeverReusesARevision();
testRepeatedRestoresNeverPutCurrentOrPreviousOnTheRetiredList(); testTheFolderIsNeverRetired();
testAWriteThatFailsLeavesTheOldRecord();          // an unwritable .installed
testABrokenRecordIsLoud(); testNamesAreMatchedWithoutRegardToCase();
testTheResolverRemembersUntilForgotten(); testEveryRevisionOfAKeptVersionIsKnown(); // A, B, restore A, restore B: revisions 1 and 3 → A, 2 and 4 → B
testDroppingAVersionDropsItsRevisionsAndNeverCurrentOrPrevious();
testALeaseIsSeenByAnotherProcessAndEndsWithIt(); testForgettingReleasesTheLease();
testAFingerprintChangesWithAByteAPathOrAMissingFile(); testRemoveDoesNotFollowALink();
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): version folders, and one record that names the current one`

### Task 5: Everything reads through the resolver, with the revision

**Names and their case:** overrides, choices and cache keys stay under the name they were saved with. A hand-copied `themes/Birch` goes on finding its overrides once it has a record, here and in Task 15's Replace; test both with a capital letter. A hand-copied folder is fingerprinted and copied with `$links` true, an upload never.

**`RENDER_THEME` spelled as a path:** `aurora/`, `./aurora` or any spelling that is the folder `themes/aurora` finds aurora's record, so a Replace reaches it and Task 6 sees it in use. With no record, its cache keys and URLs stay exactly as they are. A theme chosen in the admin stays one plain name: keep the validator's check, because `resolve()` follows paths. A path whose spelling passes through `.installed` or `.incoming` is refused, also when a link there points out of it.

**Files:** Create `Themes/JobBoundaryMonitor.php`. Modify `ActiveThemeSource`, `ThemeLocator`, `RenderThemeValidator`, `TwigFactory`, `RenderPageCache`, `RenderErrorCache`, `Templates/{DatabaseTemplateLoader,CustomCssUrl}`, commerce's `ShopPageCache`, `RenderContextExtension` (`asset()`), `ThemeAppearanceSource`, `Style/{ThemeStylesheetArtifacts,CompiledStyleArtifacts,ThemeStyleArtifactCompiler}`, `Http/Controllers/{RenderController,ThemeScreenshotController}`, `Templates/{TemplateCatalog,ThemeCloner,BlockTemplateTargetChecker}`, `Themes/{ThemeGallery,ThemeCard}`, `RenderServiceProvider`, `core/src/Setup/Doctor/Doctor.php`. Test: `tests/Integration/Themes/{ResolverAdoptionTest,ThemeRevisionTest,ThemePerJobTest}.php`.

**Interfaces**

- Consumes: Task 4.
- Produces: `ThemeLocator::__construct(…, ?ThemeResolver $resolver = null)` and `ThemeLocator::revision(): ?string`; every other reader takes the same trailing parameter. The container shares one `ThemeResolver`.

**One theme per job, in a process that lives on.**

- `JobBoundaryMonitor implements WorkerMonitorInterface` wraps the bound monitor and delegates everything. `recordJobStart()`, which `QueueWorker` calls before every job, first calls `ThemeResolver::forget()`. The inner monitor is queue-ops' own when that package is installed, else the framework's `NullWorkerMonitor`. The scheduler has no such hook: `forget()` runs after each of its jobs, on `ScheduledJobSucceeded` and `ScheduledJobFailed`.
- The shared `ThemeLocator` is built by `ThemeLocator::following(\Closure $name, ThemeResolver $resolver, …)`. Each getter compares `ThemeResolver::unit()` with the one it loaded under and reloads when it differs, so every service holding that object follows. Locators built with `new` stay fixed.
- `ActiveThemeSource` drops its remembered name with the unit, and reads the stored choice past `SettingsStore`'s memory.
- Services that copied a name or an environment at construction take `string|\Closure` for the name (both page caches, the shop cache, `DatabaseTemplateLoader`) or rebuild when the unit changes (`RenderController`'s kept Twig environment).
- Code that visits several workspaces in one job builds its locator per call, as `BlockTemplateTargetChecker` does today.

Where the revision goes, only when there is one:

| Place | Form |
|---|---|
| Twig cache folder | `{name}@{revision}` (today `{name}`) |
| The two stylesheet memos | key `{name}@{revision}` |
| `ThemeAppearanceSource::segments()` | a last segment, `v` plus the revision's first 12 characters |
| `asset()` and the layered stylesheet's URL | `/theme-assets/~{name}/{revision}/{path}`, with `?t=` and `&v=` as today; the preview's asset base takes the same segment |
| Screenshot URL | `&r={revision}` |

**Why the path and not a query** (changed after Task 5's review): a stylesheet's relative `url()` and a script's relative `import` drop the query but keep the path, so they stay in the same version. `themeAsset` takes the segment off only when it has exactly that form and the theme has a record; any other path is served as today, a folder that happens to be called `~x` included. With the segment, the file comes from the version that revision maps to in that theme's record, and **an unknown revision is a 404 sent with `Cache-Control: no-store`**. With no segment it behaves exactly as today. The preview asset route does the same. Test: a picture linked from the CSS and a module imported by a script, each asked for after a Replace, come from the page's version.

- [ ] **Step 1: Write the failing tests**

```php
// ResolverAdoptionTest: an installed theme (record written by the test) …
testItHasACardAScreenshotAndAPreview(); testItRendersItsOwnTemplatesAndAssets(); testTheEditorListsItsFiles();
testDuplicateCanCopyIt(); testTheDoctorFindsIt(); testNoSourceFileBuildsAThemesPathItself(); // greps packages/*/src and core/src
// ThemeRevisionTest
testAHandCopiedThemesCacheKeyAndAssetUrlsAreUnchanged();   // literal expected strings captured before this task
testANewRevisionChangesThePageErrorAndShopKeys(); testANewRevisionServesTemplatesOlderThanTheCompiledOnes();
testAnAssetAskedForByThePreviousRevisionComesFromIt(); testOneRequestUsesOneRevisionThroughout(); // the record changes mid-render
testRevisionOneStillGetsItsFilesAfterReplaceRestoreRestore(); testAnUnknownRevisionIs404(); testNoRevisionServesTheCurrentFile();
// ThemePerJobTest: a real QueueWorker process over a database queue, with jobs that render a marker through TwigFactory
testTwoJobsInOneWorkerEachUseTheThemeOfTheirTime(); // the record changes between them; then the chosen theme does
testAJobThatSpansAReplacementUsesOneVersionThroughout(); testTheWrappedMonitorStillGetsEveryCall();
testAScheduledJobAfterAnotherResolvesAfresh();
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
final class WorkspaceEffect { public readonly WorkspaceUse $workspace; public readonly string $before, $after; }
final class ThemeUsage { /** @return list<WorkspaceUse> chose it or live on it, inactive included */ public function of(string $name): array;
    /** The theme in effect everywhere, now and once $name is loadable ($valid) or gone. @return list<WorkspaceEffect> where either is $name */
    public function effects(string $name, bool $valid): array;
    public function isRenderTheme(string $name): bool;
    /** @return array<string,array<string,string>> workspace uuid ('' on a single site) => path => version uuid */
    public function overrides(string $name): array; /** @return array<string,string> path => source */ public function overrideSources(string $name, string $workspace): array; }
```

- The lock has its own connection, where it begins a transaction, polls `pg_try_advisory_xact_lock` / `_shared`, and commits to release (changed after Task 7's review: a session lock stays behind a pooler in transaction mode). Key `crc32('thallo:themes') & 0x7FFFFFFF` every 100 ms for 10 s, then `ThemeChangeBusy`; released in `finally`. With a transaction open on the site's connection it throws `LogicException`. `exclusive()` calls `ThemeResolver::forget()` and `clearstatcache(true)` after acquiring, and `forget()` again on the way out.
- `ThemeUsage` reads `settings`, `render_templates` and `tenants` directly with SQL under `TenantContextRunner::runAsSystem()`, never through `SettingsStore` (it memoises) nor `forEachTenant()` (it skips inactive workspaces). A choice is valid when `ThemeLoadCheck` finds nothing. In effect is: the valid choice, else `RENDER_THEME` if its folder exists (broken or not), else `default`. **"Going live" everywhere below means `effects($name, true)` with `after === $name`**, so it covers a workspace live now, one that returns from fallback, and one following a `RENDER_THEME` that had no folder.
- The authority: `!enforcementActive()` → true; otherwise `PermissionManager::can($uuid, 'tenancy.access_any', 'thallo', $context)`, as `TenancyAccessController` asks it.

- [ ] **Step 1: Write the failing tests**

```php
testTwoProcessesNeverHoldItTogether(); testSharedHoldersCoexistAndBlockExclusive(); testItGivesUpAfterTheWait(); // 1 s in the test
testAKilledHolderReleasesIt(); testItRefusesInsideATransaction(); testThePaletteFenceRunsInsideIt();
testAStoredChoiceWithNoFolderStillCounts(); testAWorkspaceWithNoChoiceIsLiveOnRenderTheme(); testAnotherCaseOfTheNameCounts();
testAWorkspaceThatFellBackFromABrokenChoiceReturnsWhenItIsValid(); testAMissingRenderThemeIsLiveOnceInstalled();
// tenancy: testASuspendedWorkspaceCounts(); testOverridesAreListedPerWorkspace(); testAccessAnyDecidesWithWorkspacesOn();
// and in the existing OverlayConversionTenancyTest: two workspaces with different chosen themes each get their own in the template check
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement and add the lock as item 0 of the lock order. **Step 4:** Run. Expected: PASS (tenancy suites with `THALLO_TENANCY_DEV_LINK=1`, as the existing ones).
- [ ] **Step 5: Commit** `feat(themes): one lock for theme changes, and who uses a theme`

### Task 7: The override check, and activation

**Files:** Create `Themes/OverrideCheck.php`. Modify `core/src/Http/Controllers/GeneralSettingsController.php`, `Http/Controllers/TemplatesAdminController.php` (save, restore **and delete** run inside `shared()`, the existence check and `deactivate()` together), `RenderServiceProvider.php`, `CHANGELOG.md`. Test: `tests/Integration/Themes/{OverrideCheckTest,ThemeActivationTest}.php`, `tests/Integration/Tenancy/ThemeActivationTenancyTest.php`.

**Interfaces**

- Consumes: Tasks 2, 6.
- Produces: `OverrideCheck implements ThemeActivationCheck`, with `against(string $dir, string $name, list<WorkspaceEffect> $effects): list<OverrideConflict>`. `OverrideConflict` carries `workspace: WorkspaceUse`, `problem: ThemeProblem` and `refuses` (its workspace ends on this theme). Every other caller of `TemplateRepository::save()` and `deactivate()` takes the shared lock too; a test lists the callers. Only problems the overrides **add** are reported: compute the graph with and without them and subtract.

`update()` when `$input->theme !== null`:

1. Wrap everything from validation to the last save in `ThemeChangeLock::exclusive()`.
2. Inside, work out the theme in effect before and after ('' → `RENDER_THEME`). If it changes, validate, compile, then ask `problems()`. Any answer is a 422 `{theme: "…"}` naming the files, **before the palette transaction**, so nothing is stored.
3. `ThemeChangeBusy` is a 409: "Another theme change is running. Try again in a moment."

With the contracts unbound (no render pack) it behaves as today.

**Which spelling's edits count** (found in Task 6): edits are kept under the name as it was chosen, and `ThemeUsage::overrides()` and `overrideSources()` take the stored choice's spelling. A save that changes `Birch` to `birch`, or clears the choice with `RENDER_THEME=birch`, will render with the other set, so activation must check the spelling that will be in use. Let the caller name it, with a trailing optional parameter. `custom.css` is in those lists like any other edit and is not a template.

- [ ] **Step 1: Write the failing tests**

```php
testAnOverrideThatNeedsAMissingPartialConflicts(); testAProblemTheThemeHasAnywayIsNotTheOverrides();
testItWarnsWhereTheThemeIsNotLiveAndRefusesWhereItIs();
testChoosingAThemeWithAConflictIsRefusedAndSavesNothingElse();  // site_name in the same PUT stays
testClearingTheChoiceChecksRenderTheme(); testSavingWithTheThemeUnchangedIgnoresAnOldConflict();
testFixingTheOverrideLetsItThrough(); testADeactivatedOverrideDoesNotCount();
testABusyLockIsA409(); testAnOverrideSaveWaitsForAThemeChange();
testRemovingAnOverrideWaitsForAThemeChange(); testTheOverrideCheckWaitsForARemoval(); testEveryOverrideWriterTakesTheLock();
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

### Task 9: Uploads, and reviews that never change

**Before anything else, stop refusing harmless CSS** (owner's decision, 2026-12-12). `@import`, `@charset` or `@namespace` inside a comment or a quoted string, and selectors that do not select a block, such as `.card:not(.thallo-block)` and `.thallo-blockade`, are accepted by the site, the check and uploads alike. A refusal is lifted only when the CSS reader can account for that exact rule and show it is harmless, never because the reader found nothing: what it cannot account for stays refused, so a gap in the reader is never a way past the rules. Check the lifted cases in a real browser. Nothing accepted today may become refused: prove it by comparing the old and new rules on the repo's stylesheets and on generated ones. Regression tests for comments and quoted strings: each at-rule in a comment, in single and in double quotes, with escapes and line breaks, and a real `@import` straight after each, which is still refused. Its own commit: `fix(render): accept CSS that only mentions a forbidden rule`.

**With it, warn about a relative link that cannot work** (found in Task 5's review). The stylesheets are joined and served from the top of the assets address, so in `css/site.css` a `url(../img/a.jpg)` asks for the wrong file, today as well. `render:theme:check` and a review give a warning, never a refusal, when a relative `url()` in a stylesheet in a subfolder names a file that exists beside that stylesheet but not where the browser will ask. It names the file and the address that would work.

**First, bound what a template may be** (found in Part 1's whole review). 2 MB of `{{ a }}` exhausts 512 MB in the linter, and 6,000 nested `{% if %}` (126 KB) end the PHP process, which no code can catch. Before parsing, refuse a template over 512 KB, or nested over 500 tags deep, counted while tokenising, in `ThemeCheck` and in the Theme editor's save. An upload whose templates total over 5 MB is refused too, because checking costs about 2 s and 160 MB for each MB of dense templates. A hand-copied theme over any of these limits keeps its card: only the check and an upload refuse it. Also before uploads: a circle that can only be reached through templates that replace its block is a notice (`layout` > `part` > `layout`, where `page` replaces the block), and a template whose name starts with `@` is walked like any other. Tests: both hostile shapes are refused in a child process that survives, and through the Theme editor's save; a 400 KB ordinary template passes; the circle renders from `page` and gives a notice. Its own commit: `fix(render): refuse a template too large or too deep to read`.

**Files:** Create `Themes/{ThemeUploads,ThemeReviews,ThemeReview}.php`, `Themes/Store/ThemeCleanup.php`. Test: `tests/Integration/Themes/{ThemeUploadsTest,ThemeReviewTest,ThemeCleanupTest}.php`.

**Interfaces**

- Consumes: Tasks 3–8.
- Produces:

```php
final class ThemeUploads { /** @return string upload id (32 hex) */ public function stage(string $zip, string $userUuid): string;
    public function dir(string $id, string $userUuid): ?string; public function discard(string $id, string $userUuid): void; }
final class ThemeReviews {
    public function install(string $uploadId, string $userUuid, string $name): ThemeReview;
    public function duplicate(string $from, string $userUuid, string $name): ThemeReview;
    /** The stored review; null when unknown, used, expired, another user's or for another action. */
    public function find(string $token, string $userUuid, string $action): ?ThemeReview;
    /** Under the lock only. Null: still as reviewed. Otherwise why not. */ public function changedSince(ThemeReview $review): ?string;
    public function again(ThemeReview $review): ThemeReview; // a new review of the same request, with a new token
    public function used(ThemeReview $review): void; }
final class ThemeReview { public readonly string $token, $action, $destination, $userUuid; public readonly ?string $upload, $source;
    /** @var list<WorkspaceEffect> who ends on this theme */ public readonly array $goesLiveOn;
    public function toArray(): array; // token, card, check, conflicts, overridden (by workspace), uses, reserved, goes_live_on,
    // screenshot as a data: URI, destination, action, installable
    /** @return array what the confirmation is tied to */ public function binding(): array; }
final class ThemeCleanup { public function run(?int $now = null): void; }
```

- **A review is one file, `.incoming/reviews/{token}.json`, created with `fopen(…, 'x')` and never written again.** The token is 32 random hex characters. Reviewing again makes another file, so two tabs never share one. `used()` deletes it, under the lock, after the commit.
- The binding: user, created-at, action, destination, the upload's `ThemeFiles::fingerprint()` (Duplicate: the source's name, revision and fingerprint), the destination's revision or `absent`, its folder's fingerprint when it has one, and for every workspace that names the theme or is in `effects()`: its uuid, its stored choice, the theme in effect before and after, and its override version ids. `changedSince()` rebuilds it from disk and database and compares.
- **An upload never changes after `stage()`.** Operations work on a copy.
- **A check for a review has 20 seconds.** A hostile theme inside every limit can otherwise hold a web request for minutes. The time is looked at between templates and between stages, by an optional argument of `ThemeCheck`; past it the theme has one problem, "takes too long to check", and cannot be installed. `render:theme:check` has no such limit. No lock is held while a review checks.
- The screenshot is re-checked with `getimagesize()` and sent only as PNG, JPEG or WebP. No field holds a path or URL.
- Cleanup re-reads each record and removes only: uploads, copies and reviews older than an hour; versions retired over an hour ago that are neither current nor previous; version folders no record has named for an hour (a backup being copied back puts the folder there before its record); and unfinished deletes. **It removes a version only while holding its lease exclusively (`LOCK_EX | LOCK_NB`)**, and leaves it for next time otherwise. The record is written without the version before its folder goes. The exclusive lease is held from before the record is written until the folder and the lease file are gone, with no other work in between, and `heldByAnyone()` never decides a removal. With a version go its lease file and the Twig cache folders of its revisions. Temporary record files older than an hour go too. Test: reader processes against a replace, a restore, a delete and a full cleanup, with no read ever losing its folder. A failure to remove is logged and skipped.

- [ ] **Step 1: Write the failing tests**

```php
testAReviewNamesProblemsConflictsAndScripts(); testItHoldsNoUrlIntoTheUpload(); testAFakePngIsNotShown();
testReviewingAgainLeavesTheFirstReviewAsItWas(); testATokenIsForOneUserOneActionAndOneHour(); testAUsedTokenIsGone();
testATakenNameANewRevisionAnEditedFolderANewUserAndANewOverrideEachChangeTheBinding(); testAnAlteredUploadChangesTheBinding();
testAnEditedSourceChangesADuplicatesBinding();
// ThemeCleanupTest
testItKeepsCurrentAndPreviousWhateverTheRetiredListSays(); testItRemovesAVersionNoRecordNames();
testItLeavesAVersionAnotherProcessIsReadingAndTakesItLater(); testItGoesOnPastAFileItCannotRemove();
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): hold an upload, review it, and tie each confirmation to its own review`

### Task 10: Install, and Duplicate under the same rules

**Files:** Create `Themes/{ThemeChanges,ThemeChangeRefused}.php`, `tests/fixtures/theme_change_child.php`. Modify `Templates/ThemeCloner.php`, `Console/ThemeCloneCommand.php`, `RenderServiceProvider.php`. Test: `tests/Integration/Themes/{ThemeInstallTest,ThemeDuplicateTest,ThemeChangeRaceTest}.php`, `tests/Integration/Tenancy/ThemeInstallTenancyTest.php`.

**Interfaces**

- Consumes: Task 9.
- Produces: `ThemeChanges::install(string $token, string $userUuid, bool $live): ResolvedTheme` and `duplicate(string $token, string $userUuid, bool $live): ResolvedTheme`. The terminal passes `cli` as the user. Both throw `ThemeChangeRefused` (`reason`: `changed`, `taken`, `live`, `problems`, `conflict`, `unwritable`; plus the list to show). `?callable $step` on the constructor is called with each step's name, for the crash tests.

**Tests go in their own folder and CI shard.** `tests/Integration/Themes` takes 3:08 alone. Put this task's tests, and those of Tasks 11, 12, 15 and 16, in `tests/Integration/ThemeChanges/` as `INTEGRATION_SHARD_K`, and move `ThemeUploadsTest`, `ThemeReviewTest` and `ThemeCleanupTest` there, so that both stay well under three minutes. Its own commit, first.

**Around the lock** (from Task 9's review): a new version holds a shared lease from before its folder is in place until its record is written. `again()` runs a whole check, so it is called only after the lock is released. One use of a token is guaranteed by `changedSince()` under the lock, not by `find()`. When `.incoming/` or `.installed/` belongs to another system user, for instance because a command ran as root first, the refusal is `unwritable` and says which folder and what to do: Duplicate works today on such a server, so it must not fail with a bare error.

**Out of time is never a yes where a workspace goes live** (Task 9's re-review). When the override check runs out of time before every workspace that ends on the theme was looked at, the review is not installable, for Duplicate too, and says that the edits could not be checked. Being slow to check the files alone does not stop a Duplicate. The checks under the lock have the same 20 seconds and the same rule, so a slow theme never holds up other theme changes for longer. Its own commit, with a test.

Version ids come from `ThemeRecord::newId()`, and folders and files get their rights explicitly, whatever the umask. Duplicating a hand-copied theme that holds links goes on working as it does today: the copy gets the linked files' contents, never the links.

Before the lock, Install copies the upload into a fresh folder in `.incoming/` and writes the name into the copy's `theme.json`. The locked part, in order: cleanup → `changedSince()` → the copy matches the reviewed files apart from that name → name free → a review with any `goes_live_on` needs `$live` → `ThemeCheck` on the copy → `OverrideCheck` with fresh `effects()` → rename to the version folder and create its lease file → write the record → `used()` → `ThemeChanged` → audit (`theme.installed`). Duplicate copies its source the same way, and its commit is the rename to `themes/{name}/`. It keeps the two disk-only templates.

A name that is only reserved by a suspended workspace also needs `$live`: it would come back on it.

**Duplicate refuses a name a link already points at** (`taken`, naming the link; found in Task 6). A dangling `themes/current -> foo` would start working the moment `themes/foo/` exists, and a site set to `current` would go live on the copy without a warning. Checked in the review and again under the lock. Install writes no such folder, so it is not affected.

**`ThemeChangeLock::assertHeld()` is called immediately before the step that commits**: the record's rename, or Duplicate's. `ThemeChangeLockLost` means nothing was written. The same goes for Tasks 15 and 16.

- [ ] **Step 1: Write the failing tests**

```php
testAnInstalledThemeHasACardAndIsNotLive(); testTheRewrittenManifestIsWhatWasChecked();
testANameAWorkspaceChoseIsRefusedAndPagesDoNotChange(); testARenderThemeNameIsRefused(); testLiveMakesItLiveAndSaysWhere();
testTwoTabsReviewingOneUploadEachInstallWhatTheyShowed(); testAnInstallTokenDoesNotDuplicate();
testOldOverridesOnAFreeNameAreListedAndChecked(); testGoingLiveOverAConflictIsRefused();
testDuplicateFollowsTheSameRules(); testDuplicateRefusesANameADanglingLinkPointsAt(); testALostLockWritesNothing(); testAWorkspaceChoosingTheNameAfterDuplicatesWarningRefusesIt(); testADuplicateKilledWhileCopyingLeavesNoFolderAndNoCard();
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

**Files:** Create `Http/Controllers/ThemesAdminController.php`, `Console/{ThemeInstallCommand,ThemeReviewPrinter}.php`. Modify `routes/admin-routes.php`, `TemplatesAdminController.php` (`themes()` and `createTheme()` only), `ThemeCheckCommand.php` (accept a `.zip`), `Console/ThemeCloneCommand.php`, the OpenAPI document (array cache, then splice only the changed operations). Test: `tests/Integration/Themes/{ThemesApiTest,ThemeCommandsTest}.php`, `tests/Integration/Tenancy/ThemesApiTenancyTest.php`.

**Interfaces — Produces** (prefix `/v1/admin/render`):

| Route | Body | Answer |
|---|---|---|
| `POST /themes/uploads` | multipart `file` | 201 `{upload, review}` (an install review, the manifest's name as destination) |
| `POST /themes/uploads/{id}/review` | `{name}` | 200 `{review}`, a new token each time |
| `POST /themes/install` | `{review, trust, live}` | 200 `{theme, themes}`; 409 `{reason, message, review}` when changed, with a new review; 422 otherwise |
| `POST /themes/duplicate/review` | `{from, name}` | 200 `{review}` |
| `POST /themes` (Duplicate) | `{review, live}` | as install |
| `DELETE /themes/uploads/{id}` | | 200 |
| `GET /themes/{name}/download?overrides=1` | | the zip |
| `GET /themes/{name}/download/check?overrides=1` | | 200 `{left_out, problems}` |

- The OpenAPI document also gains the 409s Task 7 added: the settings save, and saving, restoring and removing a template.
- `manage.writable` looks at `themes/`, this user's waiting folder and `.installed/`, whichever exist, and `reason` names the one that cannot be written.
- The first review takes the manifest's name when it may be used, or else a name made from it that may: never `default`, and no more than 200 characters.
- `trust` must be `true` or 422. `GET /themes` **stays on `content.manage`** and gains `manage: {allowed, writable, reason, max_bytes, command}`, with only `allowed: false` for someone who may not change themes, and, per card, `source`, `revision`, `has_previous`, `hidden_folder`.
- `POST /themes` no longer takes `{name, from}`: the changelog and `docs/upgrading.md` say so (Task 14). A confirmation whose token is unknown, used or expired answers 409 with no review and says to start again.
- With no `file` and a `Content-Length` over `post_max_size` or `upload_max_filesize`, answer "too large" with the real limit.
- `render:theme:install <zip> [--name=] [--live] [--yes]` prints the review, warning first, and asks. A review that would go live anywhere is refused without `--live`; with it, the workspaces are listed and it asks. Not interactive without `--yes`: exit 1, nothing changed. `--yes` alone never goes live. `render:theme:clone` gains the same `--live` and `--yes`, and still runs without asking when nothing would go live.

- [ ] **Step 1: Write the failing tests:** the happy path; each refusal's status and shape; without `templates.manage` 403; `trust` absent; a missing token; another user's token; a stale confirmation answers 409 with a new review; `RENDER_DB_TEMPLATES=false` gives 404; an upload over PHP's limit; unwritable `themes/`. Tenancy: `templates.manage` alone is 403 for upload, install and Duplicate, and 200 for download; a single-site administrator may Duplicate and upload. `content.manage` without `templates.manage` still gets `GET /themes`, with `manage.allowed` false and no path or command. Commands: install, taken name, reserved without `--live`, with `--live` alone in a script, with `--live --yes`; no `--yes`.
- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run, plus the route-coverage and OpenAPI tests. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): upload, review, install and download over the API and the terminal`

### Task 13: The Appearance page

**Files:** Create `admin/src/queries/themes.ts`, `components/{ThemeUploadDialog,ThemeCardMenu,ThemeReviewPanel}.vue`. Modify `components/ThemeGallery.vue`, `pages/appearance/index.vue`, `pages/templates/index.vue` (Duplicate's review and reserved-name step). Test: `admin/src/__tests__/{theme-upload,theme-gallery,appearancePage,templatesPage}.spec.ts`, `admin/e2e/tests/theme-upload.spec.ts`.

- The menu is not inside the radio button, nor a child of the `radiogroup` that `onKeydown` walks by index. Move each card and its menu into a wrapper, and find the next radio with `querySelectorAll('[role=radio]')`.
- The panel renders every string from the theme as text, never `v-html`.
- A 409 replaces the review, token included, and shows its message; the tick boxes are cleared. The button always sends the token of the review on screen: changing the name disables it until the new review arrives. One user can have 10 reviews open, so a new one is asked for when the typing pauses, not for every letter; and when the answer is a 409 with no review, the dialog asks for one itself with the upload and the name it still has.

- A refused theme choice (a 422 on `theme`) shows its text under the gallery until the next save, not only in a toast that closes by itself: it can name several files. Test it with a long list.

- [ ] **Step 1: Write the failing vitest specs:** Upload disabled with its reason; problems hide Install; Install needs the tick; changing the name re-reviews before Install enables; a reserved name shows "Make it live on: Shop"; a 409 shows the fresh review and clears the tick; arrow keys still move between cards with menus present; a title holding `<img onerror>` shows as text; Download offers the overrides choice and lists what is left out.
- [ ] **Step 2:** Run `pnpm vitest run` on them. Expected: FAIL. **Step 3:** Implement.
- [ ] **Step 4:** Run vitest, `pnpm type-check`, `npx oxfmt` on touched files, then rebuild the e2e fixtures and run the e2e spec (upload the default theme's download, install, choose, save, open the site).
- [ ] **Step 5: Commit** `feat(admin): upload and download themes on the Appearance page`

### Task 14: Part 2's docs

**Files:** `docs/guides/{01-appearance,13-make-a-theme}.md`, `docs/concepts/{04-themes,08-workspaces}.md`, `docs/operations/{04-backups,06-security}.md`, `docs/reference/{01-cli,02-configuration,06-permissions}.md`, `CHANGELOG.md`.

- [ ] **Step 1:** Write them: uploading and what the check refuses; packaging a theme; the trust warning in plain words; the workspace rule, and that Duplicate now needs it too; the limits from the spec (one server, mirrored deploys, backups); restoring `themes/` from a backup: change no theme meanwhile, and put the `.json` record back before its folder; the new settings and commands, `--live` included; the new Duplicate request in `docs/upgrading.md`.
- [ ] **Step 2:** Run `vendor/bin/phpunit tests/Unit/Docs`. Expected: PASS.
- [ ] **Step 3: Commit** `docs(themes): uploading, installing and downloading a theme`

**Checkpoint 2.** Full gates, admin gates, admin e2e, shard J timed, then an independent review of the whole part. Report, then go on.

---

# Part 3 — Replace, restore and delete

### Task 15: Replace and Restore

**Files:** Modify `Themes/{ThemeChanges,ThemeUploads}.php`, `Themes/Store/ThemeCleanup.php`. Test: `tests/Integration/Themes/{ThemeReplaceTest,ThemeFreshnessTest,ThemeCrashTest}.php`.

**Interfaces — Produces:**

```php
ThemeReviews::replace(string $uploadId, string $userUuid, string $name): ThemeReview;
ThemeReviews::restore(string $name, string $userUuid): ThemeReview;
ThemeChanges::replace(string $token, string $userUuid, bool $live): ResolvedTheme;
ThemeChanges::restore(string $token, string $userUuid, bool $live): ResolvedTheme;
```

- `$live` must be true when any workspace ends on the theme (`effects()`), else refused with reason `live` and the workspaces. That includes one whose broken choice this operation repairs.
- Replace: the locked order of Install, with `replacedBy()`. For a hand-copied theme the record starts with `previous: 'folder'`.
- Restore checks the previous version and its override conflicts before the one record write.
- The record write is the last thing that can fail. Events, audit and cleanup come after it, and their failure is logged, not thrown.

- [ ] **Step 1: Write the failing tests**

```php
// ThemeReplaceTest
testReplaceKeepsThePreviousAndRetiresTheOneBefore(); testRestoreSwapsAndCanBeUndone();
testAHandCopiedFolderIsHiddenAndComesBackEditable(); testTwoReplacementsAndAnHourLeaveTheFolderOnDisk();
testRepeatedRestoresThenCleanupLeaveBothVersions(); testOverridesSurviveBoth();
testDroppingAPartialALiveOverrideNeedsIsRefusedAndNamed(); testElsewhereItWarnsAndReplaces();
testALiveThemeNeedsToBeConfirmedAsLive();
testRepairingABrokenChosenThemeNeedsTheLiveConfirmationAndChecksOverrides(); testRestoringAWorkingVersionOverABrokenOneDoesToo();
testAnOverrideRemovedDuringTheCheckWaits(); // a child process calls the Theme editor's delete
testARunningJobKeepsTheVersionItStartedWith(); // two replacements and an hour later its folder is still there testDefaultCannotBeReplaced();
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

**Interfaces — Produces:** `ThemeReviews::delete(string $name, string $userUuid): ThemeReview` and `ThemeChanges::delete(string $token, string $userUuid): void`.

Order under the lock: binding → refused while an active workspace chose it **or is live on it**, `RENDER_THEME` names it, or another theme links into its folder → `assertHeld()` → write the record marked deleted → deactivate its overrides in every workspace (SQL under `runAsSystem`, versions kept) → remove the hand-copied folder and every version nobody is reading → remove the record. **Links** (found in Task 6): a workspace that chose `current`, a link to this theme, has `chose` false and `live` true, so both are asked. Another theme that links a part of itself, such as `templates/`, into this folder would break too: the refusal names that theme and the link. Deleting a theme that is itself a link removes the link, never what it leads to. A served folder outside `themes/` counts as well: when `RENDER_THEME` is a path, its `templates`, `assets` and `theme.json` are followed the same way, and the path is followed as given, also when it ends at a theme with a record.

**The record always goes, even when a version is still leased or cannot be removed.** That version is then a folder no record names, which cleanup takes once its lease is free. So no deleted record is left to hide, or to remove, a later theme of the same name. Only a killed Delete leaves a record marked deleted, and every operation's cleanup finishes that before it looks at whether the name is free; if the hand-copied folder cannot be removed, the name stays taken. Cleanup finishes any record still marked deleted, from the deactivation on; each step can be repeated.

- [ ] **Step 1: Write the failing tests**

```php
testAnUnusedThemeIsGoneWithItsCardAndFolder(); testAThemeInUseIsRefusedAndNamesTheWorkspace(); testRenderThemesThemeIsRefused();
testAThemeLiveThroughALinkIsRefused(); testAThemeAnotherThemeLinksIntoIsRefused(); testDeletingALinkLeavesWhatItLeadsTo();
testDefaultCannotBeDeleted(); testItsOverridesAreSwitchedOffAndKeepTheirHistory();
testKilledBeforeTheMarkLeavesItIntact(); testKilledAfterTheMarkItIsGoneAndTheNextOperationFinishes();
testAVersionAJobIsReadingOutlivesTheDeleteAndTheNameIsFree();
// Delete with a version leased by another process → Duplicate (and, separately, Install) under the same name → release the lease →
// cleanup: the old version's folder is gone; the new theme has its card, renders, and its files are byte for byte as created
testADuplicateUnderADeletedNameSurvivesTheOldLeaseAndCleanup(); testAnInstallUnderADeletedNameDoesToo();
testADuplicateAfterAKilledDeleteSurvivesCleanup();
testAFolderThatComesBackIsAnOrdinaryTheme(); testChoosingItWhileItIsDeletedEndsWithOneRefused(); // both orders, real processes
// tenancy: testASuspendedWorkspaceIsWarnedAboutNotRefused(); testEveryWorkspacesOverridesAreSwitchedOff();
```

- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): delete a theme nobody uses`

### Task 17: API, terminal, admin and docs for Part 3

**Files:** Modify the Task 12 and Task 13 files and the Task 14 docs. Create `Console/{ThemeReplaceCommand,ThemeRestoreCommand,ThemeDeleteCommand}.php`, `admin/src/pages/appearance/components/ThemeActionDialog.vue`. Test: extend the Task 12 and 13 test files.

| Route | Body |
|---|---|
| `POST /themes/{name}/replace/review`, `POST /themes/{name}/replace` | `{upload}` / `{review, trust, live}` |
| `POST /themes/{name}/restore/review`, `POST /themes/{name}/restore` | — / `{review, live}` |
| `POST /themes/{name}/delete/review`, `DELETE /themes/{name}` | — / `{review}` |

- A token whose destination is not `{name}` is a 422. Every mutation answers a stale confirmation with the Task 12 409 shape. All of them need the theme-change permission.
- Commands: `render:theme:replace <name> <zip>`, `render:theme:restore <name>`, `render:theme:delete <name>`, each with `--yes`, and `--live` where the live site changes.
- Card menu: Replace… (opens the file picker for that card; the review's title is "Replace Aurora"), Restore previous (only with `has_previous`), Delete… (with Download first). A card with `hidden_folder` says: "Your own copy in themes/aurora/ is kept, but not used."

- [ ] **Step 1: Write the failing tests:** each route's success, refusals and permission; commands with and without `--live`; vitest for the three dialogs, the "Replace live theme" button and its workspace list, and the overridden files by workspace; e2e: replace the live theme, see the change, restore it.
- [ ] **Step 2:** Run. Expected: FAIL. **Step 3:** Implement. **Step 4:** Run all of Task 12's and 13's checks and the docs tests. Expected: PASS.
- [ ] **Step 5: Commit** `feat(themes): replace, restore and delete from the admin and the terminal`

**Checkpoint 3.** Full gates, admin gates, e2e, shard J timed, then one whole-change review by a fresh reviewer, given the spec, this plan and Review Focus. Stop and report.
