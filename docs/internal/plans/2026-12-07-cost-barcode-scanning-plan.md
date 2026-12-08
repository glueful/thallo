# Cost, barcode and scanning — Implementation Plan

> Amended 2026-12-07 after plan review: the cost-permission notice moved to core and reaches
> operators through the tenancy diagnostics contract (Task 2); `commerce_cost_access` is attached
> after each route's permission middleware, and the order is tested (Task 3); workspace
> authorization proofs (Task 3); form submissions proven through mounted components (Task 5);
> `cost_price` typing distinguishes hidden from unknown (Task 5).

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Staff record variant cost and barcode, and only staff with "View costs" and "Edit costs" can see and change costs. The plan also stages scanning, refund line attribution and dashboard margin behind the Commerce releases they need.

**Architecture:** Commerce 1.19.0 owns cost enforcement:
- `CostAccessPolicy`;
- `CostAccessMiddleware`, appended to every admin mount;
- `CostFields::KEYS`.

Thallo binds the policy to two new capabilities, adds Commerce's middleware to its own commerce admin routes, proves privacy on every surface with response and denied-write tests, and builds the admin fields.

Part B tasks are written now but may not start until their gate in the table below is met. Each Part B task gets its detailed steps in a plan amendment when its gate opens: the Commerce release defines the exact wire contract it builds on.

**Tech Stack:** PHP 8.3 (MAMP PHP 8.4 locally), glueful/commerce 1.19.0, Vue 3 + Nuxt UI + Pinia Colada, PHPUnit 10, Vitest.

**Spec:** `docs/internal/superpowers/specs/commerce/2026-12-07-cost-barcode-scanning-design.md`

## Global Constraints

- **Capabilities.** Exactly two new ones:
  - `commerce.costs.view`, labelled "View costs";
  - `commerce.costs.edit`, labelled "Edit costs", which `implies` `commerce.costs.view`.

  Both in the Commerce group, `platform_only => false`. Neither `commerce.view` nor
  `commerce.manage` implies either.
- **Default holders.**
  - Aegis `superuser` and `administrator`, never `workspace_manager`.
  - Workspace `owner` and `admin`, in a new install's `config/tenancy.php`.
  - `member`, `viewer` and custom roles only by explicit grant.
- **Existing installs.** `config/tenancy.php` is the operator's own copy, read at runtime by
  `RoleMatrix` (`core/src/Content/Authorization/RoleMatrix.php:18`). Thallo never rewrites it. The
  upgrade note tells operators to add the two slugs, as the `workflow.bypass` note did
  (CHANGELOG.md:2276). A deliberate restriction therefore stays in place. Until an operator adds
  the slugs, their workspace owners and admins can't see costs, which fails closed.
- **Package boundary.** `packages/thallo-commerce` never references `Thallo\Core\`. That is
  enforced by `tests/Integration/Commerce/InertnessTest.php`. Cross-package information goes
  through `packages/thallo-contracts`.
- **Commerce meta flags.** `can_view_costs` and `can_edit_costs`, where `can_edit_costs` means
  edit and view.
- **Cost semantics.**
  - `cost_price`: minor units. `null` is unknown and `0` is a known zero.
  - `barcode`: 1–64 printable ASCII; `''` clears it.
  - A client without edit never sends a cost key, not even `null`.
- **Commerce constraint.** `glueful/commerce` `^1.19.0` in Part A. Part B raises it to the gating
  release in the task that first needs it, never earlier.
- **House rules.**
  - No `Co-Authored-By` or AI trailers.
  - Commit only, never push.
  - CHANGELOG `[Unreleased]` bullet in the same commit as the change.
  - phpcs is judged by its exit code.
  - Admin gate: `pnpm type-check`.
  - Format touched admin files only (`npx oxfmt <files>`).
  - MAMP PHP first on PATH: `export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH`.
  - Gates run one at a time, attached.
  - After using the test DB: `composer test:reset-db && composer test:migrate`.
  - New `tests/Integration` files go into an `INTEGRATION_SHARD_*` in `.github/workflows/ci.yml`,
    keeping shards under about 3 minutes.

## Release gates (spec §1)

| Task | Starts when the published Commerce release has |
|---|---|
| 1–6 (Part A) | 1.19.0 (published) |
| 7 Scanning | §3.3 lookup option labels **and** §3.5 operation IDs meeting every gate check in Task 7 |
| 8 Refund attribution | §3.2 refund quantity bounds without restock **and** §3.6 shipping remainder bound meeting Task 8's checks |
| 9 Mixed restock | §3.7 per-line restock (Task 8 done) |
| 10 Dashboard margin | §3.1 all three reliability counts, with `gross_margin_minor` null when any is above 0 |

A gate is checked against the published Commerce source and CHANGELOG, not against an
announcement. If a check fails, the task stays blocked and the gap goes back to Commerce. Thallo
never compensates with wording or client-side estimates.

## Review Focus

1. **A user with `commerce.manage` but no cost permission saves a variant's price.** The save
   succeeds because no cost key is sent. Tests: Task 3
   `testManageWithoutCostEditCanStillUpdatePrice`; Task 5 spec `omits cost from every payload
   without edit`.
2. **Clearing a cost with `null` by a user who can view but not edit.** 403, and nothing changes.
   Test: Task 3 `testViewOnlyUserCannotClearCostWithNull`.
3. **Cost nested deep in a response:** order show `lines[].unit_cost`, stock movements, the
   products report. Stripped at any depth for a user without view. Test: Task 3
   `testDeniedReadsCarryNoCostKeyAtAnyDepth`, using a recursive key walk.
4. **An existing install whose `role_matrix` predates the slugs.** No automatic grant, and a
   diagnostics notice tells the operator. Test: Task 2
   `testDiagnosticsNoticeWhenAManageRoleLacksCostSlugs` and
   `testNoNoticeWhenTheOperatorGrantedThem`.
5. **A Thallo-owned commerce route** (complete-sale or order search) returning a commerce row with
   cost to a user without view. Stripped, because the group carries `commerce_cost_access`. Test:
   Task 3 `testThalloCommerceRoutesCarryCostAccess`.

---

## Part A — on Commerce 1.19.0

### Task 1: Commerce 1.19.0 and mount parity

**Files:**
- Modify: `packages/thallo-commerce/composer.json` (`"glueful/commerce": "^1.19.0"`), `composer.lock`
- Modify: `tests/Integration/Commerce/AdminMountParityTest.php` (stack shape assertion near line 135)
- Modify: `tests/fixtures/commerce_admin_mount_inventory.json` only if 1.19 changed route keys (it shouldn't)
- Modify: `CHANGELOG.md`

**Interfaces:**
- Produces: Commerce 1.19 classes are available to later tasks:
  - `Glueful\Extensions\Commerce\Contracts\CostAccessPolicy`;
  - `Glueful\Extensions\Commerce\Support\CostFields::KEYS`;
  - the middleware alias `commerce_cost_access`.

- [ ] **Step 1: Update the parity test first.** Every mounted route's middleware stack ends with
  `commerce_cost_access`. The element before it is the mode's permission requirement, which the
  test asserts today with `end($middleware)`. Keep the `auth` assertion. Add a negative check: no
  mounted route lacks `commerce_cost_access`.
- [ ] **Step 2:** run `vendor/bin/phpunit tests/Integration/Commerce/AdminMountParityTest.php`.
  Expected: FAIL. On 1.18.1 the stack ends in the permission requirement.
- [ ] **Step 3:** `$S/bin/composer update glueful/commerce --with-dependencies` after raising the
  constraint. Then `composer test:migrate`; migration 028 is expected to run.
- [ ] **Step 4:** run the parity test again. Expected: PASS. Then run the shard holding
  `tests/Integration/Commerce` (`$S/rg.sh <shard>`) and `$S/rg.sh unit`. Expected: green. A failure
  that pins an exact admin response key set means a test needs `CostFields` awareness, not a code
  change. Rule it in the ledger.
- [ ] **Step 5: Commit** `chore(commerce): require glueful/commerce ^1.19.0`. The CHANGELOG
  `[Unreleased]` bullet says that Commerce 1.19 records each order line's net sales and lets staff
  permissions control cost visibility, and that the update runs one migration.

### Task 2: Cost capabilities, grants and the existing-install notice

**Files:**
- Modify: `core/src/Content/Authorization/CapabilityCatalog.php` (beside `commerce.manage`, line 40)
- Create: `core/database/dependent-migrations/018_GrantCostPermissions.php`. Copy the shape of
  `017_GrantWebhookPermissions.php`: ensure both permission rows (category `commerce`,
  `is_system` true), then grant to `superuser` and `administrator`. `down()` removes the rows and
  their grants.
- Modify: `config/tenancy.php`, `skeleton/config/tenancy.php` (`owner` and `admin` lists)
- Modify: `packages/thallo-contracts/src/Tenancy/RolePolicyDiagnostics.php`. Add
  `costCapabilityGaps(): list<string>`, the workspace role slugs that hold `commerce.manage` but
  not `commerce.costs.view` in the configured role matrix.
- Modify: `core/src/Content/Authorization/RolePolicyDiagnostics.php`. Implement it from
  `RoleMatrix::capabilities()`, read-only. Inject `RoleMatrix` through its
  `CoreServiceProvider` definition (line 2494).
- Modify: `packages/thallo-tenancy/src/Enablement/TenancyDiagnostics.php`. Add a `cost_permissions`
  section, reached through the existing `?RolePolicyDiagnostics $rolePolicy`.
- Modify: `admin/src/queries/tenancyDiagnose.ts` and `admin/src/pages/settings/workspaces/index.vue`,
  only if the page doesn't already render every section generically, including `status: 'info'`.
- Modify: `CHANGELOG.md` (bullet plus upgrade note)
- Test: the catalog test, new `tests/Integration/Commerce/CostPermissionsTest.php`, the existing
  `TenancyDiagnostics` test, and the workspaces page spec

**Interfaces:**
- Produces: the capability slugs `commerce.costs.view` / `commerce.costs.edit`, holding the
  constraints above.
- Produces: `RolePolicyDiagnostics::costCapabilityGaps(): list<string>` (contracts).
- Produces: the tenancy report section `cost_permissions`. It is
  `{status: 'ok', detail: []}`, or `{status: 'info', detail: {roles: list<string>, message: string}}`.
  It is `info`, not `warn`, because a restriction may be deliberate.

**Where operators see it:** Settings › Workspaces, which renders `GET /tenancy/diagnose`, and
`php glueful thallo:tenancy:diagnose`. Both come from the same `TenancyDiagnostics::report()`.
`CommerceIntegrationDiagnostics` is not touched.

- [ ] **Step 1: Failing tests.**
  - `testCostEditImpliesCostView`: `commerce.costs.edit` implies `commerce.costs.view`.
  - `testCommerceManageImpliesNeitherCostCapability`.
  - `testMigrationGrantsSuperuserAndAdministratorOnly`: after migrating, `administrator` has
    both; `workspace_manager` has neither; running the migration twice adds no duplicate rows.
  - `testNewInstallOwnerAndAdminHoldCostSlugs`: `RoleMatrix` built from the repo's
    `config/tenancy.php` allows both for `owner` and `admin`, and neither for `member` or
    `viewer`. A second assertion reads `skeleton/config/tenancy.php` and requires the same lists.
  - `testCostCapabilityGapsNameRolesWithManageButNoCostView`: a config override gives `admin`
    `commerce.manage` without the cost slugs. The result is `['admin']`. Repo config gives `[]`.
  - `testTenancyReportShowsCostPermissionsInfo`: with that override, `report()['cost_permissions']`
    has status `info`, its roles are `['admin']`, and its message is exactly "Workspace roles
    admin can manage commerce but can't see costs. If they should, add commerce.costs.view (and
    commerce.costs.edit) to them in config/tenancy.php." The config is unchanged afterwards.
  - Workspaces page spec: a report with that section renders the message on Settings ›
    Workspaces.
  - `InertnessTest` stays green (run it in Step 4).
- [ ] **Step 2:** run them. Expected: FAIL (unknown capability, no migration, no method or
  section).
- [ ] **Step 3: Implement.** The catalog entries, migration 018, both config files, the contract
  method, its core implementation, the tenancy section, and the page change if needed.
- [ ] **Step 4:** run the tests, `InertnessTest`, and the workspaces spec plus
  `pnpm type-check` if the admin changed. Expected: PASS. Also run any policy-manifest or catalog
  snapshot test. If a hash fixture pins the catalog, regenerate it with the manifest command and
  say so in the commit.
- [ ] **Step 5: Commit** `feat(permissions): View costs and Edit costs`. The CHANGELOG
  `[Unreleased]` entry has two parts.
  - A bullet: new permissions "View costs" and "Edit costs". Superusers, administrators, and
    workspace owners and admins hold them by default. Editing needs viewing.
  - An upgrade note: "**Add `'commerce.costs.view'` and `'commerce.costs.edit'` to the `owner`
    and `admin` lists in your `config/tenancy.php`** if you run workspaces and those roles should
    see and set costs. That file is your own copy. Until you do, workspace owners and admins
    don't see costs. Settings › Workspaces lists roles that can manage commerce without them."

### Task 3: Bind the policy; filter Thallo's own commerce routes; denied-path tests

**Files:**
- Create: `packages/thallo-commerce/src/Authorization/ThalloCostAccessPolicy.php`
- Modify: `packages/thallo-commerce/src/CommerceIntegrationServiceProvider.php`. Bind it under the
  contract id Commerce documents (read `CommerceServiceProvider` 1.19 for the id).
- Modify: `packages/thallo-commerce/src/Http/CommerceMetaController.php` (two flags)
- Modify: `packages/thallo-commerce/routes/admin-routes.php`. The router adds each route's own
  `->middleware('content_permission:…')` after the group stack. So `commerce_cost_access` is
  attached on each route after its permission middleware, never in the group array. Use a small
  local closure in the routes file, applied to every route in the group. A route added later
  without it fails the order test below.
- Modify: `CHANGELOG.md`
- Test: new `tests/Integration/Commerce/CostAccessTest.php`; the existing meta endpoint test

**Interfaces:**
- Consumes: Task 2 slugs; `PermissionRequirementAuthority::allows(Request, list<string>): bool`.
- Produces:
  - `ThalloCostAccessPolicy implements CostAccessPolicy`. `canViewCost($context, $request)` is
    `allows($request, ['commerce.costs.view'])`. `canEditCost` is edit and view.
  - Meta JSON `can_view_costs: bool`, `can_edit_costs: bool`.

- [ ] **Step 1: Failing tests** in `CostAccessTest`. Users:
  - **M**: `commerce.manage`, no cost slugs.
  - **V**: `commerce.manage` and `commerce.costs.view`.
  - **E**: `commerce.manage` and `commerce.costs.edit`.

  Seed one product whose variant has `cost_price` 300 and barcode `4006381333931`. Seed one
  placed order of it, plus one stock receipt with `unit_cost` 300.
  - `testDeniedReadsCarryNoCostKeyAtAnyDepth` (M): GET product show, the variant list (product
    show variants), order show, stock movements and the products report. A recursive walk finds
    no key from `CostFields::KEYS` at any depth, and the barcode is still present.
  - `testViewOnlyUserReadsCost` (V): product show has `cost_price` 300; order show lines have
    `unit_cost` 300.
  - Denied writes, each 403 for M and V, with the DB value unchanged afterwards:
    - `testViewOnlyUserCannotSetCost`: PATCH variant `{cost_price: 500}`;
    - `testViewOnlyUserCannotClearCostWithNull`: PATCH variant `{cost_price: null}`;
    - `testDeniedUserCannotCreateVariantWithCost`: POST products/{uuid}/variants with `cost_price`;
    - `testDeniedUserCannotCreateProductWithVariantCost`: POST products with a nested variant cost;
    - `testDeniedUserCannotReceiveStockWithUnitCost`: POST stock adjust `{reason: received, unit_cost: 300}`.
  - `testManageWithoutCostEditCanStillUpdatePrice` (M): PATCH `{price: 1500}` returns 200.
  - `testEditorSetsAndClearsCost` (E): PATCH 500 gives 500; PATCH `null` gives null.
  - `testThalloCommerceRoutesCarryCostAccess`: for every route named `thallo.commerce.admin.*`,
    read the live router's resolved middleware list, the order the pipeline runs it in. The last
    element is `commerce_cost_access`. The element before it is that route's `content_permission:…`
    entry. Then prove it works: as M, call a Thallo route that returns commerce rows (order
    search or complete-sale) and walk it for cost keys.
  - Workspace authorization (`tests/Integration/Tenancy/WorkspaceCostAccessTest.php`, extending
    `RetrofittedTenantTestCase`; opt-in like the other retrofit suites):
    - `testSameUserSeesAndEditsCostInAButNotB`: user U is `admin` in workspace A and `member` in
      B. In A, meta has `can_view_costs` and `can_edit_costs` true, product show has
      `cost_price`, and PATCH `{cost_price: 500}` returns 200. In B, both flags are false, the
      read has no cost key, and the PATCH returns 403 with the value unchanged.
    - `testWorkspaceRevokeOverrideDeniesCost`: U is `admin` in both, and B has a
      `tenant_role_overrides` revoke for `commerce.costs.view`. The same assertions hold for B.
    - `testOldRoleMatrixStaysDeniedDespiteGlobalAdministratorGrant`: the config override is a
      pre-1.19 `role_matrix` without the cost slugs, and U also holds the global Aegis
      `administrator` role, which has the cost permissions through migration 018. Inside a
      workspace where U is `admin`, flags are false, reads carry no cost, and writes return 403.
      If the authority does let a global grant through inside a workspace, stop and report: that
      is a design question, not something to patch in the test.
  - Meta: M gives `can_view_costs` false and `can_edit_costs` false; V gives true/false; E gives
    true/true; a superuser gives true/true.
- [ ] **Step 2:** run. Expected: FAIL. With the default `AllowAllCostAccess`, M reads cost and
  writes succeed, and the meta flags are absent.
- [ ] **Step 3:** implement the policy, the binding, the meta flags and the route middleware.
- [ ] **Step 4:** run `CostAccessTest`, the meta test and the parity test. Expected: PASS. Add
  `CostAccessTest` to a shard.
- [ ] **Step 5: Commit** `feat(commerce): enforce cost permissions on the admin API`, with a
  CHANGELOG bullet. A clean DB reset follows.

### Task 4: Cost privacy on every other surface

**Files:**
- Create: `tests/Integration/Commerce/CostPrivacySurfacesTest.php`
- Create: `tests/Unit/Commerce/CostPrivacyGuardTest.php` (supplementary only)
- Modify: production code only where a test fails. The test is the deliverable.

**Interfaces:**
- Consumes: `CostFields::KEYS`; the seeded product (cost 300, barcode `4006381333931`) and order
  from Task 3's helpers. Extract them to `tests/Support/CostFixtures.php` if both tests need them.

- [ ] **Step 1: Write the surface tests.** Each one fails if a cost key, or the value `300` in a
  cost position, appears.
  - `testStorefrontApiHasNoCostAtAnyDepth`: `/commerce/products`, `/commerce/products/{slug}`,
    the cart after adding the variant, checkout quote, and the customer's order view. Recursive
    key walk.
  - `testShopJsonHasNoCost`: `/_shop/blocks/featured-product?product_slug=`,
    `/_shop/wishlist/items?uuids[]=`, and the shop cart JSON. Recursive key walk.
  - `testOrderCsvHasNoCostColumn`: the `OrderCsvWriter` header row contains no `CostFields` key.
  - `testOrderEmailAndInvoiceDoNotShowCost`: render the order confirmation email and the invoice
    HTML for the seeded order with cost 12345 (a distinctive value). Neither contains `123.45` or
    `12345`.
  - `testCommerceEventsNeverReachTheWebhookDispatcher`: `DispatchWebhookListener` with an
    `OrderPlaced` event dispatches nothing. Use a spy dispatcher.
  - `testSellerRoutes`: first check whether `/commerce/seller/*` is registered on Thallo's live
    router.
    - **If it is**, with marketplace on: seller S1 sees and sets its own variant's cost. S1 gets
      403 or 404 for S2's variant. S1 in workspace A can't reach a workspace B variant. The admin
      marketplace group, called as M, carries no cost key.
    - **If it isn't**, assert it is absent. The docblock then says a future mount must add the
      ownership assertions.
- [ ] **Step 2:** run. Expected: PASS where the spec's audit found no leak. Any FAIL is a real
  leak: fix it at the source by naming fields, not by stripping, and ledger it.
- [ ] **Step 3: Supplementary guard.** `CostPrivacyGuardTest` scans `core/src`,
  `packages/*/src` and `admin/src` for any `CostFields::KEYS` string literal outside an allowed
  list:
  - `ThalloCostAccessPolicy.php`;
  - the admin files Task 5 touches;
  - `admin/src/api/*schema.d.ts`.

  Its docblock says: "Supplementary: response and denied-write tests are the protection; this
  only flags a new cost reference for review."
- [ ] **Step 4:** run both. Expected: PASS. Add the integration test to a shard.
- [ ] **Step 5: Commit** `test(commerce): cost stays private on every surface`. No CHANGELOG
  entry, since there is no user-visible change, unless Step 2 fixed a leak. Then the fix and its
  bullet ride in this commit.

### Task 5: Admin cost and barcode fields

**Files:**
- Modify: `admin/src/queries/commerceCatalog.ts`.
  - `CommerceVariant` gains `cost_price?: number | null`. It has three states: `undefined` means
    hidden (stripped, no view), `null` means unknown, a number is known and may be `0`. It also
    gains `barcode: string | null`.
  - `ProductVariantInput` and `UpdateVariantInput` gain optional `cost_price?: number | null` and
    `barcode?: string`.
  - `StockAdjustInput` gains `unit_cost?: number | null` and `note?: string`. The normalizer reads
    a missing `cost_price` as `undefined` (not visible), never as `null`.
- Modify: `admin/src/queries/commerceMeta.ts` (two flags)
- Modify: `admin/src/pages/commerce/products/components/PricingStockCard.vue`,
  `VariantsPanel.vue` (fields, the stock-receipt unit cost)
- Modify: `docs/guides/18-commerce.md` (a "Costs and barcodes" section with the permissions)
- Modify: `CHANGELOG.md`
- Test: new `admin/src/__tests__/commerceVariantCost.spec.ts` (builder);
  new `admin/src/__tests__/commerceVariantCostForms.spec.ts` (mounted components, outgoing
  requests); extend `src/queries/commerceMeta.spec.ts`

**Interfaces:**
- Consumes: meta `can_view_costs` / `can_edit_costs` (Task 3).
- Produces: `buildVariantPayload(form, { canEditCost }): UpdateVariantInput` in
  `commerceCatalog.ts`. It is the single place that decides whether `cost_price` is sent.
  Create, update and receipt payloads all go through it, or through its receipt counterpart
  `buildStockAdjustPayload`.

- [ ] **Step 1: Failing specs.**
  - `omits cost from every payload without edit`: with `canEditCost: false`, update, create and
    receipt payloads have no `cost_price` / `unit_cost` key. This holds even when the form holds a
    value.
  - `sends null when an editor empties cost`: `canEditCost: true` and an empty input give
    `cost_price: null`; `"0"` gives `0`; `"3.00"` (exponent 2) gives `300`.
  - `sends empty string to clear barcode`.
  - The field is hidden without `can_view_costs`, and read-only with view but no edit
    (`data-test="variant-cost"`, `variant-barcode`).
  - Barcode validation: 65 characters, or a non-printable character, shows an inline error and
    doesn't submit.
  - The meta normalizer reads both flags, defaulting to `false` when absent.
  - The variant normalizer keeps the three cost states: a missing key gives `undefined`, `null`
    gives `null`, and `0` gives `0`.
  - Mounted forms, in `commerceVariantCostForms.spec.ts`. Mount the real components and capture
    the outgoing request bodies with the existing API-client mock used by
    `src/__tests__/commerceProducts.spec.ts`:
    - **`PricingStockCard`, view-only user (V), variant loaded with `cost_price: 300`.** Change
      only the price and save. The PATCH body has `price` and no `cost_price` key. The cost shows
      as read-only "3.00".
    - **`PricingStockCard`, no view (M), variant without the key.** Save a price change. No
      `cost_price` key is sent and no cost field is rendered.
    - **`VariantsPanel` add-variant form.** As V, the POST body has no `cost_price`. As E with
      cost "2.50", it sends `cost_price: 250`.
    - **`VariantsPanel` edit-variant form.** As V, an edit of the SKU sends no `cost_price`. As
      E, clearing the cost sends `cost_price: null`.
    - **Stock receipt dialog, reason `received`.** As V, the body has no `unit_cost`. As E with
      "1.20", it sends `unit_cost: 120`. A non-receipt reason never sends `unit_cost`.
    - **Product create form with a first variant.** As V, no `cost_price` anywhere in the body.
- [ ] **Step 2:** `pnpm vitest run src/__tests__/commerceVariantCost.spec.ts src/queries/commerceMeta.spec.ts`.
  Expected: FAIL.
- [ ] **Step 3:** implement. Labels: "Cost" with help "What one unit costs you. Leave empty if
  unknown.", and "Barcode". Use the money input the price field uses.
- [ ] **Step 4:** run the specs, then `pnpm type-check`, then
  `npx oxfmt <touched files> && npx oxfmt --check <touched files>`. Expected: all pass.
  Then `pnpm test` once. Expected: green.
- [ ] **Step 5: Commit** `feat(admin): cost and barcode on variants`, with a CHANGELOG bullet and
  the guide section.

### Task 6: Part A close-out

- [ ] Run every CI shard once, attached, one at a time (`$S/rg.sh A` … `I`, `unit`). Also run
  `composer phpcs` (exit code), `pnpm type-check`, and `tools/runtime-browser` if Task 4 changed
  any shop template or class. Expected: all green.
- [ ] Do a final whole-change review, then stop. Part B waits for its gates.

---

## Part B — gates open (amended 2026-12-08)

All four gates were audited against the installed `glueful/commerce` 1.22.0 on 2026-12-08; every
check holds, with evidence (`path:line`) in this plan's ledger (`Part B gate audit`). Thallo
already requires `^1.22.0` (stock history plan, Task 1), so no task raises the constraint.

**Amendment decisions** (each ledgered as a Ruling when executed):
- **Tasks 8 and 9 ship as one task (8).** Per-line restock (1.21) is published, so the interim
  "two refunds" block in the original Task 8 would be removed by Task 9 before anyone used it.
  The block's copy is never shipped. Task 9 below is kept as a pointer only.
- **No default refund amount per line.** The spec has the amount default to "that share of the
  line's charge". The admin order line carries `line_total` and `discount_amount` but not
  `charged_amount` (tax included), so any client share would be an estimate, which the gates
  forbid. The operator types each amount; the field shows the line's total as a hint. If the
  default is wanted, Commerce adds `charged_amount` to admin order lines and a later change
  fills it in. (Open question for the owner; see the amendment report.)
- **Remaining shipping and returnable units count every non-failed refund** (pending included),
  as Commerce's bound does (`RefundRepository::unassignedAmountSum`, `returnedQuantityByLine`).
  The spec says "completed"; the form follows the server so it never allows what the server
  refuses.
- **Order: Task 10, then 8, then 7.** Smallest and most independent first; scanning last.
- **Each task splices its own OpenAPI operations** (`docs/openapi.json`, both the
  `/commerce/admin/*` and `/v1/admin/commerce/*` copies) and runs `pnpm gen:api`, as the stock
  history plan did.

### Task 10: Dashboard Cost of goods and Gross margin (spec §8)

**Files:**
- Modify: `admin/src/queries/commerceReports.ts` (`ProductsReportItem`, `normalizeProductsItem`)
- Modify: `admin/src/pages/commerce/components/TopProductsTable.vue`
- Modify: `docs/openapi.json` (products report item schema), then `pnpm gen:api`
- Modify: `tests/Unit/Commerce/CostPrivacyGuardTest.php` ALLOWED (only files the guard flags)
- Modify: `CHANGELOG.md`, `docs/guides/18-commerce.md`
- Test: `admin/src/__tests__/commerceOverview.spec.ts`, `admin/src/queries/commerceReports.spec.ts`

**Interfaces:**
- Produces: `ProductsReportItem` gains `cost_minor?: number | null`,
  `gross_margin_minor?: number | null`, `sold_quantity_without_cost?: number`,
  `refunded_quantity_without_cost?: number` (absent without View costs: Commerce strips them),
  and always `sold_quantity_without_net: number`, `refund_lines_without_net: number`,
  `unattributed_refund_count: number` (not cost fields).
- Produces: `costReasons(item): string[]` and `marginReasons(item): string[]` in
  `commerceReports.ts`, the exact spec §8 copy.

- [ ] **Step 1: Write the failing tests.** `commerceReports.spec.ts`: normalization keeps an
  absent cost key absent (hidden) and a `null` null (unknown); the three counts default to 0.
  `costReasons`: `sold_quantity_without_cost: 3` → `['Cost missing for 3 units']`;
  `1` → `'Cost missing for 1 unit'`; only `refunded_quantity_without_cost: 2` →
  `['Cost missing for 2 refunded units']`. `marginReasons`: each reason alone, all three
  together (cost line, then "Margin unavailable for some older sales.", then "Margin
  unavailable: some refunds aren't assigned to products."), and a clean row → `[]`.
  `commerceOverview.spec.ts`: without `can_view_costs` neither column header exists; with it,
  a clean row shows both figures formatted; a row with `sold_quantity_without_cost: 2` shows
  "—" for Cost of goods (never the partial sum) and for Gross margin, with the reason lines;
  a row with `gross_margin_minor: null` and only `unattributed_refund_count: 1` shows the cost
  figure and "—" margin with that one reason.
- [ ] **Step 2: Run** `cd admin && npx vitest run src/queries/commerceReports.spec.ts
  src/__tests__/commerceOverview.spec.ts` — Expected: FAIL (fields and columns missing).
- [ ] **Step 3: Implement.** Columns **Cost of goods** and **Gross margin** after Refunded, only
  when `meta.can_view_costs === true`. A value shows only when the field is a number and its
  reasons list is empty; otherwise "—" with each reason on its own line. Margin is shown only
  when `gross_margin_minor` is a number and all three counts and both cost counts are 0. No
  date-range logic.
- [ ] **Step 4: Run** the two specs — Expected: PASS. Splice the products report item schema
  into `docs/openapi.json`, `pnpm gen:api`, `pnpm type-check` — Expected: exit 0.
- [ ] **Step 5: CHANGELOG** Added bullet "**Cost of goods and gross margin on the dashboard.**
  … With View costs, Top products shows each product's cost of goods and gross margin, or "—"
  with the reason when a figure can't be trusted. Periods with refunds made before line
  attribution show "—" for gross margin, because those refunds aren't assigned to products."
  Guide: same in "Costs and barcodes". Commit `feat(admin): cost of goods and gross margin
  on the dashboard`.

### Task 8: Refund line attribution with per-line restock (spec §9)

**Files:**
- Modify: `admin/src/queries/commerceOrders.ts` (`CommerceRefundLine.restock`,
  `CreateRefundInput.lines`, new pure helpers)
- Modify: `admin/src/pages/commerce/orders/components/RefundSlideover.vue`
- Modify: `docs/openapi.json` (refund create body and refund line), then `pnpm gen:api`
- Create: `tests/Integration/Commerce/RefundAttributionTest.php` (shard B covers the directory)
- Modify: `CHANGELOG.md`, `docs/guides/18-commerce.md`
- Test: `admin/src/queries/commerceRefundLines.spec.ts` (new), `admin/src/__tests__/commerceDiscounts.spec.ts`
  (the existing RefundSlideover tests) or a new `commerceRefundSlideover.spec.ts`

**Interfaces:**
- Produces in `commerceOrders.ts`:
  - `CommerceRefundLine { order_line_uuid: string; quantity: number; amount: number; restock?: boolean }`
  - `returnableByLine(order: CommerceOrder, refunds: CommerceRefund[]): Record<string, number>`:
    line quantity less Σ quantity on non-failed refunds' lines, never below 0.
  - `remainingShipping(order: CommerceOrder, refunds: CommerceRefund[]): number`:
    `max(0, shipping_total − Σ over non-failed refunds (amount − Σ its line amounts))`.
  - `buildRefundLines(rows: RefundLineForm[], exponent): { lines: CommerceRefundLine[] } | { error: string }`
    where a row is `{ order_line_uuid, quantity: number, amount: string, restock: boolean }`.
    Every row with quantity > 0 or a non-zero amount is sent; `restock` is sent only as
    `restock: true` on rows with quantity > 0.
- Consumes: `useOrderRefunds(uuid)` (existing; rows carry `lines`).

- [ ] **Step 1: Write the failing helper tests** (`commerceRefundLines.spec.ts`):
  `returnableByLine` with an earlier completed refund of 1 and a pending refund of 1 on a
  quantity-3 line → 1, and a failed refund ignored. `remainingShipping`: shipping 500 and a
  first refund of 300 with no lines → 200; an older no-lines refund of 800 → 0 (never
  negative); a refund whose lines cover its whole amount counts 0. `buildRefundLines`:
  a money-only row (quantity 0, "2.50") → `{quantity: 0, amount: 250}` with no `restock`;
  a row with nothing entered is omitted; restock on a quantity-0 row is impossible (the
  builder never sends it); quantity above returnable is an error naming the product.
- [ ] **Step 2: Write the failing slideover tests:** the slideover lists each order line with
  **Returned** (0 to returnable), **Amount** and **Restock** (disabled until Returned > 0) and a
  **Shipping** amount; the total shown is Σ line amounts + shipping. Submitting sends
  `{amount: total, lines, restock: false, reason}`. Shipping above `remainingShipping` blocks
  submit with "Shipping refund can be at most {money}." and sends nothing; the spec §9 case:
  shipping 500, earlier refund leaving 300 unassigned → 200 allowed, 201 refused by the form.
  A mixed refund (line A returned 1 with Restock, line B money-only) is allowed and sends
  `[{A, quantity 1, amount, restock: true}, {B, quantity 0, amount}]`. An order with no lines
  keeps the single Amount field and sends no `lines`. The ceiling check stays.
- [ ] **Step 3: Write the failing integration test** `RefundAttributionTest` through Thallo's
  mount (`/v1/admin/commerce/orders/{uuid}/refunds`): a money-only refund stores a quantity-0
  line, leaves the report's `cost_minor` unchanged and raises `net_refunded_minor`; returning 2
  at a recorded `unit_cost` of 300 lowers `cost_minor` by exactly 600; with shipping 500, a
  first refund leaving 300 unassigned, a second leaving 201 unassigned is a 422 and 200
  succeeds; an older over-shipping no-lines refund, then a fully line-assigned refund
  succeeds, then one leaving 1 unassigned is a 422; one refund restocking line A (quantity 1)
  and refunding money on line B (quantity 0) raises A's stock by 1 and leaves B's stock and
  the report's cost for B unchanged; `restock: true` on a quantity-0 line is a 422.
- [ ] **Step 4: Run** the specs and `vendor/bin/phpunit
  tests/Integration/Commerce/RefundAttributionTest.php` — Expected: the admin tests FAIL; the
  integration test PASSES except where it relies on the form (it pins Commerce's behaviour
  through Thallo's mount; a failure there is a gate finding, not a Thallo fix).
- [ ] **Step 5: Implement** the helpers and the slideover. Remove the disabled top-level
  Restock checkbox and its comment. The submit error still surfaces the server's message
  verbatim (`fieldErrors.refund ?? fieldErrors.lines ?? message`, plus `lines.{i}.*` keys).
- [ ] **Step 6: Run** both specs, the integration test, `pnpm type-check`, phpcs on the new
  test — Expected: PASS / exit 0. Splice the refund operations into `docs/openapi.json`,
  `pnpm gen:api`.
- [ ] **Step 7: CHANGELOG** Added bullet "**Refunds name what they refund.** **Issue refund**
  lists the order's items: enter how many came back and how much to refund for each, restock
  returned items line by line, and refund shipping separately. Refunds now count against each
  product's sales and cost in reports." Guide: the refund paragraph in "See the order". Commit
  `feat(admin): refunds by line with per-line restock`.

### Task 9: Mixed restock

Folded into Task 8 (see the amendment decisions). No separate work.

### Task 7: Scanning in the draft order page (spec §7)

**Files:**
- Create: `admin/src/composables/useDraftEditQueue.ts` (one FIFO per draft uuid, module-level
  so it survives the line list re-rendering)
- Create: `admin/src/pages/commerce/orders/components/DraftScanBox.vue`
- Modify: `admin/src/queries/commerceDrafts.ts` (`operation_id` on add/update line inputs,
  `operation` on the response, `lookupVariants(code)`)
- Modify: `admin/src/pages/commerce/orders/create.vue` and the three draft cards: every draft
  mutation goes through the queue
- Modify: `docs/openapi.json` (draft line bodies/response, lookup item), then `pnpm gen:api`
- Create: `tests/Integration/Commerce/DraftScanIdempotencyTest.php`
- Modify: `CHANGELOG.md`, `docs/guides/18-commerce.md`
- Test: `admin/src/composables/useDraftEditQueue.spec.ts`, `admin/src/__tests__/commerceDraftScan.spec.ts`,
  `admin/src/__tests__/commerceDraftWorkspace.spec.ts`

**Interfaces:**
- Produces: `useDraftEditQueue(draftUuid: () => string | null)` →
  `{ run<T>(task: () => Promise<T>): Promise<T>; enqueueScan(code: string): void; pending: Ref<number>; choice: Ref<ScanChoice | null>; pick(variantUuid: string | null): void; failed: Ref<FailedScan[]>; retry(id: string): void }`.
  `run` serializes ordinary edits with scans. A scan item is `{ id: crypto.randomUUID(), code, attempts }`.
- Produces: `lookupVariants(code: string): Promise<VariantLookupItem[]>` with
  `VariantLookupItem { variant_uuid; product_uuid; product_name; sku; barcode: string | null; option_values: Record<string, unknown>; price; quantity: number | null; admin_draft_eligible: boolean; admin_draft_ineligible_reason: string | null }`.
- Produces: `AddDraftLineInput.operation_id?: string`, `UpdateDraftLineInput.operation_id?: string`,
  and `CommerceDraft.operation?: { id: string; line_uuid: string | null; replayed: boolean }`.
- Consumes: `qk.commerceDraft(uuid)` cache entry as the worker's source of the current
  revision; `INELIGIBLE_LABELS` (move from `DraftLineItemsCard.vue` to `commerceDrafts.ts`).

**Worker algorithm (spec §7; the plan fixes it because the tests cannot):**
1. Look up the code. 0 items → message "No product with code {code}", next item. >1 →
   set `choice` and wait for `pick` (null dismisses: next item). Ineligible → the existing
   ineligible label, next item.
2. Plan: a draft line with this `variant_uuid` and no addons → `updateLine(quantity + 1)`;
   otherwise `addLine(quantity 1)`. Both carry the item's `operation_id` and the cached
   draft's `draft_revision`.
3. Send. Success (applied or `replayed`) → write the returned draft into the cache, done.
   Network error or timeout → resend the **same body** (no re-plan). 409 `stale_revision` →
   reload the draft, re-plan (step 2), resend with the same ID. Any other error, or the third
   failed attempt → move the item to `failed` with "Couldn't add {code}: {message}".
   `retry(id)` puts it back on the queue with the same ID and attempts reset.
4. `quantity !== null && quantity <= 0` → after success, warning "Stock shows {quantity}".
5. Focus returns to the scan input after every outcome, including when the choice list closes.

- [ ] **Step 1: Write the failing queue tests** (fake fetch, real Colada, as
  `commerceStockHistory.spec.ts` does): two quick Enters on one code → two sends with two
  different `operation_id`s, run in order, two units; a network error then success → the
  resend has the same `operation_id` and the same body; a 409 `stale_revision` → the draft is
  reloaded and the resend has the same ID with the new revision (and switches to update when
  the reload shows the variant now has a line); three failures → item in `failed`, nothing
  dropped, and `retry` reuses the ID; an ordinary `run` edit queued behind a scan waits for it;
  multiple matches pause the queue until `pick`; a dismissed choice moves on.
- [ ] **Step 2: Write the failing page tests** (`commerceDraftScan.spec.ts`): Enter puts the
  trimmed code on the queue; "No product with code X"; the choice list names product, options
  and SKU; "Stock shows 0"; "processing N" while busy; focus back on the input after success,
  failure and choice close. `commerceDraftWorkspace.spec.ts`: discount, recalculate and line
  edits go through `run`.
- [ ] **Step 3: Write the failing integration test** `DraftScanIdempotencyTest` through
  Thallo's mount, spec §7's three cases: (a) send A never reaches the server, tab B adds the
  same variant, A's send with its ID adds one more unit → 2 in total; (b) A lands, tab B
  changes the quantity, A's resend with the same ID and stale revision is a replay and B's
  quantity stands; (c) two IDs on one variant → 2 units. Plus a 409 on A's first send
  (stale revision), then the same ID with the fresh revision applies.
- [ ] **Step 4: Run** the specs and the integration test — Expected: admin FAIL; integration
  PASS (it pins Commerce through Thallo's mount).
- [ ] **Step 5: Implement** the composable, the scan box above `DraftLineItemsCard`, and route
  every draft mutation on the page through `run`.
- [ ] **Step 6: Run** the specs, `pnpm type-check`, the integration test, phpcs — Expected:
  PASS / exit 0. Splice the draft line and lookup operations, `pnpm gen:api`.
- [ ] **Step 7: CHANGELOG** Added bullet "**Scan to add items to an order.** The new order page
  has a scan box: scan a barcode or type a SKU and press Enter to add one unit. Scanning the
  same item again adds another, several matches ask you to pick, and a scan is never added
  twice, even when the connection drops." Guide: a "Scan items into an order" subsection under "See the order". Commit
  `feat(admin): scan items into draft orders`.

### Part B close-out

- [ ] Shard B, unit, the tenancy harness, phpcs on touched PHP, the admin suite and
  `pnpm type-check`, one at a time; reset the test DB; one fresh whole-change reviewer.
