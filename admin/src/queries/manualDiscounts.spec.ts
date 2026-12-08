import { describe, it, expect } from 'vitest'
import {
  toManualDiscountInput,
  describeManualDiscount,
  lineDiscountNote,
  totalsBreakdown,
  limitLabel,
  normalizeManualDiscount,
  type ManualDiscount,
} from './manualDiscounts'

// Manual draft discounts (design §3–6): what staff type becomes Commerce's exact input, the
// display text, the notes on a line's total discount, and a totals breakdown whose arithmetic rows
// add up to the total shown — with free shipping's saving kept out of that sum.

const percent = (value: string, reason = 'Damaged box') =>
  toManualDiscountInput({ type: 'percentage', value, reason }, 2)
const amount = (value: string, exponent: number) =>
  toManualDiscountInput({ type: 'amount', value, reason: 'Price match' }, exponent)

const usd = (minor: number) => `$${(minor / 100).toFixed(2)}`

function discount(over: Partial<ManualDiscount> = {}): ManualDiscount {
  return {
    type: 'percentage',
    value: 1000,
    reason: 'Damaged box',
    actor_uuid: 'u1',
    at: '2026-12-08 14:02:00',
    ...over,
  }
}

describe('toManualDiscountInput', () => {
  it('sends a percentage as basis points', () => {
    expect(percent('0.5')).toEqual({
      input: { type: 'percentage', value: 50, reason: 'Damaged box' },
    })
    expect(percent('12.5')).toEqual({
      input: { type: 'percentage', value: 1250, reason: 'Damaged box' },
    })
    expect(percent('100')).toEqual({
      input: { type: 'percentage', value: 10000, reason: 'Damaged box' },
    })
    expect(percent('0.01')).toEqual({
      input: { type: 'percentage', value: 1, reason: 'Damaged box' },
    })
  })

  it('refuses a percentage outside 0.01–100 or with more than two decimals', () => {
    for (const bad of ['0', '0.001', '100.01', '-5', 'ten', '']) {
      const result = percent(bad)
      expect(result, bad).toHaveProperty('error.field', 'value')
    }
  })

  it('sends an amount in minor units for the store currency', () => {
    expect(amount('5', 0)).toEqual({ input: { type: 'amount', value: 5, reason: 'Price match' } })
    expect(amount('5.00', 2)).toEqual({
      input: { type: 'amount', value: 500, reason: 'Price match' },
    })
    expect(amount('1.5', 2)).toEqual({
      input: { type: 'amount', value: 150, reason: 'Price match' },
    })
  })

  it('refuses an amount with too many decimals, or nothing off', () => {
    for (const [bad, exponent] of [
      ['1.5', 0],
      ['1.005', 2],
      ['0', 2],
      ['0.00', 2],
      ['-1', 2],
      ['', 2],
    ] as const) {
      expect(amount(bad, exponent), `${bad}@${exponent}`).toHaveProperty('error.field', 'value')
    }
  })

  it('trims the reason and refuses one that is blank or over 255 characters', () => {
    expect(percent('10', '  Loyal customer  ')).toEqual({
      input: { type: 'percentage', value: 1000, reason: 'Loyal customer' },
    })
    expect(percent('10', '   ')).toHaveProperty('error.field', 'reason')
    expect(percent('10', 'x'.repeat(256))).toHaveProperty('error.field', 'reason')
    expect(percent('10', 'x'.repeat(255))).toHaveProperty('input.reason', 'x'.repeat(255))
  })
})

describe('describeManualDiscount', () => {
  it('writes a percentage or an amount off', () => {
    expect(describeManualDiscount(discount({ value: 1000 }), usd)).toBe('10% off')
    expect(describeManualDiscount(discount({ value: 1250 }), usd)).toBe('12.5% off')
    expect(describeManualDiscount(discount({ value: 50 }), usd)).toBe('0.5% off')
    expect(describeManualDiscount(discount({ type: 'amount', value: 500 }), usd)).toBe('$5.00 off')
  })
})

describe('lineDiscountNote', () => {
  it('names only what the total line discount includes', () => {
    expect(lineDiscountNote({ discount_code: 'HALF', manual_discount: null })).toBe(
      "Includes this item's share of the discount code.",
    )
    expect(lineDiscountNote({ discount_code: null, manual_discount: discount() })).toBe(
      "Includes this item's share of the order discount.",
    )
    expect(lineDiscountNote({ discount_code: 'HALF', manual_discount: discount() })).toBe(
      "Includes this item's share of the discount code and the order discount.",
    )
    expect(lineDiscountNote({ discount_code: null, manual_discount: null })).toBeNull()
  })
})

describe('lineDiscountNote with a free-shipping code', () => {
  // The code waived 5.00 of shipping (discount_total 15.00, of which 10.00 came off merchandise
  // through the order discount): the code gave no line anything, so the note leaves it out.
  const totals = {
    subtotal: 10000,
    shipping_total: 0,
    tax_total: 0,
    discount_total: 1500,
    grand_total: 9000,
    prices_include_tax: false,
  }
  it('leaves the code out', () => {
    expect(
      lineDiscountNote({ ...totals, discount_code: 'FREESHIP', manual_discount: discount() }),
    ).toBe("Includes this item's share of the order discount.")
    expect(
      lineDiscountNote({ ...totals, discount_code: 'FREESHIP', manual_discount: null }),
    ).toBeNull()
  })
})

describe('totalsBreakdown', () => {
  // Merchandise 100, merchandise discounts 10, a free-shipping code worth 5: Commerce returns
  // discount_total 15 and shipping_total 0. "Discounts −15" beside "Shipping 0" would suggest 85.
  const added = (b: ReturnType<typeof totalsBreakdown>) =>
    b.rows.filter((r) => r.added).reduce((sum, r) => sum + r.amount, 0)

  it('adds up to the total when prices exclude tax', () => {
    const b = totalsBreakdown({
      subtotal: 100,
      shipping_total: 0,
      tax_total: 8,
      discount_total: 15,
      grand_total: 98,
      pricesIncludeTax: false,
    })
    expect(b.rows.map((r) => [r.key, r.amount, r.added])).toEqual([
      ['subtotal', 100, true],
      ['merchandise_discounts', -10, true],
      ['shipping', 0, true],
      ['tax', 8, true],
    ])
    expect(added(b)).toBe(98)
    expect(b.total).toBe(98)
    expect(b.savings).toEqual({ total: 15, freeShipping: 5 })
  })

  it('shows included tax without adding it when prices include tax', () => {
    const b = totalsBreakdown({
      subtotal: 100,
      shipping_total: 0,
      tax_total: 15,
      discount_total: 15,
      grand_total: 90,
      pricesIncludeTax: true,
    })
    expect(b.rows.map((r) => [r.key, r.amount, r.added])).toEqual([
      ['subtotal', 100, true],
      ['merchandise_discounts', -10, true],
      ['shipping', 0, true],
      ['tax_included', 15, false],
    ])
    expect(added(b)).toBe(90)
    expect(b.total).toBe(90)
  })

  it('has no savings line without free shipping, and no discount row without a discount', () => {
    const withDiscount = totalsBreakdown({
      subtotal: 100,
      shipping_total: 5,
      tax_total: 0,
      discount_total: 10,
      grand_total: 95,
      pricesIncludeTax: false,
    })
    expect(withDiscount.savings).toBeNull()
    expect(withDiscount.rows.map((r) => r.key)).toContain('merchandise_discounts')

    const plain = totalsBreakdown({
      subtotal: 100,
      shipping_total: 5,
      tax_total: 0,
      discount_total: 0,
      grand_total: 105,
      pricesIncludeTax: false,
    })
    expect(plain.rows.map((r) => r.key)).not.toContain('merchandise_discounts')
    expect(plain.savings).toBeNull()
  })
})

describe('totalsBreakdown: an order whose lines carry no discount figures', () => {
  // Storefront checkouts record no per-line discount (only drafts and marketplace orders do): a
  // 10% code on 100 with shipping 5 and tax 8 must still read 100 − 10 + 5 + 8 = 103, and is not
  // free shipping.
  it('takes merchandise discounts from the totals, so the rows still add up', () => {
    const b = totalsBreakdown({
      subtotal: 10000,
      shipping_total: 500,
      tax_total: 800,
      discount_total: 1000,
      grand_total: 10300,
      pricesIncludeTax: false,
    })
    expect(b.rows.map((r) => [r.key, r.amount])).toEqual([
      ['subtotal', 10000],
      ['merchandise_discounts', -1000],
      ['shipping', 500],
      ['tax', 800],
    ])
    expect(b.rows.filter((r) => r.added).reduce((sum, r) => sum + r.amount, 0)).toBe(10300)
    expect(b.savings).toBeNull()
  })
})

describe('limitLabel', () => {
  it('says the limit in force, or that manual discounts are off', () => {
    expect(limitLabel(10000)).toBeNull()
    expect(limitLabel(2000)).toBe('Store limit: 20% of merchandise')
    expect(limitLabel(1250)).toBe('Store limit: 12.5% of merchandise')
    expect(limitLabel(0)).toBe('Manual discounts are turned off for this store.')
  })
})

describe('normalizeManualDiscount', () => {
  it('keeps a missing or malformed discount as null', () => {
    expect(normalizeManualDiscount(undefined)).toBeNull()
    expect(normalizeManualDiscount(null)).toBeNull()
    expect(normalizeManualDiscount({ type: 'price', value: 5 })).toBeNull()
  })

  it('keeps the recorded fields and the resolved author name', () => {
    expect(
      normalizeManualDiscount({
        type: 'amount',
        value: 500,
        reason: 'Price match',
        actor_uuid: 'u1',
        actor_name: 'Ama Mensah',
        at: '2026-12-08 14:02:00',
      }),
    ).toEqual({
      type: 'amount',
      value: 500,
      reason: 'Price match',
      actor_uuid: 'u1',
      actor_name: 'Ama Mensah',
      at: '2026-12-08 14:02:00',
    })
    expect(normalizeManualDiscount({ type: 'percentage', value: 10, reason: 'r' })).toEqual({
      type: 'percentage',
      value: 10,
      reason: 'r',
      actor_uuid: null,
      at: null,
    })
  })
})
