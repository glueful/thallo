# Overlay control — design

Status: draft for approval (2026-12-10), amended after review the same day. Follows the overlay fade (approved 2026-12-09, shipped in
1.0.0-beta.118), which it extends and partly supersedes.

## Why

The overlay fade shipped with three limits that block real design work:

1. **Opacity is 25 / 50 / 75 only.** `overlay.opacity` predates custom values and never gained
   one; every comparable setting (padding, widths, type, the gradient's opacities) has.
2. **The fade always ends in clear.** The overlay fade spec made "a second colour" a non-goal.
   In practice authors want a colour into a colour (Noir into Bronze), a colour that is not solid
   at its start, and a solid band that holds before the blend begins.
3. **The overlay is set in two places.** The Container's Content tab has an Overlay field (None /
   Light / Dark, with an opacity). The Style tab's Overlay row (None / Light / Dark / Colour) is
   per width and overrides it, and a separate Overlay colour row holds the colour. Nothing shows
   what the page actually draws.

## Goals, non-goals, anti-goals

- **Goal:** the overlay's opacity takes any value from 0 to 100%, per width, beside its presets.
- **Goal:** a fade runs from a **From** colour to a **Fade to** that is clear or any palette
  colour, each with its own opacity, between a start point and an end point. The controls and the
  angle convention match the background gradient's.
- **Goal:** one place sets the overlay: the Style tab. The Content tab's Overlay fields retire.
- **Non-goal:** radial overlays, more than two colours, or a per-width Fade to colour. Colour
  settings are one value for every width, as every colour setting already is.
- **Anti-goal:** any published page that looks different after the upgrade, with no edit by its
  author. Each part is proven by rendering existing content before and after.
- **Anti-goal:** breaking a theme that overrides the Container template, or content written
  through import or the API, without a deprecation cycle.

## Approaches considered

- **Patch the gaps where they are** (custom opacity only; leave the two places and the
  clear-only fade). Cheapest, but leaves the confusion the author ran into. Rejected.
- **Make the overlay a second background gradient** (reuse the `gradient.*` paths on the overlay
  layer). One concept, but the background gradient's From is the block's Background colour and
  its opacities are not per width; the overlay's are. Forcing one model on both breaks one.
  Rejected.
- **Chosen: extend the overlay's own model to mirror the gradient's controls**, keep its stored
  values where they already exist, and retire the duplicate Content field with a migration. The
  page keeps drawing what it draws; the inspector says it in one place.

## Part 1 — custom overlay opacity

- `overlay.opacity` gains a literal value: unit percent, 0–100, per width, beside 25 / 50 / 75
  (refused as `'overlay opacity'` outside the range). It joins `LITERAL_PATHS` and the admin's
  `LITERAL_UNITS`, and the Opacity row offers Custom like Fade ends at.
- The compiled class declares `--thallo-overlay-opacity` from its registered custom variable.
  `opacity` accepts a percentage, so the presets may stay numbers or become percentages: the
  builder's call, as long as every existing class draws the same.
- Older Container templates (no `style_element()`) drop the custom value and its class, as every
  custom value does; the preset at the next narrower width, or the template's default, draws.
- Bumps the settings (schema) version and the compiler version in its own commit. The versions
  identify cached artifacts (compiled stylesheets, the schema snapshot), not releases, so Part 1
  bumps them even when Part 2 ships in the same beta.
- Ships first, ahead of Parts 2 and 3.

## Part 2 — From, Fade to and Fade starts at

### What the author sees (Style tab, Overlay group)

```
Overlay        [ None ] [ On ]                       per width
From           ( White ) ( Black ) ( palette … )     Opacity [25][50][75][Custom]
Fade           [ None ] [ Linear ]                   per width
  Direction    ↑ ↓ → ↘ Custom                       per width
  Fade to      ( Clear ) ( palette … )               Opacity [25][50][75][100][Custom]
  Fade starts at [0][25][50][Custom]   Fade ends at [Half][Three quarters][Full][Custom]
  [ preview: both ends, their colours and opacities ]
```

- **Overlay: None / On** replaces None / Light / Dark / Colour. Storage does not change:
  `overlay.tone` keeps `none | light | dark | color`. None writes `none`; On reveals From, and
  turning it on at a width with no colour yet writes `dark` (Black, the common scrim).
- **From** is one swatch row: White writes tone `light`, Black writes `dark`, a palette colour
  writes tone `color` plus `overlay.color`. The tone is per width; `overlay.color` stays one value
  for every width, as today, so From at different widths can differ between White, Black and the
  one palette colour.
- **Fade to** (new, `overlay.to`, one value for every width) and its **Opacity** (new, `overlay.to_opacity`, 25 / 50 / 75 / 100 + custom 0–100%, per width,
  default 100). Shown only with Fade on Linear, like Direction. See "Fade to: Clear, removal and
  unavailable colours" below for what Clear and an absent value mean.
- **Fade starts at** (new, `overlay.fade_start`, 0 / 25 / 50 + custom 0–100%, per width,
  default 0). Before it the From colour holds solid; the blend runs from it to Fade ends at.
  A start past the end is allowed and draws as CSS fixes up colour stops: a stop placed before an
  earlier one moves forward to it ([CSS Images 3, colour stop fix-up](https://www.w3.org/TR/css-images-3/#color-stop-fixup)),
  so Fade starts at 80% with Fade ends at 20% gives a hard edge at **80%**: From to 80%, Fade to
  after. The preview draws the same effective positions.
- The rows and preview show on the same cascade rules the fade already uses (rows when any width
  fades; preview at a fading active width). The preview draws both ends.

### None turns the whole overlay off

`overlay.tone = none` at a width draws **no overlay at all** at that width: neither the From end
nor a coloured Fade to. Today None only makes the starting colour transparent, which with a
coloured Fade to would still draw a transparent-to-colour gradient; that must not happen. The
width's other overlay settings (fade, direction, Fade to, stops, opacities) stay saved and apply
again at any width where the overlay is on. This holds wherever the None comes from: the block's
own style, a style class, or the Content field (while it exists).

Tests: Linear with Bronze as Fade to on at base, None at `md` — nothing drawn at `md`, the fade at
base; the same with the Linear and Bronze coming from a style class and the None from the block;
and the reverse (None from a class, the fade from the block).

### Fade to: Clear, Reset, removal and unavailable colours

Clear is a value, not the absence of one, and the inspector's existing three actions keep their
meanings:

- **Choose Clear** stores an explicit Clear for `overlay.to` on that layer. It draws Clear,
  overriding a coloured Fade to from a style class beneath it.
- **Reset to theme** stores `reset`, as it does for every setting: it bypasses the style class and
  draws the theme's default, which is Clear.
- **Remove the declaration** (the row's Clear action, which deletes the block's value) stores
  nothing, so the layer beneath shows through again: a style class's Fade to colour if it has one,
  otherwise the theme's Clear.
- **An unavailable colour** is exactly what `Palette::isUnavailable()` says: a brand colour that
  is not configured (cleared, or never set up on this site), or any brand colour while the
  deployment's limit is 0. A configured colour stays available above a lowered positive limit.
  The existing palette rule applies, with no new one: an unavailable colour is dropped before the
  cascade is resolved, so a lower layer's colour shows through, otherwise Clear. The inspector
  shows it as `Unavailable colour: …` like every other colour row.

The inspector names the explicit choice distinctly from the remove action, so an author cannot
mistake one for the other.

Tests, each over a style class that supplies Bronze: the block chooses Clear (Clear draws); the
block resets to theme (Clear draws, the class bypassed); the block's declaration is removed (Bronze
draws again). Then a block naming a removed brand colour over the Bronze class (Bronze draws) and
with no class (Clear draws); and a Replace of the brand colour the Fade to names (the new colour
draws, as for every other colour setting).

### How the page draws it

- With Fade to Clear and Fade starts at 0, the drawing is exactly today's: the existing
  `--thallo-overlay-fade` gradient under the layer's `opacity`.
- With a Fade to colour, the two ends need different opacities, so the layer's single `opacity`
  cannot carry them. The fade's stops then carry the opacities through `color-mix()` (as the
  background gradient's do), and the layer draws at full opacity. Gradients interpolate in
  premultiplied colour, so a colour at α fading to clear is the same pixels either way; the
  builder may move every case onto per-stop opacity if that is simpler, provided existing pages
  are pixel-identical (browser-proved).
- New variables follow the fade's pattern: registered custom properties for the custom start and
  Fade to opacity; the theme's `.thallo-block-container` resets them so nested Containers start
  clean; older templates drop custom values with their classes.
- Part 2 changes the schema and the compiled output again, so it bumps the settings and compiler
  versions again, past Part 1's.

### Browser cases (runtime-browser, against the expected colour and alpha, not each other)

1. Black From at 75% to Clear: unchanged from beta.118 (regression).
2. Noir From at 100% to Bronze at 100%, Down: top pixel Noir, bottom Bronze, middle the blend.
3. From at 50% to a colour at 25%: each end at its own alpha over the known background.
4. Fade starts at 40%, ends at 80%: solid From down to 40%, then the blend.
5. Custom opacity 33% flat (Part 1): alpha 0.33.
6. A nested Container under a parent with Fade to a colour draws none of it.
7. Fade starts at 80%, ends at 20%: From down to 80%, a hard edge, Fade to below it.
8. Linear with Bronze as Fade to, None at `md`: the fade at base width, no overlay pixels at `md`.

## Part 3 — retire the Content tab's Overlay fields

- **Migration (data):** for every stored Container in every block tree the editor and renderer
  read (drafts, published content, reusable patterns and any other stored block trees the builder
  finds), move `data.overlay` and `data.overlay_opacity` into the block's own style at base:
  `overlay.tone` (`light` / `dark`) and `overlay.opacity`, then remove the two data keys.
  `overlay_opacity` moves only with a `light` or `dark` overlay, because only then does the
  template read it.
  - The rule is equivalence, checked per block: the fields move only where the block draws the
    same at **every width** after the move, for **both** paths (`overlay.tone` and
    `overlay.opacity`). Otherwise the block keeps its Content fields and is listed in the
    migration's output. Pixel identity beats completeness.
  - **An explicit value** (a choice or a custom value) on the block's own style at a width wins
    over the Content field there, so the field does not matter at that width.
  - **A stored reset is not an overriding value.** A reset compiles to `revert-layer`, which falls
    back to the theme layer, where the Content field's modifier classes live. Content Dark/75 with
    a Style opacity reset draws at 75% today; deleting the fields would draw the theme's 50%. A
    reset at `md` can depend on the fields even when base has an explicit value. Any width where
    the effective value comes from a reset counts as depending on the fields.
  - **Style classes:** moving the field into the block's own base would beat a class that sets the
    overlay today (the class beats the Content field; the block's own style beats the class). Any
    block whose classes set either path at any width is checked under the same equivalence rule,
    and kept where it fails.
  - **Templates:** the fields move only where the block's Container template is **verified** to
    draw its overlay from the style settings. Only the default theme's `container.twig` (the
    shipped version that this release verifies) counts as verified. Any theme override of the
    Container template is unverified, and every Container rendered by it keeps its fields; the
    migration reports the template.
    - Calling `style_element()` is **not** evidence. A template can call
      `style_element('root', …)` and still wrap its overlay layer in `{% if data.overlay %}`;
      deleting the data then removes the layer, and the default template's fallback does not
      reach it. No inspection of a template's source decides eligibility.
    - A later release may add a way for a theme to declare its Container template compatible;
      this design does not.
  - Revision history is not rewritten; restoring an old revision brings the old keys back, and the
    fallback draws them.
- **Block type:** remove the `overlay` and `overlay_opacity` fields from the starter Container
  type, and from installed Container types only where those two fields are unchanged from the
  starter's **and** every Container of that type migrated. A site that customised the fields, or
  any of whose Containers kept them, keeps the field definitions, and the migration reports it.
- **Template fallback:** the default `container.twig` keeps reading `data.overlay` /
  `data.overlay_opacity` for one release cycle, so theme overrides of the template, imports and
  API writes keep drawing. The builder checks whether block-data validation rejects the removed
  keys on write; if it does, the removed fields stay accepted (and ignored by the editor) for the
  same cycle.
  *Added after the final review (2026-12-10):* the conversion stops scanning a workspace once its
  Container no longer defines the fields, so keys written after that (API, import) are drawn by
  the fallback but not moved. **The release that removes the fallback must first convert every
  block still carrying the keys, whatever the field definitions say,** trashed entries included
  (this release converts the trash, but later writes and restores happen after it).
- **Inspector:** while a block still carries the old data (a left-behind block, an import), the
  Style tab's Overlay row shows its source: "From the Content field: Dark, 50%".
- **Changelog:** a Changed bullet, plus a Deprecated note naming the fields, what replaces them in
  the style settings, and that the fallback goes in a later beta.
- **Proof:** render a fixture site before and after the migration and compare each Container's
  computed overlay (colour, opacity, fade) at every width. The fixture carries:
  - data only (Dark/75, Light/25);
  - data plus an explicit Style value at base, and at `md` only;
  - data plus a style class that sets the overlay;
  - data with an opacity but overlay None (the opacity must not move);
  - **Content Dark/75 with a Style opacity reset at base** (must keep its fields, or draw 75%);
  - **a Style reset at `md` with an explicit base value** (must keep its fields);
  - **a theme override of the Container template that reads only the Content fields** (every
    Container on it keeps its fields; the page draws the same);
  - **a mixed theme override** that calls `style_element('root', …)` but draws its overlay layer
    only inside `{% if data.overlay %}` (every Container on it keeps its fields; the page draws
    the same);
  - a customised Container field definition (kept).
  Plus the update proof covering the migration on an upgraded install.

## Left to the builder

- Exact path and variable names, refusal names, and the settings and compiler version numbers.
- Whether presets compile to numbers or percentages (Part 1), and whether every overlay moves to
  per-stop opacity (Part 2), within the pixel-identity rule.
- The migration's mechanism and where it finds stored block trees, within the rules above.
- Copy for descriptions and the preview's title, in the existing inspector voice.

## Order

One plan, three parts in order: Part 1, then Part 2, then Part 3. Each part is its own commits and
changelog bullet, so a part can be held back from a beta (Part 3 especially, whose upgrade proof
runs only on CI). One independent review of the whole change at the end. Part 1 and Part 2 each
bump the settings and compiler versions in their own commits; the versions identify cached
artifacts, not releases. Part 3 bumps them only if it changes the schema or the compiled output.
