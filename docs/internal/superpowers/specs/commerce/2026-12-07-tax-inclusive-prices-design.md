# Tax-inclusive prices, per workspace — design

Status: agreed in chat 2026-12-07; amended after plan review the same day (cache, stored modes in the admin, price inventory, default wording). Phase 3, feature 1, of the framework 1.106 / extensions update plan.

## Intent

A shop can enter its prices with tax already in them: a 12.00 item at 20% VAT costs 12.00 at
checkout, of which 2.00 is tax, instead of 14.40. Each workspace chooses this for itself. Commerce
1.18 already does the arithmetic (`commerce.tax.prices_include_tax`, read through
`CommerceSettingsOverride`, frozen on each order as `prices_include_tax`). Thallo has to expose the
switch and make every screen that shows money say which kind of price it is.

## Goals

- A per-workspace switch on Store settings, beside the tax rate.
- With the switch on, totals read as "includes X tax", never as a Tax line added to the total.
- Shoppers see the price includes tax on product pages; staff see what to type in the price field.
- Orders keep the mode they were placed under; old orders show exactly as they do today.

## Non-goals

- A tax mode per product or per variant (commerce prices per order).
- Changing or migrating existing product prices when the switch flips.
- Marketplace seller screens.

## Anti-goals

- Turning the switch on for anyone by default: existing prices were entered without tax, so the
  switch silently cuts every price by the tax rate.
- A total whose visible rows don't add up to it.

## Approaches

1. **Per-workspace switch in Store settings, off by default, mode-aware labels (chosen).** Uses
   commerce's setting and Thallo's existing per-workspace settings store; small.
2. Tax mode per product. Commerce decides per order, so this would mean changing commerce. Rejected.
3. `.env` only (`COMMERCE_TAX_PRICES_INCLUDE_TAX`). Applies to every workspace at once. Rejected
   as the only control; it stays the fallback default, as for every store setting.

## Design

### The setting
- Add `commerce.tax.prices_include_tax` to `SettingsStoreCommerceOverride::EDITABLE_KEYS`
  (packages/thallo-commerce/src/Settings). Values are per workspace already.
- `CommerceSettingsController` handles it as a boolean, like `commerce.invoice.show_tax_id`:
  validated, effective value from the store, default from config (`false`).
- Admin Store settings (`admin/src/pages/commerce/settings/components/StorePanel.vue`): a switch
  "Prices include tax" under the tax rate, with: "Prices you enter include tax. Turning this on
  doesn't change your product prices; check them afterwards."
- `false` unless configured otherwise through the environment (`COMMERCE_TAX_PRICES_INCLUDE_TAX`); a stored per-workspace value always wins, `false` included.

### Storefront (packages/thallo-commerce)
- **Checkout** (`templates/shop/checkout.twig`, `assets/shop.js`): the quote response gains
  `prices_include_tax` (Thallo's checkout controller reads `CommerceSettings::pricesIncludeTax()`
  in the same request as the quote). With it on, there is no Tax row; under Total: "Includes X
  tax". shop.js patches the same region when a new quote arrives, in either mode. Before an
  address is quoted, the note reads "Shipping is calculated from your address; prices include tax."
- **Cart** (`templates/shop/cart.twig`): the cart has no tax amount before an address, so with
  the switch on the Total row says "includes tax" without an amount.
- **Product pages** (the main price in `product.twig`, `_product_buy.twig`, `blocks/product_price.twig`, cards, Featured product, and the prices `shop.js` builds for Featured product, wishlist cards and variant/quantity updates): an "incl. tax" note
  after the price when the switch is on and the store charges tax (a non-zero flat rate or at
  least one tax rate). Structured data (`_product_structured_data.twig`) states
  `valueAddedTaxIncluded` accordingly.

### Cached pages
- Store-settings writes don't purge cached pages. A per-workspace price-display guard (a cache
  token, bumped when the price mode or tax rate changes) is registered by every render that
  prints a price, on shop pages and on ordinary pages with product blocks, and read before the
  setting, so no cached page, old ETag or in-flight render outlives a switch.

### Admin
- Orders, drafts and invoices show their own stored `prices_include_tax`; Thallo's response
  normalizers carry it through. A draft's flag describes its stored totals, so there is no
  fallback to the current setting.
- **Order detail and invoice** (`orders/[uuid]/index.vue`, `orders/components/InvoiceDocument.vue`):
  for an order with `prices_include_tax`, the tax row becomes "Includes tax X" set apart from
  the summed rows. Other orders unchanged.
- **Draft orders** (`orders/create.vue`, `orders/drafts.vue`): the same wording, from the draft's
  stored mode, which changes only when the draft is recalculated.
- **Product form price fields**: "Price (incl. tax)" or "Price (excl. tax)" from the current
  workspace's setting.
- **Order emails**: out of scope; commerce's templates show no additive tax breakdown.

### Docs and changelog
- `docs/guides/18-commerce.md`: a "Prices that include tax" section (what it does, check your
  prices, past orders keep their mode). `docs/reference/02-configuration.md`: the env fallback.
- CHANGELOG [Unreleased] › Added bullet in the same commit.

## Testing

- PHP: the override returns the key; settings controller round-trip and boolean validation; quote
  response carries the flag; cart, checkout and product templates render both modes; structured
  data flag.
- Admin vitest: StorePanel switch saves the key; order detail, invoice and draft show both modes;
  product form label follows the setting.
- With the switch off, existing snapshots and specs stay green unchanged.

## Left to the builder

- Exact markup and CSS class names for the "includes tax" notes (follow the existing totals rows).
- How the product templates learn "the store charges tax" (one view-model flag, computed once).
