# Overlay fade — design

Status: approved, 2026-12-09, after review (custom angles, a free end, `style_element()` for
custom values, an Up preset in the shared picker). A small change; follows
[gradient backgrounds](2026-12-09-gradient-backgrounds-design.md), which left `overlay.color` a
plain colour.

## Why

A Container's overlay darkens or tints its background image or video so text over it can be read.
Today it is flat: the whole photo is dimmed evenly. The common need is a **scrim** — solid behind
the text, clear where there is none — so the photo stays bright and the headline stays legible,
along a side or across a diagonal. Gradient backgrounds cannot do this: Background is drawn
*under* the image, the overlay *over* it.

## Goals, non-goals

- **Goal:** the overlay can fade from its colour to clear, in any direction — the background
  gradient's presets or a custom angle — ending wherever the author says. Per screen width, like
  the overlay's tone and opacity (text sits at the bottom on a phone, at the side on a wide screen).
- **Goal:** the controls are the ones authors already know from gradient backgrounds, with the
  same angle convention, so a direction means the same thing in both places.
- **Non-goal:** a second colour. The overlay fades to clear, never to another colour; over a photo
  that is the case that matters, and the overlay's colour, tone and opacity already exist.
- **Non-goal:** radial fades, more than two stops, a start stop.
- **Anti-goal:** an existing overlay looking any different. With no fade set, nothing changes.

## Approaches

1. **A linear fade on the overlay, with the gradient's direction controls** *(chosen)*: three new
   overlay settings — fade, direction, end — reusing the overlay's colour, tone and opacity as they
   are; per width; the direction picker and angle convention of gradient backgrounds.
2. **The six gradient settings on the overlay**: Fade to, both opacities, direction, two stops.
   A second colour nobody needs over a photo, a second full gradient field in the tab, and none of
   it per width (gradient settings are not responsive).
3. **Fade the Background instead and draw it over the image**: changes what Background means on a
   Container and breaks every Container that has a Background under an image today.

An earlier draft of approach 1 offered four sides ("Fade from Bottom") and three preset ends. It
was dropped: four sides cannot do a diagonal, and "from Bottom" beside a direction picker reads
the opposite way to it.

## Design

### Settings

Three settings in the **overlay** group, all responsive (settings version 27):

- **`overlay.fade`** — `none` (default: flat, as today) or `linear`.
- **`overlay.direction`** — the background gradient's choices less `radial` (`up`, `down`,
  `across`, `diagonal`), or a custom angle, `deg`, 0–360. Default `down`.
- **`overlay.fade_end`** — where the overlay reaches clear: `50`, `75`, `100` (shown as Half,
  Three quarters, Full), or a custom `%`, 0–100. Default `100`.

The overlay's colour (its tone, or the Overlay colour) is solid at the start; its existing opacity
sets that strength for the whole layer, so the fade runs from that opacity to nothing.

### Angle convention

The same as gradient backgrounds and CSS: the angle points from the solid end toward the clear
end. `up` (0°) is solid at the bottom, clear toward the top — the usual scrim behind a headline at
the bottom; `down` (180°) solid at the top; `across` (90°) solid at the left; `diagonal` (135°)
solid at the top left. The inspector says which end is solid (below), so no setting is worded as
"from" a side.

### Up in the shared picker

**Up** (0°) is a new preset of the one direction picker, so background gradients gain it too
(`gradient.direction` choice `up`, settings version 27 with the rest): the commonest scrim has a
preset, which — unlike a custom angle — draws on an older `style_classes()` Container template.
Its icon is an upward arrow, first in the row.

### Drawing

- The overlay layer is still `.thallo-block-container__overlay`, coloured by `--thallo-overlay-bg`
  and weighted by `--thallo-overlay-opacity`.
- The compiler maps the three settings to variables on the Container's root, per width, as it does
  tone and opacity: `overlay.fade` `linear` sets `--thallo-overlay-fade: linear-gradient(
  var(--thallo-overlay-angle, 180deg), var(--thallo-overlay-bg, transparent) 0%, transparent
  var(--thallo-overlay-end, 100%))`, `none` sets it to `initial`; a direction preset sets
  `--thallo-overlay-angle`; a fade-end preset sets `--thallo-overlay-end`.
- Custom values use the established custom-value machinery: the `custom` class of
  `overlay.direction` or `overlay.fade_end` sets the variable from that width's
  `--t-custom-*` variable (registered, non-inheriting), which `style_element()` writes on the root.
- The theme's overlay rule becomes `background: var(--thallo-overlay-fade,
  var(--thallo-overlay-bg, transparent))`. Every Container starts from
  `--thallo-overlay-fade: initial; --thallo-overlay-angle: initial; --thallo-overlay-end: initial`
  beside its other overlay variables, so a nested Container never takes its parent's fade, angle or
  end.
- With no tone (overlay none at that width) there is nothing to fade: the layer stays transparent.

### Older templates

Presets and custom values part ways, as custom values do everywhere:

- **Presets** (`fade`, the direction choices, Half / Three quarters / Full) are classes and fixed
  variables. They draw on any Container template, including one still written with
  `style_classes()`.
- **Custom angles and ends need `style_element()`.** On a template that draws the root through
  `style_classes()`, a custom `overlay.direction` or `overlay.fade_end` is dropped there exactly as
  a custom padding is: no `custom` class is emitted (so never a class without its variable), and
  the setting falls through to the next layer's value, else its default (`down`, `100`). The
  inspector shows Custom disabled on such a template, with the usual reason (`custom_unsupported`).
- The default theme's Container template already uses `style_element()` (beta.116), so this
  affects only theme overrides that have not moved.

### Inspector

In the Style tab's Overlay group, after Opacity, per width like the group's other rows:

- **Fade** — None / Linear.
- **Direction** — the background gradient's direction picker (the same component), with Custom
  opening the angle entry. Shown when Fade is Linear.
- **Fade ends at** — Half, Three quarters, Full, and Custom opening a `%` entry. Shown when Fade
  is Linear.
- **A small preview**: a square over a checkerboard (standing for the photo) with the overlay
  drawn at the active width's colour, opacity, angle and end, its solid end marked "Colour" and its
  clear end "Clear". It is what makes the direction unambiguous.

Style classes carry the three settings, and Save as style class lifts them, as every schema path.

## Constraints

- Settings version 27, compiler version bump; starters' `style_paths` snapshot gains the three
  paths wherever a starter offers `overlay`. `gradient.direction` gains the `up` choice.
- A PHP render test: a `style_classes()` Container template with `overlay.direction` `up` emits
  the `up` class and no custom variable.
- Validation: the custom angle 0–360 `deg` and the end 0–100 `%` reuse the literal-value rules;
  custom values are refused on page styles and frames as every literal is.
- The block's own Overlay field (`data.overlay`, none/light/dark) is unchanged and still the
  starting value; the fade applies to whichever tone is in force.
- Changelog bullet under Added; the style settings reference gets the three rows; THEMING.md notes
  `--thallo-overlay-fade`, `--thallo-overlay-angle` and `--thallo-overlay-end` for themes that draw
  their own overlay layer.

## Proof

Browser cases, sampled pixels over a known image:

1. Each preset direction: solid at the named end, image showing through at the far end — Up
   solid at the bottom and clear at the top, checked on its own.
2. A custom diagonal (45°): solid at the bottom left, clear at the top right.
3. Different angles at different widths: 0° on a phone, 90° from `md`, each at its viewport.
4. A custom end (30%): clear from 30% on; and Half.
5. Opacity 50 with a fade: the solid end at half strength.
6. A nested Container with no fade of its own inside one with a fade: its overlay is flat.
7. An older `style_classes()` Container template: a preset fade draws, Up included (solid at the
   bottom, no `--t-custom-*` variable on the element); a custom angle emits no `custom` class and
   draws the next layer's direction, else `down`.
9. A background gradient with Direction Up: Fade to at the top, From at the bottom.
8. No fade set: pixels identical to today's flat overlay.

## Left to the builder

- Whether the inspector hides the three rows when the overlay has no tone at any width.
- The preview's size and where it sits in the group.
