// Overlay fade spec, "Inspector": Fade in the Overlay group, Direction and Fade ends at once a width
// fades — resolved through the cascade, so a class's Linear the block turns off does not count — the
// shared direction picker with Up first and Custom, and a preview of the active width's fade whose
// tone and opacity fall back to the Container's Content fields.
import { beforeEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import StyleTab from '@/editor/inspector/StyleTab.vue'
import { resetFolds } from '@/editor/inspector/styleGroupFolds'
import { solidEnd } from '@/style/overlayFade'
import type { BlockType } from '@/queries/blockTypes'
import type { Breakpoint, StyleClassRef } from '@/style/types'
import { classEditorSchema, paletteFixture } from './helpers/classEditorSchema'

const schema = classEditorSchema()
const ch = (value: string) => ({ type: 'choice', value })

function container(decl: Partial<BlockType> = {}): BlockType {
  return {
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
    ...decl,
  } as BlockType
}

function mountTab(
  style: Record<string, unknown> = {},
  opts: {
    type?: BlockType
    classes?: StyleClassRef[]
    data?: Record<string, unknown>
    bp?: Breakpoint
    palette?: unknown
    context?: string
    others?: Record<string, unknown>[]
  } = {},
) {
  return mount(StyleTab, {
    props: {
      block: { id: 'b1', type: 'container', data: opts.data ?? {}, settings: { style } },
      blockType: opts.type ?? container(),
      schema: opts.palette ? { ...schema, palette: opts.palette } : schema,
      classes: opts.classes ?? [],
      classNames: { c1: 'Scrim' },
      activeBreakpoint: opts.bp ?? 'base',
      ...(opts.context ? { context: opts.context } : {}),
      ...(opts.others
        ? {
            blocks: [
              { id: 'b1', type: 'container', data: opts.data ?? {}, settings: { style } },
              ...opts.others.map((o, i) => ({
                id: `o${i}`,
                type: 'container',
                data: {},
                settings: { style: o },
              })),
            ],
            blockTypes: [
              opts.type ?? container(),
              ...opts.others.map(() => opts.type ?? container()),
            ],
          }
        : {}),
    } as never,
  })
}

const field = (w: ReturnType<typeof mountTab>, path: string) =>
  w.find(`[data-test="style-field-${path}"]`)
const preview = (w: ReturnType<typeof mountTab>) => w.find('[data-test="overlay-fade-preview"]')
const LINEAR = { overlay: { fade: { base: ch('linear') } } }
const classLinear: StyleClassRef[] = [{ id: 'c1', style: LINEAR } as StyleClassRef]

beforeEach(() => resetFolds())

describe('the overlay fade rows', () => {
  it('offers Fade, and Direction and Fade ends at only once Fade is Linear', () => {
    const flat = mountTab()
    expect(field(flat, 'overlay.fade').exists()).toBe(true)
    expect(field(flat, 'overlay.direction').exists()).toBe(false)
    expect(field(flat, 'overlay.fade_end').exists()).toBe(false)
    const fading = mountTab(LINEAR)
    expect(field(fading, 'overlay.direction').exists()).toBe(true)
    expect(field(fading, 'overlay.fade_end').exists()).toBe(true)
  })

  it("a class's Linear overridden by the block's None hides the rows", () => {
    const w = mountTab({ overlay: { fade: { base: ch('none') } } }, { classes: classLinear })
    expect(field(w, 'overlay.direction').exists()).toBe(false)
    expect(field(w, 'overlay.fade_end').exists()).toBe(false)
    expect(preview(w).exists()).toBe(false)
  })

  it("a class's Linear overridden by the block's reset hides the rows", () => {
    const w = mountTab({ overlay: { fade: { base: { type: 'reset' } } } }, { classes: classLinear })
    expect(field(w, 'overlay.direction').exists()).toBe(false)
    expect(preview(w).exists()).toBe(false)
  })

  it('a class supplying Linear alone shows the rows', () => {
    const w = mountTab({}, { classes: classLinear })
    expect(field(w, 'overlay.direction').exists()).toBe(true)
  })

  it('Linear only at another width keeps the rows but no preview at a flat width', () => {
    // Overlay control spec, Part 2: the overlay is off until a tone turns it on.
    const style = { overlay: { tone: { base: ch('dark') }, fade: { md: ch('linear') } } }
    const atBase = mountTab(style, { bp: 'base' })
    expect(field(atBase, 'overlay.direction').exists()).toBe(true)
    expect(field(atBase, 'overlay.fade_end').exists()).toBe(true)
    expect(preview(atBase).exists()).toBe(false)
    expect(preview(mountTab(style, { bp: 'lg' })).exists()).toBe(true)
  })
})

describe('the direction row', () => {
  it('is the shared picker with Up first, no Radial, and Custom', async () => {
    const w = mountTab(LINEAR)
    const row = field(w, 'overlay.direction')
    const buttons = row.findAll('[data-test="style-chooser"] button')
    expect(buttons[0]!.attributes('aria-label') ?? buttons[0]!.attributes('title')).toContain('Up')
    expect(row.text()).not.toContain('Radial')
    expect(row.html()).not.toContain('circle-dot')
    expect(row.find('[data-test="custom-entry"]').exists()).toBe(true)
    await buttons[0]!.trigger('click')
    expect(w.emitted('set')?.slice(-1)[0]).toEqual(['overlay.direction', 'base', ch('up')])
  })

  it('shows Custom disabled on a template that cannot draw it', () => {
    const w = mountTab(LINEAR, {
      type: container({ custom_targets: [], custom_unsupported: ['root'] }),
    })
    const toggle = field(w, 'overlay.direction').find('[data-test="custom-entry"]')
    expect(toggle.exists()).toBe(true)
    expect(toggle.attributes('disabled')).toBeDefined()
  })
})

describe('fade ends at', () => {
  it('offers Half, Three quarters, Full and Custom', () => {
    const row = field(mountTab(LINEAR), 'overlay.fade_end')
    for (const label of ['Half', 'Three quarters', 'Full']) expect(row.text()).toContain(label)
    expect(row.find('[data-test="custom-entry"]').exists()).toBe(true)
  })
})

describe('the preview', () => {
  it('solidEnd names the solid side', () => {
    expect(solidEnd(0)).toBe('bottom')
    expect(solidEnd(180)).toBe('top')
    expect(solidEnd(90)).toBe('left')
    expect(solidEnd(45)).toBe('bottom left')
    expect(solidEnd(359)).toBe('bottom')
  })

  it("draws the active width's fade", () => {
    const w = mountTab({
      overlay: {
        tone: { base: ch('dark') },
        opacity: { base: ch('50') },
        fade: { base: ch('linear') },
        direction: { base: ch('across') },
        fade_end: { base: ch('75') },
      },
    })
    const p = preview(w)
    expect(p.exists()).toBe(true)
    const bg = p.find('[data-test="overlay-fade-swatch"]').attributes('style') ?? ''
    expect(bg).toContain('90deg')
    expect(bg).toContain('50%')
    expect(bg).toContain('75%')
    expect(p.attributes('title')).toBe('Black at the left, clear at the right')
    expect(p.text()).toContain('Black')
    expect(p.text()).toContain('Clear')
  })

  it('takes its tone and opacity from the Content fields', () => {
    const w = mountTab(LINEAR, { data: { overlay: 'dark', overlay_opacity: '75' } })
    const bg = preview(w).find('[data-test="overlay-fade-swatch"]').attributes('style') ?? ''
    expect(bg).toMatch(/#000(000)? 75%|rgb\(0, 0, 0\) 75%/)
  })
})

describe('review fixes', () => {
  it('draws a brand Overlay colour from its palette slot', () => {
    const w = mountTab(
      {
        overlay: {
          tone: { base: ch('color') },
          color: { type: 'token', value: 'color.brand-2' },
          fade: { base: ch('linear') },
        },
      },
      { palette: paletteFixture() },
    )
    const bg = preview(w).find('[data-test="overlay-fade-swatch"]').attributes('style') ?? ''
    expect(bg).toMatch(/#c98a8a|rgb\(201, 138, 138\)/)
  })

  it('a custom angle marks no preset as the default in force', () => {
    const w = mountTab({
      overlay: {
        fade: { base: ch('linear') },
        direction: { base: { type: 'literal', number: 45, unit: 'deg' } },
      },
    })
    const row = field(w, 'overlay.direction')
    expect(row.html()).not.toContain("the theme's default, in force")
  })
})

describe('deferred minors', () => {
  const IN_FORCE = "the theme's default, in force"
  const lit = (number: number, unit: string) => ({ type: 'literal', number, unit })

  it('a style class without a direction marks no preset as the default in force', () => {
    const w = mountTab(LINEAR, { context: 'class' })
    expect(field(w, 'overlay.direction').html()).not.toContain(IN_FORCE)
  })

  it('a selection whose blocks disagree on direction marks no preset as the default', () => {
    const w = mountTab(LINEAR, {
      others: [{ overlay: { fade: { base: ch('linear') }, direction: { base: ch('across') } } }],
    })
    expect(field(w, 'overlay.direction').html()).not.toContain(IN_FORCE)
  })

  it('a block with no direction anywhere still marks Down as the default in force', () => {
    expect(field(mountTab(LINEAR), 'overlay.direction').html()).toContain(IN_FORCE)
  })

  it('with several blocks selected, the rows show when any of them fades', () => {
    const w = mountTab({}, { others: [LINEAR] })
    expect(field(w, 'overlay.direction').exists()).toBe(true)
    expect(field(w, 'overlay.fade_end').exists()).toBe(true)
  })

  it("ignores the Content field's opacity where its Overlay is None, as the template does", () => {
    const w = mountTab(
      { overlay: { tone: { base: ch('dark') }, fade: { base: ch('linear') } } },
      { data: { overlay: 'none', overlay_opacity: '75' } },
    )
    const bg = preview(w).find('[data-test="overlay-fade-swatch"]').attributes('style') ?? ''
    // 50%, color-mix()'s default, which the serialiser leaves out: black, not the field's 75%.
    expect(bg).toContain('color-mix(in srgb, rgb(0, 0, 0), transparent) 0%')
    expect(bg).not.toContain('75%')
  })

  it('on a template that cannot draw custom values, the preview shows what the page draws', () => {
    const w = mountTab(
      {
        overlay: {
          tone: { base: ch('dark') },
          fade: { base: ch('linear') },
          direction: { base: ch('up'), md: lit(45, 'deg') },
          fade_end: { md: lit(30, '%') },
        },
      },
      { type: container({ custom_targets: [], custom_unsupported: ['root'] }), bp: 'md' },
    )
    expect(preview(w).attributes('title')).toBe('Black at the bottom, clear at the top')
    const bg = preview(w).find('[data-test="overlay-fade-swatch"]').attributes('style') ?? ''
    expect(bg).toContain('transparent 100%')
  })
})

describe('custom overlay opacity', () => {
  it('opacity offers Custom', () => {
    const w = mountTab({ overlay: { tone: { base: ch('dark') } } })
    expect(field(w, 'overlay.opacity').find('[data-test="custom-entry"]').exists()).toBe(true)
  })

  it('the preview uses a custom opacity', () => {
    const w = mountTab({
      overlay: {
        tone: { base: ch('dark') },
        fade: { base: ch('linear') },
        opacity: { base: { type: 'literal', number: 33, unit: '%' } },
      },
    })
    const bg = preview(w).find('[data-test="overlay-fade-swatch"]').attributes('style') ?? ''
    expect(bg).toContain('33%')
  })
})
