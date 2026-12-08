import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises, type VueWrapper, type DOMWrapper } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { PiniaColada, useQueryCache } from '@pinia/colada'
import { defineComponent, h } from 'vue'

// Manual discounts on the draft page (manual draft discounts design §4), over the REAL query
// layer: the line and order editors send Commerce's exact input through the draft edit queue,
// put each refusal where it belongs, keep what was typed when the draft changed underneath, and
// show each line's total discount with what it includes.

vi.mock('@/runtime/config', () => ({ runtimeConfig: { apiBase: '/v1/admin' } }))
vi.mock('@/stores/session', () => ({
  useSessionStore: () => ({ accessToken: null, refresh: vi.fn(), clear: vi.fn() }),
}))

type Json = Record<string, unknown>
let sent: Array<{ method: string; path: string; body: Json | null }> = []
let writes: Array<() => Response | Error> = []
let current: Json = {}
let meta: Json = {}

const json = (status: number, body: unknown) =>
  new Response(JSON.stringify(body), { status, headers: { 'content-type': 'application/json' } })
const ok = (data: unknown) => json(200, { success: true, data })
const refused = (status: number, details: Json, message = 'Validation failed') =>
  json(status, { success: false, message, error: { code: status, details } })

const TEN_PERCENT = {
  type: 'percentage',
  value: 1000,
  reason: 'Damaged box',
  actor_uuid: 'u1',
  actor_name: 'Ama Mensah',
  at: '2026-12-08 14:02:00',
}

function line(over: Json = {}): Json {
  return {
    uuid: 'l1',
    variant_uuid: 'v1',
    product_name: 'Mug',
    sku: 'MUG-1',
    quantity: 2,
    unit_price: 1000,
    line_total: 2000,
    option_values: {},
    addons: [],
    discount_amount: 0,
    manual_discount: null,
    ...over,
  }
}
function draft(revision: number, over: Json = {}): Json {
  return {
    uuid: 'd1',
    status: 'draft',
    draft_revision: revision,
    currency: 'USD',
    prices_include_tax: false,
    discount_code: null,
    manual_discount: null,
    subtotal: 2000,
    discount_total: 0,
    shipping_total: 0,
    tax_total: 0,
    grand_total: 2000,
    lines: [line()],
    ...over,
  }
}

beforeEach(() => {
  vi.resetModules()
  sent = []
  writes = []
  current = draft(1)
  meta = { currency: 'USD', currency_exponent: 2, can_view: true, can_manage: true }
  vi.stubGlobal(
    'fetch',
    vi.fn(async (input: Request) => {
      const url = new URL(input.url, 'http://x')
      const text = await input.clone().text()
      sent.push({
        method: input.method,
        path: url.pathname,
        body: text === '' ? null : (JSON.parse(text) as Json),
      })
      if (url.pathname.endsWith('/commerce/meta')) return ok(meta)
      if (url.pathname.endsWith('/commerce/products')) {
        return ok({ products: [], total: 0, current_page: 1, per_page: 8 })
      }
      if (input.method === 'GET') return ok(current)
      const next = writes.shift()
      const reply = next ? next() : new Error('unexpected write')
      if (reply instanceof Error) throw reply
      return reply
    }),
  )
})

let wrapper: VueWrapper | null = null
afterEach(() => {
  wrapper?.unmount()
  wrapper = null
})

async function mountDraft() {
  const DraftLineItemsCard = (
    await import('@/pages/commerce/orders/components/DraftLineItemsCard.vue')
  ).default
  const DraftOrderDiscount = (
    await import('@/pages/commerce/orders/components/DraftOrderDiscount.vue')
  ).default
  const { useCommerceDraft, fetchDraft } = await import('@/queries/commerceDrafts')
  const { qk } = await import('@/queries/keys')
  const seeded = await fetchDraft('d1')
  sent = []
  const Host = defineComponent({
    setup() {
      useQueryCache().setQueryData(qk.commerceDraft('d1'), seeded)
      const { data } = useCommerceDraft(() => 'd1')
      return () =>
        data.value
          ? h('div', [
              h(DraftLineItemsCard, { draft: data.value }),
              h(DraftOrderDiscount, { draft: data.value }),
            ])
          : null
    },
  })
  wrapper = mount(Host, {
    attachTo: document.body,
    global: { plugins: [createPinia(), PiniaColada] },
  })
  await flushPromises()
  return wrapper
}

const settled = (assertion: () => void) => vi.waitFor(assertion, { timeout: 3000, interval: 10 })
const writesSent = () => sent.filter((s) => s.method !== 'GET')
const lineRow = (w: VueWrapper) => w.find('[data-test="draft-line-row"]')
const orderSection = (w: VueWrapper) => w.find('[data-test="draft-order-discount"]')

async function fill(
  scope: DOMWrapper<Element>,
  form: { type?: 'amount' | 'percentage'; value: string; reason: string },
) {
  if (form.type) {
    await scope.find(`[data-test="manual-discount-type-${form.type}"]`).trigger('click')
  }
  await scope.find('[data-test="manual-discount-value"]').setValue(form.value)
  await scope.find('[data-test="manual-discount-reason"]').setValue(form.reason)
}

async function openLineEditor(w: VueWrapper) {
  // The store meta (permissions, limit) loads alongside the draft.
  await settled(() =>
    expect(lineRow(w).find('[data-test="manual-discount-add"]').exists()).toBe(true),
  )
  await lineRow(w).find('[data-test="manual-discount-add"]').trigger('click')
  await flushPromises()
  return lineRow(w)
}

describe('Draft page: manual discounts', () => {
  it('saves a line discount with exactly what Commerce takes', async () => {
    writes = [() => ok((current = draft(2, { lines: [line({ manual_discount: TEN_PERCENT })] })))]
    const w = await mountDraft()
    const row = await openLineEditor(w)
    await fill(row, { type: 'percentage', value: '10', reason: '  Damaged box ' })
    await row.find('[data-test="manual-discount-save"]').trigger('click')

    await settled(() => expect(writesSent()).toHaveLength(1))
    expect(writesSent()[0]).toEqual({
      method: 'PATCH',
      path: '/v1/admin/commerce/orders/drafts/d1/lines/l1',
      body: {
        manual_discount: { type: 'percentage', value: 1000, reason: 'Damaged box' },
        expected_revision: 1,
      },
    })
    await settled(() =>
      expect(lineRow(w).find('[data-test="manual-discount-summary"]').text()).toContain(
        '10% off — Damaged box',
      ),
    )
  })

  it('removes a line discount by sending null', async () => {
    current = draft(1, { lines: [line({ manual_discount: TEN_PERCENT, discount_amount: 200 })] })
    writes = [() => ok(draft(2))]
    const w = await mountDraft()
    await lineRow(w).find('[data-test="manual-discount-remove"]').trigger('click')

    await settled(() => expect(writesSent()).toHaveLength(1))
    expect(writesSent()[0]!.body).toEqual({ manual_discount: null, expected_revision: 1 })
  })

  it('says why a Remove failed, and keeps the discount', async () => {
    current = draft(1, { lines: [line({ manual_discount: TEN_PERCENT, discount_amount: 200 })] })
    writes = [() => json(500, { success: false, message: 'Server error' })]
    const w = await mountDraft()
    await lineRow(w).find('[data-test="manual-discount-remove"]').trigger('click')

    await settled(() =>
      expect(lineRow(w).find('[data-test="manual-discount-error"]').text()).toContain(
        'Server error',
      ),
    )
    expect(lineRow(w).find('[data-test="manual-discount-summary"]').exists()).toBe(true)
  })

  it('saves the order discount on the draft itself', async () => {
    writes = [() => ok(draft(2))]
    const w = await mountDraft()
    expect(orderSection(w).text()).toContain(
      "Applied after item discounts and any discount code. Doesn't reduce shipping.",
    )
    await orderSection(w).find('[data-test="manual-discount-add"]').trigger('click')
    await flushPromises()
    await fill(orderSection(w), { type: 'amount', value: '5', reason: 'Loyal customer' })
    await orderSection(w).find('[data-test="manual-discount-save"]').trigger('click')

    await settled(() => expect(writesSent()).toHaveLength(1))
    expect(writesSent()[0]).toEqual({
      method: 'PATCH',
      path: '/v1/admin/commerce/orders/drafts/d1',
      body: {
        manual_discount: { type: 'amount', value: 500, reason: 'Loyal customer' },
        expected_revision: 1,
      },
    })
  })

  it('labels an amount as including tax when the draft is priced with tax included', async () => {
    current = draft(1, { prices_include_tax: true })
    const w = await mountDraft()
    const row = await openLineEditor(w)
    expect(row.text()).toContain('Amount off (incl. tax)')
    expect(row.text()).toContain('Percent off')

    current = draft(1)
    wrapper?.unmount()
    const plain = await mountDraft()
    const plainRow = await openLineEditor(plain)
    expect(plainRow.text()).toContain('Amount off')
    expect(plainRow.text()).not.toContain('incl. tax')
  })

  it('shows the store limit beside the fields', async () => {
    meta = { ...meta, manual_discount_max_bps: 2000 }
    const w = await mountDraft()
    const row = await openLineEditor(w)
    expect(row.text()).toContain('Store limit: 20% of merchandise')
  })

  it('with a 0% limit, offers no new discount but still removes an existing one', async () => {
    meta = { ...meta, manual_discount_max_bps: 0 }
    current = draft(1, {
      lines: [line({ manual_discount: TEN_PERCENT, discount_amount: 200 }), line({ uuid: 'l2' })],
    })
    const w = await mountDraft()

    expect(w.text()).toContain('Manual discounts are turned off for this store.')
    expect(w.find('[data-test="manual-discount-add"]').exists()).toBe(false)
    expect(w.find('[data-test="manual-discount-edit"]').exists()).toBe(false)
    expect(lineRow(w).find('[data-test="manual-discount-remove"]').exists()).toBe(true)
  })

  it('puts each refusal under its own field', async () => {
    writes = [
      () => refused(422, { 'manual_discount.value': 'The value is too large.' }),
      () => refused(422, { 'manual_discount.reason': 'The reason is too long.' }),
    ]
    const w = await mountDraft()
    const row = await openLineEditor(w)
    await fill(row, { type: 'amount', value: '5', reason: 'Price match' })

    await row.find('[data-test="manual-discount-save"]').trigger('click')
    await settled(() =>
      expect(lineRow(w).find('[data-test="manual-discount-value-field"]').text()).toContain(
        'The value is too large.',
      ),
    )
    await lineRow(w).find('[data-test="manual-discount-save"]').trigger('click')
    await settled(() =>
      expect(lineRow(w).find('[data-test="manual-discount-reason-field"]').text()).toContain(
        'The reason is too long.',
      ),
    )
  })

  it('refuses a bad value before sending anything', async () => {
    const w = await mountDraft()
    const row = await openLineEditor(w)
    await fill(row, { type: 'percentage', value: '0.001', reason: 'Damaged box' })
    await row.find('[data-test="manual-discount-save"]').trigger('click')
    await flushPromises()
    expect(writesSent()).toEqual([])
    expect(row.find('[data-test="manual-discount-value-field"]').text()).toContain(
      'Enter a percentage from 0.01 to 100',
    )
  })

  it("shows Commerce's cap refusal, then what to do, under the editor", async () => {
    writes = [
      () =>
        refused(422, {
          manual_discount:
            'Manual discounts may take at most 10% of the merchandise on this order.',
        }),
    ]
    const w = await mountDraft()
    const row = await openLineEditor(w)
    await fill(row, { type: 'percentage', value: '15', reason: 'Damaged box' })
    await row.find('[data-test="manual-discount-save"]').trigger('click')

    await settled(() =>
      expect(lineRow(w).find('[data-test="manual-discount-error"]').text()).toContain(
        'Manual discounts may take at most 10% of the merchandise on this order.',
      ),
    )
    expect(lineRow(w).find('[data-test="manual-discount-error"]').text()).toContain(
      'Discounts on this order would total more than the limit. Reduce or remove a discount first.',
    )
    expect(lineRow(w).find('[data-test="manual-discount-save"]').exists()).toBe(true)
  })

  it('after a refusal by the limit, shows the limit Commerce now enforces', async () => {
    meta = { ...meta, manual_discount_max_bps: 2000 }
    writes = [
      () => {
        meta = { ...meta, manual_discount_max_bps: 1000 }
        return refused(422, {
          manual_discount:
            'Manual discounts may take at most 10% of the merchandise on this order.',
        })
      },
    ]
    const w = await mountDraft()
    const row = await openLineEditor(w)
    expect(row.text()).toContain('Store limit: 20% of merchandise')
    await fill(row, { type: 'percentage', value: '15', reason: 'Damaged box' })
    await row.find('[data-test="manual-discount-save"]').trigger('click')

    await settled(() =>
      expect(lineRow(w).find('[data-test="manual-discount-limit"]').text()).toBe(
        'Store limit: 10% of merchandise',
      ),
    )
  })

  it('opens Edit with the recorded amount, in the store currency', async () => {
    current = draft(1, {
      lines: [
        line({
          manual_discount: { ...TEN_PERCENT, type: 'amount', value: 5 },
          discount_amount: 5,
        }),
      ],
    })
    const w = await mountDraft()
    await settled(() =>
      expect(lineRow(w).find('[data-test="manual-discount-edit"]').exists()).toBe(true),
    )
    await lineRow(w).find('[data-test="manual-discount-edit"]').trigger('click')
    await flushPromises()
    expect(
      (lineRow(w).find('[data-test="manual-discount-value"]').element as HTMLInputElement).value,
    ).toBe('0.05')
  })

  it('keeps what was typed when the draft changed elsewhere, and saves against the reloaded draft', async () => {
    writes = [
      () => {
        current = draft(5, { customer_name: 'Changed elsewhere' })
        return json(409, {
          success: false,
          message: 'Draft revision is stale.',
          error: { code: 409, details: { conflict: 'stale_revision' } },
        })
      },
      () => ok(draft(6, { lines: [line({ manual_discount: TEN_PERCENT })] })),
    ]
    const w = await mountDraft()
    const row = await openLineEditor(w)
    await fill(row, { type: 'percentage', value: '12.5', reason: 'Scuffed' })
    await row.find('[data-test="manual-discount-save"]').trigger('click')

    await settled(() =>
      expect(sent.some((s) => s.method === 'GET' && s.path.endsWith('/drafts/d1'))).toBe(true),
    )
    await settled(() =>
      expect(lineRow(w).find('[data-test="manual-discount-error"]').text()).toContain(
        'This order changed while you were editing',
      ),
    )
    const after = lineRow(w)
    expect(
      (after.find('[data-test="manual-discount-value"]').element as HTMLInputElement).value,
    ).toBe('12.5')
    expect(
      (after.find('[data-test="manual-discount-reason"]').element as HTMLInputElement).value,
    ).toBe('Scuffed')

    await after.find('[data-test="manual-discount-save"]').trigger('click')
    await settled(() => expect(writesSent()).toHaveLength(2))
    expect(writesSent()[1]!.body).toEqual({
      manual_discount: { type: 'percentage', value: 1250, reason: 'Scuffed' },
      expected_revision: 5,
    })
  })

  it("shows each line's total discount with what it includes", async () => {
    const cases: Array<[Json, string]> = [
      [{ discount_code: 'HALF' }, "Includes this item's share of the discount code."],
      [{ manual_discount: TEN_PERCENT }, "Includes this item's share of the order discount."],
      [
        { discount_code: 'HALF', manual_discount: TEN_PERCENT },
        "Includes this item's share of the discount code and the order discount.",
      ],
    ]
    for (const [over, note] of cases) {
      current = draft(1, { ...over, lines: [line({ discount_amount: 350 })] })
      wrapper?.unmount()
      const w = await mountDraft()
      const total = lineRow(w).find('[data-test="draft-line-total-discount"]')
      expect(total.text()).toContain('Total line discount')
      expect(total.text()).toContain('$3.50')
      expect(total.text()).toContain(note)
    }

    current = draft(1, { lines: [line({ manual_discount: TEN_PERCENT, discount_amount: 200 })] })
    wrapper?.unmount()
    const own = await mountDraft()
    const ownTotal = lineRow(own).find('[data-test="draft-line-total-discount"]')
    expect(ownTotal.text()).toContain('$2.00')
    expect(ownTotal.text()).not.toContain('Includes')
  })

  it('waits behind a scan or other edit already queued', async () => {
    writes = [() => ok(draft(3))]
    const w = await mountDraft()
    const { useDraftEditQueue } = await import('@/composables/useDraftEditQueue')
    let release!: () => void
    let queue!: ReturnType<typeof useDraftEditQueue>
    const Probe = defineComponent({
      setup() {
        queue = useDraftEditQueue(() => 'd1')
        return () => null
      },
    })
    const probe = mount(Probe, { global: { plugins: [createPinia(), PiniaColada] } })
    void queue.run(() => new Promise<void>((r) => (release = r)))

    const row = await openLineEditor(w)
    await fill(row, { type: 'percentage', value: '10', reason: 'Damaged box' })
    await row.find('[data-test="manual-discount-save"]').trigger('click')
    await flushPromises()
    expect(writesSent()).toEqual([])

    release()
    await settled(() => expect(writesSent()).toHaveLength(1))
    probe.unmount()
  })
})
