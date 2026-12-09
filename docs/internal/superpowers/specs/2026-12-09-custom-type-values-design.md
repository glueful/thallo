# Custom type values — design (short)

Extends [custom style values](2026-12-09-custom-style-values-design.md) (shipped in beta.116) to
four more settings. Everything that spec decides holds here unless this page says otherwise.

## Intent

Developers moving to Thallo need to type the exact value a design calls for instead of picking
the nearest preset. The first release covered sizes and spacing; type is the next thing they
reach for. Its non-goals named this round: "Font size, line height and so on can follow the same
pattern later."

## Goals

A **Custom** entry, as in the first release, on:

| Setting | Path | Per screen size | Class stem |
|---|---|---|---|
| Size | `typography.size` | yes | `size` |
| Line height | `typography.line_height` | yes | `leading` |
| Letter spacing | `typography.letter_spacing` | no, as today | `tracking` |
| A Feature marker's size | `marker.size` | yes | `msize` |

Same storage (`{type: literal, number, unit}`), same drawing (`t-<stem>-custom` plus
`--t-custom-<stem>[-bp]`, only through `style_element()`), same layering with a block's own
settings, its parts, style classes, breakpoints and reset, same refusal everywhere else (page
styles, region and layout frames).

## Non-goals

- Weight, border width, the aside and marker padding, the gutter: a later round.
- Expressions (`clamp()` for fluid type, `calc()`), hover states, colours: as the first release.
- An editable site-wide type scale in Appearance. It answers a different need (retuning `md` for
  every block) and could come later beside this, not instead of it.

## Approaches

1. **Extend the first release's mechanism** — chosen. Each path gets its units and limits; the
   compiler, validator, emitter, linter and inspector already handle any path in the list.
2. Inline `style="font-size: …"` — rejected: an inline style cannot vary by screen size, and it
   would sit outside the cascade of block settings, classes and breakpoints.
3. Editable type scale in Appearance — rejected as a replacement (see Non-goals).

## Decisions

**Units and limits** (my calls; inclusive, three decimals as before):

| Setting | Units and bounds |
|---|---|
| Size, marker size | `px` 1–400, `rem` 0.1–25, `em` 0.1–25 |
| Line height | a plain number 0.5–5, `px` 1–400, `rem` 0.1–25 |
| Letter spacing | `em` −0.5–1, `px` −20–40 |

No `%` anywhere: on font size it is `em` under another name, on line height it resolves once
against the element's own size and then no longer follows a child's, and on letter spacing
browsers support it unevenly.

**A line height without a unit.** The first literal that is not a length. It is stored with an
empty unit, `{"type": "literal", "number": 1.4, "unit": ""}`, and drawn as `1.4`, so it follows
the text's size as the presets do. In the inspector it is the first unit choice, labelled
**Unitless** (never a blank option). `LiteralValue::css()` already writes number then unit, so
`""` needs no special case there; the unit list, the parity snapshot and the admin's unit menu must
accept it.

**Variable registration per path.** The first release registers every custom variable as
`syntax: '<length-percentage>'; inherits: false; initial-value: 0px`
([StyleCompiler::compile()](../../../../packages/thallo-render/src/Style/StyleCompiler.php)). Two of
the new paths cannot use it, so the registration becomes per path; every path keeps
`inherits: false`, so a custom value applies only on the element that sets it, and the twelve
first-release paths keep their registration unchanged.

| Paths | Registration | Why |
|---|---|---|
| `typography.line_height` | `syntax: '<number> \| <length>'; inherits: false; initial-value: 0` | `<length-percentage>` rejects `1.4`: the variable would compute to its initial value and the line height to `0px`. A number stays a number, so the element's computed `line-height` is the factor and a descendant with another font size scales from it; `px` and `rem` stay fixed lengths. |
| `typography.size`, `marker.size` | `syntax: '*'; inherits: false` (no initial value) | A registered `<length>` holding `2em`, read by `font-size` on the same element, is a dependency cycle ([CSS Properties and Values API, dependency cycles](https://www.w3.org/TR/css-properties-values-api-1/#dependency-cycles)): the variable would be invalid. Unparsed, `2em` is substituted into `font-size` as written and resolves against the parent's font size, as a typed `2em` would. The server's validation, not the registration, keeps the value to the approved numbers and units; the renderer never writes the `custom` class without its variable, so no initial value is needed as a backstop. |
| `typography.letter_spacing` | `<length-percentage>`, as the first release | `em` here resolves against the element's own font size, which is what `letter-spacing: 0.05em` means; no cycle, since `font-size` does not read it. |

**Letter spacing stays one value for every width**, like its presets and like Corners in the
first release.

**Declarations.** Size and marker size read the token table (`font-size`). Line height and letter
spacing are preset choices today, so their `custom` classes need their own declarations in
`customDeclarations()`: `line-height: var(--t-custom-leading…)` and
`letter-spacing: var(--t-custom-tracking)`.

**Error messages** name the setting as the first release's do: "a custom font size …", "a custom
line height …", "a custom letter spacing …", "a custom marker size …".

**The product grid's title, price and meta** move to `style_element()`. They stayed on
`style_classes()` in the first release because they held no sizes; their type settings now take
custom values, so on the old helper they would show Custom disabled. The older-partial fallback
from the first release (`card_el.*.classes` / `.attrs`) extends to them.

**Settings version** goes up by one (the stored shape gains new literal paths); no migration, as
no stored value changes.

## Browser acceptance

Proven in Chromium against the rendered page (the runtime-browser suite), as computed styles:

1. A `2em` size under a parent of `20px` computes to `40px` — on ordinary text (`typography.size`)
   and on a Feature's marker (`marker.size`).
2. A unitless `1.4` line height follows a descendant's different font size (a `30px` child computes
   a `42px` line height); a `24px` line height stays `24px` on that child.
3. A negative letter spacing (`-0.02em`, `-1px`) applies; switching the block back to a preset
   removes the custom class and its variable, and the preset's value computes.
4. An older override of the product card partial (drawing title, price or meta through
   `style_classes()`) keeps its preset or theme typography and never receives a `custom` class
   without its variable.

## Left to the builder

- Test placement, and which browser proofs extend the first release's custom-values fixtures.
- Docs: the units table in `reference/05-style-settings.md`, the list of settings in
  `concepts/03-design-view.md`, the changelog bullet.
