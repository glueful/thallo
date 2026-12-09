# Gradient Backgrounds Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give every element that offers Background an optional two-colour gradient — Fade to, an opacity per colour, a direction or custom angle, and two blend stops — drawn only through `style_element()`.

**Architecture:** Six new style paths in a `gradient` group, anchored to `colors.surface` (`StyleSchema::ANCHORED`), so capabilities offer them wherever Background is. Five of them take typed values and join `LITERAL_PATHS`, which also makes the template linter, custom availability and the built-in guard cover them. The compiler draws the gradient from one rule per direction class that reads registered, non-inheriting variables. The emitter decides once per element, after palette stripping, whether a gradient is active; if so, it writes the gradient classes and variables and drops Background Opacity's class.

**Tech Stack:** PHP 8.4, Twig, PHPUnit, Vue 3 + TypeScript + Nuxt UI (vitest), Playwright (`tools/runtime-browser`).

**Spec:** `docs/internal/superpowers/specs/2026-12-09-gradient-backgrounds-design.md` (approved at `56b2a822a`). It builds on `2026-12-09-custom-style-values-design.md` and `2026-12-09-custom-type-values-design.md`.

## Global Constraints

- **Paths, kinds and class stems:**

  | Path | Kinds | Stem | Units and bounds |
  |---|---|---|---|
  | `gradient.to` | token (`color` domain), reset | `gto` | |
  | `gradient.from_opacity` | literal, reset | `gfop` | `%` 0–100 |
  | `gradient.to_opacity` | literal, reset | `gtop` | `%` 0–100 |
  | `gradient.direction` | choice `down` `across` `diagonal` `radial`, literal, reset | `gdir` | `deg` 0–360 |
  | `gradient.from_stop` | literal, reset | `gfs` | `%` 0–100 |
  | `gradient.to_stop` | literal, reset | `gts` | `%` 0–100 |

- None of the six is responsive. All six are anchored to `colors.surface`, and they follow it in the property table.
- **Refusal names** (`LiteralValue::NAMES`): `from opacity`, `fade-to opacity`, `gradient angle`, `blend start`, `blend end`.
- **Variables and registrations**, all `inherits: false`:
  - `--t-gradient-to`: `syntax: '*'; inherits: false;`
  - `--t-custom-gfop`, `--t-custom-gtop`: `syntax: '<percentage>'; inherits: false; initial-value: 100%;`
  - `--t-custom-gfs`: `syntax: '<percentage>'; inherits: false; initial-value: 0%;`
  - `--t-custom-gts`: `syntax: '<percentage>'; inherits: false; initial-value: 100%;`
  - `--t-custom-gdir`: `syntax: '<angle>'; inherits: false; initial-value: 180deg;`
- **Angles:** `down` 180deg, `across` 90deg, `diagonal` 135deg. `radial` is `radial-gradient(circle, …)`.
- **From's fallback chain:** `var(--t-surface, var(--t-surface-default, transparent))`.
- **Brand colours:** `gradient.to` reads `--…-fill`, as Background does. It joins `StyleCompiler::BACKGROUND_PATHS`.
- **Refusal:** all six are refused on page styles, region frames and layout frames, with `custom values are for blocks`. `style_classes()` draws none of the six.
- **Stop order:** start ≤ end is checked only when one record supplies both stops. The error is at `….gradient.to_stop` and reads `must not be before the blend start`.
- **Versions:** `StyleSchema::VERSION` 25 → 26; `StyleCompiler::VERSION` 36 → 37.
- **Repo rules:**
  - Each CHANGELOG `[Unreleased]` bullet goes in the same commit as its change.
  - PHP: run `export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH` first.
  - Composer: use the scratchpad wrapper `$S/bin/composer`.
  - Git: use `/Library/Developer/CommandLineTools/usr/bin/git`.
  - Gates never run concurrently. Suites run attached, in shards.
  - phpcs is judged by its exit code.
  - Admin gate: `cd admin && pnpm type-check`. Run `npx oxfmt` on touched admin files only.
  - After any DB-backed run: `$S/bin/composer test:reset-db && $S/bin/composer test:migrate`.
  - After template or CSS changes, rebuild the runtime-browser fixtures (`DB_PGSQL_DATABASE=app_test APP_ENV=testing CACHE_DRIVER=array php scripts/build-<name>-fixtures`) and run `tools/runtime-browser`. Theme CSS changes move the pre-palette snapshot's theme hash (`tests/fixtures/palette/pre-palette-page.html`).
  - No commit trailers. Never push.
- **Commits:**
  - **Task 4** (theme resting fills) commits on its own. It is independent, and it changes Background Opacity on painted elements, which has its own changelog line.
  - **Tasks 1, 2, 3 and 5** are one feature commit, made in Task 6 once every check is green. Before that, the schema parity guard and the compiler pin are red.
  - **Task 7** (browser) commits separately.

## Review Focus

1. **Rule order against the brand colour stylesheet.** A brand colour as From loads `.t-bg-brand-N { background: … }` from the colours stylesheet, which comes after the settings artifact, and it would overwrite the gradient. Expected: the gradient still draws. The direction rules are re-emitted in `colorUtilities()`, as the opacity rules are. Tests: Task 2 (`testColorUtilitiesRepeatTheDirectionRules`) and Task 7 (case 1 uses two brand colours).
2. **Background Opacity on painted elements changes.** Once a card declares `--t-surface-default`, an opacity alone fades the card's own colour instead of doing nothing. Expected: a soft card at 50% shows its card colour at 50%. This is the documented opacity behaviour, and the changelog says so. Test: Task 7 case 16.
3. **A theme gradient on the same element.** The Hero's `--bg-gradient` variant paints `background`. Expected: a Fade to on that Hero replaces the theme's gradient, as a Background colour does. Test: Task 7 case 17.
4. **Save as style class.** Expected: a block's gradient moves into the class whole, and the block looks the same after the lift. Test: Task 5 `lifts a gradient whole`.
5. **A style class's crossed stops.** A class with start 80% and an end left to the block, plus a block end of 20%. Expected: the server accepts both records, the page draws a hard edge at 80%, and the inspector shows the note. Tests: Task 1 (`testStopOrderIsCheckedPerRecordOnly`), Task 7 case 13, Task 5 crossed-note spec.

---

### Task 1: Schema, units and validation

**Files:**
- Modify: `packages/thallo-contracts/src/Style/StyleSchema.php`, `packages/thallo-contracts/src/Style/LiteralValue.php`, `core/src/Content/Style/SettingsValidator.php`
- Regenerate: `packages/thallo-contracts/style-schema/v1.json`, `packages/thallo-contracts/style-schema/literal-units.json`
- Mirror: `admin/src/style/schema.ts`, `admin/src/style/capabilities.ts`
- Test: `tests/Unit/Contracts/StyleSchemaGradientTest.php` (new), `tests/Unit/Content/SettingsValidatorGradientTest.php` (new), `tests/Unit/Contracts/StyleSchemaTest.php` (version 26)

**Interfaces:**
- Produces:
  - `StyleSchema::GRADIENT_PATHS: list<string>`, holding the six paths in table order.
  - Five of them in `LITERAL_PATHS`.
  - `ANCHORED` entries mapping each of the six to `colors.surface`.
  - `literalUnits()` families `percent` (`%` 0–100) and `angle` (`deg` 0–360).

- [ ] **Step 1: Write the failing schema tests** in `StyleSchemaGradientTest`.
  - `testGradientPathsAreAnchoredToBackground`:
    - `StyleCapabilities::fromDeclaration(['colors'])->paths()` contains all six, right after `colors.surface`.
    - `fromDeclaration(['gradient'])->paths()` is `[]`, because a companion is nothing alone.
  - `testGradientKindsAndUnits`:
    - `property('gradient.to')->tokenDomain === 'color'`.
    - `gradient.direction` has choices `['down','across','diagonal','radial']` and accepts `Literal`.
    - `literalUnits('gradient.direction') === ['deg' => ['min' => 0.0, 'max' => 360.0]]`.
    - Each opacity and stop path has `['%' => ['min' => 0.0, 'max' => 100.0]]`.
    - No gradient path is responsive.
- [ ] **Step 2: Write the failing validator tests** in `SettingsValidatorGradientTest`.
  - `testABlockTakesAWholeGradient`: `literals: true` with
    - `colors.surface` token `color.brand-1`;
    - `gradient.to` token `color.transparent`;
    - from opacity `30 %`;
    - direction literal `135 deg`;
    - stops `20 %` and `70 %`.

    Expected: no errors, and the value is kept as given.
  - `testFramesRefuseEveryGradientPath`: `literals: false`, with only `gradient.to` (token) plus `gradient.direction` (choice `down`). Both keys error with `custom values are for blocks`.
  - `testStopOrderIsCheckedPerRecordOnly`:
    - `{from_stop: 80%, to_stop: 20%}` errors at `settings.style.gradient.to_stop` with `must not be before the blend start`.
    - `{from_stop: 80%}` alone is accepted.
    - `{to_stop: 20%}` alone is accepted.
  - `testGradientRefusalsNameTheSetting`:
    - `gradient.from_opacity` of `150 %` is refused with a message naming `from opacity`.
    - `gradient.direction` of `90 %` is refused with `takes one of: deg`.
- [ ] **Step 3: Run them.**

  Run: `vendor/bin/phpunit tests/Unit/Contracts/StyleSchemaGradientTest.php tests/Unit/Content/SettingsValidatorGradientTest.php`

  Expected: FAIL, with unknown style property `gradient.to`.
- [ ] **Step 4: Implement the schema.** In `StyleSchema::properties()`, add the six definitions after the backdrop pair, in the table order above, all in group `gradient`:
  - `gradient.to` with `$token` and domain `color`;
  - the four `%` paths with kinds `[ValueKind::Reset]` and no choices (the `LITERAL_PATHS` loop adds `Literal`);
  - `gradient.direction` with `$choice` and the four choices.

  Then add `GRADIENT_PATHS`, the five literal paths, the `ANCHORED` entries, the two unit families and the `literalUnits()` arms. Bump `VERSION` to 26.
- [ ] **Step 5: Implement the refusal names** in `LiteralValue::NAMES` (Global Constraints).
- [ ] **Step 6: Implement the validator** in `SettingsValidator::validateStyle()`.
  - Before validating a value: when `!$this->literals` and the path is in `GRADIENT_PATHS`, set the error `custom values are for blocks` and `continue`.
  - After the loop: when `$clean` holds both stops as literals and from > to, set the stop-order error and remove `gradient.to_stop` from `$clean`.
- [ ] **Step 7: Regenerate the two snapshots, and mirror the admin.**
  - In `admin/src/style/schema.ts`, add the six rows, `PERCENT` and `ANGLE` units, and their `LITERAL_UNITS` entries.
  - In `capabilities.ts`, add the six `ANCHORED` entries.
  - Update `StyleSchemaTest` to version 26.
- [ ] **Step 8: Run the tests.**
  - Unit `Contracts`, unit `Content`, and `cd admin && npx vitest run src/__tests__/style-schema-parity.spec.ts`.
  - Expected: PASS. The compiler pin test stays red until Task 2.

### Task 2: Compiler

**Files:**
- Modify: `packages/thallo-render/src/Style/ClassNames.php`, `packages/thallo-render/src/Style/StyleCompiler.php`
- Re-pin: `tests/fixtures/style/compiled-default-artifact.json`
- Test: `tests/Unit/Render/StyleCompilerGradientTest.php` (new)

**Interfaces:**
- Consumes: Task 1's paths and units.
- Produces:
  - Classes `t-gto-<token>`, `t-gdir-{down,across,diagonal,radial,custom}`, `t-gdir-reset`.
  - `StyleCompiler::customVariable()` for the five literal paths, for example `--t-custom-gdir`.

- [ ] **Step 1: Write the failing tests** in `StyleCompilerGradientTest`, each asserting `assertStringContainsString` on `StyleCompiler::compile($vocabulary)`.
  - `testRegistrations`: the six `@property` lines, exactly as in Global Constraints.
  - `testFadeToNamesItsColour`: `.t-gto-color-accent { --t-gradient-to: var(--t-color-accent); }`.
  - `testDirectionRulesDrawTheGradient`:
    - `.t-gdir-down` declares `background: linear-gradient(180deg, color-mix(in srgb, var(--t-surface, var(--t-surface-default, transparent)) var(--t-custom-gfop), transparent) var(--t-custom-gfs), color-mix(in srgb, var(--t-gradient-to) var(--t-custom-gtop), transparent) var(--t-custom-gts));`
    - `across` uses `90deg`; `diagonal` uses `135deg`.
    - `radial` uses `radial-gradient(circle, …)`.
    - `.t-gdir-custom` uses `linear-gradient(var(--t-custom-gdir), …)`.
  - `testDirectionRulesFollowTheBackgroundRules`: the offset of `.t-gdir-down {` is greater than the offset of the last `.t-bgo-` rule.
  - `testNoBreakpointGradientRules`: there is no `md\:t-gdir` and no `md\:t-gto`.
  - `testColorUtilitiesRepeatTheDirectionRules`:
    - `StyleCompiler::colorUtilities(['brand-1'])` contains `.t-gto-color-brand-1 { --t-gradient-to: var(--t-color-brand-1-fill); }`;
    - it contains the five `.t-gdir-` rules, after every `.t-bg-` rule in it.
  - `testVersionIs37`.
- [ ] **Step 2: Run them.**

  Run: `vendor/bin/phpunit tests/Unit/Render/StyleCompilerGradientTest.php`

  Expected: FAIL.
- [ ] **Step 3: Implement.**
  - Add the six `ClassNames::STEMS` entries.
  - Add `gradient.to` to `BACKGROUND_PATHS`.
  - `declarations('gradient.to', $v)` returns `--t-gradient-to: var(<colourVariable>);`.
  - Add a `private static function gradientDrawRules(): string` that writes the five direction rules. Call it from `rules('base')` in place of the generic choice and custom rules for `gradient.direction`. Call it again at the end of `colorUtilities()`.
  - The four `%` paths write no class rules at all: they are variables only. In `rules()`, skip them when writing classes.
  - The reset classes of all six are empty (add them to `EMPTY_RESET`).
  - `customRegistration()` arms for the five literal paths.
  - Register `--t-gradient-to` beside the surface variables.
  - Bump `VERSION` to 37 with a history line.
- [ ] **Step 4: Re-pin the fixture** with the new sha. Then run unit `Render`.

  Expected: PASS.

### Task 3: Emitter and gating

**Files:**
- Modify: `packages/thallo-render/src/Style/BlockStyleEmitter.php`
- Test:
  - `tests/Unit/Render/BlockStyleEmitterGradientTest.php` (new)
  - `tests/Integration/Http/GradientRoundTripTest.php` (new; the pattern of `CustomTypeValueRoundTripTest`)
  - `tests/Integration/Content/Palette/GradientBrandColourTest.php` (new)

**Interfaces:**
- Consumes: Task 1's `GRADIENT_PATHS`, and Task 2's class names and variables.
- Produces: `ElementStyle` classes in this order: `t-gto-<token>`, then `t-gdir-<choice|custom>`. Its variables are the five `--t-custom-g*` that resolve to a literal.

- [ ] **Step 1: Write the failing emitter tests** in `BlockStyleEmitterGradientTest`, calling `elementFor()` unless noted.
  - `testAnActiveGradientDrawsItsClassesAndVariables`:
    - Input: `gradient.to` `color.accent`, direction literal `45 deg`, `from_opacity` `30 %`.
    - Expected classes include `t-gto-color-accent` and `t-gdir-custom`.
    - Expected variables: `--t-custom-gdir: 45deg`, `--t-custom-gfop: 30%`.
  - `testNoDirectionDrawsDown`: Fade to only gives `t-gdir-down`.
  - `testWithoutFadeToNothingDraws`: direction, stops and opacities set with no Fade to give no `t-gdir-*` or `t-gto-*` class, and no `--t-custom-g*` variable.
  - `testStyleClassesDrawsNoGradient`: `classesFor()`, given Fade to plus choice `down`, has no `t-gto-` and no `t-gdir-` class.
  - `testGradientSuppressesBackgroundOpacity`:
    - With `colors.surface_opacity` `50` plus Fade to: no `t-bgo-50`.
    - Without Fade to: `t-bgo-50` is present.
  - `testClearInheritsAndNoneResets`:
    - A class supplies Fade to `color.accent` and direction `radial`.
    - The block has no `gradient.to`: classes include `t-gto-color-accent` and `t-gdir-radial`.
    - The block has `gradient.to` `{type: reset}`: there's no gradient class.
    - The block has a reset on all six: there's no gradient class, and the block's own `colors.surface` class remains.
  - `testCompositionIsPerSetting`: class direction `radial` plus block Fade to `color.brand-2` gives `t-gto-color-brand-2` and `t-gdir-radial`.
  - `testAnUnavailableFadeToFallsThrough`. The palette has brand-1 unconfigured.
    - Block Fade to `color.brand-1`, class Fade to `color.accent`: gives `t-gto-color-accent`.
    - With no class: no gradient, and the block's `t-bgo-50` is present again.
  - `testAnUnavailableFromKeepsTheGradient`: block `colors.surface` `color.brand-1` (unconfigured) plus Fade to `color.accent`. Gives no `t-bg-` class, and `t-gto-color-accent` plus `t-gdir-down` are present.
- [ ] **Step 2: Write the failing integration tests.**
  - `GradientRoundTripTest::testAGradientSavesReloadsAndRenders`:
    - Save a `rich_text` block's style through `EntryController::saveDraft`.
    - Reload it with `getDraft`. The stored record equals what was sent (compare with `ksort`).
    - Render the block. The output contains `t-gto-color-accent t-gdir-custom` and `style="--t-custom-gdir:45deg"`.
  - `GradientRoundTripTest::testAPageStyleRefusesAGradient`: saving a page style with Fade to plus direction `down` gives 422, with both keys in `error.details`.
  - `GradientBrandColourTest`, two tests:
    - `testUsageCountsFadeTo`: brand usage for an entry whose only use is `gradient.to` reports it.
    - `testReplaceRewritesFadeTo`: Replace brand-2 → brand-3 rewrites `settings.style.gradient.to`.

    Follow the existing brand usage/Replace tests in `tests/Integration/Content/Palette` for setup.
- [ ] **Step 3: Run them.**

  Expected: emitter tests FAIL. `GradientBrandColourTest` is expected to PASS already, because `ColorTokenWalker` is generic. Record that in the ledger as a ruling, and prove the test can fail by making the walker skip `gradient.` locations.
- [ ] **Step 4: Implement in `BlockStyleEmitter::emit()`.**
  1. Before the per-path loop, when `$literals` is true, compute the gradient once:
     - strip `gradient.to` through `PaletteAvailability::strip` on the instance and every class record;
     - strip the five literal paths through `LiteralAvailability::strip(…, true)`;
     - resolve every gradient path with the resolver.
  2. It is active when `gradient.to`'s base resolution carries a token value.
  3. In the loop, skip every path in `GRADIENT_PATHS`. Also skip `colors.surface_opacity` when the gradient is active.
  4. After the loop, when active, append:
     - `t-gto-<token>`;
     - the direction class: the resolved choice, `custom` for a literal (with `--t-custom-gdir`), else `down`;
     - a variable for each of the four `%` paths whose resolution is a literal.

  Put this in one private method, `gradient(array $instance, array $classDefinitions, ?Palette $palette): ?array{classes: list<string>, variables: array<string,string>}`.
  Also make `TemplateLinter::holdsCustomPath()` intersect `[...LITERAL_PATHS, ...GRADIENT_PATHS]`, so even a target offered only `gradient.to` counts as needing `style_element()`. Add the case `testFadeToAloneNeedsStyleElement` to the linter's existing unit test file.
- [ ] **Step 5: Run the tests.**
  - Unit `Render`, the two integration tests, and `tests/Integration/Render/BuiltInTemplatesCustomTargetsTest.php`.
  - Expected: PASS. The built-in guard stays green: every built-in target with Background is already drawn through `style_element()`. This was checked while planning.

### Task 4: Theme resting fills (own commit)

**Files:**
- Modify:
  - `packages/thallo-render/themes/default/assets/blocks.css`, `navigation.css`, `docs.css`
  - `packages/thallo-commerce/assets/shop.css` (only if the test flags a rule there)
  - `packages/thallo-render/docs/THEMING.md`, `CHANGELOG.md`
- Update: `tests/fixtures/palette/pre-palette-page.html` (theme hash)
- Test: `tests/Unit/Render/ThemeRestingFillTest.php` (new)

- [ ] **Step 1: Write the failing test**, `ThemeRestingFillTest::testEveryRestingFillIsDeclared`.
  - For each of the four stylesheets, parse each rule (selector and body). Take rules whose selector has no `:hover`, `:focus`, `[data-thallo-hover]`, `::` or `:active`, and whose body declares `background:` or `background-color:` with a value other than `transparent`, `none` or `inherit`.
  - Assert the body also declares `--t-surface-default:` with the same value.
  - Collect the failures as `file:line selector` and assert the list is `[]`.
- [ ] **Step 2: Run it.**

  Expected: FAIL, listing the card variants (`blocks.css` near line 1354), the button variants (near line 709) and others.
- [ ] **Step 3: Implement.** Add `--t-surface-default: <same value>;` to each flagged rule.
  - If a flagged rule is not a fill a block could take Background on (for example a decorative pseudo-surface), it still gets the declaration. That's harmless, because the variable does not inherit.
- [ ] **Step 4: Document the variable in `THEMING.md`.** It is the resting fill a gradient or Background Opacity starts from; an element without it starts from transparent.
- [ ] **Step 5: Add a CHANGELOG `### Changed` bullet:** "Background opacity on a card or button now fades its own colour, as it does on the header and footer."
- [ ] **Step 6: Update the snapshot hash, rebuild the fixtures, and run the tests.**
  - Update the pre-palette snapshot hash.
  - Rebuild all runtime-browser fixtures, and run the runtime-browser suite plus Integration `Render`.
  - Expected: PASS. Then commit: `fix(theme): built-in fills name themselves for opacity and gradients`.

### Task 5: Inspector

**Files:**
- Create: `admin/src/style/gradient.ts`, `admin/src/editor/inspector/controls/GradientField.vue`
- Modify: `admin/src/editor/inspector/StyleTab.vue`
- Test: `admin/src/__tests__/gradient-state.spec.ts`, `admin/src/__tests__/gradient-field.spec.ts`, `admin/src/__tests__/style-lift.spec.ts`

**Interfaces:**
- Consumes: Task 1's admin schema rows; `resolve()` from `@/style/resolver`; `customAvailability()`; and the palette's `slots[`brand-N`]` state (as `TokenScaleControl` reads it).
- Produces: `gradientState(style, classes, palette): GradientState`, which returns:
  - `{active: boolean`
  - `to: string | null`
  - `stops: {start: number, end: number, startSource: 'own'|'class'|'default', endSource: …}`
  - `crossed: boolean}`

- [ ] **Step 1: Write the failing `gradient-state.spec.ts` cases.**
  - Inactive without Fade to.
  - Active with a class's Fade to, and inactive after the block's `reset`.
  - A Fade to with an unconfigured brand slot falls through to the class's Fade to.
  - Class start 80 plus block end 20 gives `crossed: true`, with start 80 from `class` and end 20 from `own`.
- [ ] **Step 2: Write the failing `gradient-field.spec.ts` cases** (mount `StyleTab` with a block type whose `custom_targets` includes `root`).
  - **Opacity row:** the `colors.surface_opacity` row is absent while the gradient is active, and present when it is not.
  - **Background label:** the `colors.surface` label reads **From** while active, and **Background** otherwise.
  - **None:** choosing Fade to → **None** emits `set('gradient.to', null, {type: 'reset'})`. The field's ✕ emits `set('gradient.to', null, null)`.
  - **Group Reset:** emits `{type: 'reset'}` for all six paths.
  - **Crossed stops:** show the note `Drawn at 80% — before the start`.
  - **Hover note:** under Hover, the Background row shows `Shows this flat colour instead of the gradient`.
  - **Older template:** the block type has `custom_unsupported: ['root']`, so the group is disabled with `CUSTOM_NEEDS_TEMPLATE`.
  - **Region context:** the group is absent.
- [ ] **Step 3: Add the lift case to `style-lift.spec.ts`,** `lifts a gradient whole`: the six declarations lift as given, and `liftPreservesAppearance` is true.
- [ ] **Step 4: Run them.**

  Expected: FAIL.
- [ ] **Step 5: Implement.**
  - **`gradient.ts`:** a pure function over `resolve()`.
  - **`GradientField.vue`** holds:
    - the Fade to colour picker (reuse `TokenScaleControl` with domain `color`, plus a **None** entry and a ✕ clear);
    - a `USlider` from 0 to 100 for each opacity;
    - `IconChoiceControl` for the four directions, plus a Custom angle input through `CustomEntry` with `deg`;
    - a two-handle `USlider` over a strip that previews the gradient on a checkerboard;
    - the crossed-stop note, and a group Reset button.

    All six are non-responsive, so every emit uses breakpoint `null`.
  - **`StyleTab.vue`:**
    - Add an item kind `gradient` to the `colors` section, collecting the six rows (built as the `box` item is).
    - Hide `colors.surface_opacity` and relabel `colors.surface` while `gradientState(...).active`.
    - Pass the hover note to `hover.colors.surface` while active.

  Keyboard behaviour: arrow keys step 1, and Shift steps 10 (`USlider` `step`).
- [ ] **Step 6: Run the checks.**

  Run: `cd admin && npx vitest run && pnpm type-check`, then `npx oxfmt` on the touched files.

  Expected: all green.

### Task 6: Docs, changelog, the feature commit

- [ ] **Step 1: Write the docs.**
  - `docs/reference/05-style-settings.md`:
    - six rows in the settings table, and the count updated;
    - a "Gradients" section: stored shape, units, drawing rule, refusal, clear and reset, the hover swap.
  - `docs/concepts/03-design-view.md`: a paragraph on Fade to, blend and the opacities, and where they're refused.
  - `CHANGELOG.md` `### Added` bullet: "Gradient backgrounds".
- [ ] **Step 2: Run the gates, attached, one at a time.**
  - Unit, Integration `Render`, `Content`, `Commerce`, `Http`.
  - phpcs on the touched PHP (exit 0).
  - Admin vitest and type-check.
  - Reset the test DB.
- [ ] **Step 3: Commit Tasks 1, 2, 3, 5 and 6 together:** `feat(style): gradient backgrounds`.

### Task 7: Browser acceptance

**Files:**
- Create: `scripts/build-gradient-fixtures`, `tools/runtime-browser/tests/gradient.spec.js`
- Modify: `.github/workflows/runtime-browser.yml` (both path lists and a build step, as for `build-custom-values-fixtures`)

- [ ] **Step 1: Write the builder.** Model it on `scripts/build-custom-values-fixtures`, with a rollback transaction and `PROOF_CONTEXT_CSS` for a patterned page background.
  - Configure brand-1 Bronze `#735b3d` and brand-2 Noir `#11100f`.
  - Write `public.html`, `stage.html` and `older.html` (a block type whose template draws through `style_classes()`), with one block per case below, each with a fixed id.
- [ ] **Step 2: Write `gradient.spec.js`, one test per case.** Read computed `background-image` and sample colours with a canvas of the element's screenshot.
  1. Bronze → Noir, Down: the top pixel is ≈ `#735b3d`, the bottom ≈ `#11100f`.
  2. Fade to Transparent, From at 30%: the page pattern shows through the whole height.
  3. Stops 40/40: the colour changes within 2px at 40% of the height.
  4. Custom 45°: the computed `background-image` starts `linear-gradient(45deg`. Radial: it starts `radial-gradient(circle`.
  5. A nested block inside a gradient block: its `background-image` is `none`.
  6. Dark mode (`page.emulateMedia({colorScheme: 'dark'})`): the Surface stop changes, and the Bronze stop doesn't.
  7. A class gradient on two blocks; the second block's own Fade to wins on it alone.
  8. `older.html`: no gradient.
  9. Hover Background: on pointer hover, keyboard focus and `[data-thallo-hover]`, `background-image` is `none` and the colour is the hover colour.
  10. No From: a soft card starts at its card colour, a solid button at its button colour, and a plain section is transparent at the top.
  11. Covered in PHP (Task 3); there's no browser case.
  12. Clear versus None over a class gradient.
  13. Class start 80% plus block end 20%: a hard edge at 80%.
  14. A removed brand Fade to falls through to the class's.
  15. Background Opacity 50% saved: the gradient is unaffected, and with the gradient off the 50% returns.
  16. A soft card with only Background Opacity 50%: its card colour at 50% (Review Focus 2).
  17. A Hero with the `gradient` background variant plus a Fade to draws ours (Review Focus 3).
  18. The stage: swapping Fade to via a fragment patches without a reload. Model it on `custom-values.spec.js`'s stage test.
- [ ] **Step 3: Run the negative control.**
  - Remove `gradientDrawRules()` from `colorUtilities()`, rebuild, and expect case 1 to fail.
  - Revert, and confirm `git diff` is empty on `StyleCompiler.php`.
- [ ] **Step 4: Rebuild all fixture builders and run the full runtime-browser suite.** Then commit: `test(browser): gradient backgrounds in Chromium`.

### Task 8: Whole-change verification

- [ ] Run every PHP shard attached: Unit and Integration `Render`, `Content`, `Commerce`, `Http`, `Settings`. Run phpcs (exit 0), admin vitest and type-check.
- [ ] Rebuild the admin e2e fixtures (`build-builder-proof-fixtures`, `CACHE_DRIVER=array`). Run the inspector e2e specs that touch the Style tab's colours.
- [ ] Reset the test DB. Then run the independent final review with this plan's Review Focus.
