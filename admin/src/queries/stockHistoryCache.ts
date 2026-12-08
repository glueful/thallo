import type { useQueryCache } from '@pinia/colada'

/**
 * Marks every stock history list and write-offs summary stale (stock history design, Refresh).
 * Called by every admin action that moves stock: an adjustment, a cancellation (releases reserved
 * stock), a refund (may restock) and a finalized counter sale. Its own module so the order and
 * catalog query modules can use it without importing commerceStock.ts (which imports them).
 */
export function invalidateStockHistory(cache: ReturnType<typeof useQueryCache>): void {
  void cache.invalidateQueries({ key: ['commerce-stock-movements'] })
  void cache.invalidateQueries({ key: ['commerce-stock-write-offs'] })
}
