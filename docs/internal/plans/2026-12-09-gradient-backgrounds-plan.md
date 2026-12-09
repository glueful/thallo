# Gradient Backgrounds Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give every element that offers Background an optional two-colour gradient — Fade to, an opacity per colour, a direction or custom angle, and two blend stops — drawn only through `style_element()`.

**Architecture:** Six new style paths in a `gradient` group, anchored to `colors.surface` (`StyleSchema::ANCHORED`), so capabilities offer them wherever Background is. Five of them take typed values and join `LITERAL_PATHS`, which also makes the template linter, custom availability and the built-in guard cover them. The compiler draws the gradient from one rule per direction class that reads registered, non-inheriting variables. The emitter resolves each style source's gradient settings (within the target's capabilities, after palette stripping) and hands them back unrendered; `style_element()` combines every source's settings on the element, then decides once whether a gradient is active, which direction it draws, and whether Background Opacity's class is dropped.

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
  - **Task 0** (theme resting fills) runs first, on a clean tree, and commits on its own with its snapshot hash and changelog line. It is independent, and it changes Background Opacity on painted elements.
  - **Tasks 1–5** are one feature commit, made in Task 5 once every check is green. Before that, the schema parity guard and the compiler pin are red.
  - **Task 6** (browser) commits separately.

## Review Focus

1. **Rule order against the brand colour stylesheet.** A brand colour as From loads `.t-bg-brand-N { background: … }` from the colours stylesheet, which comes after the settings artifact, and it would overwrite the gradient. Expected: the gradient still draws. The direction rules are re-emitted in `colorUtilities()`, as the opacity rules are. Tests: Task 2 (`testColorUtilitiesRepeatTheDirectionRules`) and Task 6 (case 1 uses two brand colours).
2. **Background Opacity on painted elements changes.** Once a card declares `--t-surface-default`, an opacity alone fades the card's own colour instead of doing nothing. Expected: a soft card at 50% shows its card colour at 50%. This is the documented opacity behaviour, and the changelog says so. Test: Task 0 Step 5 (soft, ghost and Hero cases).
3. **A theme gradient on the same element.** The Hero's `--bg-gradient` variant paints `background`. Expected: a Fade to on that Hero replaces the theme's gradient, as a Background colour does. Test: Task 6 case 17.
4. **Save as style class.** Expected: a block's gradient moves into the class whole, and the block looks the same after the lift. Test: Task 4 `lifts a gradient whole`.
5. **Several sources on one element.** Navigation draws `item` less `current`, plus `current`. Expected: per setting, the highest source that states it wins; activity, direction and opacity suppression are decided once for the element. Tests: Task 3 `GradientCompositionTest`.
6. **Editing crossed stops.** A two-handle slider returns both values. Expected: moving the block's own end from 20% to 30% writes only `gradient.to_stop`; the inherited 80% start stays inherited, and the save is accepted. Test: Task 4 `edits one handle only`, plus its save-and-reload integration case.
7. **A style class's crossed stops.** A class with start 80% and an end left to the block, plus a block end of 20%. Expected: the server accepts both records, the page draws a hard edge at 80%, and the inspector shows the note. Tests: Task 1 (`testStopOrderIsCheckedPerRecordOnly`), Task 6 case 13, Task 4 crossed-note spec.

---

### Task 0: Theme resting fills (first, own commit)

Runs before Task 1, on a clean tree, so its commit is checked alone.

**Files:**
- Modify:
  - `packages/thallo-render/themes/default/assets/blocks.css`, `navigation.css`, `docs.css`
  - `packages/thallo-commerce/assets/shop.css` (only if the test flags a rule there)
  - `packages/thallo-render/docs/THEMING.md`, `CHANGELOG.md`
- Update: `tests/fixtures/palette/pre-palette-page.html` (theme hash)
- Test: `tests/Unit/Render/ThemeRestingFillTest.php` (new); browser cases in `tools/runtime-browser/tests/resting-fill.spec.js` (new) with fixtures added to `scripts/build-custom-values-fixtures`

`--t-surface-default` must always be a **colour**: `color-mix()` cannot take an image or gradient.

- [ ] **Step 1: Audit and write the table into the test.** List every resting rule (no `:hover`, `:focus`, `[data-thallo-hover]`, `::`, `:active` in its selector) in the four stylesheets that declares `background`/`background-color`. Classify each:
  - **Colour fill** (`var(--surface)`, `color-mix(...)`, `var(--ink)`, …): declares `--t-surface-default` with the same value.
  - **Image or gradient fill**: declares `--t-surface-default` with an explicit colour fallback. The Hero's `--bg-gradient` uses its top stop, `color-mix(in srgb, var(--hero-gradient, var(--accent)) var(--hero-gradient-strength, 9%), var(--bg))`.
  - **Transparent/none on an element whose base rule declares a default** (card `--variant-ghost`, `--variant-naked`, Hero `--bg-none`): declares `--t-surface-default: transparent`, so the base card's `var(--bg)` doesn't survive.
  - **Decorative** (a scrim, a pseudo-element, a rule no style target lands on): exempt, listed by selector in the test's allowlist with a one-line reason.
- [ ] **Step 2: Write the failing test** `ThemeRestingFillTest`:
  - `testEveryColourFillNamesItself`: each colour fill declares `--t-surface-default` equal to its `background` value.
  - `testImageFillsNameAColour`: each image/gradient fill declares `--t-surface-default` whose value contains no `gradient(` and no `url(`.
  - `testTransparentVariantsClearTheDefault`: each transparent/none rule whose element's base rule declares the variable declares `--t-surface-default: transparent`.
  - `testTheAllowlistIsCurrent`: every allowlisted selector still exists.
- [ ] **Step 3: Run it.** Expected: FAIL, listing the card and button variants, the base card, the Hero variants and others.
- [ ] **Step 4: Implement** per the table.
- [ ] **Step 5: Write the browser cases** in `resting-fill.spec.js` (fixtures in `build-custom-values-fixtures`): a soft card at Background Opacity 50% shows `var(--surface)` at 50%; a ghost card at 50% stays transparent (computed background alpha 0); a Hero with the gradient background at 50% shows its top-stop colour at 50%, not transparent. Run them: they pass on the new CSS, and the ghost and soft cases fail with the Step 4 change reverted.
- [ ] **Step 6: Document** the variable in `THEMING.md`: the colour a gradient or Background Opacity starts from; always a colour, never an image; a transparent variant clears it; an element without it starts from transparent.
- [ ] **Step 7: CHANGELOG `### Changed`:** "Background opacity on a card, button or hero now fades its own colour, as it does on the header and footer."
- [ ] **Step 8: Verify and commit.** Update the pre-palette snapshot hash, rebuild all runtime-browser fixtures, run the runtime-browser suite, unit `Render` and Integration `Render`. Expected: PASS on a tree with nothing else changed (`git status` shows only this task's files). Commit: `fix(theme): built-in fills name their colour for opacity and gradients`.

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
  - Classes `ClassNames::for('gradient.to', <token>)` (`color.accent` → `t-gto-accent`), `t-gdir-{down,across,diagonal,radial,custom}`, `t-gdir-reset`.
  - `StyleCompiler::customVariable()` for the five literal paths, for example `--t-custom-gdir`.

- [ ] **Step 1: Write the failing tests** in `StyleCompilerGradientTest`, each asserting `assertStringContainsString` on `StyleCompiler::compile($vocabulary)`.
  - `testRegistrations`: the six `@property` lines, exactly as in Global Constraints.
  - `testFadeToNamesItsColour`: `.t-gto-accent { --t-gradient-to: var(--t-color-accent); }`.
  - `testDirectionRulesDrawTheGradient`:
    - `.t-gdir-down` declares `background: linear-gradient(180deg, color-mix(in srgb, var(--t-surface, var(--t-surface-default, transparent)) var(--t-custom-gfop), transparent) var(--t-custom-gfs), color-mix(in srgb, var(--t-gradient-to) var(--t-custom-gtop), transparent) var(--t-custom-gts));`
    - `across` uses `90deg`; `diagonal` uses `135deg`.
    - `radial` uses `radial-gradient(circle, …)`.
    - `.t-gdir-custom` uses `linear-gradient(var(--t-custom-gdir), …)`.
  - `testDirectionRulesFollowTheBackgroundRules`: the offset of `.t-gdir-down {` is greater than the offset of the last `.t-bgo-` rule.
  - `testNoBreakpointGradientRules`: there is no `md\:t-gdir` and no `md\:t-gto`.
  - `testColorUtilitiesRepeatTheDirectionRules`:
    - `StyleCompiler::colorUtilities(['brand-1'])` contains `.t-gto-brand-1 { --t-gradient-to: var(--t-color-brand-1-fill); }`;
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

### Task 3: Emitter, element composition and gating

**Files:**
- Create: `packages/thallo-render/src/Style/GradientComposer.php`
- Modify: `packages/thallo-render/src/Style/BlockStyleEmitter.php`, `packages/thallo-render/src/Style/ElementStyle.php`, `packages/thallo-render/src/RenderContextExtension.php` (`styleElement`, `ownElement`, `parentElement`), `packages/thallo-render/src/Templates/TemplateLinter.php`
- Test:
  - `tests/Unit/Render/BlockStyleEmitterGradientTest.php` (new)
  - `tests/Unit/Render/GradientComposerTest.php` (new)
  - `tests/Integration/Render/GradientCompositionTest.php` (new; renders real templates)
  - `tests/Integration/Http/GradientRoundTripTest.php` (new; the pattern of `CustomTypeValueRoundTripTest`)
  - `tests/Integration/Content/Palette/GradientBrandColourTest.php` (new)

**Interfaces:**
- Consumes: Task 1's `GRADIENT_PATHS`; Task 2's class names and variables.
- Produces:
  - `ElementStyle` gains two fields, both defaulting to empty:
    - `gradient: array<string, array<string,mixed>|null>` — per gradient path this source states, its resolved value, or `null` for a reset. A path the source says nothing about is absent.
    - `opacityClasses: list<string>` — the Background Opacity classes among `classes`.
  - `GradientComposer::compose(list<ElementStyle> $sources): ElementStyle` — `$sources` lowest first. Combines `gradient` per path (the last source that states a path wins, reset included). When the combined `gradient.to` is a value: returns the sources' classes less every `opacityClasses` entry, plus `t-gto-<name>` and the direction class (choice; `custom` with `--t-custom-gdir`; else `down`), plus the four `%` variables that are literals. Otherwise returns the sources' classes and variables untouched.

- [ ] **Step 1: Write the failing emitter tests** in `BlockStyleEmitterGradientTest`, calling `elementFor()` unless noted. The emitter renders no gradient classes itself; these assert its `gradient` and `opacityClasses` output.
  - `testASourceReportsItsGradientSettings`: Fade to `color.accent`, direction literal `45 deg`, `from_opacity` `30 %` → `gradient` is exactly those three paths with their values; no `t-gto-`/`t-gdir-` class and no `--t-custom-g*` variable in `classes`/`variables`.
  - `testAResetIsReported`: block `gradient.to` `{type: reset}` over a class Fade to → `gradient['gradient.to'] === null`.
  - `testCompositionIsPerSettingWithinOneSource`: class direction `radial` plus block Fade to `color.brand-2` → both paths reported.
  - `testAnUnavailableFadeToFallsThroughToALowerLayer`: brand-1 unconfigured; block Fade to `color.brand-1`, class Fade to `color.accent` → `gradient.to` reports `color.accent`. With no class → `gradient.to` absent.
  - `testOnlyTheTargetsCapabilitiesResolve`: a multi-target type (root offers `colors`, `title` offers only typography). Block root and a style class both set Fade to. `elementFor(..., 'title')` reports an empty `gradient`; `elementFor(..., 'root')` reports it.
  - `testStyleClassesReportsNothing`: `classesFor()` with Fade to plus direction `down` has no gradient class and is unaffected otherwise.
  - `testOpacityClassesAreMarked`: `colors.surface_opacity` `50` → `opacityClasses === ['t-bgo-50']`, and `t-bgo-50` is in `classes`.
- [ ] **Step 2: Write the failing composer tests** in `GradientComposerTest`, on hand-built `ElementStyle`s.
  - `testOneSourceDraws`: `{to: accent, direction: 45deg}` → `t-gto-accent`, `t-gdir-custom`, `--t-custom-gdir: 45deg`.
  - `testNoDirectionDrawsDown`.
  - `testWithoutFadeToNothingDraws`: direction, stops and opacities, no Fade to → classes and variables unchanged, `t-bgo-50` kept.
  - `testActiveDropsOpacityFromEverySource`: a lower source's `t-bgo-50` is removed when a higher source's Fade to activates.
  - `testHigherSourceOverridesOnlyWhatItStates`: lower `{to: accent, direction: radial}`, higher `{to: brand-2}` → `t-gto-brand-2`, `t-gdir-radial`.
  - `testHigherSourceResetTurnsItOff`: lower `{to: accent, direction: radial}`, higher `{to: null}` → no gradient class, the lower's `t-bgo-50` kept.
  - `testHigherSourceUnavailableColourFallsThrough`: higher reports nothing for `to` (its brand was stripped) → the lower's `t-gto-accent` with `radial`.
- [ ] **Step 3: Write the failing integration tests.**
  - `GradientCompositionTest` renders the navigation block with an active item whose `item` part has Fade to `color.accent` plus direction `radial`, and whose `current` part has:
    - Fade to `color.brand-2` → the active link carries `t-gto-brand-2 t-gdir-radial` once each, and no `t-gdir-down`;
    - `gradient.to` reset → the active link carries no `t-gto-`/`t-gdir-` class;
    - Fade to `color.brand-1` with brand-1 unconfigured → `t-gto-accent t-gdir-radial`.
  - `GradientCompositionTest::testAStyleClassGradientStaysOnTheRoot`: a block type with a root and a title target, only root offering Background; a style class with Fade to on the block → root carries `t-gto-`, the title element doesn't.
  - `GradientRoundTripTest::testAGradientSavesReloadsAndRenders`: save a `rich_text` block's style through `EntryController::saveDraft`, reload with `getDraft` (record equals what was sent, compared with `ksort`), render: `t-gto-accent t-gdir-custom` and `style="--t-custom-gdir:45deg"`.
  - `GradientRoundTripTest::testAPageStyleRefusesAGradient`: a page style with Fade to plus direction `down` → 422 with both keys in `error.details`.
  - `GradientBrandColourTest::testUsageCountsFadeTo` and `testReplaceRewritesFadeTo` (brand-2 → brand-3 rewrites `settings.style.gradient.to`); set up as the existing tests in `tests/Integration/Content/Palette` do.
- [ ] **Step 4: Run them.**

  Expected: emitter, composer and composition tests FAIL. `GradientBrandColourTest` is expected to PASS already, because `ColorTokenWalker` walks every style path. Ledger that as a ruling, and prove the test can fail by making the walker skip `gradient.` locations.
- [ ] **Step 5: Implement the emitter.** In `BlockStyleEmitter::emit()`, when `$literals` is true, for the gradient paths among the target's own capability paths (`partCapabilities($target)->paths()` for a part, `stylePathsFor($target)` otherwise — the same list the per-path loop walks): strip as the loop does (`PaletteAvailability`, `LiteralAvailability`), resolve, and record the base resolution in `gradient` (a value, `null` for reset, absent for theme-default). Draw no gradient class or variable. Record Background Opacity classes in `opacityClasses`. When `$literals` is false, skip the gradient paths entirely.
- [ ] **Step 6: Implement the composition.**
  - `GradientComposer::compose()` as in Interfaces.
  - `RenderContextExtension::styleElement()` passes its sources (parent, own, each `also`, in that order) through `compose()` instead of concatenating them.
  - `ownElement()` and `parentElement()` leave the gradient paths out of the set they subtract (`withoutValuesSetIn`), so a higher source's unavailable or reset Fade to is decided by `compose()`, not by subtraction.
  - `TemplateLinter::holdsCustomPath()` intersects `[...LITERAL_PATHS, ...GRADIENT_PATHS]`, so a target offered only `gradient.to` counts as needing `style_element()`. Add `testFadeToAloneNeedsStyleElement` to the linter's existing unit test file.
- [ ] **Step 7: Run the tests.**
  - Unit `Render`, the four integration tests, and `tests/Integration/Render/BuiltInTemplatesCustomTargetsTest.php`.
  - Expected: PASS. The built-in guard stays green: every built-in target offering Background is already drawn through `style_element()` (checked while planning).

### Task 4: Inspector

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
- [ ] **Step 2b: Write the failing crossed-stop editing cases** in `gradient-field.spec.ts` and the round trip.
  - `edits one handle only`: a class gives start 80%, the block's own end is 20%. Drag/arrow the end handle to 30% → exactly one emit, `set('gradient.to_stop', null, {type: 'literal', number: 30, unit: '%'})`; no `gradient.from_stop` emit. Moving the start handle likewise emits only `gradient.from_stop`.
  - `the inherited start stays inherited`: after that emit, the start still reports source `class`.
  - `GradientRoundTripTest::testEditingAnOwnEndUnderAnInheritedStartSaves` (Task 3's file): save a block record `{to_stop: 30%}` under a class `{from_stop: 80%}` → 200; reload equals `{to_stop: 30%}` with no `from_stop`; render carries `--t-custom-gts:30%` and no `--t-custom-gfs`.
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

### Task 5: Docs, changelog, the feature commit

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
- [ ] **Step 3: Commit Tasks 1–5 together:** `feat(style): gradient backgrounds`.

### Task 6: Browser acceptance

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
  16. A ghost card with Fade to and no From: the top is transparent, not the base card's colour.
  16b. A Hero with the gradient background, Fade to and no From: the top is the Hero's top-stop colour.
  17. A Hero with the `gradient` background variant plus a Fade to draws ours (Review Focus 3).
  18. The stage: swapping Fade to via a fragment patches without a reload. Model it on `custom-values.spec.js`'s stage test.
- [ ] **Step 3: Run the negative control.**
  - Remove `gradientDrawRules()` from `colorUtilities()`, rebuild, and expect case 1 to fail.
  - Revert, and confirm `git diff` is empty on `StyleCompiler.php`.
- [ ] **Step 4: Rebuild all fixture builders and run the full runtime-browser suite.** Then commit: `test(browser): gradient backgrounds in Chromium`.

### Task 7: Whole-change verification

- [ ] Run every PHP shard attached: Unit and Integration `Render`, `Content`, `Commerce`, `Http`, `Settings`. Run phpcs (exit 0), admin vitest and type-check.
- [ ] Rebuild the admin e2e fixtures (`build-builder-proof-fixtures`, `CACHE_DRIVER=array`). Run the inspector e2e specs that touch the Style tab's colours.
- [ ] Reset the test DB. Then run the independent final review with this plan's Review Focus.
