import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import ResponsiveField from '@/editor/inspector/controls/ResponsiveField.vue'
import type { StylePropertyRow } from '@/queries/styleSchema'
import { paletteFixture } from './helpers/classEditorSchema'
import { literalUnits } from '@/style/schema'

const padding: StylePropertyRow = {
  path: 'spacing.padding.top',
  group: 'spacing',
  kinds: ['token', 'reset'],
  responsive: true,
  token_domain: 'spacing',
  choices: null,
}
const radius: StylePropertyRow = {
  path: 'radius',
  group: 'radius',
  kinds: ['token', 'reset'],
  responsive: false,
  token_domain: 'radius',
  choices: null,
}
const vocabulary = {
  domains: { spacing: ['none', 'sm', 'lg'], radius: ['none', 'full'] },
  values: { 'spacing.lg': 'var(--space-4)', 'spacing.sm': '0.5rem', 'radius.full': '999px' },
}

function mountField(
  def: StylePropertyRow,
  style: Record<string, unknown>,
  bp: 'base' | 'md' | 'lg' = 'md',
) {
  return mount(ResponsiveField, {
    props: { def, label: 'Padding top', style, classes: [], activeBreakpoint: bp, vocabulary },
  })
}

describe('ResponsiveField', () => {
  it('shows the effective value, its state and the breakpoint indicator bound to the active breakpoint', () => {
    const w = mountField(padding, {
      spacing: { padding: { top: { base: { type: 'token', value: 'spacing.sm' } } } },
    })
    expect(w.find('[data-test="breakpoint-md"]').attributes('aria-pressed')).toBe('true')
    expect(w.find('[data-test="style-state"]').text()).toBe('inherited') // md inherits base
    expect(w.find('[data-test="token-spacing.sm"]').attributes('aria-pressed')).toBe('true')
    expect(w.find('[data-test="token-spacing.lg"]').attributes('title')).toContain('var(--space-4)')
  })

  it('editing writes at the ACTIVE breakpoint; Reset writes a reset; Apply to all emits set-all', async () => {
    const w = mountField(padding, {})
    expect(w.find('[data-test="style-state"]').text()).toBe('theme')
    await w.find('[data-test="token-spacing.lg"]').trigger('click')
    expect(w.emitted('set')?.[0]).toEqual([
      'spacing.padding.top',
      'md',
      { type: 'token', value: 'spacing.lg' },
    ])
    await w.find('[data-test="style-reset"]').trigger('click')
    expect(w.emitted('set')?.[1]).toEqual(['spacing.padding.top', 'md', { type: 'reset' }])

    const set = mountField(padding, {
      spacing: { padding: { top: { md: { type: 'token', value: 'spacing.lg' } } } },
    })
    expect(set.find('[data-test="style-state"]').text()).toBe('set')
    await set.find('[data-test="style-apply-all"]').trigger('click')
    expect(set.emitted('set-all')?.[0]).toEqual([
      'spacing.padding.top',
      { type: 'token', value: 'spacing.lg' },
    ])
    await set.find('[data-test="style-clear"]').trigger('click')
    expect(set.emitted('set')?.[0]).toEqual(['spacing.padding.top', 'md', null])
  })

  it('clicking a breakpoint asks the page to switch the active breakpoint (never inferred)', async () => {
    const w = mountField(padding, {})
    await w.find('[data-test="breakpoint-lg"]').trigger('click')
    expect(w.emitted('update:activeBreakpoint')?.[0]).toEqual(['lg'])
  })

  it('a non-responsive property has no indicator and writes with a null breakpoint', async () => {
    const w = mountField(radius, { radius: { type: 'reset' } })
    expect(w.find('[data-test="breakpoint-md"]').exists()).toBe(false)
    expect(w.find('[data-test="style-state"]').text()).toBe('reset')
    await w.find('[data-test="token-radius.full"]').trigger('click')
    expect(w.emitted('set')?.[0]).toEqual(['radius', null, { type: 'token', value: 'radius.full' }])
  })
})

describe('ResponsiveField › colour (custom palette spec §5.2)', () => {
  const textColour: StylePropertyRow = {
    path: 'colors.text',
    group: 'colors',
    kinds: ['token', 'reset'],
    responsive: false,
    token_domain: 'color',
    choices: null,
  }

  it('shows the palette in the picker and clears an unavailable colour', async () => {
    const w = mount(ResponsiveField, {
      props: {
        def: textColour,
        label: 'Text colour',
        style: { colors: { text: { type: 'token', value: 'color.brand-3' } } },
        classes: [],
        activeBreakpoint: 'base',
        vocabulary: { domains: { color: ['text', 'brand-1', 'brand-3'] }, values: {} },
        palette: paletteFixture({ 'brand-3': null }),
        scopedSkin: true,
      },
    })
    expect(w.find('[data-test="token-color.brand-1"]').text()).toContain('Gold dark')
    expect(w.find('[data-test="swatch-site-default"]').exists()).toBe(true)
    await w.find('[data-test="unavailable-clear"]').trigger('click')
    expect(w.emitted('set')?.[0]).toEqual(['colors.text', null, null])
  })
})

// Custom style values spec §5: the Custom entry beside a row's presets.
describe('ResponsiveField — Custom', () => {
  const withUnits = (def: StylePropertyRow): StylePropertyRow => ({
    ...def,
    kinds: [...def.kinds, 'literal'],
    literal_units: literalUnits(def.path),
  })
  const minHeight: StylePropertyRow = withUnits({
    path: 'layout.min_height',
    group: 'layout',
    kinds: ['choice', 'reset'],
    responsive: true,
    token_domain: null,
    choices: ['auto', 'half', 'screen'],
  })
  const mountCustom = (
    def: StylePropertyRow,
    style: Record<string, unknown>,
    custom?: 'on' | 'needs-template',
  ) =>
    mount(ResponsiveField, {
      props: {
        def,
        label: 'Field',
        style,
        classes: [],
        activeBreakpoint: 'base',
        vocabulary,
        custom,
      } as never,
    })

  it('is absent unless the context offers it', () => {
    expect(mountCustom(withUnits(padding), {}).find('[data-test="custom-entry"]').exists()).toBe(
      false,
    )
    expect(mountCustom(padding, {}, 'on').find('[data-test="custom-entry"]').exists()).toBe(false)
  })

  it('writes a literal at the active breakpoint from a token row', async () => {
    const w = mountCustom(withUnits(padding), {}, 'on')
    await w.find('[data-test="custom-entry"]').trigger('click')
    await w.find('[data-test="custom-length-unit"]').setValue('px')
    await w.find('[data-test="custom-length-number"]').setValue('12')
    await w.find('[data-test="custom-length-number"]').trigger('change')
    expect(w.emitted('set')?.slice(-1)[0]).toEqual([
      'spacing.padding.top',
      'base',
      { type: 'literal', number: 12, unit: 'px' },
    ])
  })

  it('offers Custom on a choice row and presses it for a stored literal', () => {
    const w = mountCustom(
      minHeight,
      { layout: { min_height: { base: { type: 'literal', number: 420, unit: 'px' } } } },
      'on',
    )
    expect(w.find('[data-test="custom-entry"]').attributes('aria-pressed')).toBe('true')
    expect(w.find('[data-test="choice-half"]').attributes('aria-pressed')).toBe('false')
    expect((w.find('[data-test="custom-length-number"]').element as HTMLInputElement).value).toBe(
      '420',
    )
  })

  it("is disabled with the message where the block's template cannot draw it", () => {
    const w = mountCustom(
      withUnits(padding),
      { spacing: { padding: { top: { base: { type: 'literal', number: 12, unit: 'px' } } } } },
      'needs-template',
    )
    expect(w.find('[data-test="custom-entry"]').attributes('disabled')).toBeDefined()
    expect(w.find('[data-test="custom-unavailable"]').text()).toBe(
      "This block's template needs updating to use custom values",
    )
    expect(w.find('[data-test="custom-not-applied"]').text()).toContain('12px')
    expect(w.find('[data-test="custom-not-applied"]').text()).toContain('not applied')
  })
})
