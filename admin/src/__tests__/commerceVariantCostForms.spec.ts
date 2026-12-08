import { describe, it, expect, vi, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { mount, flushPromises, RouterLinkStub } from '@vue/test-utils'
import { defineComponent, h, ref, type Component } from 'vue'
import {
  BARCODE_ERROR,
  type CommerceProduct,
  type CommerceVariant,
} from '@/queries/commerceCatalog'
import type { SectionEnvelope, VariantStock } from '@/queries/commerceProductSections'
import { createDirtyRegistry } from '@/composables/useSectionState'
import { useProductRevisionCoordinator } from '@/composables/useProductRevisionCoordinator'

// Cost and barcode on the real product forms (cost, barcode and scanning plan, Task 5): the
// components are mounted for real and the request bodies they hand to the mutations are captured.
// V holds View costs only; E holds View and Edit costs; M holds neither.

type Role = 'M' | 'V' | 'E'
const metaData = ref<Record<string, unknown>>({})
function as(role: Role): void {
  metaData.value = {
    currency: 'USD',
    currency_exponent: 2,
    shop_index_url: '',
    low_stock_threshold: 3,
    can_view: true,
    can_manage: true,
    can_view_costs: role !== 'M',
    can_edit_costs: role === 'E',
  }
}
vi.mock('@/queries/commerceMeta', () => ({
  useCommerceMeta: () => ({ data: metaData }),
}))
vi.mock('@/queries/commerceSettings', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/queries/commerceSettings')>()),
  usePricesIncludeTax: () => ref(null),
}))

const stockData = ref<SectionEnvelope<VariantStock> | undefined>(undefined)
vi.mock('@/queries/commerceProductSections', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/queries/commerceProductSections')>()),
  useProductStock: () => ({ data: stockData, status: ref('success'), refetch: vi.fn() }),
}))

const notify = vi.hoisted(() => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }))
vi.mock('@/composables/useNotify', () => ({ useNotify: () => notify }))

const routerPush = vi.hoisted(() => vi.fn())
vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => ({ params: {}, query: {} }),
  useRouter: () => ({ push: routerPush, replace: vi.fn(), resolve: vi.fn() }),
  onBeforeRouteLeave: vi.fn(),
}))

const createMock = vi.hoisted(() => vi.fn())
const createVariantMock = vi.hoisted(() => vi.fn())
const updateVariantMock = vi.hoisted(() => vi.fn())
const stockAdjustMock = vi.hoisted(() => vi.fn())
vi.mock('@/queries/commerceCatalog', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/queries/commerceCatalog')>()
  const idle = () => ({ mutateAsync: vi.fn(), isLoading: ref(false) })
  return {
    ...actual,
    useCommerceProductMutations: () => ({
      create: { mutateAsync: createMock, isLoading: ref(false) },
      createVariant: { mutateAsync: createVariantMock, isLoading: ref(false) },
      updateVariant: { mutateAsync: updateVariantMock, isLoading: ref(false) },
      stockAdjust: { mutateAsync: stockAdjustMock, isLoading: ref(false) },
      bulkPrice: idle(),
      update: idle(),
      remove: idle(),
      bulkStatus: idle(),
      setChildren: idle(),
    }),
  }
})

import PricingStockCard from '@/pages/commerce/products/components/PricingStockCard.vue'
import VariantsPanel from '@/pages/commerce/products/components/VariantsPanel.vue'
import ProductCreate from '@/pages/commerce/products/new.vue'

function variant(overrides: Partial<CommerceVariant> = {}): CommerceVariant {
  return {
    uuid: 'v1',
    sku: 'SKU-1',
    price: 1999,
    compare_at_price: null,
    currency: 'USD',
    status: 'active',
    position: 0,
    option_values: {},
    barcode: null,
    ...overrides,
  }
}

function product(variants: CommerceVariant[]): CommerceProduct {
  return {
    uuid: 'p1',
    slug: 'widget',
    name: 'Widget',
    description: null,
    type: 'physical',
    status: 'active',
    tax_class: null,
    created_at: null,
    updated_at: null,
    variants,
    options: {},
    metadata: {},
    admin_draft_eligible: true,
    admin_draft_ineligible_reason: null,
  }
}

function inEditor(component: Component, props: Record<string, unknown>) {
  const Host = defineComponent({
    props: Object.keys(props),
    setup(hostProps) {
      createDirtyRegistry()
      useProductRevisionCoordinator()
      return () => h(component, { ...hostProps })
    },
  })
  return mount(Host, { props })
}

function selectByTestId(wrapper: ReturnType<typeof mount>, dataTest: string) {
  const root = wrapper
    .findAllComponents({ name: 'SelectRoot' })
    .find((r) => r.element.querySelector?.(`[data-test="${dataTest}"]`))
  if (!root) throw new Error(`No SelectRoot found for [data-test="${dataTest}"]`)
  return root
}

/** The `input` handed to the first call of a mutation mock. */
function body(mock: ReturnType<typeof vi.fn>): Record<string, unknown> {
  expect(mock).toHaveBeenCalledTimes(1)
  return (mock.mock.calls[0]![0] as { input: Record<string, unknown> }).input
}

beforeEach(() => {
  setActivePinia(createPinia())
  as('E')
  stockData.value = {
    revision: 1,
    items: [{ variant_uuid: 'v1', tracked: true, quantity: 4 } as VariantStock],
  }
  for (const m of [createMock, createVariantMock, updateVariantMock, stockAdjustMock]) m.mockReset()
  createVariantMock.mockResolvedValue(variant({ uuid: 'v2' }))
  updateVariantMock.mockResolvedValue(variant())
  stockAdjustMock.mockResolvedValue({ variant_uuid: 'v1', quantity: 9 })
  createMock.mockResolvedValue(product([]))
})

describe('PricingStockCard cost and barcode', () => {
  function mountCard(v: CommerceVariant) {
    return inEditor(PricingStockCard, { product: product([v]), canManage: true })
  }

  it('shows cost read-only to a viewer and never sends it with a price change', async () => {
    as('V')
    const wrapper = mountCard(variant({ cost_price: 300 }))
    await flushPromises()

    const cost = wrapper.find('[data-test="variant-cost"]')
    expect((cost.element as HTMLInputElement).value).toBe('3.00')
    expect(cost.attributes('disabled')).toBeDefined()

    await wrapper.find('[data-test="pricing-price-input"]').setValue('25.00')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    const sent = body(updateVariantMock)
    expect(sent.price).toBe(2500)
    expect(sent).not.toHaveProperty('cost_price')
  })

  it('renders no cost field and sends no cost without view', async () => {
    as('M')
    const wrapper = mountCard(variant())
    await flushPromises()

    expect(wrapper.find('[data-test="variant-cost"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="variant-barcode"]').exists()).toBe(true)

    await wrapper.find('[data-test="pricing-price-input"]').setValue('25.00')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(body(updateVariantMock)).not.toHaveProperty('cost_price')
  })

  it('lets an editor change cost and barcode', async () => {
    const wrapper = mountCard(variant({ cost_price: 300, barcode: '111' }))
    await flushPromises()

    expect(wrapper.find('[data-test="variant-cost"]').attributes('disabled')).toBeUndefined()
    await wrapper.find('[data-test="variant-cost"]').setValue('4.10')
    await wrapper.find('[data-test="variant-barcode"]').setValue('')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    const sent = body(updateVariantMock)
    expect(sent.cost_price).toBe(410)
    expect(sent.barcode).toBe('')
  })

  it('refuses a barcode that is too long or not printable, inline', async () => {
    const wrapper = mountCard(variant())
    await flushPromises()

    for (const bad of ['x'.repeat(65), 'ab\u0007c']) {
      await wrapper.find('[data-test="variant-barcode"]').setValue(bad)
      await wrapper.find('form').trigger('submit')
      await flushPromises()
      expect(wrapper.text()).toContain(BARCODE_ERROR)
    }
    expect(updateVariantMock).not.toHaveBeenCalled()
  })

  it('never overwrites a barcode changed elsewhere while the form is dirty', async () => {
    const wrapper = mountCard(variant({ barcode: 'X' }))
    await flushPromises()
    await wrapper.find('[data-test="pricing-price-input"]').setValue('25.00')
    // Someone else changes the barcode; the product refetches while this form is dirty.
    await wrapper.setProps({ product: product([variant({ barcode: 'Y' })]) } as never)
    await flushPromises()
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(body(updateVariantMock)).not.toHaveProperty('barcode')
  })

  it('sends a receipt unit cost only for an editor', async () => {
    for (const [role, expected] of [
      ['V', undefined],
      ['E', 120],
    ] as const) {
      as(role)
      stockAdjustMock.mockClear()
      const wrapper = mountCard(variant())
      await flushPromises()
      await wrapper.find('[data-test="pricing-adjust-toggle"]').trigger('click')
      await wrapper.find('[data-test="pricing-adjust-delta"]').setValue('5')
      selectByTestId(wrapper, 'pricing-adjust-reason').vm.$emit('update:modelValue', 'received')
      await flushPromises()
      const unitCost = wrapper.find('[data-test="pricing-adjust-unit-cost"]')
      expect(unitCost.exists()).toBe(role === 'E')
      if (role === 'E') await unitCost.setValue('1.20')
      await wrapper.find('[data-test="pricing-adjust-apply"]').trigger('click')
      await flushPromises()

      const sent = body(stockAdjustMock)
      expect(sent.reason).toBe('received')
      expect(sent.unit_cost).toBe(expected)
      if (expected === undefined) expect(sent).not.toHaveProperty('unit_cost')
      wrapper.unmount()
    }
  })
})

describe('VariantsPanel cost and barcode', () => {
  function mountPanel(variants: CommerceVariant[] = [variant({ cost_price: 300 })]) {
    return mount(VariantsPanel, { props: { product: product(variants), canManage: true } })
  }

  async function fillAdd(wrapper: ReturnType<typeof mount>) {
    await wrapper.find('[data-test="variant-add"]').trigger('click')
    await wrapper.find('[data-test="variant-sku-input"]').setValue('SKU-2')
    await wrapper.find('[data-test="variant-price-input"]').setValue('25')
  }

  it('sends no cost from the add form for a viewer', async () => {
    as('V')
    const wrapper = mountPanel()
    await fillAdd(wrapper)
    await wrapper.find('#variant-add-form').trigger('submit')
    await flushPromises()

    expect(body(createVariantMock)).not.toHaveProperty('cost_price')
  })

  it('sends the cost an editor enters on the add form', async () => {
    const wrapper = mountPanel()
    await fillAdd(wrapper)
    await wrapper.find('#variant-add-form [data-test="variant-cost"]').setValue('2.50')
    await wrapper.find('#variant-add-form [data-test="variant-barcode"]').setValue('4006381333931')
    await wrapper.find('#variant-add-form').trigger('submit')
    await flushPromises()

    const sent = body(createVariantMock)
    expect(sent.cost_price).toBe(250)
    expect(sent.barcode).toBe('4006381333931')
  })

  it('sends no cost when a viewer edits the SKU', async () => {
    as('V')
    const wrapper = mountPanel()
    await wrapper.find('[data-test="variant-edit"]').trigger('click')
    const cost = wrapper.find('form [data-test="variant-cost"]')
    expect((cost.element as HTMLInputElement).value).toBe('3.00')
    expect(cost.attributes('disabled')).toBeDefined()
    await wrapper.find('[data-test="variant-edit-sku-input"]').setValue('SKU-9')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    const sent = body(updateVariantMock)
    expect(sent.sku).toBe('SKU-9')
    expect(sent).not.toHaveProperty('cost_price')
  })

  it('sends null when an editor clears the cost', async () => {
    const wrapper = mountPanel()
    await wrapper.find('[data-test="variant-edit"]').trigger('click')
    await wrapper.find('form [data-test="variant-cost"]').setValue('')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(body(updateVariantMock).cost_price).toBeNull()
  })

  it('hides cost from the edit form without view', async () => {
    as('M')
    const wrapper = mountPanel([variant()])
    await wrapper.find('[data-test="variant-edit"]').trigger('click')
    expect(wrapper.find('[data-test="variant-cost"]').exists()).toBe(false)
    expect(wrapper.find('form [data-test="variant-barcode"]').exists()).toBe(true)
  })

  it('sends a receipt unit cost only for an editor, and only for received', async () => {
    const receipt = async (role: Role, reason: string, unitCost: string | null) => {
      as(role)
      stockAdjustMock.mockClear()
      const wrapper = mountPanel([variant()])
      await wrapper.find('[data-test="stock-adjust"]').trigger('click')
      await wrapper.find('[data-test="stock-adjust-delta"]').setValue('5')
      selectByTestId(wrapper, 'stock-adjust-reason').vm.$emit('update:modelValue', 'received')
      await flushPromises()
      const field = wrapper.find('[data-test="stock-adjust-unit-cost"]')
      expect(field.exists()).toBe(role === 'E')
      if (unitCost !== null) await field.setValue(unitCost)
      selectByTestId(wrapper, 'stock-adjust-reason').vm.$emit('update:modelValue', reason)
      await flushPromises()
      await wrapper.find('[data-test="stock-adjust-apply"]').trigger('click')
      await flushPromises()
      const sent = body(stockAdjustMock)
      wrapper.unmount()
      return sent
    }

    expect(await receipt('V', 'received', null)).not.toHaveProperty('unit_cost')
    expect((await receipt('E', 'received', '1.20')).unit_cost).toBe(120)
    // Typed under `received`, then switched to another reason: no unit_cost leaves.
    expect(await receipt('E', 'found', '1.20')).not.toHaveProperty('unit_cost')
  })
})

describe('product create', () => {
  it('sends no cost anywhere for a viewer', async () => {
    as('V')
    const wrapper = mount(ProductCreate, { global: { stubs: { RouterLink: RouterLinkStub } } })
    await flushPromises()
    await wrapper.find('[data-test="omnibox-input"]').setValue('Aurora Desk Lamp 89 USD')
    await flushPromises()
    await wrapper.find('[data-test="product-create-submit"]').trigger('click')
    await flushPromises()

    expect(createMock).toHaveBeenCalledTimes(1)
    const sent = createMock.mock.calls[0]![0] as { variants: Array<Record<string, unknown>> }
    expect(sent.variants).toHaveLength(1)
    expect(JSON.stringify(sent)).not.toContain('cost')
  })
})

// Stock history plan, Task 5: an optional note on both adjust forms, at most 255 characters once
// trimmed; blank is left out.
describe('stock adjustment note', () => {
  const forms = [
    {
      name: 'PricingStockCard',
      prefix: 'pricing-adjust',
      open: async (w: ReturnType<typeof mount>) =>
        w.find('[data-test="pricing-adjust-toggle"]').trigger('click'),
      mount: () => inEditor(PricingStockCard, { product: product([variant()]), canManage: true }),
    },
    {
      name: 'VariantsPanel',
      prefix: 'stock-adjust',
      open: async (w: ReturnType<typeof mount>) =>
        w.find('[data-test="stock-adjust"]').trigger('click'),
      mount: () =>
        mount(VariantsPanel, { props: { product: product([variant()]), canManage: true } }),
    },
  ]

  for (const form of forms) {
    async function adjustWith(note: string) {
      stockAdjustMock.mockClear()
      const wrapper = form.mount()
      await flushPromises()
      await form.open(wrapper)
      await wrapper.find(`[data-test="${form.prefix}-delta"]`).setValue('-2')
      await wrapper.find(`[data-test="${form.prefix}-note"]`).setValue(note)
      await wrapper.find(`[data-test="${form.prefix}-apply"]`).trigger('click')
      await flushPromises()
      return wrapper
    }

    it(`${form.name} sends a trimmed note`, async () => {
      ;(await adjustWith('  broken in transit  ')).unmount()
      expect(body(stockAdjustMock).note).toBe('broken in transit')
    })

    it(`${form.name} leaves a blank note out`, async () => {
      ;(await adjustWith('   ')).unmount()
      expect(body(stockAdjustMock)).not.toHaveProperty('note')
    })

    it(`${form.name} refuses a note over 255 characters, and accepts 255`, async () => {
      const long = await adjustWith(`  ${'x'.repeat(256)}  `)
      expect(stockAdjustMock).not.toHaveBeenCalled()
      expect(long.text()).toContain('Use up to 255 characters.')
      long.unmount()

      ;(await adjustWith(`  ${'x'.repeat(255)}  `)).unmount()
      expect((body(stockAdjustMock).note as string).length).toBe(255)
    })
  }
})

// Stock history plan, Task 6: a History action per variant, only once commerce meta has loaded
// with View commerce (a user without it gets a 403 from /commerce/meta, so no meta at all).
describe('stock history action', () => {
  const HistoryStub = {
    name: 'VariantHistorySlideover',
    props: ['open', 'variantUuid', 'title'],
    template: '<div data-test="history-stub" />',
  }
  const global = { stubs: { VariantHistorySlideover: HistoryStub } }

  it('PricingStockCard opens the variant’s history', async () => {
    const w = mount(
      defineComponent({
        setup() {
          createDirtyRegistry()
          useProductRevisionCoordinator()
          return () => h(PricingStockCard, { product: product([variant()]), canManage: true })
        },
      }),
      { global },
    )
    await flushPromises()
    expect(w.find('[data-test="history-stub"]').exists()).toBe(false)
    await w.find('[data-test="pricing-stock-history"]').trigger('click')
    const slideover = w.findComponent(HistoryStub)
    expect(slideover.props('variantUuid')).toBe('v1')
    expect(slideover.props('open')).toBe(true)
  })

  it('VariantsPanel opens each variant’s history', async () => {
    const w = mount(VariantsPanel, {
      props: {
        product: product([variant(), variant({ uuid: 'v2', sku: 'SKU-2' })]),
        canManage: false,
      },
      global,
    })
    await w.findAll('[data-test="variant-history"]')[1]!.trigger('click')
    expect(w.findComponent(HistoryStub).props('variantUuid')).toBe('v2')
  })

  it('offers no History action without commerce meta', async () => {
    metaData.value = undefined as never
    const card = inEditor(PricingStockCard, { product: product([variant()]), canManage: true })
    const panel = mount(VariantsPanel, {
      props: { product: product([variant()]), canManage: true },
    })
    await flushPromises()
    expect(card.find('[data-test="pricing-stock-history"]').exists()).toBe(false)
    expect(panel.find('[data-test="variant-history"]').exists()).toBe(false)
  })
})
