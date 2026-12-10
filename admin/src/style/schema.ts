import type { PropertyDefinition } from './types'
import { CORNERS, SIDES, sets } from './choiceSets'

// Mirror of `Thallo\Contracts\Style\StyleSchema::properties()` (spec §1.3). The fixture contract
// (`resolver-fixtures/v1`) pins that both runtimes agree; the style-schema endpoint is the
// runtime source for controls.
const token = (
  path: string,
  group: string,
  responsive: boolean,
  domain: string,
): PropertyDefinition => ({
  path,
  group,
  responsive,
  tokenDomain: domain,
  choices: null,
  kinds: ['token', 'reset'],
})
const choice = (
  path: string,
  group: string,
  responsive: boolean,
  choices: string[],
): PropertyDefinition => ({
  path,
  group,
  responsive,
  tokenDomain: null,
  choices,
  kinds: ['choice', 'reset'],
})
// A typeface ID (block typeface spec §1), validated by shape: no token domain, no closed choices.
const font = (path: string, group: string, responsive: boolean): PropertyDefinition => ({
  path,
  group,
  responsive,
  tokenDomain: null,
  choices: null,
  kinds: ['font', 'reset'],
})

// A path that takes only a typed value (or a reset): a gradient's opacities and stops.
const literalOnly = (path: string, group: string): PropertyDefinition => ({
  path,
  group,
  responsive: false,
  tokenDomain: null,
  choices: null,
  kinds: ['reset'],
})

const BASE_PROPERTIES: PropertyDefinition[] = [
  ...['top', 'right', 'bottom', 'left'].map((s) =>
    token(`spacing.padding.${s}`, 'spacing', true, 'spacing'),
  ),
  ...['top', 'bottom'].map((s) => token(`spacing.margin.${s}`, 'spacing', true, 'spacing')),
  token('width', 'width', true, 'width'),
  // alignment.content distributes a container's children, so it carries the distribution
  // keywords too (container-layout spec §3.2); text and self place one box.
  ...['text', 'content', 'self'].map((k) =>
    choice(
      `alignment.${k}`,
      'alignment',
      true,
      k === 'content'
        ? ['start', 'center', 'end', 'between', 'around', 'evenly']
        : ['start', 'center', 'end'],
    ),
  ),
  token('typography.size', 'typography', true, 'typography.size'),
  choice('typography.weight', 'typography', true, ['regular', 'medium', 'semibold', 'bold']),
  choice('visibility', 'visibility', true, ['visible', 'hidden']),
  token('shadow', 'shadow', true, 'shadow'),
  token('radius', 'radius', false, 'radius'),
  ...['surface', 'text', 'border'].map((p) => token(`colors.${p}`, 'colors', false, 'color')),
  choice('border.width', 'border', false, ['none', 'thin', 'thick']),
  choice('border.style', 'border', false, ['solid', 'dashed']),
  // Layout (container-layout spec §3.2): parent properties on a container's `inner` target, the
  // band's own on its `root`, and the `layout.item` group on any block that sizes itself inside
  // a flex or grid parent.
  choice('layout.display', 'layout', true, ['flex', 'grid']),
  choice('layout.direction', 'layout', true, ['row', 'column', 'row-reverse', 'column-reverse']),
  choice('layout.wrap', 'layout', true, ['nowrap', 'wrap']),
  choice('layout.align_items', 'layout', true, ['start', 'center', 'end', 'stretch', 'baseline']),
  choice('layout.columns', 'layout', true, [
    '1',
    '2',
    '3',
    '4',
    '6',
    '12',
    '1-2',
    '2-1',
    '1-3',
    '3-1',
    '1-2-1',
    '1-1-2',
    '2-1-1',
  ]),
  token('layout.gap.column', 'layout', true, 'spacing'),
  token('layout.gap.row', 'layout', true, 'spacing'),
  token('layout.content_width', 'layout', true, 'width'),
  token('layout.gutter', 'layout', true, 'spacing'),
  choice('layout.min_height', 'layout', true, ['auto', 'half', 'screen']),
  // One value for every width: an overflow that changed with the viewport would hide content at
  // one size and not another.
  choice('layout.overflow', 'layout', false, ['visible', 'hidden', 'auto']),
  choice('layout.span', 'layout.item', true, [
    '1',
    '2',
    '3',
    '4',
    '5',
    '6',
    '7',
    '8',
    '9',
    '10',
    '11',
    '12',
    'full',
  ]),
  choice('layout.basis', 'layout.item', true, ['auto', '1/4', '1/3', '1/2', '2/3', '3/4', 'full']),
  choice('layout.grow', 'layout.item', true, ['0', '1']),
  choice('layout.shrink', 'layout.item', true, ['0', '1']),
  choice('layout.align_self', 'layout.item', true, ['start', 'center', 'end', 'stretch']),
  // A block's marker (a feature's icon chip or number badge): corners and a shadow of its own.
  // Their own paths because `radius` and `shadow` are the card's — one path holds one value.
  token('marker.radius', 'marker', false, 'radius'),
  token('marker.shadow', 'marker', true, 'shadow'),
  // A tabs block's strip: the bar's corners, and the tab's — the pill behind the active label.
  // Their own paths for the same reason: `radius` is the panels area's.
  token('tabs.bar_radius', 'tabs', false, 'radius'),
  token('tabs.tab_radius', 'tabs', false, 'radius'),
  // Which sides the border is drawn on: in the border's group, so a block with a border has it. Any
  // set of them (settings version 18).
  choice('border.sides', 'border', false, sets(SIDES)),
  // Settings version 18: which corners the Corners size rounds — anchored to `radius`, so wherever
  // Corners is, so is this (capabilities.ts ANCHORED).
  choice('corners', 'radius', false, sets(CORNERS)),
  // The backdrop pair, a group a block or region opts into: how much of the background colour
  // shows (a percentage), and how much of what lies behind the element is blurred.
  choice('colors.surface_opacity', 'backdrop', false, ['100', '90', '80', '70', '60', '50']),
  choice('backdrop.blur', 'backdrop', false, ['none', 'sm', 'md', 'lg']),
  // Settings version 26 (gradient backgrounds spec): Background fading to a second colour,
  // anchored to `colors.surface` (capabilities.ts ANCHORED), one value for every width. The
  // opacities and stops take only a typed value (LITERAL_UNITS adds the kind).
  token('gradient.to', 'gradient', false, 'color'),
  literalOnly('gradient.from_opacity', 'gradient'),
  literalOnly('gradient.to_opacity', 'gradient'),
  choice('gradient.direction', 'gradient', false, ['up', 'down', 'across', 'diagonal', 'radial']),
  literalOnly('gradient.from_stop', 'gradient'),
  literalOnly('gradient.to_stop', 'gradient'),
  // The third typography property: how far apart a text's lines sit. Responsive, as size is.
  choice('typography.line_height', 'typography', true, [
    'tight',
    'snug',
    'normal',
    'relaxed',
    'loose',
  ]),
  // The fourth: the typeface, one value for every width this release (settings version 11).
  font('typography.family', 'typography', false),
  // Letter spacing, casing and decoration (settings version 12): one value for every width, each
  // independent of the others — uppercase brings no tracking. Decoration's `none` is an explicit
  // value, distinct from a reset to the theme.
  choice('typography.letter_spacing', 'typography', false, ['tight', 'normal', 'wide', 'wider']),
  choice('typography.transform', 'typography', false, [
    'none',
    'uppercase',
    'lowercase',
    'capitalize',
  ]),
  choice('typography.decoration', 'typography', false, ['none', 'underline', 'line-through']),
  // Motion: how a block ENTERS as it scrolls into view (`motion`, any block); how a block that
  // arranges children spaces out THEIR entrances (`motion.children`); and Ken Burns, a picture
  // drifting inside its frame (`motion.media`). None is responsive: an entrance is one event.
  choice('motion.entrance', 'motion', false, [
    'none',
    'fade',
    'fade-up',
    'fade-down',
    'slide-left',
    'slide-right',
    'zoom-in',
  ]),
  choice('motion.duration', 'motion', false, ['fast', 'normal', 'slow']),
  choice('motion.delay', 'motion', false, ['none', 'short', 'medium', 'long']),
  choice('motion.repeat', 'motion', false, ['once', 'always']),
  choice('motion.stagger', 'motion.children', false, ['none', 'short', 'medium', 'long']),
  choice('motion.ken_burns', 'motion.media', false, [
    'none',
    'zoom-in',
    'zoom-out',
    'pan-left',
    'pan-right',
  ]),
  // A hero's aside — the blocks in its media column — padded and filled as a panel of its own.
  // The padding is a side each, as the block's own is.
  ...(['top', 'right', 'bottom', 'left'] as const).map((side) =>
    token(`aside.padding.${side}`, 'aside', true, 'spacing'),
  ),
  token('aside.surface', 'aside', false, 'color'),
  // How tall a Logos block draws its logos, and how wide one may get (settings version 13): per
  // width, each logo keeping its proportions.
  choice('logos.height', 'logos', true, ['sm', 'md', 'lg', 'xl']),
  choice('logos.max_width', 'logos', true, ['sm', 'md', 'lg', 'xl']),
  // A text's style, upright or italic (settings version 14), for every target and part with
  // Typography; and the Footer block's divider — the line under its top section, by its bottom edge.
  choice('typography.style', 'typography', false, ['normal', 'italic']),
  token('footer.divider_color', 'footer', false, 'color'),
  choice('footer.divider_width', 'footer', false, ['none', 'thin', 'medium', 'thick']),
  choice('footer.divider_style', 'footer', false, ['solid', 'dashed', 'dotted']),
  // Settings version 15 (hover state spec §2): the element's opacity, and the hover state — the hover
  // version of each colour and of opacity. Not responsive.
  choice('opacity', 'opacity', false, ['100', '90', '80', '70', '60', '50']),
  token('hover.colors.text', 'hover', false, 'color'),
  token('hover.colors.surface', 'hover', false, 'color'),
  token('hover.colors.border', 'hover', false, 'color'),
  choice('hover.opacity', 'hover', false, ['100', '90', '80', '70', '60', '50']),
  // Settings version 19: a link's weight and the line under it, on hover.
  choice('hover.typography.weight', 'hover', false, ['regular', 'medium', 'semibold', 'bold']),
  choice('hover.typography.decoration', 'hover', false, ['none', 'underline', 'line-through']),
  // Settings version 16: a Feature's marker colour, background and size, and the space between the
  // marker and the text.
  token('marker.color', 'marker', false, 'color'),
  token('marker.background', 'marker', false, 'color'),
  token('marker.size', 'marker', true, 'typography.size'),
  token('feature.gap', 'feature', true, 'spacing'),
  // Settings version 17: where a Feature's marker sits against its text.
  choice('feature.align', 'feature', true, ['start', 'center', 'end']),
  // Settings version 20: the room inside a Feature's marker, all four sides.
  token('marker.padding', 'marker', true, 'spacing'),
  // Settings version 21: where an item sits in its row, per screen size, and which side of it takes
  // the row's free space; and a Navigation block's menu button icon size, one for every width.
  choice('layout.order', 'layout.item', true, ['first', 'default', 'last']),
  choice('layout.push', 'layout.item', true, ['none', 'before', 'after', 'both']),
  choice('menu_button.size', 'menu_button', false, ['sm', 'md', 'lg']),
  // Settings version 22: a Container's overlay over its background, per screen size.
  choice('overlay.tone', 'overlay', true, ['none', 'light', 'dark', 'color']),
  choice('overlay.opacity', 'overlay', true, ['25', '50', '75']),
  // Settings version 23: the colour an overlay set to Colour takes, one for every width.
  token('overlay.color', 'overlay', false, 'color'),
  // Settings version 27 (overlay fade): the overlay fades to clear, per screen size — Linear, its
  // direction (the gradient picker's, less radial, or an angle) and where it reaches clear.
  choice('overlay.fade', 'overlay', true, ['none', 'linear']),
  choice('overlay.direction', 'overlay', true, ['up', 'down', 'across', 'diagonal']),
  choice('overlay.fade_end', 'overlay', true, ['50', '75', '100']),
  // Settings version 29 (overlay control, Part 2): Fade to (one colour, or Clear), its opacity,
  // and where the fade starts.
  token('overlay.to', 'overlay', false, 'color'),
  choice('overlay.to_opacity', 'overlay', true, ['25', '50', '75', '100']),
  choice('overlay.fade_start', 'overlay', true, ['0', '25', '50']),
]

// Settings version 24 (custom style values spec §1–2): the paths that take a typed length beside
// their presets, on a block's style only, and each one's units with inclusive bounds. Mirrors
// `StyleSchema::LITERAL_PATHS` and `literalUnits()`; `style-schema/literal-units.json` pins both.
export type LiteralUnits = Record<string, { min: number; max: number }>

const MIN_HEIGHT: LiteralUnits = {
  px: { min: 0, max: 4000 },
  rem: { min: 0, max: 250 },
  vh: { min: 0, max: 100 },
  svh: { min: 0, max: 100 },
  dvh: { min: 0, max: 100 },
}
const WIDTH: LiteralUnits = {
  px: { min: 1, max: 4000 },
  rem: { min: 1, max: 250 },
  '%': { min: 1, max: 100 },
  vw: { min: 1, max: 100 },
}
const SPACE: LiteralUnits = {
  px: { min: 0, max: 1000 },
  rem: { min: 0, max: 60 },
  em: { min: 0, max: 60 },
}
const MARGIN: LiteralUnits = {
  px: { min: -1000, max: 1000 },
  rem: { min: -60, max: 60 },
  em: { min: -60, max: 60 },
}
const RADIUS: LiteralUnits = {
  px: { min: 0, max: 1000 },
  rem: { min: 0, max: 60 },
  '%': { min: 0, max: 50 },
}
// Settings version 25 (custom type values): the lettering's size, line height and spacing, and a
// Feature marker's size. `''` is a line height without a unit — a factor of the text's size — and
// is listed first; the Custom control calls it Unitless.
const FONT_SIZE: LiteralUnits = {
  px: { min: 1, max: 400 },
  rem: { min: 0.1, max: 25 },
  em: { min: 0.1, max: 25 },
}
const LINE_HEIGHT: LiteralUnits = {
  '': { min: 0.5, max: 5 },
  px: { min: 1, max: 400 },
  rem: { min: 0.1, max: 25 },
}
const LETTER_SPACING: LiteralUnits = {
  em: { min: -0.5, max: 1 },
  px: { min: -20, max: 40 },
}

// Settings version 26 (gradient backgrounds): the two colours' opacities and the blend's stops,
// and the angle.
const PERCENT: LiteralUnits = { '%': { min: 0, max: 100 } }
const ANGLE: LiteralUnits = { deg: { min: 0, max: 360 } }

const LITERAL_UNITS: Record<string, LiteralUnits> = {
  'layout.min_height': MIN_HEIGHT,
  width: WIDTH,
  'layout.content_width': WIDTH,
  'spacing.padding.top': SPACE,
  'spacing.padding.right': SPACE,
  'spacing.padding.bottom': SPACE,
  'spacing.padding.left': SPACE,
  'spacing.margin.top': MARGIN,
  'spacing.margin.bottom': MARGIN,
  'layout.gap.column': SPACE,
  'layout.gap.row': SPACE,
  radius: RADIUS,
  'typography.size': FONT_SIZE,
  'typography.line_height': LINE_HEIGHT,
  'typography.letter_spacing': LETTER_SPACING,
  'marker.size': FONT_SIZE,
  'gradient.from_opacity': PERCENT,
  'gradient.to_opacity': PERCENT,
  'gradient.direction': ANGLE,
  'gradient.from_stop': PERCENT,
  'gradient.to_stop': PERCENT,
  'overlay.direction': ANGLE,
  'overlay.opacity': PERCENT,
  'overlay.fade_end': PERCENT,
  'overlay.to_opacity': PERCENT,
  'overlay.fade_start': PERCENT,
}

/** A path's custom-length units and bounds, or null for a path that takes none. */
export function literalUnits(path: string): LiteralUnits | null {
  return LITERAL_UNITS[path] ?? null
}

const PROPERTIES: PropertyDefinition[] = BASE_PROPERTIES.map((p) =>
  p.path in LITERAL_UNITS ? { ...p, kinds: [...(p.kinds ?? []), 'literal'] } : p,
)

const BY_PATH = new Map(PROPERTIES.map((p) => [p.path, p]))

export function propertyDefinition(path: string): PropertyDefinition | null {
  return BY_PATH.get(path) ?? null
}

export function styleProperties(): readonly PropertyDefinition[] {
  return PROPERTIES
}
