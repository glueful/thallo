// Tax-inclusive prices: how the admin words tax. An order, draft or invoice is worded by its OWN
// stored `prices_include_tax` (the mode its totals were priced under); a price field by the
// workspace's current setting (what a price typed now will mean).

/** The tax row of an order's totals: a summed "Tax" line, or the tax an inclusive total includes. */
export function taxRowLabel(pricesIncludeTax: boolean): 'Tax' | 'Includes tax' {
  return pricesIncludeTax ? 'Includes tax' : 'Tax'
}

/** A product price field's label; plain "Price" while the workspace's mode is unknown. */
export function priceFieldLabel(
  pricesIncludeTax: boolean | null,
): 'Price (incl. tax)' | 'Price (excl. tax)' | 'Price' {
  if (pricesIncludeTax === null) return 'Price'
  return pricesIncludeTax ? 'Price (incl. tax)' : 'Price (excl. tax)'
}
