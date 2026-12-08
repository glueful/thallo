import { useQuery } from '@pinia/colada'
import { computed, ref, toValue, watch, type MaybeRefOrGetter } from 'vue'
import { client } from '@/api/client'
import { ApiError, toApiError } from '@/api/errors'
import { STOCK_ADJUST_REASONS } from './commerceCatalog'
import { fetchRefund } from './commerceOrders'
import { qk } from './keys'

// Stock history and write-offs (stock history design; glueful/commerce 1.20). Everything here is
// read through Commerce's admin endpoints, so View commerce and the cost-stripping checks apply.
//
// Cost figures follow the three-state rule used for variant cost: a missing key means the caller
// may not see costs (hidden), `null` means unknown, a number is known (0 is a real zero).

/** One row of `GET /commerce/stock/movements`. `product_*`/`sku` are null when the variant row
 * no longer exists. `created_at` is the database's UTC timestamp, without a zone suffix. */
export interface StockMovement {
  uuid: string
  variant_uuid: string
  product_uuid: string | null
  product_name: string | null
  sku: string | null
  location_uuid: string | null
  delta: number
  reason: string
  reference_uuid: string | null
  note: string | null
  created_at: string
  /** Absent: hidden (no View costs). Null: unknown. */
  unit_cost?: number | null
}

/** One reason's write-off figures, or the total. The two cost figures are absent without View
 * costs. */
export interface WriteOffLine {
  reason: string
  movement_count: number
  quantity: number
  cost_minor?: number
  quantity_without_cost?: number
}

export interface WriteOffSummary {
  reasons: WriteOffLine[]
  total: WriteOffLine
}

/** Filters shared by the history list and the summary. `from`/`to` are inclusive UTC calendar
 * days (`Y-m-d`). The summary ignores `reason` and `write_off`. */
export interface StockFilters {
  variant_uuid?: string
  reason?: string
  write_off?: boolean
  from?: string
  to?: string
}

export const STOCK_HISTORY_PAGE_SIZE = 24

function str(v: unknown): string | null {
  return typeof v === 'string' ? v : null
}

function num(v: unknown): number {
  return typeof v === 'number' ? v : Number(v ?? 0)
}

function normalizeMovement(raw: Record<string, unknown>): StockMovement {
  const movement: StockMovement = {
    uuid: String(raw.uuid ?? ''),
    variant_uuid: String(raw.variant_uuid ?? ''),
    product_uuid: str(raw.product_uuid),
    product_name: str(raw.product_name),
    sku: str(raw.sku),
    location_uuid: str(raw.location_uuid),
    delta: num(raw.delta),
    reason: String(raw.reason ?? ''),
    reference_uuid: str(raw.reference_uuid),
    note: str(raw.note),
    created_at: String(raw.created_at ?? ''),
  }
  if ('unit_cost' in raw) movement.unit_cost = raw.unit_cost === null ? null : num(raw.unit_cost)
  return movement
}

function normalizeWriteOffLine(raw: Record<string, unknown>, reason: string): WriteOffLine {
  const line: WriteOffLine = {
    reason,
    movement_count: num(raw.movement_count),
    quantity: num(raw.quantity),
  }
  if ('cost_minor' in raw) line.cost_minor = num(raw.cost_minor)
  if ('quantity_without_cost' in raw) line.quantity_without_cost = num(raw.quantity_without_cost)
  return line
}

function definedQuery(filters: StockFilters): Record<string, string> {
  const query: Record<string, string> = {}
  if (filters.variant_uuid) query.variant_uuid = filters.variant_uuid
  if (filters.reason) query.reason = filters.reason
  if (filters.write_off) query.write_off = '1'
  if (filters.from) query.from = filters.from
  if (filters.to) query.to = filters.to
  return query
}

/** `GET /commerce/stock/movements`, newest first. */
export async function fetchStockMovements(
  filters: StockFilters,
  page: number,
  perPage = STOCK_HISTORY_PAGE_SIZE,
): Promise<{ items: StockMovement[]; total: number }> {
  const { data, error, response } = await client.GET('/commerce/stock/movements', {
    params: {
      query: { ...definedQuery(filters), page: String(page), per_page: String(perPage) } as never,
    },
  })
  if (error) throw toApiError(error, response)
  const body = data as { data?: unknown; total?: number } | undefined
  const rows = Array.isArray(body?.data) ? body.data : []
  return {
    items: rows.map((r) => normalizeMovement(r as Record<string, unknown>)),
    total: num(body?.total),
  }
}

/** `GET /commerce/stock/write-offs`: every write-off reason (zeros included) and the total. Only
 * `variant_uuid`, `from` and `to` apply. */
export async function fetchWriteOffs(
  filters: Pick<StockFilters, 'variant_uuid' | 'from' | 'to'>,
): Promise<WriteOffSummary> {
  const { variant_uuid, from, to } = filters
  const { data, error, response } = await client.GET('/commerce/stock/write-offs', {
    params: { query: definedQuery({ variant_uuid, from, to }) as never },
  })
  if (error) throw toApiError(error, response)
  const raw = ((data as { data?: unknown } | undefined)?.data ?? {}) as {
    reasons?: unknown
    totals?: unknown
  }
  const reasons = Array.isArray(raw.reasons) ? raw.reasons : []
  return {
    reasons: reasons.map((r) => {
      const line = r as Record<string, unknown>
      return normalizeWriteOffLine(line, String(line.reason ?? ''))
    }),
    total: normalizeWriteOffLine((raw.totals ?? {}) as Record<string, unknown>, 'total'),
  }
}

const SYSTEM_REASON_LABELS: Record<string, string> = {
  order: 'Sale',
  release: 'Released',
  refund_restock: 'Refund restock',
  transfer_in: 'Transfer in',
  transfer_out: 'Transfer out',
}

/** A reason's label: system reasons, then the built-in manual reasons, then any other reason
 * (an app-defined one) humanized: `shelf_damage` → "Shelf damage". */
export function stockReasonLabel(reason: string): string {
  const system = SYSTEM_REASON_LABELS[reason]
  if (system) return system
  const builtIn = STOCK_ADJUST_REASONS.find((r) => r.value === reason)
  if (builtIn) return builtIn.label
  const words = reason.replace(/_+/g, ' ').trim()
  return words === '' ? reason : words.charAt(0).toUpperCase() + words.slice(1)
}

export type MovementReference =
  | { kind: 'order'; orderUuid: string }
  | { kind: 'refund'; refundUuid: string }
  | { kind: 'none' }

/** What a movement's `reference_uuid` points at. Sales and releases record the order; a refund
 * restock records the REFUND, never the order. Manual references are free text: no link. */
export function movementReference(m: StockMovement): MovementReference {
  if (m.reference_uuid === null || m.reference_uuid === '') return { kind: 'none' }
  if (m.reason === 'order' || m.reason === 'release') {
    return { kind: 'order', orderUuid: m.reference_uuid }
  }
  if (m.reason === 'refund_restock') return { kind: 'refund', refundUuid: m.reference_uuid }
  return { kind: 'none' }
}

export type ReferenceResolution =
  | { state: 'order'; orderUuid: string }
  | { state: 'denied' }
  | { state: 'failed'; retry: () => Promise<ReferenceResolution> }

/** The order a refund belongs to, through the authorized refund endpoint. 403 and 404 are
 * `denied` (no link); a server or network failure is `failed`, with a retry. */
export async function resolveRefundOrder(refundUuid: string): Promise<ReferenceResolution> {
  try {
    const refund = await fetchRefund(refundUuid)
    return { state: 'order', orderUuid: refund.order_uuid }
  } catch (e) {
    if (e instanceof ApiError && (e.status === 403 || e.status === 404)) return { state: 'denied' }
    return { state: 'failed', retry: () => resolveRefundOrder(refundUuid) }
  }
}

function ymd(date: Date): string {
  return date.toISOString().slice(0, 10)
}

/** Today's UTC calendar date, from the UTC clock (never the browser's local date). */
export function utcToday(now: Date = new Date()): string {
  return ymd(now)
}

/** The last `days` UTC calendar days: today plus the `days - 1` dates before it. */
export function lastDaysUtc(days: number, now: Date = new Date()): { from: string; to: string } {
  const start = new Date(
    Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate() - (days - 1)),
  )
  return { from: ymd(start), to: utcToday(now) }
}

const BARE_TIMESTAMP = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/

/** A movement's time as `Y-m-d HH:mm UTC`. A bare `Y-m-d H:i:s` (how the database returns it) is
 * UTC by construction; it is never handed to `new Date()`, which would read it as local time. */
export function formatMovementTime(createdAt: string): string {
  const bare = BARE_TIMESTAMP.exec(createdAt.trim())
  if (bare) return `${bare[1]}-${bare[2]}-${bare[3]} ${bare[4]}:${bare[5]} UTC`
  const parsed = new Date(createdAt)
  if (Number.isNaN(parsed.getTime())) return createdAt
  return `${parsed.toISOString().slice(0, 10)} ${parsed.toISOString().slice(11, 16)} UTC`
}

export type WriteOffValue =
  | { state: 'hidden' }
  | { state: 'known'; minor: number }
  | { state: 'at_least'; minor: number; missing: number }
  | { state: 'unknown'; missing: number }

/** How a write-off value reads: hidden without View costs; "Value unknown" when no unit had a
 * cost; "at least" when some did not; otherwise the value, a known zero included. */
export function writeOffValue(line: WriteOffLine): WriteOffValue {
  if (line.cost_minor === undefined) return { state: 'hidden' }
  const missing = line.quantity_without_cost ?? 0
  if (missing <= 0) return { state: 'known', minor: line.cost_minor }
  if (missing >= line.quantity) return { state: 'unknown', missing }
  return { state: 'at_least', minor: line.cost_minor, missing }
}

/**
 * Paginated stock history for one selection of filters. Page 1 is a query keyed by the filters,
 * so invalidating the `'commerce-stock-movements'` prefix (an adjustment does) reloads it; later
 * pages are appended by `loadMore()`.
 *
 * Every page-1 load that STARTS (a filter change, an invalidation, `reload()`) advances a selection
 * token and drops the appended pages. A `loadMore()` response is applied only while its token is
 * still current, so a late page from a previous selection, or from before a reload of the same
 * selection, is never appended.
 */
export function useStockHistory(
  filters: MaybeRefOrGetter<StockFilters>,
  options: { enabled?: MaybeRefOrGetter<boolean> } = {},
) {
  let token = 0
  const extra = ref<StockMovement[]>([])
  const nextPage = ref(2)
  const loadingMore = ref(false)
  /** The last "Load more" failed (the button retries it). */
  const loadMoreFailed = ref(false)

  function startSelection(): void {
    token += 1
    extra.value = []
    nextPage.value = 2
    loadingMore.value = false
    loadMoreFailed.value = false
  }

  const selection = computed(() => ({ ...toValue(filters) }))

  const query = useQuery({
    key: () => qk.commerceStockMovements(selection.value),
    query: () => {
      startSelection()
      return fetchStockMovements(selection.value, 1)
    },
    enabled: () => toValue(options.enabled ?? true),
    // A page-1 refetch starts the selection over, dropping loaded pages: only an invalidation (a
    // stock change) or reload() may do that, never returning to the tab or reconnecting.
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
  })

  // A cached selection may be served without its query running: start over on any key change too.
  watch(
    () => JSON.stringify(selection.value),
    () => startSelection(),
  )

  const rows = computed(() => [...(query.data.value?.items ?? []), ...extra.value])
  const total = computed(() => query.data.value?.total ?? 0)
  const hasMore = computed(() => query.data.value !== undefined && rows.value.length < total.value)
  const loading = computed(() => query.asyncStatus.value === 'loading' || loadingMore.value)

  async function loadMore(): Promise<void> {
    if (!hasMore.value || loadingMore.value) return
    const mine = token
    const pageNumber = nextPage.value
    loadingMore.value = true
    try {
      const result = await fetchStockMovements(selection.value, pageNumber)
      if (mine !== token) return
      // Offset paging: movements recorded since page 1 shift rows into the next page. Skip any
      // row already shown (rows are never removed, so skipping is enough).
      const seen = new Set(rows.value.map((r) => r.uuid))
      extra.value = [...extra.value, ...result.items.filter((r) => !seen.has(r.uuid))]
      nextPage.value = pageNumber + 1
      loadMoreFailed.value = false
    } catch {
      // A failure for a selection that is no longer current is not this list's to report.
      if (mine === token) loadMoreFailed.value = true
    } finally {
      if (mine === token) loadingMore.value = false
    }
  }

  async function reload(): Promise<void> {
    await query.refetch()
  }

  return { rows, total, hasMore, loading, error: query.error, loadMoreFailed, loadMore, reload }
}

/** Write-off totals for the same date range (and variant) as the history. The summary endpoint has
 * no reason filter: the reason filter narrows only the list. */
export function useWriteOffSummary(
  filters: MaybeRefOrGetter<StockFilters>,
  options: { enabled?: MaybeRefOrGetter<boolean> } = {},
) {
  const selection = computed(() => {
    const { variant_uuid, from, to } = toValue(filters)
    return { variant_uuid, from, to }
  })
  return useQuery({
    key: () => qk.commerceStockWriteOffs(selection.value),
    query: () => fetchWriteOffs(selection.value),
    enabled: () => toValue(options.enabled ?? true),
  })
}
