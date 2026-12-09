# Overlay Fade Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A Container's overlay can fade linearly from its colour to clear, in a preset direction (Up included) or a custom angle, ending at a preset or custom point, per screen width; and the shared direction picker gains Up for background gradients too.

**Architecture:** Three responsive overlay paths (`overlay.fade`, `overlay.direction`, `overlay.fade_end`) compiled like `overlay.tone` and `overlay.opacity`: classes on the Container root that set variables (`StyleCompiler` variable-choice table). `overlay.direction` and `overlay.fade_end` also join `LITERAL_PATHS`, so the existing custom-value machinery (per-width `--t-custom-*` variables written by `style_element()`, dropped by `style_classes()`, Custom disabled through `custom_unsupported`) covers them with no new mechanism. The theme's overlay layer reads `--thallo-overlay-fade` before its flat colour.

**Tech Stack:** PHP 8.4, Twig, PHPUnit, Vue 3 + TypeScript (vitest), Playwright (`tools/runtime-browser`).

**Spec:** `docs/internal/superpowers/specs/2026-12-09-overlay-fade-design.md` (approved at `49a16338f`). Builds on `2026-12-09-gradient-backgrounds-design.md` and `2026-12-09-custom-style-values-design.md`.

## Global Constraints

- **Paths** (group `overlay`, all responsive, none anchored):

  | Path | Kinds | Choices | Stem | Literal |
  |---|---|---|---|---|
  | `overlay.fade` | choice, reset | `none` `linear` | `ovfade` | — |
  | `overlay.direction` | choice, literal, reset | `up` `down` `across` `diagonal` | `ovdir` | `deg` 0–360 (family `angle`) |
  | `overlay.fade_end` | choice, literal, reset | `50` `75` `100` | `ovend` | `%` 0–100 (family `percent`) |

- **Defaults:** fade `none`, direction `down`, end `100`.
- **`gradient.direction`** gains the choice `up`, first: `up` `down` `across` `diagonal` `radial`.
- **Angles:** `up` 0deg, `down` 180deg, `across` 90deg, `diagonal` 135deg, in both pickers. An angle points from the solid end to the clear end, as in CSS.
- **Variables** on the Container root:
  - `overlay.fade` `linear` sets `--thallo-overlay-fade: linear-gradient(var(--thallo-overlay-angle, 180deg), var(--thallo-overlay-bg, transparent) 0%, transparent var(--thallo-overlay-end, 100%))`. `none` sets `--thallo-overlay-fade: initial`.
  - `overlay.direction` sets `--thallo-overlay-angle` (0deg, 180deg, 90deg, 135deg).
  - `overlay.fade_end` sets `--thallo-overlay-end` (50%, 75%, 100%).
  - A `custom` class declares `--thallo-overlay-angle: var(--t-custom-ovdir[-bp])` or `--thallo-overlay-end: var(--t-custom-ovend[-bp])`.
- **Registrations:**
  - `--t-custom-ovdir*`: `syntax: '<angle>'; inherits: false; initial-value: 180deg;`
  - `--t-custom-ovend*`: `syntax: '<percentage>'; inherits: false; initial-value: 100%;`
- **Refusal names** (`LiteralValue::NAMES`): `overlay angle`, `overlay fade end`.
- **Theme:** the overlay rule reads `background: var(--thallo-overlay-fade, var(--thallo-overlay-bg, transparent));`. The `.thallo-block-container` reset adds `--thallo-overlay-fade: initial; --thallo-overlay-angle: initial; --thallo-overlay-end: initial;`.
- **Versions:** `StyleSchema::VERSION` 26 → 27; `StyleCompiler::VERSION` 37 → 38.
- **Inspector copy:**
  - Row labels: "Fade", "Direction", "Fade ends at".
  - Choice labels: fade None / Linear; end Half / Three quarters / Full; direction Up / Down / Across / Diagonal.
  - Preview captions: "Colour" and "Clear".
- **Repo rules:**
  - MAMP PHP first on PATH (`export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH`).
  - Never run gates concurrently. Run suites attached, in shards, and judge them by exit code. Judge phpcs by exit code too.
  - The admin type gate is `pnpm type-check`. Format touched admin files only, with `npx oxfmt <files>`.
  - Reset the test DB after DB use: `composer test:reset-db && composer test:migrate`.
  - Rebuild runtime-browser fixtures after template or CSS changes. The builders need `CACHE_DRIVER=array DB_PGSQL_DATABASE=app_test APP_ENV=testing`.
  - The changelog bullet goes under `[Unreleased]` in the same commit as its change. CHANGELOG never links repo files. Run `vendor/bin/phpunit tests/Unit/Docs` after doc edits.
  - No commit trailers. Never push.

## Review Focus

1. **A width with a fade but no tone** (tone `none`, or no Overlay field). Expected: nothing visible, the same as today. Pinned in Task 3 (`testAFadeWithNoToneDrawsNothing`).
2. **A fade set at `md`, with a direction set only at base.** Expected: the `md` fade uses the base direction, because the variables are separate and each width's class is on the root. Pinned in Task 5, case 3b.
3. **A style class carrying the fade, applied to a Container.** Expected: it draws, just as the block's own settings do. Pinned in Task 3 (`testAStyleClassFadeDraws`).
4. **The block's own Overlay field (data.overlay dark) with no `overlay.tone` setting, plus a fade.** Expected: the fade uses the field's dark. Pinned in Task 3 (`testTheFadeUsesTheOverlayFieldsTone`).
5. **A background gradient with Direction Up stored, opened in an admin that predates `up`.** Not reachable: the admin and server ship together. No test needed. Recorded here so the reviewer does not chase it.

---

### Task 1: Schema and validation

**Files:**
- Modify:
  - `packages/thallo-contracts/src/Style/StyleSchema.php`: VERSION; the `overlay.*` definitions near line 400; `gradient.direction` choices near line 250; `LITERAL_PATHS`; `literalUnits()`
  - `packages/thallo-contracts/src/Style/LiteralValue.php` (`NAMES`)
  - `packages/thallo-render/src/Style/ClassNames.php` (`STEMS`)
- Test:
  - `tests/Unit/Contracts/StyleSchemaTest.php`
  - `tests/Unit/Contracts/StyleSchemaLiteralTest.php`
  - `tests/Unit/Contracts/StyleSchemaGradientTest.php`

**Interfaces:**
- Produces: the three `PropertyDefinition`s, with path, group, kinds, responsive and choices exactly as in Global Constraints. It also produces `StyleSchema::literalUnits('overlay.direction') === ['deg' => ['min' => 0.0, 'max' => 360.0]]` and `literalUnits('overlay.fade_end') === ['%' => ['min' => 0.0, 'max' => 100.0]]`.

- [ ] **Step 1: Write the failing tests**
  - `testOverlayFadePathsAreResponsiveOverlayChoices`. For each of the three paths, assert:
    - `property($p)->group === 'overlay'`
    - `->responsive === true`
    - `->choices` matches the Global Constraints table
  - `testOverlayDirectionAndEndTakeCustomValues`. Assert:
    - the `literalUnits` values above
    - `literalUnits('overlay.fade') === null`
    - `LiteralValue::check('overlay.direction', ['type'=>'literal','number'=>400,'unit'=>'deg'])[1]` is not null
    - `LiteralValue::check('overlay.fade_end', ['type'=>'literal','number'=>30,'unit'=>'%'])[0]['number'] === 30`
  - `testGradientDirectionOffersUpFirst`. Assert `property('gradient.direction')->choices === ['up','down','across','diagonal','radial']`.
  - `testSettingsVersionIs27`.
- [ ] **Step 2: Run and see them fail**
  - Run: `vendor/bin/phpunit tests/Unit/Contracts --filter 'OverlayFade|OverlayDirection|GradientDirectionOffersUp|SettingsVersionIs27'`
  - Expected: 4 failures.
- [ ] **Step 3: Implement.**
  - Define the three paths after `overlay.color`.
  - Append `overlay.direction` and `overlay.fade_end` to `LITERAL_PATHS`.
  - In `literalUnits()`, map `overlay.direction` to `angle` and `overlay.fade_end` to `percent`, ahead of the `gradient.` arm.
  - Add the stems and the refusal names.
  - Set VERSION to 27.
- [ ] **Step 4: Run Unit/Contracts.**
  - Run: `vendor/bin/phpunit tests/Unit/Contracts`
  - Expected: OK. Fix any snapshot of the path list or version that the change legitimately moves.
- [ ] **Step 5: Commit** `feat(style): overlay fade settings and Up in the gradient directions (settings v27)`

### Task 2: Compiler

**Files:**
- Modify: `packages/thallo-render/src/Style/StyleCompiler.php`
  - VERSION
  - the variable-choice table beside `overlay.opacity` (~line 224)
  - `GRADIENT_ANGLES`
  - `customRegistration()`
  - `customDeclarations()`
- Test: `tests/Unit/Render/StyleCompilerTest.php`, `tests/Unit/Render/StyleCompilerCustomTest.php`, `tests/Unit/Render/StyleCompilerGradientTest.php`

**Interfaces:**
- Consumes: Task 1's paths and stems.
- Produces: the classes `t-ovfade-{none,linear}`, `t-ovdir-{up,down,across,diagonal,custom}` and `t-ovend-{50,75,100,custom}`, each with `md:`/`lg:` variants. Each sets the variables in Global Constraints.

- [ ] **Step 1: Write the failing tests** against `StyleCompiler::compile()` output:
  - `testOverlayFadeLinearSetsTheGradientVariable`. The `ovfade-linear` selector declares exactly the `linear-gradient(...)` string from Global Constraints, and `ovfade-none` declares `--thallo-overlay-fade: initial`.
  - `testOverlayDirectionPresetsSetTheAngle`. `up` sets 0deg, `down` 180deg, `across` 90deg, `diagonal` 135deg.
  - `testOverlayCustomClassesReadTheirWidthsVariable`. The `md` `ovdir-custom` rule declares `--thallo-overlay-angle: var(--t-custom-ovdir-md)`, and the base `ovend-custom` rule declares `--thallo-overlay-end: var(--t-custom-ovend)`.
  - `testOverlayCustomVariablesAreRegistered`. The `@property` blocks for `--t-custom-ovdir` and `--t-custom-ovend` match the registrations.
  - `testGradientUpDrawsAtZeroDegrees`. The `gdir-up` rule's background starts `linear-gradient(0deg,`.
  - `testCompilerVersionIs38`.
- [ ] **Step 2: Run and see them fail**
  - Run: `vendor/bin/phpunit tests/Unit/Render --filter 'Overlay|GradientUp|CompilerVersionIs38'`
  - Expected: 6 failures.
- [ ] **Step 3: Implement.**
  - Add the three variable-choice entries.
  - Add `'up' => '0deg'` to `GRADIENT_ANGLES`.
  - Add the registration and declaration arms for both literal paths.
  - Set VERSION to 38.
- [ ] **Step 4: Run Unit/Render.**
  - Run: `vendor/bin/phpunit tests/Unit/Render`
  - Expected: OK.
- [ ] **Step 5: Add the reference rows**, then run the docs tests.
  - In `docs/reference/05-style-settings.md`, add three rows after Overlay opacity, in the same column format: path, responsive yes, classes, and variables with their values. Note `custom` on direction and end.
  - On the Gradient direction row, add `up` (0deg).
  - Run: `vendor/bin/phpunit tests/Unit/Docs`. Expected: OK.
- [ ] **Step 6: Commit** `feat(style): compile the overlay fade and the Up direction`

### Task 3: Theme layer and rendering

**Files:**
- Modify: `packages/thallo-render/themes/default/assets/blocks.css` (lines 311–324)
- Create: `tests/Integration/Render/OverlayFadeRenderTest.php`
- Modify: `tests/Integration/Render/CustomValueOlderTemplateTest.php`, and the starters' `style_paths` snapshot that `tests/Integration/Content/SeedBlockTypesTest.php` asserts

**Interfaces:**
- Consumes: Task 2's classes.
- Produces: rendered Container roots whose classes and `style` attribute the browser task relies on.

- [ ] **Step 1: Write the failing tests.** Follow `StyleElementTest`'s harness for rendering a Container with settings, and `CustomValueOlderTemplateTest`'s for an older template.
  - `testAFadeRendersItsClassesPerWidth`. The settings are `overlay.fade` `{base: linear}`, `overlay.direction` `{base: up, md: across}` and `overlay.fade_end` `{base: 75}`. The root class list contains `t-ovfade-linear`, `t-ovdir-up`, `md:t-ovdir-across` and `t-ovend-75`, each in the form `ClassNames::for` produces.
  - `testACustomAngleWritesItsVariable`. Set `overlay.direction` `{md: {type: literal, number: 45, unit: deg}}`. The root has `md:t-ovdir-custom` and `style` contains `--t-custom-ovdir-md: 45deg`.
  - `testAFadeWithNoToneDrawsNothing`. A fade with no tone and no Overlay field renders the fade classes. The theme CSS keeps `--thallo-overlay-bg: transparent` as the reset. Assert the reset string is present in `blocks.css`.
  - `testAStyleClassFadeDraws`. A style class with `overlay.fade` linear, applied to the Container, puts `t-ovfade-linear` on the root.
  - `testTheFadeUsesTheOverlayFieldsTone`. With `data.overlay` dark and fade linear, the root has `thallo-block-container--overlay-dark` and `t-ovfade-linear`.
  - In `CustomValueOlderTemplateTest`, add two tests:
    - `testAnOlderTemplateDrawsAnUpFadeWithoutACustomVariable`. Use a `style_classes()` Container template with `overlay.fade` linear and `overlay.direction` up. The root has `t-ovdir-up`, and its HTML contains no `--t-custom-` text.
    - `testAnOlderTemplateDropsACustomOverlayAngle`. Same template, direction `{base: down, md: {literal 45deg}}`. The output has `t-ovdir-down` and no `ovdir-custom` class.
  - Add `testTheOverlayLayerReadsTheFadeFirst` to `tests/Unit/Render/ThemeRestingFillTest.php`, or a sibling theme-CSS test. `blocks.css` contains the overlay rule's background and the three reset declarations exactly as in Global Constraints.
- [ ] **Step 2: Run and see them fail**
  - Run: `vendor/bin/phpunit tests/Integration/Render/OverlayFadeRenderTest.php tests/Integration/Render/CustomValueOlderTemplateTest.php tests/Unit/Render/ThemeRestingFillTest.php`
  - Expected: the CSS test fails, and the snapshot test fails once it is updated. If a render test passes before the CSS edit, that is expected: the classes come from Tasks 1–2. Record it as a ruling, not as a defect.
- [ ] **Step 3: Implement the two CSS edits.** Update the starters' `style_paths` snapshot wherever a starter offers `overlay`, adding the three paths.
- [ ] **Step 4: Run the Render and Content integration directories attached, then reset the DB.**
  - Run: `vendor/bin/phpunit tests/Integration/Render && vendor/bin/phpunit tests/Integration/Content`
  - Then run: `composer test:reset-db && composer test:migrate`
  - Expected: OK.
- [ ] **Step 5: Commit** `feat(theme): the Container overlay draws its fade`

### Task 4: Inspector

**Files:**
- Create:
  - `admin/src/style/directions.ts`, which exports `DIRECTIONS`, `DIRECTION_ICONS` and `DIRECTION_LABELS`, moved out of `GradientField.vue` with `up` added first (`i-lucide-arrow-up`, "Up")
  - `admin/src/editor/inspector/controls/OverlayFadePreview.vue`
  - `admin/src/__tests__/overlay-fade.spec.ts`
- Modify:
  - `admin/src/editor/inspector/controls/GradientField.vue`: import from `directions.ts`
  - `admin/src/style/schema.ts`: three `choice(...)` entries after `overlay.color`, and `up` on `gradient.direction`
  - `admin/src/editor/inspector/choiceLabels.ts`
  - `admin/src/editor/inspector/StyleTab.vue`: `LABELS`, `hidden`, and the direction row's chooser
  - `admin/src/editor/inspector/controls/ResponsiveField.vue`: expose `custom` (the row's `CustomOffer | null`) and `literal` (`onLiteral`) on the `control` slot
  - `admin/src/api/schema.d.ts`, if regenerated types list the choices
- Test: `admin/src/__tests__/overlay-fade.spec.ts`, `admin/src/__tests__/gradient-field.spec.ts`

**Interfaces:**
- Consumes: the server schema from Task 1. The admin's `schema.ts` mirrors it.
- Produces:
  - `solidEnd(angleDeg: number): string`, exported from `OverlayFadePreview.vue`'s companion module `admin/src/style/overlayFade.ts`. It returns the side the solid end sits on, using the nearest 45° of `(angle + 180) % 360`:
    - 0 → `'top'`, 45 → `'top right'`, 90 → `'right'`, 135 → `'bottom right'`
    - 180 → `'bottom'`, 225 → `'bottom left'`, 270 → `'left'`, 315 → `'top left'`
  - `OverlayFadePreview` props: `{ colour: string; opacity: number; angle: number; end: number }`. It renders a 64px square over a checkerboard, drawn with `linear-gradient(<angle>deg, color-mix(in srgb, <colour> <opacity*100>%, transparent) 0%, transparent <end>%)`. It shows the captions "Colour" and "Clear", and its `title` reads `Solid at the <solidEnd>, clear at the <opposite>`.

- [ ] **Step 1: Write the failing tests** in `overlay-fade.spec.ts`, mounting `StyleTab` with a Container type that offers `overlay`. Use the `gradient-field.spec.ts` helpers `classEditorSchema()` and `style_paths`.
  - `offers Fade, and Direction and Fade ends at only once Fade is Linear`. Without a fade setting, `[data-test="style-field-overlay.fade"]` exists and the direction and fade-end rows do not. With `overlay.fade {base: linear}`, all three exist.
  - `the direction row is the shared picker with Up first and Custom`. Inside the direction row, the first icon button's label is "Up", there is no "Radial", and a `CustomEntry` toggle is present. Picking Up emits `set('overlay.direction', 'base', {type:'choice', value:'up'})`.
  - `Custom is disabled on a template that cannot draw it`. With the block type's `custom_unsupported: ['root']`, the direction row's Custom toggle is disabled.
  - `fade ends at offers Half, Three quarters, Full and Custom`.
  - `solidEnd names the solid side`:
    - `solidEnd(0) === 'bottom'`
    - `solidEnd(180) === 'top'`
    - `solidEnd(90) === 'left'`
    - `solidEnd(45) === 'bottom left'`
    - `solidEnd(359) === 'bottom'`
  - `the preview draws the active width's fade`. With tone dark, opacity 50, direction across and end 75, the preview's `style.background` contains `90deg`, `50%` and `75%`, and its title is `Solid at the left, clear at the right`.
  - In `gradient-field.spec.ts`: `the gradient direction offers Up first`.
- [ ] **Step 2: Run and see them fail**
  - Run: `cd admin && npx vitest run src/__tests__/overlay-fade.spec.ts src/__tests__/gradient-field.spec.ts`
  - Expected: the new tests fail.
- [ ] **Step 3: Implement.**
  - **Direction row:** render it through ResponsiveField's `control` slot with `IconChoiceControl`, using the shared constants minus `radial`, plus `CustomEntry` when the slot's `custom` is non-null.
  - **Row visibility:** `hidden()` hides `overlay.direction` and `overlay.fade_end` unless `overlay.fade` is `linear` at some width of the block's own style or one of its applied classes.
  - **Preview:** it sits under the Fade row when Fade is Linear. It reads the active breakpoint's effective tone, opacity, direction and end, falling back to the narrower width, then the defaults. Tone colours: light `#fff`, dark `#000`, Colour from the palette swatch of `overlay.color`.
- [ ] **Step 4: Run the full admin gate**
  - Run: `cd admin && npx vitest run > $SCRATCH/v.log 2>&1; tail -3 $SCRATCH/v.log; pnpm type-check; npx oxfmt --check <touched files>`
  - Expected: all files pass, type-check exits 0, and the touched files are formatted.
- [ ] **Step 5: Add the changelog bullet** under `[Unreleased]` → Added (create the subsection), with no repo links:
  - The Container's overlay can fade to clear: Fade Linear, a Direction (the gradient picker's, Up included, or a custom angle) and Fade ends at (Half, Three quarters, Full or a custom point), each per screen width.
  - Background gradients gain Up.
  - Then run `php scripts/sync-docs-changelog` and `vendor/bin/phpunit tests/Unit/Docs`.
- [ ] **Step 6: Commit** `feat(admin): overlay fade controls, a preview, and Up in the direction picker`

### Task 5: Browser proof and docs

**Files:**
- Modify:
  - `scripts/build-overlay-fixtures`: add the cases below as further containers on its page, over the same known image
  - `tools/runtime-browser/tests/container-overlay.spec.js`
  - `tools/runtime-browser/tests/gradient.spec.js`, plus `scripts/build-gradient-fixtures` for an Up gradient case
  - `packages/thallo-render/docs/THEMING.md`
  - `docs/reference/04-block-library.md` (the Container row)
- Test: the two runtime-browser specs

- [ ] **Step 1: Add the fixture cases and the failing specs.** Sample pixels the way `container-overlay.spec.js` already does, comparing each overlay against the bare image.

  | # | Case | Settings | Expected |
  |---|---|---|---|
  | 1a | Up | dark, 75, linear, up | bottom row darkened, top row ≈ image |
  | 1b | Down | dark, 75, linear, down | top row darkened, bottom row ≈ image |
  | 1c | Across | dark, 75, linear, across | left darkened, right ≈ image |
  | 1d | Diagonal | dark, 75, linear, diagonal | top-left darkened, bottom-right ≈ image |
  | 2 | Custom 45° | direction custom 45° | bottom-left darkened, top-right ≈ image |
  | 3a | Different angles per width | base up, `md` across | at 375px the bottom is darker than the top; at 1024px the left is darker than the right |
  | 3b | Fade only at `md` | fade `md` linear, direction base up | at 1024px the bottom is darker than the top |
  | 4 | Ends | end custom 30%, and Half | ≈ image from 30% (from 50% for Half) along the direction |
  | 5 | Opacity 50 | opacity 50 | the solid end is about half as dark as case 1a's |
  | 6 | Nested | inner Container with no fade inside case 1a's | the inner overlay is flat |
  | 7 | Older template | a `style_classes()` Container theme override: up preset, then a custom 45° at `md` | Up draws; at `md`, down draws (top darker than bottom) |
  | 8 | No fade | dark 50, no fade | pixels equal to today's flat overlay |
  | 9 | Gradient Up | Background gradient, Direction Up | Fade to at the top, From at the bottom |

  - Case 7's override follows the pattern `CustomValueOlderTemplateTest` uses for an older template, written as a fixture theme.
- [ ] **Step 2: Rebuild the fixtures and run the specs**
  - Run: `CACHE_DRIVER=array DB_PGSQL_DATABASE=app_test APP_ENV=testing php scripts/build-overlay-fixtures && CACHE_DRIVER=array DB_PGSQL_DATABASE=app_test APP_ENV=testing php scripts/build-gradient-fixtures && (cd tools/runtime-browser && npx playwright test tests/container-overlay.spec.js tests/gradient.spec.js)`
  - Expected: all pass. A case that fails means the code is wrong: debug it, do not loosen the sample.
- [ ] **Step 3: Rebuild every runtime-browser fixture and run the whole suite**, because `blocks.css` changed. Then reset the DB.
  - Run: `cd tools/runtime-browser && npx playwright test`
  - Expected: all pass.
- [ ] **Step 4: Update the docs.**
  - THEMING.md: note that `--thallo-overlay-fade`, `--thallo-overlay-angle` and `--thallo-overlay-end` are set on the Container root, for themes that draw their own overlay layer.
  - Block library Container row: add Fade, Direction and Fade ends at per screen size.
  - Run: `vendor/bin/phpunit tests/Unit/Docs`. Expected: OK.
- [ ] **Step 5: Commit** `test(render): overlay fade browser proof; docs`

### Finish

- Run the PHP gates sequentially, attached, judged by exit code:
  - Unit.
  - Each `INTEGRATION_SHARD_*`. The shards list directories, so `tests/Integration/Render` already covers `OverlayFadeRenderTest`.
  - phpcs on the touched PHP.
- Then reset the DB.
- Run the admin's `npx vitest run` and `pnpm type-check`, then the e2e Style-tab specs (`regions-style`, `hover-preview`).
