---
title: "Sell products"
slug: commerce
section: guides
order: 18
summary: "Switch on the store, add a product, take a payment, and see the order."
---

At the end of this page the site has a shop at `/shop`, one product on sale, a cart and a
checkout a visitor can complete, and the resulting order in the admin under
**Commerce › Orders**.

You need a shell on the install, an admin account, and a theme rendering the public site. The
storefront is served by Thallo's own templates through your theme's `layout.twig`, so
[rendered delivery](../concepts/06-capabilities.md) has to be on.

## Turn on Commerce and Payments

Open **Extensions › Capabilities**, switch **Commerce** on and confirm. One "Turning on Commerce…" state covers
everything: Thallo enables `glueful/commerce` (which owns products, stock, carts and orders) and
migrates it, checks it in a fresh request, adds the shop blocks, grants `commerce.view` and
`commerce.manage` to the `superuser` and `administrator` roles, and switches Commerce on. The card
then says what was added, and the sidebar has a **Commerce** section: **Overview**, **Products**,
**Orders**, **Discounts**, **Reviews**, **Customers**, **Settings**.

From a shell, the same activation is one command:

```bash
$ php glueful thallo:capabilities:enable thallo.commerce
```

If a step fails, the card (or the command) names it; fix the cause and **Retry**, or run
`php glueful thallo:capabilities:resume thallo.commerce`. On a host whose application files are
read-only, run `php glueful thallo:capabilities:enable thallo.commerce --prepare` at deploy time and
finish in Extensions. See [turning on a capability with an activation](../concepts/06-capabilities.md#turning-on-a-capability-with-an-activation).

To take online payments, switch **Payments** on in the same list. It enables `glueful/payvia`,
which talks to the payment gateways, the same way. Payvia adds no menu of its own. Without
Payments, orders wait for manual collection: see
[take online payments](21-payments.md).

To check the integration from a shell:

```bash
$ php glueful thallo:commerce:diagnose
```

```text
OK commerce_active: "Commerce provider is active."
OK stale_links: {"stale_count":0,"by_tenant":[]}
OK marketplace: "Marketplace is disabled (supported default)."
```

## Set the currency and the store details

Open **Commerce › Settings**, **Store** tab. **Currency** is an ISO 4217 code (`USD` unless you
set `COMMERCE_CURRENCY`) and every variant price must match it, so set it before you price
anything. The rest of the tab: **Tax rate (%)** (0 by default), **Prices include tax** (off;
see below), **Order number format**
(`ORD-{seq}`), **Order payment window (minutes)** (60), **Cart lifetime (days)** (30),
**Low-stock threshold**, **Download link lifetime (seconds)**, and **Store name**, **Tax ID** and
**Business address**, which print on invoices and order emails. Press **Save settings**.

The **Store pages** card above it lists the four public paths — **Shop**, **Wishlist**, **Cart**,
**Checkout** — and is read-only. The other tabs are **Invoices & receipts**, **Emails**,
**Marketplace**, **Shipping zones**, **Shipping classes** and **Tax rates**.

## Prices that include tax

By default the prices you enter leave tax out, and checkout adds it: a 12.00 item at a 20% rate
costs 14.40. Turn on **Prices include tax** on the **Store** tab and the prices you enter — product
prices, fixed discounts and shipping rates — already hold the tax. Checkout takes the tax out of
the price instead of adding it, so the same item costs 12.00, of which 2.00 is tax. Each workspace
chooses for itself; `COMMERCE_TAX_PRICES_INCLUDE_TAX` sets the default for workspaces that have
not saved a choice.

Turning it on does not change any price you have entered. Prices typed without tax now count as
including it, so every one of them drops by the tax rate: check your prices straight after you
switch. The product form says which kind of price it wants — **Price (incl. tax)** or **Price
(excl. tax)**.

With the switch on:

- Product pages, the shop's cards and the Featured product block say "incl. tax" after each price,
  as long as the store charges tax (a tax rate above 0, or at least one entry under **Tax rates**).
  The product's structured data says the price includes VAT.
- The cart says its total includes tax, and checkout shows "Includes X tax" under the total
  instead of a **Tax** line.
- Cached shop pages and pages with a product grid follow the switch, and a change to the store's
  tax rate, at once. Adding or removing entries under **Tax rates** shows on cached pages within
  the cache lifetime (an hour by default).

Each order keeps the mode it was placed under. An order placed with tax included shows "Includes
tax" below its total, on the order page and on the invoice; orders placed before the switch show a
**Tax** line, as they always did. A draft order keeps the mode it was last priced in until you
change it or press **Recalculate**.

## Enter your gateway keys

Open **Settings › Payments**. While Payments is off the page says "Payments is off" with a link to
Extensions; with Payments on it shows **Default gateway** and a card per gateway
(`paystack`, `stripe`) holding a switch, **Secret key**, the **Webhook URL** to paste into the
provider's dashboard, and **Webhook secret**. Keys are stored encrypted and write-only: a stored
key shows as `•••••••• (stored)` and can be replaced or cleared, never read back.

The page carries a standing notice, "Every workspace settles through one platform gateway
account". Credentials are platform-wide — see [known limitations](../limitations.md).

Payment links refuse to work on a misconfigured origin. A link's landing URL is composed from the
install's canonical public origin — `BASE_URL` on a single-store install, never the request's Host
header. If that origin is not `https://`, or carries a non-default port, no link is minted at all.
Set `BASE_URL` to the real HTTPS origin first;
[install](../getting-started/02-install.md#why-base-url-matters) covers the rest of what it
governs.

## Add a product

1. Go to **Commerce › Products** and press **New product**.
2. Type the name into the one input, ending with a price — "Aurora Desk Lamp 89.99". The chips
   under it show what will be created: the name, the slug, the SKU and the price. A bare whole
   number stays part of the name unless you mark it with the currency code.
3. Pick a type: **Physical**, **Digital**, **External** (which needs an **External link**) or
   **Grouped**. Press **Create**.
4. You land in the product editor, on a draft. Its sections are **Details**, **Images**,
   **Pricing & stock**, **Organization**, then **Add-ons**, **Downloads** (digital products only)
   and **Linked content**.
5. Open **Pricing & stock**. A product created from the launcher has one variant, with the slug
   as its SKU. **Add variant** takes a **SKU**, **Price**, **Currency**, **Status** and an
   optional **Original price**; the stock control takes a **Delta** (positive to add, negative to
   remove) and a **Reason**.
6. Press **Publish** in the bar at the top. The product's status goes from `draft` to `active`,
   and **View in store** appears beside it.

**Linked content** attaches a Thallo entry to the product for editorial copy. Commerce stays
authoritative for price, stock and orders; the entry only enriches. The **Product story** content
type ships for this, with a localised **headline**, a rich-text **summary** and a blocks body. A
product with no linked entry renders from Commerce data alone.

## Costs and barcodes

Each variant in **Pricing & stock** has a **Barcode** and a **Cost**: what one unit costs you, in
the store currency. Leave the cost empty if you don't know it; `0` means the unit cost you
nothing. A barcode is up to 64 letters, digits or symbols; empty it and save to remove it. When
you receive stock with the reason **Received from supplier**, a **Unit cost** field records what
each unit received cost.

Costs follow two permissions, separate from managing commerce:

- **View costs** (`commerce.costs.view`) shows the cost field, read-only, and puts costs in admin
  responses. Without it the field isn't there, and every product, order, stock and report
  response leaves cost out.
- **Edit costs** (`commerce.costs.edit`) makes the field editable and allows saving a cost,
  clearing one included. It needs View costs.

Superusers and administrators hold both. In a workspace the workspace role decides: owners and
admins hold both by default, other roles need them added. On an install whose
`config/tenancy.php` predates these permissions, add both to the `owner` and `admin` lists —
**Settings › Workspaces › Diagnostics** lists the roles that can manage commerce without them.
Cost never appears on the storefront, in order emails or invoices, in the order export, or in
webhooks.

With View costs, **Top products** on the Commerce overview also shows each product's **Cost of
goods** and **Gross margin** for the period. When a figure can't be trusted it shows "—" with the
reason: units sold without a recorded cost, sales made before Thallo recorded each line's net
amount, or refunds that aren't assigned to products. Refunds made before refunds were issued line
by line aren't assigned to products, so any period that includes one shows "—" for those
products' gross margin.

## Stock history

Every change to a variant's stock is kept: sales, released and refunded items, and each manual
adjustment with its reason. When you adjust stock you can add a **Note** (up to 255 characters)
saying why; it stays with the change.

**History** on a variant (beside **Adjust stock** in **Pricing & stock**, or on each variant row)
lists its changes, newest first. Each row shows the time in UTC, the change, the reason and the
note. A sale links to its order; a refund restock opens the refund's order when you click
**Refund**. Switch on **Write-offs only** to see just the stock written off: damaged, expired,
spoiled, lost, theft and internal use. With View costs, each row also shows the unit cost recorded
with the change (— when it wasn't known).

**Commerce › Stock history** lists every change across the store, with each product and SKU
(a variant deleted since shows as "Deleted variant"). Filter by dates, by reason, or to write-offs
only. Dates are calendar days in UTC, so a change near midnight may fall on a different day than
your local clock shows; the list opens on the last 30 days. Above the list, **All write-offs in
this period** totals the write-offs in the same dates by reason; the reason filter narrows only
the list. With View costs it also shows their value: "at least" when some units had no recorded
cost, and "Value unknown" when none did.

Seeing stock history needs View commerce.

## Put the shop on the site

The storefront routes exist as soon as the capability is on — nothing to create:

| Path | Page |
|---|---|
| `/shop` | Shop index |
| `/shop/products/{slug}` | Product detail |
| `/shop/categories/{slug}` | Category archive |
| `/shop/wishlist` | Wishlist |
| `/cart` | Cart |
| `/checkout` | Checkout |

`THALLO_COMMERCE_SHOP_PREFIX` in `.env` renames the first segment; `/cart` and `/checkout` are
fixed. All of them are reserved paths, so a page built in the Design view can never shadow one.
A request for a product's old slug after a rename is a 301 to its current URL.

To pull the shop into an ordinary page, open its entry in the [Design view](../concepts/03-design-view.md)
and insert from the **Commerce** group of the Blocks tab:

| Block | What it inserts | Its settings |
|---|---|---|
| **Product grid** | A grid of products | **Source** (All products, On sale, Manual selection), **Categories** and **Tags** to narrow it, **Exclude out of stock**, **Order by**, **Products to show** (1 to 48), **Columns** (auto, or 2 to 6), what each card shows, badges, and the card's hover and image look |
| **Featured product** | One product, spotlit | **product slug** |
| **Add to cart** | An add-to-cart control | **product slug**, blank to use the product linked to the current entry |
| **Mini cart** | A cart count and drawer | none |
| **Wishlist link** | A link to the wishlist with a saved count | **label** |

The Product grid's cards render on the server, on the published page and on the Design view's
stage alike, so a change in its Style tab shows at once. The other blocks render a shell and fetch
their data afterwards, so a page carrying one stays cacheable.

### A grid on the home page

A home page usually wants a short row, not the whole catalogue. Insert a **Product grid**, keep
**Source** on All products and **Order by** on Newest, set **Products to show** to 4 and
**Columns** to 4: four products make one row on a desktop (a fixed column count steps down to 3 on
tablets and 2 on phones, so the four wrap there). There is no pagination and no link to the shop under
the grid: add a button or link beside it if the page needs one. The Style tab's **Gap** sets the space
between the cards, across and down.

- **Categories** and **Tags** narrow the source. Several categories mean any of them (Men or
  Women); categories and tags together must both match (Men or Women, and tagged Summer). A
  category deleted later is ignored; when every chosen category is gone the grid shows nothing.
- **On sale** means at least one of the product's active variants has a compare-at price above its
  price — the same rule as the Sale badge, so an On sale grid with the badge on badges every card.
- **Exclude out of stock** keeps products with at least one active variant whose stock is not
  tracked, or is tracked with some left. It applies to Manual selection too; Categories, Tags and
  Order by do not, since a manual list keeps the order you typed.
- **Order by price** uses the product's lowest active variant price; products with no price come
  last.

The grid's page is cached and refreshed whenever the catalogue changes. The **New badge** is
decided when the page renders, so on a cached page it can stay up to the cache's lifetime
(`RENDER_CACHE_TTL`, or `THALLO_COMMERCE_SHOP_CACHE_TTL` on shop pages, an hour by default) after
the product passes **New badge days**, unless the catalogue changes first.

A **Featured product** or **Add to cart** block with no product to show says so on the stage:
`Featured product — choose a product`, keeping the block's styling so it stays in place and
selectable. On the published site it hides, and it also hides when its product is gone, with one
exception: an Add to cart whose product was chosen by slug says `This product is not available.`
A blank block whose linked product is gone hides. If the shop's data cannot be loaded, Featured
product hides and Add to cart says `This product could not be loaded.` A reader without
JavaScript gets a link to the shop instead of either block.

With [search](11-search.md#products-in-search) on as well, products appear in search: in the
Search block, on `/search`, and from `/v1/search?kind=products`.

## Shop pages from templates

With Commerce on, the Design view's library offers eight shop sections and four shop pages:
**Shop landing**, **Product launch**, **Sale / collection** and **New arrivals**. Insert one into
any page entry, then choose a product for any Featured product or Add to cart block it holds.
See [shop sections and templates](04-sections-and-pages.md#shop-sections-and-templates).

To design the product page itself — where the name, the price, the gallery and the **Product buy box** go
on every product — open **Site › Layouts** and edit **Products — product page**:
[design the product page](20-layouts.md#design-the-product-page). The shop home and the category
pages have layouts of their own — the heading, the category chips and the product cards, each card
designed once — under **Products — shop home** and **Products — shop categories**:
[design the shop home and category pages](20-layouts.md#design-the-shop-home-and-category-pages).
Each of these layouts offers three templates in its **Blocks** tab. The product page has **Gallery
left**, **Gallery on top** and **Story-led**; the shop home has **Adaptive grid**, **Banner and grid**
and **Category-led**; the category pages have **Adaptive grid**, **Banner and grid** and **Chips on
top**. Each also offers a few sections. See
[sections and templates in layouts](04-sections-and-pages.md#sections-and-templates-in-layouts).

## Cart and checkout

Adding to the cart mints a cart token into a cookie marked `Secure`, `HttpOnly` and
`SameSite=Lax`, living as long as **Cart lifetime (days)**. Serve the storefront over HTTPS or the
browser will drop it. The cart and checkout forms are real HTML forms that work with JavaScript
off; the shipped `shop.js` intercepts the same forms and updates the page in place. Replaying an
add converges on one line at the submitted quantity rather than doubling it.

Checkout collects a **Contact** email, a shipping address and a shipping method, with an **Order
summary** beside them. What happens on submit depends on the gateway:

- With a gateway configured, the browser is redirected to the provider's hosted checkout page.
- With none, the confirmation page shows Commerce's manual instructions — "Payment is collected
  manually; an operator will mark this order paid."

Returning from the provider never marks an order paid. `/checkout/return/{ref}` and
`/checkout/cancel/{ref}` re-read the order's server-side state and redirect to the confirmation
page; only a verified provider webhook moves an order out of `pending_payment`. Your webhook
endpoint has to be reachable over HTTPS or every online order waits for a manual confirmation.

Catalog pages are cached per tenant, locale, theme and path; `/cart`, `/checkout` and the
confirmation pages are never cached.

## See the order

**Commerce › Orders** lists finalised orders with filters for status, fulfilment and date, and a
search over the order number and the email. An order's status is one of `pending_payment`, `paid`,
`fulfilled`, `canceled` or `refunded`; fulfilment is `unfulfilled`, `partial` or `fulfilled`.
**Create order** starts a walk-in order and **Drafts** lists the unfinished ones.

Open an order and the actions on it are **Mark paid**, **Fulfill** — which takes an optional
**Tracking reference** — and **Refund**. Each asks for a confirmation first.

**Refund** lists the order's items. For each one, enter how many came back (**Returned**) and how
much to refund for it (**Amount**); tick **Restock** to put returned items back in stock. A price
adjustment or goodwill refund is an amount with nothing returned. Refund shipping in **Shipping**,
up to what's left of the order's shipping. The total is the sum of all of these. Refunds that
name their items count against each product's sales and cost in reports.

The **Payment link** card mints a customer-payable URL for an unpaid order. **Expires in (days)**
sets its life, and **Create payment link** shows the address exactly once: copy it then, because
it cannot be shown again and the only way to get another is to regenerate the link, which kills
the old one. The link's page carries a bearer token in its path, so keep it out of your reverse
proxy's access log.

### Scan items into an order

The new order page has a scan box above **Items**. Scan a barcode, or type a barcode or SKU and
press **Enter**: one unit is added, and the box clears for the next scan straight away. Scanning
the same item again adds another unit. When more than one product has the code, the box lists them
with their options and price to pick from, or **Skip**. A code no product has, or a product a
walk-in order cannot hold, is reported and nothing is added; an item whose stock shows 0 or less is
added with a warning.

Scans and your other changes to the order are applied one at a time, in order, and **Finalize
order** waits for any still in progress. Each scan is added exactly once: if the connection drops,
the scan is sent again and the store recognises the repeat. A scan that still fails stays on screen
with **Retry**.

### Give a discount

On the new order page, each item has a **Discount** action and the summary has **Add order
discount**. Choose **Amount off** or **Percent off**, enter the value and a reason, and save. When
the store's prices include tax the field reads **Amount off (incl. tax)**. Item discounts come
first, then any discount code, then the order discount; shipping is never reduced. Each item shows
its **Total line discount**, with a note when it includes a share of the code or the order
discount.

The totals list **Merchandise discounts** between the subtotal and shipping, and the rows add up
to the total. With a free-shipping code, **Total savings** below the total says how much was taken
off in all, including the shipping waived.

Store settings › **Manual discount limit** caps manual discounts as a share of the merchandise, and
the limit shows beside the fields. A discount that would go over it is refused with the limit in
force; the limit is checked again when you finalize, so lower or remove a discount if it has
changed since. At 0% the actions are hidden, but an existing discount can still be removed. Giving
discounts needs Manage commerce.

Once the order is finalised, its page shows each discount with the reason, who gave it and when,
and the timeline lists every discount set or removed.

## Add the cron entries

Commerce brings sweeps of its own. They are not in `config/schedule.php`, so add them to the
crontab beside [the scheduler](../operations/03-scheduler-and-queues.md):

```text
*/15 * * * * php /path/to/site/glueful commerce:orders:expire
0 3 * * * php /path/to/site/glueful payvia:intents:sweep-stale
0 4 * * * php /path/to/site/glueful thallo:commerce:checkout:purge-attempts
```

`commerce:orders:expire` cancels unpaid orders past the **Order payment window**, cancels stale
drafts, and hard-deletes cancelled draft artifacts older than `commerce.orders.draft_purge_days`.
`payvia:intents:sweep-stale` frees abandoned payment attempts; on an install with workspaces it
needs `--tenant`. `thallo:commerce:checkout:purge-attempts` deletes checkout-attempt rows past
`THALLO_COMMERCE_GUEST_CONFIRMATION_DAYS` (30). A fourth,
`php glueful thallo:commerce:links:reconcile`, clears product-to-entry links whose product or
entry has gone; run it if `thallo:commerce:diagnose` reports a stale count.

## What the store does not do yet

- **Marketplace mode is unsupported.** The **Marketplace** settings tab exists, and its switch
  turns marketplace mode on for the install, but `thallo:commerce:diagnose` reports an enabled
  marketplace as a warning. The commerce extension's seller and payout routes also need
  `COMMERCE_MARKETPLACE_ENABLED=true` in `.env` when the app boots, so until it is set the tab's
  default-seller list stays empty; the same variable turns on the scheduler's payout, reserve and
  webhook sweeps.
- **One merchant account per install.** Every workspace settles through the same gateway account.
- **A placed order cannot be edited.** Drafts are editable until you finalise them; after that the
  remedies are cancel, mark paid or refund.
- **No product import.** The create page's import card says CSV import arrives with the product
  importer.
- **Customers are read-only.** **Commerce › Customers** has no mutation behind it.
- **Payment links go out by email or clipboard.** There is no SMS or WhatsApp channel.

Paystack adds constraints of its own — among them, its integration's `payment_session_timeout`
must stay at `0`. They are in [known limitations](../limitations.md); the operational obligations
of taking money are in [running Thallo in production](../production.md).

## Check it worked

Open `/shop` as a visitor. The product you published is listed; its page adds to the cart, `/cart`
shows the line, and `/checkout` places an order. The order appears in **Commerce › Orders** within
seconds, at `pending_payment` for an online payment or after **Mark paid** for a manual one, and
**Commerce › Overview** counts it under **Sales summary**.
