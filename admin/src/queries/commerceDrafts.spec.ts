import { describe, it, expect, vi, beforeEach } from 'vitest'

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

// The api client captures globalThis.fetch at creation, so stub fetch BEFORE importing the
// fetcher (reset the module graph each test, then dynamic-import after stubbing). Mirrors
// commerceOrders.spec.ts.
describe('commerce drafts query layer', () => {
  beforeEach(() => {
    vi.resetModules()
    vi.stubGlobal('fetch', vi.fn())
  })

  // Tax-inclusive prices: a draft's flag describes the totals stored on it (it changes only when the
  // draft is repriced), so the workspace shows the draft's own flag — never the current setting.
  it("carries the draft's stored prices_include_tax, false when absent", async () => {
    const fetchMock = globalThis.fetch as ReturnType<typeof vi.fn>
    const draft = { uuid: 'd1', status: 'draft', currency: 'USD', draft_revision: 3, lines: [] }
    fetchMock.mockResolvedValueOnce(
      jsonResponse({ success: true, data: { ...draft, prices_include_tax: true } }),
    )
    fetchMock.mockResolvedValueOnce(jsonResponse({ success: true, data: draft }))

    const { fetchDraft } = await import('@/queries/commerceDrafts')
    expect((await fetchDraft('d1')).prices_include_tax).toBe(true)
    expect((await fetchDraft('d1')).prices_include_tax).toBe(false)
  })

  // Manual draft discounts: the order's and each line's instruction, and each line's total
  // discount; a missing discount stays null and a missing line total is 0.
  it('carries manual discounts and line discount amounts', async () => {
    const fetchMock = globalThis.fetch as ReturnType<typeof vi.fn>
    const md = {
      type: 'percentage',
      value: 1000,
      reason: 'Damaged box',
      actor_uuid: 'u1',
      actor_name: 'Ama Mensah',
      at: '2026-12-08 14:02:00',
    }
    fetchMock.mockResolvedValueOnce(
      jsonResponse({
        success: true,
        data: {
          uuid: 'd1',
          status: 'draft',
          currency: 'USD',
          draft_revision: 3,
          manual_discount: md,
          lines: [{ uuid: 'l1', manual_discount: md, discount_amount: 200 }, { uuid: 'l2' }],
        },
      }),
    )

    const { fetchDraft } = await import('@/queries/commerceDrafts')
    const draft = await fetchDraft('d1')
    expect(draft.manual_discount).toEqual(md)
    expect(draft.lines[0]!.manual_discount).toEqual(md)
    expect(draft.lines[0]!.discount_amount).toBe(200)
    expect(draft.lines[1]!.manual_discount).toBeNull()
    expect(draft.lines[1]!.discount_amount).toBe(0)
  })
})
