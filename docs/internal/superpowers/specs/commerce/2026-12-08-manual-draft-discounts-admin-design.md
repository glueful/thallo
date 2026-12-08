# Manual Draft Discounts in the Admin — Design

**Status:** approved by owner 2026-12-08 (§9 Q1, Q2 as recommended; corrections of 2026-12-08 applied)
**Repo scope:** Thallo (admin SPA, `packages/thallo-commerce`). Commerce 1.22 already prices,
stores, caps and audits manual discounts (Commerce design
`extensions/commerce/docs/superpowers/specs/2026-12-03-manual-draft-discounts-design.md`, "the
Commerce design" below). This design is the screens and the per-store cap; it changes no Commerce
rule. Two items need a Commerce change and are marked **Commerce follow-up**.

## 1. Intent

At a counter or on the phone, staff give a discount on the spot: "10% off this one", "5 off the
order". It needs no code. It's one person's decision, for a reason, on one order, and the order
must keep who gave it, when, and why. Store administrators decide how far staff may go, per store,
without touching the server configuration.

**Goals**
- Staff give, change and remove one discount per line and one for the whole order on a draft,
  as an amount off or a percentage, with a required reason.
- The order page shows each discount, its reason, who gave it and when, from what Commerce
  recorded.
- The invoice shows the money: each line's discount and the order's total discount. It never
  shows a reason or a staff member.
- A per-store cap in Store settings, falling back to the server setting.

**Non-goals**
- A "final price" input ("call it 50"). That is a different instruction and would need its own
  rule for what it means after a quantity or price change. Not in this design.
- Discounts on storefront carts, on shipping, or after finalize.
- Approval flows, per-person limits, or a separate "give discounts" permission (§7).

**Anti-goals**
- An input that could mean either "amount off" or "final price".
- Any screen showing staff identities or discount reasons to a customer.
- A cap that some role silently ignores.
- History that changes when settings change later.

## 2. Commerce's rules, as Thallo shows them

Thallo restates these rules; it never re-implements them. All money comes from Commerce's
responses.

**Shape.** `{type: 'amount' | 'percentage', value, reason}`. An amount is in minor units of the
store currency. A percentage is in basis points, 1–10000. The reason is required, 1–255
characters, trimmed. Setting a discount again replaces it; `null` removes it. The actor and time
are recorded by Commerce from the signed-in user and are never sent.

**Order of calculation** (Commerce design §4, D1):
1. **Line discounts.** Each line's own discount, clamped to that line's price × quantity.
2. **Discount code**, if any, on what is left after the line discounts.
3. **Order discount**, on what is left after both, spread over the lines in proportion.
4. Shipping is never reduced by a manual discount (only a free-shipping code does that). Nothing
   goes below zero: an amount larger than what is left is clamped, and the clamped amount is
   what is charged and recorded.

A code and manual discounts stack; neither replaces the other.

**Tax-inclusive prices.** When the draft's `prices_include_tax` is true, an amount off is taken
off the tax-inclusive price, and tax is worked out from what remains. The amount field says so:
"Amount off (incl. tax)". A percentage needs no note.

**Quantity changes and recalculation** (Commerce D3). A line discount stays on its line. A
percentage follows the new line price; an amount is clamped again. Removing a line removes its
discount, and Commerce records that.

**Finalize** prices again from current prices: percentages are recomputed, amounts clamped
again, and the cap checked again.

## 3. The cap

### What counts
The cap limits **manual discounts only: every line discount plus the order discount**, as a
share of the order's **merchandise before any discount**: Σ unit price × quantity, at prices in
the draft's own pricing mode. With tax-inclusive prices those prices already include tax, so
the base does too; with tax-exclusive prices it does not. Shipping, and tax added on top of
tax-exclusive prices, are never part of the base. A discount code never counts toward the cap,
and nor does a free-shipping waiver.
This is Commerce's `ManualDiscounts::assertWithinCap`, unchanged.

### Where it is set
**Store settings › Orders › Manual discount limit**, per workspace (each workspace's Store
settings, like every other key there). Changing it needs **Manage commerce**: the settings save
route is already manage-only, so no new permission is involved. The setting has three states:

| Setting | Stored value | Meaning |
|---|---|---|
| **Server default** | no stored value | The `COMMERCE_ORDER_DRAFT_MANUAL_DISCOUNT_MAX_BPS` setting applies (no limit unless the server sets one). The field shows the value in force, e.g. "Server default: no limit". |
| **No limit** | `10000` | Any manual discount, up to the whole merchandise. |
| **Limit to N%** | N × 100 basis points, 0–99.99% | At most N% of the merchandise. **0% means staff can give no manual discount**, and the draft page says so instead of showing the fields. |

"No limit" and "0%" are separate choices on screen, never one number field where an empty
value could be read either way. A limit is entered as a percentage with up to two decimals.

**Mechanics.** `commerce.orders.draft_manual_discount_max_bps` joins
`SettingsStoreCommerceOverride::EDITABLE_KEYS`, and `CommerceSettingsController` validates it:
an integer from 0 to 10000, or empty. **Server default is stored as no value** (the key is
removed or blank), so the override returns null and Commerce falls back to config. "No limit"
stores `10000`, and "Limit to N%" stores `round(N × 100)`. N is 0–99.99 with at most two
decimals, so 12.5% is 1250 and 0.5% is 50. `GET /commerce/settings` returns the stored value or
null, and the admin settings form maps it to the three states. Commerce reads it through
`CommerceSettings::draftManualDiscountMaxBps()`, so Commerce enforces it server-side on every
request. `/commerce/meta` gains `manual_discount_max_bps` (the value in force for this
workspace) so the draft page can show it.

### When it is checked (Commerce behaviour)
- **Setting or changing a discount** (line or order): Commerce checks the **whole draft's**
  manual discounts after the change, not just this one. Over the cap is a 422 on
  `manual_discount`, with Commerce's message "Manual discounts may take at most N% of the
  merchandise on this order." Nothing is saved. Thallo shows that message under the editor,
  then adds: "Discounts on this order would total more than the limit. Reduce or remove a
  discount first." That covers a draft that has drifted over the cap, where even a small new
  discount is refused.
- **Removing a discount** is never refused.
- **Other edits** (quantity, removing a line, a code, recalculate) are **not** checked against
  the cap. A draft can drift over it. For example, an amount off of 10 on a line whose quantity
  drops from 5 to 1 is now a larger share.
- **Finalize** always checks it. Over the cap, finalize is refused with the same 422 and the
  draft stays a draft.

**What Thallo does with that.** The draft page shows the limit next to the discount fields
("Store limit: 20% of merchandise"). A finalize refused by the cap is recognised by its 422
field error `manual_discount`; at finalize no discount input is sent, so nothing else produces
that field. It gets its own conflict panel in the existing finalize conflict area. The panel shows
**Commerce's returned message** ("Manual discounts may take at most N% of the merchandise on this
order."), never a limit taken from `/commerce/meta`, which may be stale if an administrator
changed the limit while the draft was open. Under it: "Reduce or remove a discount, then
finalize." The limit beside the fields comes from `/commerce/meta` and is a guide only; Commerce
decides. It is not the generic error. The limit in force at
finalize is the one that counts; lowering it later never touches finalized orders.

**Commerce follow-up A (optional, additive):** publish `manual_discount_total` on the draft
projection. Thallo could then warn about the cap before finalize. Without it, Thallo can't
compute the manual share exactly, because a line's `discount_amount` also carries code and
order shares. Until then the warning comes at finalize, as above.

### No override
Nobody bypasses the cap, administrators and superusers included. Staff who need more ask an
administrator to change the limit. A cap of 0 hides the discount fields; it does not make them
read-only for some roles and editable for others.

## 4. Draft page

**Line discounts.** Each item row gets a **Discount** action:
- With no discount, it opens an inline editor.
- With a discount, the row shows it ("10% off — Damaged box" or "$5.00 off — Loyal customer"),
  and **Edit** / **Remove**. The row shows that instruction, not a money figure for it: Commerce
  publishes no money value for a line's own manual discount alone.

The editor has:
- **Type**: "Amount off" / "Percent off". The labels are exactly these; there is no "price" or
  "set to" wording.
- **Value**: money in the store's decimals, or a percentage from 0.01 to 100 with up to two
  decimals.
- **Reason**: required, up to 255 characters, with a counter near the limit.
- **Save** / **Cancel**.

**Order discount.** In the Summary card, above the discount code: **Order discount** with the
same editor and display. A note under it: "Applied after item discounts and any discount code.
Doesn't reduce shipping."

**Totals.** See "The totals breakdown" below. Each line with a non-zero `discount_amount` shows it as
**Total line discount**: the line's own discount plus its share of any code and order
discounts, as Commerce computes it. When the draft has a code or an order discount, a note
says what that figure holds, naming only what applies:
- "Includes this item's share of the discount code."
- "Includes this item's share of the order discount."
- "Includes this item's share of the discount code and the order discount."

**The totals breakdown** (draft page, order page and invoice alike). The rows that are
arithmetic must add up to the total shown. A free-shipping code's waiver is inside
`discount_total` but already taken off `shipping_total`, so `discount_total` can never be one of
those rows. For merchandise 100, merchandise discounts 10 and free shipping worth 5, Commerce
returns `discount_total` 15, `shipping_total` 0 and `grand_total` 90. Showing "Discounts −15"
beside "Shipping 0" would suggest 85. The breakdown is:

| Row | Value | Arithmetic? |
|---|---|---|
| Subtotal | `subtotal` (Σ unit price × quantity) | yes |
| Merchandise discounts | −(`subtotal` + `shipping_total` + `tax_total` when added − `grand_total`): equal to Σ line `discount_amount` (invoice: `discount_minor`) on drafts and orders finalized from them; a storefront checkout records no line discounts, and this still reconciles | yes, shown when non-zero |
| Shipping | `shipping_total` (as charged, after any waiver) | yes |
| Tax | `tax_total`: added on top for tax-exclusive prices; for tax-inclusive prices the existing "Includes tax $X" row, which is not added | yes / no |
| **Total** | `grand_total` | — |
| Total savings | `discount_total`, and when a waiver exists, ", including free shipping of $X" (X = `discount_total` − merchandise discounts) | **no**: informational, set apart below the total |

So Subtotal − Merchandise discounts + Shipping (+ Tax when exclusive) = Total in both tax modes,
and Total savings never enters the sum. In the example, the arithmetic rows are 100 − 10 + 0 = 90,
and the informational row reads "Total savings: $15.00, including free shipping of $5.00". When
there is no waiver, Total savings equals Merchandise discounts and is not shown separately.

**Requests.** All discount edits go through the draft edit queue, like every other draft edit,
with the revision read when their turn comes:
- Line: `PATCH /orders/drafts/{uuid}/lines/{lineUuid}` with `{manual_discount, expected_revision}`.
- Order: `PATCH /orders/drafts/{uuid}` with `{manual_discount, expected_revision}`.
- Remove: the same request with `manual_discount: null`.

**Errors.**
- 422s on `manual_discount.type|value|reason` show under the matching input.
- A 422 on `manual_discount` (the cap) shows under the editor.
- A 409 stale revision reloads the draft and keeps the editor open with what was typed.

**Inputs.** A percentage is entered from 0.01 to 100 with at most two decimals and sent as
basis points (`round(p × 100)`). An amount is entered in the store currency's own decimals and
sent in minor units, so a zero-decimal currency takes whole numbers only. The label follows the
draft's `prices_include_tax`, which Commerce sets from the setting in force at each reprice.

**Who sees it.** The editors appear only with Manage commerce, which drafts already require.
With a cap of 0, **adding and editing** are replaced by "Manual discounts are turned off for
this store." A discount that already exists (given before the limit was lowered) is still shown
with **Remove**, because removing is never refused and finalize would otherwise be stuck.

## 5. Order page

**Per line**, when the line has a `manual_discount`: "10% off · Damaged box · by Ama Mensah,
8 Dec 2026 14:02". Separately, **Total line discount** (`discount_amount`) with the same notes as
the draft page (§4).

**Order discount**, when the order has one: the same, under Totals.

**Timeline.** `draft_discount_set` and `draft_discount_cleared` events are written out in words
from each event's own payload, so the trail says what was given at each step. The payloads are:
- set: `{scope, type, value, reason, amount, actor_uuid}`;
- cleared: `{scope, previous: {type, value, reason}, actor_uuid}`, with no amount.

`scope` is `order` or a line uuid; the event row carries the time. Examples:
- "Item discount set on Mug (MUG-1): 10% off, $1.20 (Damaged box) by Ama Mensah"
- "Order discount removed (was $5.00 off, Loyal customer) by Kofi Boateng"
- "Order discount removed (was 10% off, Loyal customer) by Kofi Boateng"

A set event shows the value and the clamped `amount`. A cleared event shows the previous value:
money for an amount, a percentage for a percentage.

**Naming the item.** The scope's line uuid is matched against the order's lines. Commerce
records no event when an item is added or removed, so a line removed before finalize cannot be
named: its discount events say "a removed item". **Commerce follow-up C (optional, additive):**
put `product_name` and `sku` in the discount event payloads.

**Where the author comes from.** Commerce records `actor_uuid`. Thallo resolves it to a display
name server-side, in one query per response. An after-filter on Thallo's commerce admin mount
adds `actor_name` beside every `actor_uuid` it finds:
- in `manual_discount` objects (order and lines);
- `events[].actor_name`, beside the event row's own `actor_uuid`;
- `events[].payload.actor_name`, beside the discount event payload's `actor_uuid` (Commerce
  returns event details in `payload`, decoded).

It runs on the draft show, the draft mutation responses, and the admin order show (whose events
include the draft's discount trail after finalize). It works the same way the cost filter
already rewrites these responses. A uuid with no matching user
shows as "Former staff member". A **null** actor (no signed-in user recorded, e.g. a system
action) gets no `actor_name` at all and is shown without "by …". It is never "Former staff
member". The uuid, time, reason and values are Commerce's recorded data;
only the display name is looked up when the page loads. Nothing in Store settings affects any of
it.

**Who sees it:** anyone who can view the order (View commerce). Reasons and authors are
internal, and the order page is internal.

## 6. Invoice

The invoice shows the money only:
- Each line's **Discount** column, from the invoice line's `discount_minor` (the total line
  discount, including the line's share of any code or order discount). It is shown only when
  some line has one.
- The totals use the breakdown of §4: Subtotal, Merchandise discounts (−Σ line
  `discount_minor`), Shipping as charged, Tax, Total, and the informational Total savings
  (`totals.discount_minor`, with its free-shipping part) set apart below the total.

No reasons, no staff names, no "manual" wording anywhere on the invoice. The invoice data never
carries reasons or actors (Commerce design §6), so this is guaranteed by what is fetched, not
only by what is drawn.

**Commerce follow-up B (only if the order discount must be its own invoice row):** Commerce
freezes `discount_amount` per line and `discount_total`, but not the split between code, order
discount and line-own discounts. To print "Order discount −5.00" as its own row, Commerce would
need to freeze and publish that split. **Decided (§9 Q1): not now.**

## 7. Permissions

- **Give, change or remove** a discount on a draft: Manage commerce (the draft-management
  permission every draft edit already uses).
- **Set the store limit:** Manage commerce (Store settings save).
- **See discounts, reasons and authors** on the order page: View commerce.
- No new permission, and no override of the cap for any role (§3).

## 8. Approaches considered

1. **Screens over Commerce's rules, cap as a Store setting (chosen).** Thallo adds no pricing
   logic. The cap rides the existing per-workspace override, so Commerce enforces it.
2. **Thallo computes discounts and previews totals client-side.** Rejected: a second pricing
   implementation would drift from the one that freezes the money.
3. **Cap enforced in Thallo middleware.** Rejected: an API key or another client would get
   around it. Commerce already enforces the value it reads.

## 9. Owner decisions

Approved by owner 2026-12-08:
- **Q1. Invoice.** Each line's combined discount plus total discounts. No separate order-discount
  row, and no Commerce release.
- **Q2. Cap warning.** The limit beside the fields, and Commerce's own refusal message at
  finalize. The live warning is deferred (Commerce follow-up A).

## 10. Left to the builder

Component layout within these rules, copy within these rules, and the test plan. Tests must
cover:
- **Settings:** each cap state (server default, no limit, 0%, N%) round-trips, including that
  clearing to server default stores nothing.
- **Cap value:** a 0% cap hides the editors, and `/commerce/meta` reports the value in force.
- **Refusals:** a cap refusal on save, and a cap refusal at finalize, each with its own panel.
- **Tax-inclusive:** the "incl. tax" label.
- **Author:** the name filter on real `draft_discount_set` / `draft_discount_cleared` responses
  (row and `payload`), with a deleted user ("Former staff member") and a null actor (no name).
- **Workspaces:** one workspace's stored cap affects only that workspace; another keeps its own
  value or the server fallback; clearing returns to a non-default server limit.
- **Stale edit:** a discount save refused as stale reloads the draft, keeps the typed values, and
  the next save carries the reloaded revision.
- **Invoice:** shows neither reason nor name.
- **Pinned behaviour:** an integration test pins Commerce's behaviour through Thallo's mount:
  - a code does not count toward the cap;
  - a quantity change past the cap saves, and then finalize refuses;
  - removing a discount is never refused.
- **Totals reconciliation:** manual discounts plus a free-shipping code, in both tax modes. The
  line discounts sum to less than total discounts by exactly the waiver; on the draft, order and
  invoice, Subtotal − Merchandise discounts + Shipping as charged (+ Tax when exclusive) equals
  the total shown, and Total savings sits outside that sum.
- **Cap lowered mid-draft:** an administrator lowers the limit while the draft is open. Finalize is
  refused and the panel shows Commerce's message with the new limit, not the stale `/meta` value.
