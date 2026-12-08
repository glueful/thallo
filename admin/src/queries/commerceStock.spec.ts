import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'

// Stock history data module (stock history plan, Task 3): wire normalizers, reason labels, the
// reference rule (refund restocks carry a REFUND uuid), UTC calendar dates, and the four states of a
// write-off value.

vi.mock('@/runtime/config', () => ({
  runtimeConfig: { apiBase: '/v1/admin' },
}))
vi.mock('@/stores/session', () => ({
  useSessionStore: () => ({ accessToken: null, refresh: vi.fn(), clear: vi.fn() }),
}))

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'content-type': 'application/json' },
  })
}

const row = {
  uuid: 'm1',
  variant_uuid: 'v1',
  product_uuid: 'p1',
  product_name: 'Lamp',
  sku: 'LAMP-1',
  location_uuid: null,
  delta: -2,
  reason: 'damaged',
  reference_uuid: null,
  note: 'cracked',
  created_at: '2026-12-08 09:15:00',
}

let fetchMock: ReturnType<typeof vi.fn>
const realTz = process.env.TZ

beforeEach(() => {
  vi.resetModules()
  fetchMock = vi.fn()
  vi.stubGlobal('fetch', fetchMock)
})
afterEach(() => {
  process.env.TZ = realTz
})

function requestedUrl(call = 0): URL {
  const arg = fetchMock.mock.calls[call]![0] as Request | string
  return new URL(typeof arg === 'string' ? arg : arg.url, 'http://x')
}

describe('fetchStockMovements', () => {
  it('keeps the three cost states and a missing product name', async () => {
    fetchMock.mockResolvedValue(
      json({
        success: true,
        data: [
          { ...row, uuid: 'hidden' },
          { ...row, uuid: 'unknown', unit_cost: null },
          { ...row, uuid: 'zero', unit_cost: 0 },
          { ...row, uuid: 'gone', product_uuid: null, product_name: null, sku: null },
        ],
        total: 4,
      }),
    )
    const { fetchStockMovements } = await import('./commerceStock')
    const { items, total } = await fetchStockMovements({}, 1)
    const [hidden, unknown, zero, gone] = items

    expect(total).toBe(4)
    expect(hidden).not.toHaveProperty('unit_cost')
    expect(unknown!.unit_cost).toBeNull()
    expect(zero!.unit_cost).toBe(0)
    expect(gone!.product_name).toBeNull()
    expect(gone!.sku).toBeNull()
  })

  it('sends only the filters given, with write_off as 1', async () => {
    fetchMock.mockResolvedValue(json({ success: true, data: [], total: 0 }))
    const { fetchStockMovements } = await import('./commerceStock')
    await fetchStockMovements({ write_off: true, from: '2026-12-01', to: '2026-12-08' }, 2)
    const url = requestedUrl()

    expect(url.pathname).toBe('/v1/admin/commerce/stock/movements')
    expect(Object.fromEntries(url.searchParams)).toEqual({
      write_off: '1',
      from: '2026-12-01',
      to: '2026-12-08',
      page: '2',
      per_page: '24',
    })
  })
})

describe('fetchWriteOffs', () => {
  it('maps reasons and totals, keeping hidden cost figures absent', async () => {
    fetchMock.mockResolvedValue(
      json({
        success: true,
        data: {
          reasons: [
            { reason: 'damaged', movement_count: 1, quantity: 2 },
            { reason: 'lost', movement_count: 0, quantity: 0 },
          ],
          totals: { movement_count: 1, quantity: 2 },
        },
      }),
    )
    const { fetchWriteOffs } = await import('./commerceStock')
    const summary = await fetchWriteOffs({ from: '2026-12-01', to: '2026-12-08' })

    expect(Object.fromEntries(requestedUrl().searchParams)).toEqual({
      from: '2026-12-01',
      to: '2026-12-08',
    })
    expect(summary.reasons.map((r) => r.reason)).toEqual(['damaged', 'lost'])
    expect(summary.total.quantity).toBe(2)
    expect(summary.total).not.toHaveProperty('cost_minor')
  })
})

describe('reasons and references', () => {
  it('labels system, built-in and app reasons', async () => {
    const { stockReasonLabel } = await import('./commerceStock')
    expect(stockReasonLabel('order')).toBe('Sale')
    expect(stockReasonLabel('release')).toBe('Released')
    expect(stockReasonLabel('refund_restock')).toBe('Refund restock')
    expect(stockReasonLabel('damaged')).toBe('Damaged')
    expect(stockReasonLabel('received')).toBe('Received from supplier')
    expect(stockReasonLabel('shelf_damage')).toBe('Shelf damage')
  })

  it('links orders and refunds, never a refund as an order', async () => {
    const { movementReference } = await import('./commerceStock')
    const m = (reason: string, reference_uuid: string | null) => ({
      ...row,
      reason,
      reference_uuid,
    })

    expect(movementReference(m('order', 'o1'))).toEqual({ kind: 'order', orderUuid: 'o1' })
    expect(movementReference(m('release', 'o2'))).toEqual({ kind: 'order', orderUuid: 'o2' })
    expect(movementReference(m('refund_restock', 'r1'))).toEqual({
      kind: 'refund',
      refundUuid: 'r1',
    })
    expect(movementReference(m('damaged', 'x1'))).toEqual({ kind: 'none' })
    expect(movementReference(m('transfer_in', 't1'))).toEqual({ kind: 'none' })
    expect(movementReference(m('order', null))).toEqual({ kind: 'none' })
  })

  it('resolves a refund to its order, and tells refusal from failure', async () => {
    const { resolveRefundOrder } = await import('./commerceStock')
    const refund = {
      uuid: 'r1',
      order_uuid: 'o9',
      amount: 100,
      currency: 'USD',
      status: 'completed',
    }

    fetchMock.mockResolvedValueOnce(json({ success: true, data: refund }))
    expect(await resolveRefundOrder('r1')).toEqual({ state: 'order', orderUuid: 'o9' })

    fetchMock.mockResolvedValueOnce(json({ success: false, message: 'Forbidden' }, 403))
    expect(await resolveRefundOrder('r1')).toEqual({ state: 'denied' })

    fetchMock.mockResolvedValueOnce(json({ success: false, message: 'Not found' }, 404))
    expect(await resolveRefundOrder('r1')).toEqual({ state: 'denied' })

    fetchMock.mockResolvedValueOnce(json({ success: false, message: 'Boom' }, 500))
    const failed = await resolveRefundOrder('r1')
    expect(failed.state).toBe('failed')
    fetchMock.mockResolvedValueOnce(json({ success: true, data: refund }))
    expect(await (failed as { retry: () => Promise<unknown> }).retry()).toEqual({
      state: 'order',
      orderUuid: 'o9',
    })

    fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'))
    expect((await resolveRefundOrder('r1')).state).toBe('failed')
  })
})

describe('UTC calendar days', () => {
  it('takes today from the UTC clock', async () => {
    const { utcToday } = await import('./commerceStock')
    expect(utcToday(new Date('2026-12-08T23:59:59Z'))).toBe('2026-12-08')
    expect(utcToday(new Date('2026-12-09T00:00:00Z'))).toBe('2026-12-09')
  })

  it('ignores a browser whose local date is already tomorrow', async () => {
    process.env.TZ = 'Pacific/Auckland'
    const { utcToday } = await import('./commerceStock')
    const noonUtc = new Date('2026-12-08T12:30:00Z')
    expect(noonUtc.getDate()).toBe(9)
    expect(utcToday(noonUtc)).toBe('2026-12-08')
  })

  it('counts the last 30 days as today and the 29 UTC dates before it', async () => {
    const { lastDaysUtc } = await import('./commerceStock')
    expect(lastDaysUtc(30, new Date('2026-12-08T00:10:00Z'))).toEqual({
      from: '2026-11-09',
      to: '2026-12-08',
    })
    expect(lastDaysUtc(30, new Date('2026-03-01T23:50:00Z'))).toEqual({
      from: '2026-01-31',
      to: '2026-03-01',
    })
  })

  it('formats a bare database timestamp as UTC in any browser zone', async () => {
    const { formatMovementTime } = await import('./commerceStock')
    for (const tz of ['America/New_York', 'Pacific/Auckland']) {
      process.env.TZ = tz
      expect(formatMovementTime('2026-12-08 23:30:00')).toBe('2026-12-08 23:30 UTC')
    }
    expect(formatMovementTime('2026-12-08T23:30:00+00:00')).toBe('2026-12-08 23:30 UTC')
    expect(formatMovementTime('2026-12-08T20:30:00-03:00')).toBe('2026-12-08 23:30 UTC')
  })
})

describe('writeOffValue', () => {
  it('has four states, and a known zero is a real zero', async () => {
    const { writeOffValue } = await import('./commerceStock')
    const line = { reason: 'damaged', movement_count: 1, quantity: 3 }

    expect(writeOffValue(line)).toEqual({ state: 'hidden' })
    expect(writeOffValue({ ...line, cost_minor: 0, quantity_without_cost: 0 })).toEqual({
      state: 'known',
      minor: 0,
    })
    expect(writeOffValue({ ...line, cost_minor: 500, quantity_without_cost: 1 })).toEqual({
      state: 'at_least',
      minor: 500,
      missing: 1,
    })
    expect(writeOffValue({ ...line, cost_minor: 0, quantity_without_cost: 3 })).toEqual({
      state: 'unknown',
      missing: 3,
    })
  })
})
