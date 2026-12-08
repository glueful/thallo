import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { createPinia } from 'pinia'
import { PiniaColada, useQueryCache } from '@pinia/colada'

// The draft edit queue (cost plan Task 7, spec §7), over the REAL query layer: fetch is routed by
// URL and method and every request recorded. A scan is applied exactly once: every send of one
// scan carries the same operation_id; a lost or failed send is resent unchanged; a stale revision
// reloads the draft and re-plans; three failures stop the item without dropping it.

vi.mock('@/runtime/config', () => ({ runtimeConfig: { apiBase: '/v1/admin' } }))
vi.mock('@/stores/session', () => ({
  useSessionStore: () => ({ accessToken: null, refresh: vi.fn(), clear: vi.fn() }),
}))

interface Sent {
  method: string
  path: string
  body: Record<string, unknown> | null
}
type Reply = Response | Error | (() => Response | Error)

let sent: Sent[] = []
let lookup: Record<string, unknown[]> = {}
let writes: Reply[] = []
let reloads: Array<Record<string, unknown> | Error> = []
let gate: Promise<void> | null = null

function json(status: number, body: unknown): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'content-type': 'application/json' },
  })
}

function line(variant: string, quantity: number, uuid = `line-${variant}`) {
  return {
    uuid,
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

function draft(revision: number, lines: unknown[] = [], operation?: unknown) {
  return {
    uuid: 'd1',
    status: 'draft',
    draft_revision: revision,
    currency: 'USD',
    lines,
    ...(operation ? { operation } : {}),
  }
}

const ok = (body: unknown) => json(200, { success: true, data: body })
const stale = () =>
  json(409, {
    success: false,
    message: 'This draft changed since you loaded it; reload the draft and retry.',
    error: { code: 409, details: { conflict: 'stale_revision' } },
  })

function item(variant: string, over: Record<string, unknown> = {}) {
  return {
    variant_uuid: variant,
    product_uuid: 'p1',
    product_name: `Product ${variant}`,
    sku: variant.toUpperCase(),
    barcode: null,
    option_values: {},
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
  reloads = []
  gate = null
  vi.stubGlobal(
    'fetch',
    vi.fn(async (input: Request) => {
      const url = new URL(input.url, 'http://x')
      const text = await input.clone().text()
      const body = text === '' ? null : (JSON.parse(text) as Record<string, unknown>)
      sent.push({ method: input.method, path: url.pathname, body })
      if (url.pathname.endsWith('/variants/lookup')) {
        return ok({
          matched_on: 'barcode',
          items: lookup[url.searchParams.get('code') ?? ''] ?? [],
        })
      }
      if (input.method === 'GET' && url.pathname.endsWith('/drafts/d1')) {
        const reload = reloads.shift() ?? draft(1)
        if (reload instanceof Error) throw reload
        return ok(reload)
      }
      if (gate) await gate
      const next = writes.shift()
      const reply = typeof next === 'function' ? next() : next
      if (reply instanceof Error) throw reply
      if (!reply) throw new Error(`unexpected ${input.method} ${url.pathname}`)
      return reply
    }),
  )
})

async function setup(initial: ReturnType<typeof draft> | null = draft(1)) {
  const { useDraftEditQueue } = await import('./useDraftEditQueue')
  const { qk } = await import('@/queries/keys')
  let queue!: ReturnType<typeof useDraftEditQueue>
  let cache!: ReturnType<typeof useQueryCache>
  const Comp = defineComponent({
    setup() {
      queue = useDraftEditQueue(() => 'd1')
      cache = useQueryCache()
      if (initial) cache.setQueryData(qk.commerceDraft('d1'), { ...initial })
      return () => h('div')
    },
  })
  mount(Comp, { global: { plugins: [createPinia(), PiniaColada] } })
  await flushPromises()
  return { queue, cache: () => cache, qk }
}

const lineWrites = () => sent.filter((s) => s.method !== 'GET')
const idle = (queue: { pending: { value: number } }) =>
  vi.waitFor(() => expect(queue.pending.value).toBe(0), { timeout: 3000, interval: 10 })

describe('useDraftEditQueue scans', () => {
  it('two quick Enters on one code are two operations, in order: two units', async () => {
    lookup.A = [item('a')]
    writes = [
      () => ok(draft(2, [line('a', 1)], { id: 'x', line_uuid: 'line-a', replayed: false })),
      () => ok(draft(3, [line('a', 2)], { id: 'y', line_uuid: 'line-a', replayed: false })),
    ]
    const { queue } = await setup()
    queue.enqueueScan(' A ')
    queue.enqueueScan('A')
    await idle(queue)

    const [first, second] = lineWrites()
    expect(first!.method).toBe('POST')
    expect(first!.body).toMatchObject({ variant_uuid: 'a', quantity: 1, expected_revision: 1 })
    expect(second!.method).toBe('PATCH')
    expect(second!.path).toContain('/lines/line-a')
    expect(second!.body).toMatchObject({ quantity: 2, expected_revision: 2 })
    expect(first!.body!.operation_id).toEqual(expect.any(String))
    expect(second!.body!.operation_id).not.toBe(first!.body!.operation_id)
  })

  it('resends a lost send unchanged, with the same operation_id', async () => {
    lookup.A = [item('a')]
    writes = [new TypeError('Failed to fetch'), () => ok(draft(2, [line('a', 1)]))]
    const { queue } = await setup()
    queue.enqueueScan('A')
    await idle(queue)

    const [first, retry] = lineWrites()
    expect(retry!.body).toEqual(first!.body)
    expect(queue.failed.value).toEqual([])
  })

  it('on a stale revision reloads the draft, re-plans and resends with the same ID', async () => {
    lookup.A = [item('a')]
    // Another tab added A meanwhile: the reload shows its line, so the resend is an update.
    reloads = [draft(5, [line('a', 1)])]
    writes = [stale, () => ok(draft(6, [line('a', 2)]))]
    const { queue } = await setup()
    queue.enqueueScan('A')
    await idle(queue)

    const [first, resend] = lineWrites()
    expect(first!.method).toBe('POST')
    expect(resend!.method).toBe('PATCH')
    expect(resend!.body).toMatchObject({ quantity: 2, expected_revision: 5 })
    expect(resend!.body!.operation_id).toBe(first!.body!.operation_id)
  })

  it('stops after three failures without dropping the item, and Retry reuses the ID', async () => {
    lookup.A = [item('a')]
    writes = [
      new TypeError('Failed to fetch'),
      new TypeError('Failed to fetch'),
      new TypeError('Failed to fetch'),
    ]
    const { queue } = await setup()
    queue.enqueueScan('A')
    await idle(queue)

    expect(lineWrites()).toHaveLength(3)
    expect(queue.failed.value).toHaveLength(1)
    expect(queue.failed.value[0]!.code).toBe('A')
    expect(queue.failed.value[0]!.message).toContain('A')
    const id = lineWrites()[0]!.body!.operation_id

    writes = [() => ok(draft(2, [line('a', 1)]))]
    queue.retry(queue.failed.value[0]!.id)
    await idle(queue)
    expect(lineWrites()[3]!.body!.operation_id).toBe(id)
    expect(queue.failed.value).toEqual([])
  })

  it('after three lost sends says it may have been added, and reloads the draft to show it', async () => {
    lookup.A = [item('a')]
    writes = [
      new TypeError('Failed to fetch'),
      new TypeError('Failed to fetch'),
      new TypeError('Failed to fetch'),
    ]
    // The first send landed after all: the reload shows the unit.
    reloads = [draft(2, [line('a', 1)])]
    const { queue, cache, qk } = await setup()
    queue.enqueueScan('A')
    await idle(queue)

    expect(queue.failed.value[0]!.message).toBe(
      'Not sure A was added. Retry checks it — it won’t be added twice.',
    )
    expect(sent.at(-1)).toMatchObject({
      method: 'GET',
      path: '/v1/admin/commerce/orders/drafts/d1',
    })
    expect(
      (cache().getQueryData(qk.commerceDraft('d1')) as { lines: unknown[] }).lines,
    ).toHaveLength(1)
  })

  it('a refused scan says it was not added', async () => {
    lookup.A = [item('a')]
    writes = [() => json(422, { success: false, message: 'Quantity is not available.' })]
    const { queue } = await setup()
    queue.enqueueScan('A')
    await idle(queue)
    expect(queue.failed.value[0]!.message).toBe('Couldn’t add A: Quantity is not available.')
  })

  it('says when no product has the code, and moves on', async () => {
    lookup.B = [item('b')]
    writes = [() => ok(draft(2, [line('b', 1)]))]
    const { queue } = await setup()
    queue.enqueueScan('NOPE')
    queue.enqueueScan('B')
    await idle(queue)

    expect(lineWrites()).toHaveLength(1)
    expect(queue.notices.value.map((n) => n.text)).toContain('No product with code NOPE')
  })

  it('gives the ineligible reason and adds nothing', async () => {
    lookup.A = [
      item('a', { admin_draft_eligible: false, admin_draft_ineligible_reason: 'inactive' }),
    ]
    const { queue } = await setup()
    queue.enqueueScan('A')
    await idle(queue)

    expect(lineWrites()).toHaveLength(0)
    expect(queue.notices.value[0]!.tone).toBe('error')
  })

  it('adds an item whose stock shows 0, with a warning', async () => {
    lookup.A = [item('a', { quantity: 0 })]
    writes = [() => ok(draft(2, [line('a', 1)]))]
    const { queue } = await setup()
    queue.enqueueScan('A')
    await idle(queue)

    expect(lineWrites()).toHaveLength(1)
    expect(queue.notices.value.map((n) => n.text)).toContain('Stock shows 0')
  })

  it('pauses on several matches until one is picked; a dismissed choice moves on', async () => {
    lookup.M = [item('a'), item('b')]
    writes = [() => ok(draft(2, [line('b', 1)]))]
    const { queue } = await setup()
    queue.enqueueScan('M')
    queue.enqueueScan('M')
    await vi.waitFor(() => expect(queue.choice.value?.items).toHaveLength(2))
    expect(lineWrites()).toHaveLength(0)

    queue.pick('b')
    await vi.waitFor(() => expect(lineWrites()).toHaveLength(1))
    expect(lineWrites()[0]!.body).toMatchObject({ variant_uuid: 'b' })
    await vi.waitFor(() => expect(queue.choice.value).not.toBeNull())
    queue.pick(null)
    await idle(queue)
    expect(lineWrites()).toHaveLength(1)
  })

  it('an ordinary edit queued behind a scan waits for it', async () => {
    lookup.A = [item('a')]
    let release!: () => void
    gate = new Promise((r) => (release = r))
    writes = [() => ok(draft(2, [line('a', 1)]))]
    const { queue } = await setup()
    const order: string[] = []
    queue.enqueueScan('A')
    const edit = queue.run(async () => {
      order.push('edit')
    })
    await vi.waitFor(() => expect(lineWrites()).toHaveLength(1))
    expect(order).toEqual([])
    order.push('scan-sent')
    release()
    await edit
    expect(order).toEqual(['scan-sent', 'edit'])
    expect(queue.pending.value).toBe(0)
  })

  it('refreshes the draft after an edit, but not after one that ends it', async () => {
    const { queue, cache, qk } = await setup()
    const spy = vi.spyOn(cache(), 'invalidateQueries')
    await queue.run(async () => 'edit')
    expect(spy).toHaveBeenCalledWith({ key: qk.commerceDraft('d1') })

    spy.mockClear()
    // Finalize/cancel: the draft no longer loads (404), and reloading it would replace the
    // page's conflict panel and Retry with "Couldn't load this draft".
    await queue.run(async () => 'finalized', { refresh: false })
    await expect(
      queue.run(async () => Promise.reject(new Error('lost')), { refresh: false }),
    ).rejects.toThrow('lost')
    expect(spy).not.toHaveBeenCalled()
  })

  it('never drops a scan whose draft cannot be loaded to plan it', async () => {
    lookup.A = [item('a')]
    reloads = [
      new TypeError('Failed to fetch'),
      new TypeError('Failed to fetch'),
      new TypeError('Failed to fetch'),
      new TypeError('Failed to fetch'),
    ]
    const { queue } = await setup(null)
    queue.enqueueScan('A')
    await idle(queue)
    expect(lineWrites()).toEqual([])
    expect(queue.failed.value.map((f) => f.code)).toEqual(['A'])
  })

  it('after a stale revision whose reload fails, reloads again before sending', async () => {
    lookup.A = [item('a')]
    reloads = [new TypeError('Failed to fetch'), draft(5, [line('a', 1)])]
    writes = [stale, () => ok(draft(6, [line('a', 2)]))]
    const { queue } = await setup()
    queue.enqueueScan('A')
    await idle(queue)
    expect(lineWrites()).toHaveLength(2)
    expect(lineWrites()[1]!.body).toMatchObject({ quantity: 2, expected_revision: 5 })
    expect(queue.failed.value).toEqual([])
  })

  it('warns that stock shows none only once the item was added', async () => {
    lookup.A = [item('a', { quantity: 0 })]
    writes = [() => json(422, { success: false, message: 'Nope.' })]
    const { queue } = await setup()
    queue.enqueueScan('A')
    await idle(queue)
    expect(queue.notices.value.map((n) => n.text)).not.toContain('Stock shows 0')
  })

  it('counts scans apart from ordinary edits', async () => {
    lookup.M = [item('a'), item('b')]
    const { queue } = await setup()
    queue.enqueueScan('M')
    const edit = queue.run(async () => undefined)
    await vi.waitFor(() => expect(queue.choice.value).not.toBeNull())
    expect(queue.scansPending.value).toBe(1)
    expect(queue.pending.value).toBe(2)
    queue.pick(null)
    await edit
    expect(queue.scansPending.value).toBe(0)
  })
})
