# Overlay control — design

Status: draft for approval (2026-12-10). Follows the overlay fade (approved 2026-12-09, shipped in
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
- Ships on its own, ahead of Parts 2 and 3.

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
- **Fade to** (new, `overlay.to`, colour token, one value for every width, absent = Clear) and
  its **Opacity** (new, `overlay.to_opacity`, 25 / 50 / 75 / 100 + custom 0–100%, per width,
  default 100). Shown only with Fade on Linear, like Direction.
- **Fade starts at** (new, `overlay.fade_start`, 0 / 25 / 50 + custom 0–100%, per width,
  default 0). Before it the From colour holds solid; the blend runs from it to Fade ends at.
  A start past the end draws as CSS does (a hard edge at the end); the inspector need not stop it.
- The rows and preview show on the same cascade rules the fade already uses (rows when any width
  fades; preview at a fading active width). The preview draws both ends.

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
- Settings version and compiler version bump once for Part 2.

### Browser cases (runtime-browser, against the expected colour and alpha, not each other)

1. Black From at 75% to Clear: unchanged from beta.118 (regression).
2. Noir From at 100% to Bronze at 100%, Down: top pixel Noir, bottom Bronze, middle the blend.
3. From at 50% to a colour at 25%: each end at its own alpha over the known background.
4. Fade starts at 40%, ends at 80%: solid From down to 40%, then the blend.
5. Custom opacity 33% flat (Part 1): alpha 0.33.
6. A nested Container under a parent with Fade to a colour draws none of it.

## Part 3 — retire the Content tab's Overlay fields

- **Migration (data):** for every stored Container in every block tree the editor and renderer
  read (drafts, published content, reusable patterns and any other stored block trees the builder
  finds), move `data.overlay` and `data.overlay_opacity` into the block's own style at base:
  `overlay.tone` (`light` / `dark`) and `overlay.opacity`, then remove the two data keys.
  `overlay_opacity` moves only with a `light` or `dark` overlay, because only then does the
  template read it.
  - Where the block's own style already sets that path at base, its value already wins on the
    page: keep it and drop the data key.
  - Where moving the value could change the page (for example a style class that sets the overlay
    would now be beaten by the block's own base value), leave that block's data in place, where
    the template's fallback keeps drawing it, and list it in the migration's output. Pixel
    identity beats completeness.
  - Revision history is not rewritten; restoring an old revision brings the old keys back, and the
    fallback draws them.
- **Block type:** remove the `overlay` and `overlay_opacity` fields from the starter Container
  type, and from installed Container types only where those two fields are unchanged from the
  starter's. A site that customised them keeps them.
- **Template fallback:** the default `container.twig` keeps reading `data.overlay` /
  `data.overlay_opacity` for one release cycle, so theme overrides of the template, imports and
  API writes keep drawing. The builder checks whether block-data validation rejects the removed
  keys on write; if it does, the removed fields stay accepted (and ignored by the editor) for the
  same cycle.
- **Inspector:** while a block still carries the old data (a left-behind block, an import), the
  Style tab's Overlay row shows its source: "From the Content field: Dark, 50%".
- **Changelog:** a Changed bullet, plus a Deprecated note naming the fields, what replaces them in
  the style settings, and that the fallback goes in a later beta.
- **Proof:** render every page of a fixture site carrying each combination (data only; data plus
  style at base; data plus a style class; data with opacity but overlay None) before and after the
  migration, and compare the HTML's computed overlay; plus the update proof covering the migration
  on an upgraded install.

## Left to the builder

- Exact path and variable names, refusal names, and the settings and compiler version numbers.
- Whether presets compile to numbers or percentages (Part 1), and whether every overlay moves to
  per-stop opacity (Part 2), within the pixel-identity rule.
- The migration's mechanism and where it finds stored block trees, within the rules above.
- Copy for descriptions and the preview's title, in the existing inspector voice.

## Order

Part 1, then Part 2, then Part 3, each its own plan, commits and changelog bullet. Part 3 can ship
in the same beta as Part 2 or after it.
