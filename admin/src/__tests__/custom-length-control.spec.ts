// Custom style values spec §5: the Custom control — a number and a unit from the row's own units,
// an inline message from the bounds, and nothing emitted while the value is invalid.
import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import CustomLengthControl from '@/editor/inspector/controls/CustomLengthControl.vue'
import { literalUnits } from '@/style/schema'

function mountControl(path: string, modelValue: unknown = null) {
  return mount(CustomLengthControl, { props: { units: literalUnits(path)!, modelValue } as never })
}

async function enter(w: ReturnType<typeof mountControl>, number: string, unit: string) {
  await w.find('[data-test="custom-length-unit"]').setValue(unit)
  const input = w.find('[data-test="custom-length-number"]')
  await input.setValue(number)
  await input.trigger('change')
}

describe('CustomLengthControl', () => {
  it("lists only the row's units: min-height has no %", () => {
    const units = mountControl('layout.min_height')
      .findAll('[data-test="custom-length-unit"] option')
      .map((o) => o.attributes('value'))
    expect(units).toEqual(['px', 'rem', 'vh', 'svh', 'dvh'])
    expect(units).not.toContain('%')
  })

  it('101 vh on min-height says Between 0 and 100 and emits nothing', async () => {
    const w = mountControl('layout.min_height')
    await enter(w, '101', 'vh')
    expect(w.find('[data-test="custom-length-error"]').text()).toBe('Between 0 and 100')
    expect(w.emitted('update:modelValue')).toBeUndefined()
  })

  it('12 px emits a literal', async () => {
    const w = mountControl('spacing.padding.top')
    await enter(w, '12', 'px')
    expect(w.find('[data-test="custom-length-error"]').exists()).toBe(false)
    expect(w.emitted('update:modelValue')?.slice(-1)[0]).toEqual([
      { type: 'literal', number: 12, unit: 'px' },
    ])
  })

  it('4.5 rem emits 4.5', async () => {
    const w = mountControl('spacing.padding.top')
    await enter(w, '4.5', 'rem')
    expect(w.emitted('update:modelValue')?.slice(-1)[0]).toEqual([
      { type: 'literal', number: 4.5, unit: 'rem' },
    ])
  })

  it('an empty number emits nothing and says so', async () => {
    const w = mountControl('width')
    await enter(w, '', 'px')
    expect(w.find('[data-test="custom-length-error"]').text()).toBe('Enter a number')
    expect(w.emitted('update:modelValue')).toBeUndefined()
  })

  it('lists Unitless first on line height, never a blank option', () => {
    const options = mountControl('typography.line_height').findAll(
      '[data-test="custom-length-unit"] option',
    )
    expect(options.map((o) => o.attributes('value'))).toEqual(['', 'px', 'rem'])
    expect(options.map((o) => o.text())).toEqual(['Unitless', 'px', 'rem'])
  })

  it('1.4 Unitless emits a literal with an empty unit', async () => {
    const w = mountControl('typography.line_height')
    await enter(w, '1.4', '')
    expect(w.emitted('update:modelValue')?.slice(-1)[0]).toEqual([
      { type: 'literal', number: 1.4, unit: '' },
    ])
  })

  it('a stored unitless line height opens as Unitless, not px', () => {
    const w = mountControl('typography.line_height', { type: 'literal', number: 1.4, unit: '' })
    expect((w.find('[data-test="custom-length-number"]').element as HTMLInputElement).value).toBe(
      '1.4',
    )
    expect((w.find('[data-test="custom-length-unit"]').element as HTMLSelectElement).value).toBe('')
  })

  it('6 Unitless says Between 0.5 and 5 and emits nothing', async () => {
    const w = mountControl('typography.line_height')
    await enter(w, '6', '')
    expect(w.find('[data-test="custom-length-error"]').text()).toBe('Between 0.5 and 5')
    expect(w.emitted('update:modelValue')).toBeUndefined()
  })

  it('takes a negative letter spacing', async () => {
    const w = mountControl('typography.letter_spacing')
    await enter(w, '-1', 'px')
    expect(w.emitted('update:modelValue')?.slice(-1)[0]).toEqual([
      { type: 'literal', number: -1, unit: 'px' },
    ])
  })

  it('offers no Unitless on a font size', () => {
    const units = mountControl('typography.size')
      .findAll('[data-test="custom-length-unit"] option')
      .map((o) => o.attributes('value'))
    expect(units).toEqual(['px', 'rem', 'em'])
  })

  it('shows the stored value', () => {
    const w = mountControl('width', { type: 'literal', number: 60, unit: '%' })
    expect((w.find('[data-test="custom-length-number"]').element as HTMLInputElement).value).toBe(
      '60',
    )
    expect((w.find('[data-test="custom-length-unit"]').element as HTMLSelectElement).value).toBe(
      '%',
    )
  })
})
