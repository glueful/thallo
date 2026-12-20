import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import type { BlockType } from '@/queries/blockTypes'
import { visibleTypes } from '@/editor/palette/order'
import { defaultProseType } from '@/fields/components/blocks/proseDetection'

const blockTypes = ref<BlockType[]>([])

vi.mock('@/queries/blockTypes', () => ({
  useBlockTypes: () => ({ data: blockTypes, status: ref('success') }),
  useBlockTypeMutations: () => ({ setActive: { mutateAsync: vi.fn() } }),
}))
vi.mock('@/composables/useNotify', () => ({
  useNotify: () => ({ success: vi.fn(), error: vi.fn() }),
}))

import BlockTypesPage from '@/pages/settings/block-types/index.vue'

const type = (slug: string, extra: Partial<BlockType> = {}): BlockType => ({
  uuid: `uuid-${slug}`,
  slug,
  label: slug,
  icon: null,
  category: 'Content',
  description: null,
  active: true,
  schema: [{ name: 'body', type: 'text', format: 'rich' }] as BlockType['schema'],
  style_capabilities: null,
  style_targets: null,
  flags: {},
  starter_content: null,
  ...extra,
})

const logright = { name: 'logright', label: 'Logright', changed_here: false }

describe("a theme's blocks in Add block", () => {
  it('leaves out a block the theme in effect cannot draw, and keeps every other', () => {
    const types = [
      type('hero'),
      type('shop_tile', { theme: logright, offered: false }),
      type('card', { theme: logright, offered: true }),
    ]
    expect(visibleTypes(types, false).map((t) => t.slug)).toEqual(['hero', 'card'])
  })

  it('treats a row from an older server, with no offered, as offered', () => {
    expect(visibleTypes([type('hero')], false)).toHaveLength(1)
  })

  it('never inserts an unoffered block as the prose default', () => {
    const types = [type('rich_text', { theme: logright, offered: false }), type('notes')]
    expect(defaultProseType(types, [])?.slug).toBe('notes')
  })
})

describe('Settings › Block types', () => {
  beforeEach(() => {
    blockTypes.value = []
  })

  async function page() {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/:pathMatch(.*)*', component: { template: '<div />' } }],
    })
    const wrapper = mount(BlockTypesPage, { global: { plugins: [router] } })
    await flushPromises()
    return wrapper
  }

  it('says which theme a block is from, and whether it was changed here', async () => {
    blockTypes.value = [
      type('shop_tile', { theme: logright, offered: true }),
      type('card', { theme: { ...logright, changed_here: true }, offered: true }),
      type('hero', { theme: null, offered: true }),
    ]
    const wrapper = await page()
    const tile = wrapper.find('[data-test="block-type-row-shop_tile"]')
    expect(tile.text()).toContain('From the theme “Logright”')
    expect(tile.text()).not.toContain('Changed here')
    expect(wrapper.find('[data-test="block-type-row-card"]').text()).toContain('Changed here')
    expect(wrapper.find('[data-test="block-type-row-hero"]').text()).not.toContain('From the theme')
  })

  it('says when the current theme cannot show a block, and keeps its Active switch', async () => {
    blockTypes.value = [type('shop_tile', { theme: logright, offered: false })]
    const wrapper = await page()
    const row = wrapper.find('[data-test="block-type-row-shop_tile"]')
    expect(row.text()).toContain('Not in Add block')
    expect(row.find('[data-test="block-type-active-shop_tile"]').exists()).toBe(true)
  })
})
