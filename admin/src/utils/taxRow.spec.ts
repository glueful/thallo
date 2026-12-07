import { describe, it, expect } from 'vitest'
import { priceFieldLabel, taxRowLabel } from '@/utils/taxRow'

describe('taxRow', () => {
  it("names the tax row by the order's own price mode", () => {
    expect(taxRowLabel(false)).toBe('Tax')
    expect(taxRowLabel(true)).toBe('Includes tax')
  })

  it("names a price field by the workspace's price mode, plainly while it is unknown", () => {
    expect(priceFieldLabel(true)).toBe('Price (incl. tax)')
    expect(priceFieldLabel(false)).toBe('Price (excl. tax)')
    expect(priceFieldLabel(null)).toBe('Price')
  })
})
