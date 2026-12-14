# Blocks and starter pages in a theme — design

Status: draft, for review (2026-12-14). Follows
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
media id, an entry id or a style class id in a page file is a problem: no other site can resolve it.

### Limits

100 block files and 50 page files, 256 KB for each, 500 blocks in a page, and the existing limit on block
nesting. They count towards the zip's own limits too.

## A default for a required field

A block field may have `default`, but only together with `required: true`, and it must be a value the
field accepts. "No value" is what publishing refuses today for a required field: absent, null, an empty text
or an empty list. Where a stored block has none, Thallo uses the default when it draws the page, checks it
for publishing, or answers the delivery API. The editor shows it as a hint, *"Default: …"*, and saves it only
if the author types it. **The default is never written into content**, by saving and publishing neither. This
is a general rule for block types, also for those made in the admin.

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

It is not `starter_provenance`, which has one source per row and whose sync would call these orphaned. The
table is owned by a workspace like `block_types`, joins the first workspace when workspaces are turned on,
and needs one migration.

Whether someone has changed a block is worked out by comparing the row with the last applied definition,
so every way of changing it counts. A theme's block stays editable under Settings › Block types, which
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
3. Write the blocks and records for all those workspaces in one transaction. The last step inside it is
   the change itself: storing the choice, or writing the theme's record, which puts the new version in
   place. If that fails, the transaction is rolled back.
4. Commit, then tell the listeners and clear the caches as today.

**The transaction runs once.** The framework's wrapper repeats its callback after a deadlock or a lost
connection, and moving a theme's files cannot be repeated. So the files are moved and leased before the
transaction, and only the record is written inside it. A deadlock before the record is written may start
the transaction again.

- **The commit fails while PHP goes on:** the old record is put back, and the owner is told that nothing
  changed.
- **Nobody can say whether it was committed:** Thallo reads the ownership records on a new connection, and
  keeps or puts back the theme's record to match. If it cannot read them either, the new version stays and the
  owner is told to look at the theme.
- **The server stops between the record and the commit:** the new version is live and its blocks are not
  there yet. The repair below adds them. The other order would leave half of a refused change.

Installing a theme that goes live nowhere writes nothing to any workspace. So does previewing one: the
preview draws the pages the site has, and none of them can hold the new blocks yet.

**Suspended and trashed workspaces** do not refuse a change, because nobody may be able to open them to
solve the conflict. The review warns about them, nothing is written there, and the repair runs when they
are active again.

### Repair, and themes that go live without a confirmation

`RENDER_THEME`, a folder changed by a deploy, a new workspace and a workspace that returns all make a theme
live with nobody pressing Save. For these, Thallo compares the live theme's definitions with the records
and adds what is missing, by the same rules, when:

- `thallo:provision` runs;
- a workspace is created or becomes active again;
- the admin loads the list of block types, where it costs one cached read if nothing changed;
- somebody runs `php glueful render:theme:blocks <name>`, which also shows the plan with `--dry-run`.

The repair never adds back a field that a block migration removed or renamed since the definition was last
applied. Otherwise it would undo the very migration an owner runs to make room for a new version. Replace
leaves such a field out too, unless the new version declares it differently: then it is the field that the
owner made room for, and is added as a new one. The repair waits while such a migration runs or has failed.

Here too it is all or nothing for a workspace. A conflict writes nothing, and the theme's card and
`thallo:doctor` name it. It never fails the block list, a deploy or a public page. Public requests never
do this work.

A block type that the owner deleted is not brought back by the repair. It returns when the theme is chosen
again after another one, or with the command and `--restore-deleted`.

## Updates

This is the whole contract for a definition that a theme changes. It is compared with the **stored** block,
not only with the theme's previous version.

| Change in the theme | Result |
|---|---|
| A new optional field | Added at the end. |
| A new required field with a `default` | Added. Existing blocks use the default. |
| A new required field without one | Refused. |
| A new option in a list, a required field that becomes optional, a wider limit, more allowed inner blocks | Applied. |
| An optional field that becomes required | Applied if it has a `default`, otherwise refused. |
| A changed `default` | Applied, unless the site changed it. The review says that blocks without a value of their own will show the new one. |
| A `default` that is gone | The site keeps the old one, because stored blocks rely on it. |
| A field that is gone | The site keeps the field and what is in it, and it is no longer required, so that new blocks can be published. The new template does not show it, and the review says so. Inner blocks in such a field count as content that disappears (below). |
| A renamed field | Seen as one that is gone and a new one. Where the old one is in use, the review says what will no longer show. |
| A changed type, an option removed, a narrower limit or pattern, several values becoming one, another reference type | Refused: stored content may not fit. |
| Label, icon, category, description, a field's label, starter content, style settings | Applied where the stored value is still what the theme last applied. What the site changed stays. |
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

- If no block type in the workspace loses its template or such a field, nothing is asked and no content is read. This is
  the usual case.
- A field for inner blocks that the new version of a live theme no longer declares counts like a lost
  template, for the blocks in it.
- Otherwise it looks for those blocks, at every depth and in every language, in published pages, drafts,
  layouts, the header and footer, and saved sections.
- The Appearance page and the review of a Replace or Restore list what is affected: the block, the place and
  a link to it, up to 50, with the totals. A block that the current theme cannot show either is listed
  apart, and asks for nothing.
- If anything that visitors see is affected, the owner ticks **Hide these blocks from visitors**. A draft that
  is scheduled to be published counts as seen, and is listed with its date: a schedule publishes the draft as
  it is then. Other drafts and saved sections are listed and need no tick.

The confirmation is tied to the list. If another page is published with such a block meanwhile, Thallo asks
again. If the search takes too long, it says that it could not look everywhere and asks for the tick.

Over the API, saving a theme that would hide published content is refused with that list and a token, and
accepted with the token. `render:theme:replace` and `render:theme:restore` show the list, and `--yes` does
not stand in for the new `--hide-blocks`.

Nothing is written to content, so switching back shows every page as it was. `RENDER_THEME` cannot ask;
`thallo:doctor` reports published blocks that the live theme cannot show.

This covers a change of theme and of a live theme's version. Two other things can take away a block's
template, and stay as they are: deleting a template in the Theme editor, and switching an extension off.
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
permissions. A starter page needs the right to edit the page, and its images the right to upload.

---

# Part 2 — writing the files from the admin

## Choosing what goes in

**Download…** gets a second step, **Blocks and pages**, where the theme is the one in effect. The rest of
the dialog stays as it is, and leaving everything unticked gives today's zip, with the theme's own files.

- **Blocks:** the theme's own are in already, as the site has them now. The site's other block types can be
  ticked if the theme has a template for them. Thallo's and the extensions' are never offered.
- **Pages:** any page built from blocks, as it is published, or its draft if it never was. The dialog says
  which. Each gets a name and a label.
- A block that a chosen page uses is ticked with it and cannot be left out.

Nothing is written to the theme on the server: the new files are made for the zip. The dialog reminds the
author that the page's words and pictures go to whoever gets the zip.

## What each thing a page depends on becomes

The review comes before the zip is made, and lists every one of these with the page and block it is in.

| Dependency | In the zip |
|---|---|
| A custom block | Its definition, with the template the site really uses, edits included. If it has no template, the page cannot be exported. |
| Thallo's blocks | Nothing: every site has them. |
| An extension's block | The page's `needs`, and `needs` in `theme.json`, which the upload review shows. |
| An image | A copy in `assets/`, named by its content, with its alternative text. Large ones show their size against the zip's limit, and can be left out as a placeholder. |
| Video, audio or another file | A placeholder: a theme may not hold them. |
| An image inside rich text | Taken out, with a placeholder. |
| A link to the homepage, an anchor, or another website | As it is. |
| A link to another page of this site | `#` and a placeholder that keeps the link's text. |
| A product, category, menu, form or other entry | Empty, with a placeholder. |
| A style class | Its effect is written into the block's own settings (`DetachTransformation`), so it looks the same and needs no class. |
| A theme colour or font | As it is: the theme brings it. |
| A brand colour of the site | Its value, where the setting takes one, with a notice that it no longer follows the brand or dark mode. Otherwise the theme's default, and a notice. |
| An uploaded font | The theme's typeface, and a placeholder. Fonts are often not licensed to be passed on. |

## No id leaves the site

The export goes by each field's type, so it knows what is a reference. A field it does not recognise, such
as free JSON, is searched as well. As a last step, the finished page files are searched for **any** id of
this workspace's entries, media, style classes, menus, products and categories. One that is found stops the
export and names its place. Page files are then checked by Part 1's check, and a zip that another site would
refuse says so, as Download does now.

A block without a prefix is exported with the same advice the check gives. Thallo does not rename it: its
templates and CSS may use the name.

---

# Delivery

Each checkpoint has its own commits, tests, docs and changelog entry, ends with a review, and leaves `dev`
fit to release. Part 2 starts after Part 1 is approved.

| | Checkpoint | |
|---|---|---|
| 1A | Before content disappears | The comparison, the wider scan, the confirmation, the box on the canvas. Useful by itself, for every theme. |
| 1B | Files and check | Both formats, the zip rules, defaults for required fields, the check and the review. |
| 1C | Going live | Ownership, all or nothing, hiding, the repair. |
| 1D | Updates | Replace and Restore by the contract. |
| 1E | Starter pages | The library, copying images, placeholders. |
| 2A | Export | Choosing, dependencies, images, the last search for ids. |
| 2B | Acceptance | The whole journey between two installations. |

1B must not be released without 1C to 1E: a theme would be accepted with blocks that never appear.

## Tests that must exist

**1A**
- Switching from a theme that draws a block to one that does not is refused without the tick, for a
  published page, a layout, the header and the footer, each alone, with the block nested and in a second
  language. A draft alone is only listed, and one that is scheduled needs the tick.
- Switching there and back gives byte-identical pages, and no content row has changed.
- A block drawn only by a Theme editor edit counts. One that the default theme draws does not.
- A page published between the list and the confirmation makes it ask again.
- A switch where no block loses its template reads no content, and the request is as it was.
- A page with a block the theme cannot show opens, saves and publishes.

**1B**
- Every refusal in *The check*, each with its file named. A hostile file (very deep, very long, a bad
  pattern) is refused in time and within memory.
- The zips that install today install as before, with the same review but for the new notice.
- Adding a required field with a default to a block on a published page: the page draws, opens and can be
  published, the delivery API has the value, and the stored content is unchanged.
- The shipped default theme and a theme with neither file make the same pages with the same number of
  database queries as before.

**1C**
- With three workspaces on a theme and a conflict in the last, nothing has changed in any of them, nor the
  choice, nor the files. The same for a failure at each step, and a process killed at each step is repaired.
- Installing a theme that is live nowhere writes no row.
- A duplicate and its original share a block. Switching between them, and deleting either, hides nothing.
- A block the site made is never hidden, and nothing in it is replaced or removed. One of Thallo's, or of an extension that is
  switched off, is refused.
- A commit that fails, and one whose outcome is unknown, end with the files and the records in step, and the
  owner is told which version is live. A deadlock does not move the files twice.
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
- An id of each kind, planted in free JSON, in rich text and in a setting, stops the export.
- The preview of an exported page with no placeholders matches the original, pixel for pixel.

**2B, the acceptance test,** in CI, in a real browser:
1. In installation A, make two blocks in the admin, one holding the other, with templates. Build a page with
   them, with pictures, a style class and an internal link. Download the theme.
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

## Calls made here, to confirm by reading

1. A block is hidden by working it out from the templates, not by switching its Active setting off.
2. A block from another theme may be shared when it fits by the update rules, not only when it is identical.
   One that the site made must be identical when the theme first meets it; later versions may then add fields
   and options to it.
3. Suspended and trashed workspaces warn and are repaired later; they do not refuse.
4. The tick before content disappears applies to every theme and to the API, so a script that switches
   themes may now be refused once.
5. `default` exists only for required fields and is filled in when read, never written to content.
6. Style classes are written into the blocks, and uploaded fonts stay behind.
7. Themes cannot ship migrations. A breaking change needs a new field from the author. The owner's own
   migration can only rename or delete a field.
8. Deleting a Theme editor template and switching an extension off get no new confirmation, only a report.

## Left to the builder

Route and table names, the exact JSON for placeholders, where the default is filled in so that drawing,
publishing, the editor and the API share one place, how the check compares two definitions, and the wording
of messages.
