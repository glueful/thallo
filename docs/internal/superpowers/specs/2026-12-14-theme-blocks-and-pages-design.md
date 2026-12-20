# Blocks and starter pages in a theme — design

Status: direction approved 2026-12-14, with six corrections and eight amendments to the plan, which are worked in. Follows
[theme upload and download](2026-12-12-theme-upload-design.md), whose non-goal "carrying content in a
theme" this replaces for blocks and starter pages alone.

## Why

A theme zip carries the look and nothing else. Whoever installs a shared theme gets templates for its
blocks, but not the blocks: there is nothing to add in the editor, no starter homepage, and no warning.
A theme author has no way to hand over a design that works on another site.

The measure of success is one test: build a theme in one Thallo installation, download it, install it on
a completely fresh one, and make a working page there without rebuilding a block by hand.

## What exists today

- `ThemeArchiveRules` refuses every file it does not know, for an upload and a download alike.
  `ThemeCheck` does not look at block types. Duplicate copies the whole folder, whatever is in it.
- Block types are rows in `block_types`, one set per workspace (`BlockTypeRepository`). A slug never
  changes, because it names `blocks/{slug}.twig`. `updateSchema()` never removes a field; that is what a
  block migration is for.
- Packs contribute block types in code (`StarterBlockTypeDefinition`, through `BlockTypeKind`). A pack's
  blocks are added when its capability goes on and hidden, not deleted, when it goes off. **Two
  contributions with one slug throw**, which takes the whole block library with them.
- `starter_provenance` records which definition a row came from, with room for one source per row. Its
  sync marks a source that no code declares any more as orphaned.
- `PatternLibrary` serves sections and pages, resolves each block over the site's own block types, and
  leaves out a pattern that uses a block the site does not have. The editor gives every block a fresh id.
- `ThemeActivationCheck` refuses a theme that cannot work with the workspace's template edits. A change
  to a live theme is checked for every workspace that would end on it (`ThemeUsage::effects()`).

### Problems found while reading the code

1. **Switching themes can empty a page without a word.** For a block with no template, the public page
   gets an HTML comment (`RenderContextExtension::blocks()`). This can happen today with any block type
   made in the admin, and with a template made in the Theme editor, because those edits belong to one
   theme.
2. **The usage scan misses places.** `BlockUsageScanner` reads entries only: not layouts, the header and
   footer regions, or saved sections. "Delete an unused block type" trusts it too.
3. **A block field cannot have a default.** `FieldDefinition` has no such key, and a required field
   without a value stops a page from being published. Adding a required field to a block in use is
   therefore unsafe today.

## Goals, non-goals, anti-goals

- **Goal:** a theme zip can hold block types and starter pages, as plain data.
- **Goal:** making a theme live gives a workspace its blocks, all or none.
- **Goal:** nobody loses published content by switching themes without having confirmed it.
- **Goal:** an author builds blocks and pages in the admin and downloads them in the theme.
- **Non-goal, for now:** layouts, header and footer content, content types, menus, Appearance settings,
  single sections, or ready-made entries in a theme. A theme's `layout.twig` can draw its header and
  footer, as today.
- **Non-goal:** block migrations shipped inside a theme.
- **Anti-goal:** PHP, or anything else that runs on the server, in either file.
- **Anti-goal:** a theme that can break the block library, or take over a block it did not bring.
- **Anti-goal:** a site whose themes have neither kind of file behaving differently, except for the
  warning before content disappears.

## Approaches considered

- **Hand-written files only.** Smallest. But a page's data is long and easy to get wrong, and an author
  would describe again what they already made in the admin.
- **Hand-written files, and Thallo can write them. Chosen,** in two parts: the files and everything that
  reads them, then the export.
- **Read blocks straight from the live theme, never stored.** Nothing to add or hide. But after a switch
  the site would not know the blocks its pages hold, and saving such a page would fail. Rejected.
- **Contribute through `BlockTypeKind`, as packs do.** Rejected: one clash of names would break the block
  library, and a pack's fields are the code's to change, while these are also the owner's.

---

# Part 1 — files, going live, updates, starter pages

## The files

```
my-theme/
  theme.json
  templates/blocks/logright_till.twig
  blocks/logright_till.json       a block type
  pages/home.json                 a starter page
  assets/img/shop.jpg
```

Both are optional, and one file holds one thing. The file name is the slug, so there is no `slug` key
that could differ from it. An unknown key is a problem, so a typing error is found. Each file starts
with `"format": 1`; a higher number is refused with "made for a newer Thallo".

### `blocks/{slug}.json`

| Key | |
|---|---|
| `label` | Required. |
| `fields` | Required. The same field definitions a block type has now, with the same rules. |
| `icon`, `category`, `description` | As for any block type. |
| `style_capabilities`, `style_targets`, `flags`, `starter_content` | As in `StarterBlockTypeDefinition`. The flag `layout_only` is refused, because themes bring no layouts. |

### `pages/{name}.json`

| Key | |
|---|---|
| `label` | Required. |
| `blocks` | Required. A list of `{type, data, settings}`, nested as usual and **without ids**. |
| `category`, `description` | As in `PatternTemplate`. |
| `preview` | A picture in `assets/`, for the card in the library. |
| `needs` | Capabilities the page needs, such as `thallo.commerce`. Not called `requires`, which in the pattern library means what the editor picks after inserting. |
| `placeholders` | What the author left for the site to fill in: where it is, its kind (`link`, `image`, `file`, `product`, `category`, `reference`, `font`) and a short label. |

An image in a page is `{"theme_asset": "img/shop.jpg", "alt": "…"}` wherever a media id would be. A
media id, an entry id or a style class id is a problem, in a page file and anywhere in a block file: no other
site can resolve it.

The check knows what points at one site by **where it is, never by its form** (revised 2026-12-19):

- **In a block's data** it refuses any value, known to the receiving site or not, of a reference field; of a
  picture field, unless it is a packed picture (`theme_asset` and `alt`, nothing else); and of a field whose
  options are the site's own things, known by the end of its `options_source` (`…products`, `…categories`,
  `…menus`, `…forms`, `…tags`).
- **In a block's settings** it refuses its style classes (`settings.classes`) and a typeface token that names
  an uploaded family rather than `theme` or one every site has, wherever the block's or a part's style has one.
- **Blocks inside blocks** are judged the same way, at any depth, where a field holds blocks (a `blocks`
  field, or on a block the theme does not define, a list of `{type, data}`). The same goes for a block
  file's starter content and each field's default.
- A block the theme does not define is Thallo's or a pack's. Its fields are known by name: `menu`,
  `products`, `product_slug`, `category`, `categories`, `tags`, and the picture, video and file fields. A
  test reads every block of Thallo and of each pack in the repository, and holds both ways that a field
  picks a site's thing exactly when its name is known. A field that only looks like one, such as
  `blog_posts.type` (a content type's name, kept as a reference field's `reference_type` is), is decided
  there by name.

Everything else is the theme's text and passes whatever its form or name: a date, a discount code such as
`SPRING2026AB`, an address on another website, a field of the theme's own called `classes`, free JSON
shaped like a block or a typeface, and field settings. A check by form refused ordinary words, so a theme
Thallo made could be refused by another Thallo. That no id of the exporting workspace is left in text is
the export's to make sure of, since only it knows its own ids (see "No id leaves the site"). The export
empties exactly what the check refuses, by the same rules.

### Limits

100 block files and 50 page files, 256 KB for each, 500 blocks in a page, and the existing limit on block
nesting. They count towards the zip's own limits too.

## A default for a required field

A block field may have `default`, but only together with `required: true`, and it must be a value the
field accepts. In this release only a field with **one plain value** can have one: `string`, `text` in the
plain format, `number`, `boolean`, `datetime` and `enum`, and not with `multiple`. Rich text, inner blocks,
media, references, `json`, `box` and `token` cannot: what their default would mean on another site, or when
it changes, is not settled. A new required field of such a type is therefore always refused in an update.

"No value" is what publishing refuses today for a required field: absent, null, an empty text or an empty
list. `false` and `0` are values. Where a stored block has none, Thallo uses the default when it draws the
page, checks it for publishing, or answers the delivery API. The editor shows it as a hint, *"Default: …"*,
and saves it only if the author picks it. **The default is never written into content**, by saving and
publishing neither. This is a general rule for block types, also for those made in the admin.

A new block leaves such a field empty. `BlockFactory` gives every `enum` its first option today, which would
store a value nobody chose and hide a default that is the second one. It still does so for an `enum` without
a default.

**A changed default reaches pages that are cached already.** It clears the kept pages, sends the same purge
as a change to the content types that hold the block, and is part of the delivery API's `ETag`, which today
depends on the published version alone and would answer "not modified". An answer without any default keeps
the `ETag` it has now. A browser may keep an answer for its `max-age`, as after any publish.

Blocks without such a field behave exactly as now. A public page whose blocks have none makes no extra
database query.

## The check

`ThemeCheck` reads both kinds of file, so `render:theme:check`, the upload review and the download say the
same.

**Problems. An uploaded theme with one is not installed:**

- A file that is not valid JSON, is over a limit, or breaks the rules above.
- A slug that belongs to Thallo or to an installed extension, switched on or off.
- A block file without `templates/blocks/{slug}.twig` in the theme, or whose template does not honour the
  style settings the file declares.
- A page with a block that neither Thallo nor the theme has, unless `needs` names what brings it. It is
  then a notice that the page cannot be checked in full.
- A page that would not pass the validation a page save runs.
- A `theme_asset` that is not in the theme, or is not a picture the media library takes.

**Notices:**

- A block template with no block type of that name in Thallo, its extensions or the theme: *"blocks/x.twig
  draws a block this theme does not bring. Another site has to make it by hand."* It is no problem, because
  themes like that are installed and work today.
- A slug without a prefix, with the advice to use one, such as `logright_till`.

A block's template is checked against the **theme's own** definition of the block, not the one stored on the
site, which may have more fields and settings. `ThemeCheck` uses the stored one today, so a version that
drops a field for inner blocks would be refused, and so would going back to the version before one was
added. Saving a template in the Theme editor gives a warning, not a refusal, for a field or setting that the
theme in effect no longer declares.

For a hand-copied folder that is live, a problem in these files does not take the theme off the site: its
blocks and pages are left out, and the check, its card and `thallo:doctor` say so. Raw HTML and shortcode
blocks in a page are listed with what runs in visitors' browsers.

The review shows **Blocks this theme adds** and **Starter pages**, by label.

## Who a block belongs to

A new table holds, for each workspace, theme and slug:

- whether the theme **introduced** the block, or shares one that was there;
- the **original** definition, as the theme first gave it;
- the **last applied** definition, which is what an update is compared with, and when that was;
- whether the site **declined** the block by deleting it.

With several themes on one block, that is not enough to tell who changed what. So a second table holds,
for each workspace and slug, the shape the block had after the last change **by any theme**, and for each
part of it (a field's label, its `required`, its `default`, an option, the icon and so on) **which theme set
it**. A part that differs from that shape was changed by the site. One that does not was set by the theme
named there, and is never taken for the owner's work.

It is not `starter_provenance`, which has one source per row and whose sync would call these orphaned. Both
tables are owned by a workspace like `block_types` and join the first workspace when workspaces are turned
on.

Whether the site has changed a block is worked out by comparing the row with that shape, so every way of changing it counts. A theme's block stays editable under Settings › Block types, which
says **From the theme "Logright"**, and **Changed here** where that is so.

### When a theme goes live and the slug is there already

| What is there | What happens |
|---|---|
| Nothing | The block is added, and the theme has introduced it. |
| A block from Thallo or an extension | Refused. |
| A block that another theme introduced, where each definition can become the other by the update rules below | Shared. The stored block gets what it lacks. |
| A block the site made, with the same fields and style settings | Shared. The block stays the site's: a later version of the theme may add fields and options to it by the update rules, and changes nothing else. |
| Anything else | Refused. The message names the block and the first difference. |

The third row is wider than "identical" on purpose: the docs tell owners to install a new version under
another name to look at it first, and that version may have a new field.

### Going back to a theme

Sharing has to work in both directions. Theme A may have a required field without a default that theme B does
not declare. Going to B makes the field optional, and the update rules would then refuse A for making an
optional field required.

So a theme that has a record for the block **returns**; it is not a new update:

- What the theme itself changed since its last applied definition goes by the update rules, as ever.
- Everything else that another theme set goes back to what this theme declares, `required` included. What
  the **site** set stays. **What another theme did can never make a return fail.**
- What another theme only added stays: its fields, its options, its wider limits. Content may use them. A
  field this theme does not declare is not required while it is in effect.
- Its own default applies again. Where it has none and another theme brought one, that one stays.

**Content made meanwhile.** A block added or published under B may lack A's required field. It stays
published and is drawn with that field empty, as a draft is. Nothing is filled in and nothing disappears, so
there is no tick. The field has to be filled in the next time the page is published. The review says how many
published pages that is true of, and the editor marks the field.

### When a block is offered

A block that a theme introduced is left out of **Add block** when the theme in effect has no template for
it, counting the Theme editor's edits, the extensions' templates and the default theme's. This is **worked
out, not stored**: switching themes writes nothing to the block, switching back offers it again, and one
theme can never hide what another one supports. The block type's own Active switch stays the owner's
alone. A block that the site made is never hidden this way.

The block's definition always stays, so existing content can be opened, edited and saved. On the editor's
canvas, a block the theme cannot draw shows a labelled box, *"Till: the current theme cannot show this
block"*, so that it can be selected, edited, moved or deleted. Visitors never see that box.

Deleting a theme removes no block and no content, and its records stay, so the block remains hidden. If
the theme comes back, it finds them again.

An extension installed later may bring a slug that a theme's block already has. The stored block is then
not touched by the extension's seeding or sync, and `thallo:doctor` names the clash.

## Going live: all or nothing

A theme goes live for a workspace in three ways: **Save** on the Appearance page, an Install or Duplicate
confirmed as live at once, and Replace or Restore of a theme that is live somewhere. All three follow one
order, under the lock on theme changes:

1. Read all of the theme's definitions and work out the result for **every active workspace that would end
   on the theme**. Nothing is written.
2. Any conflict refuses the change. The message names the workspace, the block and why. The theme
   selection, the theme's files and every block stay as they were.
   A block migration that is running or has failed for one of these blocks refuses it too, until it is done.
3. For a new version, put its files in place and note it beside the theme's record as **waiting** (below).
   Visitors get nothing of it yet.
4. In one transaction: take the lock on live content (see *Before content disappears*) and look again at what
   would disappear; read the block types again and lock them, and stop if one is no longer as it was in step
   1; write the blocks and records for all those workspaces; and store the choice, or the row that confirms
   the waiting version. **The commit is the moment the change takes effect**, for all of it together.
5. Make the waiting version the current one in the theme's record, tell the listeners and clear the caches.

### The waiting version

The choice of a theme is in the database, so it commits together with the blocks. The version of a theme is
in a file, `themes/.installed/{name}.json`, and the two cannot be written as one. So the file never decides:

- A note beside the record, `themes/.installed/{name}.waiting.json`, says what is waiting: the version, its
  revision, and the id of the change. The record itself is not touched, so a Thallo from before this, which
  does not know the note, reads it as ever.
- A new table, one for the whole installation, has a row with that id **only once the transaction has
  committed**, because the transaction writes it.
- Whoever opens a theme with such a note looks for the row. There: the waiting version is served. Not there,
  or the database cannot be asked: **the last confirmed version is.** That is one query, and only while
  something is waiting. A request keeps its answer to its end, as today.
- Whoever next holds the lock on theme changes exclusively settles the record first. Holding it, they know
  that nobody is in the middle of one: with the row, the waiting version becomes current; without it, the
  note goes, and the files that were copied for it. A version that was only to be restored stays. Where the
  database cannot say, nothing is settled. Thallo's scheduled tasks do this too, and
  `thallo:doctor` names a version that waits for long. A public request never writes.

So wherever it stops, the site is whole:

| It stops | Visitors see | The owner is told |
|---|---|---|
| Before the commit, or the commit fails | The old version, and no block has changed | Nothing changed |
| Nobody can say whether it was committed | What the database has, as soon as it answers | To look at the Appearance page, which shows it |
| After the commit, before the record is settled | The new version, with its blocks | On the Appearance page, the new version |

The transaction writes only to the database, so the framework may repeat it after a deadlock; the files are
not touched again. A theme without a note is read as now. A new version that writes no block to any
workspace has nothing to keep in step and is put in place as now, without the table: one that is live
nowhere, and one without block changes. Where it would hide something, its record is written while the lock
on live content is held.

**Duplicate** makes a folder in `themes/`, which is live the moment it is there. Under a name that a
workspace would be on at once, a theme with blocks is therefore refused, with the advice to take another
name and choose it afterwards.

**Never without the lock.** Saving a theme today goes ahead when the database has no connection left for the
lock on theme changes. That stays only for a change in which neither theme has blocks or a record of them,
and no block loses its template. Otherwise the save is refused, with nothing stored: *"The theme cannot be
changed safely just now. Try again."* The same goes for saving a template in the Theme editor.

Installing a theme that goes live nowhere writes nothing to any workspace. So does previewing one: the
preview draws the pages the site has, and none of them can hold the new blocks yet.

**Suspended and trashed workspaces** do not refuse a change, because nobody may be able to open them to
solve the conflict. The review warns about them, nothing is written there, and the repair runs when they
are active again. If it meets a conflict then, the workspace's admin shows a **warning that stays on every
page until it is solved**. It names the blocks, says what each clashes with and how to solve it, and links to
Settings › Block types and the Appearance page. Whoever may change neither does not see it.

### Repair, and themes that go live without a confirmation

`RENDER_THEME`, a folder changed by a deploy, a new workspace and a workspace that returns all make a theme
live with nobody pressing Save. Here Thallo makes no change that it could hold back: the files are what
somebody put there. For these, it compares the live theme's definitions with the records
and adds what is missing, by the same rules, when:

- `thallo:provision` runs;
- a workspace is created or becomes active again;
- Thallo's scheduled tasks run, so that nobody has to open the admin;
- the admin loads the list of block types, where it costs one cached read if nothing changed;
- somebody runs `php glueful render:theme:blocks <name>`, which also shows the plan with `--dry-run`.

The repair never adds back a field that a block migration removed or renamed since the definition was last
applied. Otherwise it would undo the very migration an owner runs to make room for a new version. Replace
leaves such a field out too, unless the new version declares it differently: then it is the field that the
owner made room for, and is added as a new one. The repair waits while such a migration runs or has failed.

Here too it is all or nothing for a workspace. A conflict writes nothing, and the theme's card and
`thallo:doctor` name it, with the same warning in the admin. It never fails the block list, a deploy or a public page. Public requests never
do this work.

A block type that the owner deleted is not brought back by the repair. It returns when the theme is chosen
again after another one, or with the command and `--restore-deleted`.

## Updates

This is the whole contract for a definition that a theme changes. For a theme that comes back after another
one, *Going back to a theme* comes first. It is compared with the **stored** block,
not only with the theme's previous version.

| Change in the theme | Result |
|---|---|
| A new optional field | Added at the end. |
| A new required field with a `default` | Added. Existing blocks use the default. Only a field with one plain value can have one. |
| A new required field without one | Refused. |
| A new option in a list, a required field that becomes optional, a wider limit, more allowed inner blocks | Applied. |
| An optional field that becomes required | Applied if it has a `default`, otherwise refused. |
| A changed `default` | Applied, unless the site changed it. The review says that blocks without a value of their own will show the new one. |
| A `default` that is gone | The site keeps the old one, because stored blocks rely on it. |
| A field that is gone | The site keeps the field and what is in it, and it is no longer required, so that new blocks can be published. The new template does not show it, and the review says so. Inner blocks in such a field count as content that disappears (below). |
| A renamed field | Seen as one that is gone and a new one. Where the old one is in use, the review says what will no longer show. |
| A changed type, an option removed, a narrower limit or pattern, several values becoming one, another reference type | Refused: stored content may not fit. |
| Label, icon, category, description, a field's label, starter content, style settings | Applied where the site has not changed it, whichever theme set it. What the site changed stays. |
| A field the site added itself | Stays. If the theme now adds one with that name, it must fit by these rules, or the change is refused. |

A style setting that the site added and the new template does not honour stays, has no effect, and is named
in the review.

A refusal names the block, the field and the ways out. **The author's way** is always safe: keep the old field
and add a new one. **The owner's way** is the existing block migration under Settings › Block types, then
trying again. That can rename or delete a field, and nothing else, so for a changed type, a removed option or
a narrower limit it means deleting the field **with what is in it**, or renaming it to keep it. The message
says so in those words.

Renaming is the one case the code cannot recognise. If the new field is `required` without a default the
change is refused; if it is optional, the notice is all an owner gets. The docs tell authors not to rename
a field.

**Restore** never takes anything away: fields, options and what was entered with the newer version stay,
and return to view when that version is restored. It compares with the rules above but adds back nothing
that the site has migrated away since. If the older version's template uses such a field, the review says so.

## Before content disappears

Before any change of the theme in effect, Thallo compares the block templates **before and after**, as the
workspace would really use them. This covers every theme, also those with none of the new files.

- If no block loses its template or such a field, nothing is asked and no content is read. This is the usual case.
  Compared are the block types of the workspace, and every `blocks/*.twig` of the theme in effect, in its own folder
  or as an edit, that is no block type there: up to beta.122 a type could be deleted while a layout, the header or
  footer or a saved section held it, and such a block is still drawn as long as there is a template. The search then
  decides whether any content holds it. Its label is its slug. A folder that cannot be listed adds none.
- A field for inner blocks that the new version of a live theme no longer declares counts like a lost
  template, for the blocks in it.
- Otherwise it looks for those blocks, at every depth and in every language, in published pages, drafts,
  layouts, the header and footer, and saved sections. **It always looks through all of them.** On a large site
  the search goes on over several requests, with its progress shown; nothing can be confirmed before it is
  complete.
- The Appearance page and the review of a Replace or Restore list what is affected: the block, the place and
  a link to it. The first 50 are shown, with the totals and **Show all**. A block that the current theme cannot show either is listed
  apart, and asks for nothing.
- What a search has found is kept for an hour. The next search deletes older ones, and so does the nightly
  `palette_history_prune`.
- If anything that visitors see is affected, the owner ticks **Hide these blocks from visitors**. A draft that
  is scheduled to be published counts as seen, also while the scheduler has begun with it, and is listed with its date: a schedule publishes the draft as
  it is then. Other drafts and saved sections are listed and need no tick.
- Whoever may not read content, or not that workspace, gets the numbers and the names of the blocks, but no
  titles and no links. A Replace needs `templates.manage` alone.

The confirmation is tied to **everything that visitors would lose**, also beyond the first 50: each place and
what was read there, down to a version that an import rewrote without giving it another id. If that is no longer the same, Thallo shows the new list and asks again.

### Nothing is published in between

A last look is not enough: a page published after it and before the commit would lose its block with nobody
having been asked. The lock on theme changes does not cover publishing. So there is a **lock on live
content**, a PostgreSQL advisory lock that lasts as long as the transaction:

- Everything that changes what visitors see takes it **shared**, in the transaction that writes: publish,
  scheduled publish, going back to an older version, saving or removing a layout, saving the header or
  footer, importing content, starter content, and the jobs that rewrite published content. So do scheduling
  a page, and every save of a draft: one without a schedule may get one in the same moment. They do not wait for one another.
- A change of theme that could hide something takes it **exclusively**, as the first thing in its
  transaction. It then looks again, at what has changed since the list was made, and only then writes and
  commits. A publish that came first is in the list, which then asks again. One that comes later waits for
  the moment this takes, and is published under the new theme, like any later one.
- A change of theme waits ten seconds for it, then says that content is being published and to try again.
  Nothing has changed then.

The last look asks one thing of all the workspaces together: for each source, the number of its documents and the
sum of their marks. A mark is a digest of the document's name and of what decides whether it changed, down to a
version that was rewritten under the same id. Only where the two differ are the marks compared one by one, and only
the documents that changed are read again, 200 at most in all workspaces together. With more, the search starts over
outside the lock. Measured on a laptop: 300 workspaces with 200 published entries each hold the lock for 0.7 seconds
(15 before the marks were asked for all at once), and one workspace with 10,000 entries of 30 KB for 0.2 (2 before).

A request reads 50 documents or 8 MB of JSON at a time, whichever comes first. It takes about 900 bytes of memory for
each place found, so 128 MB are enough for about 80,000 places. Before PHP would run out of memory the request is
refused, and says to raise `memory_limit` or to use the terminal. Choosing a theme has no command, so there only the
first helps.

It comes after the palette row and before every lock on a document in the order that
`docs/internal/palette-lock-order.md` sets, and that file's list of writers says for each whether it takes
it. A test fails for a writer of live content that does not. A change of theme in which no block loses its
template takes it shared, like the rest: it has nothing to look for.

Over the API, saving a theme that would hide published content is refused with that list and a token, and
accepted with the token, under the same rules. `render:theme:replace` and `render:theme:restore` show the list, and `--yes` does
not stand in for the new `--hide-blocks`.

Nothing is written to content, so switching back shows every page as it was. `RENDER_THEME` cannot ask;
`thallo:doctor` reports blocks that visitors should see, scheduled drafts included, and the live theme cannot show.

This covers a change of theme and of a live theme's version. Other things can take away a block's template, and
stay as they are: files in `themes/` changed by hand, `RENDER_THEME`, `RENDER_DB_TEMPLATES`, deleting a template in
the Theme editor, and switching an extension off.
`thallo:doctor` reports those as well.

`BlockUsageScanner` learns layouts, regions and saved sections. The Usage panel and "Delete an unused block
type" then count them as well.

## Starter pages

The pages of the theme **in effect** in the workspace join the Templates library, after the packs' pages,
by the rules of `PatternLibrary`, on a path of their own (a `PatternTemplate` is a list of
section names, and these are blocks): a page with a block the site cannot use, or whose `needs` is not
on, is left out. Their names in the library include the theme's, so they cannot replace a page of Thallo or
of an extension. A page file that cannot be read is left out and logged; the library always loads.

Choosing one is a copy, as with every pattern. It makes no entry, publishes nothing, and the theme never
touches the result again.

1. The editor asks the server for the page, ready to use.
2. The server checks the data with the rules of a page save, and copies the images it uses into the
   workspace's media library, through the same path as an upload: type, size and permission included.
3. It answers with the blocks, now with media ids. The editor gives them fresh ids and inserts them.

An image is copied once per workspace: the same file is used again as long as it is still in the library.
If an image cannot be copied, nothing is inserted, and a second try uses what was copied already. Whoever
may edit the page but not upload gets the page without the pictures, and is told. Images stay in the library
if the page is not saved.

After inserting, the editor lists the page's `placeholders` and takes the author to each. They are ordinary
empty fields, so a page with a required one cannot be published until it is filled.

## Who can do this

Nothing new. Whoever may choose a theme may make its blocks appear, because somebody with the rights to
change themes already installed and trusted them. Installing, replacing and downloading keep their
permissions. A starter page needs the right to edit the page, and its images the right to upload. Putting the
site's own content into a zip needs the right to read it, which is in Part 2.

---

# Part 2 — writing the files from the admin

## Choosing what goes in

**Download…** gets a second step, **Blocks and pages**, where the theme is the one in effect. The rest of
the dialog stays as it is, and leaving everything unticked gives today's zip, with the theme's own files.

- **Blocks:** the theme's own are in already, as its files have them, or as the site has them now. The site's other block types can be
  ticked if the theme has a template for them. Thallo's and the extensions' are never offered.
- **Pages:** any page built from blocks, as it is published, or its draft if it never was. The dialog says
  which. Each gets a name and a label.
- A block that a chosen page uses is ticked with it and cannot be left out.

Nothing is written to the theme on the server: the new files are made for the zip. The dialog reminds the
author that the page's words and pictures go to whoever gets the zip.

### Who may put content into a zip

Downloading a theme needs `templates.manage`, and that stays enough for the theme's own files, as now. A page,
a draft, a picture, and a block as the site has it are the workspace's content. Choosing them **also** needs
the permission that opens them elsewhere in the admin, `content.view` today, in the workspace they are in.

The zip holds exactly what was reviewed: if a page, draft, block, template or picture has changed since, there
is no zip, and the review is asked for again.

The server decides this, separately for each request: the list to choose from, the review, and the zip. It
asks for every entry and every picture, and again when the zip is made, so neither a page's id sent by hand
nor a review made before a right was taken away gets anything out. What may not be read is answered like
something that does not exist. Without the permission, the step **Blocks and pages** is not there. Downloading
a theme never gives anybody a page they could not open.

## What each thing a page or block depends on becomes

The review comes before the zip is made, and lists every one of these with the page and block it is in. The
same goes for what a block's **definition** holds: its starter content, defaults, field settings and
everything nested in them.

| Dependency | In the zip |
|---|---|
| A custom block | Its definition, with the template the site really uses, edits included. If it has no template, the page cannot be exported. |
| Thallo's blocks | Nothing: every site has them. |
| An extension's block | The page's own `needs`. `theme.json` has no `needs`: a dependency belongs to the page that uses it, and the upload review lists, page by page, what each needs. |
| An image | A copy in `assets/`, named by its content, with its alternative text. Large ones show their size against the zip's limit, and can be left out as a placeholder. |
| Video, audio or another file | A placeholder: a theme may not hold them. |
| An image inside rich text | Taken out, with a placeholder. |
| A link to the homepage, an anchor, or another website | As it is. |
| A link to another page of this site | `#` and a placeholder that keeps the link's text. |
| A product, category, menu, form or other entry | Empty, with a placeholder. |
| A style class | Its effect is written into the block's own settings (`DetachTransformation`), so it looks the same and needs no class. |
| A theme colour or font | As it is: the theme brings it. |
| A content type that a block's field refers to, or a list of options that comes from the site | Its name stays. The review, and the check on the other site, say that the field needs it. |
| Something of this site in a block's starter content | Empty, with a notice. An image as in a page, if a block can take it there; otherwise empty. |
| A brand colour of the site | Its value, where the setting takes one, with a notice that it no longer follows the brand or dark mode. Otherwise the theme's default, and a notice. |
| An uploaded font | The theme's typeface, and a placeholder. Fonts are often not licensed to be passed on. |

Dependencies stay with the page (revised 2026-12-20; this replaced `needs` in `theme.json`):
- Each page file declares its own `needs`. `theme.json` has none, so a theme with five starter pages, one
  of which needs Commerce, gives a site without Commerce the other four.
- The upload review names, page by page, the extensions each needs and whether each is on there.
- The Templates library hides only the pages whose `needs` are off, and offers each as soon as its
  extension is switched on, without installing the theme again.
- A block's starter content keeps its own dependency checks.
- A theme-wide summary, if one is wanted later, is derived from the page files, never declared.

## No id leaves the site

The export goes by each field's type, so it knows what is a reference. A field it does not recognise, such
as free JSON, is searched as well. As a last step, **every file made for the zip, pages and block definitions
alike,** is searched for any id of this workspace's entries, media, style classes, menus, products and
categories. In a block definition that includes the starter content, defaults, the settings of its fields
and everything nested in them, and the template that goes with it. One that is found stops the export and
names its place. The files are then checked by Part 1's check, and a zip that another site would
refuse says so, as Download does now. Both together mean a theme downloaded from Thallo is taken by another
Thallo that has what it needs: the export takes out what is this site's, and the check refuses only what is
by its place a site's reference, never text by its form.

A block without a prefix is exported with the same advice the check gives. Thallo does not rename it: its
templates and CSS may use the name.

---

# Delivery

Each checkpoint has its own commits, tests, docs and changelog entry, ends with a review, and leaves `dev`
fit to release. Part 2 starts after Part 1 is approved.

| | Checkpoint | |
|---|---|---|
| 1A | Before content disappears | The comparison, the wider scan, the lock on live content, the confirmation, the box on the canvas. Useful by itself, for every theme, and may be released alone. |
| 1B | Files and check | Both formats, the zip rules, defaults for required fields, the check and the review. |
| 1C | Going live | Ownership, the waiting version, all or nothing, going back to a theme, hiding, the repair. |
| 1D | Updates | Replace and Restore by the contract. |
| 1E | Starter pages | The library, copying images, placeholders. |
| 2A | Export | Choosing, dependencies, images, the last search for ids. |
| 2B | Acceptance | The whole journey between two installations. Part 2 is not released without it. |

1B must not be released without 1C to 1E: a theme would be accepted with blocks that never appear.

## Tests that must exist

**1A**
- Switching from a theme that draws a block to one that does not is refused without the tick, for a
  published page, a layout, the header and the footer, each alone, with the block nested and in a second
  language. A draft alone is only listed, and one that is scheduled needs the tick.
- Switching there and back gives byte-identical pages, and no content row has changed.
- A block drawn only by a Theme editor edit counts. One that the default theme draws does not.
- A page published between the list and the confirmation makes it ask again. So does one that is not among the
  first 50, and the confirmation of a search that is not complete is refused.
- With two connections: a publish, a scheduled publish, going back to an older version, a layout save, a
  region save, an import, and a save of a scheduled draft, each started **after the last look and before the
  commit**, waits; each started before it makes the change ask again. No deadlock with the palette row.
- Every writer of live content takes the lock: a test over the list of writers.
- Without `content.view`, the review of a Replace has numbers and no title, also in the raw answer.
- With no connection for the lock, a save that could hide something is refused and stores nothing. One between
  two themes without blocks goes through as today.
- A switch where no block loses its template reads no content, and the request is as it was.
- A page with a block the theme cannot show opens, saves and publishes.

**1B**
- Every refusal in *The check*, each with its file named. A hostile file (very deep, very long, a bad
  pattern) is refused in time and within memory.
- The zips that install today install as before, with the same review but for the new notice.
- Adding a required field with a default to a block on a published page: the page draws, opens and can be
  published, the delivery API has the value, and the stored content is unchanged.
- A required list of options whose default is the second one: a new block stores nothing, and shows the
  second, in the editor, on the page and in the API. Without a default it stores the first, as today.
- Changing a default changes a public page that was cached, and a delivery answer asked for with the old
  `ETag`, with nothing edited or published.
- A default on rich text, inner blocks, media, a reference, `json`, `box`, `token` or a field with several
  values is refused, in a file and in the admin.
- A site's reference in a block's starter content, default or field settings is refused, by where it is
  (see "`pages/{name}.json`"). Ordinary text there passes whatever its form.
- The shipped default theme and a theme with neither file make the same pages with the same number of
  database queries as before.

**1C**
- With three workspaces on a theme and a conflict in the last, nothing has changed in any of them, nor the
  choice, nor the files. The same for a failure at each step.
- **A public request between the note and the commit** gets the old version, whole; one
  right after the commit gets the new version with its blocks, though the record is not settled. The same with
  the process killed at each of these points, and for a page, an asset and a cached page. The next change, and
  the scheduled tasks, settle the record.
- While nothing waits, a public request makes no query more than before.
- Installing a theme that is live nowhere writes no row.
- A duplicate and its original share a block. Switching between them, and deleting either, hides nothing.
- A block the site made is never hidden, and nothing in it is replaced or removed. One of Thallo's, or of an extension that is
  switched off, is refused.
- A commit that fails, and one whose outcome is unknown, end with the files and the records in step. A deadlock
  does not move the files twice.
- Without the lock on theme changes, choosing a theme with blocks is refused and stores nothing.
- Theme A with a required field and no default, then B without the field, a page published under B, then A
  again: not refused; the field is required again, the page is still published, and publishing it asks for the
  field. The same when B changed the label, the icon, `required` or a default, and when the owner changed one
  of them as well: theirs stays, B's goes back.
- A workspace that returns with a conflict shows the warning until it is solved, and not after.
- A change is refused while a block migration runs, and the repair waits for it.
- No content of a theme's files can make the block list, the library or the editor fail.
- The repair adds blocks for `RENDER_THEME`, a deployed folder, a new workspace and one that returns. It does
  not bring back a block the owner deleted.
- Turning workspaces on keeps the records with the first one.

**1D**
- One test for each row of the contract, against a block the site left alone and one it changed.
- Version 1, 2 with new fields filled in, back to 1, then 2: everything entered is there, and shown again.
- The same with a field for inner blocks that version 2 added, and with one that it dropped.
- After an owner renames or deletes a field by migration, the repair does not bring it back, and the new
  version then installs.
- A dropped required field does not stop a new block from being published.
- A version that drops a block's template, or a field for inner blocks in use, asks as a switch does.

**1E**
- Insert a page, then replace, restore and delete its theme: the page and its pictures are as they were.
- The same page twice gives different block ids and one copy of each picture.
- Without the right to upload, and with a full disk, the result is as described and nothing is half inserted.
- A page that needs Commerce appears when Commerce goes on.

**2A**
- One test for each row of the dependency table.
- An id of each kind, planted in free JSON, in rich text and in a setting of a page, and in a block's starter
  content, default, field settings and nested settings, stops the export.
- With `templates.manage` and without `content.view`: the plain download is as today; the list of pages, the
  review and the zip refuse a published page, a draft, a picture and a block, each by its id. So does the zip
  for a review made before the right was taken away.
- The preview of an exported page with no placeholders matches the original, pixel for pixel.

**2B, the acceptance test,** in CI, in a real browser:
1. In installation A, two blocks of its own, one holding the other, with templates. A page with them, with
   a picture and its alt text, a style class that visibly changes a block, and an internal link. These are
   made through the services the admin's own requests call, not by clicking: the admin's screens for
   making them have proofs of their own. Download the theme in the admin.
2. Create installation B from the packages, with its own database, disk and media, and no contact with A.
3. Upload the theme in B's admin and make it live. Both blocks are offered.
4. Use the starter page, fill in the placeholder for the link, publish.
5. The public page has the blocks, the pictures come from B's library, and nothing in B holds an id of A.
6. Replace the theme with a version that adds a field, then delete it after switching away with the tick.
   The page's content and pictures are still in B.

## Limits to document

- A zip with either kind of file is refused by a Thallo from before this, which calls it "not part of a
  theme".
- Blocks are per workspace and themes are shared, so each workspace gets the blocks when it goes live.
- With several servers, deploy `themes/` to all of them before making a version live, as today.
- Renaming a field in a theme is not recognised as a rename.

## Decisions, confirmed on 2026-12-14

1. A block is hidden by working it out from the templates, not by switching its Active setting off.
2. A block from another theme may be shared when it fits by the update rules, not only when it is identical.
   One that the site made must be identical when the theme first meets it; later versions may then add fields
   and options to it.
3. Suspended and trashed workspaces warn and are repaired later; they do not refuse.
4. The tick before content disappears applies to every theme and to the API, so a script that switches
   themes may now be refused once.
5. `default` exists only for required fields with one plain value, and is filled in when read, never written
   to content.
6. Style classes are written into the blocks, and uploaded fonts stay behind.
7. Themes cannot ship migrations. A breaking change needs a new field from the author. The owner's own
   migration can only rename or delete a field.
8. Deleting a Theme editor template and switching an extension off get no new confirmation in this release, only
   a report.

## Left to the builder

Route and table names, the exact JSON for placeholders, where the default is filled in so that drawing,
publishing, the editor and the API share one place, how the check compares two definitions, and the wording
of messages.
