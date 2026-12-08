import { parseMajorAmountToMinorUnits } from '@/composables/useMoney'

// Manual draft discounts (design §3–6, glueful/commerce 1.22). Pure helpers shared by the draft
// page, the order page and the invoice: the editor's input as Commerce takes it, the display
// text, the notes on a line's total discount, and the totals breakdown.

export type ManualDiscountType = 'amount' | 'percentage'

/** Commerce's input: an amount in minor units, or a percentage in basis points (1–10000). */
export interface ManualDiscountInput {
  type: ManualDiscountType
  value: number
  reason: string
}

/** A recorded manual discount, on a draft or order and on each of its lines. */
export interface ManualDiscount extends ManualDiscountInput {
  actor_uuid: string | null
  /** The author's current name, added by Thallo's admin mount; absent for no recorded author. */
  actor_name?: string
  at: string | null
}

export interface ManualDiscountForm {
  type: ManualDiscountType
  value: string
  reason: string
}

export type ManualDiscountInputResult =
  | { input: ManualDiscountInput }
  | { error: { field: 'value' | 'reason'; message: string } }

export const REASON_MAX = 255

export function toManualDiscountInput(
  form: ManualDiscountForm,
  exponent: number,
): ManualDiscountInputResult {
  const raw = form.value.trim()
  let value: number | null = null
  if (form.type === 'percentage') {
    const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(raw)
    if (match) {
      const bps = Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'))
      value = bps >= 1 && bps <= 10000 ? bps : null
    }
    if (value === null) {
      return {
        error: {
          field: 'value',
          message: 'Enter a percentage from 0.01 to 100, with up to two decimals.',
        },
      }
    }
  } else {
    const minor = parseMajorAmountToMinorUnits(raw, exponent)
    if (minor === null || minor <= 0n) {
      return {
        error: {
          field: 'value',
          message:
            exponent === 0
              ? 'Enter a whole amount above zero.'
              : `Enter an amount above zero, with up to ${exponent} decimals.`,
        },
      }
    }
    value = Number(minor)
  }

  const reason = form.reason.trim()
  if (reason === '') {
    return { error: { field: 'reason', message: 'Give a reason for the discount.' } }
  }
  if ([...reason].length > REASON_MAX) {
    return {
      error: { field: 'reason', message: `Keep the reason to ${REASON_MAX} characters or fewer.` },
    }
  }

  return { input: { type: form.type, value, reason } }
}

/** Basis points as a percentage without trailing zeros: 1250 → "12.5", 1000 → "10". */
export function percentFromBps(bps: number): string {
  const whole = Math.trunc(bps / 100)
  const fraction = String(Math.abs(bps % 100))
    .padStart(2, '0')
    .replace(/0+$/, '')
  return fraction === '' ? String(whole) : `${whole}.${fraction}`
}

/** "10% off" / "$5.00 off". */
export function describeManualDiscount(
  d: Pick<ManualDiscount, 'type' | 'value'>,
  money: (minor: number) => string,
): string {
  return d.type === 'percentage' ? `${percentFromBps(d.value)}% off` : `${money(d.value)} off`
}

/** What a line's total discount holds besides its own discount, naming only what applies. A code
 * whose saving is a shipping waiver (the totals show free shipping) gave the lines nothing, so it
 * is left out; Commerce allows one code per order. */
export function lineDiscountNote(order: {
  discount_code: string | null
  manual_discount: ManualDiscount | null
  subtotal?: number
  shipping_total?: number
  tax_total?: number
  discount_total?: number
  grand_total?: number
  prices_include_tax?: boolean
}): string | null {
  const waivesShipping =
    order.subtotal !== undefined &&
    totalsBreakdown({
      subtotal: order.subtotal,
      shipping_total: order.shipping_total ?? 0,
      tax_total: order.tax_total ?? 0,
      discount_total: order.discount_total ?? 0,
      grand_total: order.grand_total ?? 0,
      pricesIncludeTax: order.prices_include_tax === true,
    }).savings !== null
  const code = order.discount_code !== null && order.discount_code !== '' && !waivesShipping
  const orderDiscount = order.manual_discount !== null
  if (code && orderDiscount) {
    return "Includes this item's share of the discount code and the order discount."
  }
  if (code) return "Includes this item's share of the discount code."
  if (orderDiscount) return "Includes this item's share of the order discount."
  return null
}

export type TotalsRowKey =
  | 'subtotal'
  | 'merchandise_discounts'
  | 'shipping'
  | 'tax'
  | 'tax_included'

export interface TotalsBreakdown {
  /** In order; the `added` rows sum to `total`. */
  rows: Array<{ key: TotalsRowKey; amount: number; added: boolean }>
  total: number
  /** Informational, shown below the total and never added: everything taken off, and the part
   * of it that was free shipping (already out of the shipping row). Null without free shipping. */
  savings: { total: number; freeShipping: number } | null
}

/**
 * The totals breakdown (design §4). `discount_total` includes a free-shipping waiver that
 * `shipping_total` already excludes, so it is never an arithmetic row: merchandise discounts are.
 * They are taken from Commerce's own totals — what subtotal, shipping and any added tax exceed the
 * grand total by — so the rows add up by construction. On an order whose lines record their
 * discounts (drafts and orders finalized from them) that equals Σ line discounts; a storefront
 * checkout records none per line, and still reads right. All amounts in minor units.
 */
export function totalsBreakdown(t: {
  subtotal: number
  shipping_total: number
  tax_total: number
  discount_total: number
  grand_total: number
  pricesIncludeTax: boolean
}): TotalsBreakdown {
  const merchandiseDiscounts =
    t.subtotal + t.shipping_total + (t.pricesIncludeTax ? 0 : t.tax_total) - t.grand_total
  const rows: TotalsBreakdown['rows'] = [{ key: 'subtotal', amount: t.subtotal, added: true }]
  if (merchandiseDiscounts !== 0) {
    rows.push({ key: 'merchandise_discounts', amount: -merchandiseDiscounts, added: true })
  }
  rows.push({ key: 'shipping', amount: t.shipping_total, added: true })
  if (t.pricesIncludeTax) {
    if (t.tax_total !== 0) rows.push({ key: 'tax_included', amount: t.tax_total, added: false })
  } else {
    rows.push({ key: 'tax', amount: t.tax_total, added: true })
  }

  const freeShipping = Math.max(0, t.discount_total - merchandiseDiscounts)
  return {
    rows,
    total: t.grand_total,
    savings: freeShipping > 0 ? { total: t.discount_total, freeShipping } : null,
  }
}

/** The store limit shown beside the discount fields; null when there is none. */
export function limitLabel(bps: number): string | null {
  if (bps >= 10000) return null
  if (bps <= 0) return 'Manual discounts are turned off for this store.'
  return `Store limit: ${percentFromBps(bps)}% of merchandise`
}

/** A wire `manual_discount`, or null when absent or not a discount Commerce records. */
export function normalizeManualDiscount(raw: unknown): ManualDiscount | null {
  if (typeof raw !== 'object' || raw === null) return null
  const r = raw as Record<string, unknown>
  if ((r.type !== 'amount' && r.type !== 'percentage') || typeof r.value !== 'number') return null
  return {
    type: r.type,
    value: r.value,
    reason: typeof r.reason === 'string' ? r.reason : '',
    actor_uuid: typeof r.actor_uuid === 'string' ? r.actor_uuid : null,
    ...(typeof r.actor_name === 'string' ? { actor_name: r.actor_name } : {}),
    at: typeof r.at === 'string' ? r.at : null,
  }
}
