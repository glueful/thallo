// A block's gradient as the server draws it (gradient backgrounds spec): its settings combine per
// setting across the block's layers — its own style over its classes, the last class highest — and
// only then is it decided whether a gradient draws. A Fade to naming a brand colour the palette no
// longer has falls through to a lower layer's; a reset at any layer turns it off.
import type { StyleSchemaResult } from '@/queries/styleSchema'
import type { StyleClassRef, StyleValue } from './types'

export type StopSource = 'own' | 'class' | 'default'

export interface GradientState {
  /** Whether a gradient draws: an available Fade to is in force. */
  active: boolean
  /** The Fade to colour token in force, or null. */
  to: string | null
  stops: { start: number; end: number; startSource: StopSource; endSource: StopSource }
  /** The end is before the start: it is drawn at the start. */
  crossed: boolean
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

function valueAt(style: Record<string, unknown> | undefined, key: string): StyleValue | null {
  const group = style?.gradient
  if (typeof group !== 'object' || group === null) return null
  const v = (group as Record<string, unknown>)[key]
  return typeof v === 'object' && v !== null && typeof (v as { type?: unknown }).type === 'string'
    ? (v as StyleValue)
    : null
}

/** The block's layers, highest first: its own style, then its classes from last to first. */
function layers(
  style: Record<string, unknown>,
  classes: StyleClassRef[],
): { source: StopSource; style: Record<string, unknown> }[] {
  return [
    { source: 'own', style },
    ...[...classes].reverse().map((c) => ({ source: 'class' as const, style: c.style ?? {} })),
  ]
}

function stop(
  key: 'from_stop' | 'to_stop',
  fallback: number,
  all: ReturnType<typeof layers>,
): { value: number; source: StopSource } {
  for (const layer of all) {
    const v = valueAt(layer.style, key)
    if (v === null) continue
    if (v.type === 'literal') return { value: v.number, source: layer.source }
    break
  }
  return { value: fallback, source: 'default' }
}

export function gradientState(
  style: Record<string, unknown>,
  classes: StyleClassRef[],
  palette: Palette | undefined,
): GradientState {
  const all = layers(style, classes)
  let to: string | null = null
  for (const layer of all) {
    const v = valueAt(layer.style, 'to')
    if (v === null) continue
    if (v.type === 'reset') break
    if (v.type === 'token' && colourAvailable(v.value, palette)) {
      to = v.value
      break
    }
  }
  const start = stop('from_stop', 0, all)
  const end = stop('to_stop', 100, all)
  return {
    active: to !== null,
    to,
    stops: { start: start.value, end: end.value, startSource: start.source, endSource: end.source },
    crossed: end.value < start.value,
  }
}
