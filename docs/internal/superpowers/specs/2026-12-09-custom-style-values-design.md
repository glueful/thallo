# Custom style values — design

Date: 2026-12-09. Status: draft for approval. Scope: blocks and their parts.

## Intent

Developers coming to Thallo from other CMSs expect to type a value: a container 420px tall, 18px
of padding, a 6px corner. Today every managed style value is a token or a preset (`spacing.lg`,
`width.prose`, `half`). A designer can live inside that scale; a developer porting an existing
design cannot, and the only escape hatch (Advanced › CSS classes plus the site's Custom CSS) sits
outside the panel they are working in. This design lets an author type a length on the
properties developers reach for first, without giving up what the token system buys: a bounded,
cacheable compiled stylesheet, server-validated documents, and one cascade.

## Goals

- A **Custom** option beside the presets on the first-release properties (§2), taking a number
  and a unit.
- The value behaves exactly like a token through the whole cascade: style classes, block
  overrides, parts, breakpoints, reset.
- The compiled stylesheet does not grow with what authors type.
- Every write path validates; the server writes the CSS; nothing an author types reaches the page
  as CSS text.

## Non-goals (first release)

- Expressions: `calc()`, `clamp()`, `min()`, `max()`, `var()`. Developers who need them keep using
  Custom CSS.
- Custom values for hover states.
- Properties outside §2 (font size, line height, aside and marker padding, gutter, border width,
  …). They can follow the same pattern later, one property at a time.
- Custom colours. Colours keep the palette.
- Page styles, region frames and layout frames (the page's main area, the header, the footer).
  Decided 2026-12-09: blocks and their parts only for now. These surfaces share the block emitter
  (`PageStyle::classes()` calls `BlockStyleEmitter`, and layout frames call `PageStyle`) and the
  `SettingsValidator`, so the exclusion is an explicit context, not a side effect (§4.1).

## Anti-goals

- Any route by which typed text becomes CSS text (a unit or number that is not re-serialised by
  the server).
- A value that leaks: into a nested block, into another breakpoint, or past a switch back to a
  preset.
- A stylesheet that is rebuilt or grows per saved value.

## Approaches considered

| | How | Trade-off |
|---|---|---|
| **A. Custom value through a CSS variable** (chosen) | One fixed class per property and breakpoint (`t-minh-custom`) reads a per-element variable (`--t-minh`) that the element carries in a `style` attribute. | Stylesheet size fixed; pages cache as before. Needs a `style` attribute on every target that takes a custom value. |
| B. Arbitrary classes | `t-minh-[420px]` compiled into a per-site sheet on save. | No inline styles, but a second compile pipeline with deduplication and garbage collection. |
| C. Document the escape hatch | Advanced › CSS classes plus Custom CSS. | No build; does not meet the intent. |

A was chosen (2026-12-09): it fits the existing utility-class compiler, and the visual builder
spec already reserved the value kind for it (§1).

## 1. The value

The visual builder spec (§1.1) reserved a `literal` value kind: "accepted by the type grammar,
rejected by validation until a schema version admits it". This design admits it.

```json
{ "type": "literal", "number": 420, "unit": "px" }
```

- `number` is a JSON number: finite, at most 3 decimal places (the server rounds to 3 and stores
  the rounded value), `-0` stored as `0`.
- `unit` is a lower-case string from the property's own unit list (§2).
- No other keys. A string `number` (`"420"`), a combined value (`"420px"`), an unknown unit, a
  number outside the property's bounds, NaN or infinity are rejected with a message naming the
  property.
- `ValueKind::Literal` joins the `kinds` of each §2 property **path** only, not of a token
  domain. Paths that share a domain (`aside.padding.*`, `marker.padding`, `marker.radius`,
  `tabs.*_radius`, `layout.gutter`, `feature.gap`) keep rejecting it, with today's "expects a …"
  message.
- `StyleSchema::VERSION` 23 → 24.

A responsive property stores literals in its sparse breakpoint map like any other value:
`{"base": {"type":"literal","number":420,"unit":"px"}, "md": {"type":"choice","value":"screen"}}`.

## 2. Properties, units and bounds

| property path(s) | units | bounds | negative |
|---|---|---|---|
| `layout.min_height` | `px`, `rem`, `vh`, `svh`, `dvh` | px 0–4000; rem 0–250; viewport units 0–100 | no |
| `width`, `layout.content_width` | `px`, `rem`, `%`, `vw` | px 1–4000; rem 1–250; `%` and `vw` 1–100 | no |
| `spacing.padding.{top,right,bottom,left}` | `px`, `rem`, `em` | px 0–1000; rem/em 0–60 | no |
| `spacing.margin.{top,bottom}` | `px`, `rem`, `em` | px −1000–1000; rem/em −60–60 | yes |
| `layout.gap.column`, `layout.gap.row` | `px`, `rem`, `em` | px 0–1000; rem/em 0–60 | no |
| `radius` | `px`, `rem`, `%` | px 0–1000; rem 0–60; `%` 0–50 | no |

Why these lists:
- No `%` on min-height: a percentage minimum height resolves against a parent height that is
  usually auto, so it silently does nothing.
- No `%` on padding, margin or gaps: padding and margin percentages resolve against the
  containing block's *width* even vertically, and gap percentages resolve against the content
  box in that gap's own axis, so a row gap's percentage depends on a height that is usually
  indefinite (and then behaves as zero). Both surprise authors; `px`, `rem` and `em` do not.
- `em` only where it follows the element's own type (spacing, gaps); not on widths and heights,
  where `rem` is the predictable relative unit.
- Bounds stop accidents (a 40000px margin) rather than encode design taste.

The table lives once, in the contracts package (`StyleSchema`, beside the property definitions),
and is served to the admin through the existing style schema endpoint so the two never disagree.

## 3. Rendering

### 3.1 Classes and variables

Each §2 property gets one class per breakpoint, named by the existing `ClassNames::for($path,
'custom', $breakpoint)`: `t-minh-custom`, `md:t-minh-custom`, `lg:t-minh-custom`. (No token domain
or choice set uses the value `custom` today; a schema test keeps it that way.)

Each class reads its own breakpoint's variable:

```css
.t-minh-custom          { min-height: var(--t-minh); }
@media (min-width:768px)  { .md\:t-minh-custom { min-height: var(--t-minh-md); } }
@media (min-width:1024px) { .lg\:t-minh-custom { min-height: var(--t-minh-lg); } }
```

The declaration is whatever the property's existing rule declares, with the token variable (or,
for `layout.min_height`, which is a choice property compiled from `CHOICE_DECLARATIONS` and its
special cases, the preset's length) replaced by the custom variable. Properties whose rules carry extra declarations keep them: `width`
and `layout.content_width` keep their centring and gutter declarations; `radius` keeps working
with the `corners` modifier. Today that modifier zeros the unselected corners and leaves the
selected ones to the radius rule; the required behaviour with a custom radius is the same — the
selected corners take the custom value, the others are square — with no extra variable lookup.

The compiler emits these rules once, as part of the fixed artifact. `StyleCompiler::VERSION`
34 → 35.

### 3.2 No leaks: registered, non-inheriting variables

Custom properties inherit by default, so a container's `--t-minh` would reach a nested block
that also uses `t-minh-custom` but set no value of its own. Every custom variable is registered
in the compiled artifact:

```css
@property --t-minh    { syntax: '<length-percentage>'; inherits: false; initial-value: 0px; }
@property --t-minh-md { syntax: '<length-percentage>'; inherits: false; initial-value: 0px; }
```

so a value applies only on the element that sets it. `@property` is supported in all current
browsers.

A registered property supplies its `initial-value` wherever it is not set, so a `custom` class on
an element that does not carry the matching variable would apply that initial value (for example
`min-height: 0px` or `padding-top: 0px`) and override the theme. It is not "no effect". The design
therefore never lets that happen (§3.4.2): a `custom` class is emitted only where its variable is
emitted too. The initial values (`0px`; widths left to the builder) only matter as a backstop.

### 3.3 Which breakpoints carry a variable

Which properties emit exactly and which emit resolved is read from the emitter's existing
`emitsResolved()`, not restated.

The element carries a variable for every breakpoint at which the emitter emits a `custom` class,
holding that breakpoint's resolved value:

- Exact-only properties (spacing, radius, width): a class and a variable only where a literal is
  declared.
- Resolved-emission properties (the `layout` group, so min-height, gaps and content width): the
  emitter emits a class at every breakpoint the value resolves at, including inherited ones. A
  literal inherited from `base` to `md` therefore emits `md:t-minh-custom` **and**
  `--t-minh-md` with the inherited value.

One variable per breakpoint, read only by that breakpoint's class, means a value set for one
screen size cannot leak into another.

### 3.4 The `style` attribute

This amends the visual builder spec §2.5 ("the managed settings system emits no inline styles"):
the emitter now writes one `style` attribute holding custom variables only. Templates still may not
write `style=` themselves; the linter's existing ban stays.

Classes and variables come from **one resolution pass**. Today `attrsFor(settings, targets,
target)` sees only `advanced.*` and has no resolver or class definitions, so it cannot know a
class-supplied or inherited literal. The emitter's API changes so a single call resolves the
target once and returns both its classes and its custom variables (for example a result object
with `classes` and `variables`), and the helpers read the same result (any memoisation keys on the
full source list, §3.4.1). Every caller of `classesFor()` moves to it.

The target's custom variables are emitted as one `style` attribute (`style="--t-minh:420px;--t-minh-md:50vh"`), serialised by the server from the stored
number and unit only. `style_attrs()` already escapes attribute values.

Many targets render `style_classes('x')` without `style_attrs('x')` today (about 44 targets take
classes; about 16 emit attributes). Every element in a built-in template that draws a target able
to hold a §2 property must take custom values through the mechanism §3.4.2 requires (for example
the atomic element helper):

- Update the built-in templates.
- The template linter reports, as an advisory on save, a target able to hold a §2 property that no
  element draws through that mechanism, so theme authors learn custom values will not apply there.
  The advisory informs; rendering safety never depends on it (§3.4.2).
- Templates already stored (theme templates and custom block types in the database) are not
  rewritten; they render as §3.4.2 describes.
- The linter's starter template uses the mechanism.

#### 3.4.1 One attribute per element

Some elements draw several style sources at once:
- Navigation's active link: `style_classes('item', 'current') ~ style_classes('current')`.
- A Social link: `parent_style_classes('icon', 'icon') ~ style_classes('icon')` (the parent's
  `icon` part, then the child's own).

Writing `style_attrs()` beside each source would give the element duplicate `style` attributes;
writing it for one would drop the others' variables. So:

- An element carries **one** `style` attribute holding the variables of every source its classes
  came from.
- Precedence matches the classes exactly. Classes already resolve layering by subtraction: the
  lower source loses the values the upper one sets (`withoutValuesSetIn`, for `over` and for a
  parent part under the child's own). Variables use the same subtraction on the same inputs, so
  for any property and breakpoint at most one source contributes, and it is the one whose class
  is emitted.
- The helper takes the element's sources in the same form as the class helpers, including
  `over` and the parent-part form (exact Twig signature left to the builder; for example
  `style_attrs('item', over: 'current', also: ['current'])` or a dedicated element helper).
- Any memoisation keys on the full source list, including `over` and the parent part, not on frame
  and target alone.

Required cases (tests): parent literal → child preset (child's class, no parent variable); parent
preset → child literal; child reset over a parent literal (no variable); Navigation's active item
where `current` sets a literal over `item`'s, and where `item` has a literal `current` leaves alone.

#### 3.4.2 Targets that cannot carry the variable

A target whose template does not emit the attribute for it (an existing theme or custom block type
template saved before this release) cannot take a custom value safely. For such a target:

- The renderer treats its literals as unavailable, the way an unconfigured brand colour is today
  (`PaletteAvailability::strip`): literals are removed from every layer for that target before
  resolving, so the next layer down shows through — a class's token, else the theme. No `custom`
  class is emitted, so nothing is overridden. This includes literals supplied by a style class.
- **Support is established per rendered element, not per template.** Finding both helpers in a
  template's source proves nothing: a `style_attrs()` inside an `{% if %}`, or two elements drawing
  the same target where only one writes the attribute, would still put a `custom` class on an
  element without its variable. (`TargetLint` examines Twig nodes, not HTML elements, and cannot
  establish the pairing.) The contract is: a `custom` class reaches an element only if the same
  render writes its variables onto that same element. Wherever that pairing cannot be guaranteed,
  literals are unavailable for that element and are removed before resolution.
- The plan chooses the mechanism, provided it guarantees the contract by construction. One that
  does: an **atomic element helper** that writes the class list and the `style` attribute
  together, from one resolution, for all of the element's sources (§3.4.1). Under it, the existing
  `style_classes()` and `parent_style_classes()` strip literals before resolving and so never emit
  a `custom` class, and older templates keep exactly their current output, while built-in
  templates move to the atomic helper on targets that take §2 properties. The editor's
  "unavailable" state (next bullet) then comes from whether the type's template uses the atomic
  helper for that target; that read only drives the editor's message, never what renders.
- The editor shows the Custom option on such a target as unavailable, with a message that the
  block's template needs updating, and shows any stored literal as not applied.
- The upgrade note (CHANGELOG and the theming guide) tells theme authors to add the attribute
  beside `style_classes()` on targets that take these properties, and that until they do, custom
  values on those targets are ignored.

Tests:
- an unchanged older template whose theme gives the target non-zero padding keeps that padding
  when the block — and, separately, a style class on it — sets a custom padding;
- a template that writes the attribute only inside a conditional: with the condition false, the
  element carries no `custom` class and the next layer shows through; with it true (where the
  mechanism allows that form at all), class and variable arrive together;
- two elements drawing the same target, only one of them writing the attribute: that one carries
  class and variable, the other carries neither;
- a parent-part source (Social links' `icon`) follows the same rule on the child's element.

#### 3.4.3 Parts

Parts take their own record's literals, as they take their own tokens today. A repeated part
(every link of a Links block) carries the same variables on each element, which is correct: the
value is the part's, not the instance's.

No block template writes its own `style="…"` today; a template that does conflicts with the
emitted attribute, and the linter reports it.

### 3.5 Cascade, reset and switching back

The resolver treats a literal as any other managed value. Consequences, all of which must hold:

- **Style classes.** A style class's literal resolves into the block's utilities at render time,
  exactly as its tokens do; the variable lands on the block's element. (Style classes do not
  compile CSS of their own, so there is no class-versus-inline precedence to define.)
- **Block over class.** A block's own value overrides its classes' for that breakpoint, whatever
  the kinds.
- **Reset** returns to the theme's contextual default as today; no variable is emitted.
- **Switching a literal back to a token or choice** stops emitting both the `custom` class and the
  variable at that breakpoint. Nothing stale remains, because both are produced from the resolved
  value on every render.

### 3.6 Every rendering path

Public pages, the stage's first render and the stage's fragment updates all go through
`BlockStyleEmitter`, and must produce the same classes and the same `style` attribute. The preview
bridge replaces a changed block wrapper whole (`replaceChild`, `preview-bridge.js`), so a changed
`style` attribute arrives with it; any optimistic class patching the stage does before the fetch
must not leave a `custom` class without its variable.

## 4. Writing and validation

- `SettingsValidator` admits `literal` for the §2 properties, validates shape, unit, bounds and
  finiteness, and returns the normalised value (rounded number, `-0` → `0`).
- Every write path already funnels through it (entries, regions, style classes, sections, block
  type defaults, imports). A test drives each with a literal and with each kind of invalid
  literal.
- **Fail safe on read.** A stored literal that no longer validates (imported, written by an older
  or newer schema, a property that lost the kind) renders nothing for that breakpoint: no class,
  no variable. It never throws and never reaches CSS. The editor shows it as invalid, as it does
  today for an unknown choice (`InvalidChoiceNotice`).
- The admin type (`admin/src/style/types.ts`) gains `{ type: 'literal'; number: number; unit:
  string }`. Detach, lift and the admin resolver carry literals like any other value.

### 4.1 Blocks only: an explicit context

`Literal` is admitted on the §2 paths for **block** style records only (a block's `style`, its
`parts`, style classes, sections and block type defaults). Page styles, region frames and layout
frames share the property definitions, the validator and the emitter, so the context is explicit:

- The validator takes the context of the record it validates. In the page, region-frame and
  layout-frame contexts it rejects `literal` with a message saying custom values are for blocks.
- `PageStyle` and the frame presentation strip literals before resolving (§3.4.2's mechanism), so
  a stored literal on those surfaces renders as if absent.
- The editor hides Custom on page, region and layout frame styles.
- Blocks placed inside a region or a layout frame are blocks: they accept literals as anywhere.

Paired tests: the same literal accepted on a block and rejected on a page style; accepted on a
block inside a header region and rejected on the header region's own frame; a stored literal on a
page style renders nothing while one on a block renders.

## 5. Editing

- On a §2 property, the existing picker gains a **Custom** entry. Choosing it shows a number input
  and a unit select with only that property's units, pre-filled from the current preset's
  computed size where the editor knows it, else empty.
- Out-of-bounds or malformed input shows an inline message and is not sent.
- The breakpoint chips, "apply to all breakpoints", Reset and the source and state indicators
  work unchanged.
- The style class editor (`classLayoutSections`) and block type defaults offer the same control.

## 6. Security and CSP

- The only bytes that reach the page are the server's serialisation of a validated number and a
  unit from a fixed list. No author text is written into CSS.
- Inline `style` attributes are covered by `style-src 'unsafe-inline'`, which the operations guide
  already requires (`docs/operations/06-security.md`). The guide should say that custom values
  are one more reason it stays.

## 7. Tests

- Contracts: the unit and bounds table; `custom` never a token or choice value; the schema version.
- Validator: each property accepts its units and bounds and rejects the rest; non-§2 properties
  still reject `literal`; normalisation; every write path.
- Compiler: the fixed rules and `@property` registrations, per breakpoint; the artifact size does
  not change with stored values; `corners` with a custom radius.
- Emitter: classes and variables per breakpoint, exact-only and resolved emission, inherited
  `md`; parts; style class literals; block over class; reset; invalid stored literal renders
  nothing.
- Templates: the linter reports a target missing `style_attrs()`; every built-in template passes.
- Merged elements (§3.4.1): the four precedence cases, and exactly one `style` attribute per
  element.
- Unsupported elements (§3.4.2): the older-template padding case (block literal and style-class
  literal), the conditional attribute, two elements sharing a target, the parent-part source.
- Context (§4.1): the paired block/page and block/region-frame tests.
- Rendering parity: a public render and a stage fragment of the same block produce identical
  markup.
- Browser (`tools/runtime-browser`):
  - a container with a 420px custom min-height is 420px tall, and a nested container with no
    value is not;
  - a value set at `base` and a different one at `md` each apply only at their size;
  - on the stage, changing the custom value to a preset removes its effect without a reload.
- Admin: the picker, unit lists per property, validation messages, the type-check.

## 8. Docs and changelog

- `docs/guides/` (the Style and Layout sections): the Custom option, units and limits.
- `docs/operations/06-security.md`: the CSP note in §6.
- The visual builder spec §1.1: amend `literal` from "reserved" to admitted for these properties,
  pointing here.
- A CHANGELOG `[Unreleased]` Added bullet with the first change.

## Left to the builder

- The exact declaration for custom `width` and `layout.content_width`, mirroring their token rules
  (centring, gutter) without a token.
- The initial value of the width variables, and how the `corners` modifier reads a custom radius.
- Whether the Custom entry is a picker item, a toggle or a separate button, as long as it sits
  with the presets and fits the existing controls.
- Task order and how the template updates are split.
