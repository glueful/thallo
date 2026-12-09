# Custom Type Values Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let authors type an exact font size, line height, letter spacing or Feature marker size on a block, drawn the way the first release draws custom lengths.

**Architecture:** Four paths join `StyleSchema::LITERAL_PATHS`, each with its own units. Every consumer of literal paths (validator, emitter, linter, availability, inspector) already reads that list, so most of the work is the table, the unitless line height, per-path `@property` registrations in the compiler, and moving the product grid's title, price and meta onto `style_element()`.

**Tech Stack:** PHP 8.4, Twig, PHPUnit, Vue 3 + TypeScript (vitest), Playwright (`tools/runtime-browser`).

**Spec:** `docs/internal/superpowers/specs/2026-12-09-custom-type-values-design.md` (extends `2026-12-09-custom-style-values-design.md`; its plan is `docs/internal/plans/2026-12-09-custom-style-values-plan.md`).

## Global Constraints

- Paths, per screen size, class stems: `typography.size` (yes, `size`), `typography.line_height` (yes, `leading`), `typography.letter_spacing` (no, `tracking`), `marker.size` (yes, `msize`).
- Units and inclusive bounds:
  - `typography.size`, `marker.size`: `px` 1–400, `rem` 0.1–25, `em` 0.1–25.
  - `typography.line_height`: `''` (a plain number) 0.5–5, `px` 1–400, `rem` 0.1–25. `''` is listed first.
  - `typography.letter_spacing`: `em` −0.5–1, `px` −20–40.
- No `%` on any of the four.
- Unitless stored shape: `{"type": "literal", "number": 1.4, "unit": ""}`, drawn as `1.4`.
- Registrations, all `inherits: false`; the first release's twelve paths are unchanged:
  - `typography.line_height`: `syntax: '<number> | <length>'; inherits: false; initial-value: 0;`
  - `typography.size`, `marker.size`: `syntax: '*'; inherits: false;` with no initial value.
  - `typography.letter_spacing`: `syntax: '<length-percentage>'; inherits: false; initial-value: 0px;`
- Refusal names: `font size`, `line height`, `letter spacing`, `marker size`.
- Inspector: the unitless option is labelled **Unitless**, never blank.
- Versions: `StyleSchema::VERSION` 24 → 25; `StyleCompiler::VERSION` 35 → 36.
- Blocks only, as in the first release.
- Repo rules:
  - A CHANGELOG `[Unreleased]` bullet goes in the same commit as its change.
  - PHP: `export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH` first.
  - Composer: the scratchpad wrapper `$S/bin/composer`.
  - Git: `/Library/Developer/CommandLineTools/usr/bin/git`.
  - Gates never run concurrently; suites run attached, in shards.
  - phpcs is judged by its exit code: `vendor/bin/phpcs <files>; echo $?` must print 0.
  - Admin gate: `cd admin && pnpm type-check`. Format only the admin files you touched: `npx oxfmt <files>`.
  - After any DB-backed test run: `$S/bin/composer test:reset-db && $S/bin/composer test:migrate`.
  - After template changes, rebuild the runtime-browser fixtures (`DB_PGSQL_DATABASE=app_test APP_ENV=testing CACHE_DRIVER=array php scripts/build-<name>-fixtures`) and run `tools/runtime-browser` locally.
  - No commit trailers. Never push.
- **One feature commit.** Tasks 1–4 are work steps with their own red/green checks, but nothing is committed until Task 4's checks pass. Then schema, validation, compiler, product grid, admin mirror, Unitless label, round-trip test, docs and the CHANGELOG entry go in one commit. Before that, the compiler iterates paths whose declarations don't exist yet, and the parity and built-in-template guards are red, so no intermediate state is committed. Task 5 (browser) commits separately.

## Review Focus

1. **The unitless value through every layer.** PHP's `''` array key, JSON `""`, and the admin's `unit in units` check all have to treat an empty string as a real unit. The admin must not fall back to the first unit and silently turn `1.4` into `1.4px`. Expected: `1.4` round-trips as `""` from inspector to database to page. Tests in Task 1 (`check()` and the save-and-reload round trip), Task 2 (variable value) and Task 4 (control).
2. **A range refusal for a unitless value.** Expected: "a custom line height must be between 0.5 and 5", with no trailing space or unit; a unit refusal reads "takes one of: a plain number, px, rem". Test in Task 1.
3. **Lifting or copying a line height between paths.** A unitless `1.4` lifted onto Size, or `-1px` letter spacing onto line height. Expected: the admin refuses, as it does for `%` today, and the server rejects with the setting's name. Tests in Task 4 (lift) and Task 1 (`check`).
4. **Letter spacing on md or lg.** It isn't responsive, so a `{md: literal}` write is refused as for its presets, and the compiler emits no `md` or `lg` letter-spacing custom rule. Test in Task 2.
5. **The product grid title's hover.** Title takes `hover`, so moving it to `style_element()` must keep its hover classes and the stage's forced-hover preview. Test in Task 3.

---

### Task 1: Schema and validation — four paths, their units, the unitless value

**Files:**
- Modify: `packages/thallo-contracts/src/Style/StyleSchema.php` (`VERSION` 25; `LITERAL_PATHS` + 4; `LITERAL_UNITS` families `font_size`, `line_height`, `letter_spacing`; `literalUnits()` match arms; update the docblock comments)
- Modify: `packages/thallo-contracts/src/Style/LiteralValue.php` (`NAMES` + 4; unit list shows `''` as `a plain number`; range message drops the trailing ` %s` unit when the unit is `''`)
- Modify: `packages/thallo-contracts/style-schema/literal-units.json` and `v1.json` (regenerate; the snapshot tests name the command in their failure messages)
- Test: `tests/Unit/Contracts/StyleSchemaLiteralTest.php`, `tests/Unit/Contracts/LiteralValueTest.php`, `tests/Integration/Http/CustomTypeValueRoundTripTest.php` (new)

**Interfaces:**
- Produces: `StyleSchema::literalUnits('typography.line_height')` returns `['' => ['min' => 0.5, 'max' => 5.0], 'px' => …, 'rem' => …]` with `''` first. `LiteralValue::css(['number' => 1.4, 'unit' => ''])` returns `'1.4'`.

- [ ] **Step 1: Write the failing tests.**
  - In `StyleSchemaLiteralTest`, update `testLiteralIsAdmittedOnExactlyTheSpecPaths` to the sixteen paths, `testUnitsAndBoundsMatchTheSpec` to the table above, and rename `testVersionIs24` to `testVersionIs25`. Add `testLineHeightListsThePlainNumberFirst`, which asserts `array_key_first(literalUnits('typography.line_height')) === ''`.
  - In `LiteralValueTest`, add:
    - `testUnitlessLineHeight`: `check('typography.line_height', {literal, 1.4, ''})` returns `[{literal, 1.4, ''}, null]`, and `css()` of it is `'1.4'`.
    - `testUnitlessOnlyOnLineHeight`: `''` on `typography.size` is refused with `'a custom font size takes one of: px, rem, em'`.
    - `testUnitlessRangeMessage`: `6` refuses with exactly `'a custom line height must be between 0.5 and 5'`.
    - `testLineHeightUnitList`: `'%'` refuses with `'a custom line height takes one of: a plain number, px, rem'`.
    - `testNegativeLetterSpacing`: `-0.02em` and `-1px` are accepted, and `-0.6em` is refused with `'a custom letter spacing must be between -0.5 and 1 em'`.
    - `testMarkerSize`: `2em` is accepted on `marker.size`, and `0.05rem` is refused with `'a custom marker size must be between 0.1 and 25 rem'`.
    - Extend the existing `testNegativeOnlyOnMargin` to cover letter spacing, or rename it to `testNegativeOnlyOnMarginAndLetterSpacing`.
- [ ] **Step 2: Run them and see them fail.** `vendor/bin/phpunit tests/Unit/Contracts`. Expected: failures on paths, version and messages.
- [ ] **Step 3: Implement.** Regenerate the two snapshots.
- [ ] **Step 4: Run them and see them pass.** `vendor/bin/phpunit tests/Unit/Contracts`, then `vendor/bin/phpunit tests/Unit/Content` (the validator tests read the schema). Expected: PASS. No commit (see Global Constraints).
- [ ] **Step 5: Write the failing round-trip test** `tests/Integration/Http/CustomTypeValueRoundTripTest.php`, modelled on `EntryApiTest` (a `blocks` field on the content type; `EntryController::saveDraft` with a `SaveDraftData` hydrated from a body that has been through `json_decode(json_encode(…), true)` so `""` and `1.4` arrive as JSON would deliver them):
  - `testAUnitlessLineHeightSurvivesSaveReloadAndRender`: save a Text block whose style is `typography.line_height {base: {type: literal, number: 1.4, unit: ""}}`. The save responds 200. `getDraft()` returns that exact value (`number` `1.4`, `unit` `""`). Rendering the reloaded blocks with `{{ blocks(l) }}` (the way `CustomValueOlderTemplateTest::render` does) gives the Text root `t-leading-custom` and a `style` attribute carrying `--t-custom-leading: 1.4`, in the exact form `style_element()` writes.
  - `testAUnitlessFontSizeIsRefused`: the same save with `typography.size {base: {literal, 18, ""}}` responds 422. The error is keyed at `…settings.style.typography.size.base` and reads `a custom font size takes one of: px, rem, em`.
- [ ] **Step 6: Run it and see it fail, then pass after Task 2.** `vendor/bin/phpunit tests/Integration/Http/CustomTypeValueRoundTripTest.php`. Expected now: the save passes and the render assertion fails, because there's no rule or variable yet. Expected after Task 2: PASS. Reset and migrate the test DB after each run.

### Task 2: Compiler and emitter — rules, per-path registrations, variable values

**Files:**
- Modify: `packages/thallo-render/src/Style/StyleCompiler.php`:
  - `VERSION` 36, with a history comment line.
  - `customDeclarations()` gains `'typography.line_height' => "line-height: {$length};"` and `'typography.letter_spacing' => "letter-spacing: {$length};"`. Size and marker size already resolve through `TOKEN_PROPERTY`.
  - The registration loop in `compile()` takes its descriptor from a new `private static function customRegistration(string $path): string`, which returns the descriptor text after the variable name, per the Global Constraints.
- Modify: `tests/fixtures/style/compiled-default-artifact.json` (version 36; run the test to see whether the sha moves)
- Test: `tests/Unit/Render/StyleCompilerCustomTest.php`, `tests/Unit/Render/BlockStyleEmitterLiteralTest.php`

**Interfaces:**
- Consumes: Task 1's paths and `LiteralValue::css`.
- Produces: classes `t-size-custom`, `t-leading-custom`, `t-tracking-custom` and `t-msize-custom`, with `md:` and `lg:` variants for the responsive three. Variables `--t-custom-size[-md|-lg]`, `--t-custom-leading[-…]`, `--t-custom-tracking` and `--t-custom-msize[-…]`.

- [ ] **Step 1: Write the failing tests.**
  - In `StyleCompilerCustomTest`:
    - `testEveryCustomVariableIsRegisteredNonInheriting` keeps asserting `inherits: false` for every variable.
    - New `testRegistrationsPerPath`: the CSS contains exactly
      - `@property --t-custom-leading { syntax: '<number> | <length>'; inherits: false; initial-value: 0; }`
      - `@property --t-custom-size { syntax: '*'; inherits: false; }`
      - `@property --t-custom-msize-lg { syntax: '*'; inherits: false; }`
      - `@property --t-custom-tracking { syntax: '<length-percentage>'; inherits: false; initial-value: 0px; }`
      - and still `@property --t-custom-pt { syntax: '<length-percentage>'; inherits: false; initial-value: 0px; }`
    - New `testTypeCustomRules`: for each of the four paths at `base`, the CSS contains `ClassNames::selector(ClassNames::for($path, 'custom', 'base')) . ' { ' . <declaration> . ' }'`, where the declaration is `line-height: var(--t-custom-leading);`, `letter-spacing: var(--t-custom-tracking);`, `font-size: var(--t-custom-size);` or `font-size: var(--t-custom-msize);`. Also assert the `md` rule for size, built the same way. Build every selector with `ClassNames`, never by hand: the real selector carries the `t-` prefix and CSS escaping.
    - New `testLetterSpacingHasNoBreakpointCustom`: for `md` and `lg`, the CSS doesn't contain `ClassNames::selector(ClassNames::for('typography.letter_spacing', 'custom', $bp))`, and it contains neither `--t-custom-tracking-md` nor `--t-custom-tracking-lg`.
    - Rename `testVersionIs35` to `testVersionIs36`.
  - In `BlockStyleEmitterLiteralTest`, new `testUnitlessLineHeightVariable`: a block with `typography.line_height` `{base: {literal, 1.4, ''}, md: {literal, 24, px}}` yields classes `t-leading-custom md:t-leading-custom` (in the emitter's form) and variables `--t-custom-leading: 1.4` and `--t-custom-leading-md: 24px`.
- [ ] **Step 2: Run them and see them fail.** `vendor/bin/phpunit tests/Unit/Render`.
- [ ] **Step 3: Implement.** Update the artifact fixture.
- [ ] **Step 4: Run them and see them pass.** `vendor/bin/phpunit tests/Unit/Render`, then Task 1's round-trip test. Expected: PASS. No commit.

### Task 3: Product grid — title, price and meta on `style_element()`

**Files:**
- Modify: `packages/thallo-commerce/templates/blocks/product-grid.twig`:
  - `card_el` gains `title: style_element('title', 'shop-grid__name-link')`, `price: style_element('price', 'shop-grid__price')` and `meta: style_element('meta', 'shop-grid__labels')`.
  - `part.title`, `part.price` and `part.meta` become `card_el.title.classes`, `card_el.price.classes` and `card_el.meta.classes`.
  - Update the comment above.
- Modify: `packages/thallo-commerce/templates/shop/_grid_card.twig`. The title anchor, price span and labels span use `card_el.title` / `.price` / `.meta` when `card_el` is set, and keep today's `class="…{{ part.x }}"` otherwise, in the same `{% if card_el ?? null %}` form as the badges.
- Test: `tests/Integration/Commerce/ProductGridBlockTest.php`; `tests/Integration/Render/BuiltInTemplatesCustomTargetsTest.php` (no edit: it fails after Task 1 and passes after this task)

**Interfaces:**
- Consumes: Task 1 (title, price and meta become custom-capable through their `typography` capability), Task 2 (the classes).

- [ ] **Step 1: Confirm the guard fails.** Run `vendor/bin/phpunit tests/Integration/Render/BuiltInTemplatesCustomTargetsTest.php`. Expected: FAIL listing `product-grid: title, price, meta`. If it lists any other target, stop and ledger a Ruling (the spec names only these three).
- [ ] **Step 2: Write the failing tests** in `ProductGridBlockTest`:
  - `testTitlePriceAndMetaTakeCustomTypeValues`: with parts `title` size `{literal, 22, px}`, `price` letter spacing `{literal, -1, px}` and `meta` line height `{literal, 1.4, ''}`, the anchor carries `t-size-custom` and `style="--t-custom-size: 22px"`, the price carries `t-tracking-custom` with `--t-custom-tracking: -1px`, and the labels carry `--t-custom-leading: 1.4`. Use the exact attribute order `style_element()` writes.
  - `testTitleKeepsItsHoverClassesOnStyleElement`: a title hover colour still emits its hover class on the anchor, and the stage render still marks the forced-preview target. Copy the assertion form from the existing title hover test.
  - `testAnOlderCardPartialDropsCustomTypeValues`: render with `tests/fixtures/older-templates/shop/_grid_card.twig` and with `blocks/product-grid.twig`, as the existing older-template test does, with the same three literals. The anchor's class is exactly `shop-grid__name-link`, and the HTML contains no `-custom` and no `--t-custom-`.
- [ ] **Step 3: Run them and see them fail.** `vendor/bin/phpunit tests/Integration/Commerce/ProductGridBlockTest.php`.
- [ ] **Step 4: Implement.**
- [ ] **Step 5: Run them and see them pass.** Run the product grid tests and the built-in targets guard. Expected: PASS. Reset and migrate the test DB. No commit.

### Task 4: Admin — units mirror, Unitless label, lift guard; the feature commit

**Files:**
- Modify: `admin/src/style/schema.ts` (`FONT_SIZE`, `LINE_HEIGHT` with `''` first, `LETTER_SPACING`; four `LITERAL_UNITS` entries)
- Modify: `admin/src/editor/inspector/controls/CustomLengthControl.vue` (option text `Unitless` for `''`; `unit in props.units` must hold for `''`; the initial unit is the stored one, `''` included)
- Modify: `admin/src/style/literal.ts`, only if `literalError` or the lift/detach guard assumes a non-empty unit
- Modify: CHANGELOG `[Unreleased]` **Added**: "Font size, line height, letter spacing and a Feature marker's size take custom values on blocks (px, rem, em; a plain number for line height), and the product grid's title, price and meta can take them."
- Modify: docs. Add the four settings' units and limits beside the first release's table (find it with `grep -rn "custom" docs/reference docs/concepts/03-design-view.md docs/guides/05-style-classes.md`), and put a line in `docs/concepts/03-design-view.md` naming them. Then run `php scripts/sync-docs-changelog` only if the changelog page is generated from `[Unreleased]` (check the script; at a cut it is).
- Test: `admin/src/__tests__/custom-length-control.spec.ts`, `admin/src/__tests__/custom-value-contexts.spec.ts`, `admin/src/__tests__/style-schema-parity.spec.ts` (no edit; it passes once the mirror matches)

- [ ] **Step 1: Write the failing tests.**
  - Line height's unit select shows `Unitless` first. Choosing it and entering `1.4` emits `{type:'literal',number:1.4,unit:''}`.
  - A stored `{number:1.4,unit:''}` opens showing `1.4` and `Unitless` (not `px`).
  - Entering `6` with `Unitless` shows "must be between 0.5 and 5" and emits nothing.
  - Letter spacing accepts `-1` px.
  - Lifting a unitless line height onto `typography.size` is refused.
  - In `custom-value-contexts`, Custom shows for the product grid title part when it is in `custom_targets`.
- [ ] **Step 2: Run them and see them fail.** `cd admin && pnpm vitest run src/__tests__/custom-length-control.spec.ts src/__tests__/custom-value-contexts.spec.ts src/__tests__/style-schema-parity.spec.ts`.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run the admin suite and gate.** `pnpm vitest run`, then `pnpm type-check`, then `npx oxfmt <touched files>`. Expected: all pass.
- [ ] **Step 5: Run every check the commit covers**, attached, one at a time: `vendor/bin/phpunit tests/Unit/Contracts tests/Unit/Render tests/Unit/Content`, the round-trip test, `tests/Integration/Commerce/ProductGridBlockTest.php`, `tests/Integration/Render/BuiltInTemplatesCustomTargetsTest.php`; phpcs on the touched PHP files (exit 0); the admin specs and `pnpm type-check`. Reset and migrate the test DB. Diff the touched files before staging.
- [ ] **Step 6: The feature commit** `feat(style): custom font size, line height, letter spacing and marker size`. It contains Tasks 1–4's code, snapshots, tests, docs and the CHANGELOG **Added** entry.

### Task 5: Browser acceptance

**Files:**
- Modify: `scripts/build-custom-values-fixtures`. Add a second page, `type.html` (published render only), built with the builder's existing seeding. It uses each block's `settings.advanced.css_classes` and a site `custom.css` row (saved the way `CustomCssServingTest` saves it) only to give parents and descendants the font sizes the cases need, never for a property under test:
  - **size:** a Container with class `proof-20` (custom.css `.proof-20 { font-size: 20px }`) holding a Text block with size `{literal, 2, em}`.
  - **marker:** a Container with `proof-20` holding a Feature with a number marker and marker size `{literal, 2, em}`.
  - **leading:** two Text blocks, classes `proof-lh` (custom.css `.proof-lh p { font-size: 30px }`), with line height `{literal, 1.4, ''}` and `{literal, 24, px}`.
  - **tracking:** Text blocks with letter spacing `{literal, -0.02, em}` (size 20px) and `{literal, -1, px}`.
  - For the stage swap, a stage page plus a fragment that replaces the `-1px` letter spacing with the preset `wide`, generated the way the existing `fragment.json` is.
  - **older:** a product grid rendered with `tests/fixtures/older-templates/shop/_grid_card.twig` and a title size `{literal, 40, px}`, plus the same grid with no title size.
- Modify: `tools/runtime-browser/tests/custom-values.spec.js` (new `describe('type')`)
- Modify: `.github/workflows/runtime-browser.yml` only if the builder's path list must change (it shouldn't: same builder)

- [ ] **Step 1: Write the failing tests** (computed styles):
  - `a 2em size under a 20px parent is 40px`: the parent is `20px` and the text root is `40px`.
  - `a 2em marker under a 20px parent is 40px`: the marker's parent is `20px` and the marker is `40px`.
  - `a unitless line height follows a larger descendant`: the `p` inside the `1.4` block computes `line-height: 42px`.
  - `a px line height stays fixed`: the `p` inside the `24px` block computes `24px`.
  - `negative letter spacing applies`: `-0.4px` and `-1px`.
  - `a swap to a preset clears the custom letter spacing`: after the fragment, the element has no `t-tracking-custom` class, no `--t-custom-tracking` in its `style`, and computes `0.05 ×` its own computed font size (the `wide` preset).
  - `an older card keeps the theme's title size`: the title anchor's computed `font-size` equals the same anchor's in the grid with no title size, and its class list has no `-custom`.
- [ ] **Step 2: Build the fixtures and run the tests.** The feature commit exists, so these should pass at once. `CACHE_DRIVER=array DB_PGSQL_DATABASE=app_test APP_ENV=testing php scripts/build-custom-values-fixtures`, then `cd tools/runtime-browser && npx playwright test tests/custom-values.spec.js`. Expected: every precondition (the 20px parents, the 30px `p`) passes, and the cases under test pass because Tasks 1–4 are committed. If a precondition fails because the theme sets its own `font-size` or `line-height` there, fix the fixture (a more specific custom.css rule on the parent or descendant only) and ledger it. Never weaken an assertion.
- [ ] **Step 3: Prove the tests can fail.** Temporarily make `customRegistration('typography.size')` return the complete, valid first-release descriptor, `syntax: '<length-percentage>'; inherits: false; initial-value: 0px;`, and rebuild. A partial or invalid descriptor would test a different failure. Expected: the 2em size case fails (a registered length in `em` read by `font-size` on the same element is a dependency cycle). Revert, rebuild and re-run. Expected: PASS. Confirm `git diff` is empty for `StyleCompiler.php`.
- [ ] **Step 4: Rebuild every runtime-browser fixture (the 16 builders) and run the whole suite.** Expected: PASS. Reset and migrate the test DB.
- [ ] **Step 5: Commit** `test(browser): custom type values in Chromium`

### Task 6: Whole-change verification

- [ ] Run PHP in shards, attached, one at a time: `tests/Unit`, `tests/Integration/Render`, `tests/Integration/Content`, `tests/Integration/Commerce`, `tests/Integration/Http`. Then run `vendor/bin/phpcs` on the touched PHP files and check that the exit code is 0. Reset and migrate the test DB.
- [ ] Admin: `pnpm vitest run` and `pnpm type-check`. Rebuild the admin e2e fixtures (`build-builder-proof-fixtures`, `CACHE_DRIVER=array`) and run the product grid stage spec, since its markup changed.
- [ ] Browser: the full `tools/runtime-browser` suite, already run in Task 4. Re-run only if anything changed since.
- [ ] Ledger the results. No commit unless a fix was needed.
