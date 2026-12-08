import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { createPinia } from 'pinia'
import { PiniaColada } from '@pinia/colada'

// Commerce → Stock history (stock history plan, Task 7), mounted over the REAL query layer: fetch
// is routed by URL and every request recorded, so "makes no history request" is observed, not
// assumed. /commerce/meta itself is guarded by View commerce: without it the answer is a 403, not
// `can_view: false`.

vi.mock('@/runtime/config', () => ({
  runtimeConfig: { apiBase: '/v1/admin' },
}))
vi.mock('@/stores/session', () => ({
  useSessionStore: () => ({ accessToken: null, refresh: vi.fn(), clear: vi.fn() }),
}))
vi.mock('@/composables/useNotify', () => ({
  useNotify: () => ({ success: vi.fn(), warning: vi.fn(), error: vi.fn() }),
}))

type Handler = { status: number; body: unknown }
let routes: { meta: Handler; movements: Handler; writeOffs: Handler }
let requests: URL[] = []

const META = {
  currency: 'USD',
  currency_exponent: 2,
  shop_index_url: '',
  low_stock_threshold: 3,
  can_view: true,
  can_manage: false,
  can_view_costs: true,
  can_edit_costs: false,
  email_available: false,
}

function movementRow(over: Record<string, unknown> = {}) {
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
    note: null,
    created_at: '2026-12-08 10:00:00',
    ...over,
  }
}

function line(reason: string, quantity: number, cost?: [number, number]) {
  return {
    reason,
    movement_count: quantity > 0 ? 1 : 0,
    quantity,
    ...(cost ? { cost_minor: cost[0], quantity_without_cost: cost[1] } : {}),
  }
}

const ok = (body: unknown): Handler => ({
  status: 200,
  body: { success: true, ...(body as object) },
})

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(new Date('2026-12-09T00:30:00Z'))
  requests = []
  routes = {
    meta: ok({ data: META }),
    movements: ok({ data: [movementRow()], total: 1 }),
    writeOffs: ok({
      data: { reasons: [line('damaged', 2, [400, 0])], totals: line('total', 2, [400, 0]) },
    }),
  }
  vi.stubGlobal(
    'fetch',
    vi.fn(async (input: Request | string) => {
      const url = new URL(typeof input === 'string' ? input : input.url, 'http://x')
      requests.push(url)
      const h = url.pathname.endsWith('/commerce/meta')
        ? routes.meta
        : url.pathname.endsWith('/stock/movements')
          ? routes.movements
          : url.pathname.endsWith('/stock/write-offs')
            ? routes.writeOffs
            : { status: 404, body: { success: false, message: 'Not found' } }
      return new Response(JSON.stringify(h.body), {
        status: h.status,
        headers: { 'content-type': 'application/json' },
      })
    }),
  )
})
afterEach(() => {
  vi.useRealTimers()
})

const RouterLinkStub = { props: ['to'], template: '<a :href="to"><slot /></a>' }

async function page() {
  const StockPage = (await import('@/pages/commerce/stock/index.vue')).default
  return mount(StockPage, {
    global: { plugins: [createPinia(), PiniaColada], stubs: { RouterLink: RouterLinkStub } },
  })
}

async function settled(assertion: () => void): Promise<void> {
  await vi.waitFor(assertion, { timeout: 2000, interval: 10 })
}

const stockRequests = () =>
  requests.filter((u) => /\/stock\/(movements|write-offs)$/.test(u.pathname))
const lastTo = (suffix: string) => [...requests].reverse().find((u) => u.pathname.endsWith(suffix))!
const params = (u: URL) => Object.fromEntries(u.searchParams)

describe('Stock history page access', () => {
  it('requires auth and the thallo.commerce capability', () => {
    const src = readFileSync(join(process.cwd(), 'src/pages/commerce/stock/index.vue'), 'utf8')
    expect(src).toMatch(/requiresAuth:\s*true/)
    expect(src).toMatch(/requiresCapability:\s*thallo\.commerce/)
  })

  it('shows the permission message on a meta 403 and asks for no history', async () => {
    routes.meta = { status: 403, body: { success: false, message: 'Forbidden' } }
    const w = await page()
    await settled(() =>
      expect(w.text()).toContain('You don’t have permission to view stock history.'),
    )
    await new Promise((r) => setTimeout(r, 50))
    expect(stockRequests()).toEqual([])
  })

  it('treats a meta that says can_view: false the same way', async () => {
    routes.meta = ok({ data: { ...META, can_view: false } })
    const w = await page()
    await settled(() =>
      expect(w.text()).toContain('You don’t have permission to view stock history.'),
    )
    expect(stockRequests()).toEqual([])
  })

  it('shows a retryable error, not the permission message, on a meta 500', async () => {
    routes.meta = { status: 500, body: { success: false, message: 'Boom' } }
    const w = await page()
    await settled(() => expect(w.find('[data-test="stock-page-meta-error"]').exists()).toBe(true))
    expect(w.text()).not.toContain('permission')
    expect(stockRequests()).toEqual([])

    routes.meta = ok({ data: META })
    await w.find('[data-test="stock-page-meta-retry"]').trigger('click')
    // Both: the list and the summary (waiting for both keeps a late request out of the next test).
    await settled(() => expect(stockRequests().length).toBe(2))
  })
})

describe('Stock history page dates', () => {
  it('defaults to the last 30 UTC days and sends those exact bounds to both requests', async () => {
    const w = await page()
    await settled(() => expect(stockRequests().length).toBe(2))
    expect((w.find('[data-test="stock-from"]').element as HTMLInputElement).value).toBe(
      '2026-11-10',
    )
    expect((w.find('[data-test="stock-to"]').element as HTMLInputElement).value).toBe('2026-12-09')
    for (const suffix of ['/stock/movements', '/stock/write-offs']) {
      expect(params(lastTo(suffix))).toMatchObject({ from: '2026-11-10', to: '2026-12-09' })
    }
    expect(w.text()).toContain('From (UTC)')
    expect(w.text()).toContain('To (UTC)')
  })

  it('sends a picked date exactly as picked to both requests', async () => {
    const w = await page()
    await settled(() => expect(stockRequests().length).toBe(2))
    await w.find('[data-test="stock-from"]').setValue('2026-12-01')
    await settled(() => {
      expect(params(lastTo('/stock/movements')).from).toBe('2026-12-01')
      expect(params(lastTo('/stock/write-offs')).from).toBe('2026-12-01')
    })
  })
})

describe('Stock history page filters and summary', () => {
  it('narrows only the list by reason; the summary covers all write-offs', async () => {
    const w = await page()
    await settled(() => expect(stockRequests().length).toBe(2))
    const writeOffCalls = requests.filter((u) => u.pathname.endsWith('/stock/write-offs')).length

    const root = w
      .findAllComponents({ name: 'SelectRoot' })
      .find((r) => r.element.querySelector?.('[data-test="stock-reason"]'))!
    root.vm.$emit('update:modelValue', 'lost')
    await settled(() => expect(params(lastTo('/stock/movements')).reason).toBe('lost'))

    expect(requests.filter((u) => u.pathname.endsWith('/stock/write-offs')).length).toBe(
      writeOffCalls,
    )
    expect(params(lastTo('/stock/write-offs'))).not.toHaveProperty('reason')
    expect(w.text()).toContain('All write-offs in this period')
  })

  it('shows each value state and hides reasons with nothing written off', async () => {
    routes.writeOffs = ok({
      data: {
        reasons: [
          line('damaged', 2, [500, 1]),
          line('lost', 0, [0, 0]),
          line('expired', 3, [0, 3]),
          line('theft', 1, [0, 0]),
        ],
        totals: line('total', 6, [500, 4]),
      },
    })
    const w = await page()
    await settled(() => expect(w.find('[data-test="write-off-damaged"]').exists()).toBe(true))

    expect(w.find('[data-test="write-off-lost"]').exists()).toBe(false)
    expect(w.find('[data-test="write-off-damaged"]').text()).toContain('at least $5.00')
    expect(w.find('[data-test="write-off-damaged"]').text()).toContain(
      '1 unit had no recorded cost',
    )
    expect(w.find('[data-test="write-off-expired"]').text()).toContain('Value unknown')
    expect(w.find('[data-test="write-off-expired"]').text()).toContain(
      '3 units had no recorded cost',
    )
    expect(w.find('[data-test="write-off-theft"]').text()).toContain('$0.00')
    expect(w.find('[data-test="write-off-total"]').text()).toContain('at least $5.00')
  })

  it('has no value column without View costs', async () => {
    routes.meta = ok({ data: { ...META, can_view_costs: false } })
    routes.writeOffs = ok({
      data: { reasons: [line('damaged', 2)], totals: line('total', 2) },
    })
    const w = await page()
    await settled(() => expect(w.find('[data-test="write-off-damaged"]').exists()).toBe(true))
    expect(w.find('[data-test="write-off-value-heading"]').exists()).toBe(false)
    expect(w.find('[data-test="write-off-damaged"]').text()).not.toContain('$')
  })

  it('on a failed history shows only the error, and Retry loads it again', async () => {
    routes.movements = { status: 500, body: { success: false, message: 'Boom' } }
    const w = await page()
    await settled(() => expect(w.find('[data-test="stock-history-retry"]').exists()).toBe(true))
    expect(w.text()).toContain('Couldn’t load the stock history.')
    expect(w.find('[data-test="stock-history-empty"]').exists()).toBe(false)

    routes.movements = ok({ data: [movementRow()], total: 1 })
    await w.find('[data-test="stock-history-retry"]').trigger('click')
    await settled(() => expect(w.findAll('[data-test="stock-history-row"]')).toHaveLength(1))
    expect(w.find('[data-test="stock-history-retry"]').exists()).toBe(false)
  })

  it('on a failed summary offers Retry', async () => {
    routes.writeOffs = { status: 500, body: { success: false, message: 'Boom' } }
    const w = await page()
    await settled(() => expect(w.find('[data-test="write-off-summary-retry"]').exists()).toBe(true))

    routes.writeOffs = ok({
      data: { reasons: [line('damaged', 2, [400, 0])], totals: line('total', 2, [400, 0]) },
    })
    await w.find('[data-test="write-off-summary-retry"]').trigger('click')
    await settled(() => expect(w.find('[data-test="write-off-damaged"]').exists()).toBe(true))
  })

  it('says so when nothing was written off', async () => {
    routes.writeOffs = ok({
      data: {
        reasons: [line('damaged', 0, [0, 0]), line('lost', 0, [0, 0])],
        totals: line('total', 0, [0, 0]),
      },
    })
    const w = await page()
    await settled(() => expect(w.text()).toContain('No write-offs in this period'))
  })

  it('names each row’s product, and marks a deleted variant', async () => {
    routes.movements = ok({
      data: [
        movementRow({ uuid: 'a' }),
        movementRow({ uuid: 'b', product_uuid: null, product_name: null, sku: null }),
      ],
      total: 2,
    })
    const w = await page()
    await settled(() => expect(w.findAll('[data-test="stock-history-row"]')).toHaveLength(2))
    const [named, gone] = w.findAll('[data-test="stock-history-row"]')
    expect(named!.find('a').attributes('href')).toBe('/commerce/products/p1')
    expect(named!.text()).toContain('LAMP-1')
    expect(gone!.text()).toContain('Deleted variant')
    expect(gone!.findAll('a').map((a) => a.attributes('href'))).toEqual([])
  })
})
