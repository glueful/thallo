// Overlay control spec, Part 2, "Inspector": the Overlay row is None or On; From picks White, Black
// or a palette colour; with Fade on Linear, Fade to (Transparent or a colour), its Opacity and Fade
// starts at join the rows; the preview draws both ends between the start and the end.
import { beforeEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import StyleTab from '@/editor/inspector/StyleTab.vue'
import { resetFolds } from '@/editor/inspector/styleGroupFolds'
import { effectiveStops } from '@/style/overlayFade'
import type { BlockType } from '@/queries/blockTypes'
import type { Breakpoint, StyleClassRef } from '@/style/types'
import { classEditorSchema, paletteFixture } from './helpers/classEditorSchema'

const schema = classEditorSchema()
const ch = (value: string) => ({ type: 'choice', value })
const tok = (value: string) => ({ type: 'token', value })
const lit = (number: number) => ({ type: 'literal', number, unit: '%' })

const container = {
  uuid: 'container',
  slug: 'container',
  label: 'Container',
  icon: null,
  category: null,
  description: null,
  active: true,
  schema: [],
  style_capabilities: ['overlay'],
  style_targets: null,
  flags: null,
  starter_content: null,
  custom_targets: ['root'],
  custom_unsupported: [],
} as unknown as BlockType

function mountTab(
  style: Record<string, unknown> = {},
  opts: { classes?: StyleClassRef[]; data?: Record<string, unknown>; bp?: Breakpoint } = {},
) {
  return mount(StyleTab, {
    props: {
      block: { id: 'b1', type: 'container', data: opts.data ?? {}, settings: { style } },
      blockType: container,
      schema: { ...schema, palette: paletteFixture() },
      classes: opts.classes ?? [],
      classNames: { c1: 'Rose scrim' },
      activeBreakpoint: opts.bp ?? 'base',
    } as never,
  })
}

const field = (w: ReturnType<typeof mountTab>, path: string) =>
  w.find(`[data-test="style-field-${path}"]`)
const lastSet = (w: ReturnType<typeof mountTab>) => w.emitted('set')?.slice(-1)[0]
const LINEAR = { fade: { base: ch('linear') } }
const roseClass: StyleClassRef[] = [
  { id: 'c1', style: { overlay: { ...LINEAR, to: tok('color.brand-2') } } } as StyleClassRef,
]

beforeEach(() => resetFolds())

describe('the Overlay row', () => {
  it('Overlay offers None and On; On writes Black where the overlay is off', async () => {
    const off = mountTab()
    const row = field(off, 'overlay.tone')
    expect(row.find('[data-test="overlay-switch-none"]').exists()).toBe(true)
    await row.find('[data-test="overlay-switch-on"]').trigger('click')
    expect(lastSet(off)).toEqual(['overlay.tone', 'base', ch('dark')])

    const none = mountTab({ overlay: { tone: { md: ch('none') } } }, { bp: 'md' })
    await field(none, 'overlay.tone').find('[data-test="overlay-switch-on"]').trigger('click')
    expect(lastSet(none)).toEqual(['overlay.tone', 'md', ch('dark')])
  })

  it("On over the Content field's Dark writes nothing", async () => {
    const w = mountTab({}, { data: { overlay: 'dark' } })
    const on = field(w, 'overlay.tone').find('[data-test="overlay-switch-on"]')
    expect(on.attributes('aria-pressed')).toBe('true')
    await on.trigger('click')
    expect(w.emitted('set')).toBeUndefined()
  })

  it('None writes None at the active width', async () => {
    const w = mountTab({ overlay: { tone: { base: ch('dark') } } }, { bp: 'lg' })
    await field(w, 'overlay.tone').find('[data-test="overlay-switch-none"]').trigger('click')
    expect(lastSet(w)).toEqual(['overlay.tone', 'lg', ch('none')])
  })
})

describe('From', () => {
  it('From writes the tone, and a palette colour also writes Overlay colour', async () => {
    const w = mountTab({ overlay: { tone: { base: ch('dark') } } }, { bp: 'md' })
    const from = field(w, 'overlay.color')
    expect(from.text()).toContain('From')
    await from.find('[data-test="overlay-from-white"]').trigger('click')
    expect(lastSet(w)).toEqual(['overlay.tone', 'md', ch('light')])
    await from.find('[data-test="overlay-from-black"]').trigger('click')
    expect(lastSet(w)).toEqual(['overlay.tone', 'md', ch('dark')])
    await from.find('[data-test="token-color.accent"]').trigger('click')
    const sets = w.emitted('set')!.slice(-2)
    expect(sets).toContainEqual(['overlay.tone', 'md', ch('color')])
    expect(sets).toContainEqual(['overlay.color', null, tok('color.accent')])
  })

  it('shows Black pressed over the Content field Dark', () => {
    const w = mountTab({}, { data: { overlay: 'dark' } })
    const black = field(w, 'overlay.color').find('[data-test="overlay-from-black"]')
    expect(black.attributes('aria-pressed')).toBe('true')
  })
})

describe('Fade to', () => {
  it("Fade to's Transparent writes color.transparent; the row's Clear removes the declaration; Reset to theme writes reset", async () => {
    const w = mountTab({ overlay: { to: tok('color.accent') } }, { classes: roseClass })
    const row = field(w, 'overlay.to')
    expect(row.text()).toContain('Fade to')
    const transparent = row.find('[data-test="overlay-fadeto-transparent"]')
    expect(transparent.text()).toContain('Transparent')
    await transparent.trigger('click')
    expect(lastSet(w)).toEqual(['overlay.to', null, tok('color.transparent')])
    await row.find('[data-test="style-clear"]').trigger('click')
    expect(lastSet(w)).toEqual(['overlay.to', null, null])
    await row.find('[data-test="style-reset"]').trigger('click')
    expect(lastSet(w)).toEqual(['overlay.to', null, { type: 'reset' }])
  })

  it('Fade to, its Opacity and Fade starts at show only when a width fades', () => {
    const flat = mountTab({ overlay: { tone: { base: ch('dark') } } })
    for (const path of ['overlay.to', 'overlay.to_opacity', 'overlay.fade_start']) {
      expect(field(flat, path).exists()).toBe(false)
    }
    const fading = mountTab({ overlay: { tone: { base: ch('dark') }, ...LINEAR } })
    for (const path of ['overlay.to', 'overlay.to_opacity', 'overlay.fade_start']) {
      expect(field(fading, path).exists()).toBe(true)
    }
    expect(field(fading, 'overlay.fade_start').text()).toContain('Fade starts at')
    for (const label of ['Start', 'Quarter', 'Half']) {
      expect(field(fading, 'overlay.fade_start').text()).toContain(label)
    }
  })

  it('rows come in the order From, Opacity, Fade, …, Fade starts at, Fade ends at', () => {
    const w = mountTab({ overlay: { tone: { base: ch('dark') }, ...LINEAR } })
    const order = w
      .findAll('[data-test^="style-field-overlay."]')
      .map((f) => f.attributes('data-test')!.replace('style-field-', ''))
    expect(order).toEqual([
      'overlay.tone',
      'overlay.color',
      'overlay.opacity',
      'overlay.fade',
      'overlay.direction',
      'overlay.to',
      'overlay.to_opacity',
      'overlay.fade_start',
      'overlay.fade_end',
    ])
  })
})

describe('the preview', () => {
  it('effectiveStops moves a crossed end to the start', () => {
    expect(effectiveStops(80, 20)).toEqual({ start: 80, end: 80 })
    expect(effectiveStops(20, 80)).toEqual({ start: 20, end: 80 })
  })

  it('the preview draws both ends', () => {
    const w = mountTab({
      overlay: {
        tone: { base: ch('dark') },
        opacity: { base: lit(100) },
        ...LINEAR,
        direction: { base: ch('down') },
        to: tok('color.brand-2'),
        to_opacity: { base: ch('50') },
        fade_start: { base: ch('25') },
        fade_end: { base: ch('75') },
      },
    })
    const p = w.find('[data-test="overlay-fade-preview"]')
    const bg = p.find('[data-test="overlay-fade-swatch"]').attributes('style') ?? ''
    expect(bg).toMatch(/rgb\(0, 0, 0\) 100%, transparent\) 25%/)
    // 50% is color-mix()'s default, which the serialiser leaves out.
    expect(bg).toMatch(/rgb\(201, 138, 138\)( 50%)?, transparent\) 75%/)
    expect(p.attributes('title')).toBe('Black at the top, Rose at the bottom')
  })

  it('no preview at a width where the overlay is None', () => {
    const w = mountTab({ overlay: { tone: { base: ch('none') }, ...LINEAR } })
    expect(w.find('[data-test="overlay-fade-preview"]').exists()).toBe(false)
  })
})

describe('a block still carrying the Content field', () => {
  const note = (w: ReturnType<typeof mountTab>) =>
    w.find('[data-test="overlay-content-field-note"]')

  it('a block still carrying the Content field says so', () => {
    const w = mountTab({}, { data: { overlay: 'dark' } })
    expect(note(w).text()).toBe('From the Content field: Dark, 50%')
    const light = mountTab({}, { data: { overlay: 'light', overlay_opacity: '75' } })
    expect(note(light).text()).toBe('From the Content field: Light, 75%')
  })

  it('says nothing when the field is None or absent', () => {
    expect(note(mountTab({}, { data: { overlay: 'none', overlay_opacity: '75' } })).exists()).toBe(
      false,
    )
    expect(note(mountTab()).exists()).toBe(false)
  })

  it('an opacity the template does not draw reads as its 50%', () => {
    const w = mountTab({}, { data: { overlay: 'dark', overlay_opacity: '90' } })
    expect(note(w).text()).toBe('From the Content field: Dark, 50%')
  })

  it('names only what the Content field still draws at this width', () => {
    const lightClass = [
      { id: 'c1', style: { overlay: { tone: { base: ch('light') } } } } as StyleClassRef,
    ]
    const data = { overlay: 'dark', overlay_opacity: '75' }
    // A class draws the tone: only the opacity is the field's.
    expect(note(mountTab({}, { data, classes: lightClass })).text()).toBe(
      'Opacity from the Content field: 75%',
    )
    // The block's own opacity draws: only the tone is the field's.
    expect(note(mountTab({ overlay: { opacity: { base: ch('25') } } }, { data })).text()).toBe(
      'From the Content field: Dark',
    )
    // Its own tone and opacity both draw: the field draws nothing here.
    const own = { overlay: { tone: { base: ch('light') }, opacity: { base: ch('25') } } }
    expect(note(mountTab(own, { data })).exists()).toBe(false)
  })

  it("the preview's From opacity is the field's as the template draws it", () => {
    const w = mountTab(
      { overlay: { ...LINEAR, direction: { base: ch('down') } } },
      { data: { overlay: 'dark', overlay_opacity: '90' } },
    )
    const bg =
      w
        .find('[data-test="overlay-fade-preview"] [data-test="overlay-fade-swatch"]')
        .attributes('style') ?? ''
    expect(bg).toMatch(/rgb\(0, 0, 0\)( 50%)?, transparent\) 0%/)
    expect(bg).not.toMatch(/90%/)
  })
})
