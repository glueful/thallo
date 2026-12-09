# Gradient backgrounds — design

Builds on [custom style values](2026-12-09-custom-style-values-design.md) and
[custom type values](2026-12-09-custom-type-values-design.md). Everything those specs decide about
typed values (storage, `style_element()`, refusal outside blocks) holds here unless this page says
otherwise.

## Intent

A block's Background is one palette colour today. Site builders want a gradient between two of
their own colours — brand to brand, or a colour fading out to show what is behind — without
writing custom CSS that the Design view can neither show nor edit. Only the Hero has a gradient,
and it is fixed: the accent tinted into the page background at three strengths.

## Goals

Everywhere **Background** (`colors.surface`) is offered — a block's root and every part that takes
it, buttons and badges included, and third-party block types too (the user's decision). The new
settings ride on `colors.surface` the way its other anchored settings do, so no manifest has to
declare them. The other background-painting paths (`aside.surface`, `marker.background`,
`overlay.color`) stay plain colours *(my call)*.

The settings:

- **From** — the start colour. It is today's Background (`colors.surface`), unchanged: with no
  Fade to set it is a plain fill, exactly as now.
- **Fade to** — an optional second palette colour. Setting it turns the gradient on; clearing it
  turns it off. **Transparent** is a valid choice (fade out to what is behind).
- **Opacity** for each colour, 0–100%.
- **Direction** — presets **Down**, **Across**, **Diagonal**, **Radial**, plus **Custom** in
  degrees (0–360) for a linear gradient.
- **Blend** — two stops, 0–100%: where From stops being solid and where Fade to becomes solid.
  Handles together give a hard edge; apart, a long fade.

One setting for every screen width (the user's decision): none of these is responsive, like
letter spacing. Both colours stay palette tokens, so colour modes, a Custom neutral, brand colour
edits and the dark-mode base all flow through. Style classes carry the whole gradient.

## Non-goals

- Per-breakpoint gradients — can be added later without changing stored values (a bare value
  reads as `base`).
- More than two colours; free colours outside the palette.
- Hover: no gradient on `hover.*` and no transition in this version. (Registered variables would
  let one animate later.)
- Page styles, header and footer frames, layout frames: typed values are blocks-only today; a
  frame gradient waits for frames to take custom values. The Hero's own gradient fields stay as
  they are.
- Background images in the Design view.

## Approaches

1. **Settings beside Background (chosen).** New paths in their own group; From is the existing
   Background. Each piece is a token, a choice or a typed value the system already validates,
   compiles, lifts and resets.
2. A new "gradient" value kind on Background holding both colours and the geometry — one control,
   but every layer (validator, compiler, emitter, admin, style classes, hover, detach/lift) must
   learn a compound value kind. Same result for much more surface.
3. Hero-style tints (one colour, three strengths) on every block — simplest and safe, but cannot
   do brand-to-brand or fade-to-transparent with a chosen opacity.

## Settings

| Setting | Path | Value | Limits |
|---|---|---|---|
| Fade to | `gradient.to` | palette token (colour), incl. `color.transparent` | |
| From opacity | `gradient.from_opacity` | typed value, unit `%` | 0–100, default 100 |
| Fade to opacity | `gradient.to_opacity` | typed value, unit `%` | 0–100, default 100 |
| Direction | `gradient.direction` | choice `down` `across` `diagonal` `radial`, or typed `deg` | 0–360 |
| Blend start | `gradient.from_stop` | typed value, unit `%` | 0–100, default 0 |
| Blend end | `gradient.to_stop` | typed value, unit `%` | 0–100, default 100 |

- `from_stop` ≤ `to_stop`, enforced by the server (the inspector's two-handle slider cannot
  cross them anyway). Equal stops are a hard edge.
- The geometry and opacity settings do nothing without `gradient.to`; the inspector shows them only
  when Fade to is set, and the server keeps them (so clearing and re-picking Fade to restores the
  shape).
- A gradient with no From starts from what the element already shows, by the chain Background
  Opacity uses today: the managed surface, else the theme's own (`--t-surface-default`), else
  transparent. A card keeps its card colour; a plain section fades in from see-through. *(My call:
  `--bg` is not a variable every theme must define.)*
- Each colour draws exactly as it does as a Background: a brand colour is its entered fill
  (`--brand-N-fill`) in both modes, and palette neutrals follow the colour mode. *(My call: From
  must look the same in a gradient as as a plain fill.)*
- Background's existing **Opacity** (`colors.surface_opacity`) is hidden while a gradient is set
  and does not apply to it; the per-colour opacities replace it.
- **Reset** on the group clears all six.
- **Style classes and the block mix setting by setting**, as every other setting does: a block that
  sets only Fade to keeps the class's direction, blend and opacities. Stops that cross once mixed
  need no handling — CSS draws a later stop below an earlier one at the earlier one (a hard edge).
  *(My call.)*
- **Hover Background** (`hover.colors.surface`) still works on a gradient block and, being the
  `background` shorthand, swaps the gradient for that flat colour on hover. The inspector says so
  under the hover Background control while a gradient is set. *(My call: predictable, and no new
  rule.)*
- The white/black text reset (`fixedSurfaceRules`) follows From, as it follows Background today.

## Drawing

Through `style_element()` only, like every typed value. Each colour and typed value is a variable
on the element; one rule draws:

```css
background: linear-gradient(<angle>,
  color-mix(in srgb, <from> <from-opacity>, transparent) <from-stop>,
  color-mix(in srgb, <to> <to-opacity>, transparent) <to-stop>);
```

`radial-gradient(circle, …)` for Radial, stops measured from the centre. Down = 180deg,
Across = 90deg, Diagonal = 135deg. The variables are registered `inherits: false`, so a nested
block never picks up its parent's gradient. Because the rule is the `background` shorthand, a
theme's own background image on that element yields to it, as it does to a Background colour
today. Backdrop blur works unchanged behind the see-through parts.

## Inspector

```
Background
From         [ Brand · Bronze ▾]  Opacity ━━━●━━━━━━ 30%
Fade to      [ Brand · Noir   ▾]  Opacity ━━━━━━━━━● 100%
Direction    [ ↓ ][ → ][ ↘ ][ ◎ ][ Custom 135° ]
Blend        ▒▒▒▓▓▓████████   (gradient preview over a checkerboard)
             ◆ 20%      ◆ 70%
```

On a block whose template has not moved to `style_element()`, the gradient settings are disabled
with the same message custom values use.

## Left to the builder

- Group name, class stems and variable names; whether the gradient registers its own `@property`
  entries or reuses `--t-surface`.
- Where the slider and angle controls live in the admin, and their keyboard behaviour (arrow keys
  step 1%, shift steps 10%).
- How the stage previews while a handle is dragged (live is expected).
- The settings and compiler version bumps, snapshots and changelog wording.

## Acceptance (browser)

1. Bronze → Noir, Down, default blend: computed `background-image` is a linear gradient; top
   pixel ≈ Bronze, bottom ≈ Noir.
2. Fade to Transparent with From at 30%: what is behind shows through across the block.
3. Stops 40% / 40%: a hard edge at 40%.
4. Custom 45° and Radial each draw the matching function.
5. A nested block inside a gradient block has no gradient.
6. Dark mode: a palette neutral (Surface) in the gradient follows the mode; a brand colour draws
   the same fill it draws as a Background.
9. A hover Background on a gradient block shows that flat colour on hover.
7. A style class carrying a gradient draws it on two blocks; a block's own Fade to beats the
   class's.
8. An older template (no `style_element()`): settings disabled, nothing drawn.
