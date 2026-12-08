# Cost, barcode and scanning — design

Status: agreed in chat 2026-12-07, amended after the builder check and the owner's review the
same day. Phase 3, piece 1, of the framework 1.106 / extensions update plan. Depends on Commerce
1.19.0 (published) and on a Commerce follow-up release (§3, called 1.20 below); §1 says which
parts wait for it.

## Intent

Staff record what each variant costs and its barcode, sell at the counter by scanning barcodes
into a draft order, and see on the dashboard what each product earned after the cost of the goods.
The figures have to be ones the shop can act on: a margin that is known to read high is not
shown. Costs are private, which means private from staff who have not been given access as well as
from shoppers.

## Goals

- Variant cost (unit cost, minor units) and barcode, edited on the product's variants.
- Scanning in the existing draft order page: every deliberate scan adds one unit, and a retry
  after a timeout never adds the same scan twice.
- Top products on the commerce dashboard gains "Cost of goods" and "Gross margin".
- Two permissions, "View costs" and "Edit costs", enforced on every surface that carries cost.

## Non-goals

- A separate counter-sale screen, or a separate margin report page.
- Cost history per variant, or average or FIFO costing (cost is the snapshot Commerce records on
  each order line).
- Barcode label printing, or barcode uniqueness (Commerce allows duplicates by design).

## Anti-goals

- A margin figure shown as valid when it is known to read high: older orders without a recorded
  net split, or refunds not assigned to products.
- A partial cost presented as the total cost.
- Cost reaching anyone without "View costs" by any route: admin API, Thallo's own endpoints,
  exports, webhooks, storefront JSON or pages.
- A scan lost to a fast second Enter, or doubled by a retry.

## Approaches

1. **Commerce enforces cost access and computes net margin; Thallo binds the rule and builds the
   screens (chosen).** Commerce 1.19.0 ships `CostAccessPolicy`, `CostAccessMiddleware` on every
   admin route, `CostFields::KEYS` with a guard test, and net-based margin. Thallo binds its
   permissions to the policy and builds the UI.
2. Thallo strips cost from responses itself. Fails open whenever Commerce adds a field. Rejected.
3. Thallo computes margin from order rows. Thallo cannot reconstruct the discount and tax split
   correctly. Rejected.

## Design

### 1. Dependency

- First, `packages/thallo-commerce/composer.json` requires `glueful/commerce` `^1.19.0` and the
  root lockfile is updated. Later, when 1.20 is published, both move to `^1.20.0` in the first
  task that needs it.
- Release gates, by feature:

  | Feature | Can ship on | Waits for (§3 item) |
  |---|---|---|
  | Product fields (§6), cost permissions and privacy (§2, §4, §5) | 1.19.0 | nothing |
  | Scanning (§7) | 1.20 | lookup option labels (3), draft line operation IDs (5) |
  | Refund attribution (§9) | 1.20 | unconditional quantity bounds (2), shipping remainder bound (6) |
  | Mixed restock in one refund (§9) | 1.20 | per-line restock (7); until then the form blocks the mix |
  | Dashboard margin (§8) | 1.20 | complete reliability metadata (1) |

  A feature ships only when everything in its row is published. If 1.20 lands without one item,
  the features that need it wait for the release that has it.
- Commerce 1.19 appends `commerce_cost_access` to every admin mount.
  `tests/fixtures/commerce_admin_mount_inventory.json` and `AdminMountParityTest` are updated to
  expect it last on every mounted route. `AdminMountAllowlist` gains no new routes.
- Migration 028 (order line `net_amount` / `charged_amount`) and the 1.20 migrations, if any, run
  through the normal update path. The update proof covers them.

### 2. Permissions

- New capabilities in `CapabilityCatalog`:
  - `commerce.costs.view`, labelled "View costs";
  - `commerce.costs.edit`, labelled "Edit costs", which `implies` `commerce.costs.view`.

  Both sit in the Commerce group with `platform_only => false`. Neither is implied by
  `commerce.view` or `commerce.manage`.
- Seeded by a `thallo-commerce` migration, the same way as `002_SeedCommercePermissions`.
- Default holders:
  - superusers, which bypass as today;
  - Aegis `administrator`, granted by a new dependent migration in the style of 014 and 017;
  - workspace `owner` and `admin`, by adding both slugs to `role_matrix` in `config/tenancy.php`
    and `skeleton/config/tenancy.php`.

  `member`, `viewer` and custom roles get nothing unless granted explicitly.
- The builder confirms whether `role_matrix` is read at runtime from the install's own config
  file. If it is, existing installs keep their old matrix. That needs a CHANGELOG upgrade note,
  plus a setup diagnostics warning when the matrix gives an owner or admin role `commerce.manage`
  without the cost slugs.
- Editing costs requires viewing them. This holds through `implies`. As a second guard, the policy
  answers `canEditCost` as "edit and view".

### 3. Commerce follow-up (1.20), a dependency, not Thallo wording

Commerce work is not part of this plan: it ships in the Commerce repo as its own release. The
tasks that need it are blocked as §1's table says. Thallo asks Commerce for the following:

1. **Per-row reliability metadata on the products report.**
   - `sold_quantity_without_net`: units on order lines in the range whose `net_amount` or
     `charged_amount` is null.
   - `refund_lines_without_net`: refund lines completed in the range, of any quantity (money-only
     lines with quantity 0 included), whose order line has no `net_amount` or `charged_amount`.
     Counted in lines, not units, because a money-only refund has no units yet its net refund is
     unreliable.
   - `unattributed_refund_count`: completed refunds in the range with no refund lines, on orders
     that contain the row's variant.

   `gross_margin_minor` should be null whenever any of the three is above zero. These counts are
   not cost-class, so they stay out of `CostFields`. Commerce test: an old sale (no net split)
   outside the selected range, with a quantity-0 refund inside it, gives
   `refund_lines_without_net = 1` and a null margin.
2. **Refund line bounds without restock.** `0 ≤ quantity ≤` the order line's quantity, less the
   units already returned on earlier refund lines. Today the bound is enforced only when
   restocking, and the report reverses cost by refund-line quantity.
3. **Option labels on lookup items.** `variants/lookup` items carry each variant's option
   values, so the §7 choice list can name the variant without extra fetches.
4. **An invariant test.** For placed and finalized orders in both tax modes, with per-line and
   aggregate tax calculators, a discount code, and manual line and order discounts:
   - Σ line `charged_amount` + shipping charged = `grand_total`;
   - Σ line discount = `discount_total` (merchandise part).

   The parts themselves are already verified (below). This pins the whole.
5. **Draft line operation IDs (idempotency).** The draft add-line and update-line endpoints accept
   an `operation_id`, unique per draft. Commerce records it in the same transaction as the line
   change. A repeat with the same ID changes nothing and returns the current draft, marked as a
   replay. The replay check runs before the revision check, so a retry carrying the now-stale
   revision is still recognised as a replay, not refused or reapplied. A different ID is a new
   operation. `expected_revision` still applies to new operations: it protects against
   concurrent edits but does not replace the ID.
6. **Shipping remainder bound on refunds.** The part of a refund not assigned to lines may not
   exceed the order's shipping total, less what earlier completed refunds left unassigned. Checked
   server-side, under the same lock as the refundable balance.
7. **Per-line restock.** `restock` becomes per refund line, so one refund can restock a returned
   item and refund money on another line.

**Arithmetic already verified in 1.19.0.**
- `LargestRemainder::distribute` floors each share, gives the leftover units to the largest
  remainders with ties broken by ascending key, and returns values that sum exactly to the total.
  It is tested for exact sums, tie-breaks and input-order independence.
- `DiscountAllocation` and the aggregate tax split in `LineNetAmounts` both use it.
- With a per-line calculator, line tax comes from the calculator's own breakdown.

### 4. Cost access policy binding

- `Thallo\Commerce\Authorization\ThalloCostAccessPolicy` implements `CostAccessPolicy` through
  `PermissionRequirementAuthority`, the same seam `CommerceMetaController` uses:
  - `canViewCost` is `allows($request, ['commerce.costs.view'])`;
  - `canEditCost` is `allows($request, ['commerce.costs.edit'])` and view.
- Bound in `CommerceIntegrationServiceProvider` under the contract id Commerce documents.
- `GET` commerce meta gains `can_view_costs` and `can_edit_costs`, which the admin uses to show or
  hide cost UI. The server stays the authority: a hidden field is not the protection.

### 5. Cost privacy, end to end

Each surface below gets a rule and a test.

| Surface | Rule |
|---|---|
| Commerce admin routes (mounted) | Commerce's middleware strips cost from responses without view, and refuses cost writes without edit (403). |
| Thallo's own commerce admin routes (`packages/thallo-commerce/routes/admin-routes.php`: complete-sale, order search, order export, product links, payments, meta) | The group also carries `commerce_cost_access`, so a future cost field on any of them is stripped too. |
| Order CSV export (`OrderCsvWriter`) | Has a fixed column list with no cost. A test pins that no `CostFields` key is a column. |
| Inventory or stock export | None exists in Thallo today. If one is added, it carries the middleware or checks `commerce.costs.view`. Noted in the guard test's docblock. |
| Outgoing webhooks (`DispatchWebhookListener`) | Forwards content events only, never commerce rows. A test pins that a commerce event never reaches the dispatcher. |
| AI tools / MCP | Thallo has none that read commerce data. The guard test (below) fails if a Thallo source file outside the allowed list names a cost key. |
| Seller (marketplace) routes | Commerce shows a seller its own variant cost and lets it set it. That is the seller's own data, so the staff permissions don't apply (owner-approved). Sellers manage their own costs only through seller-authorized routes, with workspace and seller ownership enforced server-side. Tests pin that one seller never sees or sets another seller's cost, that a seller in workspace A can't reach workspace B, and that the admin marketplace group is filtered for staff. |
| Storefront API (`/commerce/products`, cart, checkout, customer orders) | Commerce allowlist projections. Thallo tests assert that no `CostFields` key appears at any depth. |
| Shop pages and shop JSON (product, grid, featured, wishlist, cart) | View models list their fields. The same any-depth assertion runs over the shop JSON endpoints, and the HTML is checked for the seeded cost and barcode values. |
| Order emails and invoices | Built from named fields. Test: a seeded cost value never appears in rendered email or invoice HTML. |

Guard test (`CostPrivacyGuardTest`):
- Walks `packages/*/src`, `core/src` and `admin/src` for any `CostFields::KEYS` string literal.
- It fails unless the file is on a short, reviewed list: the policy binding, the admin cost UI
  files, and the tests.

Denied-path tests, with a `commerce.manage` user lacking the cost permissions and a
`commerce.costs.view` user lacking edit:
- Reads: product show, variant list, order show (`unit_cost`), stock movements, products report.
  Each response has no cost key at any depth.
- Writes, each refused with 403 and nothing changed:
  - variant update with `cost_price` set;
  - variant update with `cost_price: null` (clearing);
  - variant create with a cost;
  - stock receipt with `unit_cost`;
  - bulk variant change with a cost.
- The view-only user's reads include cost, and its writes are refused.

### 6. Product fields (admin)

- `PricingStockCard.vue` / `VariantsPanel.vue` gain:
  - **Cost** (money input, optional). Empty means unknown, sent as `null`; `0` is a known zero.
  - **Barcode** (text, 1–64 printable ASCII; empty clears it, sent as `''`).
- Cost is hidden without `can_view_costs`, and read-only without `can_edit_costs`.
- When the user can't edit cost, every save path leaves the cost key out of the payload, because
  Commerce refuses any write that carries it, `null` included. That covers variant save, create,
  bulk edit and duplicate. Server-side duplication still copies cost.
- The stock-receipt dialog's unit cost field follows the same rule.
- Barcode needs no extra permission (`commerce.manage` to edit, as today).

### 7. Scanning in the draft order page

- A scan box on `orders/create.vue` above `DraftLineItemsCard`. A USB scanner types the code and
  Enter, the same as a person typing.
- Each Enter puts the trimmed code on a FIFO queue in the page. One worker drains it one item at a
  time, so two quick Enters are two items processed in order.
- For each item:
  1. `GET /commerce/admin/variants/lookup?code=`. Commerce matches the barcode first, then the SKU.
  2. No match: a "No product with code X" message. The queue moves on.
  3. Several matches (`items.length > 1`): a choice list, each entry showing product, variant
     options and SKU. The queue pauses until the operator picks one or dismisses the list.
     Nothing is ever picked silently.
  4. One eligible variant (or the chosen one): if the draft already has a line for that variant
     with no addons, `updateLine` its quantity + 1; otherwise `addLine` quantity 1. Draft lines
     do not merge in Commerce, so the client decides. Both send the draft's current
     `expected_revision`.
  5. Ineligible (Commerce's `eligible: false` reasons): the existing ineligible-reason message,
     and the queue moves on. Stock is not an eligibility reason (Commerce doesn't check stock on
     draft lines): when the lookup's tracked `quantity` is 0 or less the line is still added, with
     a "Stock shows N" warning, and finalize stays the authority (my call: the cashier is holding
     the item; a wrong count must not block the sale).
- **Exactly once per deliberate scan.** Each Enter creates a new operation ID (a UUID) for its
  queue item. Every send of that item, first try and retries, carries the same ID and the
  revision the worker read last.
  - While the queue is busy, every other draft change on the page (discount code, customer,
    recalculate, line edits) waits its turn in the same queue, so the page never races itself.
  - After a timeout or network error, the worker resends with the same ID. Commerce either
    applies it (the first send never landed) or replays it (it did). Either way the scan counts
    once, whatever another tab did meanwhile.
  - A 409 `stale_revision` on a new operation means another edit got in first. The worker
    reloads the draft, re-plans the item (an update of the variant's line, or a new line),
    and resends with the same ID.
  - After three failed attempts the item stops with an error naming the code. It is never
    dropped silently, and the operator can retry it, which reuses the ID.
- Tests (integration, against Commerce):
  - Scan A's first send fails before reaching the server. Tab B then adds the same variant.
    A's retry with its ID adds one more unit: two units in total.
  - Scan A lands but its response is lost. Tab B then changes that line's quantity. A's retry
    with the same ID and the stale revision is a replay: nothing changes and tab B's quantity
    stands.
  - Two quick Enters on one code give two IDs and two units.
- Focus returns to the scan box after every outcome, success or failure, including after the
  choice list closes.
- The queue shows a small "processing N" indicator while it is not empty.

### 8. Dashboard: Cost of goods and Gross margin

- `TopProductsTable.vue` gains two columns, shown only with `can_view_costs` (Commerce strips the
  data anyway):
  - **Cost of goods**, from `cost_minor`;
  - **Gross margin**, from `gross_margin_minor`.
- A value is shown only when the API supplies it and nothing marks it unreliable. Otherwise "—"
  with every reason that applies, each on its own line:
  - `sold_quantity_without_cost > 0`: "Cost missing for X units", with X =
    `sold_quantity_without_cost`. If only `refunded_quantity_without_cost > 0`: "Cost missing for
    X refunded units".
  - `sold_quantity_without_net > 0` or `refund_lines_without_net > 0`: "Margin unavailable for
    some older sales." No count is shown: one counts units, the other refund lines.
  - `unattributed_refund_count > 0`: "Margin unavailable: some refunds aren't assigned to
    products." (Owner-approved wording.)
- Cost of goods with missing cost shows "—", not the partial sum. Cost coverage alone never makes
  a margin shown; all three counts must be zero.
- Eligibility is never inferred from the date range.
- The columns ship once the reliability metadata is published (§1). Before that, Thallo shows
  neither column.
- Accepted consequence: every refund made in Thallo before §9 ships has no lines, so a product on
  an order with such a refund shows "—" for Gross margin in any period that includes the refund,
  permanently. No backfill screen in piece 1. The CHANGELOG and the commerce guide say that
  affected periods show "—" because the original refunds lack product attribution.

### 9. Refund attribution (trace result)

Today `RefundSlideover.vue` sends `{amount, reason, restock}` and never sends `lines`. So no
Thallo refund ever reaches the products report: net sales are not reduced and cost is not
reversed. Piece 1 fixes the form:

- The slideover lists the order's lines. For each line the operator can enter:
  - **Returned quantity**, 0 up to what's left to return (ordered less earlier refund-line
    quantities);
  - **Amount**, defaulting to that share of the line's charge when a quantity is entered.
- Rules:
  - A money-only refund (price adjustment, goodwill) sends `quantity: 0` with an amount.
  - Every line with an amount or a quantity is always sent. Money-only lines are never left out.
  - Restock applies only to lines with returned quantity > 0.
    - Before per-line restock (§3 item 7): Commerce's single `restock` flag requires every sent
      line to have quantity > 0. So when restock is on and any line is money-only, the form
      blocks submission and says: "A refund can either restock returned items or refund money
      without a return, not both. Make two refunds."
    - After per-line restock: each returned line has its own restock choice, and the mix is
      allowed.
  - Any part of the amount not assigned to lines is treated as shipping. It may not exceed the
    remaining refundable shipping: the order's shipping total, less what earlier completed
    refunds left unassigned. Thallo computes this from the order's refunds and their lines for the
    form, and Commerce enforces it (§3 item 6). Beyond that, the form asks for the rest to be
    assigned to lines.
- The client always sends `lines` when the order has lines.

Tests:
- A money-only refund stores refund lines with quantity 0, leaves `cost_minor` unchanged, and
  reduces `net_refunded_minor`.
- A returned quantity of 2 at a recorded `unit_cost` of 300 lowers `cost_minor` by exactly 600.
- With shipping 500, a first refund leaving 300 unassigned lets a second refund leave at most
  200 unassigned. 201 is refused by the form and by Commerce.
- Restock on with a money-only line is blocked with the two-refunds message, and nothing is sent.
- Restock with quantity 0 is impossible in the UI and refused by the server.

### 10. Changelog and docs

- One `[Unreleased]` bullet per user-visible change, each in its own commit:
  - cost and barcode fields;
  - scanning;
  - dashboard columns;
  - cost permissions (with the upgrade note on `role_matrix` if §2 confirms it);
  - refund line attribution.
- `docs/guides/18-commerce.md`: a section on costs, permissions and scanning.

## Left to the builder

- Component placement and copy beyond the strings fixed above.
- Where the scan queue lives (composable vs component). It must survive the line list
  re-rendering.
- Exact list of files on the guard test's allowed list.
- How the 1.19-only and 1.20 tasks are ordered within the plan.
