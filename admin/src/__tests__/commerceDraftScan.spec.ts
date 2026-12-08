import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { PiniaColada, useQueryCache } from '@pinia/colada'
import { defineComponent, h } from 'vue'

// The draft scan box (cost plan Task 7, spec §7), over the REAL query layer: a scanner types the
// code and presses Enter; the box clears at once so the next scan can follow, and focus comes back
// to it after every outcome. Several matches pause for a pick; a failure stays on screen with Retry.

vi.mock('@/runtime/config', () => ({ runtimeConfig: { apiBase: '/v1/admin' } }))
vi.mock('@/stores/session', () => ({
  useSessionStore: () => ({ accessToken: null, refresh: vi.fn(), clear: vi.fn() }),
}))

let sent: Array<{ method: string; path: string; body: Record<string, unknown> | null }> = []
let lookup: Record<string, unknown[]> = {}
let writes: Array<() => Response | Error> = []

const json = (status: number, body: unknown) =>
  new Response(JSON.stringify(body), { status, headers: { 'content-type': 'application/json' } })
const ok = (data: unknown) => json(200, { success: true, data })

function draft(revision: number, lines: unknown[] = []) {
  return { uuid: 'd1', status: 'draft', draft_revision: revision, currency: 'USD', lines }
}
function line(variant: string, quantity: number) {
  return {
    uuid: `line-${variant}`,
    variant_uuid: variant,
    product_name: `Product ${variant}`,
    sku: variant.toUpperCase(),
    quantity,
    unit_price: 1000,
    line_total: 1000 * quantity,
    option_values: {},
    addons: [],
  }
}
function item(variant: string, over: Record<string, unknown> = {}) {
  return {
    variant_uuid: variant,
    product_uuid: 'p1',
    product_name: `Product ${variant}`,
    sku: variant.toUpperCase(),
    barcode: null,
    option_values: { Size: variant === 'a' ? 'Small' : 'Large' },
    price: 1000,
    quantity: 10,
    admin_draft_eligible: true,
    admin_draft_ineligible_reason: null,
    ...over,
  }
}

beforeEach(() => {
  vi.resetModules()
  sent = []
  lookup = {}
  writes = []
  vi.stubGlobal(
    'fetch',
    vi.fn(async (input: Request) => {
      const url = new URL(input.url, 'http://x')
      const text = await input.clone().text()
      sent.push({
        method: input.method,
        path: url.pathname,
        body: text === '' ? null : (JSON.parse(text) as Record<string, unknown>),
      })
      if (url.pathname.endsWith('/variants/lookup')) {
        return ok({ matched_on: 'sku', items: lookup[url.searchParams.get('code') ?? ''] ?? [] })
      }
      if (url.pathname.endsWith('/commerce/meta')) {
        return ok({ currency: 'USD', currency_exponent: 2, can_view: true, can_manage: true })
      }
      if (input.method === 'GET') return ok(draft(1))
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

async function mountBox() {
  const DraftScanBox = (await import('@/pages/commerce/orders/components/DraftScanBox.vue')).default
  const { qk } = await import('@/queries/keys')
  const Host = defineComponent({
    setup() {
      useQueryCache().setQueryData(qk.commerceDraft('d1'), draft(1))
      return () => h(DraftScanBox, { draftUuid: 'd1' })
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
const draftRequests = () => sent.filter((s) => !s.path.endsWith('/commerce/meta'))

async function scan(w: VueWrapper, code: string) {
  const input = w.find('[data-test="draft-scan-input"]')
  await input.setValue(code)
  await input.trigger('keydown', { key: 'Enter' })
}

async function mountBoxBeside() {
  const DraftScanBox = (await import('@/pages/commerce/orders/components/DraftScanBox.vue')).default
  const { useDraftEditQueue } = await import('@/composables/useDraftEditQueue')
  const { qk } = await import('@/queries/keys')
  let queue!: ReturnType<typeof useDraftEditQueue>
  const Host = defineComponent({
    setup() {
      useQueryCache().setQueryData(qk.commerceDraft('d1'), draft(1))
      queue = useDraftEditQueue(() => 'd1')
      return () =>
        h('div', [h(DraftScanBox, { draftUuid: 'd1' }), h('input', { 'data-test': 'email' })])
    },
  })
  wrapper = mount(Host, {
    attachTo: document.body,
    global: { plugins: [createPinia(), PiniaColada] },
  })
  await flushPromises()
  return { w: wrapper, queue: () => queue }
}

describe('DraftScanBox', () => {
  it('adds the scanned item, clears the box at once, and keeps focus there', async () => {
    lookup['123'] = [item('a')]
    writes = [() => ok(draft(2, [line('a', 1)]))]
    const w = await mountBox()
    const input = w.find('[data-test="draft-scan-input"]')
    ;(input.element as HTMLInputElement).focus()

    await scan(w, '123')
    expect((input.element as HTMLInputElement).value).toBe('')
    await settled(() => expect(writesSent()).toHaveLength(1))
    expect(writesSent()[0]!.body).toMatchObject({ variant_uuid: 'a', quantity: 1 })
    await settled(() => expect(document.activeElement).toBe(input.element))
  })

  it('ignores an empty Enter', async () => {
    const w = await mountBox()
    await scan(w, '   ')
    await flushPromises()
    expect(draftRequests()).toEqual([])
  })

  it('lists several matches with their options and adds the one picked', async () => {
    lookup.M = [item('a'), item('b')]
    writes = [() => ok(draft(2, [line('b', 1)]))]
    const w = await mountBox()
    await scan(w, 'M')
    await settled(() => expect(w.findAll('[data-test="draft-scan-pick"]')).toHaveLength(2))
    expect(w.find('[data-test="draft-scan-choice"]').text()).toContain('Large')

    await w.findAll('[data-test="draft-scan-pick"]')[1]!.trigger('click')
    await settled(() => expect(writesSent()).toHaveLength(1))
    expect(writesSent()[0]!.body).toMatchObject({ variant_uuid: 'b' })
    await settled(() => expect(w.find('[data-test="draft-scan-choice"]').exists()).toBe(false))
  })

  it('skipping a choice adds nothing', async () => {
    lookup.M = [item('a'), item('b')]
    const w = await mountBox()
    await scan(w, 'M')
    await settled(() => expect(w.find('[data-test="draft-scan-skip"]').exists()).toBe(true))
    await w.find('[data-test="draft-scan-skip"]').trigger('click')
    await settled(() => expect(w.find('[data-test="draft-scan-choice"]').exists()).toBe(false))
    expect(writesSent()).toEqual([])
  })

  it('says when no product has the code', async () => {
    const w = await mountBox()
    await scan(w, 'NOPE')
    await settled(() =>
      expect(w.find('[data-test="draft-scan-notice"]').text()).toContain(
        'No product with code NOPE',
      ),
    )
  })

  it('warns when stock shows none, and still adds the item', async () => {
    lookup.A = [item('a', { quantity: 0 })]
    writes = [() => ok(draft(2, [line('a', 1)]))]
    const w = await mountBox()
    await scan(w, 'A')
    await settled(() => expect(writesSent()).toHaveLength(1))
    await settled(() =>
      expect(w.find('[data-test="draft-scan-notice"]').text()).toContain('Stock shows 0'),
    )
  })

  it('says how many changes are still being processed', async () => {
    lookup.A = [item('a')]
    let release!: () => void
    const held = new Promise<void>((r) => (release = r))
    writes = [() => ok(draft(2, [line('a', 1)])), () => ok(draft(3, [line('a', 2)]))]
    const w = await mountBox()
    const fetchMock = vi.mocked(fetch)
    const real = fetchMock.getMockImplementation()!
    fetchMock.mockImplementation(async (input) => {
      if ((input as Request).method !== 'GET') await held
      return real(input as Request)
    })
    await scan(w, 'A')
    await scan(w, 'A')
    await settled(() =>
      expect(w.find('[data-test="draft-scan-pending"]').text()).toBe('Processing 2…'),
    )
    release()
    await settled(() => expect(w.find('[data-test="draft-scan-pending"]').exists()).toBe(false))
  })

  it('keeps a failed scan on screen, and Retry adds it', async () => {
    lookup.A = [item('a')]
    writes = [
      () => json(422, { success: false, message: 'Quantity is not available.' }),
      () => ok(draft(2, [line('a', 1)])),
    ]
    const w = await mountBox()
    await scan(w, 'A')
    await settled(() => expect(w.find('[data-test="draft-scan-failed"]').exists()).toBe(true))
    expect(w.find('[data-test="draft-scan-failed"]').text()).toContain(
      'Couldn’t add A: Quantity is not available.',
    )

    await w.find('[data-test="draft-scan-retry"]').trigger('click')
    await settled(() => expect(writesSent()).toHaveLength(2))
    await flushPromises()
    expect(w.find('[data-test="draft-scan-failed"]').exists()).toBe(false)
    expect(writesSent()[1]!.body!.operation_id).toBe(writesSent()[0]!.body!.operation_id)
  })

  it('leaves focus where the person is typing when another edit finishes', async () => {
    const { w, queue } = await mountBoxBeside()
    const email = w.find('[data-test="email"]').element as HTMLInputElement
    email.focus()
    await queue().run(async () => undefined)
    await flushPromises()
    await new Promise((r) => setTimeout(r, 20))
    expect(document.activeElement).toBe(email)
  })

  it('says other changes wait while a choice is open', async () => {
    lookup.M = [item('a'), item('b')]
    const w = await mountBox()
    await scan(w, 'M')
    await settled(() =>
      expect(w.find('[data-test="draft-scan-choice"]').text()).toContain(
        'Other changes to this order wait until you pick.',
      ),
    )
  })

  it('counts only scans as processing, not other edits to the order', async () => {
    const { w, queue } = await mountBoxBeside()
    let release!: () => void
    const edit = queue().run(() => new Promise<void>((r) => (release = r)))
    await flushPromises()
    expect(w.find('[data-test="draft-scan-pending"]').exists()).toBe(false)
    release()
    await edit
  })
})
