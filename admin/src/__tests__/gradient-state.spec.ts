// Gradient backgrounds spec: whether a block's gradient is active, and where its blend stops come
// from, read the way the server composes them — per setting, highest layer first, a Fade to naming
// an unavailable brand colour falling through to a lower layer's.
import { describe, expect, it } from 'vitest'
import { drawnState, gradientState } from '@/style/gradient'
import type { StyleSchemaResult } from '@/queries/styleSchema'

const tok = (value: string) => ({ type: 'token', value })
const pct = (number: number) => ({ type: 'literal', number, unit: '%' })
const palette = {
  slots: { 'brand-1': { state: 'removed' }, 'brand-2': { state: 'configured' } },
  labels: {},
} as unknown as StyleSchemaResult['palette']
const cls = (id: string, gradient: Record<string, unknown>) => ({ id, style: { gradient } })

describe('gradientState', () => {
  it('is inactive without a Fade to', () => {
    expect(gradientState({ colors: { surface: tok('color.accent') } }, [], palette).active).toBe(
      false,
    )
  })

  it("is active with a class's Fade to, and inactive after the block's reset", () => {
    const classes = [cls('c1', { to: tok('color.accent') })]
    const on = gradientState({}, classes, palette)
    expect(on).toMatchObject({ active: true, to: 'color.accent' })
    expect(gradientState({ gradient: { to: { type: 'reset' } } }, classes, palette).active).toBe(
      false,
    )
  })

  it("lets an unconfigured brand Fade to fall through to the class's", () => {
    const classes = [cls('c1', { to: tok('color.brand-2') })]
    const state = gradientState({ gradient: { to: tok('color.brand-1') } }, classes, palette)
    expect(state).toMatchObject({ active: true, to: 'color.brand-2' })
    expect(gradientState({ gradient: { to: tok('color.brand-1') } }, [], palette).active).toBe(
      false,
    )
  })

  it("reports a class's start over the block's own end as crossed", () => {
    const classes = [cls('c1', { to: tok('color.accent'), from_stop: pct(80) })]
    const state = gradientState({ gradient: { to_stop: pct(20) } }, classes, palette)
    expect(state.stops).toEqual({ start: 80, end: 20, startSource: 'class', endSource: 'own' })
    expect(state.crossed).toBe(true)
  })

  it('defaults the stops to 0 and 100', () => {
    const state = gradientState({ gradient: { to: tok('color.accent') } }, [], palette)
    expect(state.stops).toEqual({
      start: 0,
      end: 100,
      startSource: 'default',
      endSource: 'default',
    })
    expect(state.crossed).toBe(false)
  })

  it("composes a part over the targets it is drawn over, below the part's own", () => {
    const item = {
      label: 'Menu item',
      style: { gradient: { to: tok('color.accent'), from_stop: pct(20) } },
    }
    const state = gradientState({ gradient: { to_stop: pct(60) } }, [], palette, [item])
    expect(state).toMatchObject({ active: true, to: 'color.accent' })
    expect(state.stops).toEqual({
      start: 20,
      end: 60,
      startSource: 'beneath',
      endSource: 'own',
      startFrom: 'Menu item',
    })
    expect(gradientState({ gradient: { to: { type: 'reset' } } }, [], palette, [item]).active).toBe(
      false,
    )
  })

  it('reads each element a part is drawn on, and shows the first with a gradient', () => {
    const item = { label: 'Menu item', style: {} }
    const sub = { label: 'Submenu item', style: { gradient: { to: tok('color.accent') } } }
    expect(drawnState({}, [], palette, [[item], [sub]])).toMatchObject({ active: true })
    expect(drawnState({}, [], palette, [[item]]).active).toBe(false)
    expect(drawnState({}, [], palette, []).active).toBe(false)
  })

  it("says when the block's own Fade to names a removed brand colour", () => {
    const classes = [cls('c1', { to: tok('color.accent') })]
    expect(
      gradientState({ gradient: { to: tok('color.brand-1') } }, classes, palette),
    ).toMatchObject({ active: true, to: 'color.accent', removedTo: true })
    expect(
      gradientState({ gradient: { to: tok('color.brand-2') } }, classes, palette).removedTo,
    ).toBe(false)
  })
})
