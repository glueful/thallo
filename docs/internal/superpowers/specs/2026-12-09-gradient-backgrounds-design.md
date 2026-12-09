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

- **Stop order** is checked only on a pair one record supplies itself: a block's (or a class's)
  own `from_stop` and `to_stop`, when both are present, must satisfy start ≤ end. A record that
  supplies only one stop is not checked against the other's source. Stops crossed by composition
  (below) are allowed and drawn as a hard edge at the earlier one.
- The geometry and opacity settings do nothing without `gradient.to`; the inspector shows them only
  when Fade to is set, and the server keeps them (so clearing and re-picking Fade to restores the
  shape).
- **A gradient with no From** starts from the element's resting fill, by the chain Background
  Opacity uses today: the managed surface (`--t-surface`), else the theme's declared resting fill
  (`--t-surface-default`), else transparent.
  - **Built-in themes must declare it.** Every element they paint at rest that can take Background
    sets `--t-surface-default` to that fill beside its `background` — the card variants (soft,
    subtle, outline, solid), buttons and their variants, badges, and any other painted part. Today
    only the header and footer do.
  - **Third-party themes:** an element whose theme does not declare `--t-surface-default` starts
    from transparent. Thallo does not read the computed background. THEMING.md documents the
    variable as the way to opt in.
- Each colour draws exactly as it does as a Background: a brand colour is its entered fill
  (`--brand-N-fill`) in both modes, and palette neutrals follow the colour mode. *(My call: From
  must look the same in a gradient as as a plain fill.)*
- Background's existing **Opacity** (`colors.surface_opacity`) is hidden while a gradient is set
  and does not apply to it; the per-colour opacities replace it.
- **Style classes and the block compose setting by setting**, as every other setting does: a block
  that sets only Fade to keeps the class's direction, blend and opacities.
- **Clearing versus resetting**, the two distinct states the system already has:
  - **Clear** a setting (remove the block's own value — the field's ✕): the block inherits it
    again, so clearing a block's Fade to over a class that sets one shows the class's gradient.
  - **Turn off** (Fade to → **None**): writes an explicit `reset` on `gradient.to`; no gradient
    draws, whatever a class supplies, and the ordinary Background returns.
  - **Group Reset**: writes an explicit `reset` on all six paths, so no class-supplied gradient
    value applies and the ordinary Background returns — an independently set `colors.surface` and
    its saved Opacity still apply. Clearing the group (removing the six own values) is
    the separate "inherit everything" action.
- **Crossed stops in the inspector.** A class with Blend start 80% and a block with Blend end 20%:
  the strip shows what is drawn (a hard edge at 80%); the start handle is marked inherited, the
  end handle shows the block's own 20% with the note *Drawn at 80% — before the start*. Saving is
  allowed.
- **Whether a gradient is active is decided after palette resolution.** A Fade to naming a colour
  that is not available (a removed brand colour) is dropped before anything else is decided: a
  lower layer's available Fade to (a class's) then applies; with none, no gradient draws and the
  ordinary Background with its saved Opacity returns. An unavailable **From** falls through the
  same way — to a lower layer's available From, then the theme's resting fill, then transparent —
  and never turns off a gradient whose Fade to is still available.
- **Background Opacity while a gradient is active** is hidden in the inspector and its class is not
  emitted, so its `background` shorthand can never override the gradient. The saved value is kept
  and applies again when the gradient is off.
- **Brand colours:** usage tracking and Replace count and rewrite `gradient.to` exactly as they do
  `colors.surface`.
- **Hover Background** (`hover.colors.surface`) still works on a gradient block and, being the
  `background` shorthand, swaps the gradient for that flat colour in every state that draws hover —
  pointer hover, keyboard focus, and the stage's forced hover preview. The inspector says so under
  the hover Background control while a gradient is set.
- The white/black text reset (`fixedSurfaceRules`) follows From, as it follows Background today.

## Where it is refused

The whole group is gated, not only its typed values — a gradient of just Fade to and a preset
direction (a token and a choice) is still a gradient:

- All six paths are **refused by the server** on page styles, region (header/footer) frames and
  layout frames, with the same message custom values use.
- **Legacy helpers ignore all six**: `style_classes()` and any other pre-`style_element()` path
  draws no gradient class, variable or rule, and keeps drawing the ordinary Background.
- The template linter treats any gradient path as needing `style_element()`, so the inspector
  disables the group on targets that have not moved.

## Drawing

Through `style_element()` only. Each colour and typed value is a variable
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
9. A hover Background on a gradient block shows that flat colour on pointer hover, on keyboard
   focus and in the stage's forced hover preview.
10. No From: a soft card fades from its card colour, a solid button from its button colour, a plain
    section from transparent.
11. Fade to plus a preset direction only (no typed value): refused on a page style and a header
    frame; drawn nothing through `style_classes()`; disabled in the inspector on an older template.
12. Clear vs reset over a class gradient: clearing the block's Fade to shows the class's gradient;
    Fade to → None shows no gradient and the ordinary Background; group Reset suppresses every
    class-supplied gradient value.
13. Class Blend start 80% + block Blend end 20%: a hard edge at 80%, and the inspector note.
14. A removed brand colour as the block's Fade to: the class's Fade to draws where it has one;
    otherwise the ordinary Background returns with its saved Opacity. Replace rewrites a
    `gradient.to` that uses the replaced colour.
15. Saved Background Opacity 50% on a gradient block: the gradient draws unaffected; turning the
    gradient off brings the 50% back.
7. A style class carrying a gradient draws it on two blocks; a block's own Fade to beats the
   class's.
8. An older template (no `style_element()`): settings disabled, nothing drawn.
