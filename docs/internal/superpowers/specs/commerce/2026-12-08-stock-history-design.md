# Stock history and write-offs — design

Status: proposed, 2026-12-08. Builds on glueful/commerce 1.20.0 (stock history), taken through
`^1.22.0` so the cost plan's Part B gates open in the same bump.

## Why

Staff can change stock today (the adjust form already offers the write-off reasons) but cannot see
what happened to it afterwards. Losses hide among ordinary changes. The aim: see a product's stock
history and why each change happened, and see what was written off across the store, in units and,
for people who may see costs, in money.

## Goals

- A history of every stock change, per variant on the product page and store-wide on its own page.
- Write-offs picked out from ordinary changes, with totals by reason over a date range.
- A note on manual adjustments, so the "why" can be recorded.

## Non-goals

- Stock locations and transfers in the admin (Thallo uses one location; rows with a location are
  shown as any other row).
- Editing or deleting history; exporting it (later, if asked).
- App-defined reasons in config (Commerce supports them; Thallo shows any it meets by name).

## Anti-goals

- Reading Commerce's tables from Thallo. Everything goes through Commerce's admin endpoints, so the
  1.19 permission and cost-stripping checks apply.
- A cost figure reaching someone without View costs, on any of these screens.

## Approaches

1. **Product-page history only.** Needs nothing new, but there is no store-wide view of losses.
2. **Product page plus a store-wide page, through Commerce 1.20's endpoints (chosen).** Commerce
   1.20 names each row's product and SKU and totals write-offs, so the store-wide page needs no
   table reads.
3. **Store-wide page from Thallo-side table reads.** Rejected: bypasses the cost checks and couples
   Thallo to Commerce's schema.

## Design

### Dependency

`glueful/commerce` `^1.22.0` (root and `packages/thallo-commerce`), migrations 029 and 030 run with
the upgrade. One commit with its CHANGELOG upgrade note. The bump does not by itself open the cost
plan's Part B gates: each gate's checks are run against the published 1.20–1.22 source and
CHANGELOG, and recorded, before its task is marked open. Thallo's mount allowlist adds
`stock.write_offs`; the OpenAPI types are regenerated for the movements and write-offs operations.

### Product page: variant history

- Each variant gets a **History** action (Pricing & stock card for single-variant products, the
  variant row for multi-variant ones) opening a slideover with that variant's movements, newest
  first, 24 at a time with "Load more".
- Each row: date and time, change (+5 / −2), reason label, note, and a link to what caused it
  (see References).
- **Unit cost column** only with View costs; an unknown cost shows "—".
- A **Write-offs only** switch (`write_off=1`).

### References

A movement's `reference_uuid` means different things by reason (Commerce source, 1.22.0):

- `order` and `release`: the order's uuid. The row links to the order.
- `refund_restock`: the **refund's** uuid, never an order's. The row never builds an order URL from
  it. It shows "Refund" and, when opened, resolves the order through the authorized refund
  endpoint (`GET /commerce/admin/refunds/{uuid}`, already `fetchRefund()`), then links to that
  order. A refund the caller cannot read (404) shows "Refund" with no link.
- Manual reasons: no link (a manual reference is free text from the caller).
- Any other or future reason: no link.

### Dates

Both Commerce endpoints take inclusive **UTC calendar days** (`from`/`to`, `Y-m-d`). For this
release:

- The filters are labelled as UTC dates ("From (UTC)", "To (UTC)"), and the timestamps in rows are
  shown with their UTC date so a row always sits inside the range it was filtered by.
- "Last 30 days" is today's UTC date plus the previous 29 UTC dates.
- "Today" is computed from the current UTC time, never the browser's local date. A date the user
  picks is sent exactly as picked (`Y-m-d` string), never round-tripped through a local `Date`.
- History and summary always use the same `from`/`to`.
- Tests pin this around UTC midnight, including a browser whose local date differs from the UTC
  date.

### Store-wide page: Commerce → Stock history

- New page `/commerce/stock`, in the Commerce nav after Products.
- Filters: date range (default last 30 days, above), reason, write-offs only. Rows as above plus product
  name and SKU linking to the product; a row whose variant is gone says "Deleted variant".
- **Write-offs summary** above the list for the same date range, titled "All write-offs in this
  period": the summary endpoint has no reason filter, so the reason filter narrows only the list.
  One line per write-off reason with movements and units, a total line, and with View costs the
  value.
- Reasons with zero write-offs are hidden in the summary unless all are zero ("No write-offs in
  this period").
- **Value states** (per reason and total, View costs only):
  - every unit costed: the value, and a known zero is shown as a real zero;
  - some units without cost: "at least $X" and "N units had no recorded cost";
  - every unit without cost: "Value unknown" and "N units had no recorded cost";
  - without View costs: no value column at all (hidden, not unknown).

### Permissions

- Movements, write-offs and refund show are Commerce read routes. Thallo's restricted mount guards
  them with `content_permission:commerce.view,commerce.manage`: View commerce (or Manage
  commerce). The History action and the Stock history page follow the same rule
  (`can_view` from `/commerce/meta`).
- The page is guarded on direct navigation as well as hidden from the nav; tests cover both.
- Adjusting (and so the Note field) stays Manage commerce, as today.
- Workspace isolation is Commerce's tenant scoping; a test proves one workspace's movements and
  write-offs never appear in another's.

### Loading and refresh

- Changing any filter, or the variant a history panel shows, resets to page 1.
- A response for a previous selection is discarded, never appended: each request carries the
  selection it was made for, and "Load more" appends only when that still matches.
- An adjustment refreshes the variant's history, the store-wide list and the summary.

### Adjust form

- An optional **Note** field (both adjust forms), at most 255 characters after trimming; blank is
  left out.

### Reason labels

One label map for the system and built-in reasons ("Sale", "Released", "Refund restock",
"Received", "Damaged", "Count correction", …); any other reason is shown humanized
(`shelf_damage` → "Shelf damage").

### Cost privacy

`unit_cost`, `cost_minor` and `quantity_without_cost` are cost fields: Commerce strips them without
View costs, and the admin treats a missing key as hidden (not unknown), the same three-state rule
as variant cost. The cost-privacy surface tests gain the movements and write-offs endpoints for a
user without View costs, and the admin specs cover hidden, unknown and zero cost.

## Left to the builder

Component split, query keys and cache invalidation after an adjustment (history and summary
refresh), empty and error states, and the exact copy within the wording rules above.
