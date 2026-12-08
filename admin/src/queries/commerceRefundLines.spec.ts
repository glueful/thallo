import { describe, it, expect, vi } from 'vitest'
import type { CommerceOrder, CommerceOrderLine, CommerceRefund } from './commerceOrders'

// Refund line attribution (cost plan Task 8, spec §9): what each line has left to return, how much
// shipping is left to refund, and the `lines` a refund sends. Both bounds count every NON-FAILED
// refund (pending included), as Commerce's own bound does.

vi.mock('@/runtime/config', () => ({ runtimeConfig: { apiBase: '/v1/admin' } }))
vi.mock('@/stores/session', () => ({
  useSessionStore: () => ({ accessToken: null, refresh: vi.fn(), clear: vi.fn() }),
}))

function line(uuid: string, quantity: number): CommerceOrderLine {
  return {
    uuid,
    product_name: `Item ${uuid}`,
    sku: uuid.toUpperCase(),
    quantity,
    unit_price: 1000,
    line_total: 1000 * quantity,
    option_values: {},
    addons: [],
    discount_amount: 0,
    manual_discount: null,
  }
}

function order(lines: CommerceOrderLine[], shipping = 500): CommerceOrder {
  return { lines, shipping_total: shipping } as unknown as CommerceOrder
}

function refund(
  amount: number,
  lines: Array<[string, number, number]> = [],
  status = 'completed',
): CommerceRefund {
  return {
    amount,
    status,
    lines: lines.map(([order_line_uuid, quantity, lineAmount]) => ({
      order_line_uuid,
      quantity,
      amount: lineAmount,
    })),
  } as unknown as CommerceRefund
}

function row(over: Record<string, unknown> = {}) {
  return {
    order_line_uuid: 'a',
    label: 'Item a',
    returnable: 3,
    quantity: '',
    amount: '',
    restock: false,
    ...over,
  }
}

describe('returnableByLine', () => {
  it('subtracts units on completed and pending refunds, never failed ones', async () => {
    const { returnableByLine } = await import('./commerceOrders')
    const left = returnableByLine(order([line('a', 3), line('b', 1)]), [
      refund(1000, [['a', 1, 1000]]),
      refund(1000, [['a', 1, 1000]], 'pending'),
      refund(1000, [['a', 1, 1000]], 'failed'),
    ])
    expect(left).toEqual({ a: 1, b: 1 })
  })

  it('never goes below zero', async () => {
    const { returnableByLine } = await import('./commerceOrders')
    expect(returnableByLine(order([line('a', 1)]), [refund(2000, [['a', 2, 2000]])])).toEqual({
      a: 0,
    })
  })
})

describe('remainingShipping', () => {
  it('subtracts what earlier refunds left unassigned', async () => {
    const { remainingShipping } = await import('./commerceOrders')
    expect(remainingShipping(order([line('a', 1)], 500), [refund(300)])).toBe(200)
  })

  it('an older refund that went past shipping leaves 0, never a negative', async () => {
    const { remainingShipping } = await import('./commerceOrders')
    expect(remainingShipping(order([line('a', 1)], 500), [refund(800)])).toBe(0)
  })

  it('a refund fully assigned to lines takes nothing from shipping; a failed one is ignored', async () => {
    const { remainingShipping } = await import('./commerceOrders')
    expect(
      remainingShipping(order([line('a', 1)], 500), [
        refund(1000, [['a', 1, 1000]]),
        refund(400, [], 'failed'),
      ]),
    ).toBe(500)
  })
})

describe('buildRefundLines', () => {
  it('sends a money-only line as quantity 0 with no restock', async () => {
    const { buildRefundLines } = await import('./commerceOrders')
    expect(buildRefundLines([row({ amount: '2.50' })], 2)).toEqual({
      lines: [{ order_line_uuid: 'a', quantity: 0, amount: 250 }],
      total: 250,
    })
  })

  it('leaves out a line with nothing entered', async () => {
    const { buildRefundLines } = await import('./commerceOrders')
    expect(
      buildRefundLines([row({ quantity: '1', amount: '10' }), row({ order_line_uuid: 'b' })], 2),
    ).toEqual({ lines: [{ order_line_uuid: 'a', quantity: 1, amount: 1000 }], total: 1000 })
  })

  it('restocks only a line with returned items', async () => {
    const { buildRefundLines } = await import('./commerceOrders')
    expect(
      buildRefundLines(
        [
          row({ quantity: '1', amount: '10', restock: true }),
          row({ order_line_uuid: 'b', amount: '5', restock: true }),
        ],
        2,
      ),
    ).toEqual({
      lines: [
        { order_line_uuid: 'a', quantity: 1, amount: 1000, restock: true },
        { order_line_uuid: 'b', quantity: 0, amount: 500 },
      ],
      total: 1500,
    })
  })

  it('sends a returned line with no money (a return refunded elsewhere)', async () => {
    const { buildRefundLines } = await import('./commerceOrders')
    expect(buildRefundLines([row({ quantity: '2' })], 2)).toEqual({
      lines: [{ order_line_uuid: 'a', quantity: 2, amount: 0 }],
      total: 0,
    })
  })

  it.each([
    [{ quantity: '4' }, 'Item a: only 3 left to return.'],
    [{ quantity: '1.5' }, 'Item a: enter a whole number of returned items.'],
    [{ quantity: '-1' }, 'Item a: enter a whole number of returned items.'],
    [{ amount: '1.234' }, 'Item a: enter a valid amount.'],
  ])('refuses %j', async (over, message) => {
    const { buildRefundLines } = await import('./commerceOrders')
    expect(buildRefundLines([row(over)], 2)).toEqual({ error: message })
  })
})
