# Stock History and Write-offs Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Show each variant's stock history on the product page and a store-wide Stock history page with write-off totals, and let manual adjustments carry a note.

**Architecture:** Thallo moves to glueful/commerce `^1.22.0` and mounts Commerce 1.20's write-offs endpoint; everything is read through Commerce's admin endpoints (movements, write-offs, refund show), so 1.19's permission and cost-stripping checks apply. The admin gets one data module (`commerceStock.ts`) with types, labels, UTC date helpers and a paginating composable, one shared history list component, a variant slideover and one page.

**Tech Stack:** PHP 8.4 / PHPUnit (Thallo integration tests), Vue 3 + Nuxt UI + Pinia Colada + Vitest (admin).

**Spec:** `docs/internal/superpowers/specs/commerce/2026-12-08-stock-history-design.md`

## Global Constraints

- `glueful/commerce` `^1.22.0`. No reads of Commerce tables from Thallo code; only Commerce admin endpoints.
- Dates: inclusive UTC calendar days (`Y-m-d`). "Last 30 days" = today's UTC date and the previous 29 UTC dates. "Today" comes from the current UTC time, never the browser's local date; picked dates are sent exactly as picked. History and summary use the same `from`/`to`.
- Cost fields `unit_cost`, `cost_minor`, `quantity_without_cost`: a missing key means hidden (no column), `null` means unknown ("—"), a number is known (0 is a real zero).
- `refund_restock` references are refund uuids: never build an order URL from them; resolve via `fetchRefund()`; a 404 shows "Refund" with no link. `order`/`release` references are order uuids. Any other reason: no link.
- Read access: View commerce or Manage commerce, enforced by the endpoints and on the page; `/commerce/meta` itself answers 403 without it. Adjusting stays Manage commerce. Navigation keeps its existing behaviour (capability-gated only); no sidebar changes.
- Copy: summary title "All write-offs in this period"; empty summary "No write-offs in this period"; "at least $X"; "Value unknown"; "N units had no recorded cost"; "Deleted variant"; filter labels "From (UTC)", "To (UTC)"; toggle "Write-offs only"; field "Note".
- Note: at most 255 characters after trimming; blank is left out.
- Thallo rules: a CHANGELOG bullet under `[Unreleased]` rides in the same commit as its change; `export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH` first; gates one at a time, attached; admin gate `pnpm type-check`; format touched admin files only (`npx oxfmt` with a zsh array); phpcs judged by exit code; no commit trailers; never push; after the test DB is used, `$S/bin/composer test:reset-db && $S/bin/composer test:migrate`.

## Review Focus

1. A browser east of UTC just after local midnight (local date one ahead of UTC) opens the page: the default range ends on the UTC date, not the local one. Pinned in Task 3 (`utcToday` tests).
2. "Load more" in flight when the user changes a filter or opens another variant: the late page is dropped, never appended to the new list. Pinned in Task 4.
3. A movement whose variant was deleted (`product_uuid`, `product_name`, `sku` all null): row reads "Deleted variant", no link, no crash. Pinned in Task 7.
4. A refund-restock row whose refund the user can't read (403 or 404): shows "Refund" with no link and no error toast; a server or network failure stays distinguishable and retryable. Pinned in Tasks 3 and 6.
5. Write-offs where every unit is uncosted vs. costed at zero: "Value unknown" vs. "$0.00". Pinned in Task 3 (`writeOffValue`) and Task 7.

---

### Task 1: Require glueful/commerce 1.22

**Files:**
- Modify: `packages/thallo-commerce/composer.json` (`"glueful/commerce": "^1.22.0"`), `composer.lock`
- Modify: `CHANGELOG.md` (the existing `### Changed` bullet "Requires glueful/commerce 1.19…")

**Interfaces:**
- Produces: Commerce 1.22 installed; migrations 029 and 030 applied to the test DB.

- [ ] **Step 1:** `$S/bin/composer update glueful/commerce --with-dependencies` (MAMP PHP first). Expected: lock shows `glueful/commerce` 1.22.0.
- [ ] **Step 2:** `$S/bin/composer test:reset-db && $S/bin/composer test:migrate`. Expected: 029 and 030 run without error.
- [ ] **Step 3:** Run `tests/Integration/Commerce` (shard B, `$S/rg.sh B`) and unit+feature. Expected: green. `AdminMountParityTest` may fail on the new `stock.write_offs` catalog route; if so that is Task 2's RED, record it and continue to Task 2 before committing (the bump and the allowlist then commit together in Task 2). Any other failure is a 1.20–1.22 behaviour change: fix it here.
- [ ] **Step 4:** CHANGELOG: rewrite the Changed bullet to "**Requires glueful/commerce 1.22.** …" keeping its existing sentences and correcting the migration count (count the Thallo and Commerce migrations this release adds; verify against `database/migrations` and the Commerce changelog).
- [ ] **Step 5:** Commit (if Step 3 was green): `chore(commerce): require glueful/commerce 1.22`.

### Task 2: Mount the write-offs endpoint

**Files:**
- Modify: `packages/thallo-commerce/src/Http/AdminMountAllowlist.php` (add `'stock.write_offs'` after `'stock.movements'`), the mount inventory fixture `tests/fixtures/commerce_admin_mount_inventory.json`
- Create: `tests/Integration/Commerce/StockHistoryApiTest.php`
- Modify: `tests/Integration/Commerce/CostAccessTest.php` (`costBearingReads()` gains `'stock write-offs' => '/stock/write-offs'`)
- Modify: `docs/openapi.json` (the source: update the movements operation's row schema to 1.20's shape and add the write-offs operation; `CACHE_DRIVER=array` for `docs:openapi`, then hand-splice only these two operations into the source)
- Regenerate: `admin/src/api/schema.d.ts` via `pnpm gen:api` (never edited by hand, or the next generation drops the endpoint or restores the old row shape)

**Interfaces:**
- Produces: `GET /v1/admin/commerce/stock/write-offs` under `content_permission:commerce.view,commerce.manage`.

- [ ] **Step 1: Write the failing tests** in `StockHistoryApiTest` (API-key setup copied from `CostAccessTest::keyFor`; seed one product with two variants in workspace A, movements: `received +10` cost 100, `damaged −2`, `lost −1` with no cost snapshot; in workspace B a variant with `damaged −7` at unit cost 913 and a `theft −5` with no cost, distinctive numbers that would show in A's totals if tenant filtering broke):
  - `testMovementRowsNameWhatMoved`: a row has `product_uuid`, `product_name`, `sku` of the seeded variant.
  - `testWriteOffsTotalByReason`: `GET /stock/write-offs` with a viewer+costs key → `damaged.quantity === 2`, `lost.quantity_without_cost === 1`, grand total quantity 3.
  - `testWriteOffsNeedViewCommerce`: a key without `commerce.view`/`commerce.manage` → 403 on both endpoints.
  - `testWorkspacesNeverSeeEachOthersMovements`: workspace A's key sees none of workspace B's rows on movements (no B variant uuid in any row, `write_off=1` included); A's write-offs summary has `damaged.quantity === 2`, `theft.quantity === 0`, total quantity 3, `damaged.cost_minor` excludes 7 × 913, and `quantity_without_cost` excludes B's 5; B's key sees its own 7 and 5 (model on `ProductLayoutTenancyTest`).
- [ ] **Step 2:** Run it. Expected: write-offs tests FAIL with 404 (route not mounted); `CostAccessTest::testDeniedReadsCarryNoCostKeyAtAnyDepth` FAIL on 'stock write-offs' 404.
- [ ] **Step 3:** Add `'stock.write_offs'` to the allowlist and the fixture.
- [ ] **Step 4:** Run `StockHistoryApiTest`, `CostAccessTest`, `AdminMountParityTest`. Expected: PASS; the write-offs response without View costs carries no `cost_minor`/`quantity_without_cost` at any depth.
- [ ] **Step 5:** Update the two operations in `docs/openapi.json`, then `cd admin && pnpm gen:api`. Expected: `schema.d.ts` gains `/commerce/stock/write-offs` and the movement row's `product_uuid`/`product_name`/`sku`, with no other diff; `pnpm type-check` 0.
- [ ] **Step 6:** Commit with Task 1's files if Task 1 was held: `feat(commerce): mount stock write-offs, require glueful/commerce 1.22`. Reset the test DB.

### Task 3: Admin stock data module

**Files:**
- Create: `admin/src/queries/commerceStock.ts`, `admin/src/queries/commerceStock.spec.ts`
- Modify: `admin/src/queries/keys.ts`

**Interfaces:**
- Produces (all exported from `commerceStock.ts`):
  - `type ReferenceResolution = { state: 'order'; orderUuid: string } | { state: 'denied' } | { state: 'failed'; retry: () => Promise<ReferenceResolution> }` and `resolveRefundOrder(refundUuid: string): Promise<ReferenceResolution>` — 403 and 404 → `denied`; network errors and 5xx → `failed`
  - `interface StockMovement { uuid; variant_uuid; product_uuid: string|null; product_name: string|null; sku: string|null; location_uuid: string|null; delta: number; reason: string; reference_uuid: string|null; note: string|null; created_at: string; unit_cost?: number|null }`
  - `interface WriteOffLine { reason: string; movement_count: number; quantity: number; cost_minor?: number|null; quantity_without_cost?: number }` and `interface WriteOffSummary { reasons: WriteOffLine[]; total: WriteOffLine }` (map the exact 1.20 wire shape; read it from the published source)
  - `interface StockFilters { variant_uuid?: string; reason?: string; write_off?: boolean; from?: string; to?: string }`
  - `fetchStockMovements(filters: StockFilters, page: number, perPage = 24): Promise<{ items: StockMovement[]; total: number }>`
  - `fetchWriteOffs(filters: Pick<StockFilters,'variant_uuid'|'from'|'to'>): Promise<WriteOffSummary>`
  - `stockReasonLabel(reason: string): string` — system labels `order`→"Sale", `release`→"Released", `refund_restock`→"Refund restock", `transfer_in`→"Transfer in", `transfer_out`→"Transfer out"; built-ins from `STOCK_ADJUST_REASONS`; anything else humanized (`shelf_damage`→"Shelf damage").
  - `movementReference(m: StockMovement): { kind: 'order'; orderUuid: string } | { kind: 'refund'; refundUuid: string } | { kind: 'none' }`
  - `utcToday(now?: Date): string` and `lastDaysUtc(days: number, now?: Date): { from: string; to: string }`
  - `formatMovementTime(createdAt: string): string` — parses `Y-m-d H:i:s` (or an ISO string with an explicit zone) as UTC and returns `Y-m-d HH:mm UTC`
  - `writeOffValue(line: WriteOffLine): { state: 'hidden' } | { state: 'known'; minor: number } | { state: 'at_least'; minor: number; missing: number } | { state: 'unknown'; missing: number }`
  - keys: `qk.commerceStockMovements(filters)` = `['commerce-stock-movements', filters]`, `qk.commerceStockWriteOffs(filters)` = `['commerce-stock-write-offs', filters]`

- [ ] **Step 1: Write the failing tests** in `commerceStock.spec.ts`:
  - normalizer keeps the three cost states (`unit_cost` key absent → `not.toHaveProperty`; `null`; `0`), and `product_name: null` stays null.
  - `fetchStockMovements({write_off: true, from: '2026-12-01', to: '2026-12-08'}, 2)` requests `write_off=1&from=2026-12-01&to=2026-12-08&page=2&per_page=24` and omits absent filters.
  - `stockReasonLabel('order') === 'Sale'`, `('damaged') === 'Damaged'`, `('shelf_damage') === 'Shelf damage'`.
  - `movementReference`: `order`/`release` with a reference → order; `refund_restock` → refund (never order); `damaged` with a reference → none; any reason with `reference_uuid: null` → none.
  - `utcToday(new Date('2026-12-08T23:59:59Z')) === '2026-12-08'`, `utcToday(new Date('2026-12-09T00:00:00Z')) === '2026-12-09'`, and with `process.env.TZ` set to `Pacific/Auckland` (local date already 2026-12-09) `utcToday(new Date('2026-12-08T12:30:00Z')) === '2026-12-08'`; `lastDaysUtc(30, new Date('2026-12-08T00:10:00Z'))` → `{from: '2026-11-09', to: '2026-12-08'}`.
  - `resolveRefundOrder`: 200 → order with its `order_uuid`; 403 → denied; 404 → denied; 500 → failed, and its `retry()` calls the endpoint again; a rejected fetch (network) → failed.
  - `formatMovementTime('2026-12-08 23:30:00')` (the database's bare timestamp, no zone suffix) with `TZ=America/New_York` → `'2026-12-08 23:30 UTC'`: the string is read as UTC by construction, never through `new Date(bareString)` (which a browser parses as local time). Same input with `TZ=Pacific/Auckland` gives the same output. Add `formatMovementTime(createdAt: string): string` to the Produces list.
  - `writeOffValue`: no `cost_minor` key → hidden; `{quantity: 3, cost_minor: 0, quantity_without_cost: 0}` → known 0; `{quantity: 3, cost_minor: 500, quantity_without_cost: 1}` → at_least 500 missing 1; `{quantity: 3, cost_minor: 0, quantity_without_cost: 3}` → unknown missing 3.
- [ ] **Step 2:** `pnpm vitest run src/queries/commerceStock.spec.ts`. Expected: FAIL, module not found.
- [ ] **Step 3:** Implement. Date helpers use `toISOString().slice(0, 10)` on UTC arithmetic (`Date.UTC`), never `getDate()`.
- [ ] **Step 4:** Run the spec. Expected: PASS. `pnpm type-check`: 0.
- [ ] **Step 5:** Commit: `feat(admin): stock history data module`.

### Task 4: Paginating history composable

**Files:**
- Modify: `admin/src/queries/commerceStock.ts`, `admin/src/queries/commerceStock.spec.ts`
- Modify: `admin/src/queries/commerceCatalog.ts` (the `stockAdjust` mutation's `onSettled` also invalidates the `'commerce-stock-movements'` and `'commerce-stock-write-offs'` prefixes)
- Modify: `admin/src/queries/commerceCatalogInvalidation.spec.ts`

**Interfaces:**
- Produces: `useStockHistory(filters: MaybeRefOrGetter<StockFilters>, options?: { enabled?: MaybeRefOrGetter<boolean> }): { rows: Ref<StockMovement[]>; total: Ref<number>; loading: Ref<boolean>; error: Ref<unknown>; hasMore: ComputedRef<boolean>; loadMore(): Promise<void>; reload(): Promise<void> }` and `useWriteOffSummary(filters, options)` (a plain `useQuery` on `qk.commerceStockWriteOffs`).

- [ ] **Step 1: Write the failing tests:**
  - changing `filters` resets `rows` to page 1's rows.
  - stale guard: start `loadMore()` for filters A (deferred promise), switch to filters B, resolve A's page 2 → `rows` hold only B's rows.
  - stale guard on reload: page 2 pending for filters A → an adjustment invalidates history → page 1 reloads for the same filters A → the old page 2 resolves → it is discarded; `rows` equal the reloaded page 1 and the next `loadMore()` asks for page 2 again.
  - `enabled: false` → no fetch.
  - after `stockAdjust` settles, both prefixes are invalidated (invalidation spec), and `useStockHistory` reloads from page 1 on invalidation.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement: each request captures a selection token (the serialized filters plus a counter); a response is applied only if its token is current. The counter advances and pagination state (page, appended rows) resets whenever a page-1 load **starts**, whether from a filter change, an invalidation or `reload()`, not only on filter change. Page 1 rides `useQuery` on `qk.commerceStockMovements(filters)` so invalidation reloads it; later pages are appended by `loadMore`.
- [ ] **Step 4:** Run the two specs. Expected: PASS; type-check 0.
- [ ] **Step 5:** Commit: `feat(admin): paginated stock history with stale-response guard`.

### Task 5: Note on stock adjustments

**Files:**
- Modify: `admin/src/pages/commerce/products/components/PricingStockCard.vue`, `VariantsPanel.vue`
- Modify: `admin/src/__tests__/commerceVariantCostForms.spec.ts` (or a new `commerceStockNote.spec.ts` beside it)
- Modify: `CHANGELOG.md`

**Interfaces:**
- Consumes: `buildStockAdjustPayload(form: {…, note?: string})` (already trims and drops a blank note).

- [ ] **Step 1: Write the failing tests:** in both forms (data-test `pricing-adjust-note`, `stock-adjust-note`), typing `"  broken in transit  "` sends `note: 'broken in transit'`; blank sends no `note`; 256 non-space characters shows "Use up to 255 characters." and does not submit; 255 submits.
- [ ] **Step 2:** Run. Expected: FAIL (field not found).
- [ ] **Step 3:** Add an optional "Note" `UTextarea` (rows 2) to both adjust forms, validated by the zod schema on the trimmed length, passed through the builder.
- [ ] **Step 4:** Run; type-check. Expected: PASS, 0.
- [ ] **Step 5:** CHANGELOG Added: "**Notes on stock changes.** Adjusting stock takes an optional **Note** (up to 255 characters), kept with the change in its history." Commit: `feat(admin): note on stock adjustments`.

### Task 6: Variant history slideover

**Files:**
- Create: `admin/src/pages/commerce/components/StockHistoryList.vue` (shared rows + Load more), `admin/src/pages/commerce/components/StockReferenceLink.vue`, `admin/src/pages/commerce/products/components/VariantHistorySlideover.vue`
- Modify: `PricingStockCard.vue` (History button, data-test `pricing-stock-history`), `VariantsPanel.vue` (per-row History action, data-test `variant-history`)
- Create: `admin/src/__tests__/commerceStockHistory.spec.ts`
- Modify: `CHANGELOG.md`, `docs/guides/18-commerce.md` (new "## Stock history" section after "Costs and barcodes")
- Modify: `tests/Unit/Commerce/CostPrivacyGuardTest.php` `ALLOWED` (add `admin/src/queries/commerceStock.ts` and `StockHistoryList.vue` if they name a cost key)

**Interfaces:**
- Consumes: `useStockHistory`, `stockReasonLabel`, `movementReference`, `resolveRefundOrder`, `formatMovementTime`, `useCommerceMeta().can_view/can_view_costs`.
- Produces: `StockHistoryList` props `{ rows: StockMovement[]; showProduct: boolean; showCost: boolean; hasMore: boolean; loading: boolean }`, emits `load-more`.

- [ ] **Step 1: Write the failing tests:**
  - slideover requests `variant_uuid=<uuid>`; rows show "+10", "−2", reason label, note.
  - "Write-offs only" toggle refetches with `write_off=1` from page 1.
  - cost column: absent without `can_view_costs`; with it, `null` shows "—" and `0` shows the formatted zero.
  - references: `order` row links to `/commerce/orders/<uuid>`; `refund_restock` row shows "Refund", never an `/commerce/orders/<refund uuid>` href; clicking it calls `resolveRefundOrder(<refund uuid>)` and then links to `/commerce/orders/<order_uuid>`; a 403 or 404 leaves "Refund" unlinked with no toast; a 500 or network failure shows "Couldn't load this refund." with a **Retry** that calls the endpoint again and links on success.
  - History action hidden when `useCommerceMeta()` fails with a 403 (no `can_view` to read): the product page itself is already unreachable for such a user, so this pins only that the action never renders without a successful meta.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement. Row timestamps print the UTC date and time with a "UTC" suffix from `created_at`.
- [ ] **Step 4:** Run spec + `CostPrivacyGuardTest`; type-check; format touched files.
- [ ] **Step 5:** CHANGELOG Added: "**Stock history on each product.** **History** on a variant lists every stock change with its reason and note, links sales and refunds, and can show only write-offs. With View costs it shows each change's unit cost." Guide section. Commit: `feat(admin): variant stock history`.

### Task 7: Commerce → Stock history page

**Files:**
- Create: `admin/src/pages/commerce/stock/index.vue`, `admin/src/pages/commerce/stock/components/WriteOffSummary.vue`
- Modify: `admin/src/registry/commerceModule.ts` (`{ label: 'Stock history', to: '/commerce/stock' }` after Products), `admin/src/__tests__/commerceGating.spec.ts`
- Create: `admin/src/__tests__/commerceStockPage.spec.ts`
- Modify: `CHANGELOG.md`, `docs/guides/18-commerce.md`

**Interfaces:**
- Consumes: Task 3–6 exports.

- [ ] **Step 1: Write the failing tests:**
  - nav: Stock history follows Products when `thallo.commerce` is visible (gating spec updated).
  - direct access: the route meta is `requiresAuth` + `requiresCapability: thallo.commerce`. Mount the page over the real `useCommerceMeta()` query layer with `fetch` stubbed so `/commerce/meta` answers **403** (what Thallo's `content_permission:commerce.view,commerce.manage` returns): the page renders "You don't have permission to view stock history." and the fetch stub records no `/stock/movements` and no `/stock/write-offs` request. A meta 500 shows a retryable error, not the permission message, and also makes no history request. A 200 with `can_view: false` (defensive) behaves like the 403.
  - default range: with the clock at `2026-12-09T00:30:00Z` the From/To inputs read 2026-11-10 / 2026-12-09 and both requests carry those exact bounds; picking 2026-12-01 sends `from=2026-12-01` to both.
  - reason filter changes only the list request; the summary is titled "All write-offs in this period".
  - summary: zero reasons hidden; all zero → "No write-offs in this period"; value states known / "at least $5.00" + "1 unit had no recorded cost" (plural "3 units had no recorded cost") / "Value unknown" + the missing count; no value column without View costs.
  - a row with null product fields reads "Deleted variant", unlinked; a named row links to `/commerce/products/<product_uuid>`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implement the page (filters bar, summary, `StockHistoryList` with `showProduct`). Both queries are enabled only once meta has succeeded with `can_view: true`; a meta error is classified by status (403 → permission message, anything else → retryable error).
- [ ] **Step 4:** Run spec, gating spec, full admin suite, type-check; format touched files.
- [ ] **Step 5:** CHANGELOG Added: "**Stock history page.** **Commerce › Stock history** lists every stock change across the store by date (UTC), reason or write-offs only, with a summary of all write-offs in the period by reason; with View costs it shows their value, or what's known of it." Guide. Commit: `feat(admin): store-wide stock history page`.

### Task 8: Open the cost plan's Part B gates

**Files:**
- Modify: `.superpowers/sdd/2026-12-07-cost-barcode-scanning-plan/progress.md` (ledger only; no code)

- [ ] **Step 1:** For each Part B task (7–10) in `docs/internal/plans/2026-12-07-cost-barcode-scanning-plan.md`, run every gate check against the installed `vendor/glueful/commerce` 1.22.0 source and CHANGELOG. Record per task: `Gate <task>: open|closed — <check> → <evidence path:line>`.
- [ ] **Step 2:** Record the spec/plan wording drift ("1.20" means the follow-up, now shipped as 1.20–1.22) as a ledger note; the plan amendment that raises Part B's constraint is written when Part B starts, not here.
- [ ] **Step 3:** No commit (the ledger is git-ignored). Report the results.

---

Final gates (one at a time): shards A–I, unit+feature, phpcs (exit code), admin suite, `pnpm type-check`. Then one fresh whole-change review.
