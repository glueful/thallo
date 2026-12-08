import { describe, it, expect } from 'vitest'
import fixture from '@/__tests__/fixtures/discountEvents.json'
import { discountEventText } from './discountEventText'
import type { CommerceOrderEvent } from '@/queries/commerceOrders'

// Manual draft discounts design §5: the timeline writes discount events out from the event's own
// payload, fed here with real events recorded by Commerce (DiscountActorNamesTest writes the
// fixture), the author's name as the admin mount resolves it.

const usd = (minor: number) => `$${(minor / 100).toFixed(2)}`
const lines = [{ uuid: fixture.line_uuid, product_name: 'Mug', sku: 'MUG-1' }]
const event = (raw: unknown) => raw as CommerceOrderEvent

function withActor(raw: unknown, actorName: string | null): CommerceOrderEvent {
  const e = structuredClone(raw) as CommerceOrderEvent
  if (actorName === null) {
    e.actor_uuid = null
    delete e.actor_name
  } else {
    e.actor_name = actorName
  }
  return e
}

describe('discountEventText', () => {
  it('writes out an item discount being set', () => {
    expect(discountEventText(event(fixture.set), lines, usd)).toBe(
      'Item discount set on Mug (MUG-1): 10% off, $2.00 (Damaged box) by Ama Mensah',
    )
  })

  it('writes out an order discount being set, as an amount', () => {
    expect(discountEventText(event(fixture.order_set), lines, usd)).toBe(
      `Order discount set: $1.00 off, $1.00 (Loyal customer) by ${fixture.order_set.actor_name}`,
    )
  })

  it('writes out a discount being removed, with what it was', () => {
    expect(discountEventText(event(fixture.cleared), lines, usd)).toBe(
      'Item discount removed (was 10% off, Damaged box) by Ama Mensah',
    )
    const order = structuredClone(fixture.cleared) as unknown as CommerceOrderEvent
    order.payload = {
      ...order.payload,
      scope: 'order',
      previous: { type: 'amount', value: 500, reason: 'Price match' },
    }
    expect(discountEventText(order, lines, usd)).toBe(
      'Order discount removed (was $5.00 off, Price match) by Ama Mensah',
    )
  })

  it('names an item no longer on the order as a removed item', () => {
    expect(discountEventText(event(fixture.set), [], usd)).toBe(
      'Item discount set on a removed item: 10% off, $2.00 (Damaged box) by Ama Mensah',
    )
  })

  it('says a deleted author was a former staff member, and leaves a missing author out', () => {
    expect(discountEventText(withActor(fixture.set, 'Former staff member'), lines, usd)).toBe(
      'Item discount set on Mug (MUG-1): 10% off, $2.00 (Damaged box) by Former staff member',
    )
    expect(discountEventText(withActor(fixture.set, null), lines, usd)).toBe(
      'Item discount set on Mug (MUG-1): 10% off, $2.00 (Damaged box)',
    )
  })

  it('leaves every other event to the timeline', () => {
    expect(
      discountEventText(
        {
          uuid: 'e',
          type: 'status:paid',
          payload: null,
          actor_uuid: null,
          visibility: 'internal',
          created_at: null,
        },
        lines,
        usd,
      ),
    ).toBeNull()
  })
})
