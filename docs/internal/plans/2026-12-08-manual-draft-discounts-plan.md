# Manual Draft Discounts (Admin) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Staff give, change and remove manual discounts on draft orders. The order page and
invoice show them, and a per-store limit, set in Store settings, is enforced by Commerce.

**Architecture:** Commerce 1.22 owns all pricing, capping and auditing. Thallo adds:
- the cap key to its per-workspace settings override, exposed through `/commerce/settings` and
  `/commerce/meta`;
- a response filter on its Commerce admin mount that names discount authors;
- admin screens over Commerce's fields.

No pricing logic in Thallo.

**Tech Stack:** PHP 8.4 (Glueful, `packages/thallo-commerce`), Vue 3 + Nuxt UI + Pinia Colada
(admin), PHPUnit, Vitest.

**Spec:** `docs/internal/superpowers/specs/commerce/2026-12-08-manual-draft-discounts-admin-design.md`
(approved 2026-12-08, corrections applied). Commerce rules:
`../extensions/commerce/docs/superpowers/specs/2026-12-03-manual-draft-discounts-design.md`.

## Global Constraints

- Requires glueful/commerce ^1.22 (already installed). No Commerce change in this plan.
- MAMP PHP first on PATH: `export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH`.
- Gates never run concurrently, and suites run attached. After using the test DB, run
  `composer test:reset-db && composer test:migrate`.
- Judge phpcs by its exit code. Admin type gate is `pnpm type-check`. Format touched admin files
  only (`npx oxfmt <files>`).
- A changelog bullet goes under `[Unreleased]` in the same commit as its change.
- No commit trailers. Never push.
- OpenAPI: regenerate to the scratch copy with `CACHE_DRIVER=array composer docs:openapi`, splice
  only the changed operations into `docs/openapi.json`, then `pnpm gen:api`.
- Every new `tests/Integration` file falls under a CI shard's directory entry
  (`tests/Integration/Commerce` is shard B).
- Copy is fixed by the spec:
  - "Amount off", "Amount off (incl. tax)", "Percent off";
  - "Total line discount";
  - the three "Includes this item's share of …" notes;
  - "Includes free shipping of $X";
  - "Manual discounts are turned off for this store.";
  - "Former staff member", "a removed item";
  - "Reduce or remove a discount, then finalize.";
  - "Discounts on this order would total more than the limit. Reduce or remove a discount first."
- A cap refusal always shows **Commerce's returned message**, never a limit read from
  `/commerce/meta`.

## Review Focus

1. **An administrator lowers the limit while a draft is open.** Finalize is refused, and the
   panel shows Commerce's message with the new limit, not the stale `/meta` value. (Task 1
   integration test; Task 5 spec.)
2. **Manual discounts plus a free-shipping code.** Σ line discounts + waiver = total discounts.
   The waiver shows once, inside Discounts, and is never also subtracted from shipping. (Task 6
   integration test; Tasks 5, 6 and 7 specs.)
3. **A zero-decimal currency, and percentages like 0.5% and 12.5%.** These convert to minor units
   and basis points exactly; 0.001% and 1.5 in a zero-decimal currency are refused. (Task 3
   unit tests.)
4. **Limit at 0% with discounts already on the draft.** The editors are replaced by the "turned
   off" note, Remove still works, and removing is never refused by Commerce. (Task 1
   integration; Task 5 spec.)
5. **The author is a deleted user; the invoice is customer-facing.** The author shows as
   "Former staff member". The invoice data and screen carry no reason, actor or "manual" wording.
   (Task 2 integration; Task 7 spec.)

---

### Task 1: Store limit setting, meta, and Commerce's cap pinned through the mount

**Files:**
- Modify: `packages/thallo-commerce/src/Settings/SettingsStoreCommerceOverride.php` (add the key
  to `EDITABLE_KEYS`)
- Modify: `packages/thallo-commerce/src/Http/CommerceSettingsController.php`. Integer range
  `[0, 10000]`. `effective` = `CommerceSettings::draftManualDiscountMaxBps()`. `configDefault` =
  config clamped the same way.
- Modify: `packages/thallo-commerce/src/Http/CommerceMetaController.php`. Add
  `manual_discount_max_bps` (int, in force) to the payload and the docblock shape.
- Create: `tests/Integration/Commerce/ManualDiscountCapTest.php`
- Modify: `CHANGELOG.md`

**Interfaces:**
- Produces:
  - `GET /commerce/settings` → `settings['commerce.orders.draft_manual_discount_max_bps'] = {value:int, default:int, overridden:bool}`;
  - `PUT` accepts an int 0–10000, or null/'' to clear back to the server default;
  - `GET /commerce/meta` → `manual_discount_max_bps: int`.

- [ ] **Step 1: Write the failing integration tests** (fixture idiom: `DraftScanIdempotencyTest`,
  through `/v1/admin/commerce`):
  - **The setting round-trips its three states:**
    - `testTheLimitRoundTripsItsThreeStates`: PUT 1250 shows `value 1250, overridden true`; PUT
      10000 shows 10000; PUT 0 shows 0, `overridden true`; PUT null shows `overridden false` and
      `value` == default.
  - **Only managers can change it:**
    - `testOnlyManageCommerceCanChangeTheLimit`: a view-only key gets 403 on PUT.
  - **Meta reports the limit in force:**
    - `testMetaReportsTheLimitInForce`.
  - **The stored limit refuses an over-limit discount:**
    - `testAStoredLimitRefusesADiscountOverIt`: with 1000 bps, a 15% line discount gets 422 on
      `manual_discount` with message "Manual discounts may take at most 10% of the merchandise on
      this order."
  - **A code doesn't count:**
    - `testADiscountCodeDoesNotCountTowardTheLimit`: a 50% code plus a 10% manual discount under
      a 10% limit gives 200.
  - **Drift saves, then finalize refuses:**
    - `testAQuantityChangePastTheLimitSavesAndFinalizeRefuses`: an amount-off discount at the
      limit, then quantity down, gives 200; finalize gives 422 `manual_discount`.
  - **Removing is never refused:**
    - `testRemovingADiscountIsNeverRefusedEvenAtZero`: set a discount, PUT limit 0, then
      `manual_discount: null` gives 200.
  - **Lowering the limit mid-draft:**
    - `testLoweringTheLimitWhileADraftIsOpenRefusesFinalizeWithTheNewLimit`: a 20% discount
      under a 25% limit, then PUT 1000, then finalize gives 422 whose message says "10%".
- [ ] **Step 2: Run** `vendor/bin/phpunit tests/Integration/Commerce/ManualDiscountCapTest.php`.
  Expected: FAIL on the settings and meta tests (unknown setting, missing key); the Commerce-rule
  tests may already pass.
- [ ] **Step 3: Implement** the key, validation, effective/default values and the meta field.
- [ ] **Step 4: Run** the test, the `CommerceSettingsOverrideTest`/settings controller tests and
  phpcs. Expected: PASS / exit 0. Splice `/commerce/settings` (GET, PUT) and `/commerce/meta`
  into OpenAPI, then run `pnpm gen:api`.
- [ ] **Step 5: CHANGELOG** "Added" bullet: "**Manual discount limit.** Store settings ›
  **Manual discount limit** caps how much of an order's merchandise staff can take off with
  manual discounts, per store: the server default, no limit, or a percentage (0% turns manual
  discounts off). Discount codes don't count toward it. Changing it needs Manage commerce."
  Commit `feat(commerce): per-store manual discount limit`.

### Task 2: Discount authors named on the Commerce admin mount

**Files:**
- Create: `packages/thallo-commerce/src/Http/Middleware/DiscountActorNamesMiddleware.php` (alias
  `thallo_commerce_actor_names`). Register it where the package registers its route middleware.
- Modify: `packages/thallo-commerce/routes/admin-routes.php`. Add the alias to the
  `AdminMountProfile::restricted(...)` base middleware list, after `admin_tenant_binding`.
- Create: `tests/Integration/Commerce/DiscountActorNamesTest.php`
- Modify: `CHANGELOG.md` (folded into Task 6's bullet: no separate bullet)

**Interfaces:**
- Produces, on any JSON response under the mount, wherever these appear in `data`:
  - `manual_discount.actor_name` on the draft/order and on each `lines[]`;
  - `events[].actor_name`;
  - `events[].data.actor_name`.

  Each is a string. A uuid with no user gives `"Former staff member"`; a null uuid gives no key.
  One users query per response.
- Name rule: the user's profile first + last name when either is set, else the username.
  The executor verifies the users/profile columns and records a Ruling.

- [ ] **Step 1: Failing tests:**
  - `testDraftAndOrderDiscountsCarryTheAuthorsName` (draft show, line PATCH response, finalized
    order show with events);
  - `testADeletedAuthorIsAFormerStaffMember`;
  - `testResponsesWithoutDiscountsAreUnchanged` (byte-equal JSON for a products index);
  - `testOneUsersQueryPerResponse` (query count over two actors).
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.** Walk only the known paths (`data`, `data.lines[]`, `data.events[]`)
  and never re-encode a response that has none, so other routes are untouched.
- [ ] **Step 4: Run** the test, `AdminMountParityTest` and phpcs. Expected: PASS / exit 0.
  Commit `feat(commerce): name who gave each manual discount`.

### Task 3: Admin data layer

**Files:**
- Modify: `admin/src/queries/commerceDrafts.ts`:
  - `ManualDiscount {type, value, reason, actor_uuid, actor_name?, at}`;
  - `manual_discount` on `CommerceDraft` and `CommerceDraftLine`;
  - `discount_amount` on lines;
  - `manual_discount?: ManualDiscountInput | null` on `UpdateDraftInput` and `UpdateDraftLineInput`;
  - normalizers.
- Modify: `admin/src/queries/commerceOrders.ts`: the same fields on `CommerceOrder` and
  `CommerceOrderLine`, plus event `actor_name`.
- Modify: `admin/src/queries/commerceMeta.ts`: `manual_discount_max_bps: number` (default 10000
  when absent).
- Create: `admin/src/queries/manualDiscounts.ts` (pure helpers below)
- Test: `admin/src/queries/manualDiscounts.spec.ts`

**Interfaces (produced):**
- `toManualDiscountInput(form: {type: 'amount'|'percentage'; value: string; reason: string}, exponent: number): {input: ManualDiscountInput} | {error: {field: 'value'|'reason'; message: string}}`.
  - Percent: 0.01–100 with at most 2 decimals, sent as `round(p × 100)`.
  - Amount: positive, at most `exponent` decimals, sent as minor units through
    `parseMajorAmountToMinorUnits`.
  - Reason: trimmed, 1–255.
- `describeManualDiscount(d: ManualDiscount, money: (minor: number) => string): string` returns
  "10% off" / "$5.00 off" / "12.5% off".
- `lineDiscountNote(d: {discount_code: string|null; manual_discount: ManualDiscount|null}): string | null`
  returns one of the three spec notes, or null.
- `freeShippingWaiver(o: {discount_total: number; lines: {discount_amount?: number}[]}): number`
  returns `max(0, discount_total − Σ discount_amount)`.
- `limitLabel(bps: number): string | null` returns "Store limit: 20% of merchandise"; null for
  10000; for 0 it returns "Manual discounts are turned off for this store."

- [ ] **Step 1: Failing unit tests** for each helper:
  - percent: 0.5 → 50, 12.5 → 1250, 100 → 10000; refuses 0, 0.001 and 100.01;
  - amount: "5" at exponent 0 → 5, and "1.5" at exponent 0 is refused; "5.00" at exponent 2 → 500;
  - a blank reason and a 256-char reason are refused;
  - notes for code only, order only, both and neither;
  - waiver with and without free shipping;
  - limit labels for 10000, 0 and 2000;
  - normalizers keep a missing `manual_discount` as null and default `discount_amount` to 0.
- [ ] **Step 2: Run** `npx vitest run src/queries/manualDiscounts.spec.ts`. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the spec and `pnpm type-check`. Expected: PASS. Commit with Task 4.

### Task 4: Store settings › Manual discount limit

**Files:**
- Modify: `admin/src/queries/commerceSettings.ts` (key type)
- Modify: `admin/src/pages/commerce/settings/components/StorePanel.vue` (Orders group)
- Test: `admin/src/queries/commerceSettings.spec.ts` or the StorePanel spec beside it

**Behaviour:** a radio group with three choices:
- **Server default** (shows "Server default: no limit" or "Server default: N%" from `default`);
- **No limit**;
- **Limit to** a percent input (0–99.99, two decimals).

The current choice comes from `overridden` and `value`. Saving sends null for server default,
10000 for no limit, and `round(N × 100)` for a limit. The control is disabled without Manage
commerce, matching the panel.

- [ ] **Step 1: Failing specs:**
  - each state loads from a settings payload;
  - each saves the exact body value (null / 10000 / 1250 / 0);
  - 0 shows "0%", not "No limit";
  - 100 and 99.999 are refused in the field.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the specs and `pnpm type-check`. Expected: PASS. Commit Tasks 3–4 as
  `feat(admin): manual discount limit in Store settings`.

### Task 5: Draft page discounts

**Files:**
- Create: `admin/src/pages/commerce/orders/components/ManualDiscountEditor.vue`
  - Props: `discount: ManualDiscount | null`, `exponent`, `pricesIncludeTax`, `disabled`.
  - Emits: `save(input)`, `remove()`.
  - Labels: "Amount off" (or "Amount off (incl. tax)") / "Percent off"; Reason with a counter
    from 230 characters on.
- Modify: `admin/src/pages/commerce/orders/components/DraftLineItemsCard.vue`:
  - a per-line Discount action, the instruction line, and "Total line discount" with its note;
  - saves through `queue.run` with `updateLine({manual_discount, expected_revision: queue.revision(...)})`.
- Modify: `admin/src/pages/commerce/orders/create.vue`:
  - the Order discount editor above the code, with the note "Applied after item discounts and
    any discount code. Doesn't reduce shipping.";
  - the limit label;
  - the Discounts row's waiver note;
  - the finalize cap panel.
- Test: `admin/src/__tests__/commerceDraftDiscounts.spec.ts`, `commerceDraftWorkspace.spec.ts`

**Rules (spec §3–4):**
- **Limit 0:** add and edit are hidden and the "turned off" note shows. An existing discount
  still shows with Remove.
- **422 on a sub-field** (`manual_discount.type|value|reason`): shown under that input.
- **422 on `manual_discount`:** Commerce's message, then the spec's "would total more than the
  limit" line, under the editor.
- **409 stale revision:** reload and keep the editor open with the typed values.
- **Finalize cap panel:** a finalize 422 whose field errors include `manual_discount` becomes
  conflict type `manual_discount_cap`. The panel shows `err.fieldErrors.manual_discount`
  verbatim, then "Reduce or remove a discount, then finalize."

- [ ] **Step 1: Failing specs:**
  - a line discount is saved with the exact body;
  - Remove sends `manual_discount: null`;
  - the order discount saves via PATCH draft;
  - the labels flip to "(incl. tax)";
  - limit 0 with an existing discount: no editor, Remove present;
  - each 422 lands under its field;
  - the cap 422 on save shows both lines;
  - Total line discount and the right note for code only, order only and both;
  - the free-shipping waiver note on Discounts while shipping shows as charged;
  - **cap lowered mid-draft:** meta says 20%, finalize 422 says "10%", and the panel shows "10%"
    and never "20%";
  - discount edits wait behind a scan (they go through the queue).
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the draft specs and `pnpm type-check`. Expected: PASS.
- [ ] **Step 5:** Splice the draft PATCH and line operations if the regenerated OpenAPI differs.
  Add the guide subsection "Give a discount" under "See the order". CHANGELOG "Added" bullet:
  "**Manual discounts on orders.** On the new order page, give a discount on any item or on the
  whole order, as an amount off or a percentage, with a reason. Item discounts come first, then
  any discount code, then the order discount; shipping is never reduced. Each item shows its
  total line discount." Commit `feat(admin): manual discounts on draft orders`.

### Task 6: Order page discounts and timeline

**Files:**
- Modify: `admin/src/pages/commerce/orders/[uuid]/index.vue`:
  - per line: the instruction with reason, author and time, plus "Total line discount" and its
    note;
  - under Totals: the order discount;
  - the Discounts waiver note;
  - the timeline writes out `draft_discount_set` / `draft_discount_cleared`.
- Create: `admin/src/pages/commerce/orders/components/discountEventText.ts`:
  - `discountEventText(event, lines, money): string | null`.
- Create: `tests/Integration/Commerce/ManualDiscountInvoiceTest.php`. This is the reconciliation
  test, used by Task 7 too.
- Test: `admin/src/__tests__/commerceOrderDetail.spec.ts`,
  `admin/src/pages/commerce/orders/components/discountEventText.spec.ts`

**Event text (spec §5):**
- set: "Item discount set on {name} ({sku}): {10% off | $5.00 off}, {amount money} ({reason}) by {actor}";
- cleared: "{Item|Order} discount removed (was {previous as % or money}, {reason}) by {actor}";
- a line scope not in `lines` gives "a removed item";
- a missing name gives "Former staff member" (from the filter).

- [ ] **Step 1: Failing tests:**
  - event text for set and cleared (amount and percentage), order and line scope, a removed item
    and a former staff member;
  - the order page shows reason, author and time per line and for the order;
  - "Total line discount" with notes;
  - the waiver note.
  - Integration `testManualDiscountsWithFreeShippingReconcile`. A finalized order has a line
    discount, an order discount and a free-shipping code. Through the mount:
    - Σ invoice `lines[].discount_minor` + (shipping before waiver − `shipping_total`) ==
      `totals.discount_minor`;
    - the invoice payload has no key named `reason`, `actor_uuid` or `manual_discount` at any
      depth.
- [ ] **Step 2: Run.** Expected: admin FAIL; the integration test PASSES (it pins Commerce).
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the specs, the integration test, `pnpm type-check` and phpcs. Commit
  `feat(admin): manual discounts on the order page`.

### Task 7: Invoice

**Files:**
- Modify: `admin/src/queries/commerceInvoice.ts` (line `discount_minor`)
- Modify: `admin/src/pages/commerce/orders/components/InvoiceDocument.vue`:
  - a Discount column, only when some line has one;
  - the Discounts note "Includes free shipping of $X" when `totals.discount_minor` >
    Σ line `discount_minor`;
  - shipping as charged.
- Modify: the order page's invoice modal (it shows the same totals).
- Test: `admin/src/__tests__/` invoice document spec (the existing InvoiceDocument spec)

- [ ] **Step 1: Failing specs:**
  - the column hides when every line discount is 0;
  - the waiver note shows exactly the difference;
  - shipping is the charged amount (shown once);
  - the rendered invoice text contains no reason, author or "manual".
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the specs, `pnpm type-check`, runtime-browser if any shop template changed
  (none expected). CHANGELOG: extend Task 5's bullet with "Invoices show each item's discount."
  Commit `feat(admin): line discounts on invoices`.

### Close-out

- [ ] One at a time:
  - shard B;
  - unit;
  - the tenancy harness;
  - phpcs on touched PHP;
  - the admin suite;
  - `pnpm type-check`.

  Then reset the test DB.
- [ ] One fresh whole-change reviewer (Opus) with this plan's Review Focus, then one TDD fix pass.
- [ ] Final report with "Rulings I made" and "Deferred minors".
