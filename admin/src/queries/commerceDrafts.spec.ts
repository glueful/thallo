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
})
