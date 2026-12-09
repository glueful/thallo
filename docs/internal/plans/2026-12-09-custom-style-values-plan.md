# Custom Style Values Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let authors type a length (number + unit) on a block's min-height, width, content width, padding, top/bottom margin, gaps and radius, rendered through fixed classes that read per-element CSS variables.

**Architecture:** `ValueKind::Literal` is admitted on eight property families in block context only. The compiler emits one fixed `custom` class per property and breakpoint plus a registered, non-inheriting `@property` per variable. A new atomic Twig helper, `style_element()`, writes an element's class list and its `style` attribute from one resolution, so a `custom` class never lands without its variable. Every other path (`style_classes()`, `parent_style_classes()`, `PageStyle`, frames) strips literals before resolving.

**Tech Stack:** PHP 8.4, Twig, PHPUnit, Vue 3 + TypeScript (vitest), Playwright (`tools/runtime-browser`).

**Spec:** `docs/internal/superpowers/specs/2026-12-09-custom-style-values-design.md`

## Global Constraints

- Stored shape: exactly `{ "type": "literal", "number": <finite JSON number>, "unit": "<unit>" }`. No other keys. The number is rounded to 3 dp and `-0` is stored as `0`.
- Units and bounds (inclusive), per path:
  - `layout.min_height`: px 0–4000; rem 0–250; vh, svh, dvh 0–100.
  - `width`, `layout.content_width`: px 1–4000; rem 1–250; % and vw 1–100.
  - `spacing.padding.{top,right,bottom,left}`: px 0–1000; rem and em 0–60.
  - `spacing.margin.{top,bottom}`: px −1000–1000; rem and em −60–60.
  - `layout.gap.column`, `layout.gap.row`: px 0–1000; rem and em 0–60.
  - `radius`: px 0–1000; rem 0–60; % 0–50.
- Literal is per path. `aside.padding.*`, `marker.padding`, `marker.radius`, `tabs.*_radius`, `layout.gutter` and `feature.gap` keep rejecting it.
- Blocks only. Page styles, region frames and layout frames reject literal writes, render stored literals as absent, and hide Custom.
- Versions: `StyleSchema::VERSION` 23 → 24; `StyleCompiler::VERSION` 34 → 35.
- Class `ClassNames::for($path, 'custom', $bp)`. Variable `--t-<stem>` at base, `--t-<stem>-md`, `--t-<stem>-lg`. Registration: `@property … { syntax: '<length-percentage>'; inherits: false; initial-value: 0px; }`. Width variables' initial value is the builder's call (Task 3).
- A `custom` class is emitted only by `style_element()`, and only together with its variable on the same element.
- No author text reaches CSS. The server serialises `number` and `unit`.
- Repo rules:
  - A CHANGELOG `[Unreleased]` bullet goes in the same commit as its change.
  - PHP: `export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH` first.
  - Composer: `$S/bin/composer` (S = session scratchpad).
  - Git: `/Library/Developer/CommandLineTools/usr/bin/git`.
  - Gates never run concurrently; suites run attached, in shards.
  - phpcs is judged by its exit code (`vendor/bin/phpcs <files>; echo $?` must print 0).
  - Admin gate: `cd admin && pnpm type-check`. Format only the admin files you touched: `npx oxfmt <files>`.
  - After any DB-backed test run: `$S/bin/composer test:reset-db && $S/bin/composer test:migrate`.
  - After template changes, rebuild the runtime-browser fixtures and run `tools/runtime-browser` locally.
  - No commit trailers. Never push.

## Review Focus

1. **A literal moved to a property that can't take it.** Lift, detach, "apply to all breakpoints" or saving as a style class can carry `{number: 30, unit: '%'}` from width to padding. Expected: the admin refuses before sending, and the server rejects with a message naming the property. Test in Task 9 (lift/detach) and Task 2 (server).
2. **Card copies and stage annotation.** On a card copy, `style_attrs()` skips `id`, and on the stage it adds `thallo-stage-target--x`. Expected: `style_element()` does both exactly as the old pair did. Test in Task 5.
3. **`hover: false` (Rich text without a link).** Expected: `style_element(..., hover: false)` leaves out hover classes as `style_classes` does. Test in Task 5.
4. **Decimal input such as `4.5` and `0.125` rem, and `-0`.** Expected: stored as `4.5`, `0.125` and `0`; rendered as `4.5rem`, `0.125rem`, `0px`; never exponent notation. Test in Task 4 (serialisation).
5. **A style class with a literal applied to an older template's block.** Expected: the class's token-free value is stripped and the theme shows through, with no `custom` class. Test in Task 7.

---

### Task 1: Schema admits `literal` on the eight families

**Files:**
- Modify: `packages/thallo-contracts/src/Style/StyleSchema.php` (VERSION, kinds on §2 paths, new `LITERAL_UNITS` table and accessor)
- Modify: `packages/thallo-contracts/src/Style/PropertyDefinition.php` (no change expected; confirm `kinds` carries Literal)
- Modify: the committed snapshot read by `tests/Unit/Contracts/StyleSchemaSnapshotTest.php`, and `admin/src/style/schema.ts` (the mirror), plus `admin/src/queries/styleSchema.ts` (`StyleValueKind` gains `'literal'`, and the row gains `literal_units`)
- Modify: `packages/thallo-render/src/Http/Controllers/StyleSchemaController.php` (serve `literal_units` per row, `null` when none)
- Test: `tests/Unit/Contracts/StyleSchemaLiteralTest.php` (new)

**Interfaces:**
- Produces:
  - `Thallo\Contracts\Style\LiteralValue::check(string $path, mixed $value): array{0: ?array, 1: ?string}` (new file `packages/thallo-contracts/src/Style/LiteralValue.php`). It is the one rule set for writes and reads: it returns the normalised literal and null, or null and an error message. It checks shape, that the path takes literals at all, the unit against that path's list, bounds, finiteness, rounding and `-0`. Task 2 (writes) and Task 4 (reads) both call it.
  - `StyleSchema::literalUnits(string $path): ?array`, returning `array<string, array{min: float, max: float}>` keyed by unit, or `null` for a path that takes no literal.
  - `StyleSchema::LITERAL_PATHS: list<string>`.
  - The schema endpoint row field `literal_units: Record<string,{min:number,max:number}> | null`.

- [ ] **Step 1: Write the failing tests**
  - `testLiteralIsAdmittedOnExactlyTheSpecPaths`: for every path in `StyleSchema::properties()`, `accepts(ValueKind::Literal)` is true iff the path is in the Global Constraints list.
  - `testUnitsAndBoundsMatchTheSpec`: `literalUnits('spacing.margin.top') === ['px'=>['min'=>-1000,'max'=>1000],'rem'=>['min'=>-60,'max'=>60],'em'=>['min'=>-60,'max'=>60]]`, and one assertion per family from the Global Constraints.
  - `testCustomIsNeverATokenOrChoiceValue`: no choice set and no baseline vocabulary value equals `custom` or ends in `.custom`.
  - `testVersionIs24`.
  - `LiteralValueTest` (new, `tests/Unit/Contracts/LiteralValueTest.php`):
    - `50 %` is valid on `width` and invalid on `spacing.padding.top`;
    - `-12 px` is valid on `spacing.margin.top` and invalid on `spacing.padding.top`;
    - any literal on `aside.padding.top` is invalid;
    - `1.23456` normalises to `1.235`, and `-0.0` to `0`.

- [ ] **Step 2: Run them and see them fail**
  Run: `php vendor/bin/phpunit tests/Unit/Contracts/StyleSchemaLiteralTest.php`. Expected: FAIL (literal not accepted, method missing).

- [ ] **Step 3: Implement.** Add `ValueKind::Literal` to the kinds of the §2 paths only (`[Token, Reset, Literal]` for the token paths, `[Choice, Reset, Literal]` for `layout.min_height`). Add the table and accessor, bump VERSION to 24, regenerate the snapshot, update the admin mirror and type, and serve `literal_units`.

- [ ] **Step 4: Run them and see them pass, plus the snapshot**
  Run: `php vendor/bin/phpunit tests/Unit/Contracts`, then `cd admin && pnpm vitest run src/style && pnpm type-check`. Expected: PASS.

- [ ] **Step 5: Commit** `feat(style): the schema admits literal lengths on eight block properties`

### Task 2: Validator — shape, bounds, normalisation, block-only context

**Files:**
- Modify: `core/src/Content/Style/SettingsValidator.php` (`validate()` gains `bool $literals = false`; `validateSingle` handles Literal)
- Modify the block callers to pass `literals: true`:
  - `core/src/Content/Validation/FieldValidator.php:656` (block settings)
  - `core/src/Content/Http/Controllers/StyleClassController.php:312`
  - every block-type-defaults validator (find with `grep -rn "SettingsValidator" core/src`)
- Leave as is, and test that they reject: `FieldValidator.php:207` (page style), `RegionValidator.php:168`, `LayoutValidator.php:640`.
- Test: `tests/Unit/Content/SettingsValidatorLiteralTest.php` (new); `tests/Integration/Content/CustomStyleValueWritePathsTest.php` (new)

**Interfaces:**
- Consumes: `StyleSchema::literalUnits()`.
- Produces:
  - `SettingsValidator::validate(mixed $settings, StyleCapabilities $caps, ?StyleClassSnapshot $classes = null, ?StyleTargets $targets = null, bool $literals = false): array`.
  - Normalised literal `['type'=>'literal','number'=>float|int,'unit'=>string]`.

- [ ] **Step 1: Write the failing unit tests.** Each asserts the error message names the path.
  - `testAcceptsEachUnitAtItsBounds` (data provider over the table: min, max).
  - `testRejectsOutOfBounds`, for example padding `-1 px` and min-height `101 vh`.
  - `testRejectsUnknownUnit`, for example min-height `%` and padding `vw`.
  - `testRejectsStringNumber` (`"420"`) and `testRejectsCombinedValue` (`value: "420px"`).
  - `testRejectsExtraKeys`.
  - `testRejectsNonFinite`: a NaN or INF injected after decoding.
  - `testNormalisesRoundingAndNegativeZero`: `1.23456 → 1.235`, `-0.0 → 0`.
  - `testRejectsLiteralWithoutBlockContext`: same input, `literals: false` → `'custom values are for blocks'`.
  - `testNonSpecPathStillRejectsLiteral`: `aside.padding.top` → today's `expects a …` message.
  - `testResponsiveMapMixesKinds`: `{base: literal, md: choice}` round-trips.
- [ ] **Step 2: Write the failing integration test.** Write a valid literal through each path and read it back, and write an invalid one through each and expect a 422:
  - entry block settings
  - region (a block inside the region accepts it; the region's own frame `settings.style` rejects it)
  - layout frame (rejects)
  - page style (rejects)
  - style class (accepts)
  - saved section (accepts)
  - block type defaults (accepts)
- [ ] **Step 3: Run them and see them fail.** Run: `php vendor/bin/phpunit tests/Unit/Content/SettingsValidatorLiteralTest.php`, then `php vendor/bin/phpunit tests/Integration/Content/CustomStyleValueWritePathsTest.php`. Expected: FAIL.
- [ ] **Step 4: Implement** `validateSingle`'s literal branch as a call to `LiteralValue::check($def->path, $value)`; there are no rules of its own. Remove the `'reserved value kind "literal"'` branch: Literal is now a known kind. Non-§2 paths fall through to `expects a …`, and §2 paths with `literals: false` get `custom values are for blocks`.
- [ ] **Step 5: Run them and see them pass.** Then reset and migrate the test DB.
- [ ] **Step 6: Commit** `feat(style): validate custom lengths on block style writes; pages, regions and frames refuse them`

### Task 3: Compiler — fixed custom rules and registrations

**Files:**
- Modify: `packages/thallo-render/src/Style/StyleCompiler.php` (VERSION 35; per breakpoint in `rules($bp)` emit `.{bp:}t-<stem>-custom` for each `LITERAL_PATHS` entry; `@property` registrations once at the top; `corners` behaviour)
- Modify: `tests/fixtures/style/compiled-default-artifact.json` (version 35; sha unchanged unless the artifact's hashed inputs change — run the test to find out)
- Test: `tests/Unit/Render/StyleCompilerCustomTest.php` (new)

**Interfaces:**
- Consumes: `StyleSchema::LITERAL_PATHS`, `ClassNames::for()`.
- Produces: `StyleCompiler::customVariable(string $path, string $breakpoint): string`, returning `--t-minh`, `--t-minh-md`, `--t-minh-lg`. Tasks 4 and 5 use it to name variables.

- [ ] **Step 1: Write the failing tests**
  - `testEachLiteralPathHasACustomRulePerBreakpoint`: the artifact contains `.t-minh-custom{min-height:var(--t-minh)}`, and inside the 768px media block `.md\:t-minh-custom{min-height:var(--t-minh-md)}`. Whitespace-insensitive match; one assertion per stem `pt pr pb pl mt mb w cw gapx gapy radius minh`.
  - `testEveryCustomVariableIsRegisteredNonInheriting`: for each `LITERAL_PATHS` entry, its breakpoints are `BREAKPOINTS` if `StyleSchema::property($path)->responsive`, else `['base']` (radius is not responsive). Each resulting variable has exactly one `@property` rule with `inherits: false`. The expected count is derived this way, never hard-coded. Non-responsive paths also get no `md:`/`lg:` custom class.
  - `testCustomWidthKeepsCentringAndGutter`: the `t-w-custom` declarations equal the `t-w-<token>` declarations with the token variable replaced by `var(--t-w)`. Same for `cw`.
  - `testCustomMinHeightMirrorsTheChoiceRule`: `t-minh-custom` declares what `t-minh-half` declares, with the length replaced (including any svh fallback pair, which collapses to the single variable).
  - `testCornersWithACustomRadius`: compile the artifact, then assert the `corners` modifier rules still zero only the unselected corners and contain no `--t-radius` lookup of their own.
  - `testArtifactDoesNotDependOnStoredValues`: `compile()` takes no document input, and its hash is stable across two calls.
  - `testVersionIs35`.
- [ ] **Step 2: Run them and see them fail.** `php vendor/bin/phpunit tests/Unit/Render/StyleCompilerCustomTest.php`
- [ ] **Step 3: Implement.** Reuse `declarations($path, $value)` by passing a sentinel that maps to the custom variable, so each family's extra declarations come along. Width variable initial values are your call; record the choice in a code comment citing spec §3.2.
- [ ] **Step 4: Run them, then the whole compiler suite.** `php vendor/bin/phpunit tests/Unit/Render/StyleCompilerCustomTest.php tests/Unit/Render/StyleCompilerTest.php`. Expected: PASS after the fixture version bump.
- [ ] **Step 5: Commit** `feat(render): compile one custom class and registered variable per property and breakpoint`

### Task 4: Emitter — one resolution yields classes and variables

**Files:**
- Create: `packages/thallo-render/src/Style/ElementStyle.php` (readonly value: `list<string> $classes`, `array<string,string> $variables` ordered, `array<string,string> $attributes`)
- Create: `packages/thallo-render/src/Style/LiteralAvailability.php` (static `strip(array $record, string $path): array`, modelled on `PaletteAvailability::strip`)
- Modify: `packages/thallo-render/src/Style/BlockStyleEmitter.php`
- Test: `tests/Unit/Render/BlockStyleEmitterLiteralTest.php` (new)

**Interfaces:**
- Consumes: `StyleCompiler::customVariable()`, `ClassNames::for()`, `StyleSchema::literalUnits()`.
- Produces:
  - `BlockStyleEmitter::elementFor(array $settings, StyleTargets $targets, string $target, array $classDefinitions = [], ?FontLibrarySnapshotView $fonts = null, ?Palette $palette = null, bool $hover = true): ElementStyle`.
  - `classesFor(...)` keeps its signature and **strips literals from the instance and every class definition before resolving**, so `style_classes`, `parent_style_classes`, `PageStyle` and frames never emit `custom`.
  - `BlockStyleEmitter::serialise(string $path, array $literal): ?string`: `'420px'`, or null when `LiteralValue::check($path, $literal)` fails (fail-safe read, using the same rules as writes).

- [ ] **Step 1: Write the failing tests**
  - `testBaseLiteralEmitsClassAndVariable`: min-height `{base: 420px}` gives classes `['t-minh-custom', 'md:t-minh-custom', 'lg:t-minh-custom']` (resolved emission for the layout group) and variables `['--t-minh'=>'420px','--t-minh-md'=>'420px','--t-minh-lg'=>'420px']`.
  - `testExactOnlyPropertyEmitsOnlyWhereDeclared`: padding-top `{md: 18px}` gives `['md:t-pt-custom']` and `['--t-pt-md'=>'18px']`.
  - `testPresetAtMdStopsTheVariableThere`: min-height `{base: 420px, md: screen}`. `md` and `lg` get `t-minh-screen`, and the variables are only `--t-minh`.
  - `testStyleClassLiteralResolvesOntoTheElement`, and `testBlockPresetBeatsClassLiteral`.
  - `testResetEmitsNoVariable`.
  - `testInvalidStoredLiteralRendersNothing`: `{number: 9999, unit: 'vh'}` and `{unit: 'pt'}` produce no class and no variable, and nothing is thrown.
  - `testStoredLiteralValidElsewhereRendersNothingHere`:
    - padding-top `{base: 50 %}` (valid on width) renders nothing;
    - padding-top `{base: -12 px}` (valid on margin) renders nothing;
    - `aside.padding.top` with any literal (never admitted) renders nothing;
    - control: the same values on `width` and on `spacing.margin.top` render.
  - `testClassesForNeverEmitsCustom`: the same settings through `classesFor()` produce no `-custom` class; a class token beneath the literal shows through.
  - `testPageStyleIgnoresLiterals`: use the real nested record, `PageStyle::classes(['spacing' => ['padding' => ['top' => ['base' => <literal 12px>]]]])` — confirm the shape against `PageStyle` and an existing PageStyle test before writing. The result contains no `custom`.
    - Control in the same test: the same record with `['type'=>'token','value'=>'spacing.lg']` yields `t-pt-lg`, so the assertion can't pass merely because the path never resolved.
  - `testSerialisation` (Review Focus 4): `4.5 rem → '4.5rem'`, `0.125 → '0.125rem'`, `-0 → '0px'`, `1e-3 → '0.001px'`.
- [ ] **Step 2: Run them and see them fail.** `php vendor/bin/phpunit tests/Unit/Render/BlockStyleEmitterLiteralTest.php`
- [ ] **Step 3: Implement.**
  - `elementFor` runs the same loop as `classesFor`. A resolution whose value is a literal maps to `ClassNames::for($path, 'custom', $bp)` plus a variable entry.
  - `classesFor` becomes `LiteralAvailability`-stripped input followed by the shared loop.
  - Attributes: move `attrsFor`'s `advanced.*` logic into `elementFor`'s `attributes`, and keep `attrsFor` as a thin wrapper for existing callers.
- [ ] **Step 4: Run them, plus `tests/Unit/Render/BlockStyleEmitterTest.php` and `BlockStyleEmitterPaletteTest.php`.** Expected: PASS.
- [ ] **Step 5: Commit** `feat(render): resolve a target's classes and custom variables in one pass`

### Task 5: `style_element()` — the atomic helper with merged sources

**Files:**
- Modify: `packages/thallo-render/src/RenderContextExtension.php` (register the Twig function, `is_safe: html`)
- Modify: `packages/thallo-render/src/Templates/TemplatePolicy.php` (add `'style_element'` to `FUNCTIONS`; `CACHE_VERSION` 32 → 33, so sandboxed compiled templates recompile)
- Test: `tests/Integration/Render/StyleElementTest.php` (new); `tests/Integration/Render/StyleElementSandboxTest.php` (new)

**Interfaces:**
- Consumes: `BlockStyleEmitter::elementFor()`, `withoutValuesSetIn()`, `withHoverOf()` (existing, in RenderContextExtension).
- Produces: the Twig function `style_element(string target, string base = '', ?string over = null, list<string> also = [], ?string parent = null, bool hover = true): string`. It returns ` class="<base> <classes…>"`, followed by ` style="<vars>"` when any variables exist, followed by the advanced attributes. Arguments:
  - `over`: as in `style_classes()`, meaning `target` drawn under part `over`.
  - `also`: further sources drawn on the same element after `target`. Navigation passes `['current']`.
  - `parent`: the parent block's part drawn beneath `target` (Social links' `icon`). The parent's values that `target` sets are subtracted, as `parent_style_classes()` does.
  - Variables merge in source order. Because the layering subtracts, at most one source contributes per path and breakpoint.
  - The memo key is `[frame id, target, over, also, parent, hover]`.

- [ ] **Step 1: Write the failing tests.** Render small inline Twig templates through the real environment, with a block in frame.
  - `testParentLiteralChildPreset`: the parent `icon` part has padding `12px` and the child `icon` part has padding `spacing.sm`. The element gets `t-pt-sm` and no `--t-pt`.
  - `testParentPresetChildLiteral`: the element gets `t-pt-custom` and `--t-pt:12px`.
  - `testChildResetOverParentLiteral`: the element gets the reset class and no variable.
  - `testNavigationCurrentLiteralOverItemLiteral`: `item` radius `4px`, `current` radius `8px`. Exactly one `--t-radius:8px`.
  - `testNavigationItemLiteralCurrentSilent`: the active item keeps `--t-radius:4px`.
  - `testExactlyOneStyleAttribute`: `substr_count($html, ' style="') === 1` for every case above.
  - `testCardCopyOmitsId` (Review Focus 2): `advanced.anchor` set, rendered as a card copy, gives no `id=`.
  - `testStageAnnotationClassPresent`: with annotation on, the class list includes `thallo-stage-target--root`.
  - `testHoverFalseOmitsHoverClasses` (Review Focus 3).
  - `testNoStyleAttributeWithoutLiterals`.
  - `testBaseArgumentIsEscaped`: `base` = `x" onmouseover="a` renders as `class="x&quot; onmouseover=&quot;a …"`, with no new attribute. `base` is always escaped, because the helper's output is trusted HTML.
  - `testAttributeValuesAreEscaped`: an `advanced.accessibility.label` of `a"b<c` and a `data-*` value with quotes come out entity-escaped, as `style_attrs` does today.
  - `StyleElementSandboxTest::testDatabaseTemplateUsingStyleElementSavesAndRenders`: save a theme block template that uses `style_element('root', 'x')` through the real template save path (sandbox and policy). It's accepted, and the rendered page carries the class and variable. A control template that calls a non-allowlisted function is still refused.
- [ ] **Step 2: Run them and see them fail.** `php vendor/bin/phpunit tests/Integration/Render/StyleElementTest.php`
- [ ] **Step 3: Implement.** Mirror `styleClasses()`'s `over` handling and `parentStyleClasses()`'s subtraction, but resolve through `elementFor` so the variables follow the same subtraction.
- [ ] **Step 4: Run them and see them pass.** Then reset and migrate the test DB.
- [ ] **Step 5: Commit** `feat(render): style_element() writes an element's classes and custom variables together`

### Task 6: Linter — `style_element` draws a target; advisory for custom-capable targets

**Files:**
- Modify: `packages/thallo-render/src/Templates/TargetLint.php` (treat `style_element` like `style_classes` for "target is drawn")
- Modify: `packages/thallo-render/src/Templates/TemplateLinter.php`:
  - `starterFor()` emits `<div{{ style_element('<t>', 'thallo-block thallo-block-<type>') }}>` for the outer element and `<div{{ style_element('<t>') }}>` for inner ones.
  - New `customValueTargets(string $source, string $name, StyleTargets $targets): array{supported: list<string>, unsupported: list<string>}`. A target counts as supported when every element drawing it in the source uses `style_element`, and as unsupported when it can hold a §2 path but at least one drawing uses `style_classes`.
- Modify: the template save response (find the controller that calls `BlockTemplateTargetChecker::problems`), adding a non-blocking `warnings: list<string>` that names unsupported targets: `"<target>: custom values will not apply until this element uses style_element()"`.
- Test: `tests/Unit/Render/TemplateLinterCustomTargetsTest.php` (new)

**Interfaces:**
- Produces: `TemplateLinter::customValueTargets(...)`. Task 9 reads it through the block type payload, `custom_targets: list<string>` (= `supported`).
  - Add that field where the block type's style `targets` are serialised for the admin: find the response DTO with `grep -rn "targets" core/src/Content/Http` and add it there, with its OpenAPI attribute.
  - Then splice the operation into `docs/openapi.json` (memory: `docs:openapi` needs `CACHE_DRIVER=array`, then hand-splice the changed operations), and regenerate or splice `admin/src/api/schema.d.ts`.
  - The OpenAPI gate test must pass.

- [ ] **Step 1: Write the failing tests.** `customValueTargets` returns:
  - `supported: ['root']` for `<div{{ style_element('root') }}>`.
  - `unsupported: ['root']` for `<div class="{{ style_classes('root') }}"{{ style_attrs('root') }}>`.
  - `unsupported` for two elements drawing `root`, only one through `style_element`.
  - neither list, for a target that holds no §2 path.

  Also: the starter template passes `lint()`, and `TargetLint` accepts `style_element` as drawing the target.

  Against the real registered declarations and templates:
  - `navigation`: `current` is drawn through `also: ['current']` and is in `supported` after Task 7. Before Task 7, `style_classes('current')` draws it.
  - `testOverWithoutAlsoDoesNotDraw`: a template whose only reference to `current` is `style_element('item', 'x', over: 'current')` leaves `current` undrawn, so `TargetLint` reports it. The same holds for `style_classes('item', 'current')` alone.
  - `social_links`: `icon` is `supported` when `social_link.twig` uses `style_element('icon', …, parent: 'icon')`.
  - A DB child-template override of `social_link` that still uses `parent_style_classes('icon','icon') ~ style_classes('icon')` makes `icon` `unsupported` for both types.
- [ ] **Step 2: Run them and see them fail.**
- [ ] **Step 3: Implement** by walking Twig nodes and collecting **every source** each call draws:
  - for `style_element`: the `target` and each entry of `also` are drawn; `parent` names the parent block's part drawn beneath (attributed below);
  - `over` (on `style_element` or as `style_classes()`'s second argument) only suppresses the lower source's values. It does **not** draw the part it names;
  - for `style_classes`: its first argument only;
  - for `parent_style_classes`: the parent part.

  A part drawn through a `parent` source is attributed to the **parent** block type. Its support is decided from the child template that renders it (Social link's template decides Social links' `icon`), so `customValueTargets` for a parent type consults the child types the registry says render its parts.
- [ ] **Step 4: Run them and see them pass,** together with `tests/Unit/Render/TemplateLinter*`.
- [ ] **Step 5: Commit** `feat(templates): style_element() draws a target; warn where custom values cannot apply`

### Task 7: Built-in templates move to `style_element()`; safety for older templates

**Files:**
- Modify: every first-party template that draws a target whose paths include a §2 path. That means the block templates **and the partials they pass part classes into**:
  - `packages/thallo-render/themes/default/templates/` (blocks and partials);
  - `packages/thallo-commerce/templates/blocks/` (about 20, including `product-grid.twig:23`, which builds a `part` map, `card: style_classes('card'), card_attrs: style_attrs('card'), …`, and hands it to a shared card partial);
  - `packages/thallo-account/templates/blocks/`;
  - `packages/thallo-search/templates/blocks/`.

  Inventory them with `grep -rl "style_classes\|style_attrs" packages --include='*.twig'`, excluding tests. For part maps passed to partials, each entry becomes one `style_element()` string (`card: style_element('card', 'product-card')`), and the partial writes it as the element's whole attribute set (`<article{{ part.card }}>`). It never concatenates it into another `class=""`. Find them by writing Step 1's first test first: its failure message lists each built-in block's `unsupported` targets. Done when every list is empty. Includes `container.twig`, `navigation.twig:85` (`style_element('item', base, over: 'current', also: ['current'])` on the active branch) and `social_link.twig:10` (`style_element('icon', base, parent: 'icon')`).
- Modify: the CHANGELOG `[Unreleased]` with a **Changed** bullet (the upgrade note): theme authors replace `class="…{{ style_classes('x') }}"{{ style_attrs('x') }}` with `{{ style_element('x', '…') }}` on targets that take padding, margin, width, content width, gaps, radius or minimum height. Until they do, custom values there are ignored.
- Modify: `docs/` theming guide (find the page documenting `style_classes`) with the same note and the helper's arguments.
- Test: `tests/Integration/Render/BuiltInTemplatesCustomTargetsTest.php` (new); `tests/Integration/Render/CustomValueOlderTemplateTest.php` (new); `tests/Integration/Render/CustomValueParityTest.php` (new)

**Interfaces:**
- Consumes: `style_element()` (Task 5) and `customValueTargets()` (Task 6).

- [ ] **Step 1: Write the failing tests**
  - `testEveryBuiltInTemplateSupportsCustomValuesOnEveryCapableTarget`: for each registered built-in block type, `customValueTargets(...)['unsupported'] === []`.
  - `testOlderTemplateKeepsThemePadding`: a DB theme template `<div class="x{{ style_classes('root') }}"{{ style_attrs('root') }}>` whose theme CSS sets padding 24px. With block literal padding `12px`, the HTML has no `-custom` class and no `style=`. Repeat with the literal supplied by a style class (Review Focus 5).
  - `testConditionalAttributeNeverSplitsClassFromVariable`: a template with `style_classes('root')` plus `{% if flag %}{{ style_attrs('root') }}{% endif %}`. With `flag` false and with it true, there's no `-custom` class.
  - `testTwoElementsSharingATarget`: one element uses `style_element('root')` and gets class and variable; the other uses `style_classes('root')` and gets neither.
  - `testProductGridCardsCarryCustomPaddingAndRadius`: a product grid with `parts.card` padding-top `16px` and radius `6px`, rendering 3 cards. Every card element has `t-pt-custom` and `t-radius-custom`, and exactly one `style="…--t-pt:16px…--t-radius:6px…"`. `substr_count` of ` style="` per card element is 1. Repeat the shape for one Account and one Search template that draws a capable target.
  - `testEveryFirstPartyTemplateSupportsCustomValues`: extends the first test to the Commerce, Account and Search block types (their packages registered in the test kernel).
  - `testPublicAndFragmentRenderMatch`: the same container with min-height `{base: 420px, md: 50vh}` renders identical markup through the public renderer and `FragmentRenderer`.
- [ ] **Step 2: Run them and see them fail.**
- [ ] **Step 3: Implement.** Migrate the templates. Each element keeps its existing base classes, passed as `base`.
- [ ] **Step 4: Run them and see them pass.** Then run the Render integration shard, attached: `php vendor/bin/phpunit tests/Integration/Render`. Every existing markup assertion that changes only because attribute order moved gets its expectation updated; anything else is a regression. Reset and migrate the test DB.
- [ ] **Step 5: Commit** `feat(templates): built-in blocks take custom values through style_element()`

### Task 8: Runtime-browser proofs

**Files:**
- Create: `scripts/build-custom-values-fixtures` (modelled on `scripts/build-hover-fixtures`). It renders a page with:
  - a container with min-height 420px holding a nested container with no value;
  - a container with padding-top `{base: 8px, md: 40px}`;
  - a stage fixture.
- Create: `tools/runtime-browser/tests/custom-values.spec.js`
- Modify: `.github/workflows/runtime-browser.yml`: add `scripts/build-custom-values-fixtures` to **both** `paths:` filters (the lists around lines 11 and 54 that name the other builders), and add a build step beside the other `build-*-fixtures` steps so CI builds the fixtures before Playwright.
- Rebuild the fixtures of every existing spec whose templates changed in Task 7 (memory: removed or renamed template classes break specs), and run the whole runtime-browser suite.

- [ ] **Step 1: Write the spec.** Each check is a Playwright test:
  - `getComputedStyle(outer).minHeight === '420px'`, and the nested container's `minHeight` isn't `420px`;
  - at 375px width `paddingTop === '8px'`, at 1024px `'40px'`;
  - on the stage fixture, drive the **real** preview bridge (`packages/thallo-render/assets/preview/preview-bridge.js`) the way the admin does: post the same refresh/apply message the stage sends, modelled on `typography-bridge.spec.js` and `empty-block.spec.js`, with a served fragment where min-height is `half`. Don't replace DOM in the test. Then assert:
    - the bridge posts `stage-refreshed` with `mode` other than `reload`;
    - the stage document wasn't reloaded (`window.__marker = 1` set before is still 1 after, and the frame's `performance.getEntriesByType('navigation').length` is unchanged);
    - the block no longer has `--t-minh` in its `style` and no `t-minh-custom` class;
    - its computed `minHeight` follows `half`.
- [ ] **Step 2: Build the fixtures and see the spec fail before Task 7's templates are in.** If they're already in, see it pass and record that in the ledger. Run: `CACHE_DRIVER=array php scripts/build-custom-values-fixtures && cd tools/runtime-browser && npx playwright test tests/custom-values.spec.js`.
- [ ] **Step 3: Rebuild every runtime-browser fixture, then run the full suite.** Expected: all pass.
- [ ] **Step 4: Commit** `test(browser): custom values apply per element and breakpoint and clear on the stage`

### Task 9: Admin — the Custom control, availability and contexts

**Files:**
- Modify: `admin/src/style/types.ts` (adds `{ type: 'literal'; number: number; unit: string }`)
- Modify: `admin/src/style/resolver.ts`, `detach.ts`, `lift.ts` (carry literals; refuse to place a literal on a path whose `literal_units` lacks its unit — Review Focus 1)
- Create: `admin/src/editor/inspector/controls/CustomLengthControl.vue` (number input plus a unit select from `literal_units`, with an inline message from the bounds; nothing is emitted while the value is invalid)
- Modify: `TokenScaleControl.vue` and `ChoiceControl.vue` (a **Custom** entry when the row has `literal_units` and the context allows it), `ResponsiveField.vue` (pass-through)
- Modify: the inspector context. Custom shows only when editing a block (`BlockInspector`) **and** the target is in the block type's `custom_targets`. When the target isn't, the entry is disabled with "This block's template needs updating to use custom values", and a stored literal shows as not applied. Hidden in `PageStylesSection.vue`, region frame styles and layout frame styles.
- Modify: the style class editor (`classLayoutSections.ts` and the spacing/width sections) and block type defaults (`BlockTypeStyleSettings.vue`) to offer the same control. Style classes have no single target, so availability doesn't apply there.
- Modify: CHANGELOG `[Unreleased]` with an **Added** bullet for the Custom option (properties, units, blocks only).
- Modify: the `docs/guides/` Style and Layout pages (the Custom option, units and limits); `docs/operations/06-security.md` (custom values are one more reason `style-src` keeps `'unsafe-inline'`); the visual builder spec §1.1 and §2.5 amendments, pointing to the custom values spec.
- Tests:
  - `CustomLengthControl.spec.ts` (new)
  - the existing specs of the touched controls
  - `lift.spec.ts` and `detach.spec.ts` cases
  - the inspector context specs

- [ ] **Step 1: Write the failing specs**
  - the control lists only the row's units: min-height has no `%`;
  - `101 vh` on min-height shows `Between 0 and 100` and emits nothing;
  - `12 px` emits `{type:'literal',number:12,unit:'px'}`;
  - `4.5` rem emits `4.5`;
  - Custom is absent in `PageStylesSection`;
  - it's disabled with the message when the target isn't in `custom_targets`;
  - lifting a `%` width literal onto padding is refused.
- [ ] **Step 2: Run them and see them fail.** `cd admin && pnpm vitest run <the spec files>`
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run the admin suite and gate.** `pnpm vitest run`, then `pnpm type-check`, then `npx oxfmt <touched files>`. Expected: all pass.
- [ ] **Step 5: Commit** `feat(admin): a Custom length option on block style properties`

### Task 10: Whole-change verification

- [ ] Run PHP in shards, attached, one at a time: `tests/Unit`, `tests/Integration/Render`, `tests/Integration/Content`, `tests/Integration/Http`. Then run `vendor/bin/phpcs` on the touched PHP files and check that the exit code is 0. Reset and migrate the test DB.
- [ ] Admin: `pnpm vitest run` and `pnpm type-check`.
- [ ] Browser: the full `tools/runtime-browser` suite.
- [ ] Confirm `skeleton/.env.example` is untouched; this feature adds no env.
- [ ] Ledger the results. No commit unless a fix was needed.
