import { describe, it, expect, vi, beforeEach } from 'vitest'
import {
  barcodeError,
  buildStockAdjustPayload,
  buildVariantPayload,
  parseCostInput,
} from '@/queries/commerceCatalog'

// Cost and barcode on variants (cost, barcode and scanning plan, Task 5). `buildVariantPayload` is
// the one place that decides whether `cost_price` is sent; `buildStockAdjustPayload` does the same
// for a receipt's `unit_cost`. Without Edit costs neither key is ever sent, whatever the form holds.

vi.mock('@/runtime/config', () => ({
  runtimeConfig: { apiBase: '/v1/admin' },
}))
vi.mock('@/stores/session', () => ({
  useSessionStore: () => ({ accessToken: null, refresh: vi.fn(), clear: vi.fn() }),
}))

const edit = { canEditCost: true, exponent: 2 }
const noEdit = { canEditCost: false, exponent: 2 }

describe('buildVariantPayload', () => {
  it('omits cost from every payload without edit', () => {
    const update = buildVariantPayload({ sku: 'A', price: 100, cost: '3.00' }, noEdit)
    const create = buildVariantPayload(
      { sku: 'A', price: 100, currency: 'USD', cost: '3.00' },
      noEdit,
    )
    const receipt = buildStockAdjustPayload(
      { delta: 5, reason: 'received', unitCost: '1.20' },
      noEdit,
    )

    expect(update).not.toHaveProperty('cost_price')
    expect(create).not.toHaveProperty('cost_price')
    expect(receipt).not.toHaveProperty('unit_cost')
    expect(update).toEqual({ sku: 'A', price: 100 })
  })

  it('never passes a cost_price the caller put on the form without edit', () => {
    const payload = buildVariantPayload({ sku: 'A', cost_price: 300 }, noEdit)
    expect(payload).not.toHaveProperty('cost_price')
  })

  it('sends null when an editor empties cost', () => {
    expect(buildVariantPayload({ sku: 'A', cost: '' }, edit).cost_price).toBeNull()
    expect(buildVariantPayload({ sku: 'A', cost: '   ' }, edit).cost_price).toBeNull()
    expect(buildVariantPayload({ sku: 'A', cost: '0' }, edit).cost_price).toBe(0)
    expect(buildVariantPayload({ sku: 'A', cost: '3.00' }, edit).cost_price).toBe(300)
  })

  it('leaves cost out when the form has no cost field', () => {
    expect(buildVariantPayload({ sku: 'A' }, edit)).not.toHaveProperty('cost_price')
  })

  it('refuses an unparseable cost rather than send a wrong one', () => {
    expect(() => buildVariantPayload({ sku: 'A', cost: '1.234' }, edit)).toThrow()
    expect(() =>
      buildVariantPayload({ sku: 'A', cost: '3.00' }, { ...edit, exponent: null }),
    ).toThrow()
  })

  it('sends empty string to clear barcode', () => {
    expect(
      buildVariantPayload({ sku: 'A', barcode: '', initialBarcode: '400638' }, noEdit),
    ).toEqual({
      sku: 'A',
      barcode: '',
    })
  })

  it('sends a changed barcode trimmed, and leaves an unchanged one out', () => {
    expect(
      buildVariantPayload({ barcode: ' 4006381333931 ', initialBarcode: null }, noEdit).barcode,
    ).toBe('4006381333931')
    expect(
      buildVariantPayload({ barcode: '4006381333931', initialBarcode: '4006381333931' }, noEdit),
    ).not.toHaveProperty('barcode')
    // A new variant with no barcode sends none.
    expect(buildVariantPayload({ sku: 'A', barcode: '' }, noEdit)).not.toHaveProperty('barcode')
  })
})

describe('buildStockAdjustPayload', () => {
  it('sends the unit cost of a receipt for an editor', () => {
    expect(
      buildStockAdjustPayload({ delta: 5, reason: 'received', unitCost: '1.20' }, edit),
    ).toEqual({
      delta: 5,
      reason: 'received',
      unit_cost: 120,
    })
  })

  it('never sends unit_cost for a reason other than received', () => {
    expect(
      buildStockAdjustPayload({ delta: 5, reason: 'found', unitCost: '1.20' }, edit),
    ).not.toHaveProperty('unit_cost')
  })

  it('leaves unit_cost out when the editor leaves it blank', () => {
    expect(
      buildStockAdjustPayload({ delta: 5, reason: 'received', unitCost: '' }, edit),
    ).not.toHaveProperty('unit_cost')
  })
})

describe('cost and barcode input rules', () => {
  it('parses cost in major units', () => {
    expect(parseCostInput('', 2)).toBeNull()
    expect(parseCostInput('2.50', 2)).toBe(250)
    expect(parseCostInput('-1', 2)).toBe('invalid')
    expect(parseCostInput('abc', 2)).toBe('invalid')
  })

  it('accepts up to 64 printable characters', () => {
    expect(barcodeError('')).toBeNull()
    expect(barcodeError('4006381333931')).toBeNull()
    expect(barcodeError('x'.repeat(64))).toBeNull()
    expect(barcodeError('x'.repeat(65))).not.toBeNull()
    expect(barcodeError('4006\u0007381')).not.toBeNull()
    expect(barcodeError('café')).not.toBeNull()
    // Commerce refuses spaces inside a barcode; the form says so before it submits.
    expect(barcodeError('123 456')).not.toBeNull()
    expect(barcodeError(' 123456 ')).toBeNull()
  })
})

describe('variant normalizer', () => {
  beforeEach(() => {
    vi.resetModules()
    vi.stubGlobal('fetch', vi.fn())
  })

  it('keeps the three cost states', async () => {
    const fetchMock = globalThis.fetch as ReturnType<typeof vi.fn>
    const base = { sku: 'S', price: 100, currency: 'USD', status: 'active', position: 0 }
    fetchMock.mockResolvedValue(
      new Response(
        JSON.stringify({
          success: true,
          data: {
            uuid: 'p1',
            slug: 'p',
            name: 'P',
            variants: [
              { ...base, uuid: 'hidden' },
              { ...base, uuid: 'unknown', cost_price: null, barcode: null },
              { ...base, uuid: 'free', cost_price: 0, barcode: '4006381333931' },
            ],
          },
        }),
        { status: 200, headers: { 'content-type': 'application/json' } },
      ),
    )
    const { fetchProduct } = await import('@/queries/commerceCatalog')
    const product = await fetchProduct('p1')
    const [hidden, unknown, free] = product.variants

    expect(hidden).not.toHaveProperty('cost_price')
    expect(hidden?.cost_price).toBeUndefined()
    expect(hidden?.barcode).toBeNull()
    expect(unknown?.cost_price).toBeNull()
    expect(free?.cost_price).toBe(0)
    expect(free?.barcode).toBe('4006381333931')
  })
})
