import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ref } from 'vue'
import { beforeEach, expect, it, vi } from 'vitest'
import ContentTypeFields from '@/components/ContentTypeFields.vue'
import BlockFields from '@/fields/components/blocks/BlockFields.vue'
import { enumItems, fromSelected, toSelected, UNSET } from '@/fields/enumOptions'
import { toFieldDef } from '@/fields/normalize'
import type { ContentTypeField } from '@/queries/contentTypes'

vi.mock('@/queries/icons', () => ({ useIcons: () => ({ data: ref() }) }))
vi.mock('@/queries/navigation', () => ({ useNavMenus: () => ({ data: ref([]) }) }))
vi.mock('@/queries/blockTypes', () => ({ useBlockTypes: () => ({ data: ref([]) }) }))
vi.mock('@/queries/styleSchema', () => ({ useStyleSchema: () => ({ data: ref() }) }))
vi.mock('@/queries/contentTypes', async (original) => ({
  ...(await original<object>()),
  useContentTypes: () => ({ data: ref([]) }),
}))

const field = (options: Partial<ContentTypeField> = {}): ContentTypeField => ({
  name: 'headline',
  type: 'string',
  required: true,
  localized: false,
  filterable: false,
  ...options,
})

beforeEach(() => setActivePinia(createPinia()))

it('offers a default only for required plain block fields', async () => {
  const wrapper = mount(ContentTypeFields, { props: { modelValue: [field()] } })
  const input = '[data-test="block-default"]'
  expect(wrapper.find(input).exists()).toBe(false)
  await wrapper.setProps({
    context: 'block-type',
    modelValue: [
      field(),
      field({ required: false }),
      field({ type: 'asset' }),
      field({ type: 'text', format: 'rich' }),
    ],
  })
  expect(wrapper.findAll(input)).toHaveLength(1)
  await wrapper.get(input).setValue('News')
  expect(wrapper.emitted('update:modelValue')?.[0]?.[0]).toMatchObject([
    { default: 'News' },
    {},
    {},
    {},
  ])
})

it('offers an inherited choice without assigning it', () => {
  const f = toFieldDef(field({ type: 'enum', enum: ['small', 'large'], default: 'large' }))
  expect(enumItems(f)[0]).toEqual({ label: 'Default: large', value: UNSET })
  expect(toSelected(undefined, f)).toBe(UNSET)
  expect(fromSelected(UNSET, f)).toBeNull()
  expect(fromSelected('large', f)).toBe('large')
  expect(enumItems({ ...f, default: undefined })).toHaveLength(2)
})

it('hints at values without writing into the block', () => {
  const schema = [
    field({ default: 'News' }),
    field({ name: 'price', type: 'number', default: 0 }),
    field({ name: 'live', type: 'boolean', default: false }),
  ]
  const wrapper = mount(BlockFields, {
    props: {
      block: { id: 'x', type: 'demo', data: {}, settings: {} },
      type: { slug: 'demo', schema },
    } as never,
  })
  expect(wrapper.find('[placeholder="Default: News"]').exists()).toBe(true)
  expect(wrapper.find('[placeholder="Default: 0"]').exists()).toBe(true)
  expect(wrapper.text()).toContain('Default: No')
  expect(wrapper.emitted('patch')).toBeUndefined()
})

it('keeps the two number defaults visible for a paired width and height', () => {
  const schema = ['width', 'height'].map((name) => field({ name, type: 'number', default: 40 }))
  const wrapper = mount(BlockFields, {
    props: {
      block: { id: 'x', type: 'demo', data: {}, settings: {} },
      type: { slug: 'demo', schema },
    } as never,
  })
  expect(wrapper.findAll('[placeholder="Default: 40"]')).toHaveLength(2)
})

it.each(['icon', 'brand-icon', 'color'] as const)('hints at a default in a %s picker', (format) => {
  const value = format === 'color' ? '#123456' : format === 'icon' ? 'star' : 'brand:github'
  const wrapper = mount(BlockFields, {
    props: {
      block: { id: 'x', type: 'demo', data: {}, settings: {} },
      type: { slug: 'demo', schema: [{ ...field({ default: value }), format }] },
    } as never,
  })
  if (format === 'color') {
    expect(wrapper.find('[placeholder="Default: #123456"]').exists()).toBe(true)
    expect(wrapper.get<HTMLInputElement>('[data-test="color-swatch"]').element.value).toBe(value)
  } else expect(wrapper.text()).toContain('Default: ' + value)
  expect(wrapper.emitted('patch')).toBeUndefined()
})
