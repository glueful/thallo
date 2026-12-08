import { computed, ref, toValue, type MaybeRefOrGetter, type Ref } from 'vue'
import { useQueryCache } from '@pinia/colada'
import { apiErrorDetails } from '@/api/errors'
import { qk } from '@/queries/keys'
import {
  addDraftLine,
  fetchDraft,
  INELIGIBLE_LABELS,
  lookupVariants,
  updateDraftLine,
  type CommerceDraft,
  type VariantLookupItem,
} from '@/queries/commerceDrafts'

// One edit queue per draft (cost plan Task 7, spec §7). Every change to a draft — a scan, a typed
// quantity, a discount, finalize — runs through it one at a time, so each one plans from the
// revision the previous one left behind and two quick scans never race each other into a 409.
//
// A scan is applied exactly once however often it is sent: every send of one scan carries the
// same `operation_id` (glueful/commerce 1.22 replays a repeat instead of applying it again). A lost
// send — no response, a timeout, a 5xx, 408 or 429 — is resent unchanged; a stale revision reloads
// the draft, plans again from what it now holds and resends under the same ID; anything else, or a
// third failure, stops the item where the person can see and retry it. Nothing is dropped silently.

const MAX_SENDS = 3
const SEND_TIMEOUT_MS = 15_000

export interface ScanNotice {
  id: number
  tone: 'error' | 'warning'
  text: string
}

export interface FailedScan {
  id: number
  code: string
  message: string
}

export interface ScanChoice {
  code: string
  items: VariantLookupItem[]
}

type Plan =
  | {
      kind: 'add'
      body: { variant_uuid: string; quantity: 1; expected_revision: number; operation_id: string }
    }
  | {
      kind: 'update'
      lineUuid: string
      body: { quantity: number; expected_revision: number; operation_id: string }
    }

interface ScanItem {
  id: number
  code: string
  operationId: string
  /** Fixed once the code is resolved; a retry skips the lookup. */
  variant: VariantLookupItem | null
  /** The last body sent — a retry resends it before planning again. */
  plan: Plan | null
}

interface DraftQueue {
  tail: Promise<unknown>
  pending: Ref<number>
  /** Scans not yet settled (ordinary edits excluded). */
  scansPending: Ref<number>
  settled: Ref<number>
  notices: Ref<ScanNotice[]>
  failed: Ref<FailedScan[]>
  choice: Ref<ScanChoice | null>
  resolveChoice: ((variantUuid: string | null) => void) | null
  items: Map<number, ScanItem>
}

const queues = new Map<string, DraftQueue>()
let nextId = 1

function queueFor(uuid: string): DraftQueue {
  let q = queues.get(uuid)
  if (!q) {
    q = {
      tail: Promise.resolve(),
      pending: ref(0),
      scansPending: ref(0),
      settled: ref(0),
      notices: ref([]),
      failed: ref([]),
      choice: ref(null),
      resolveChoice: null,
      items: new Map(),
    }
    queues.set(uuid, q)
  }
  return q
}

function operationId(): string {
  const c = globalThis.crypto
  if (c && typeof c.randomUUID === 'function') return `scan:${c.randomUUID()}`
  return `scan:${Date.now().toString(36)}.${Math.random().toString(36).slice(2, 12)}`
}

/** Worth resending unchanged: the request may never have arrived, or arrived and was refused for
 * load rather than content. */
function isTransient(e: unknown): boolean {
  const status = (e as { status?: unknown } | null)?.status
  if (typeof status !== 'number' || status === 0) return true
  return status >= 500 || status === 408 || status === 429
}

function isStaleRevision(e: unknown): boolean {
  return (
    (e as { status?: unknown }).status === 409 && apiErrorDetails(e)?.conflict === 'stale_revision'
  )
}

function messageOf(e: unknown): string {
  return e instanceof Error && e.message !== '' ? e.message : 'Something went wrong.'
}

export function useDraftEditQueue(draftUuid: MaybeRefOrGetter<string | null>) {
  const cache = useQueryCache()
  const uuid = () => toValue(draftUuid)
  const current = computed(() => {
    const id = uuid()
    return id ? queueFor(id) : null
  })

  function notify(q: DraftQueue, tone: ScanNotice['tone'], text: string): void {
    q.notices.value = [...q.notices.value, { id: nextId++, tone, text }].slice(-5)
  }

  async function currentDraft(id: string): Promise<CommerceDraft> {
    const cached = cache.getQueryData(qk.commerceDraft(id)) as CommerceDraft | undefined
    if (cached) return cached
    const fresh = await fetchDraft(id)
    cache.setQueryData(qk.commerceDraft(id), fresh)
    return fresh
  }

  function planFor(draft: CommerceDraft, item: ScanItem): Plan {
    const variant = item.variant!
    const line = (draft.lines ?? []).find(
      (l) => l.variant_uuid === variant.variant_uuid && (l.addons ?? []).length === 0,
    )
    const expected_revision = draft.draft_revision
    if (line) {
      return {
        kind: 'update',
        lineUuid: line.uuid,
        body: { quantity: line.quantity + 1, expected_revision, operation_id: item.operationId },
      }
    }
    return {
      kind: 'add',
      body: {
        variant_uuid: variant.variant_uuid,
        quantity: 1,
        expected_revision,
        operation_id: item.operationId,
      },
    }
  }

  function send(id: string, plan: Plan): Promise<CommerceDraft> {
    const signal =
      typeof AbortSignal.timeout === 'function' ? AbortSignal.timeout(SEND_TIMEOUT_MS) : undefined
    return plan.kind === 'add'
      ? addDraftLine(id, plan.body, { signal })
      : updateDraftLine(id, plan.lineUuid, plan.body, { signal })
  }

  /** Resolves the scanned code to one variant, or says why not and returns null. */
  async function resolve(q: DraftQueue, item: ScanItem): Promise<VariantLookupItem | null> {
    let items: VariantLookupItem[]
    try {
      items = await lookupVariants(item.code)
    } catch (e) {
      notify(q, 'error', `Couldn’t look up ${item.code}: ${messageOf(e)}`)
      return null
    }
    if (items.length === 0) {
      notify(q, 'error', `No product with code ${item.code}`)
      return null
    }
    let picked: VariantLookupItem | undefined = items[0]
    if (items.length > 1) {
      const chosen = await new Promise<string | null>((done) => {
        q.resolveChoice = done
        q.choice.value = { code: item.code, items }
      })
      q.resolveChoice = null
      q.choice.value = null
      picked = items.find((i) => i.variant_uuid === chosen)
      if (!picked) return null
    }
    if (!picked!.admin_draft_eligible) {
      const reason = picked!.admin_draft_ineligible_reason ?? ''
      const label = INELIGIBLE_LABELS[reason] ?? 'Can’t be added to this order.'
      notify(q, 'error', `${picked!.product_name || item.code}: ${label}`)
      return null
    }
    return picked!
  }

  async function apply(q: DraftQueue, id: string, item: ScanItem): Promise<void> {
    if (!item.variant) {
      const variant = await resolve(q, item)
      if (!variant) return
      item.variant = variant
    }

    let lastError: unknown = null
    // True while the last send got no answer: it may have landed.
    let uncertain = false
    let needsReload = false
    for (let attempt = 0; attempt < MAX_SENDS; attempt++) {
      // Planning — and the reload a stale revision asks for — inside the try: a draft that
      // cannot be loaded fails the item where it can be seen, never drops it.
      let plan: Plan
      try {
        if (needsReload) {
          cache.setQueryData(qk.commerceDraft(id), await fetchDraft(id))
          needsReload = false
          item.plan = null
        }
        plan = item.plan ?? planFor(await currentDraft(id), item)
        item.plan = plan
      } catch (e) {
        lastError = e
        if (isTransient(e)) continue
        break
      }

      try {
        const draft = await send(id, plan)
        cache.setQueryData(qk.commerceDraft(id), draft)
        q.items.delete(item.id)
        const quantity = item.variant.quantity
        if (quantity !== null && quantity <= 0) notify(q, 'warning', `Stock shows ${quantity}`)
        return
      } catch (e) {
        lastError = e
        if (isTransient(e)) {
          uncertain = true
          continue
        }
        // A definite answer: nothing was applied (a landed send would have been replayed).
        uncertain = false
        if (isStaleRevision(e)) {
          needsReload = true
          continue
        }
        break
      }
    }
    // A lost last send may have landed. Say so — Retry resends the same operation, which the
    // store replays rather than adds again — and reload so the items show what the order holds.
    const unknown = uncertain
    q.items.set(item.id, item)
    q.failed.value = [
      ...q.failed.value,
      {
        id: item.id,
        code: item.code,
        message: unknown
          ? `Not sure ${item.code} was added. Retry checks it — it won’t be added twice.`
          : `Couldn’t add ${item.code}: ${messageOf(lastError)}`,
      },
    ]
    try {
      cache.setQueryData(qk.commerceDraft(id), await fetchDraft(id))
    } catch {
      // Still unreachable: the page's own draft query shows the load state.
    }
  }

  /** Runs `task` after everything already queued on this draft, then refreshes the draft so the
   * next task plans from the revision this one left. `refresh: false` for a task that ends the
   * draft (finalize, cancel): an ended draft no longer loads, and a reload would replace the
   * page's own conflict panel and Retry with a load error. */
  function run<T>(task: () => Promise<T>, options: { refresh?: boolean } = {}): Promise<T> {
    const id = uuid()
    if (!id) return task()
    const q = queueFor(id)
    q.pending.value++
    const refresh = () =>
      options.refresh === false
        ? Promise.resolve()
        : cache.invalidateQueries({ key: qk.commerceDraft(id) }).catch(() => undefined)
    const result = q.tail
      .then(task)
      .then(
        async (value) => {
          await refresh()
          return value
        },
        async (error: unknown) => {
          await refresh()
          throw error
        },
      )
      .finally(() => {
        q.pending.value--
        q.settled.value++
      })
    q.tail = result.catch(() => undefined)
    return result
  }

  function schedule(q: DraftQueue, id: string, item: ScanItem): void {
    q.pending.value++
    q.scansPending.value++
    q.tail = q.tail
      .then(() => apply(q, id, item))
      .catch(() => undefined)
      .finally(() => {
        q.pending.value--
        q.scansPending.value--
        q.settled.value++
      })
  }

  function enqueueScan(raw: string): void {
    const id = uuid()
    const code = raw.trim()
    if (!id || code === '') return
    schedule(queueFor(id), id, {
      id: nextId++,
      code,
      operationId: operationId(),
      variant: null,
      plan: null,
    })
  }

  function retry(failedId: number): void {
    const id = uuid()
    if (!id) return
    const q = queueFor(id)
    const item = q.items.get(failedId)
    q.failed.value = q.failed.value.filter((f) => f.id !== failedId)
    if (item) schedule(q, id, item)
  }

  function dismissFailed(failedId: number): void {
    const q = current.value
    if (!q) return
    q.items.delete(failedId)
    q.failed.value = q.failed.value.filter((f) => f.id !== failedId)
  }

  function dismissNotice(noticeId: number): void {
    const q = current.value
    if (!q) return
    q.notices.value = q.notices.value.filter((n) => n.id !== noticeId)
  }

  /** The revision the draft is at once everything queued before has run — read it INSIDE a
   * `run()` task, never before queueing it. */
  function revision(fallback: number): number {
    const id = uuid()
    const cached = id
      ? (cache.getQueryData(qk.commerceDraft(id)) as CommerceDraft | undefined)
      : undefined
    return cached?.draft_revision ?? fallback
  }

  function pick(variantUuid: string | null): void {
    current.value?.resolveChoice?.(variantUuid)
  }

  return {
    run,
    revision,
    enqueueScan,
    retry,
    dismissFailed,
    dismissNotice,
    pick,
    pending: computed(() => current.value?.pending.value ?? 0),
    scansPending: computed(() => current.value?.scansPending.value ?? 0),
    settled: computed(() => current.value?.settled.value ?? 0),
    notices: computed(() => current.value?.notices.value ?? []),
    failed: computed(() => current.value?.failed.value ?? []),
    choice: computed(() => current.value?.choice.value ?? null),
  }
}
