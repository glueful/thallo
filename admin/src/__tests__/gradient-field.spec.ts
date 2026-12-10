// Gradient backgrounds spec, "Inspector": the gradient settings sit with Background, which reads
// From while a gradient is active; Background Opacity steps aside; None, the ✕ and the group Reset
// write what the spec names; a crossed blend says where the end is drawn; and the slider writes only
// the handle that moved, so an inherited stop stays inherited.
import { beforeEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import StyleTab from '@/editor/inspector/StyleTab.vue'
import { resetFolds } from '@/editor/inspector/styleGroupFolds'
import { gradientState } from '@/style/gradient'
import { CUSTOM_NEEDS_TEMPLATE } from '@/style/literal'
import { StageFillKey } from '@/editor/stage/stageFill'
import { ref } from 'vue'
import { flushPromises } from '@vue/test-utils'
import type { BlockType } from '@/queries/blockTypes'
import type { StyleClassRef } from '@/style/types'
import { classEditorSchema, paletteFixture } from './helpers/classEditorSchema'

const schema = classEditorSchema()
const tok = (value: string) => ({ type: 'token', value })
const pct = (number: number) => ({ type: 'literal', number, unit: '%' })
const PATHS = [
  'gradient.to',
  'gradient.from_opacity',
  'gradient.to_opacity',
  'gradient.direction',
  'gradient.from_stop',
  'gradient.to_stop',
]

function band(decl: Partial<BlockType> = {}): BlockType {
  return {
    uuid: 'container',
    slug: 'container',
    label: 'Container',
    icon: null,
    category: null,
    description: null,
    active: true,
    schema: [],
    style_capabilities: ['colors', 'backdrop', 'hover'],
    style_targets: null,
    flags: null,
    starter_content: null,
    custom_targets: ['root'],
    custom_unsupported: [],
    ...decl,
  } as BlockType
}

function mountTab(
  style: Record<string, unknown> = {},
  opts: {
    type?: BlockType
    classes?: StyleClassRef[]
    context?: string
    beneath?: unknown
    others?: Record<string, unknown>[]
    palette?: unknown
    fill?: (id: string, target: string) => Promise<string | null>
  } = {},
) {
  const block = (id: string, s: Record<string, unknown>) => ({
    id,
    type: 'container',
    data: {},
    settings: { style: s },
  })
  return mount(StyleTab, {
    props: {
      block: block('b1', style),
      blockType: opts.type ?? band(),
      schema: opts.palette ? { ...schema, palette: opts.palette } : schema,
      classes: opts.classes ?? [],
      classNames: { c1: 'Late start' },
      activeBreakpoint: 'base',
      ...(opts.context ? { context: opts.context, part: 'current' } : {}),
      ...(opts.beneath ? { beneath: opts.beneath } : {}),
      ...(opts.others
        ? {
            blocks: [block('b1', style), ...opts.others.map((s, i) => block(`o${i}`, s))],
            blockTypes: [opts.type ?? band(), ...opts.others.map(() => opts.type ?? band())],
          }
        : {}),
    } as never,
    global: opts.fill
      ? { provide: { [StageFillKey as symbol]: { request: opts.fill, renders: ref(0) } } }
      : {},
  })
}
const sets = (w: ReturnType<typeof mountTab>) =>
  (w.emitted('set') ?? []) as [string, string | null, unknown][]
const last = (w: ReturnType<typeof mountTab>) => sets(w)[sets(w).length - 1]
const ACTIVE = { gradient: { to: tok('color.accent') } }

beforeEach(() => {
  localStorage.clear()
  resetFolds()
})

describe('the gradient field', () => {
  it('sits with the colours and holds all six settings while a gradient is active', () => {
    const colours = mountTab(ACTIVE).find('[data-test="style-group-colors"]')
    for (const path of PATHS) {
      expect(colours.find(`[data-test="style-field-${path}"]`).exists(), path).toBe(true)
    }
  })

  it('offers only Fade to until a gradient is active', () => {
    const w = mountTab()
    expect(w.find('[data-test="style-field-gradient.to"]').exists()).toBe(true)
    for (const path of PATHS.slice(1)) {
      expect(w.find(`[data-test="style-field-${path}"]`).exists(), path).toBe(false)
    }
  })

  it("clears the group: removes the block's own values only", async () => {
    const own = {
      gradient: {
        to: tok('color.accent'),
        direction: { type: 'literal', number: 45, unit: 'deg' },
      },
    }
    const w = mountTab(own)
    await w.find('[data-test="gradient-clear-all"]').trigger('click')
    expect(sets(w)).toEqual([
      ['gradient.to', null, null],
      ['gradient.direction', null, null],
    ])
    expect(mountTab().find('[data-test="gradient-clear-all"]').exists()).toBe(false)
  })

  it('hides Background opacity while the gradient is active, and shows it when not', () => {
    expect(mountTab().find('[data-test="style-field-colors.surface_opacity"]').exists()).toBe(true)
    expect(mountTab(ACTIVE).find('[data-test="style-field-colors.surface_opacity"]').exists()).toBe(
      false,
    )
  })

  it('labels Background From while the gradient is active', () => {
    const label = (w: ReturnType<typeof mountTab>) =>
      w.find('[data-test="style-field-colors.surface"] .text-xs.font-medium').text()
    expect(label(mountTab())).toBe('Background')
    expect(label(mountTab(ACTIVE))).toBe('From')
  })

  it('turns the gradient off with None and clears Fade to with the ✕', async () => {
    const w = mountTab(ACTIVE)
    await w.find('[data-test="gradient-none"]').trigger('click')
    expect(last(w)).toEqual(['gradient.to', null, { type: 'reset' }])
    await w.find('[data-test="gradient-clear"]').trigger('click')
    expect(last(w)).toEqual(['gradient.to', null, null])
  })

  it('resets the whole group explicitly', async () => {
    const w = mountTab(ACTIVE)
    await w.find('[data-test="gradient-reset"]').trigger('click')
    expect(sets(w)).toEqual(PATHS.map((p) => [p, null, { type: 'reset' }]))
  })

  it('says where a crossed end is drawn', () => {
    const classes = [
      { id: 'c1', style: { gradient: { to: tok('color.accent'), from_stop: pct(80) } } },
    ]
    const w = mountTab({ gradient: { to_stop: pct(20) } }, { classes })
    expect(w.find('[data-test="gradient-crossed"]').text()).toBe('Drawn at 80% — before the start')
  })

  it('notes under the hover Background that it replaces the gradient', async () => {
    const w = mountTab(ACTIVE)
    await w.find('[data-test="style-state-hover-colors"]').trigger('click')
    expect(w.find('[data-test="style-field-hover.colors.surface"]').text()).toContain(
      'Shows this flat colour instead of the gradient',
    )
    const plain = mountTab()
    await plain.find('[data-test="style-state-hover-colors"]').trigger('click')
    expect(plain.find('[data-test="style-field-hover.colors.surface"]').text()).not.toContain(
      'instead of the gradient',
    )
  })

  it('is disabled with the custom values message on an older template', () => {
    const w = mountTab(ACTIVE, { type: band({ custom_targets: [], custom_unsupported: ['root'] }) })
    const field = w.find('[data-test="gradient-field"]')
    expect(field.text()).toContain(CUSTOM_NEEDS_TEMPLATE)
    expect(field.findAll('input').every((i) => i.attributes('disabled') !== undefined)).toBe(true)
    expect(field.find('[data-test="gradient-reset"]').attributes('disabled')).toBeDefined()
  })

  it("is absent from a region's Style tab", () => {
    const w = mountTab(ACTIVE, { context: 'region' })
    expect(w.find('[data-test="gradient-field"]').exists()).toBe(false)
    expect(w.find('[data-test="style-field-colors.surface"] .text-xs.font-medium').text()).toBe(
      'Background',
    )
  })
})

describe('editing crossed stops', () => {
  /** A handle dragged and let go: the value moves, then the change commits it. */
  async function release(w: ReturnType<typeof mountTab>, test: string, value: string) {
    const input = w.find(`[data-test="${test}"]`)
    ;(input.element as HTMLInputElement).value = value
    await input.trigger('input')
    await input.trigger('change')
  }
  const classes = [
    { id: 'c1', style: { gradient: { to: tok('color.accent'), from_stop: pct(80) } } },
  ]

  it('edits one handle only', async () => {
    const w = mountTab({ gradient: { to_stop: pct(20) } }, { classes })
    await release(w, 'gradient-end', '30')
    expect(sets(w)).toEqual([['gradient.to_stop', null, pct(30)]])
    await release(w, 'gradient-start', '10')
    expect(last(w)).toEqual(['gradient.from_stop', null, pct(10)])
    expect(sets(w)).toHaveLength(2)
  })

  it('steps ten with Shift and one without', async () => {
    const w = mountTab({ gradient: { to_stop: pct(20) } }, { classes })
    const end = w.find('[data-test="gradient-end"]')
    await end.trigger('keydown', { key: 'ArrowRight', shiftKey: true })
    expect(last(w)).toEqual(['gradient.to_stop', null, pct(30)])
    await end.trigger('keydown', { key: 'ArrowLeft' })
    expect(last(w)).toEqual(['gradient.to_stop', null, pct(19)])
  })

  it("keeps a block's own end from crossing its own start, and its start from crossing its end", async () => {
    const own = { gradient: { to: tok('color.accent'), from_stop: pct(50), to_stop: pct(70) } }
    const w = mountTab(own)
    await release(w, 'gradient-end', '30')
    expect(last(w)).toEqual(['gradient.to_stop', null, pct(50)])
    await release(w, 'gradient-start', '90')
    expect(last(w)).toEqual(['gradient.from_stop', null, pct(70)])
    // Shift steps ten, and stops at the start.
    const near = mountTab({
      gradient: { to: tok('color.accent'), from_stop: pct(50), to_stop: pct(55) },
    })
    await near
      .find('[data-test="gradient-end"]')
      .trigger('keydown', { key: 'ArrowLeft', shiftKey: true })
    expect(last(near)).toEqual(['gradient.to_stop', null, pct(50)])
  })

  it('the inherited start stays inherited', () => {
    const own = { gradient: { to_stop: pct(30) } }
    expect(gradientState(own, classes, undefined).stops).toMatchObject({
      start: 80,
      startSource: 'class',
      end: 30,
      endSource: 'own',
    })
  })
})

describe('a part drawn over other targets', () => {
  const item = {
    label: 'Menu item',
    style: { gradient: { to: tok('color.accent'), from_stop: pct(20) } },
  }
  const label = (w: ReturnType<typeof mountTab>) =>
    w.find('[data-test="style-field-colors.surface"] .text-xs.font-medium').text()

  it("shows the gradient composed over the item's, as the page draws it", () => {
    const w = mountTab({}, { context: 'part', beneath: [[item]] })
    expect(w.find('[data-test="style-field-colors.surface_opacity"]').exists()).toBe(false)
    expect(label(w)).toBe('From')
    expect(w.find('[data-test="style-field-gradient.from_stop"]').text()).toContain(
      'from Menu item',
    )
  })

  it('shows plain Background when nothing beneath fades', () => {
    const w = mountTab({}, { context: 'part', beneath: [[{ label: 'Menu item', style: {} }]] })
    expect(w.find('[data-test="style-field-colors.surface_opacity"]').exists()).toBe(true)
    expect(label(w)).toBe('Background')
  })
})

describe('several blocks selected', () => {
  const opacity = (w: ReturnType<typeof mountTab>) =>
    w.find('[data-test="style-field-colors.surface_opacity"]').exists()

  it('steps Background opacity aside only when every block draws a gradient', () => {
    expect(opacity(mountTab(ACTIVE, { others: [{}] }))).toBe(true)
    expect(opacity(mountTab({}, { others: [ACTIVE] }))).toBe(true)
    expect(opacity(mountTab(ACTIVE, { others: [ACTIVE] }))).toBe(false)
  })

  it('shows the gradient settings when any selected block draws one, and says they differ', () => {
    const w = mountTab({}, { others: [ACTIVE] })
    expect(w.find('[data-test="style-field-gradient.direction"]').exists()).toBe(true)
    expect(w.find('[data-test="gradient-mixed"]').exists()).toBe(true)
    expect(
      mountTab(ACTIVE, { others: [ACTIVE] })
        .find('[data-test="gradient-mixed"]')
        .exists(),
    ).toBe(false)
  })

  it("stops a handle at any selected block's own other stop", async () => {
    const w = mountTab(ACTIVE, {
      others: [{ gradient: { to: tok('color.accent'), from_stop: pct(40), to_stop: pct(90) } }],
    })
    const input = w.find('[data-test="gradient-end"]')
    ;(input.element as HTMLInputElement).value = '30'
    await input.trigger('change')
    expect(last(w)).toEqual(['gradient.to_stop', null, pct(40)])
  })

  it("clears every selected block's own gradient values", async () => {
    const w = mountTab(ACTIVE, {
      others: [{ gradient: { direction: { type: 'choice', value: 'across' } } }],
    })
    await w.find('[data-test="gradient-clear-all"]').trigger('click')
    expect(sets(w)).toEqual([
      ['gradient.to', null, null],
      ['gradient.direction', null, null],
    ])
  })
})

describe('a removed brand Fade to', () => {
  it('says the stored colour was removed and what shows instead', () => {
    const palette = paletteFixture({ 'brand-3': { state: 'removed' } })
    const classes = [{ id: 'c1', style: { gradient: { to: tok('color.accent') } } }]
    const w = mountTab({ gradient: { to: tok('color.brand-3') } }, { classes, palette })
    expect(w.find('[data-test="gradient-to-removed"]').text()).toContain('removed')
    expect(mountTab(ACTIVE, { palette }).find('[data-test="gradient-to-removed"]').exists()).toBe(
      false,
    )
  })
})

describe("the Blend strip's From", () => {
  const strip = (w: ReturnType<typeof mountTab>) =>
    (w.find('[data-test="gradient-strip"]').element as HTMLElement).style.backgroundImage

  it("falls through a removed brand From to the class's colour", () => {
    const palette = paletteFixture({ 'brand-3': { state: 'removed' } })
    const classes = [
      {
        id: 'c1',
        style: { colors: { surface: tok('color.accent') }, gradient: { to: tok('color.text') } },
      },
    ]
    const w = mountTab({ colors: { surface: tok('color.brand-3') } }, { classes, palette })
    expect(strip(w)).not.toContain('rgb(17, 17, 17)')
    // The accent swatch, #2563eb, as the browser normalises it.
    expect(strip(w)).toContain('rgb(37, 99, 235)')
  })

  it('uses the colour the stage measures the theme painting when no From is set', async () => {
    const fill = async (id: string, target: string) =>
      id === 'b1' && target === 'root' ? 'rgb(1, 2, 3)' : null
    const w = mountTab(ACTIVE, { fill })
    await flushPromises()
    expect(strip(w)).toContain('rgb(1, 2, 3)')
  })
})

describe('the From line', () => {
  const palette = paletteFixture()
  const from = (w: ReturnType<typeof mountTab>) => w.find('[data-test="gradient-from"]')

  it('says what the gradient does before anything is picked', () => {
    expect(mountTab().find('[data-test="gradient-field"]').text()).toContain(
      'Fades the Background into a second colour',
    )
  })

  it('names the Background the gradient starts from, before and after Fade to is picked', () => {
    const style = { colors: { surface: tok('color.brand-2') } }
    expect(from(mountTab(style, { palette })).text()).toContain('Rose')
    expect(
      from(mountTab({ ...style, gradient: { to: tok('color.accent') } }, { palette })).text(),
    ).toContain('Rose')
  })

  it("names the theme's colour, or none, when no Background is set", async () => {
    const fill = async () => 'rgb(1, 2, 3)'
    const themed = mountTab({}, { fill })
    await flushPromises()
    expect(from(themed).text()).toContain("The theme's colour")
    expect(from(mountTab()).text()).toContain('None — transparent')
  })

  it('shows a preview from From to Fade to once a gradient is active', () => {
    expect(mountTab().find('[data-test="gradient-preview"]').exists()).toBe(false)
    expect(mountTab(ACTIVE).find('[data-test="gradient-preview"]').exists()).toBe(true)
  })

  it('Change moves focus to the Background row', async () => {
    const w = mount(StyleTab, {
      attachTo: document.body,
      props: {
        block: { id: 'b1', type: 'container', data: {}, settings: { style: {} } },
        blockType: band(),
        schema,
        classes: [],
        activeBreakpoint: 'base',
      } as never,
    })
    await w.find('[data-test="gradient-from-change"]').trigger('click')
    const row = w.find('[data-test="style-field-colors.surface"]').element
    expect(row.contains(document.activeElement)).toBe(true)
    w.unmount()
  })
})

describe('the gradient direction', () => {
  it('offers Up first', () => {
    const w = mountTab({ gradient: { to: tok('color.accent') } })
    const first = w.find('[data-test="style-field-gradient.direction"] button')
    expect(first.attributes('aria-label') ?? first.attributes('title')).toContain('Up')
  })
})

describe('the gradient direction with a custom angle', () => {
  it('marks no preset as the default in force', () => {
    const w = mountTab({
      gradient: {
        to: tok('color.accent'),
        direction: { type: 'literal', number: 45, unit: 'deg' },
      },
    })
    expect(w.find('[data-test="style-field-gradient.direction"]').html()).not.toContain(
      "the theme's default, in force",
    )
  })
})
