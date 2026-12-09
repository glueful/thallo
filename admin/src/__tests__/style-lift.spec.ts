import { describe, expect, it } from 'vitest'
import { capabilityPaths } from '@/style/detach'
import { liftPreservesAppearance, liftedDeclarations } from '@/style/lift'

// Visual builder spec §4.5: a lift moves explicit declarations only and must preserve appearance.
const pad = (bp: string, token: string) => ({
  spacing: { padding: { top: { [bp]: { type: 'token', value: `spacing.${token}` } } } },
})
const merge = (...styles: Record<string, unknown>[]) => {
  const out: Record<string, unknown> = { spacing: { padding: { top: {} } } }
  for (const s of styles) {
    Object.assign(
      (out.spacing as { padding: { top: Record<string, unknown> } }).padding.top,
      (s.spacing as { padding: { top: Record<string, unknown> } }).padding.top,
    )
  }
  return out
}
const spacing = capabilityPaths(['spacing'])

describe('save as style class', () => {
  it('lifts explicit declarations only, in table order', () => {
    const style = { radius: { type: 'reset' }, ...merge(pad('md', 'sm'), pad('base', 'lg')) }
    expect(liftedDeclarations(style)).toEqual([
      {
        path: 'spacing.padding.top',
        breakpoint: 'base',
        value: { type: 'token', value: 'spacing.lg' },
      },
      {
        path: 'spacing.padding.top',
        breakpoint: 'md',
        value: { type: 'token', value: 'spacing.sm' },
      },
      { path: 'radius', breakpoint: null, value: { type: 'reset' } },
    ])
  })

  it('preserves appearance across the §1.6 table rows and a reset row', () => {
    const classA = { id: 'a', style: merge(pad('base', 'lg'), pad('md', 'xl')) }
    for (const instance of [
      pad('base', 'sm'),
      pad('md', 'sm'),
      merge(pad('base', 'sm'), pad('md', 'sm')),
      { spacing: { padding: { top: { md: { type: 'reset' } } } } },
    ]) {
      const lifted = { id: 'new', style: instance }
      expect(liftPreservesAppearance([classA], instance, lifted, spacing)).toBe(true)
    }
  })

  it('detects a class that does not carry what the instance declared', () => {
    const instance = pad('md', 'sm')
    expect(
      liftPreservesAppearance([], instance, { id: 'new', style: pad('md', 'lg') }, spacing),
    ).toBe(false)
    expect(liftPreservesAppearance([], instance, { id: 'new', style: {} }, spacing)).toBe(false)
  })
})

// Custom style values spec §5 (Review Focus 1): a literal lifts with its unit, and never onto a path
// whose units lack it.
describe('save as style class — custom values', () => {
  const literal = (number: number, unit: string) => ({ type: 'literal', number, unit })
  const widthOnly = capabilityPaths(['width', 'spacing'])

  it('lifts a literal as it is', () => {
    const style = { spacing: { padding: { top: { base: literal(12, 'px') } } } }
    expect(liftedDeclarations(style)).toEqual([
      { path: 'spacing.padding.top', breakpoint: 'base', value: literal(12, 'px') },
    ])
    const lifted = { id: 'new', style }
    expect(liftPreservesAppearance([], style, lifted, widthOnly)).toBe(true)
  })

  it('lifts a unitless line height, and refuses a unitless font size', () => {
    const leading = { typography: { line_height: { base: literal(1.4, '') } } }
    expect(liftedDeclarations(leading)).toEqual([
      { path: 'typography.line_height', breakpoint: 'base', value: literal(1.4, '') },
    ])
    const size = { typography: { size: { base: literal(1.4, '') } } }
    expect(liftedDeclarations(size)).toEqual([])
  })

  it('refuses letter spacing values on a line height, and lifts them on letter spacing', () => {
    for (const value of [literal(-1, 'px'), literal(-0.02, 'em')]) {
      const style = { typography: { line_height: { base: value } } }
      expect(liftedDeclarations(style)).toEqual([])
      expect(
        liftPreservesAppearance(
          [],
          style,
          { id: 'new', style: {} },
          capabilityPaths(['typography']),
        ),
      ).toBe(false)
    }
    const tracking = { typography: { letter_spacing: literal(-1, 'px') } }
    expect(liftedDeclarations(tracking)).toEqual([
      { path: 'typography.letter_spacing', breakpoint: null, value: literal(-1, 'px') },
    ])
  })

  it('refuses to lift a % width literal onto padding', () => {
    const style = { spacing: { padding: { top: { base: literal(50, '%') } } } }
    expect(liftedDeclarations(style)).toEqual([])
    const lifted = { id: 'new', style: {} }
    expect(liftPreservesAppearance([], style, lifted, widthOnly)).toBe(false)
  })
})

describe('a gradient', () => {
  it('lifts a gradient whole', () => {
    const gradient = {
      to: { type: 'token', value: 'color.accent' },
      from_opacity: { type: 'literal', number: 30, unit: '%' },
      to_opacity: { type: 'literal', number: 90, unit: '%' },
      direction: { type: 'literal', number: 45, unit: 'deg' },
      from_stop: { type: 'literal', number: 20, unit: '%' },
      to_stop: { type: 'literal', number: 70, unit: '%' },
    }
    const style = { gradient }
    expect(liftedDeclarations(style)).toEqual(
      Object.entries(gradient).map(([key, value]) => ({
        path: `gradient.${key}`,
        breakpoint: null,
        value,
      })),
    )
    const paths = capabilityPaths(['colors'])
    expect(paths).toContain('gradient.to')
    expect(liftPreservesAppearance([], style, { id: 'new', style }, paths)).toBe(true)
  })
})
