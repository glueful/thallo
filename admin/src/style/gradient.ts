// A block's gradient as the server draws it (gradient backgrounds spec): its settings combine per
// setting across the block's layers — its own style over its classes, the last class highest — and
// only then is it decided whether a gradient draws. A Fade to naming a brand colour the palette no
// longer has falls through to a lower layer's; a reset at any layer turns it off. A part drawn over
// other targets on one element (Navigation's current page over its item) composes over theirs.
import type { StyleSchemaResult } from '@/queries/styleSchema'
import type { StyleClassRef, StyleValue } from './types'

export type StopSource = 'own' | 'class' | 'default' | 'beneath'

/** A target a part is drawn over on one element: its label and its own style record. */
export interface Beneath {
  label: string
  style: Record<string, unknown>
}

export interface GradientState {
  /** Whether a gradient draws: an available Fade to is in force. */
  active: boolean
  /** The Fade to colour token in force, or null. */
  to: string | null
  stops: {
    start: number
    end: number
    startSource: StopSource
    endSource: StopSource
    /** The target beneath whose stop is in force, when it is one. */
    startFrom?: string
    endFrom?: string
  }
  /** The end is before the start: it is drawn at the start. */
  crossed: boolean
  /** The block's own Fade to names a brand colour the palette no longer has. */
  removedTo: boolean
  /** The From (Background) colour token in force through the same layers, or null for none. */
  from: string | null
}

type Palette = StyleSchemaResult['palette']

const BRAND = /^color\.brand-(\d+)(?:-contrast)?$/

/** Whether a colour token draws: anything but a brand colour the palette has removed or never had. */
export function colourAvailable(token: string, palette: Palette | undefined): boolean {
  const m = BRAND.exec(token)
  if (m === null || palette === undefined) return true
  const slot = palette.slots[`brand-${m[1]}`]
  return slot !== undefined && slot.state !== 'removed'
}

function valueAt(
  style: Record<string, unknown> | undefined,
  key: string,
  groupName = 'gradient',
): StyleValue | null {
  const group = style?.[groupName]
  if (typeof group !== 'object' || group === null) return null
  const v = (group as Record<string, unknown>)[key]
  return typeof v === 'object' && v !== null && typeof (v as { type?: unknown }).type === 'string'
    ? (v as StyleValue)
    : null
}

interface Layer {
  source: StopSource
  style: Record<string, unknown>
  label?: string
}

/**
 * The block's layers, highest first: its own style, the targets it is drawn over (highest first),
 * then its classes from last to first.
 */
function layers(
  style: Record<string, unknown>,
  classes: StyleClassRef[],
  beneath: Beneath[],
): Layer[] {
  return [
    { source: 'own', style },
    ...beneath.map((b) => ({ source: 'beneath' as const, style: b.style, label: b.label })),
    ...[...classes].reverse().map((c) => ({ source: 'class' as const, style: c.style ?? {} })),
  ]
}

function stop(
  key: 'from_stop' | 'to_stop',
  fallback: number,
  all: Layer[],
): { value: number; source: StopSource; from?: string } {
  for (const layer of all) {
    const v = valueAt(layer.style, key)
    if (v === null) continue
    if (v.type === 'literal') return { value: v.number, source: layer.source, from: layer.label }
    break
  }
  return { value: fallback, source: 'default' }
}

export function gradientState(
  style: Record<string, unknown>,
  classes: StyleClassRef[],
  palette: Palette | undefined,
  beneath: Beneath[] = [],
): GradientState {
  const all = layers(style, classes, beneath)
  const to = colourInForce(all, 'gradient', 'to', palette)
  const start = stop('from_stop', 0, all)
  const end = stop('to_stop', 100, all)
  const own = valueAt(style, 'to')
  return {
    active: to !== null,
    to,
    stops: {
      start: start.value,
      end: end.value,
      startSource: start.source,
      endSource: end.source,
      ...(start.from !== undefined ? { startFrom: start.from } : {}),
      ...(end.from !== undefined ? { endFrom: end.from } : {}),
    },
    crossed: end.value < start.value,
    removedTo: own?.type === 'token' && !colourAvailable(own.value, palette),
    from: colourInForce(all, 'colors', 'surface', palette),
  }
}

/** The highest layer's available colour token for a setting; a reset, or none, is null. */
function colourInForce(
  all: Layer[],
  group: string,
  key: string,
  palette: Palette | undefined,
): string | null {
  for (const layer of all) {
    const v = valueAt(layer.style, key, group)
    if (v === null) continue
    if (v.type === 'reset') return null
    if (v.type === 'token' && colourAvailable(v.value, palette)) return v.value
  }
  return null
}

/**
 * The gradient as drawn where a part may sit on several elements, each over its own targets
 * (`stacks`, one per element): the first element that draws one, else the first. No stacks: the
 * record alone.
 */
export function drawnState(
  style: Record<string, unknown>,
  classes: StyleClassRef[],
  palette: Palette | undefined,
  stacks: Beneath[][] = [],
): GradientState {
  if (stacks.length === 0) return gradientState(style, classes, palette)
  const states = stacks.map((stack) => gradientState(style, classes, palette, stack))
  return states.find((s) => s.active) ?? states[0]!
}
