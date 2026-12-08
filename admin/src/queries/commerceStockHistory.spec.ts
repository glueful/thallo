import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h, ref, type Ref } from 'vue'
import { createPinia } from 'pinia'
import { PiniaColada, useQueryCache } from '@pinia/colada'
import type { StockFilters } from './commerceStock'

// useStockHistory (stock history plan, Task 4): page 1 is a query keyed by the filters, so an
// invalidation reloads it; later pages are appended by loadMore(). A response for a selection that
// is no longer current — after a filter change OR a reload of the same filters — is dropped.

vi.mock('@/runtime/config', () => ({
  runtimeConfig: { apiBase: '/v1/admin' },
}))
vi.mock('@/stores/session', () => ({
  useSessionStore: () => ({ accessToken: null, refresh: vi.fn(), clear: vi.fn() }),
}))

interface Pending {
  url: URL
  resolve: (rows: string[], total?: number) => void
  fail: (status: number) => void
}

let pending: Pending[] = []

function row(uuid: string) {
  return {
    uuid,
    variant_uuid: 'v1',
    product_uuid: 'p1',
    product_name: 'Lamp',
    sku: 'L',
    location_uuid: null,
    delta: -1,
    reason: 'damaged',
    reference_uuid: null,
    note: null,
    created_at: '2026-12-08 10:00:00',
  }
}

beforeEach(() => {
  vi.resetModules()
  pending = []
  vi.stubGlobal(
    'fetch',
    vi.fn((input: Request | string) => {
      const url = new URL(typeof input === 'string' ? input : input.url, 'http://x')
      return new Promise<Response>((done) => {
        pending.push({
          url,
          resolve: (rows, total = 100) =>
            done(
              new Response(JSON.stringify({ success: true, data: rows.map(row), total }), {
                status: 200,
                headers: { 'content-type': 'application/json' },
              }),
            ),
          fail: (status) =>
            done(
              new Response(JSON.stringify({ success: false, message: 'Boom' }), {
                status,
                headers: { 'content-type': 'application/json' },
              }),
            ),
        })
      })
    }),
  )
})

// The typed client's auth middleware does dynamic imports on every request that outlast a single
// flushPromises() tick (commerceOrdersSearchInvalidation.spec.ts's note): poll instead.
async function take(match: (url: URL) => boolean): Promise<Pending> {
  await vi.waitFor(
    () => {
      if (!pending.some((p) => match(p.url))) throw new Error('request not sent yet')
    },
    { timeout: 2000, interval: 10 },
  )
  const i = pending.findIndex((p) => match(p.url))
  return pending.splice(i, 1)[0]!
}

async function settled(assertion: () => void): Promise<void> {
  await vi.waitFor(assertion, { timeout: 2000, interval: 10 })
}

const page = (n: number) => (url: URL) => url.searchParams.get('page') === String(n)

async function setup(initial: StockFilters, enabled = true) {
  const { useStockHistory } = await import('./commerceStock')
  const filters: Ref<StockFilters> = ref(initial)
  let history!: ReturnType<typeof useStockHistory>
  let cache!: ReturnType<typeof useQueryCache>
  const Comp = defineComponent({
    setup() {
      history = useStockHistory(filters, { enabled: () => enabled })
      cache = useQueryCache()
      return () => h('div')
    },
  })
  mount(Comp, { global: { plugins: [createPinia(), PiniaColada] } })
  await flushPromises()
  return { history, filters, cache: () => cache }
}

const uuids = (rows: Array<{ uuid: string }>) => rows.map((r) => r.uuid)

describe('useStockHistory', () => {
  it('loads page 1, appends page 2, and starts over when the filters change', async () => {
    const { history, filters } = await setup({ write_off: false })
    void (await take(page(1))).resolve(['a1', 'a2'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['a1', 'a2']))
    expect(history.hasMore.value).toBe(true)

    const more = history.loadMore()
    void (await take(page(2))).resolve(['a3'])
    await more
    expect(uuids(history.rows.value)).toEqual(['a1', 'a2', 'a3'])

    filters.value = { write_off: true }
    await flushPromises()
    const first = await take(page(1))
    expect(first.url.searchParams.get('write_off')).toBe('1')
    first.resolve(['b1'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['b1']))
  })

  it('drops a page that arrives after the filters changed', async () => {
    const { history, filters } = await setup({})
    void (await take(page(1))).resolve(['a1'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['a1']))

    const more = history.loadMore()
    const oldPage2 = await take(page(2))
    filters.value = { reason: 'lost' }
    await flushPromises()
    void (await take(page(1))).resolve(['b1'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['b1']))
    oldPage2.resolve(['a-late'])
    await more
    await flushPromises()

    expect(uuids(history.rows.value)).toEqual(['b1'])
  })

  it('drops a page that arrives after a reload of the same filters, and asks for page 2 again', async () => {
    const { history, cache } = await setup({ variant_uuid: 'v1' })
    void (await take(page(1))).resolve(['a1'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['a1']))

    const more = history.loadMore()
    const oldPage2 = await take(page(2))
    // An adjustment settles: the history prefix is invalidated, page 1 reloads for the same filters.
    void cache().invalidateQueries({ key: ['commerce-stock-movements'] })
    await flushPromises()
    void (await take(page(1))).resolve(['r1', 'r2'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['r1', 'r2']))
    oldPage2.resolve(['stale'])
    await more
    await flushPromises()

    expect(uuids(history.rows.value)).toEqual(['r1', 'r2'])
    const next = history.loadMore()
    const again = await take(page(2))
    expect(again.url.searchParams.get('variant_uuid')).toBe('v1')
    again.resolve(['r3'])
    await next
    expect(uuids(history.rows.value)).toEqual(['r1', 'r2', 'r3'])
  })

  it('reports no more rows once every row is loaded', async () => {
    const { history } = await setup({})
    void (await take(page(1))).resolve(['a1'], 1)
    await settled(() => expect(uuids(history.rows.value)).toEqual(['a1']))
    expect(history.hasMore.value).toBe(false)
  })

  it('keeps loaded pages when the tab regains focus or the network reconnects', async () => {
    const { history, cache } = await setup({})
    void (await take(page(1))).resolve(['a1'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['a1']))
    const more = history.loadMore()
    void (await take(page(2))).resolve(['a2'])
    await more
    expect(uuids(history.rows.value)).toEqual(['a1', 'a2'])

    // Long enough away that page 1 is stale.
    for (const entry of cache().getEntries({ key: ['commerce-stock-movements'] })) entry.when = 0
    document.dispatchEvent(new Event('visibilitychange'))
    window.dispatchEvent(new Event('online'))
    await new Promise((r) => setTimeout(r, 100))

    expect(pending.filter((p) => page(1)(p.url))).toHaveLength(0)
    expect(uuids(history.rows.value)).toEqual(['a1', 'a2'])
  })

  it('never shows a row twice when new movements shift the pages', async () => {
    const { history } = await setup({})
    void (await take(page(1))).resolve(['a1', 'a2', 'a3'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['a1', 'a2', 'a3']))

    // Two sales landed meanwhile: offset paging repeats the end of page 1 at the start of page 2.
    const more = history.loadMore()
    void (await take(page(2))).resolve(['a2', 'a3', 'a4'])
    await more

    expect(uuids(history.rows.value)).toEqual(['a1', 'a2', 'a3', 'a4'])
  })

  it('drops a page that arrives after another variant was opened', async () => {
    const { history, filters } = await setup({ variant_uuid: 'v1', write_off: false })
    void (await take(page(1))).resolve(['a1'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['a1']))

    const more = history.loadMore()
    const oldPage2 = await take(page(2))
    filters.value = { variant_uuid: 'v2', write_off: false }
    await flushPromises()
    void (await take(page(1))).resolve(['b1'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['b1']))
    oldPage2.resolve(['a-late'])
    await more
    await flushPromises()

    expect(uuids(history.rows.value)).toEqual(['b1'])
  })

  it('reports a failed page, and clears it when the retry succeeds', async () => {
    const { history } = await setup({})
    void (await take(page(1))).resolve(['a1'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['a1']))

    const failing = history.loadMore()
    ;(await take(page(2))).fail(500)
    await failing
    expect(history.loadMoreFailed.value).toBe(true)
    expect(uuids(history.rows.value)).toEqual(['a1'])

    const retry = history.loadMore()
    void (await take(page(2))).resolve(['a2'])
    await retry
    expect(history.loadMoreFailed.value).toBe(false)
    expect(uuids(history.rows.value)).toEqual(['a1', 'a2'])
  })

  it('ignores a failure from a selection that is no longer current', async () => {
    const { history, filters } = await setup({})
    void (await take(page(1))).resolve(['a1'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['a1']))

    const failing = history.loadMore()
    const old = await take(page(2))
    filters.value = { reason: 'lost' }
    await flushPromises()
    void (await take(page(1))).resolve(['b1'])
    await settled(() => expect(uuids(history.rows.value)).toEqual(['b1']))
    old.fail(500)
    await failing

    expect(history.loadMoreFailed.value).toBe(false)
  })

  it('makes no request while disabled', async () => {
    await setup({}, false)
    await new Promise((r) => setTimeout(r, 100))
    expect(pending).toHaveLength(0)
  })
})
