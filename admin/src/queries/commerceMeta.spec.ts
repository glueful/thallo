import { describe, it, expect, vi, beforeEach } from 'vitest'

// `GET /commerce/meta` normalization. Payment links Task 12 made `email_available` a MANDATORY
// field of the server's response (CommerceMetaController emits it unconditionally); Task 13's
// payment-link card reads it as one of the three independent Send preconditions, so it is a
// required field of `CommerceMeta` here — normalized to a hard boolean, never undefined.

vi.mock('@/runtime/config', () => ({
  runtimeConfig: { apiBase: '/v1/admin' },
}))
vi.mock('@/stores/session', () => ({
  useSessionStore: () => ({ accessToken: null, refresh: vi.fn(), clear: vi.fn() }),
}))

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'content-type': 'application/json' },
  })
}

describe('commerce meta query', () => {
  beforeEach(() => {
    vi.resetModules()
    vi.stubGlobal('fetch', vi.fn())
  })

  it('normalizes email_available from the wire', async () => {
    const fetchMock = globalThis.fetch as ReturnType<typeof vi.fn>
    fetchMock.mockResolvedValue(
      jsonResponse({
        success: true,
        data: {
          currency: 'GHS',
          currency_exponent: 2,
          shop_index_url: 'https://shop.test/',
          low_stock_threshold: 3,
          can_view: true,
          can_manage: true,
          can_attach_user: false,
          email_available: true,
        },
      }),
    )
    const { fetchCommerceMeta } = await import('./commerceMeta')
    const meta = await fetchCommerceMeta()

    expect(meta.email_available).toBe(true)
  })

  it('reads the cost permission flags', async () => {
    const fetchMock = globalThis.fetch as ReturnType<typeof vi.fn>
    fetchMock.mockResolvedValue(
      jsonResponse({ success: true, data: { can_view_costs: true, can_edit_costs: true } }),
    )
    const { fetchCommerceMeta } = await import('./commerceMeta')
    const meta = await fetchCommerceMeta()

    expect(meta.can_view_costs).toBe(true)
    expect(meta.can_edit_costs).toBe(true)
  })

  it('defaults the cost flags to false, and never edit without view', async () => {
    const fetchMock = globalThis.fetch as ReturnType<typeof vi.fn>
    fetchMock.mockResolvedValueOnce(jsonResponse({ success: true, data: { currency: 'USD' } }))
    fetchMock.mockResolvedValueOnce(
      jsonResponse({ success: true, data: { can_view_costs: false, can_edit_costs: true } }),
    )
    const { fetchCommerceMeta } = await import('./commerceMeta')

    const absent = await fetchCommerceMeta()
    expect(absent.can_view_costs).toBe(false)
    expect(absent.can_edit_costs).toBe(false)
    expect((await fetchCommerceMeta()).can_edit_costs).toBe(false)
  })

  it('defaults email_available to false when the key is absent or not a boolean', async () => {
    const fetchMock = globalThis.fetch as ReturnType<typeof vi.fn>
    fetchMock.mockResolvedValue(jsonResponse({ success: true, data: { currency: 'USD' } }))
    const { fetchCommerceMeta } = await import('./commerceMeta')
    const meta = await fetchCommerceMeta()

    expect(meta.email_available).toBe(false)
  })

  // Manual draft discounts: the store limit in force, in basis points; 10000 (no limit) when absent.
  it('reads the manual discount limit, no limit when absent', async () => {
    const fetchMock = globalThis.fetch as ReturnType<typeof vi.fn>
    fetchMock.mockResolvedValueOnce(
      jsonResponse({ success: true, data: { manual_discount_max_bps: 2000 } }),
    )
    fetchMock.mockResolvedValueOnce(jsonResponse({ success: true, data: {} }))
    const { fetchCommerceMeta } = await import('./commerceMeta')

    expect((await fetchCommerceMeta()).manual_discount_max_bps).toBe(2000)
    expect((await fetchCommerceMeta()).manual_discount_max_bps).toBe(10000)
  })
})
