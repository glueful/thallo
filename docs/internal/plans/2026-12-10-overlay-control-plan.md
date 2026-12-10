# Overlay Control Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Container's overlay takes a custom opacity (Part 1); fades from a From colour to a Fade to colour or clear, between a start and an end, with None turning the whole overlay off (Part 2); and is set in one place, the Style tab, after the Content tab's Overlay fields retire through a reset-, class- and template-aware conversion (Part 3).

**Architecture:** Parts 1–2 extend the overlay's existing per-width paths and the variables the theme's overlay layer reads (`StyleCompiler::CHOICE_DECLARATIONS`, the token-variable map, custom-value registrations). Part 2 moves a fade's opacities into its colour stops (`color-mix()`, as the background gradient does) and adds an on/off variable that None sets. Part 3 ships the first stage through the existing, unused settings-conversion machinery (`core/src/Content/Style/Conversion/*`, run by `thallo:provision`), extended so a rule sees the block's settings, its style classes and a verdict on its template, and can **retain** a field (reported, never blocking) where moving it is not proven equivalent.

**Tech Stack:** PHP 8.4, Twig, PHPUnit, Vue 3 + TypeScript (vitest), Playwright (`tools/runtime-browser`), the update proof (`scripts/update-proof`).

**Spec:** `docs/internal/superpowers/specs/2026-12-10-overlay-control-design.md` (approved at `b028dee6a`). Builds on `2026-12-09-overlay-fade-design.md` and `2026-12-09-gradient-backgrounds-design.md`.

## Global Constraints

- **Order and commits:** Part 1 → Part 2 → Part 3. Each part has its own commits, tests and changelog bullet under `[Unreleased]`. Part 3 may be held back from a beta independently; its migration proof (Task 9) must pass before it ships.
- **Checkpoint after Part 1:** stop and report. The user decides whether to cut a beta there. If they say cut, run the changelog cut, `scripts/release-bake`, the release commit and `scripts/verify-dist-archive` as for beta.118. The split, tags and pushes are the user's. Then continue with Part 2.
- **Versions bump per part, in that part's own commit** (they identify cached artifacts, not releases):
  - Part 1: `StyleSchema::VERSION` 27 → 28; `StyleCompiler::VERSION` 38 → 39.
  - Part 2: 28 → 29; 39 → 40.
  - Part 3 bumps only if it changes the schema or the compiled output (it should not).
- **Paths** (group `overlay`):

  | Path | Kinds | Responsive | Choices | Stem | Literal | Default |
  |---|---|---|---|---|---|---|
  | `overlay.opacity` (Part 1, existing) | choice, literal, reset | yes | `25` `50` `75` | `ovopacity` | `%` 0–100 | 50 |
  | `overlay.to` (Part 2) | token (`color`), reset | no | — | `ovto` | — | Clear |
  | `overlay.to_opacity` (Part 2) | choice, literal, reset | yes | `25` `50` `75` `100` | `ovtoopacity` | `%` 0–100 | 100 |
  | `overlay.fade_start` (Part 2) | choice, literal, reset | yes | `0` `25` `50` | `ovstart` | `%` 0–100 | 0 |

- **Refusal names** (`LiteralValue::NAMES`): `overlay opacity`, `overlay fade-to opacity`, `overlay fade start`.
- **Opacity values are percentages from Part 1 on:** `25%` `50%` `75%` (and `100%` for Fade to), in the compiler table, the theme's `--overlay-25/50/75` modifiers and the Container reset (`--thallo-overlay-opacity: 50%`). `opacity` and `color-mix()` both take a percentage.
- **Explicit Clear is the token `color.transparent`** (already in the `color` domain). Reset stores `{type: reset}` (compiles to `revert-layer`, which falls back to the theme's `--thallo-overlay-to: transparent`). Remove stores nothing.
- **Variables (Part 2), on the Container root:**
  - `overlay.tone` sets `--thallo-overlay-bg` as today and also `--thallo-overlay-on`: `none` → `0`; `light` `dark` `color` → `1`.
  - **The overlay is off unless something turns it on.** The Container reset sets `--thallo-overlay-on: 0`. Only the Style tone classes (`light` `dark` `color`) and the Content field's legacy modifiers (`.thallo-block-container--overlay-light` and `--overlay-dark`, which add `--thallo-overlay-on: 1`) turn it on. So Content None with Linear and Bronze, and no tone declaration, draws nothing; nor does a tone reset that reverts to Content None.
  - `overlay.to` sets `--thallo-overlay-to` (token-variable map, like `overlay.color`), and joins `StyleCompiler::BACKGROUND_PATHS`, so a brand colour's Fade to uses its unchanged fill (`-fill` variable), as From does, never its text colour (which can lighten in dark mode).
  - `overlay.to_opacity` sets `--thallo-overlay-to-opacity` (`25%` … `100%`); custom: `var(--t-custom-ovtoopacity[-bp])`.
  - `overlay.fade_start` sets `--thallo-overlay-start` (`0%` `25%` `50%`); custom: `var(--t-custom-ovstart[-bp])`.
  - `overlay.fade` `linear` sets `--thallo-overlay-layer: 100%` and
    `--thallo-overlay-fade: linear-gradient(var(--thallo-overlay-angle, 180deg), color-mix(in srgb, var(--thallo-overlay-bg, transparent) var(--thallo-overlay-opacity, 50%), transparent) var(--thallo-overlay-start, 0%), color-mix(in srgb, var(--thallo-overlay-to, transparent) var(--thallo-overlay-to-opacity, 100%), transparent) var(--thallo-overlay-end, 100%))`.
    `none` sets both to `initial`.
- **Theme overlay layer (Part 2):** `background: var(--thallo-overlay-fade, var(--thallo-overlay-bg, transparent)); opacity: calc(var(--thallo-overlay-on, 1) * var(--thallo-overlay-layer, var(--thallo-overlay-opacity, 50%)));`. The `.thallo-block-container` reset adds `--thallo-overlay-on: 0; --thallo-overlay-layer: initial; --thallo-overlay-to: transparent; --thallo-overlay-to-opacity: initial; --thallo-overlay-start: initial;`.
- **Registrations:** `--t-custom-ovopacity*`: `<percentage>`, initial `50%`. `--t-custom-ovtoopacity*`: `<percentage>`, initial `100%`. `--t-custom-ovstart*`: `<percentage>`, initial `0%`. All `inherits: false`.
- **Inspector copy:**
  - Rows: "Overlay" (None / On), "From", "Opacity", "Fade", "Direction", "Fade to", "Opacity" (under Fade to), "Fade starts at", "Fade ends at".
  - From swatches: "White", "Black", then the palette.
  - Fade to: a swatch labelled **"Transparent"** (writes `color.transparent`), then the palette. It is deliberately not named "Clear", so it cannot be mistaken for the row's existing **Clear** action, which removes the block's declaration. The preview's caption for it is "Clear".
  - Fade starts at: "Start" (0), "Quarter" (25), "Half" (50), Custom.
  - Legacy source note (Part 3): `From the Content field: Dark, 50%`.
- **Repo rules:**
  - MAMP PHP first on PATH (`export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH`).
  - Never run gates concurrently. Suites run attached, in shards, judged by exit code. Judge phpcs by exit code too.
  - The admin type gate is `pnpm type-check`. Format touched admin files only, with `npx oxfmt <files>`.
  - Reset the test DB after DB use: `composer test:reset-db && composer test:migrate`.
  - Rebuild runtime-browser fixtures after template or CSS changes. The builders need `CACHE_DRIVER=array DB_PGSQL_DATABASE=app_test APP_ENV=testing`.
  - CHANGELOG never links repo files. Run `vendor/bin/phpunit tests/Unit/Docs` after doc edits.
  - Gate commands chain with `&&`, never `;`.
  - No commit trailers. Never push.
- **Snapshots each schema change regenerates:** `packages/thallo-contracts/style-schema/v1.json`, `packages/thallo-contracts/style-schema/literal-units.json`, `tests/fixtures/style/compiled-default-artifact.json`, and the pre-palette page's theme hash (`tests/fixtures/palette/pre-palette-page.html`) whenever `blocks.css` changes.

## Review Focus

1. **A beta.118 fade to clear, after Part 2 moves opacity into the stops.** Expected: the same pixels. Pinned in Task 6, case 1, against the expected colour and alpha.
2. **A style class supplies Fade to Bronze; the block chooses Transparent, resets, or removes its value.** Expected: Clear, Clear, Bronze respectively. Pinned in Task 4 (render) and Task 5 (inspector).
3. **Tone None at `md` while Fade to is a colour from a class.** Expected: no overlay at `md`. Pinned in Task 4 and Task 6, case 8.
4. **The Content field says Dark; the author presses On in the Style tab.** Expected: no write (the overlay is already on through the field), and the From row shows Black. Pinned in Task 5 (`On over the Content field's Dark writes nothing`).
5. **A block that keeps its Content fields after Part 3 (retained).** Expected: it draws as before, the Style tab shows `From the Content field: …`, and the field definitions stay on its type. Pinned in Tasks 8 and 9.

---

## Part 1 — custom overlay opacity

### Task 1: Custom opacity, end to end

One commit: schema, compiler, theme, admin, snapshots, changelog.

**Files:**
- Modify:
  - `packages/thallo-contracts/src/Style/StyleSchema.php`: VERSION; `overlay.opacity` kinds; `LITERAL_PATHS`; `literalUnits()`
  - `packages/thallo-contracts/src/Style/LiteralValue.php` (`NAMES`)
  - `packages/thallo-render/src/Style/StyleCompiler.php`: VERSION; the `overlay.opacity` row of `CHOICE_DECLARATIONS` (percentages); `customRegistration()`; `customDeclarations()`
  - `packages/thallo-render/themes/default/assets/blocks.css` (lines 307–332): modifiers and reset to percentages; the layer's fallback `50%`
  - `admin/src/style/schema.ts` (`LITERAL_UNITS`: `'overlay.opacity': PERCENT`)
  - `admin/src/editor/inspector/StyleTab.vue` (`fadePreview`: read a literal opacity)
  - `CHANGELOG.md`, `docs/reference/05-style-settings.md` (the Opacity row)
  - the snapshots in Global Constraints
- Test:
  - `tests/Unit/Contracts/StyleSchemaOverlayFadeTest.php`, `tests/Unit/Render/StyleCompilerOverlayFadeTest.php`, `tests/Integration/Render/OverlayFadeRenderTest.php`, `tests/Integration/Render/CustomValueOlderTemplateTest.php`
  - the version tests (`StyleSchemaTest`, `StyleCompilerCustomTest`, `StyleCompilerGradientTest`)
  - `admin/src/__tests__/overlay-fade.spec.ts`

**Interfaces:**
- Produces: `StyleSchema::literalUnits('overlay.opacity') === ['%' => ['min' => 0.0, 'max' => 100.0]]`; the class `ovopacity-custom` per width; `--t-custom-ovopacity[-bp]`.

- [ ] **Step 1: Write the failing tests**
  - `testOverlayOpacityTakesACustomPercentage`: `property('overlay.opacity')->kinds` contains `literal`; the literal units are as above; a value of 101 is refused with the name `overlay opacity`.
  - `testOverlayOpacityPresetsArePercentages`: the `ovopacity-25|50|75` rules declare `--thallo-overlay-opacity: 25%|50%|75%`.
  - `testOverlayCustomOpacityReadsItsWidthsVariable`: the `md` `ovopacity-custom` rule declares `--thallo-overlay-opacity: var(--t-custom-ovopacity-md)`; `@property --t-custom-ovopacity` has `syntax: '<percentage>'`, `inherits: false`, `initial-value: 50%`.
  - `testACustomOpacityWritesItsVariable` (render): `overlay.opacity {md: {type: literal, number: 33, unit: '%'}}` puts `md:t-ovopacity-custom` on the root and `--t-custom-ovopacity-md: 33%` in its `style`.
  - `testAnOlderTemplateDropsACustomOverlayOpacity`: through the `OLDER_CONTAINER` template, `{base: 75, md: custom 33%}` renders `t-ovopacity-75` and no `ovopacity-custom` class or variable.
  - `testTheThemesOverlayOpacitiesArePercentages`: `blocks.css` contains `--thallo-overlay-opacity: 50%;` in the reset and `--overlay-75 { --thallo-overlay-opacity: 75%; }`.
  - The version tests expect 28 and 39.
  - Admin: `opacity offers Custom` (the `overlay.opacity` row has a `CustomEntry`), and `the preview uses a custom opacity` (opacity `{base: literal 33 %}`, fade linear, tone dark: the swatch's background contains `33%`).
- [ ] **Step 2: Run them and watch them fail**
  Run: `vendor/bin/phpunit --filter 'OverlayOpacity|CustomOpacity|OverlayCustomOpacity|OverlayOpacities|VersionIs' tests/Unit tests/Integration/Render && (cd admin && npx vitest run src/__tests__/overlay-fade.spec.ts)`
  Expected: the new tests fail; the version tests fail on 27/38.
- [ ] **Step 3: Implement** to the Global Constraints. The preview reads a literal opacity's `number` before a choice's value.
- [ ] **Step 4: Regenerate the snapshots, then run the gates**
  Run: `vendor/bin/phpunit tests/Unit && (cd admin && npx vitest run && pnpm type-check)`, then the Integration shards one at a time and `composer phpcs`.
  Expected: all exit 0. A changed snapshot is the regenerated one, not a hand edit.
- [ ] **Step 5: Commit** (with the changelog bullet under Added: "**A Container's overlay opacity takes any value.** Beside 25, 50 and 75%, **Opacity** offers Custom, 0–100%, per screen size; a Container template that does not use `style_element()` keeps the presets.")
  `git commit -m "feat(style): a Container's overlay opacity takes a custom percentage"`

### Task 2: Browser proof and docs for Part 1

**Files:**
- Modify: `scripts/build-overlay-fixtures`, `tools/runtime-browser/tests/container-overlay.spec.js`, `packages/thallo-render/docs/THEMING.md` (the overlay paragraph names percentages)
- Test: the runtime-browser spec

- [ ] **Step 1: Add case P1:** a flat dark overlay at custom 33% over the Accent background; expected pixel = Accent × 0.67. **Case P1b:** the beta.118 fade (dark 75%, Down, Full) still matches its expected alpha at top, middle and bottom.
- [ ] **Step 2: Rebuild every runtime-browser fixture, run the runtime-browser suite**
  Expected: all pass, including the 10 existing overlay cases.
- [ ] **Step 3: Commit** `git commit -m "test(render): custom overlay opacity browser proof; docs"`

### Checkpoint A — after Part 1

Report the Part 1 commits and gates. Stop. Continue to Part 2 only after the user answers (cut a beta now, or not).

---

## Part 2 — From, Fade to and Fade starts at

Tasks 3–5 end in **one feature commit** (the stylesheet does not compile between the schema and the compiler changes); Task 6 is its own commit.

### Task 3: Schema

**Files:**
- Modify: `StyleSchema.php` (VERSION 29; three definitions after `overlay.fade_end`; `LITERAL_PATHS`; `literalUnits()`), `LiteralValue.php`, `ClassNames.php` (`STEMS`), `admin/src/style/schema.ts` (three rows and two `LITERAL_UNITS` entries)
- Test: `tests/Unit/Contracts/StyleSchemaOverlayFadeTest.php`, the version tests

- [ ] **Step 1: Failing tests:** `testFadeToIsOneColourForEveryWidth` (token, domain `color`, not responsive, kinds token + reset); `testFadeToOpacityAndStartAreResponsivePercentages` (choices and literal units per the table; refusal names); `testSettingsVersionIs29`.
- [ ] **Step 2: Run; expect FAIL.** Then implement to the table. No commit.

### Task 4: Compiler, theme and rendering

**Files:**
- Modify: `StyleCompiler.php` (VERSION 40; `BACKGROUND_PATHS` gains `overlay.to`; `CHOICE_DECLARATIONS` for `overlay.tone`, `overlay.fade`, `overlay.to_opacity`, `overlay.fade_start`; the token-variable map: `'overlay.to' => '--thallo-overlay-to'`; registrations; custom declarations), `blocks.css` (layer rule and reset)
- Test: `tests/Unit/Render/StyleCompilerOverlayFadeTest.php`, `tests/Integration/Render/OverlayFadeRenderTest.php`, `tests/Integration/Render/ThemeRestingFillTest.php` (only if its overlay match needs the new rule), the palette Replace and unavailable-colour tests where token paths are enumerated

**Interfaces:**
- Consumes: Task 3's paths.
- Produces: the variables in Global Constraints. The inspector (Task 5) and browser proof (Task 6) depend on these exact names.

- [ ] **Step 1: Failing tests**
  - Compiler: `testToneSetsTheOverlaysOnSwitch` (`ovtone-none` declares `--thallo-overlay-on: 0`; `ovtone-dark` declares `1`); `testLinearFadeCarriesBothEndsInItsStops` (the exact `--thallo-overlay-fade` string and `--thallo-overlay-layer: 100%`; `ovfade-none` sets both `initial`); `testFadeToNamesItsColour` (`ovto-color-bronze`-style class sets `--thallo-overlay-to`); the custom-variable registrations; `testCompilerVersionIs40`.
  - Theme: `testTheOverlayLayerMultipliesItsSwitch` asserts the layer's `opacity: calc(...)` string and the reset additions.
  - Render, each over a style class whose style is `overlay.to: color.brand-2` (Bronze) and `overlay.fade {base: linear}`:
    - `testChoosingTransparentOverridesTheClass`: the block's `overlay.to` is `color.transparent`; the root carries the block's transparent class, which the block's layer emits after the class's.
    - `testResetBypassesTheClass`: the block's `overlay.to` is `{type: reset}`; the root carries the reset class (`revert-layer` for `--thallo-overlay-to`).
    - `testRemovingTheDeclarationInheritsTheClass`: no `overlay.to` on the block; only the class's Bronze class.
    - `testAnUnavailableFadeToFallsThrough`: the block names a cleared brand colour over the Bronze class: Bronze's class only; with no class, no `ovto` class at all (`Palette::isUnavailable()` decides, through the existing path in `RenderContextExtension`).
    - `testReplaceRewritesFadeTo`: a palette Replace of brand-2 rewrites a block's `overlay.to`, like every other colour token.
  - `testNoneAtMdTurnsTheWholeOverlayOff`: Linear and Bronze from a class at base, the block's `overlay.tone {md: none}`: the root has `md:t-ovtone-none`; and the reverse (None from the class, fade on the block).
  - `testTheOverlayIsOffUntilTurnedOn` (theme CSS): the reset declares `--thallo-overlay-on: 0`; the `--overlay-light` and `--overlay-dark` modifiers declare `--thallo-overlay-on: 1`; `ovtone-light|dark|color` declare `1`.
  - `testFadeToIsABackgroundPath`: a brand `overlay.to` class reads the brand's `-fill` variable, like `overlay.color`'s.
- [ ] **Step 2: Run; expect FAIL.**
- [ ] **Step 3: Implement** to Global Constraints. No commit.

### Task 5: Inspector

**Files:**
- Create: `admin/src/editor/inspector/controls/OverlayFromField.vue` (White / Black / palette swatches), `admin/src/editor/inspector/controls/OverlayFadeToField.vue` (Transparent / palette swatches), `admin/src/__tests__/overlay-control.spec.ts`
- Modify: `StyleTab.vue` (the Overlay row's None / On control in its `#control` slot; From replaces the separate Overlay colour row; Fade to, its Opacity and Fade starts at join `FADE_ROWS`; labels), `choiceLabels.ts`, `OverlayFadePreview.vue` and `admin/src/style/overlayFade.ts` (both ends; effective stops)
- Test: `overlay-control.spec.ts`, `overlay-fade.spec.ts`

**Interfaces:**
- `OverlayFadePreview` props become `{ from: string; fromOpacity: number; to: string | null; toOpacity: number; angle: number; start: number; end: number }` (`to: null` is clear). It draws `end` as `Math.max(start, end)`, the CSS colour-stop fix-up. Its title reads `<From name> at the <side>, <Fade to name or "clear"> at the <opposite>`.
- `overlayFade.ts` exports `effectiveStops(start: number, end: number): { start: number; end: number }`.

- [ ] **Step 1: Failing tests**
  - `Overlay offers None and On; On writes Black where the overlay is off`: at a width whose effective tone is `none` or unset, On emits `set('overlay.tone', bp, {choice: 'dark'})`.
  - `On over the Content field's Dark writes nothing`: block `data.overlay: 'dark'`, no tone setting: On is shown pressed and clicking it emits nothing.
  - `From writes the tone, and a palette colour also writes Overlay colour`: White → tone `light` at the active width; Black → `dark`; Bronze → tone `color` at the active width and `overlay.color` at `null`.
  - `Fade to's Transparent writes color.transparent; the row's Clear removes the declaration; Reset to theme writes reset`: three emits, over a class supplying Bronze.
  - `Fade to, its Opacity and Fade starts at show only when a width fades`.
  - `effectiveStops moves a crossed end to the start`: `(80, 20)` → `{start: 80, end: 80}`; `(20, 80)` unchanged.
  - `the preview draws both ends`: tone dark 100%, Fade to Bronze 50%, Down, start 25, end 75: the swatch's background contains `0, 0, 0` … `25%` and the Bronze hex … `75%`; title `Black at the top, Bronze at the bottom`.
  - `no preview at a width where the overlay is None`.
- [ ] **Step 2: Run; expect FAIL.** Implement.
- [ ] **Step 3: Gates and the feature commit**
  Run: regenerate the snapshots; `vendor/bin/phpunit tests/Unit`; the Integration shards one at a time; `composer phpcs`; `cd admin && npx vitest run && pnpm type-check`; the e2e Style-tab specs after rebuilding the builder-proof fixtures.
  Expected: all exit 0.
  Changelog (Added): "**An overlay can fade from one colour to another.** The Overlay row is now None or On; **From** picks White, Black or a palette colour; with Fade on Linear, **Fade to** picks Transparent or a colour with its own opacity, and **Fade starts at** holds From solid before the blend. **None** turns the whole overlay off at that screen size."
  `git commit -m "feat(style): an overlay fades from a From colour to a Fade to colour, between a start and an end"`

### Task 6: Browser proof and docs for Part 2

**Files:** `scripts/build-overlay-fixtures`, `container-overlay.spec.js`, `THEMING.md`, `docs/reference/05-style-settings.md`, `docs/reference/04-block-library.md`

- [ ] **Step 1: Add the design's cases 1–8** against the expected colour and alpha (helper `alphaAt` extended with a second colour and a start):
  1. beta.118's dark 75% Down to clear: unchanged.
  2. Noir 100% to Bronze 100%, Down.
  3. From 50% to a colour at 25%.
  4. Start 40%, end 80%.
  5. (Part 1's custom 33% stays.)
  6. A nested Container under a parent with Fade to a colour draws none of it (computed `background-image: none` on the inner layer).
  7. Start 80%, end 20%: hard edge at 80%.
  8. Linear with Bronze from a class, None at `md`: fade at base width, no overlay pixels at `md` width.
  9. Content None, Linear and Bronze, no tone declaration: no overlay pixels at any width. **9b:** the same with the block's tone `{base: reset}` (reverts to Content None): none either.
  10. The same brand colour at both ends (From and Fade to), in light mode and in dark mode: both ends draw the brand's unchanged fill, so the overlay is one flat colour in each mode.
- [ ] **Step 2: Negative controls:** flip `--thallo-overlay-on` for `none` to `1` (case 8 must fail); set the reset's `--thallo-overlay-on` to `1` (cases 9 and 9b must fail); drop `overlay.to` from `BACKGROUND_PATHS` (case 10 must fail in dark mode). Restore each.
- [ ] **Step 3: Rebuild all fixtures; run the runtime-browser suite.** Expected: all pass.
- [ ] **Step 4: Commit** `git commit -m "test(render): overlay From / Fade to browser proof; docs"`

---

## Part 3 — retire the Content tab's Overlay fields

### Task 7: The shipped-template verdict

**Files:**
- Modify: `packages/thallo-render/src/Templates/BlockTemplateTargetChecker.php` and the interface it implements beside `BlockTemplateTargetCheck` (add the method there)
- Test: `tests/Integration/Render/ShippedTemplateVerdictTest.php`

**Interfaces:**
- Produces: `isShippedTemplate(string $blockSlug): bool`, answered for **the workspace in context when it is called** (Part 3 calls it inside `TenantContextRunner::runAsTenant`; a single-site install has one context). True only when **both** hold for that workspace:
  - its active theme (`ActiveThemeSource::name()` read **at call time**, never a `ThemeLocator` cached from another workspace) resolves `blocks/<slug>.twig` to bytes identical to the default theme's shipped file (`packages/thallo-render/themes/default/templates/blocks/<slug>.twig`), and
  - it has no active override of that path in `render_templates` for that theme.

  No source inspection: calling `style_element()` is not evidence.

- [ ] **Step 1: Failing tests:** the default theme with no override → true; an active DB override → false; an inactive override → true; a theme whose file differs by one byte → false; the mixed template (calls `style_element('root', …)`, draws its layer inside `{% if data.overlay %}`) as an override → false; **two workspaces**, one on the default theme and one on a theme overriding the Container template, called in each one's context in turn → true then false, and again in the reverse order (no answer leaks from one context to the other).
- [ ] **Step 2: Implement; run; commit** `git commit -m "feat(render): tell whether a block renders with its shipped template"`

### Task 8: The conversion stage

**Files:**
- Modify:
  - `core/src/Content/Style/Conversion/ConversionRule.php`: add `ConversionRule::convertBlock(string $blockType, string $field, \Closure $fn)` whose closure is `fn(mixed $value, array $data, BlockConversionContext $ctx): ConversionOutcome`
  - `ConversionOutcome.php`: add `retained(string $reason)` (field kept, reported with status `retained`, **not** unresolved) and `moved(array $settings, list<string> $removeFields)` (`$settings` is path ⇒ breakpoint ⇒ typed value)
  - `Converter.php`: build the context per block; apply `moved` / `retained`; do not apply the "superseded" shortcut to `convertBlock` rules (the rule decides)
  - `ConversionStage.php`: add `public readonly array $sources` (source IDs); default: the three it uses today
  - `SettingsConversion.php`: enumerate each stage's own sources; `retireFields()` only for a stage with no `retained` line in the run, and only where the installed type's fields equal the stage's recorded legacy definitions
  - `ConversionTables.php`: ship stage `overlay-content-fields`
  - `core/src/Content/Blocks/StarterBlockTypes.php`: drop the two fields from the starter Container
  - `StyleTab.vue`: the legacy source note
  - `CHANGELOG.md` (Changed + Deprecated)
- Create: `core/src/Content/Style/Conversion/BlockConversionContext.php` (`settings` array, `classStyles` list of the block's resolved style-class styles, `templateShipped` bool), `core/src/Content/Style/Conversion/OverlayFieldMove.php`
- Test: `tests/Unit/Content/Style/OverlayFieldMoveTest.php`, `tests/Integration/Content/OverlayConversionTest.php`, `admin/src/__tests__/overlay-control.spec.ts`

**Interfaces:**
- `OverlayFieldMove::decide(array $data, array $ownStyle, list<array> $classStyles, bool $templateShipped): ConversionOutcome`. The rule, path by path for `overlay.tone` (value: `data.overlay` when `light`/`dark`, else nothing draws from data) and `overlay.opacity` (value: `data.overlay_opacity`, default `50`, only with `light`/`dark`):
  1. `$templateShipped` false → `retained('template')`.
  2. `data.overlay` absent or `none` → `moved([], ['overlay', 'overlay_opacity'])` (the template draws nothing from data).
  3. Any class style sets the path at any width, any value → `retained('class')` (conservative: the block's own base would beat the class).
  4. The block's own style holds `reset` for the path at any width → `retained('reset')` (a reset reverts to the Content-derived value).
  5. The block's own style has an explicit base value → nothing to write for that path.
  6. Otherwise write the data value at base.
  Result: `moved(<writes>, ['overlay', 'overlay_opacity'])`.
- Stage sources: entry drafts, published entries, regions, saved sections, layouts. **Not** retained entry versions: history is not rewritten (spec).
- **Execution model: per workspace.** `SettingsConversion` runs each stage inside `TenantContextRunner::forEachTenant` (a single-site install runs once), so documents, style classes, block types and the template verdict are all that workspace's. A document's identity in the report and in decisions carries its workspace (`DocumentRef::$meta['workspace']`, or a prefix on `identity()`), so identically named regions and layouts in two workspaces never collide.
- **Pending is content, not a stamp, for this stage.** `ConversionStage` gains `isPending(array $fields): bool`; this stage's predicate is "some Container block in the document still carries `overlay` or `overlay_opacity` in its data". Layouts and saved sections persist only their blocks (they drop `_schema`), so a stamp cannot be their record of completion. A converted document has no legacy keys left, so it is never pending again, whatever its source keeps.
- **Write only what changed.** The Converter marks a document changed only when a block changed; adding or updating the `_schema` stamp alone never causes a write. A document whose only outcomes are `retained` is unchanged: not persisted, no new version, no lock or revision bump.
- **Retained documents stay pending and reportable.** Because pending is content, a document with a retained block is evaluated, and its block reported as `retained`, on every provision, until its condition clears (then it converts).
- **Retirement counts every remaining live use.** After applying, retire a workspace's Container fields only when a fresh scan of all this stage's sources in that workspace finds **no** Container still carrying either key (whatever this run's report says), and its installed field definitions equal the recorded legacy definitions. Otherwise keep them.
- Legacy definitions recorded in the stage: `['name' => 'overlay', 'type' => 'enum', 'enum' => ['none','light','dark'], …]` and the `overlay_opacity` one, copied verbatim from `StarterBlockTypes.php` before Step 3 removes them.

- [ ] **Step 1: Failing unit tests** (`OverlayFieldMoveTest`), one per rule plus:
  - `Dark/75 with no style moves both to base`.
  - `Dark/75 with an explicit base opacity moves the tone only`.
  - `Dark/75 with an opacity reset at base is retained` (reason `reset`).
  - `A reset at md with an explicit base value is retained`.
  - `opacity with overlay None is dropped, not moved`.
  - `a class setting the tone retains`; `an unshipped template retains`.
- [ ] **Step 2: Failing integration tests** (`OverlayConversionTest`), through `thallo:provision`'s conversion path:
  - a draft, a publication, a region, a saved section and a layout each convert.
  - A retained entry version keeps its data.
  - One retained block leaves both field definitions on the Container type; with none retained and unchanged definitions they are removed; a customised definition (an extra enum value) stays.
  - Provision is not stopped by a retained block; the report lists it.
  - **Retained, then more content:** retain one block (reset case), finish provision; add another unconverted Container document; provision again: the new one converts, the field definitions **remain**, and the retained block is listed again.
  - **Idempotent:** provision twice over all five sources; the second run persists no document, appends no entry version, moves no publication pointer, and changes no lock version or revision.
  - **Two workspaces** with different themes (one overriding the Container template) and identically named regions and layouts: the default-theme workspace converts; the other retains every Container and keeps its field definitions; report lines name each workspace.
  - After retirement, writing a Container with `data.overlay: 'dark'` through the content API is accepted and renders the legacy modifiers. If the validator rejects it, keep the two keys accepted for the deprecation cycle and pin that instead.
- [ ] **Step 3: Implement;** admin: while `block.data.overlay` is `light` or `dark`, the Overlay row shows the note `From the Content field: Dark, 50%` (test: `a block still carrying the Content field says so`).
- [ ] **Step 4: Gates** (Unit, Integration shards, phpcs, admin, type-check) **and commit** with the changelog:
  - Changed: "**The Overlay is set in the Style tab only.** On upgrade, each Container's Content-tab Overlay and its opacity move into its Style settings where the page is proven to look the same; a block where that is not proven keeps them, the upgrade lists it, and the Style tab shows `From the Content field`."
  - Deprecated: "The Container's `overlay` and `overlay_opacity` data fields. The default template still reads them for this release cycle; set `overlay.tone` and `overlay.opacity` in the style settings instead. The fallback goes in a later beta."
  `git commit -m "feat(content): retire the Container's Content-tab Overlay fields into its style settings"`

### Task 9: The migration proof

**Files:**
- Create: `scripts/build-overlay-migration-fixtures`, `tools/runtime-browser/tests/overlay-migration.spec.js`
- Modify: `scripts/update-proof` (one scenario); the `tests/Integration` shard lists in `.github/workflows/ci.yml` (place the new tests in a shard; keep it under ~3 min locally); `.github/workflows/runtime-browser.yml` (a build step running `php scripts/build-overlay-migration-fixtures`, and the script added to **both** `paths` filters, beside `build-overlay-fixtures`)

- [ ] **Step 1: Fixture**, rendered **before** (unconverted) and **after** (`SettingsConversion` applied) as two pages. Containers:
  - data only (Dark/75; Light/25);
  - data plus an explicit Style value at base, and at `md` only;
  - data plus a style class that sets the overlay;
  - data with an opacity but overlay None;
  - Content Dark/75 with a Style opacity reset at base;
  - a Style reset at `md` with an explicit base value;
  - a page under a theme override reading only `data.overlay`;
  - a page under the mixed override (`style_element('root', …)` + `{% if data.overlay %}`);
  - a customised Container field definition.
- [ ] **Step 2: Spec:** for each Container at widths 375, 800 and 1100, the overlay layer's computed `background-image`, `background-color` and `opacity` are equal before and after (presence of the layer included). Negative control: drop rule 4 (reset); the reset cases must fail. Restore.
- [ ] **Step 3: Update-proof scenario:** install the previous release with a Container carrying `data.overlay: dark` / `75`, update, provision; assert the block's style holds tone `dark` / opacity `75` at base and its data no longer holds the fields. Compare **appearance, not class names** (conversion intentionally replaces the Content modifiers with Style classes): map the rendered root's overlay classes, before and after, to the colour and opacity they draw (the Content modifiers through `blocks.css`, the Style classes through the compiled stylesheet) and assert the pairs are equal at each width. Run it in the podman image `thallo-proof-ci` (batch of ≤ 9 scenarios).
- [ ] **Step 4: Gates; commit** `git commit -m "test(content): overlay field conversion proof — before/after render and update proof"`

**Part 3 ships only once Task 9 passes locally and the `update-proof` CI job is green on its commit.** Otherwise hold Tasks 7–9 back from the beta and report why.

---

## Finish

- One fresh, independent review of the whole change (Parts 1–3) on the most capable model.
- Critical and Important findings: one fix pass, each with a test that fails first. Minor: deferred, listed.
- Report rulings and deferred minors. Delete the plan workspace. Never push.
