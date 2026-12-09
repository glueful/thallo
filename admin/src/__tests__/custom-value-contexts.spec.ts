// Custom style values spec §4.1, §5: Custom is offered on a block's own style (its targets and
// parts) where the block's template draws the target with style_element(), and in a style class;
// disabled with the reason where the template cannot draw it; never on page, region or layout
// frame styles.
import { beforeEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import StyleTab from '@/editor/inspector/StyleTab.vue'
import LayoutTab from '@/editor/inspector/LayoutTab.vue'
import PageStylesSection from '@/editor/inspector/PageStylesSection.vue'
import { resetFolds } from '@/editor/inspector/styleGroupFolds'
import type { BlockType } from '@/queries/blockTypes'
import { classEditorSchema, VOCABULARY } from './helpers/classEditorSchema'

const schema = classEditorSchema()
// `UButton :to` renders a RouterLink, whose `useLink()` needs an injected router.
const testRouter = () =>
  createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/:pathMatch(.*)*', component: { template: '<div />' } }],
  })
const NEEDS_TEMPLATE = "This block's template needs updating to use custom values"

const typeOf = (
  custom: string[] | undefined,
  map: Record<string, string> = {},
  unsupported?: string[],
) =>
  ({
    uuid: 'box',
    slug: 'box',
    label: 'Box',
    icon: null,
    category: null,
    description: null,
    active: true,
    schema: [],
    style_capabilities: ['spacing', 'radius', 'layout.min_height', 'width'],
    style_targets: { targets: { root: { kind: 'box' } }, map },
    flags: null,
    starter_content: null,
    ...(custom === undefined ? {} : { custom_targets: custom }),
    ...(unsupported === undefined ? {} : { custom_unsupported: unsupported }),
  }) as BlockType

const block = { id: 'b1', type: 'box', data: {}, settings: { style: {} } }

function styleTab(props: Record<string, unknown>) {
  return mount(StyleTab, {
    props: { block, schema, classes: [], activeBreakpoint: 'base', ...props } as never,
    global: { plugins: [testRouter()] },
  })
}
function layoutTab(props: Record<string, unknown>) {
  return mount(LayoutTab, {
    props: { block, schema, classes: [], activeBreakpoint: 'base', ...props } as never,
    global: { plugins: [testRouter()] },
  })
}
const radiusEntry = (w: ReturnType<typeof styleTab>) =>
  w.find('[data-test="style-field-radius"] [data-test="custom-entry"]')

beforeEach(() => {
  localStorage.clear()
  resetFolds()
})

describe('Custom on a block', () => {
  it('is offered where the template draws the target', async () => {
    const w = styleTab({ blockType: typeOf(['root']) })
    expect(radiusEntry(w).exists()).toBe(true)
    expect(radiusEntry(w).attributes('disabled')).toBeUndefined()
    await w.find('[data-test="box-cell-spacing.padding.top"]').trigger('click')
    expect(w.find('[data-test="box-padding"] [data-test="custom-entry"]').exists()).toBe(true)
    const layout = layoutTab({ blockType: typeOf(['root']) })
    expect(
      layout
        .find('[data-test="style-field-layout.min_height"] [data-test="custom-entry"]')
        .exists(),
    ).toBe(true)
  })

  it("is disabled with the reason where the target is not in the type's custom_targets", () => {
    const w = styleTab({ blockType: typeOf([]) })
    expect(radiusEntry(w).attributes('disabled')).toBeDefined()
    expect(w.find('[data-test="style-field-radius"] [data-test="custom-unavailable"]').text()).toBe(
      NEEDS_TEMPLATE,
    )
  })

  it('follows the target a path is mapped to', () => {
    const w = styleTab({ blockType: typeOf(['root'], { radius: 'control' }) })
    expect(radiusEntry(w).attributes('disabled')).toBeDefined()
  })

  it('is decided by the part on a part', () => {
    const on = styleTab({ blockType: typeOf(['card']), context: 'part', part: 'card' })
    expect(radiusEntry(on).attributes('disabled')).toBeUndefined()
    const off = styleTab({ blockType: typeOf(['root']), context: 'part', part: 'card' })
    expect(radiusEntry(off).attributes('disabled')).toBeDefined()
  })

  it('is disabled only where the template draws the target the older way', () => {
    const w = styleTab({ blockType: typeOf(['root'], { radius: 'control' }, ['control']) })
    expect(radiusEntry(w).attributes('disabled')).toBeDefined()
    expect(w.find('[data-test="style-field-radius"] [data-test="custom-unavailable"]').text()).toBe(
      NEEDS_TEMPLATE,
    )
  })

  it('is not offered on a target in neither list', () => {
    // Shortcode's `content`: drawn by the shortcode's own template, which takes no custom values.
    const w = styleTab({ blockType: typeOf(['root'], { radius: 'content' }, []) })
    expect(radiusEntry(w).exists()).toBe(false)
    expect(w.find('[data-test="style-field-radius"]').exists()).toBe(true)
  })

  it('is offered on font size, line height and letter spacing (custom type values)', () => {
    const type = { ...typeOf(['root']), style_capabilities: ['typography'] } as BlockType
    const w = styleTab({ blockType: type })
    for (const path of ['typography.size', 'typography.line_height', 'typography.letter_spacing']) {
      const entry = w.find(`[data-test="style-field-${path}"] [data-test="custom-entry"]`)
      expect(entry.exists(), path).toBe(true)
      expect(entry.attributes('disabled'), path).toBeUndefined()
    }
  })

  it('is not offered for a type that does not say', () => {
    expect(radiusEntry(styleTab({ blockType: typeOf(undefined) })).exists()).toBe(false)
  })
})

describe('Custom elsewhere', () => {
  it('is offered in a style class', () => {
    const w = styleTab({ blockType: typeOf(undefined), context: 'class' })
    expect(radiusEntry(w).exists()).toBe(true)
    expect(radiusEntry(w).attributes('disabled')).toBeUndefined()
  })

  it("is absent on a region's frame", () => {
    expect(radiusEntry(styleTab({ blockType: typeOf(['root']), context: 'region' })).exists()).toBe(
      false,
    )
  })

  it('is absent in PageStylesSection', async () => {
    const w = mount(PageStylesSection, {
      props: { style: {}, vocabulary: VOCABULARY, activeBreakpoint: 'base' },
    })
    await w.find('[data-test="box-cell-spacing.padding.top"]').trigger('click')
    expect(w.find('[data-test="custom-entry"]').exists()).toBe(false)
  })
})
