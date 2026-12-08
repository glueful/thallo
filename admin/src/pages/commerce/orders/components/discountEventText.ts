import type { CommerceOrderEvent } from '@/queries/commerceOrders'
import { describeManualDiscount, type ManualDiscountType } from '@/queries/manualDiscounts'

// Manual draft discounts design §5: a discount event written out for the timeline, from the
// event's own payload (`scope`, `type`, `value`, `reason`, `amount`, `previous`). The author is
// the name Thallo's admin mount resolved — "Former staff member" for a deleted user — and an
// event with no recorded author ends without "by …".

interface LineRef {
  uuid: string
  product_name: string
  sku: string
}

function isType(v: unknown): v is ManualDiscountType {
  return v === 'amount' || v === 'percentage'
}

function asRecord(v: unknown): Record<string, unknown> | null {
  return typeof v === 'object' && v !== null && !Array.isArray(v)
    ? (v as Record<string, unknown>)
    : null
}

export function discountEventText(
  event: CommerceOrderEvent,
  lines: readonly LineRef[],
  money: (minor: number) => string,
): string | null {
  if (event.type !== 'draft_discount_set' && event.type !== 'draft_discount_cleared') return null
  const p = asRecord(event.payload)
  if (!p) return null

  const scope = typeof p.scope === 'string' ? p.scope : 'order'
  const isOrder = scope === 'order'
  const by = event.actor_name ? ` by ${event.actor_name}` : ''

  if (event.type === 'draft_discount_set') {
    if (!isType(p.type) || typeof p.value !== 'number') return null
    const what = describeManualDiscount({ type: p.type, value: p.value }, money)
    const amount = typeof p.amount === 'number' ? `, ${money(p.amount)}` : ''
    const reason = typeof p.reason === 'string' && p.reason !== '' ? ` (${p.reason})` : ''
    if (isOrder) return `Order discount set: ${what}${amount}${reason}${by}`
    const line = lines.find((l) => l.uuid === scope)
    const target = line ? `${line.product_name} (${line.sku})` : 'a removed item'
    return `Item discount set on ${target}: ${what}${amount}${reason}${by}`
  }

  const previous = asRecord(p.previous)
  const was =
    previous && isType(previous.type) && typeof previous.value === 'number'
      ? [
          describeManualDiscount({ type: previous.type, value: previous.value }, money),
          ...(typeof previous.reason === 'string' && previous.reason !== ''
            ? [previous.reason]
            : []),
        ].join(', ')
      : null
  return `${isOrder ? 'Order' : 'Item'} discount removed${was ? ` (was ${was})` : ''}${by}`
}
