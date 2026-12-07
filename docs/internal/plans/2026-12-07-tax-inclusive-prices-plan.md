# Tax-inclusive prices, per workspace — Implementation Plan

> Amended 2026-12-07 after plan review: a price-display cache guard so a switch never leaves cached prices or structured data behind (new Task 4); the admin normalizers carry each order's, draft's and invoice's stored mode, with no fallback to the current setting (Task 5); the product-price inventory adds the main product price and the browser-built Featured product and wishlist prices (Task 3); the default is "false unless the environment says otherwise".

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Each workspace can switch its prices to tax-inclusive in Store settings, and every storefront and admin screen that shows money says "includes X tax" instead of adding a Tax line.

**Architecture:** Commerce 1.18 already prices inclusively from `commerce.tax.prices_include_tax`, read through `CommerceSettingsOverride` and frozen on each order as `prices_include_tax`. Thallo whitelists the key in its per-workspace settings store, exposes it on the Store settings panel, and makes the totals on the shop (Twig + `shop.js`) and the admin (Vue) mode-aware: an order, draft or invoice from its own stored flag; live prices (cart, checkout, product pages, the product form) from the current workspace's setting. A per-workspace price-display guard keeps cached pages from outliving a switch.

**Tech Stack:** PHP 8.3 (MAMP PHP 8.4 locally), glueful/commerce 1.18.1, Twig, vanilla `shop.js`, Vue 3 + Nuxt UI + Pinia Colada, PHPUnit 10, Vitest.

**Spec:** `docs/internal/superpowers/specs/commerce/2026-12-07-tax-inclusive-prices-design.md`

## Global Constraints

- Setting key exactly `commerce.tax.prices_include_tax`; boolean; `false` unless configured otherwise through the environment (`COMMERCE_TAX_PRICES_INCLUDE_TAX`, commerce's); a stored per-workspace value always wins, `false` included.
- No commerce or framework change. Order flag field is `prices_include_tax` (already in admin and storefront order projections and invoice `order`).
- Copy, exactly:
  - Store settings switch label "Prices include tax"; help "Prices you enter include tax. Turning this on doesn't change your product prices; check them afterwards."
  - Checkout, quoted, switch on: no Tax row; under Total "Includes {tax} tax" (`{tax}` = formatted tax total and currency, as the other rows print it).
  - Checkout before an address, switch on: "Shipping is calculated from your address; prices include tax." (switch off keeps "Shipping and tax are calculated from your address.").
  - Cart, switch on: under Total "Includes tax".
  - Product price note: "incl. tax".
  - Admin order, draft and invoice, flag on: "Includes tax" row label, amount shown, not part of the summed rows.
  - Product form price fields: "Price (incl. tax)" when on, "Price (excl. tax)" when off.
- With the switch off, every existing render, snapshot and spec is unchanged.
- House rules: no `Co-Authored-By` or AI trailers; commit only, never push; CHANGELOG `[Unreleased]` bullet in the same commit as the change; phpcs judged by exit code; admin gate `pnpm type-check`; format touched admin files only (`npx oxfmt <files>`); MAMP PHP first on PATH (`export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH`); gates one at a time; after using the test DB, `composer test:reset-db && composer test:migrate`; after changing shipped shop templates or classes, run `tools/runtime-browser` (memory: runtime-browser after template changes).

## Review Focus

1. **The setting changes between two quotes on an open checkout.** The second quote must show the new mode (the flag travels with every quote, and `shop.js` re-renders the row each time). Test: Task 2 `testQuoteFlagFollowsTheSettingBetweenQuotes`.
2. **Switch on with a 0% rate and no tax rates.** Products carry no "incl. tax" note. A quoted checkout still shows its tax line, as it shows "Tax 0.00" today, so it reads "Includes 0.00 … tax". Test: Task 3 `testNoInclTaxNoteWhenTheStoreChargesNoTax`.
3. **An old order viewed after the switch goes on.** It keeps its Tax row; only orders with `prices_include_tax: true` get "Includes tax". Test: Task 5 order-detail and invoice specs with both flags while the store setting is on.
4. **No-JS checkout.** The server-rendered quote must follow the mode exactly as the JS does. Test: Task 2 `testServerRenderedQuoteShowsIncludesTax`.
5. **Two workspaces, one switched on.** Each storefront prices and labels by its own setting. Test: Task 1 `WorkspaceTaxModeTest`.
6. **A cached page after the switch.** No page (shop page or an ordinary page with product blocks) keeps showing the old label or structured data, and an old ETag is never confirmed. Test: Task 4.
7. **A draft priced before the switch.** It shows its stored mode and totals until it is recalculated. Test: Task 5 `testDraftKeepsItsModeUntilRecalculated`.

---

### Task 1: The per-workspace setting and its switch

**Files:**
- Modify: `packages/thallo-commerce/src/Settings/SettingsStoreCommerceOverride.php` (`EDITABLE_KEYS`)
- Modify: `packages/thallo-commerce/src/Http/CommerceSettingsController.php` (bool key lists, beside `commerce.invoice.show_tax_id`: validation, `boolEffective($key, false)`, `configBool($key, false)`)
- Modify: `admin/src/pages/commerce/settings/components/StorePanel.vue`; `admin/src/queries/commerceSettings.ts` types if keys are typed
- Modify: `docs/reference/02-configuration.md` (`COMMERCE_TAX_PRICES_INCLUDE_TAX` row), `CHANGELOG.md`
- Test: `tests/Integration/Commerce/CommerceSettingsOverrideTest.php`, `tests/Integration/Commerce/CommerceSettingsEndpointTest.php`, new `tests/Integration/Tenancy/WorkspaceTaxModeTest.php` (extends `RetrofittedTenantTestCase`), `admin/src/__tests__/commerceSettings.spec.ts`

**Interfaces:**
- Produces: `GET/PUT` store settings carry `commerce.tax.prices_include_tax` as `{value: bool, default: false, ...}` like `commerce.invoice.show_tax_id`; `CommerceSettings::pricesIncludeTax($context)` answers per workspace.

- [ ] **Step 1: Failing PHP tests**
  - Override test `testPricesIncludeTaxIsServedFromTheStore`: store `'1'` → `value()` returns `'1'`; `CommerceSettings::pricesIncludeTax()` is `true`; forget → `false`.
  - Endpoint test `testStoredFalseOverridesAnEnvironmentDefaultOfTrue`: config `commerce.tax.prices_include_tax` true, stored `false` → GET value `false`, `CommerceSettings::pricesIncludeTax()` false; clear → true.
  - Endpoint test `testPricesIncludeTaxRoundTripsAsABoolean`: GET default `false`; PUT `true` → GET `true`; add `['commerce.tax.prices_include_tax', 'yes']` and `[..., 2]` to `testValidationRejectsOutOfShapeValues`'s data provider (422).
  - `WorkspaceTaxModeTest::testEachWorkspacePricesByItsOwnSetting`: workspaces A and B, same 12.00 product, flat rate 2000 bps; set the key in A only; quote in A → `grand_total` 1200, `tax_total` 200; quote in B → `grand_total` 1440, `tax_total` 240. Use `armFullResolution()` and per-workspace hosts as `WebhookWorkspacesTest` does.
- [ ] **Step 2:** run them (`vendor/bin/phpunit --filter 'PricesIncludeTax' tests/Integration/Commerce`; the harness test with `THALLO_TENANCY_DEV_LINK=1`). Expected: FAIL (key not whitelisted; endpoint 422 on unknown key; A quotes 1440).
- [ ] **Step 3:** whitelist the key; add it to the controller's boolean key handling.
- [ ] **Step 4:** tests pass. Note `quote` here means the `POST /_shop/checkout/quote` JSON (`totals`).
- [ ] **Step 5: Admin.** Failing spec in `commerceSettings.spec.ts`: the Store panel shows a switch labelled exactly "Prices include tax" with the help copy; toggling and saving PUTs `{'commerce.tax.prices_include_tax': true}`. Implement in `StorePanel.vue` under the tax rate field (`USwitch`, form field `pricesIncludeTax`, loaded from `s.settings[key]?.value`). `pnpm test commerceSettings` passes; `pnpm type-check`.
- [ ] **Step 6:** configuration reference row; CHANGELOG [Unreleased] › Added: "**Prices can include tax, per workspace.** Store settings › Prices include tax: prices, fixed discounts and shipping rates you enter include tax, which checkout takes out instead of adding (a 12.00 item at 20% costs 12.00, 2.00 of it tax). Off by default; turning it on doesn't change product prices. Past orders keep the mode they were placed under."
- [ ] **Step 7:** phpcs on touched PHP, `npx oxfmt` on touched admin files; commit `feat(commerce): a per-workspace "Prices include tax" store setting`. Reset the test DB.

### Task 2: Checkout and cart totals

**Files:**
- Create: `packages/thallo-commerce/src/Shop/ShopTaxDisplay.php`
- Modify: `packages/thallo-commerce/src/Http/Shop/ShopCheckoutController.php` (`quoteProjection()` adds `prices_include_tax`), `src/Shop/ViewModels/CartViewModel.php` and `CheckoutViewModel.php` (a `pricesIncludeTax` property), `templates/shop/checkout.twig`, `templates/shop/cart.twig`, `assets/shop.js`
- Test: `tests/Integration/Commerce/ShopCheckoutPageTest.php`, `tests/Integration/Commerce/ShopJsRuntimeTest.php`, the cart page test that asserts `shop-cart__totals` (grep it)

**Interfaces:**
- Consumes: Task 1's setting.
- Produces: `final class ShopTaxDisplay { public function __construct(ApplicationContext $context); public function pricesIncludeTax(): bool; public function chargesTax(): bool; }`, registered in the pack's provider like the other shop services. `chargesTax()` is true when `CommerceSettings::taxFlatRateBps() > 0` or at least one commerce tax rate row exists for the workspace (one query, memoised per instance). Quote JSON gains `prices_include_tax: bool`.

- [ ] **Step 1: Failing tests** (setting on via the store, flat rate 2000 bps, 12.00 product):
  - `testQuoteCarriesThePriceMode`: quote JSON has `prices_include_tax: true`, `totals.tax_total` 200, `grand_total` 1200; with the setting off, `false`.
  - `testQuoteFlagFollowsTheSettingBetweenQuotes`: quote, flip the setting, quote again → flag and totals follow.
  - `testServerRenderedQuoteShowsIncludesTax`: the no-JS checkout page after an address has no `<dt>Tax</dt>` row and contains "Includes 2.00 {currency} tax" in the fixture's store currency under Total; setting off → the Tax row as today.
  - `testUnquotedCheckoutNoteNamesTheMode`: before an address, the exact note for each mode.
  - Cart: setting on → "Includes tax" under Total and no Tax row; off → unchanged.
  - `ShopJsRuntimeTest`: given a quote response with `prices_include_tax: true`, the totals region shows the "Includes … tax" line and hides the Tax row; a following response with `false` restores the row.
- [ ] **Step 2:** run them; expected FAIL (no flag; Tax row present).
- [ ] **Step 3:** implement `ShopTaxDisplay`; add the flag to `quoteProjection()` from `ShopTaxDisplay::pricesIncludeTax()` read in the same request as the quote; view-model properties; Twig branches on the flag; `shop.js` toggles a `[data-shop-quote-tax-row]` and fills a `[data-shop-quote-tax-included]` from `formatted.tax_total` with the existing suffix logic (`quoteText`).
- [ ] **Step 4:** tests pass; `tools/runtime-browser` fixtures rebuilt and `npx playwright test` passes.
- [ ] **Step 5:** CHANGELOG: extend Task 1's bullet with "Cart and checkout show the tax a total includes." Commit `feat(commerce): cart and checkout show the tax a tax-inclusive total includes`.

### Task 3: Product pages

**Files:**
- Modify: `packages/thallo-commerce/templates/shop/product.twig` (the main `.shop-product__price`), `templates/shop/_product_buy.twig`, `templates/blocks/product_price.twig`, the Featured product block template, `assets/shop.js` (Featured product price at the `thallo-block-featured-product__price` builder, wishlist cards, and every variant/quantity price update), `templates/shop/_product_card.twig`, `templates/shop/_grid_card.twig`, `templates/shop/_product_structured_data.twig`; the view models or Twig global that feeds them (one `inclTaxNote` boolean = `pricesIncludeTax() && chargesTax()`, computed once per request)
- Test: `tests/Integration/Commerce/ProductSurfaceTest.php`, `ProductFieldBlocksRenderTest.php`, `ShopIndexSurfaceTest.php`

**Interfaces:**
- Consumes: `ShopTaxDisplay` (Task 2).

- [ ] **Step 1: Failing tests:**
  - `testProductPriceSaysInclTaxWhenTheSwitchIsOn`: the main product price, `_product_buy`, cards, the `product_price` block and Featured product contain `incl. tax` after the price.
  - Server-rendered price roots carry `data-shop-incl-tax` when the note applies; `ShopJsRuntimeTest`: with it present, the browser-built Featured product price and wishlist cards append the note, and a variant change and a quantity change keep it; absent, no note.
  - `testNoInclTaxNoteWhenTheStoreChargesNoTax`: switch on, flat rate 0, no tax rates → no note.
  - `testStructuredDataStatesWhetherTaxIsIncluded`: offers carry `priceSpecification.valueAddedTaxIncluded` true when on; absent when off (today's output unchanged).
- [ ] **Step 2:** FAIL. **Step 3:** implement; the note is a `<span class="shop-price__tax-note">` after the price. **Step 4:** pass; runtime-browser rebuilt and green.
- [ ] **Step 5:** CHANGELOG: add "Product prices say \"incl. tax\"." to the bullet. Commit `feat(commerce): product prices say incl. tax under tax-inclusive pricing`.

### Task 4: Cached pages follow a switch

**Files:**
- Create: `packages/thallo-commerce/src/Shop/PriceDisplayGuard.php`
- Modify: `packages/thallo-commerce/src/Http/CommerceSettingsController.php` (bump after a write that changes `commerce.tax.prices_include_tax` or `commerce.tax.flat_rate_bps`), `src/Shop/ShopTaxDisplay.php` (register the guard), the render-extension path that collects cache hints for product blocks on ordinary pages (follow how the Product grid registers its guards and `drainCacheHints()`)
- Test: new `tests/Integration/Commerce/PriceDisplayCacheTest.php`

**Interfaces:**
- Produces: `final class PriceDisplayGuard { public function key(string $tenant): string; public function read(string $tenant): string; public function bump(string $tenant): void; }` — key `thallo:commerce:price-display:{tenant}`, a random token per bump, created on first read. `ShopTaxDisplay` reads the guard **before** it reads the setting and adds `key => value` to the render's cache guards, so a render that read the old mode stores under a token no request accepts.

- [ ] **Step 1: Failing tests** (switch off, page warmed, then switch on through the settings endpoint):
  - `testAWarmedProductPageShowsTheNewModeAfterTheSwitch` (shop product page) and `testAnOrdinaryPageWithAProductBlockShowsTheNewMode` (a page with `product_price` / Featured product).
  - `testAnOldETagIsNotConfirmedAfterTheSwitch`: `If-None-Match` with the warmed ETag → 200 with the note, not 304.
  - `testARenderThatReadTheOldModeIsNotServed`: read the guard, bump it (the switch), then store the render under the old value → the next request re-renders.
  - `testTheSwitchInWorkspaceAKeepsWorkspaceBsCache`: B's warmed page is still a cache hit.
- [ ] **Step 2:** FAIL. **Step 3:** implement. **Step 4:** pass.
- [ ] **Step 5:** commit `fix(commerce): cached pages follow a change to the price mode or tax rate` (CHANGELOG: no separate bullet; the feature bullet covers it).

### Task 5: Admin orders, drafts, invoices and the price fields

**Files:**
- Modify: `admin/src/pages/commerce/orders/[uuid]/index.vue`, `orders/components/InvoiceDocument.vue`, `orders/create.vue` (draft workspace totals), `products/components/PricingStockCard.vue`, `products/components/VariantsPanel.vue`; a shared `admin/src/utils/taxRow.ts` with `taxRowLabel(pricesIncludeTax: boolean): 'Tax' | 'Includes tax'`
- Test: `admin/src/__tests__/commerceOrderDetail.spec.ts`, `commerceInvoicePrint.spec.ts`, `commerceDraftWorkspace.spec.ts`, `commerceProducts.spec.ts`, new `admin/src/utils/taxRow.spec.ts`

**Interfaces:**
- Modify also: `admin/src/queries/commerceOrders.ts` (`normalizeOrder`), `admin/src/queries/commerceDrafts.ts` (`normalizeCommonOrderFields`), `admin/src/queries/commerceInvoice.ts` (`normalizeInvoiceData`, from `order.prices_include_tax`), and their types: `prices_include_tax: boolean` = `raw.prices_include_tax === true`.
- Test also: `admin/src/queries/commerceOrders.spec.ts`, `commerceInvoice.spec.ts`, a drafts fetcher spec — through the real fetchers with a mocked transport; `tests/Integration/Commerce/` draft endpoint test `testDraftKeepsItsModeUntilRecalculated`: draft priced with the switch off; switch on; GET → `prices_include_tax` false and the old totals; change a line → true with inclusive totals.
- Consumes: the stored `prices_include_tax` on orders, drafts and invoices; Task 1's store setting via `useStoreSettings()` for the product form only.

- [ ] **Step 1: Failing specs:**
  - order detail and invoice: an order with `prices_include_tax: true` renders "Includes tax" with the amount in a row outside the summed group (`data-test="…-tax-included"`); `false` renders "Tax" as today — both while the store setting is on.
  - draft workspace: the totals follow the draft response's `prices_include_tax` only, never the current setting (spec: a store setting of true with a draft flag of false shows "Tax").
  - product form: price fields read "Price (incl. tax)" / "Price (excl. tax)" from `useStoreSettings()`.
- [ ] **Step 2:** FAIL. **Step 3:** implement with `taxRowLabel()`. **Step 4:** `pnpm test` for those specs, `pnpm type-check`, `npx oxfmt` on touched files.
- [ ] **Step 5:** order emails are out of scope (commerce's templates show no additive tax breakdown). CHANGELOG: add "Orders, drafts and invoices placed that way show the tax they include." Commit `feat(admin): orders, drafts, invoices and price fields follow tax-inclusive pricing`.

### Task 6: Docs and the full gates

**Files:**
- Modify: `docs/guides/18-commerce.md` ("Prices that include tax": what it does, check your prices after turning it on, past orders keep their mode, product pages say "incl. tax")

- [ ] **Step 1:** write the section.
- [ ] **Step 2:** full gates, one at a time: phpcs, the PHP shards, the tenancy harness files, admin `pnpm test` + `pnpm type-check` + `pnpm lint`, `tools/runtime-browser`, `composer test:distribution`. Reset the test DB after.
- [ ] **Step 3:** commit `docs(commerce): prices that include tax`.
