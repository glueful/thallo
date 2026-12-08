import { describe, it, expect, vi, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { mount, flushPromises } from '@vue/test-utils'
import { computed, ref, toValue, type MaybeRefOrGetter } from 'vue'
import type { StockFilters, StockMovement } from '@/queries/commerceStock'

// Variant stock history (stock history plan, Task 6): the shared history list, the reference link
// (a refund restock records a REFUND uuid, resolved through the refund endpoint), the cost column's
// three states, and the "Write-offs only" switch. The paginating composable is mocked here; its
// own behaviour is pinned in queries/commerceStockHistory.spec.ts.

const metaData = ref<Record<string, unknown> | undefined>(undefined)
function meta(canViewCosts: boolean): void {
  metaData.value = {
    currency: 'USD',
    currency_exponent: 2,
    shop_index_url: '',
    low_stock_threshold: 3,
    can_view: true,
    can_manage: true,
    can_view_costs: canViewCosts,
    can_edit_costs: false,
  }
}
vi.mock('@/queries/commerceMeta', () => ({
  useCommerceMeta: () => ({ data: metaData }),
}))

const notify = vi.hoisted(() => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }))
vi.mock('@/composables/useNotify', () => ({ useNotify: () => notify }))

const push = vi.hoisted(() => vi.fn())
vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRouter: () => ({ push }),
}))

const rows = ref<StockMovement[]>([])
const historyError = ref<Error | null>(null)
const loadMoreFailed = ref(false)
const reload = vi.hoisted(() => vi.fn())
const lastFilters = vi.hoisted(() => ({ get: null as null | (() => StockFilters) }))
const loadMore = vi.hoisted(() => vi.fn())
const resolveRefundOrder = vi.hoisted(() => vi.fn())
vi.mock('@/queries/commerceStock', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/queries/commerceStock')>()
  return {
    ...actual,
    resolveRefundOrder,
    useStockHistory: (filters: MaybeRefOrGetter<StockFilters>) => {
      lastFilters.get = () => toValue(filters)
      return {
        rows,
        total: computed(() => rows.value.length + 1),
        hasMore: computed(() => true),
        loading: ref(false),
        error: historyError,
        loadMoreFailed,
        loadMore,
        reload,
      }
    },
  }
})

import StockHistoryList from '@/pages/commerce/components/StockHistoryList.vue'
import VariantHistorySlideover from '@/pages/commerce/products/components/VariantHistorySlideover.vue'

const RouterLinkStub = { props: ['to'], template: '<a :href="to"><slot /></a>' }
const SlideoverStub = {
  props: ['open'],
  template: '<div v-if="open"><slot name="body" /><slot name="footer" /></div>',
}
const stubs = { RouterLink: RouterLinkStub, Slideover: SlideoverStub }

function movement(overrides: Partial<StockMovement> = {}): StockMovement {
  return {
    uuid: 'm1',
    variant_uuid: 'v1',
    product_uuid: 'p1',
    product_name: 'Lamp',
    sku: 'LAMP-1',
    location_uuid: null,
    delta: -2,
    reason: 'damaged',
    reference_uuid: null,
    note: 'cracked in transit',
    created_at: '2026-12-08 09:15:00',
    ...overrides,
  }
}

function list(items: StockMovement[], showCost = false, extra: Record<string, unknown> = {}) {
  return mount(StockHistoryList, {
    props: { rows: items, showProduct: false, showCost, hasMore: false, loading: false, ...extra },
    global: { stubs },
  })
}

const hrefs = (w: ReturnType<typeof mount>) => w.findAll('a').map((a) => a.attributes('href'))

beforeEach(() => {
  setActivePinia(createPinia())
  meta(false)
  rows.value = []
  historyError.value = null
  loadMoreFailed.value = false
  reload.mockReset()
  push.mockReset()
  lastFilters.get = null
})

describe('StockHistoryList', () => {
  it('shows the change, reason, note and UTC time of each row', () => {
    const w = list([
      movement({ uuid: 'a', delta: 10, reason: 'received', note: null }),
      movement({ uuid: 'b' }),
    ])
    const text = w.text()
    expect(text).toContain('+10')
    expect(text).toContain('−2')
    expect(text).toContain('Received from supplier')
    expect(text).toContain('Damaged')
    expect(text).toContain('cracked in transit')
    expect(text).toContain('2026-12-08 09:15 UTC')
  })

  it('has no cost column without View costs', () => {
    const w = list([movement({ unit_cost: 300 })], false)
    expect(w.find('[data-test="stock-history-cost"]').exists()).toBe(false)
    expect(w.text()).not.toContain('$3.00')
  })

  it('shows unknown cost as a dash and a known zero as zero', () => {
    meta(true)
    const w = list(
      [movement({ uuid: 'u', unit_cost: null }), movement({ uuid: 'z', unit_cost: 0 })],
      true,
    )
    const cells = w.findAll('[data-test="stock-history-unit-cost"]').map((c) => c.text())
    expect(cells).toEqual(['—', '$0.00'])
  })

  it('links a sale to its order', () => {
    const w = list([movement({ reason: 'order', delta: -1, reference_uuid: 'o1' })])
    expect(hrefs(w)).toEqual(['/commerce/orders/o1'])
  })

  it('never builds an order link from a refund uuid, and resolves the refund on click', async () => {
    resolveRefundOrder.mockResolvedValue({ state: 'order', orderUuid: 'o9' })
    const w = list([movement({ reason: 'refund_restock', delta: 1, reference_uuid: 'r1' })])
    expect(hrefs(w)).toEqual([])
    expect(w.text()).toContain('Refund')

    await w.find('[data-test="stock-reference-refund"]').trigger('click')
    await flushPromises()
    expect(resolveRefundOrder).toHaveBeenCalledWith('r1')
    // One click opens the order; the link stays for a later visit back to the list.
    expect(push).toHaveBeenCalledWith('/commerce/orders/o9')
    expect(hrefs(w)).toEqual(['/commerce/orders/o9'])
  })

  it('leaves a refund it may not read unlinked, without an error', async () => {
    resolveRefundOrder.mockResolvedValue({ state: 'denied' })
    const w = list([movement({ reason: 'refund_restock', delta: 1, reference_uuid: 'r1' })])
    await w.find('[data-test="stock-reference-refund"]').trigger('click')
    await flushPromises()

    expect(hrefs(w)).toEqual([])
    expect(w.text()).toContain('Refund')
    expect(w.text()).not.toContain('Couldn’t load this refund.')
    expect(notify.error).not.toHaveBeenCalled()
  })

  it('offers a retry when the refund could not be loaded', async () => {
    const retry = vi.fn().mockResolvedValue({ state: 'order', orderUuid: 'o9' })
    resolveRefundOrder.mockResolvedValue({ state: 'failed', retry })
    const w = list([movement({ reason: 'refund_restock', delta: 1, reference_uuid: 'r1' })])
    await w.find('[data-test="stock-reference-refund"]').trigger('click')
    await flushPromises()
    expect(w.text()).toContain('Couldn’t load this refund.')

    await w.find('[data-test="stock-reference-retry"]').trigger('click')
    await flushPromises()
    expect(retry).toHaveBeenCalledTimes(1)
    expect(hrefs(w)).toEqual(['/commerce/orders/o9'])
  })

  it('gives no link to a manual adjustment that carries a reference', () => {
    const w = list([movement({ reason: 'damaged', reference_uuid: 'po-778' })])
    expect(hrefs(w)).toEqual([])
  })

  it('opens the order after a retry that resolves the refund', async () => {
    const retry = vi.fn().mockResolvedValue({ state: 'order', orderUuid: 'o4' })
    resolveRefundOrder.mockResolvedValue({ state: 'failed', retry })
    const w = list([movement({ reason: 'refund_restock', delta: 1, reference_uuid: 'r1' })])
    await w.find('[data-test="stock-reference-refund"]').trigger('click')
    await flushPromises()
    await w.find('[data-test="stock-reference-retry"]').trigger('click')
    await flushPromises()
    expect(push).toHaveBeenCalledWith('/commerce/orders/o4')
  })

  it('names a product whose name is missing by its SKU, or as unnamed', () => {
    const w = list(
      [
        movement({ uuid: 'a', product_name: null, sku: 'LAMP-9' }),
        movement({ uuid: 'b', product_name: null, sku: null }),
      ],
      false,
      { showProduct: true },
    )
    const links = w.findAll('a')
    expect(links.map((a) => a.text())).toEqual(['LAMP-9', 'Unnamed product'])
  })

  it('does not say nothing matched when the history failed to load', () => {
    const w = list([], false, { failed: true })
    expect(w.find('[data-test="stock-history-empty"]').exists()).toBe(false)
  })

  it('says so when more rows could not be loaded, and the button retries', async () => {
    const w = list([movement()], false, { hasMore: true, loadMoreFailed: true })
    expect(w.find('[data-test="stock-history-more-error"]').text()).toContain(
      'Couldn’t load more stock changes.',
    )
    await w.find('[data-test="stock-history-more"]').trigger('click')
    expect(w.emitted('load-more')).toHaveLength(1)
  })

  it('asks for more rows', async () => {
    const w = mount(StockHistoryList, {
      props: {
        rows: [movement()],
        showProduct: false,
        showCost: false,
        hasMore: true,
        loading: false,
      },
      global: { stubs },
    })
    await w.find('[data-test="stock-history-more"]').trigger('click')
    expect(w.emitted('load-more')).toHaveLength(1)
  })
})

describe('VariantHistorySlideover', () => {
  function slideover() {
    return mount(VariantHistorySlideover, {
      props: { open: true, variantUuid: 'v1', title: 'Lamp · LAMP-1' },
      global: { stubs },
    })
  }

  it('shows the variant’s history', async () => {
    rows.value = [movement({ delta: 10, reason: 'received' })]
    const w = slideover()
    await flushPromises()
    expect(lastFilters.get?.()).toEqual({ variant_uuid: 'v1', write_off: false })
    expect(w.text()).toContain('+10')
  })

  it('narrows to write-offs with the switch', async () => {
    const w = slideover()
    await w.find('[data-test="stock-history-write-offs"]').trigger('click')
    await flushPromises()
    expect(lastFilters.get?.()).toEqual({ variant_uuid: 'v1', write_off: true })
  })

  it('offers a retry when the history failed to load', async () => {
    historyError.value = new Error('Boom')
    const w = slideover()
    await flushPromises()
    expect(w.text()).toContain('Couldn’t load the stock history.')
    expect(w.find('[data-test="stock-history-empty"]').exists()).toBe(false)
    await w.find('[data-test="stock-history-retry"]').trigger('click')
    expect(reload).toHaveBeenCalledTimes(1)
  })

  it('shows unit cost only with View costs', async () => {
    rows.value = [movement({ unit_cost: 300 })]
    expect(slideover().find('[data-test="stock-history-cost"]').exists()).toBe(false)
    meta(true)
    expect(slideover().find('[data-test="stock-history-cost"]').exists()).toBe(true)
  })
})
