# Overlay fade — design

Status: proposed, 2026-12-09. A small change; follows
[gradient backgrounds](2026-12-09-gradient-backgrounds-design.md), which left `overlay.color` a
plain colour.

## Why

A Container's overlay darkens or tints its background image or video so text over it can be read.
Today it is flat: the whole photo is dimmed evenly. The common need is a **scrim** — solid behind
the text, clear where there is none — so the photo stays bright and the headline stays legible.
Gradient backgrounds cannot do this: Background is drawn *under* the image, the overlay *over* it.

## Goals, non-goals

- **Goal:** the overlay can fade from its colour to clear, in a direction, ending where the author
  says. Per screen width, like the overlay's tone and opacity (text sits at the bottom on a phone,
  at the side on a wide screen).
- **Non-goal:** a second colour. The overlay fades to clear, never to another colour — over a photo
  that is the case that matters, and two colours over an image read as a colour wash, not a scrim.
- **Non-goal:** custom angles, radial fades, more than two stops.
- **Anti-goal:** an existing overlay looking any different. With no fade set, nothing changes.

## Approaches

1. **A fade on the overlay** *(recommended)*: two new overlay settings, a side and an end. Reuses
   the overlay's colour, tone and opacity as they are; small, per width, no new colour handling.
2. **The six gradient settings on the overlay**: Fade to, both opacities, direction, two stops. Full
   power, but a second gradient field in the same tab, a second colour nobody needs over a photo,
   and none of it per width (gradient settings are not responsive).
3. **Fade the Background instead and draw it over the image**: changes what Background means on a
   Container and breaks every Container that has a Background under an image today.

## Design (approach 1)

Two settings in the **overlay** group, both choices and both responsive (settings version 27):

- **`overlay.fade`** — where the overlay is solid: `none` (default: flat, as today), `bottom`,
  `top`, `left`, `right`. The overlay is at full strength on that side and fades to clear across
  the block.
- **`overlay.fade_end`** — how far across the block it reaches clear: `50`, `75`, `100` (per cent;
  default `100`). `50` is a scrim behind the bottom half.

Drawing:

- The overlay layer is still `.thallo-block-container__overlay`; its colour still comes from
  `--thallo-overlay-bg` (the tone, or the Overlay colour) and its strength from
  `--thallo-overlay-opacity`, which still applies to the whole layer — so the fade runs from that
  opacity at the solid side to nothing.
- The compiler maps `overlay.fade` to a variable on the root, as it does tone and opacity:
  `--thallo-overlay-fade: linear-gradient(to top, var(--thallo-overlay-bg) 0%, transparent
  var(--thallo-overlay-end, 100%))` for `bottom` (`to bottom` for `top`, and so on); `none` sets it
  to `initial`. `overlay.fade_end` sets `--thallo-overlay-end`.
- The theme's overlay rule becomes `background: var(--thallo-overlay-fade,
  var(--thallo-overlay-bg, transparent))`, and every Container starts from
  `--thallo-overlay-fade: initial` beside its other overlay variables, so a nested Container never
  takes its parent's fade.
- Because these are classes and variables on the root, not custom values, they work on a Container
  template drawn with `style_classes()` too — no template change, no `custom_targets` gate.
- With no tone (overlay none at that width), there is nothing to fade: the fade draws nothing.

Inspector: the two settings sit in the Style tab's Overlay group after Opacity, labelled **Fade
from** (None, Bottom, Top, Left, Right — icon choices) and **Fade ends at** (Half, Three quarters,
Full). Per width, like the group's other rows. Style classes carry them and Save as style class
lifts them, as every schema path.

## Constraints

- Settings version 27, compiler version bump; starters' `style_paths` snapshot gains the two paths
  wherever a starter offers `overlay`.
- The block's own Overlay field (`data.overlay`, none/light/dark) is unchanged and still the
  starting value; the fade applies to whichever tone is in force.
- Changelog bullet under Added; the style settings reference gets the two rows; THEMING.md notes
  `--thallo-overlay-fade` for themes that draw their own overlay layer.

## Left to the builder

- Whether the inspector hides the two rows when the overlay has no tone at any width.
- The exact icons for the four sides.
- Proof: a browser case per side (sampled pixels solid at the named side, image showing through at
  the far side), `fade_end` 50 clear past the middle, a width that changes side, a nested
  Container without its parent's fade, and an older `style_classes()` Container template.
