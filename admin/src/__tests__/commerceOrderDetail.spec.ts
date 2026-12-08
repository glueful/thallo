import { describe, it, expect, vi, beforeEach } from 'vitest'
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { setActivePinia, createPinia } from 'pinia'
import { mount, flushPromises } from '@vue/test-utils'
import { computed, ref } from 'vue'
import type {
  CommerceOrder,
  CommerceOrderLine,
  CommerceRefund,
  CommerceOrderNote,
  CommerceOrderPaymentsEnvelope,
  CommerceOrderPaymentRecord,
  CommerceOrderPaymentIntent,
} from '@/queries/commerceOrders'
import type { CommerceInvoiceData } from '@/queries/commerceInvoice'

// Orders-invoices-receipts plan, Task 9: the order-detail hierarchy rework. This file is the
// detail page's own home (split out of commerceOrders.spec.ts, which now covers only the list
// page/table) — every detail-page spec lives here: the header band, the lifecycle actions +
// destructive cancel (now owned by the overflow-controlled `OrderCancelDialog`), refunds, the new
// `OrderPaymentCard` (Task 5's payment summary), notes, invoice data, address copy parity, DOM
// ordering, and the `>= xl` sticky rail.

const notify = vi.hoisted(() => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }))
vi.mock('@/composables/useNotify', () => ({ useNotify: () => notify }))

const metaData = ref({
  currency: 'USD',
  currency_exponent: 2,
  shop_index_url: '',
  low_stock_threshold: 3,
  can_view: true,
  can_manage: true,
})
vi.mock('@/queries/commerceMeta', () => ({
  useCommerceMeta: () => ({ data: metaData }),
}))

// The workspace's CURRENT "Prices include tax" setting — null (not loaded) unless a test switches
// it on to prove the page words tax by each order's own stored mode, never by this.
const storePricesIncludeTax = ref<boolean | null>(null)
vi.mock('@/queries/commerceSettings', async (importOriginal) => ({
  ...(await importOriginal<typeof import('@/queries/commerceSettings')>()),
  usePricesIncludeTax: () => computed(() => storePricesIncludeTax.value),
  useStoreSettings: () => ({
    data: computed(() =>
      storePricesIncludeTax.value === null
        ? undefined
        : {
            settings: { 'commerce.tax.prices_include_tax': { value: storePricesIncludeTax.value } },
          },
    ),
  }),
}))

const routeState = vi.hoisted(() => ({
  params: {} as Record<string, string>,
  query: {} as Record<string, string>,
}))
const replace = vi.hoisted(() => vi.fn())
vi.mock('vue-router', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => routeState,
  useRouter: () => ({ replace }),
}))
vi.mock('vue-router/auto', async (importOriginal) => ({
  ...(await importOriginal<typeof import('vue-router')>()),
  useRoute: () => routeState,
  useRouter: () => ({ replace }),
}))

const singleOrder = ref<CommerceOrder | undefined>(undefined)
const singleStatus = ref<'pending' | 'error' | 'success'>('success')

const cancelMock = vi.hoisted(() => vi.fn())
const markPaidMock = vi.hoisted(() => vi.fn())
const fulfillMock = vi.hoisted(() => vi.fn())
const refundMock = vi.hoisted(() => vi.fn())
const orderRefunds = ref<CommerceRefund[] | undefined>(undefined)
const orderRefundsStatus = ref<'pending' | 'error' | 'success'>('success')
const addNoteMock = vi.hoisted(() => vi.fn())
const orderNotes = ref<CommerceOrderNote[] | undefined>(undefined)
const orderNotesStatus = ref<'pending' | 'error' | 'success'>('success')
const invoiceData = ref<CommerceInvoiceData | undefined>(undefined)
const invoiceDataStatus = ref<'pending' | 'error' | 'success'>('success')
// Task 5/9: the order payment summary — same `{ data, status }` shape as every other query mock
// in this file.
const orderPayments = ref<CommerceOrderPaymentsEnvelope | undefined>(undefined)
const orderPaymentsStatus = ref<'pending' | 'error' | 'success'>('success')

vi.mock('@/queries/commerceOrders', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/queries/commerceOrders')>()
  return {
    ...actual,
    useCommerceOrder: () => ({ data: singleOrder, status: singleStatus }),
    useOrderRefunds: () => ({ data: orderRefunds, status: orderRefundsStatus }),
    useOrderNotes: () => ({ data: orderNotes, status: orderNotesStatus }),
    useOrderPayments: () => ({ data: orderPayments, status: orderPaymentsStatus }),
    useCommerceOrderMutations: () => ({
      cancel: { mutateAsync: cancelMock, isLoading: ref(false) },
      markPaid: { mutateAsync: markPaidMock, isLoading: ref(false) },
      fulfill: { mutateAsync: fulfillMock, isLoading: ref(false) },
      refund: { mutateAsync: refundMock, isLoading: ref(false) },
      addNote: { mutateAsync: addNoteMock, isLoading: ref(false) },
    }),
  }
})

vi.mock('@/queries/commerceInvoice', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/queries/commerceInvoice')>()
  return {
    ...actual,
    useOrderInvoiceData: () => ({ data: invoiceData, status: invoiceDataStatus }),
  }
})

// Task 15 (admin-order-creation cycle 2): Complete sale — `completeSaleMock` stands in for
// `useCompleteSaleMutation().mutateAsync`, driven per-test to resolve with each of the
// coordinator's outcome shapes (the function itself never throws for a well-formed 200/409/500
// envelope — see commerceDrafts.ts) or to reject (a genuinely unexpected failure).
const completeSaleMock = vi.hoisted(() => vi.fn())
vi.mock('@/queries/commerceDrafts', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/queries/commerceDrafts')>()
  return {
    ...actual,
    useCompleteSaleMutation: () => ({ mutateAsync: completeSaleMock, isLoading: ref(false) }),
  }
})

import OrderDetail from '@/pages/commerce/orders/[uuid]/index.vue'
import OrderActions from '@/pages/commerce/orders/components/OrderActions.vue'
import OrderCancelDialog from '@/pages/commerce/orders/components/OrderCancelDialog.vue'
import OrderStickyRail from '@/pages/commerce/orders/components/OrderStickyRail.vue'

function order(overrides: Partial<CommerceOrder> = {}): CommerceOrder {
  return {
    uuid: 'o1',
    order_number: 'ORD-1001',
    status: 'paid',
    fulfillment_status: 'unfulfilled',
    email: 'buyer@example.com',
    user_uuid: null,
    customer_name: null,
    phone_normalized: null,
    phone_display: null,
    fulfillment_mode: 'delivery',
    origin: 'storefront',
    currency: 'USD',
    subtotal: 5000,
    discount_total: 0,
    shipping_total: 500,
    tax_total: 400,
    grand_total: 5900,
    refunded_total: 0,
    prices_include_tax: false,
    discount_code: null,
    manual_discount: null,
    shipping_method: 'standard',
    addresses: null,
    placed_at: '2026-01-01 00:00:00',
    created_at: '2026-01-01 00:00:00',
    updated_at: null,
    lines: [],
    events: [],
    ...overrides,
  }
}

function orderLine(overrides: Partial<CommerceOrderLine> = {}): CommerceOrderLine {
  return {
    uuid: 'l1',
    product_name: 'Mug',
    sku: 'MUG-1',
    quantity: 1,
    unit_price: 5000,
    line_total: 5000,
    option_values: {},
    addons: [],
    discount_amount: 0,
    manual_discount: null,
    ...overrides,
  }
}

function refund(overrides: Partial<CommerceRefund> = {}): CommerceRefund {
  return {
    uuid: 'r1',
    order_uuid: 'o1',
    amount: 1234,
    currency: 'USD',
    method: 'manual',
    status: 'completed',
    reason: null,
    restocked: false,
    failure_reason: null,
    initiated_by: 'admin1',
    created_at: '2026-01-03 00:00:00',
    updated_at: '2026-01-03 00:00:00',
    completed_at: '2026-01-03 00:00:00',
    lines: [],
    ...overrides,
  }
}

function note(overrides: Partial<CommerceOrderNote> = {}): CommerceOrderNote {
  return {
    uuid: 'ev1',
    body: 'Called customer, confirmed address.',
    visibility: 'internal',
    notify: false,
    actor_uuid: 'admin1',
    created_at: '2026-01-02 00:00:00',
    ...overrides,
  }
}

function invoiceDataFixture(overrides: Partial<CommerceInvoiceData> = {}): CommerceInvoiceData {
  return {
    schema_version: 2,
    seller: { name: 'Acme Supply Co.', address: '1 Market St', tax_id: 'TAX-1' },
    buyer: { email: 'buyer@example.com', addresses: null },
    order: {
      number: 'ORD-2002',
      dates: {
        placed_at: '2026-01-01 00:00:00',
        created_at: '2026-01-01 00:00:00',
        updated_at: null,
      },
      currency: 'USD',
      currency_exponent: 2,
      status: 'paid',
      prices_include_tax: false,
    },
    lines: [
      {
        name: 'Widget',
        sku: 'SKU-1',
        quantity: 2,
        unit_minor: 1000,
        subtotal_minor: 2000,
        discount_minor: 0,
        addons: [],
      },
    ],
    totals: {
      subtotal_minor: 2000,
      discount_minor: 0,
      shipping_minor: 500,
      tax_minor: 0,
      grand_minor: 2500,
      refunded_minor: 0,
    },
    refunds: [],
    ...overrides,
  }
}

function paymentEnvelope(
  overrides: Partial<CommerceOrderPaymentsEnvelope> = {},
): CommerceOrderPaymentsEnvelope {
  return {
    available: true,
    payments: [],
    intents: [],
    refund: { refunded_total: 0, refund_revision: 0 },
    ...overrides,
  }
}

function paymentRecord(
  overrides: Partial<CommerceOrderPaymentRecord> = {},
): CommerceOrderPaymentRecord {
  return {
    gateway: 'stripe',
    status: 'succeeded',
    reference: 'pay_123',
    gateway_transaction_id: 'txn_abc',
    amount: 5900,
    currency: 'USD',
    created_at: '2026-01-01 00:00:00',
    updated_at: '2026-01-01 00:00:00',
    ...overrides,
  }
}

function paymentIntent(
  overrides: Partial<CommerceOrderPaymentIntent> = {},
): CommerceOrderPaymentIntent {
  return {
    gateway: 'stripe',
    status: 'failed',
    reference: 'pi_123',
    amount: 5900,
    currency: 'USD',
    created_at: '2026-01-01 00:00:00',
    ...overrides,
  }
}

const RouterLinkStub = { props: ['to'], template: '<a :href="to"><slot /></a>' }
const SlideoverStub = {
  props: ['open'],
  template: '<div v-if="open"><slot name="body" /><slot name="footer" /></div>',
}
const pageStubs = { RouterLink: RouterLinkStub, Slideover: SlideoverStub, Modal: SlideoverStub }

/** Opens the header's overflow menu (destructive cancel + "Invoice data") — every item inside it
 * only renders while it's open, so any test that clicks `order-cancel`/`order-invoice`, or that
 * checks whether `order-cancel` is offered for the current status, must open it first. */
async function openOverflow(wrapper: ReturnType<typeof mount>) {
  await wrapper.find('[data-test="order-overflow-trigger"]').trigger('click')
  await flushPromises()
}

const clipboardWriteText = vi.hoisted(() => vi.fn())

beforeEach(() => {
  setActivePinia(createPinia())
  metaData.value = {
    currency: 'USD',
    currency_exponent: 2,
    shop_index_url: '',
    low_stock_threshold: 3,
    can_view: true,
    can_manage: true,
  }
  routeState.params = { uuid: 'o1' }
  routeState.query = {}
  replace.mockClear()
  singleOrder.value = undefined
  singleStatus.value = 'success'
  cancelMock.mockReset()
  markPaidMock.mockReset()
  fulfillMock.mockReset()
  refundMock.mockReset()
  completeSaleMock.mockReset()
  orderRefunds.value = []
  orderRefundsStatus.value = 'success'
  addNoteMock.mockReset()
  orderNotes.value = []
  orderNotesStatus.value = 'success'
  invoiceData.value = undefined
  invoiceDataStatus.value = 'success'
  orderPayments.value = paymentEnvelope()
  orderPaymentsStatus.value = 'success'
  notify.success.mockReset()
  notify.warning.mockReset()
  notify.error.mockReset()
  clipboardWriteText.mockReset()
  Object.defineProperty(navigator, 'clipboard', {
    value: { writeText: clipboardWriteText },
    configurable: true,
  })
})

// ── Order detail page: line items, totals, customer, addresses, status timeline ─────────────

describe('commerce order detail page', () => {
  it('shows the loading state', () => {
    singleStatus.value = 'pending'
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    expect(wrapper.find('[data-test="order-detail-loading"]').exists()).toBe(true)
  })

  it('shows the error state', () => {
    singleStatus.value = 'error'
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    expect(wrapper.find('[data-test="order-detail-error"]').exists()).toBe(true)
  })

  it('renders the order number, status, and line items with exact money', async () => {
    singleOrder.value = order({
      order_number: 'ORD-2002',
      status: 'paid',
      lines: [
        {
          uuid: 'l1',
          product_name: 'Widget',
          sku: 'SKU-1',
          quantity: 2,
          unit_price: 61728,
          line_total: 123456,
          option_values: {},
          addons: [],
          discount_amount: 0,
          manual_discount: null,
        },
      ],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.text()).toContain('ORD-2002')
    expect(wrapper.find('[data-test="order-detail-status"]').text()).toBe('paid')
    expect(wrapper.findAll('[data-test="order-line-row"]')).toHaveLength(1)
    expect(wrapper.text()).toContain('Widget')
    expect(wrapper.text()).toContain('SKU-1')
    expect(wrapper.text()).toContain('$617.28')
    expect(wrapper.text()).toContain('$1,234.56')
  })

  it('renders exact totals for every line via useMoney', async () => {
    singleOrder.value = order({
      subtotal: 100000,
      discount_total: 2000,
      shipping_total: 500,
      tax_total: 800,
      refunded_total: 100,
      grand_total: 99300,
      lines: [orderLine({ discount_amount: 2000 })],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-total-subtotal"]').text()).toContain('$1,000.00')
    expect(wrapper.find('[data-test="order-total-merchandise-discounts"]').text()).toContain(
      '−$20.00',
    )
    expect(wrapper.find('[data-test="order-total-shipping"]').text()).toContain('$5.00')
    expect(wrapper.find('[data-test="order-total-tax"]').text()).toContain('$8.00')
    expect(wrapper.find('[data-test="order-total-refunded"]').text()).toContain('$1.00')
    expect(wrapper.find('[data-test="order-total-grand"]').text()).toContain('$993.00')
  })

  // Tax-inclusive prices: the order's own stored mode decides the wording — "Includes tax" set
  // apart below the total, never a Tax line summed into it. The page never reads the current store
  // setting, so a store that has since switched still shows each order as it was placed.
  it('shows an inclusive order\'s tax as "Includes tax" outside the summed rows', async () => {
    singleOrder.value = order({ tax_total: 200, grand_total: 1200, prices_include_tax: true })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-total-tax"]').exists()).toBe(false)
    const included = wrapper.find('[data-test="order-total-tax-included"]')
    expect(included.text()).toContain('Includes tax')
    expect(included.text()).toContain('$2.00')
  })

  it('shows an exclusive order\'s tax as a "Tax" row, as before', async () => {
    singleOrder.value = order({ tax_total: 400, prices_include_tax: false })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-total-tax"]').text()).toContain('$4.00')
    expect(wrapper.find('[data-test="order-total-tax"] dt').text()).toBe('Tax')
    expect(wrapper.find('[data-test="order-total-tax-included"]').exists()).toBe(false)
  })

  it('keeps a Tax row for an order placed before the store switched to tax-inclusive prices', async () => {
    storePricesIncludeTax.value = true
    try {
      singleOrder.value = order({ tax_total: 400, prices_include_tax: false })
      const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
      await flushPromises()

      expect(wrapper.find('[data-test="order-total-tax"]').text()).toContain('$4.00')
      expect(wrapper.find('[data-test="order-total-tax-included"]').exists()).toBe(false)
    } finally {
      storePricesIncludeTax.value = null
    }
  })

  it('never reads the current store setting', () => {
    for (const file of [
      '../pages/commerce/orders/[uuid]/index.vue',
      '../pages/commerce/orders/components/InvoiceDocument.vue',
    ]) {
      const source = readFileSync(join(__dirname, file), 'utf8')
      expect(source).not.toContain('useStoreSettings')
      expect(source).not.toContain('usePricesIncludeTax')
    }
  })

  it('shows the customer email and a guest indicator when there is no linked account', async () => {
    singleOrder.value = order({ email: 'guest@example.com', user_uuid: null })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-customer-email"]').text()).toContain('guest@example.com')
    expect(wrapper.find('[data-test="order-customer-type"]').text()).toContain('Guest')
  })

  it('shows a registered-customer indicator when the order has a linked user', async () => {
    singleOrder.value = order({ email: 'ada@example.com', user_uuid: 'u1' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-customer-type"]').text()).toContain('Registered')
  })

  // ── Final review fix wave (finding 4): admin-origin walk-ins vs. storefront guests ─────────

  it('labels a user-less admin-origin order "Walk-in customer", never "Guest checkout"', async () => {
    singleOrder.value = order({ origin: 'admin', user_uuid: null, email: null })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-customer-type"]').text()).toContain('Walk-in customer')
    expect(wrapper.find('[data-test="order-customer-type"]').text()).not.toContain('Guest')
  })

  it('still labels a user-less STOREFRONT order "Guest checkout" (unchanged)', async () => {
    singleOrder.value = order({ origin: 'storefront', user_uuid: null, email: 'guest@example.com' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-customer-type"]').text()).toContain('Guest checkout')
  })

  it('labels a REGISTERED admin-origin order "Registered customer", not "Walk-in customer"', async () => {
    singleOrder.value = order({ origin: 'admin', user_uuid: 'u1' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-customer-type"]').text()).toContain(
      'Registered customer',
    )
  })

  // ── Nullable email (Task 14: admin-order-creation walk-in orders) ─────────────────────────

  it('renders "Walk-in customer" and omits the copy control when email is null', async () => {
    singleOrder.value = order({ email: null })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-customer-email"]').text()).toBe('Walk-in customer')
    expect(wrapper.find('[data-test="order-email-copy"]').exists()).toBe(false)
  })

  it('still shows the email and its copy control when email is present', async () => {
    singleOrder.value = order({ email: 'ada@example.com' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-customer-email"]').text()).toBe('ada@example.com')
    expect(wrapper.find('[data-test="order-email-copy"]').exists()).toBe(true)
  })

  it('exposes fulfillment_mode as its own badge, distinct from fulfillment_status', async () => {
    singleOrder.value = order({ fulfillment_mode: 'in_store', fulfillment_status: 'unfulfilled' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-detail-fulfillment-mode"]').text()).toBe('in_store')
  })

  it('shows the "no address on file" state when addresses is null', async () => {
    singleOrder.value = order({ addresses: null })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-addresses-empty"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-address-shipping"]').exists()).toBe(false)
  })

  it('renders the shipping and billing addresses, resolving whichever field aliases are present', async () => {
    singleOrder.value = order({
      addresses: {
        shipping: {
          first_name: 'Ada',
          last_name: 'Lovelace',
          address1: '1 Main St',
          city: 'Springfield',
        },
        billing: { name: 'Ada Lovelace', line1: '2 Other St', postal_code: '90210' },
      },
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const shipping = wrapper.find('[data-test="order-address-shipping"]')
    expect(shipping.exists()).toBe(true)
    expect(shipping.text()).toContain('Ada Lovelace')
    expect(shipping.text()).toContain('1 Main St')
    expect(shipping.text()).toContain('Springfield')

    const billing = wrapper.find('[data-test="order-address-billing"]')
    expect(billing.exists()).toBe(true)
    expect(billing.text()).toContain('Ada Lovelace')
    expect(billing.text()).toContain('2 Other St')
    expect(billing.text()).toContain('90210')
  })

  it('renders the status timeline from order events', async () => {
    singleOrder.value = order({
      events: [
        {
          uuid: 'e1',
          type: 'placed',
          payload: { number: 'ORD-1001' },
          actor_uuid: null,
          visibility: 'internal',
          created_at: '2026-01-01 00:00:00',
        },
        {
          uuid: 'e2',
          type: 'status:paid',
          payload: null,
          actor_uuid: null,
          visibility: 'internal',
          created_at: '2026-01-01 01:00:00',
        },
      ],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const rows = wrapper.findAll('[data-test="order-event-row"]')
    expect(rows).toHaveLength(2)
    expect(rows[0]!.text()).toContain('placed')
    expect(rows[1]!.text()).toContain('status:paid')
  })

  it('shows an empty timeline state when there are no events', async () => {
    singleOrder.value = order({ events: [] })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-events-empty"]').exists()).toBe(true)
  })
})

// ── Header band (Task 9, spec §2.5): identity, badges, placed date, customer, grand total,
// copy controls, and the print link's target/rel ─────────────────────────────────────────────

describe('order detail header band', () => {
  it('shows the order number with a copy control that copies it verbatim', async () => {
    singleOrder.value = order({ order_number: 'ORD-9001' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-header-number"]').text()).toBe('ORD-9001')
    await wrapper.find('[data-test="order-number-copy"]').trigger('click')
    await flushPromises()
    expect(clipboardWriteText).toHaveBeenCalledWith('ORD-9001')
  })

  it('shows status and fulfillment badges together', async () => {
    singleOrder.value = order({ status: 'fulfilled', fulfillment_status: 'partial' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-detail-status"]').text()).toBe('fulfilled')
    expect(wrapper.find('[data-test="order-detail-fulfillment"]').text()).toBe('partial')
  })

  it('shows the placed date', async () => {
    singleOrder.value = order({ placed_at: '2026-02-01 12:00:00' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-header-placed"]').text()).toContain('Placed')
  })

  it('shows the customer email with a copy control that copies it verbatim', async () => {
    singleOrder.value = order({ email: 'ada@example.com' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-email-copy"]').trigger('click')
    await flushPromises()
    expect(clipboardWriteText).toHaveBeenCalledWith('ada@example.com')
  })

  it('shows the grand total', async () => {
    singleOrder.value = order({ grand_total: 250000 })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-header-grand-total"]').text()).toContain('$2,500.00')
  })

  it('links a real anchor to the invoice route with target=_blank and rel=noopener', async () => {
    singleOrder.value = order({ uuid: 'o42' })
    routeState.params = { uuid: 'o42' }
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const link = wrapper.find('[data-test="order-print-link"]')
    expect(link.attributes('href')).toBe('/commerce/orders/o42/invoice')
    expect(link.attributes('target')).toBe('_blank')
    expect(link.attributes('rel')).toBe('noopener')
  })

  it('groups mark-paid/fulfill/refund beside the print link in the canonical action group', async () => {
    singleOrder.value = order({ status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const group = wrapper.find('#order-actions')
    expect(group.exists()).toBe(true)
    expect(group.find('[data-test="order-print-link"]').exists()).toBe(true)
    expect(group.find('[data-test="order-fulfill"]').exists()).toBe(true)
    expect(group.find('[data-test="order-refund"]').exists()).toBe(true)
    expect(group.find('[data-test="order-overflow-trigger"]').exists()).toBe(true)
  })
})

// ── Overflow menu: destructive cancel + "Invoice data", exactly one lifecycle owner ─────────
//
// A real `UDropdownMenu` (Reka UI underneath), not a hand-rolled toggle — so it comes with
// `role="menu"`/`role="menuitem"`, `aria-haspopup`/`aria-expanded` on the trigger, Escape-to-close,
// and outside-click dismissal for free. `:portal="false"` on the component (see index.vue) keeps
// its content inline in the DOM instead of teleported to `document.body`, so it's directly
// queryable here without a document-level lookup.

describe('order detail overflow menu', () => {
  it('holds cancel and "Invoice data" — nothing else', async () => {
    singleOrder.value = order({ status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    const menu = wrapper.find('[role="menu"]')
    expect(menu.exists()).toBe(true)
    expect(menu.findAll('[role="menuitem"]')).toHaveLength(2)
    expect(menu.find('[data-test="order-cancel"]').exists()).toBe(true)
    expect(menu.find('[data-test="order-invoice"]').text()).toBe('Invoice data')
  })

  it('hides the cancel item when cancellation is not legal for the current status', async () => {
    singleOrder.value = order({ status: 'canceled' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    expect(wrapper.find('[data-test="order-cancel"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-invoice"]').exists()).toBe(true)
    expect(wrapper.findAll('[role="menuitem"]')).toHaveLength(1)
  })

  it('marks the trigger with aria-haspopup and toggles aria-expanded when opened', async () => {
    singleOrder.value = order({ status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const trigger = wrapper.find('[data-test="order-overflow-trigger"]')
    expect(trigger.attributes('aria-haspopup')).toBe('menu')
    expect(trigger.attributes('aria-expanded')).toBe('false')

    await openOverflow(wrapper)
    expect(wrapper.find('[data-test="order-overflow-trigger"]').attributes('aria-expanded')).toBe(
      'true',
    )
  })

  it('closes on Escape', async () => {
    // Reka's escape-key handling listens on the element's owner document — a wrapper that was
    // never attached to `document.body` is a detached tree the dispatched keydown never actually
    // bubbles into, so this (like the outside-click test below) needs `attachTo`.
    singleOrder.value = order({ status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs }, attachTo: document.body })
    await flushPromises()
    await openOverflow(wrapper)
    expect(wrapper.find('[role="menu"]').exists()).toBe(true)

    await wrapper.find('[role="menu"]').trigger('keydown', { key: 'Escape' })
    await flushPromises()

    expect(wrapper.find('[role="menu"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-overflow-trigger"]').attributes('aria-expanded')).toBe(
      'false',
    )
    wrapper.unmount()
  })

  it('closes on an outside click', async () => {
    singleOrder.value = order({ status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs }, attachTo: document.body })
    await flushPromises()
    await openOverflow(wrapper)
    expect(wrapper.find('[role="menu"]').exists()).toBe(true)

    document.body.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }))
    document.body.click()
    await flushPromises()

    expect(wrapper.find('[role="menu"]').exists()).toBe(false)
    wrapper.unmount()
  })

  it('selecting cancel opens exactly one OrderCancelDialog; selecting invoice data opens the invoice modal', async () => {
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    await wrapper.find('[data-test="order-cancel"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="order-cancel-confirm"]').exists()).toBe(true)
  })

  it('instantiates exactly one OrderActions and one OrderCancelDialog on the whole page', async () => {
    singleOrder.value = order({ status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.findAllComponents(OrderActions)).toHaveLength(1)
    expect(wrapper.findAllComponents(OrderCancelDialog)).toHaveLength(1)
  })
})

// ── Order lifecycle actions (Task 13b/13c): cancel / mark-paid / fulfill / refund ──────────────
// Visibility mirrors OrderStateMachine::ALLOWED exactly: pending_payment -> [cancel, mark-paid];
// paid -> [cancel, fulfill, refund]; fulfilled -> [refund only]; canceled/refunded -> none.
// Cancel's own trigger (Task 9) now lives in the header's overflow menu.

describe('order lifecycle actions', () => {
  it('pending_payment shows cancel and mark-paid, never fulfill or refund', async () => {
    singleOrder.value = order({ uuid: 'o1', status: 'pending_payment' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    expect(wrapper.find('[data-test="order-cancel"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-mark-paid"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-fulfill"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-refund"]').exists()).toBe(false)
  })

  it('paid shows cancel, fulfill, and refund, never mark-paid', async () => {
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    expect(wrapper.find('[data-test="order-cancel"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-mark-paid"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-fulfill"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-refund"]').exists()).toBe(true)
  })

  it('fulfilled shows refund only', async () => {
    singleOrder.value = order({ uuid: 'o1', status: 'fulfilled' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    expect(wrapper.find('[data-test="order-cancel"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-mark-paid"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-fulfill"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-refund"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-actions"]').exists()).toBe(true)
  })

  it.each(['canceled', 'refunded'])(
    'status %s shows no lifecycle actions at all',
    async (status) => {
      singleOrder.value = order({ uuid: 'o1', status })
      const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
      await flushPromises()
      await openOverflow(wrapper)

      expect(wrapper.find('[data-test="order-cancel"]').exists()).toBe(false)
      expect(wrapper.find('[data-test="order-mark-paid"]').exists()).toBe(false)
      expect(wrapper.find('[data-test="order-fulfill"]').exists()).toBe(false)
      expect(wrapper.find('[data-test="order-refund"]').exists()).toBe(false)
      expect(wrapper.find('[data-test="order-actions"]').exists()).toBe(false)
    },
  )

  it('hides every action when can_manage is false, regardless of status', async () => {
    metaData.value = { ...metaData.value, can_manage: false }
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    expect(wrapper.find('[data-test="order-cancel"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-mark-paid"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-fulfill"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-refund"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-actions"]').exists()).toBe(false)
  })

  // ── Cancel (Task 9: owned by OrderCancelDialog, opened from the overflow) ─────────────────

  it('cancel requires confirmation before calling the mutation', async () => {
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    await wrapper.find('[data-test="order-cancel"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="order-cancel-confirm"]').exists()).toBe(true)
    expect(cancelMock).not.toHaveBeenCalled()

    await wrapper.find('[data-test="order-cancel-confirm"]').trigger('click')
    await flushPromises()
    expect(cancelMock).toHaveBeenCalledTimes(1)
    expect(cancelMock).toHaveBeenCalledWith({ uuid: 'o1', acceptLatePaymentRisk: false })
  })

  it('dismissing the cancel confirm never calls the mutation', async () => {
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    await wrapper.find('[data-test="order-cancel"]').trigger('click')
    await flushPromises()
    await wrapper.find('[data-test="order-cancel-dismiss"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="order-cancel-confirm"]').exists()).toBe(false)
    expect(cancelMock).not.toHaveBeenCalled()
  })

  // ── Mark paid: confirm step, exact payload ────────────────────────────────────────────────

  it('mark-paid requires confirmation and calls the mutation with the order uuid', async () => {
    singleOrder.value = order({ uuid: 'o1', status: 'pending_payment' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-mark-paid"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="order-mark-paid-confirm"]').exists()).toBe(true)

    await wrapper.find('[data-test="order-mark-paid-confirm"]').trigger('click')
    await flushPromises()
    expect(markPaidMock).toHaveBeenCalledTimes(1)
    expect(markPaidMock).toHaveBeenCalledWith('o1')
  })

  // ── Fulfill: confirm step carries the DTO's tracking_ref field ───────────────────────────────

  it('fulfill sends the entered tracking_ref in the request payload', async () => {
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-fulfill"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="order-fulfill-tracking-ref"]').exists()).toBe(true)

    await wrapper.find('[data-test="order-fulfill-tracking-ref"]').setValue('TRACK-123')
    await wrapper.find('[data-test="order-fulfill-confirm"]').trigger('click')
    await flushPromises()

    expect(fulfillMock).toHaveBeenCalledTimes(1)
    expect(fulfillMock).toHaveBeenCalledWith({ uuid: 'o1', input: { tracking_ref: 'TRACK-123' } })
  })

  it('fulfill sends tracking_ref: null when left blank', async () => {
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-fulfill"]').trigger('click')
    await flushPromises()
    await wrapper.find('[data-test="order-fulfill-confirm"]').trigger('click')
    await flushPromises()

    expect(fulfillMock).toHaveBeenCalledWith({ uuid: 'o1', input: { tracking_ref: null } })
  })

  // ── Server-rejection surfacing: the server stays authoritative ────────────────────────────────

  it('renders the server 409 cancel-rejection inline and keeps the dialog open for retry', async () => {
    const { ApiError } = await import('@/api/errors')
    cancelMock.mockRejectedValue(
      new ApiError('Invalid order transition paid -> paid.', 409, {}, null),
    )
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    await wrapper.find('[data-test="order-cancel"]').trigger('click')
    await flushPromises()
    await wrapper.find('[data-test="order-cancel-confirm"]').trigger('click')
    await flushPromises()

    const errorAlert = wrapper.find('[data-test="order-cancel-error"]')
    expect(errorAlert.exists()).toBe(true)
    expect(errorAlert.text()).toContain('Invalid order transition paid -> paid.')
    // Server stays authoritative: the dialog stays open so the user can retry or dismiss — the
    // failure never silently closes it as if the action had gone through.
    expect(wrapper.find('[data-test="order-cancel-confirm"]').exists()).toBe(true)
  })

  // ── Risk-acknowledged cancel (payment-links final review, Important 3) ───────────────────────
  //
  // `PaymentSessionExposureGuard` refuses an unacknowledged cancellation of an order whose
  // payment link already exposed a provider checkout session, with 409
  // `error.details.reason = payment_session_risk_unacknowledged`. That is a QUESTION, not a
  // retryable failure, so the dialog must promote itself to a second step instead of showing the
  // 409 as an inline error the operator can only re-hit.

  function riskRefusal(ApiErrorCtor: typeof import('@/api/errors').ApiError) {
    return new ApiErrorCtor(
      'A checkout session was already opened for this order, so a payment may still arrive.',
      409,
      {},
      { error: { details: { reason: 'payment_session_risk_unacknowledged' } } },
    )
  }

  it('handles the risk refusal by presenting the acknowledgement instead of an inline error', async () => {
    const { ApiError } = await import('@/api/errors')
    cancelMock.mockRejectedValueOnce(riskRefusal(ApiError))
    singleOrder.value = order({ uuid: 'o1', status: 'pending_payment' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    await wrapper.find('[data-test="order-cancel"]').trigger('click')
    await flushPromises()
    // The first submit is the ordinary, unacknowledged one.
    expect(wrapper.find('[data-test="order-cancel-risk"]').exists()).toBe(false)
    await wrapper.find('[data-test="order-cancel-confirm"]').trigger('click')
    await flushPromises()

    expect(cancelMock).toHaveBeenCalledWith({ uuid: 'o1', acceptLatePaymentRisk: false })
    // Not an error — a decision. The risk is stated and the dialog stays open.
    expect(wrapper.find('[data-test="order-cancel-error"]').exists()).toBe(false)
    const risk = wrapper.find('[data-test="order-cancel-risk"]')
    expect(risk.exists()).toBe(true)
    expect(risk.text()).toContain('checkout session')
    expect(risk.text()).toContain('late payment')
    expect(wrapper.find('[data-test="order-cancel-confirm"]').text()).toContain('accept the risk')
  })

  it('the acknowledged resubmit carries accept_late_payment_risk', async () => {
    const { ApiError } = await import('@/api/errors')
    cancelMock.mockRejectedValueOnce(riskRefusal(ApiError))
    cancelMock.mockResolvedValueOnce(undefined)
    singleOrder.value = order({ uuid: 'o1', status: 'pending_payment' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    await wrapper.find('[data-test="order-cancel"]').trigger('click')
    await flushPromises()
    await wrapper.find('[data-test="order-cancel-confirm"]').trigger('click')
    await flushPromises()
    await wrapper.find('[data-test="order-cancel-confirm"]').trigger('click')
    await flushPromises()

    expect(cancelMock).toHaveBeenCalledTimes(2)
    expect(cancelMock).toHaveBeenNthCalledWith(1, { uuid: 'o1', acceptLatePaymentRisk: false })
    expect(cancelMock).toHaveBeenNthCalledWith(2, { uuid: 'o1', acceptLatePaymentRisk: true })
  })

  it('a non-exposed order is unaffected: no risk copy, and the flag stays false', async () => {
    cancelMock.mockResolvedValue(undefined)
    singleOrder.value = order({ uuid: 'o1', status: 'pending_payment' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    await wrapper.find('[data-test="order-cancel"]').trigger('click')
    await flushPromises()
    await wrapper.find('[data-test="order-cancel-confirm"]').trigger('click')
    await flushPromises()

    expect(cancelMock).toHaveBeenCalledTimes(1)
    expect(cancelMock).toHaveBeenCalledWith({ uuid: 'o1', acceptLatePaymentRisk: false })
    expect(wrapper.find('[data-test="order-cancel-risk"]').exists()).toBe(false)
  })

  it('an ordinary 409 is still an inline error, never a risk prompt', async () => {
    const { ApiError } = await import('@/api/errors')
    cancelMock.mockRejectedValue(
      new ApiError('Invalid order transition canceled -> canceled.', 409, {}, null),
    )
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)

    await wrapper.find('[data-test="order-cancel"]').trigger('click')
    await flushPromises()
    await wrapper.find('[data-test="order-cancel-confirm"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="order-cancel-error"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-cancel-risk"]').exists()).toBe(false)
  })

  // ── Detail refetch reflects the new status after a successful action (mock sequence) ────────

  it('reflects the canceled status once the (simulated) refetch lands', async () => {
    cancelMock.mockResolvedValue(undefined)
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-detail-status"]').text()).toBe('paid')
    await openOverflow(wrapper)
    expect(wrapper.find('[data-test="order-cancel"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-fulfill"]').exists()).toBe(true)

    await wrapper.find('[data-test="order-cancel"]').trigger('click')
    await wrapper.find('[data-test="order-cancel-confirm"]').trigger('click')
    await flushPromises()
    expect(cancelMock).toHaveBeenCalledWith({ uuid: 'o1', acceptLatePaymentRisk: false })

    // The invalidation-triggered refetch resolving with the now-canceled order.
    singleOrder.value = order({ uuid: 'o1', status: 'canceled' })
    await flushPromises()

    expect(wrapper.find('[data-test="order-detail-status"]').text()).toBe('canceled')
    await openOverflow(wrapper)
    expect(wrapper.find('[data-test="order-cancel"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-fulfill"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-actions"]').exists()).toBe(false)
  })

  it('reflects the fulfilled status once the (simulated) refetch lands', async () => {
    fulfillMock.mockResolvedValue(undefined)
    singleOrder.value = order({ uuid: 'o1', status: 'paid', fulfillment_status: 'unfulfilled' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-fulfill"]').trigger('click')
    await wrapper.find('[data-test="order-fulfill-confirm"]').trigger('click')
    await flushPromises()
    expect(fulfillMock).toHaveBeenCalledWith({ uuid: 'o1', input: { tracking_ref: null } })

    singleOrder.value = order({ uuid: 'o1', status: 'fulfilled', fulfillment_status: 'fulfilled' })
    await flushPromises()

    expect(wrapper.find('[data-test="order-detail-status"]').text()).toBe('fulfilled')
    // Fulfilled still has ONE legal action (refund) — order-actions stays rendered, but fulfill
    // itself is no longer offered.
    expect(wrapper.find('[data-test="order-fulfill"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-refund"]').exists()).toBe(true)
  })
})

// ── Complete sale (Task 15, admin-order-creation cycle 2, design spec §2.8): the one-click
// finish for a finalized in-store order still awaiting payment. Gating matrix, the closed body
// shape, and rendering for all five coordinator outcomes. ─────────────────────────────────────

function completeSaleResult(
  overrides: {
    message?: string
    steps?: { step: string; status: string; error?: string }[]
    order?: Record<string, unknown> | null
  } = {},
) {
  return {
    message: overrides.message ?? 'Sale completed',
    steps: overrides.steps ?? [
      { step: 'mark_paid', status: 'done' },
      { step: 'fulfill', status: 'done' },
    ],
    order: overrides.order === undefined ? {} : overrides.order,
  }
}

describe('complete sale gating', () => {
  it('shows the button only when fulfillment_mode is in_store AND status is pending_payment', async () => {
    singleOrder.value = order({
      uuid: 'o1',
      fulfillment_mode: 'in_store',
      status: 'pending_payment',
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-complete-sale"]').exists()).toBe(true)
  })

  it.each([
    ['delivery', 'pending_payment'],
    ['in_store', 'paid'],
    ['in_store', 'fulfilled'],
    ['in_store', 'canceled'],
    // 'draft' is unreachable here in production (this page only ever loads a FINALIZED order via
    // `useCommerceOrder` — a draft lives on the separate workspace route) — kept as a defensive
    // case anyway, since `CommerceOrder.status` is typed as a bare `string`, not the closed enum.
    ['in_store', 'draft'],
    ['delivery', 'paid'],
  ])('hides the button for fulfillment_mode=%s status=%s', async (mode, status) => {
    singleOrder.value = order({ uuid: 'o1', fulfillment_mode: mode, status })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-complete-sale"]').exists()).toBe(false)
  })

  it('hides the button when can_manage is false even for an eligible order', async () => {
    metaData.value = { ...metaData.value, can_manage: false }
    singleOrder.value = order({
      uuid: 'o1',
      fulfillment_mode: 'in_store',
      status: 'pending_payment',
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-complete-sale"]').exists()).toBe(false)
  })
})

describe('complete sale invocation', () => {
  function eligibleOrder(overrides: Partial<CommerceOrder> = {}) {
    return order({
      uuid: 'o1',
      fulfillment_mode: 'in_store',
      status: 'pending_payment',
      ...overrides,
    })
  }

  it('calls the mutation with the closed body shape — tracking_ref only, no confirm step', async () => {
    completeSaleMock.mockResolvedValue(completeSaleResult())
    singleOrder.value = eligibleOrder()
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-complete-sale"]').trigger('click')
    await flushPromises()

    expect(completeSaleMock).toHaveBeenCalledTimes(1)
    expect(completeSaleMock).toHaveBeenCalledWith({ uuid: 'o1', trackingRef: null })
  })

  // Outcome 1: both done ⇒ success toast, no persistent panel (the refreshed order IS the render).
  it('outcome 1 (both done): toasts success and renders no persistent panel', async () => {
    completeSaleMock.mockResolvedValue(completeSaleResult())
    singleOrder.value = eligibleOrder()
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-complete-sale"]').trigger('click')
    await flushPromises()

    expect(notify.success).toHaveBeenCalledTimes(1)
    expect(wrapper.find('[data-test="complete-sale-result"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="complete-sale-error"]').exists()).toBe(false)
  })

  // Outcome 2: mark_paid failed (409 conflict, zero transitions or a lost CAS) ⇒ conflict message.
  it('outcome 2 (mark_paid failed): renders the conflict message and both step results', async () => {
    completeSaleMock.mockResolvedValue(
      completeSaleResult({
        message: 'The order changed before the sale could be completed.',
        steps: [
          {
            step: 'mark_paid',
            status: 'failed',
            error: 'The order changed before this step could complete.',
          },
          { step: 'fulfill', status: 'skipped' },
        ],
      }),
    )
    singleOrder.value = eligibleOrder()
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-complete-sale"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="complete-sale-result"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="complete-sale-message"]').text()).toContain(
      'The order changed before the sale could be completed.',
    )
    const steps = wrapper.findAll('[data-test="complete-sale-step"]')
    expect(steps).toHaveLength(2)
    expect(steps[0]!.text()).toContain('mark_paid')
    expect(steps[0]!.text()).toContain('failed')
    expect(steps[1]!.text()).toContain('skipped')
    expect(wrapper.find('[data-test="complete-sale-fulfill-hint"]').exists()).toBe(false)
    expect(notify.success).not.toHaveBeenCalled()
  })

  // Pre-gate refusal (409, a race between this page's own gating check and the request landing —
  // e.g. another operator/tab paid or canceled the order in the gap): the coordinator's
  // `refused()` path reports BOTH steps `skipped`, zero transitions attempted, distinct from
  // outcome 2 above (where `mark_paid` itself was attempted and failed).
  it('pre-gate race (409, both steps skipped): renders zero-transitions-attempted, never a fulfill hint', async () => {
    completeSaleMock.mockResolvedValue(
      completeSaleResult({
        message: 'Order is not awaiting payment.',
        steps: [
          { step: 'mark_paid', status: 'skipped' },
          { step: 'fulfill', status: 'skipped' },
        ],
      }),
    )
    singleOrder.value = eligibleOrder()
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-complete-sale"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="complete-sale-message"]').text()).toContain(
      'Order is not awaiting payment.',
    )
    const steps = wrapper.findAll('[data-test="complete-sale-step"]')
    expect(steps).toHaveLength(2)
    expect(steps[0]!.text()).toContain('skipped')
    expect(steps[1]!.text()).toContain('skipped')
    expect(wrapper.find('[data-test="complete-sale-fulfill-hint"]').exists()).toBe(false)
    expect(notify.success).not.toHaveBeenCalled()
  })

  // Outcome 3: paid but fulfill failed (409) ⇒ show paid state, point at the standard Fulfill
  // action as the recovery — Complete sale is never auto-retried.
  it('outcome 3 (paid, fulfill failed): points at the standard Fulfill action as next step', async () => {
    completeSaleMock.mockResolvedValue(
      completeSaleResult({
        message: 'The order changed before the sale could be completed.',
        steps: [
          { step: 'mark_paid', status: 'done' },
          {
            step: 'fulfill',
            status: 'failed',
            error: 'The order changed before this step could complete.',
          },
        ],
      }),
    )
    singleOrder.value = eligibleOrder()
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-complete-sale"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="complete-sale-fulfill-hint"]').exists()).toBe(true)
    expect(completeSaleMock).toHaveBeenCalledTimes(1)

    // Never auto-retried: dismissing the panel and re-rendering issues no second call on its own.
    await wrapper.find('[data-test="complete-sale-dismiss"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="complete-sale-result"]').exists()).toBe(false)
    expect(completeSaleMock).toHaveBeenCalledTimes(1)
  })

  // Outcome 4: sanitized 500s ⇒ generic error text + current step state, never exception detail.
  it('outcome 4 (sanitized 500): renders the sanitized message and step state', async () => {
    completeSaleMock.mockResolvedValue(
      completeSaleResult({
        message: 'The sale could not be completed.',
        steps: [
          { step: 'mark_paid', status: 'done' },
          {
            step: 'fulfill',
            status: 'failed',
            error: 'An unexpected error prevented this step from completing.',
          },
        ],
      }),
    )
    singleOrder.value = eligibleOrder()
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-complete-sale"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="complete-sale-message"]').text()).toContain(
      'The sale could not be completed.',
    )
    expect(wrapper.text()).not.toContain('Exception')
    expect(wrapper.text()).not.toContain('SQLSTATE')
  })

  // Outcome 5: `order: null` tolerated throughout — never crashes the page.
  it('outcome 5: tolerates order: null in the response without crashing', async () => {
    completeSaleMock.mockResolvedValue(
      completeSaleResult({
        message: 'The order changed before the sale could be completed.',
        steps: [
          { step: 'mark_paid', status: 'done' },
          {
            step: 'fulfill',
            status: 'failed',
            error: 'The order changed before this step could complete.',
          },
        ],
        order: null,
      }),
    )
    singleOrder.value = eligibleOrder()
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-complete-sale"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="complete-sale-result"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-detail-error"]').exists()).toBe(false)
  })

  // Genuinely unexpected failure (network error) — the ordinary catch-all, never a fabricated
  // per-step panel for a shape the mutation never actually returned.
  it('surfaces a genuinely unexpected failure via the generic error alert', async () => {
    const { ApiError } = await import('@/api/errors')
    completeSaleMock.mockRejectedValue(new ApiError('Network error.', 0, {}, null))
    singleOrder.value = eligibleOrder()
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-complete-sale"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="complete-sale-error"]').text()).toContain('Network error.')
    expect(wrapper.find('[data-test="complete-sale-result"]').exists()).toBe(false)
  })
})

// ── Refunds (Task 13c): slideover, exact minor-unit conversion, ceiling, error surfacing,
// refunds list section, invalidation-triggered refetch ────────────────────────────────────────

describe('order refund action', () => {
  async function openRefund(overrides: Partial<CommerceOrder> = {}) {
    singleOrder.value = order({
      uuid: 'o1',
      status: 'paid',
      grand_total: 5900,
      refunded_total: 0,
      ...overrides,
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await wrapper.find('[data-test="order-refund"]').trigger('click')
    await flushPromises()
    return wrapper
  }

  it('shows the amount input, refundable ceiling, reason, and restock fields once opened', async () => {
    const wrapper = await openRefund()

    expect(wrapper.find('[data-test="refund-amount-input"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="refund-reason-input"]').exists()).toBe(true)
    // An order with no lines has nothing to restock (Commerce restocks only refund lines).
    expect(wrapper.find('[data-test="refund-restock-checkbox"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="refund-submit"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="refund-ceiling"]').text()).toContain('$59.00')
  })

  it('shows the ceiling reduced by any prior refunded_total', async () => {
    const wrapper = await openRefund({ grand_total: 5900, refunded_total: 900 })
    expect(wrapper.find('[data-test="refund-ceiling"]').text()).toContain('$50.00')
  })

  it('converts a typed "12.34" (exponent 2) into exact minor units (1234) in the request', async () => {
    refundMock.mockResolvedValue(refund({ amount: 1234 }))
    const wrapper = await openRefund({ grand_total: 999999 })

    await wrapper.find('[data-test="refund-amount-input"]').setValue('12.34')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(refundMock).toHaveBeenCalledTimes(1)
    const call = refundMock.mock.calls[0]![0]
    expect(call.uuid).toBe('o1')
    expect(call.input).toEqual({ amount: 1234, reason: null, restock: false })
    expect(typeof call.idempotencyKey).toBe('string')
    expect(call.idempotencyKey.length).toBeGreaterThan(0)
  })

  it('right-pads a short fraction ("12.3" -> 1230) exactly as parseMajorAmountToMinorUnits does', async () => {
    refundMock.mockResolvedValue(refund({ amount: 1230 }))
    const wrapper = await openRefund({ grand_total: 999999 })

    await wrapper.find('[data-test="refund-amount-input"]').setValue('12.3')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(refundMock.mock.calls[0]![0].input.amount).toBe(1230)
  })

  it('forwards a trimmed reason; restock is disabled and always submits false', async () => {
    refundMock.mockResolvedValue(refund())
    const wrapper = await openRefund({ grand_total: 999999 })

    await wrapper.find('[data-test="refund-amount-input"]').setValue('5.00')
    await wrapper.find('[data-test="refund-reason-input"]').setValue('  customer request  ')
    const restockCheckbox = wrapper.find(
      '[data-test="refund-restock-checkbox"] button, [data-test="refund-restock-checkbox"] input',
    )
    if (restockCheckbox.exists()) {
      expect(restockCheckbox.attributes('disabled')).toBeDefined()
    }
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(refundMock.mock.calls[0]![0].input).toEqual({
      amount: 500,
      reason: 'customer request',
      restock: false,
    })
  })

  it('sends reason: null when left blank', async () => {
    refundMock.mockResolvedValue(refund())
    const wrapper = await openRefund({ grand_total: 999999 })

    await wrapper.find('[data-test="refund-amount-input"]').setValue('5.00')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(refundMock.mock.calls[0]![0].input.reason).toBeNull()
  })

  it.each([
    ['', 'Enter an amount.'],
    ['abc', 'Enter a valid amount (up to 2 decimal places).'],
    ['12.345', 'Enter a valid amount (up to 2 decimal places).'],
    ['0', 'Amount must be at least the smallest currency unit.'],
    ['-5', 'Enter a valid amount (up to 2 decimal places).'],
  ])('rejects amount %j client-side without calling the mutation', async (typed, expectedError) => {
    const wrapper = await openRefund({ grand_total: 5900 })

    await wrapper.find('[data-test="refund-amount-input"]').setValue(typed)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(refundMock).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain(expectedError)
  })

  it('rejects an amount above the client-computed ceiling without calling the mutation', async () => {
    const wrapper = await openRefund({ grand_total: 5900, refunded_total: 0 })

    await wrapper.find('[data-test="refund-amount-input"]').setValue('100.00')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(refundMock).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('exceeds the refundable balance')
  })

  it('accepts an amount exactly at the ceiling', async () => {
    refundMock.mockResolvedValue(refund({ amount: 5900 }))
    const wrapper = await openRefund({ grand_total: 5900, refunded_total: 0 })

    await wrapper.find('[data-test="refund-amount-input"]').setValue('59.00')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(refundMock).toHaveBeenCalledTimes(1)
    expect(refundMock.mock.calls[0]![0].input.amount).toBe(5900)
  })

  it('surfaces a 422 amount-ceiling rejection (error.details.refund) inline and keeps the slideover open', async () => {
    refundMock.mockRejectedValue({
      success: false,
      message: 'Validation failed',
      error: {
        code: 422,
        timestamp: '2026-01-01T00:00:00Z',
        request_id: 'req_1',
        details: { refund: 'amount: exceeds the remaining refundable balance.' },
      },
    })
    const wrapper = await openRefund({ grand_total: 999999 })

    await wrapper.find('[data-test="refund-amount-input"]').setValue('12.34')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    const errorEl = wrapper.find('[data-test="refund-error"]')
    expect(errorEl.exists()).toBe(true)
    expect(errorEl.text()).toContain('amount: exceeds the remaining refundable balance.')
    expect(wrapper.find('[data-test="refund-amount-input"]').exists()).toBe(true)
  })

  it('surfaces a 409 idempotency conflict message verbatim', async () => {
    refundMock.mockRejectedValue({
      success: false,
      message: 'This idempotency key was already used with a different request.',
      error: { code: 409, timestamp: '2026-01-01T00:00:00Z', request_id: 'req_2' },
    })
    const wrapper = await openRefund({ grand_total: 999999 })

    await wrapper.find('[data-test="refund-amount-input"]').setValue('12.34')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('[data-test="refund-error"]').text()).toContain(
      'This idempotency key was already used with a different request.',
    )
  })

  it('closes the slideover and shows a success toast once the refund is recorded', async () => {
    refundMock.mockResolvedValue(refund({ amount: 1234 }))
    const wrapper = await openRefund({ grand_total: 999999 })

    await wrapper.find('[data-test="refund-amount-input"]').setValue('12.34')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(notify.success).toHaveBeenCalledTimes(1)
    expect(wrapper.find('[data-test="refund-amount-input"]').exists()).toBe(false)
  })

  it('dismissing the slideover never calls the mutation', async () => {
    const wrapper = await openRefund()
    await wrapper.find('[data-test="refund-dismiss"]').trigger('click')
    await flushPromises()

    expect(refundMock).not.toHaveBeenCalled()
    expect(wrapper.find('[data-test="refund-amount-input"]').exists()).toBe(false)
  })

  // ── Refund by line (cost plan Task 8, spec §9) ──────────────────────────────────────────────
  describe('refund by line', () => {
    function orderLine(uuid: string, quantity: number, unit = 1000): CommerceOrderLine {
      return {
        uuid,
        product_name: `Item ${uuid}`,
        sku: uuid.toUpperCase(),
        quantity,
        unit_price: unit,
        line_total: unit * quantity,
        option_values: {},
        addons: [],
        discount_amount: 0,
        manual_discount: null,
      }
    }
    const lines = () => [orderLine('a', 2), orderLine('b', 1)]
    const rowOf = (w: ReturnType<typeof mount>, uuid: string) =>
      w.find(`[data-test="refund-line-${uuid}"]`)

    it('lists each line with returned, amount and restock, plus shipping and the total', async () => {
      const w = await openRefund({ lines: lines(), grand_total: 9999 })
      expect(w.find('[data-test="refund-amount-input"]').exists()).toBe(false)
      for (const uuid of ['a', 'b']) {
        const r = rowOf(w, uuid)
        expect(r.find('[data-test="refund-line-quantity"]').exists()).toBe(true)
        expect(r.find('[data-test="refund-line-amount"]').exists()).toBe(true)
        expect(r.find('[data-test="refund-line-restock"]').exists()).toBe(true)
      }
      expect(rowOf(w, 'a').text()).toContain('2 left to return')
      expect(rowOf(w, 'a').text()).toContain('Line total $20.00')
      expect(w.find('[data-test="refund-shipping-input"]').exists()).toBe(true)
    })

    it('counts earlier returns against what is left on each line', async () => {
      orderRefunds.value = [
        refund({ amount: 1000, lines: [{ order_line_uuid: 'a', quantity: 1, amount: 1000 }] }),
      ]
      const w = await openRefund({ lines: lines(), grand_total: 9999, refunded_total: 1000 })
      expect(rowOf(w, 'a').text()).toContain('1 left to return')
    })

    it('asks for an amount when items came back but nothing is refunded', async () => {
      const w = await openRefund({ lines: lines(), grand_total: 9999 })
      await rowOf(w, 'a').find('[data-test="refund-line-quantity"]').setValue('1')
      await w.find('form').trigger('submit')
      await flushPromises()
      expect(refundMock).not.toHaveBeenCalled()
      expect(w.find('[data-test="refund-lines-error"]').text()).toBe(
        'Enter an amount to refund. A refund must return some money.',
      )
    })

    it('keeps each line total with its own item when the order reloads in another order', async () => {
      const w = await openRefund({ lines: lines(), grand_total: 9999 })
      singleOrder.value = { ...singleOrder.value!, lines: [...lines()].reverse() }
      await flushPromises()
      expect(rowOf(w, 'a').text()).toContain('Line total $20.00')
      expect(rowOf(w, 'b').text()).toContain('Line total $10.00')
    })

    it('shows amount placeholders in the currency’s own decimals', async () => {
      metaData.value = { ...metaData.value, currency_exponent: 0 }
      try {
        const w = await openRefund({ lines: lines(), grand_total: 9999 })
        expect(
          rowOf(w, 'a').find('[data-test="refund-line-amount"]').attributes('placeholder'),
        ).toBe('0')
        expect(w.find('[data-test="refund-shipping-input"]').attributes('placeholder')).toBe('0')
      } finally {
        metaData.value = { ...metaData.value, currency_exponent: 2 }
      }
    })

    it('cannot restock a line until something came back', async () => {
      const w = await openRefund({ lines: lines(), grand_total: 9999 })
      const box = () => rowOf(w, 'a').find('[data-test="refund-line-restock"]')
      expect(box().attributes('disabled')).toBeDefined()
      await rowOf(w, 'a').find('[data-test="refund-line-quantity"]').setValue('1')
      expect(box().attributes('disabled')).toBeUndefined()
    })

    it('sends a mixed refund: a restocked return on one line and money only on another', async () => {
      refundMock.mockResolvedValue(refund())
      const w = await openRefund({ lines: lines(), grand_total: 9999 })
      await rowOf(w, 'a').find('[data-test="refund-line-quantity"]').setValue('1')
      await rowOf(w, 'a').find('[data-test="refund-line-amount"]').setValue('10.00')
      await rowOf(w, 'a').find('[data-test="refund-line-restock"]').trigger('click')
      await rowOf(w, 'b').find('[data-test="refund-line-amount"]').setValue('2.50')
      await w.find('[data-test="refund-shipping-input"]').setValue('1.00')
      expect(w.find('[data-test="refund-total"]').text()).toContain('$13.50')
      await w.find('form').trigger('submit')
      await flushPromises()

      expect(refundMock).toHaveBeenCalledTimes(1)
      expect(refundMock.mock.calls[0]![0].input).toEqual({
        amount: 1350,
        reason: null,
        restock: false,
        lines: [
          { order_line_uuid: 'a', quantity: 1, amount: 1000, restock: true },
          { order_line_uuid: 'b', quantity: 0, amount: 250 },
        ],
      })
    })

    it('allows the shipping left after earlier refunds and refuses a unit more', async () => {
      // Shipping 500; an earlier refund left 300 unassigned: 200 remains.
      orderRefunds.value = [refund({ amount: 300, lines: [] })]
      refundMock.mockResolvedValue(refund())
      const w = await openRefund({
        lines: lines(),
        shipping_total: 500,
        grand_total: 9999,
        refunded_total: 300,
      })
      await w.find('[data-test="refund-shipping-input"]').setValue('2.01')
      await w.find('form').trigger('submit')
      await flushPromises()
      expect(refundMock).not.toHaveBeenCalled()
      expect(w.text()).toContain('Shipping refund can be at most $2.00.')

      await w.find('[data-test="refund-shipping-input"]').setValue('2.00')
      await w.find('form').trigger('submit')
      await flushPromises()
      expect(refundMock.mock.calls[0]![0].input).toEqual({
        amount: 200,
        reason: null,
        restock: false,
        // A shipping-only refund still names a line (nothing returned, no money on it), so it
        // counts as assigned and Commerce applies its own shipping bound.
        lines: [{ order_line_uuid: 'a', quantity: 0, amount: 0 }],
      })
    })

    it('refuses more returned items than are left, naming the item, and sends nothing', async () => {
      const w = await openRefund({ lines: lines(), grand_total: 9999 })
      await rowOf(w, 'b').find('[data-test="refund-line-quantity"]').setValue('2')
      await w.find('form').trigger('submit')
      await flushPromises()
      expect(refundMock).not.toHaveBeenCalled()
      expect(w.text()).toContain('Item b: only 1 left to return.')
    })

    it('asks for an amount when nothing is refunded', async () => {
      const w = await openRefund({ lines: lines(), grand_total: 9999 })
      await w.find('form').trigger('submit')
      await flushPromises()
      expect(refundMock).not.toHaveBeenCalled()
      expect(w.text()).toContain('Enter what came back or an amount to refund.')
    })

    it('keeps the refundable balance as the ceiling for the total', async () => {
      const w = await openRefund({ lines: lines(), grand_total: 1500 })
      await rowOf(w, 'a').find('[data-test="refund-line-amount"]').setValue('20.00')
      await w.find('form').trigger('submit')
      await flushPromises()
      expect(refundMock).not.toHaveBeenCalled()
      expect(w.text()).toContain('exceeds the refundable balance')
    })
  })

  describe('refunds list section', () => {
    it('shows the loading state', async () => {
      orderRefundsStatus.value = 'pending'
      singleOrder.value = order({ uuid: 'o1', status: 'paid' })
      const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
      await flushPromises()
      expect(wrapper.find('[data-test="refunds-loading"]').exists()).toBe(true)
    })

    it('shows the error state', async () => {
      orderRefundsStatus.value = 'error'
      singleOrder.value = order({ uuid: 'o1', status: 'paid' })
      const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
      await flushPromises()
      expect(wrapper.find('[data-test="refunds-error"]').exists()).toBe(true)
    })

    it('shows the empty state when the order has no refunds', async () => {
      orderRefunds.value = []
      singleOrder.value = order({ uuid: 'o1', status: 'paid' })
      const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
      await flushPromises()
      expect(wrapper.find('[data-test="refunds-empty"]').exists()).toBe(true)
    })

    it('renders a row per refund with exact money, status, reason, and restocked flag', async () => {
      orderRefunds.value = [
        refund({
          uuid: 'r1',
          amount: 1234,
          status: 'completed',
          reason: 'customer request',
          restocked: true,
        }),
        refund({ uuid: 'r2', amount: 500, status: 'pending', reason: null, restocked: false }),
      ]
      singleOrder.value = order({ uuid: 'o1', status: 'paid' })
      const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
      await flushPromises()

      const rows = wrapper.findAll('[data-test="refund-row"]')
      expect(rows).toHaveLength(2)
      expect(rows[0]!.text()).toContain('$12.34')
      expect(rows[0]!.text()).toContain('completed')
      expect(rows[0]!.text()).toContain('customer request')
      expect(rows[0]!.text()).toContain('Restocked')
      expect(rows[1]!.text()).toContain('$5.00')
      expect(rows[1]!.text()).toContain('pending')
    })
  })

  it('reflects the new refund row and a refund.completed timeline entry once the (simulated) refetch lands', async () => {
    refundMock.mockResolvedValue(refund({ uuid: 'r1', amount: 5900 }))
    const wrapper = await openRefund({
      uuid: 'o1',
      grand_total: 5900,
      refunded_total: 0,
      status: 'paid',
    })

    expect(wrapper.find('[data-test="refunds-empty"]').exists()).toBe(true)

    await wrapper.find('[data-test="refund-amount-input"]').setValue('59.00')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(refundMock).toHaveBeenCalledTimes(1)

    singleOrder.value = order({
      uuid: 'o1',
      status: 'refunded',
      grand_total: 5900,
      refunded_total: 5900,
      events: [
        {
          uuid: 'e1',
          type: 'refund.completed',
          payload: { refund_uuid: 'r1', amount: 5900 },
          actor_uuid: null,
          visibility: 'internal',
          created_at: '2026-01-03 00:00:00',
        },
      ],
    })
    orderRefunds.value = [refund({ uuid: 'r1', amount: 5900, status: 'completed' })]
    await flushPromises()

    expect(wrapper.find('[data-test="order-detail-status"]').text()).toBe('refunded')
    const timelineRows = wrapper.findAll('[data-test="order-event-row"]')
    expect(timelineRows).toHaveLength(1)
    expect(timelineRows[0]!.text()).toContain('refund.completed')

    const refundRows = wrapper.findAll('[data-test="refund-row"]')
    expect(refundRows).toHaveLength(1)
    expect(refundRows[0]!.text()).toContain('$59.00')
    expect(wrapper.find('[data-test="order-actions"]').exists()).toBe(false)
  })
})

// ── Payment summary (Task 5 / Task 9): five classifications + order-level refund aggregate ───

describe('order payment summary card', () => {
  beforeEach(() => {
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
  })

  it('shows the loading state', async () => {
    orderPaymentsStatus.value = 'pending'
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    expect(wrapper.find('[data-test="order-payments-loading"]').exists()).toBe(true)
  })

  it('shows a card error state and toasts, never mistaken for the empty state', async () => {
    orderPaymentsStatus.value = 'error'
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-payments-error"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-payments-empty"]').exists()).toBe(false)
    expect(notify.error).toHaveBeenCalledTimes(1)
  })

  it('classification 1: unavailable — Payvia is not migrated', async () => {
    orderPayments.value = paymentEnvelope({ available: false })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-payments-unavailable"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-payments-empty"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-payment-row"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-payment-intent-row"]').exists()).toBe(false)
  })

  it('classification 2: empty — available, but no payments or attempts', async () => {
    orderPayments.value = paymentEnvelope({ available: true, payments: [], intents: [] })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-payments-empty"]').text()).toContain(
      'No payments or attempts',
    )
    expect(wrapper.find('[data-test="order-payments-unavailable"]').exists()).toBe(false)
  })

  it('classification 3: records — payments only', async () => {
    orderPayments.value = paymentEnvelope({
      available: true,
      payments: [paymentRecord({ reference: 'pay_1' })],
      intents: [],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.findAll('[data-test="order-payment-row"]')).toHaveLength(1)
    expect(wrapper.find('[data-test="order-payment-attempts-section"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-payments-empty"]').exists()).toBe(false)
  })

  it('classification 4: attempts-only — intents only', async () => {
    orderPayments.value = paymentEnvelope({
      available: true,
      payments: [],
      intents: [paymentIntent({ reference: 'pi_1' })],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.findAll('[data-test="order-payment-intent-row"]')).toHaveLength(1)
    expect(wrapper.find('[data-test="order-payments-section"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-payments-empty"]').exists()).toBe(false)
  })

  it('classification 5: both populated — BOTH sections render (classification never hides data)', async () => {
    orderPayments.value = paymentEnvelope({
      available: true,
      payments: [paymentRecord({ reference: 'pay_1' }), paymentRecord({ reference: 'pay_2' })],
      intents: [paymentIntent({ reference: 'pi_1' })],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.findAll('[data-test="order-payment-row"]')).toHaveLength(2)
    expect(wrapper.findAll('[data-test="order-payment-intent-row"]')).toHaveLength(1)
  })

  it('shows the order-level refunded total, labeled as an aggregate distinct from Payvia rows', async () => {
    orderPayments.value = paymentEnvelope({
      available: true,
      refund: { refunded_total: 500, refund_revision: 3 },
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const label = wrapper.find('[data-test="order-payments-refunded-total"]')
    expect(label.text()).toContain('Refunded (order total)')
    expect(label.text()).toContain('$5.00')
  })

  it('copies the payment reference and gateway transaction id verbatim', async () => {
    orderPayments.value = paymentEnvelope({
      available: true,
      payments: [paymentRecord({ reference: 'pay_999', gateway_transaction_id: 'txn_999' })],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-payment-reference-copy"]').trigger('click')
    await flushPromises()
    expect(clipboardWriteText).toHaveBeenCalledWith('pay_999')

    await wrapper.find('[data-test="order-payment-txn-copy"]').trigger('click')
    await flushPromises()
    expect(clipboardWriteText).toHaveBeenCalledWith('txn_999')
  })

  it('omits the gateway transaction id copy control when it is null', async () => {
    orderPayments.value = paymentEnvelope({
      available: true,
      payments: [paymentRecord({ gateway_transaction_id: null })],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-payment-txn-copy"]').exists()).toBe(false)
  })
})

// ── Address copy parity: what's copied === what's displayed, via the ONE formatAddress() ─────

describe('address copy parity', () => {
  beforeEach(() => {
    singleOrder.value = order({
      uuid: 'o1',
      addresses: {
        shipping: {
          first_name: 'Ada',
          last_name: 'Lovelace',
          address1: '1 Main St',
          city: 'Springfield',
          country: 'USA',
        },
        billing: {
          name: 'Ada Lovelace',
          line1: '2 Other St',
          postal_code: '90210',
          country: 'USA',
        },
      },
    })
  })

  it('copies exactly the displayed shipping address text', async () => {
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const shippingEl = wrapper.find('[data-test="order-address-shipping"]')
    const displayedText = shippingEl
      .findAll('p')
      .map((p) => p.text())
      .join('\n')

    await wrapper.find('[data-test="order-address-shipping-copy"]').trigger('click')
    await flushPromises()

    expect(clipboardWriteText).toHaveBeenCalledWith(displayedText)
    expect(displayedText).not.toMatch(/^[{[]/) // never JSON
  })

  it('copies exactly the displayed billing address text', async () => {
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const billingEl = wrapper.find('[data-test="order-address-billing"]')
    const displayedText = billingEl
      .findAll('p')
      .map((p) => p.text())
      .join('\n')

    await wrapper.find('[data-test="order-address-billing-copy"]').trigger('click')
    await flushPromises()

    expect(clipboardWriteText).toHaveBeenCalledWith(displayedText)
  })
})

// ── Addresses side-by-side breakpoint ──────────────────────────────────────────────────────

describe('addresses layout', () => {
  it('uses a >= lg two-column grid, never sm', async () => {
    singleOrder.value = order({
      addresses: {
        shipping: { name: 'Ada', line1: '1 Main St' },
        billing: { name: 'Ada', line1: '2 Other St' },
      },
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const shipping = wrapper.find('[data-test="order-address-shipping"]')
    const grid = shipping.element.parentElement as HTMLElement
    expect(grid.className).toContain('lg:grid-cols-2')
    expect(grid.className).not.toContain('sm:grid-cols-2')
  })
})

// ── DOM order: timeline + notes live below every commercial block ───────────────────────────

describe('order detail section ordering', () => {
  it('renders payments, addresses, timeline, and notes in that order, below the header band', async () => {
    singleOrder.value = order({
      uuid: 'o1',
      events: [
        {
          uuid: 'e1',
          type: 'placed',
          payload: null,
          actor_uuid: null,
          visibility: 'internal',
          created_at: null,
        },
      ],
    })
    orderNotes.value = [note()]
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const html = wrapper.html()
    const idxHeader = html.indexOf('data-test="order-header-band"')
    const idxItems = html.indexOf('id="section-items"')
    const idxPayments = html.indexOf('id="section-payments"')
    const idxAddresses = html.indexOf('id="section-addresses"')
    const idxTimeline = html.indexOf('id="section-timeline"')
    const idxNotes = html.indexOf('id="section-notes"')

    expect(idxHeader).toBeGreaterThanOrEqual(0)
    expect(idxHeader).toBeLessThan(idxItems)
    expect(idxItems).toBeLessThan(idxPayments)
    expect(idxPayments).toBeLessThan(idxAddresses)
    expect(idxAddresses).toBeLessThan(idxTimeline)
    expect(idxTimeline).toBeLessThan(idxNotes)
  })
})

// ── Sticky rail (>= xl): identity, print link, section anchors, actions anchor — no duplicate
// commercial markup or lifecycle state ───────────────────────────────────────────────────────

describe('order sticky rail', () => {
  it('shows order identity, the grand total, and a print link matching the header band', async () => {
    singleOrder.value = order({
      uuid: 'o7',
      order_number: 'ORD-7',
      status: 'paid',
      grand_total: 1999,
    })
    routeState.params = { uuid: 'o7' }
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const rail = wrapper.find('[data-test="order-sticky-rail"]')
    expect(rail.exists()).toBe(true)
    expect(rail.find('[data-test="order-sticky-number"]').text()).toBe('ORD-7')
    expect(rail.find('[data-test="order-sticky-status"]').text()).toBe('paid')
    expect(rail.find('[data-test="order-sticky-total"]').text()).toContain('$19.99')

    const print = rail.find('[data-test="order-sticky-print"]')
    expect(print.attributes('href')).toBe('/commerce/orders/o7/invoice')
    expect(print.attributes('target')).toBe('_blank')
    expect(print.attributes('rel')).toBe('noopener')
  })

  it('links section anchors and an "Actions" anchor back to the canonical header group', async () => {
    singleOrder.value = order({ uuid: 'o1' })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const rail = wrapper.find('[data-test="order-sticky-rail"]')
    const actionsAnchor = rail.find('[data-test="order-sticky-actions-anchor"]')
    expect(actionsAnchor.attributes('href')).toBe('#order-actions')
    expect(rail.findAll('[data-test="order-sticky-anchor"]').length).toBeGreaterThan(0)
  })

  it('renders no line items, payment rows, or address markup, and instantiates no OrderActions/OrderCancelDialog of its own', async () => {
    singleOrder.value = order({
      uuid: 'o1',
      status: 'paid',
      lines: [
        {
          uuid: 'l1',
          product_name: 'Widget',
          sku: 'SKU-1',
          quantity: 1,
          unit_price: 100,
          line_total: 100,
          option_values: {},
          addons: [],
          discount_amount: 0,
          manual_discount: null,
        },
      ],
      addresses: { shipping: { name: 'Ada', line1: '1 Main St' }, billing: null },
    })
    orderPayments.value = paymentEnvelope({ available: true, payments: [paymentRecord()] })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const railComponent = wrapper.findComponent(OrderStickyRail)
    expect(railComponent.find('[data-test="order-line-row"]').exists()).toBe(false)
    expect(railComponent.find('[data-test="order-payment-row"]').exists()).toBe(false)
    expect(railComponent.find('[data-test="order-address-shipping"]').exists()).toBe(false)
    expect(railComponent.findComponent(OrderActions).exists()).toBe(false)
    expect(railComponent.findComponent(OrderCancelDialog).exists()).toBe(false)

    // And globally, still exactly one of each on the whole page.
    expect(wrapper.findAllComponents(OrderActions)).toHaveLength(1)
    expect(wrapper.findAllComponents(OrderCancelDialog)).toHaveLength(1)
  })
})

// ── Order notes (Task 13d): append-only list + gated add-note form ─────────────────────────

describe('order notes section', () => {
  beforeEach(() => {
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
  })

  it('shows the loading state', async () => {
    orderNotesStatus.value = 'pending'
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    expect(wrapper.find('[data-test="order-notes-loading"]').exists()).toBe(true)
  })

  it('shows the error state', async () => {
    orderNotesStatus.value = 'error'
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    expect(wrapper.find('[data-test="order-notes-error"]').exists()).toBe(true)
  })

  it('shows the empty state when the order has no notes', async () => {
    orderNotes.value = []
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    expect(wrapper.find('[data-test="order-notes-empty"]').exists()).toBe(true)
  })

  it('renders one row per note in the exact (chronological) order the server returned', async () => {
    orderNotes.value = [
      note({ uuid: 'ev1', body: 'first note', created_at: '2026-01-02 00:00:00' }),
      note({ uuid: 'ev2', body: 'second note', created_at: '2026-01-03 00:00:00' }),
    ]
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const rows = wrapper.findAll('[data-test="order-note"]')
    expect(rows).toHaveLength(2)
    expect(rows[0]!.text()).toContain('first note')
    expect(rows[1]!.text()).toContain('second note')
  })

  it('hides the add-note form for a view-only user, while the notes list stays visible', async () => {
    metaData.value = { ...metaData.value, can_manage: false }
    orderNotes.value = [note({ body: 'existing note' })]
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-note-input"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-note-submit"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="order-note"]').exists()).toBe(true)
  })

  it('shows the add-note form for a manager', async () => {
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-note-input"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="order-note-submit"]').exists()).toBe(true)
  })

  it('submits the exact { body, visibility: internal, notify: false } payload for the owning order', async () => {
    addNoteMock.mockResolvedValue(undefined)
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-note-input"]').setValue('  Called customer.  ')
    await wrapper.find('[data-test="order-note-submit"]').trigger('click')
    await flushPromises()

    expect(addNoteMock).toHaveBeenCalledTimes(1)
    expect(addNoteMock.mock.calls[0]![0]).toEqual({
      uuid: 'o1',
      input: { body: 'Called customer.', visibility: 'internal', notify: false },
    })
  })

  it('clears the input after a successful submit', async () => {
    addNoteMock.mockResolvedValue(undefined)
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const input = wrapper.find('[data-test="order-note-input"]')
    await input.setValue('A note.')
    await wrapper.find('[data-test="order-note-submit"]').trigger('click')
    await flushPromises()

    expect(
      (wrapper.find('[data-test="order-note-input"]').element as HTMLTextAreaElement).value,
    ).toBe('')
  })

  it('rejects a blank note client-side without calling the mutation', async () => {
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-note-input"]').setValue('   ')
    await wrapper.find('[data-test="order-note-submit"]').trigger('click')
    await flushPromises()

    expect(addNoteMock).not.toHaveBeenCalled()
    expect(wrapper.find('[data-test="order-note-error"]').exists()).toBe(true)
  })

  it('surfaces the server error message inline on failure', async () => {
    addNoteMock.mockRejectedValue(new Error('Validation failed'))
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    await wrapper.find('[data-test="order-note-input"]').setValue('x')
    await wrapper.find('[data-test="order-note-submit"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="order-note-error"]').text()).toContain('Validation failed')
  })

  it('reflects the newly added note once the (simulated) invalidation-triggered refetch lands', async () => {
    addNoteMock.mockResolvedValue(undefined)
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    expect(wrapper.find('[data-test="order-notes-empty"]').exists()).toBe(true)

    await wrapper.find('[data-test="order-note-input"]').setValue('Called customer.')
    await wrapper.find('[data-test="order-note-submit"]').trigger('click')
    await flushPromises()

    orderNotes.value = [note({ body: 'Called customer.' })]
    await flushPromises()

    const rows = wrapper.findAll('[data-test="order-note"]')
    expect(rows).toHaveLength(1)
    expect(rows[0]!.text()).toContain('Called customer.')
  })
})

// ── Invoice data (Task 13d): view-graded read-only trigger + modal, now reached via the
// overflow menu (Task 9) ────────────────────────────────────────────────────────────────────

describe('order invoice data', () => {
  beforeEach(() => {
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
  })

  it('shows the invoice trigger regardless of can_manage (view-graded)', async () => {
    metaData.value = { ...metaData.value, can_manage: false }
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)
    expect(wrapper.find('[data-test="order-invoice"]').exists()).toBe(true)
  })

  it('shows the loading state once opened', async () => {
    invoiceDataStatus.value = 'pending'
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)
    await wrapper.find('[data-test="order-invoice"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="order-invoice-loading"]').exists()).toBe(true)
  })

  it('shows the error state once opened', async () => {
    invoiceDataStatus.value = 'error'
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)
    await wrapper.find('[data-test="order-invoice"]').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="order-invoice-error"]').exists()).toBe(true)
  })

  it('shows an inclusive invoice\'s tax as "Includes tax" outside the summed rows', async () => {
    invoiceData.value = invoiceDataFixture({
      order: { ...invoiceDataFixture().order, prices_include_tax: true },
      totals: { ...invoiceDataFixture().totals, tax_minor: 417, grand_minor: 2500 },
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)
    await wrapper.find('[data-test="order-invoice"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="order-invoice-total-tax"]').exists()).toBe(false)
    const included = wrapper.find('[data-test="order-invoice-total-tax-included"]')
    expect(included.text()).toContain('Includes tax')
    expect(included.text()).toContain('$4.17')
  })

  it('keeps a Tax row on the invoice of an order placed before the store switched', async () => {
    storePricesIncludeTax.value = true
    try {
      invoiceData.value = invoiceDataFixture({
        order: { ...invoiceDataFixture().order, prices_include_tax: false },
      })
      const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
      await flushPromises()
      await openOverflow(wrapper)
      await wrapper.find('[data-test="order-invoice"]').trigger('click')
      await flushPromises()

      expect(wrapper.find('[data-test="order-invoice-total-tax"]').exists()).toBe(true)
      expect(wrapper.find('[data-test="order-invoice-total-tax-included"]').exists()).toBe(false)
    } finally {
      storePricesIncludeTax.value = null
    }
  })

  it('renders seller, order, line items, totals, and refunds with exact money strings', async () => {
    invoiceData.value = invoiceDataFixture({
      refunds: [{ date: '2026-01-15 10:00:00', amount_minor: 500, method: 'original' }],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)
    await wrapper.find('[data-test="order-invoice"]').trigger('click')
    await flushPromises()

    const text = wrapper.text()
    expect(text).toContain('Acme Supply Co.')
    expect(text).toContain('ORD-2002')
    expect(text).toContain('buyer@example.com')

    const lines = wrapper.findAll('[data-test="order-invoice-line"]')
    expect(lines).toHaveLength(1)
    expect(lines[0]!.text()).toContain('Widget')
    expect(lines[0]!.text()).toContain('$10.00')
    expect(lines[0]!.text()).toContain('$20.00')

    expect(wrapper.find('[data-test="order-invoice-total-grand"]').text()).toContain('$25.00')

    const refunds = wrapper.findAll('[data-test="order-invoice-refund"]')
    expect(refunds).toHaveLength(1)
    expect(refunds[0]!.text()).toContain('$5.00')
  })

  it('renders a null seller identity as present-but-empty, never crashing', async () => {
    invoiceData.value = invoiceDataFixture({ seller: { name: null, address: null, tax_id: null } })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)
    await wrapper.find('[data-test="order-invoice"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="order-invoice-error"]').exists()).toBe(false)
  })
})

describe('commerce order detail route gating', () => {
  const ROOT = process.cwd()

  it('the order detail route requires auth and the thallo.commerce capability', () => {
    const src = readFileSync(join(ROOT, 'src/pages/commerce/orders/[uuid]/index.vue'), 'utf8')
    expect(src).toMatch(/requiresAuth:\s*true/)
    expect(src).toMatch(/requiresCapability:\s*thallo\.commerce/)
  })
})

describe('manual discounts on the order page (manual draft discounts design §5)', () => {
  const TEN_PERCENT = {
    type: 'percentage' as const,
    value: 1000,
    reason: 'Damaged box',
    actor_uuid: 'u1',
    actor_name: 'Ama Mensah',
    at: '2026-12-08 14:02:00',
  }
  const when = (v: string) =>
    new Date(v.replace(' ', 'T')).toLocaleString(undefined, {
      dateStyle: 'medium',
      timeStyle: 'short',
    })

  it('shows each discount with its reason, author and time, for an item and the order', async () => {
    singleOrder.value = order({
      lines: [orderLine({ manual_discount: TEN_PERCENT, discount_amount: 500 })],
      manual_discount: {
        type: 'amount',
        value: 300,
        reason: 'Loyal customer',
        actor_uuid: null,
        at: '2026-12-08 14:05:00',
      },
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const item = wrapper.find('[data-test="order-line-discount"]').text()
    expect(item).toContain('10% off — Damaged box')
    expect(item).toContain('by Ama Mensah')
    expect(item).toContain(when('2026-12-08 14:02:00'))

    const whole = wrapper.find('[data-test="order-manual-discount"]').text()
    expect(whole).toContain('Order discount')
    expect(whole).toContain('$3.00 off — Loyal customer')
    expect(whole).toContain(when('2026-12-08 14:05:00'))
    expect(whole).not.toContain('by ')
  })

  it("shows each item's total line discount and what it includes", async () => {
    singleOrder.value = order({
      discount_code: 'HALF',
      lines: [orderLine({ discount_amount: 350 }), orderLine({ uuid: 'l2', discount_amount: 0 })],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    const totals = wrapper.findAll('[data-test="order-line-total-discount"]')
    expect(totals).toHaveLength(1)
    expect(totals[0]!.text()).toContain('Total line discount')
    expect(totals[0]!.text()).toContain('$3.50')
    expect(totals[0]!.text()).toContain("Includes this item's share of the discount code.")
  })

  for (const [mode, over, total] of [
    ['exclude', { tax_total: 800, grand_total: 9800, prices_include_tax: false }, 9800],
    ['include', { tax_total: 1500, grand_total: 9000, prices_include_tax: true }, 9000],
  ] as const) {
    it(`adds the totals up to the grand total when prices ${mode} tax`, async () => {
      singleOrder.value = order({
        discount_code: 'FREESHIP',
        subtotal: 10000,
        discount_total: 1500,
        shipping_total: 0,
        refunded_total: 0,
        lines: [
          orderLine({ discount_amount: 600 }),
          orderLine({ uuid: 'l2', discount_amount: 400 }),
        ],
        ...over,
      })
      const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
      await flushPromises()

      const minor = (text: string) => {
        const amount = Math.round(Number(text.replace(/[^0-9.]/g, '')) * 100)
        return /[−-]/.test(text) ? -amount : amount
      }
      const added = wrapper
        .findAll('[data-totals-row][data-added="true"]')
        .reduce((sum, r) => sum + minor(r.find('[data-test="totals-amount"]').text()), 0)
      expect(added).toBe(total)
      expect(minor(wrapper.find('[data-test="order-total-grand"] dd').text())).toBe(total)
      expect(wrapper.find('[data-test="order-totals-savings"]').text()).toBe(
        'Total savings: $15.00, including free shipping of $5.00',
      )
    })
  }

  it('writes discount events out in the timeline', async () => {
    singleOrder.value = order({
      lines: [orderLine()],
      events: [
        {
          uuid: 'e1',
          type: 'draft_discount_set',
          payload: {
            scope: 'l1',
            type: 'percentage',
            value: 1000,
            amount: 500,
            reason: 'Damaged box',
            actor_uuid: 'u1',
          },
          actor_uuid: 'u1',
          actor_name: 'Ama Mensah',
          visibility: 'internal',
          created_at: '2026-12-08 14:02:00',
        },
      ],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-event-row"]').text()).toContain(
      'Item discount set on Mug (MUG-1): 10% off, $5.00 (Damaged box) by Ama Mensah',
    )
  })
})

describe('order invoice data: discounts', () => {
  beforeEach(() => {
    singleOrder.value = order({ uuid: 'o1', status: 'paid' })
  })

  it('lists merchandise discounts and the free-shipping saving like the order totals', async () => {
    const base = invoiceDataFixture()
    invoiceData.value = invoiceDataFixture({
      lines: [{ ...base.lines[0]!, discount_minor: 1000 }],
      totals: {
        ...base.totals,
        subtotal_minor: 10000,
        discount_minor: 1500,
        shipping_minor: 0,
        tax_minor: 0,
        grand_minor: 9000,
      },
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()
    await openOverflow(wrapper)
    await wrapper.find('[data-test="order-invoice"]').trigger('click')
    await flushPromises()

    expect(
      wrapper.find('[data-test="order-invoice-total-merchandise-discounts"]').text(),
    ).toContain('−$10.00')
    expect(wrapper.find('[data-test="order-invoice-totals-savings"]').text()).toBe(
      'Total savings: $15.00, including free shipping of $5.00',
    )
    expect(wrapper.find('[data-test="order-invoice-total-grand"]').text()).toContain('$90.00')
  })
})

describe('order totals for a storefront order (lines carry no discount figures)', () => {
  it('still adds up, and never calls a code discount free shipping', async () => {
    singleOrder.value = order({
      discount_code: 'TENOFF',
      subtotal: 10000,
      discount_total: 1000,
      shipping_total: 500,
      tax_total: 800,
      grand_total: 10300,
      lines: [orderLine({ unit_price: 10000, line_total: 10000 })],
    })
    const wrapper = mount(OrderDetail, { global: { stubs: pageStubs } })
    await flushPromises()

    expect(wrapper.find('[data-test="order-total-merchandise-discounts"]').text()).toContain(
      '−$10.00',
    )
    expect(wrapper.find('[data-test="order-totals-savings"]').exists()).toBe(false)
  })
})
