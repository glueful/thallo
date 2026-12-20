---
title: "Set your colours, fonts and logo"
slug: appearance
section: guides
order: 1
summary: "Give the site your brand colour, your own fonts and your logo, and see it before you save."
---

At the end of this the site carries your accent colour, your typefaces, your logo and your
favicon — and you will have seen each choice on your own homepage before it went live. None of it
touches a template, so it works on whichever theme the site wears.

You need an install you can sign in to, and a homepage: the preview renders the entry set as the
homepage under **Settings › General**, and [build your first page](../getting-started/03-first-page.md)
sets one. Without it the preview pane says so and links there; everything else still works.

## Open Site › Appearance

In the sidebar, open the **Site** group and press **Appearance**. Five tabs run along the left —
**Theme**, **Colours**, **Design**, **Typefaces**, **Logos & site icon** — each on its own tab, with
the preview beside them, staying put whichever tab is open. On a narrow window the preview moves
above them. The open tab is in the address (`/appearance?tab=colours`), so a link can open a tab and
Back returns to the one before.

Nothing here reaches the site until you press **Save**, at the top right. A dot appears on that
button as soon as anything changes. **Save** saves every tab at once; a dot on a tab marks unsaved
changes there, or a field a save refused.

## Choose a theme

The **Theme** tab shows every theme the install can serve: its screenshot, title, version and
author. A theme with no screenshot is drawn in its own colours instead. The theme being served now
is badged **Live**.

Press a card to choose it, or move the choice with the arrow keys. A chosen theme that is not the
live one says **Chosen — Save to make it live**, and the preview switches to it. The tab is absent
on an install whose renderer serves no theme list, and Appearance then opens on **Colours**.

**Save** is refused when a template you changed in the Theme editor for that theme needs a file the
theme does not have. The message under the cards names the template and what it is missing. Correct
the template, or delete your change, and save again.

**A theme can bring blocks and starter pages.** When it goes live, its blocks are offered under **Add
block** like Thallo's own. **Settings › Block types** lists each with **From the theme "…"**, and with
**Changed here** once you change it there, which you may: a later version of the theme keeps what you
changed. Its starter pages join **Templates** in the Design view, as
[a theme's own pages](04-sections-and-pages.md#a-themes-own-pages). If one of its blocks has the name of a
block you made, and is not the same, **Save** is refused, and the message names the block and the first
difference. With [workspaces](../concepts/08-workspaces.md), each gets the blocks when the theme goes live
there, and a clash in one stops the change in all of them.

Choose another theme, and a theme's blocks are no longer offered unless the new theme can show them.
Choose it again, and they are back. Nothing in your pages changes either way, and deleting a theme
deletes none of its blocks.

**A theme may not show every block you use.** Thallo's own blocks show in every theme. A block type
that came with your old theme, or that you made, may have no design for that block in the new one. **Save** then looks
for those blocks in your pages, layouts, header and footer, and lists what visitors would no longer see.
Nothing is saved yet. Tick **Hide these blocks from visitors** and press **Save** again to go on, or
press **Keep** followed by your theme's name to stay with the theme you have. Your content is never changed, so choosing the
old theme again brings everything back. A block whose type was deleted counts too, under its internal name (such as
`testimonial`), as long as your pages still show it.

Looking through a large site can take a minute, and Appearance shows how far it is. The list has room for
about 80,000 places with PHP's usual memory limit of 128 MB. Beyond that the theme is not changed, and the
message says to ask your host for a higher `memory_limit`. A theme can also be installed, replaced or
restored [in a terminal](13-make-a-theme.md#install-a-theme-in-a-terminal), where you can set that limit
yourself.

**Some changes ask nothing.** For whoever runs your server: visitors can lose blocks without a
question when:

- you change the files of a theme in `themes/` by hand, or a deploy does;
- `RENDER_THEME` or `RENDER_DB_TEMPLATES` is changed on the server;
- you delete a block's template in the Theme editor;
- you switch off the extension that a block comes from.

Run `php glueful thallo:doctor` after one of these: its row `undrawn-blocks` names the blocks that the theme
cannot show, and in how many places.

**A theme that goes live without a save still brings its blocks.** After a change of `RENDER_THEME`
or of a theme's files, the blocks it brings are added within five minutes, or when you next open
Settings › Block types. If one of them clashes with a block you made, nothing is changed and a warning
stays at the top of every admin page until you change or delete your block in Settings › Block types,
or choose another theme here.

In the [Design view](../concepts/03-design-view.md) such a block is a box that says, for example,
**Testimonial: the current theme cannot show this block**. Visitors do not see the box. Select it to edit
its fields, to move it or to delete it, as you would any other block. Blocks inside it are not on the
stage; open them in the **Outline** tab. If its block type was deleted, the box has the type's short name,
and you can only delete the block: the page cannot be saved while it has a block of a type that is gone.

What a theme is, and how to make one: [themes](../concepts/04-themes.md) and
[make your own theme](13-make-a-theme.md).

## Upload a theme

You have the theme as a `.zip` file, from its author or from another Thallo site. Besides what opens
this page, you need the **Manage templates** permission. On an install with [workspaces](../concepts/08-workspaces.md#who-may-change-the-themes)
you must also be allowed to open every workspace. Without these there is no **Upload theme** button.

1. On the **Theme** tab, press **Upload theme** and choose the zip. The dialog says how large it may
   be. Thallo then checks the theme, which can take half a minute, and shows what it is: its picture,
   its author, and how many templates, stylesheets and fonts it has. **Blocks this theme adds** and
   **Starter pages** list what it brings. A starter page that needs an extension says so, and says
   when that extension is off on your site. That does not stop the install: the page appears in
   the Templates library once you switch the extension on. Nothing is installed yet.
2. If the theme has problems, you get a list of them, each with its file and line, and no **Install**
   button. Send the list to the theme's author, or press **Choose another zip**.
3. Look at **Folder name**, the theme's name on the server. Change it if another theme has that name
   already. To put a newer version in the place of a theme you have, use
   [**Replace…** in its menu](#replace-a-theme-with-a-newer-version) instead.
4. Read what the theme runs in your visitors' browsers. The list is what Thallo could find, and there
   may be more. Tick **I trust where this theme came from.** only if you do:
   [what a theme can do](../operations/06-security.md#what-a-theme-can-do) says why it matters.
5. Press **Install**. The theme gets a card like the others. Press the card to see the theme in the
   preview, and **Save** to make it live.

**A name that is in use goes live at once.** Your site may already be set to use a theme of that name,
one that was removed, for example. The dialog then says where, and asks you to tick **Make it live
on: …** as well. The button reads **Install and make live**, and visitors get the theme without a
**Save**. To look at the theme first, give it another folder name.

Templates that were changed in the Theme editor under the same name are used in place of the new
theme's own. The dialog lists them. If one of them cannot work with the new theme, and the theme would
be live with it, the theme is not installed under that name.

An upload waits for an hour. After that, upload the zip again.

If **Upload theme** is greyed out, the server does not let the site add themes. The reason is beside
the button, with the command that installs the zip in a terminal instead. Whoever runs the server finds
both in [themes on the server](../production.md#themes-on-the-server).

## Download a theme

Download a theme to keep a copy, to change it on your own computer, or to use it on another site. This
too needs the **Manage templates** permission.

1. Press the button with three dots on the theme's card, and choose **Download…**.
2. Leave **With the changes made in the Theme editor** ticked to get the theme as your site shows it.
   Without it you get the files as they are on the server.
3. Read what the dialog says. **Not in the zip** lists what is left out, such as `custom.css`, which
   belongs to your site and not to the theme. If another site would refuse the zip, the dialog says
   why, and you can still press **Download anyway**.
4. Press **Download**.

Unless you tick pages and blocks under **Blocks and pages** (below), the zip holds the theme alone:
no pages, no images from the media library, and nothing you chose on this page. To install a copy of the default theme, give it another folder name, because `default` is
taken.

### With your own blocks and pages

The zip of the theme your site uses can also take the blocks and pages you made here, so that another
site gets them as the theme's own blocks and starter pages. This needs the **View content** permission
as well. Without it, or for another theme, the dialog has no **Blocks and pages**.

1. Under **Blocks and pages**, tick the pages and blocks. A page goes as it is published, or as its draft
   if it never was. Each gets the name of its file, in lower-case letters, digits, `-` and `_`, and a
   label for the library of starter pages. A name
   the theme already gives one of its own starter pages is refused: the theme's page stays in the zip.
2. Press **Review**. Thallo makes every file of the zip and lists what becomes of each thing that only
   your site has: a link to another of your pages becomes `#` with a placeholder, a product, menu or form
   is left empty with a placeholder, a style class is written into the block's own style, and a picture
   goes along as a copy. A block a page uses is ticked with it and cannot be left out.
3. The review gives the size of the zip and the largest another site takes. Under **Pictures**, leave
   out a large one: it becomes a placeholder to fill in. Then review again.
4. Press **Download**.

The words and pictures of the pages go to whoever gets the zip. The zip is what was reviewed: if a page,
block, template, picture or the theme changed since, nothing is downloaded and the dialog makes a new
review. If a file would still hold an id of your site, nothing is downloaded either, and the dialog
names the place. Nothing is written to the theme on the server.

On the other site, a page that uses Commerce blocks appears in the Templates library only while
Commerce is on there. Each placeholder becomes an item in the **To fill in** list when a page is
made from it ([more](04-sections-and-pages.md#a-themes-own-pages)).

## Replace a theme with a newer version

The author of your theme made a new version, or you changed it on your own computer. This takes what an
upload takes: the **Manage templates** permission, and with workspaces also access to every workspace.

1. Press the three dots on the theme's card, choose **Replace…**, and choose the zip.
2. Read the review, which is like that of an upload. If the zip says it is another theme, the dialog
   tells you so: go on only if that is what you want.
3. Tick **I trust where this theme came from.** If the theme is live, tick **Make it live on: …** too:
   visitors get the new version at once, without a **Save**. To look at it first, install the zip under
   another folder name with **Upload theme**.
4. Press **Replace theme**, or **Replace live theme**.

**What stays.** The version you had is kept, so that you can go back to it. Only one is kept: an
older one goes about an hour after it was replaced, at the next theme change. What you changed in the
Theme editor stays too, and is used in place of the new version's own templates. The dialog lists those
files. If one of them cannot work with the new version, and a live site needs it, the theme is not
replaced, and the dialog names the file. Correct it in the Theme editor, or remove your change, and
replace again.

**What happens to the theme's blocks.** The review lists under **New blocks** and **Blocks that change**
what the new version does to the blocks the theme brought. What you changed in Settings › Block types
stays. A field the new version no longer has stays too, with what is in it; it is no longer required, the
new templates do not show it, and the review says so. Where the new version makes a field required, pages
published without it stay published, listed under **To fill in the next time they are published**: they
ask for the field when you publish them again.

A version that stored content might not fit is refused: one that gives a field another type, takes an
option away, or makes a required field without a default. The message names the block and the field.
Ask the theme's author for a version that adds a new field instead. Or rename or delete the field
yourself with **Migrate fields** under Settings › Block types, and replace again: deleting it deletes
what is in it.

**A folder you copied to the server yourself** is not changed. It stays in `themes/`, but the site uses
the new version instead, and the card says so.

## Go back to the previous version

Press the three dots on the card and choose **Restore previous**. It is there once a theme was replaced.
If the theme is live, tick **Make it live on: …** first, because visitors see the previous version at
once.

Restoring swaps the two versions, so **Restore previous** again takes you back to the newer one. Nothing
is taken from the theme's blocks: fields that came with the newer version stay, with what was entered in
them, and show again when you go back to it. What you
changed in the Theme editor stays, as with a replacement. If the version before was a folder you copied
to the server yourself, the site uses that folder again, and you can change its files.

## Delete a theme

**Deleting is for good.** It takes every version of the theme, the previous one too, and the folder with
that name in `themes/`, if you copied one there. Where that folder is a link, only the link goes, never
what it leads to.

1. Press the three dots on the card and choose **Delete…**.
2. Press **Download it first…** if you may want the theme again.
3. Read what else happens, and press **Delete theme**.

A theme in use cannot be deleted, and the dialog says what uses it: a site that chose it or shows it,
the `RENDER_THEME` setting on the server, or another theme with a link into its folder. Change that
first. The default theme cannot be replaced or deleted.

What you changed in the Theme editor for the theme is switched off, and its history stays. Its blocks
stay under **Settings › Block types** and on your pages. Pages you made from its starter pages, and
their pictures, stay as they are, and its starter pages leave the Templates library. A
[workspace](../concepts/08-workspaces.md) that is suspended does not keep a theme from being deleted: the
dialog names it, and once it is active again it shows the `RENDER_THEME` theme, or the default one.

Some files may stay on the server for a while, because a page is still reading them, for example, or the
site may not remove them. The dialog says so, and a later change of a theme tries again.

If your project's code has the theme's folder, the next deploy brings the theme back. Remove it there too.

## Set the accent and neutral colours

The **Colours** tab re-skins the theme's tokens. **Accent** is buttons, links and small
accents; **Neutral** is the backgrounds, text and borders. The defaults, `blue` and `slate`,
reproduce the theme exactly as it ships.

Pick **Accent** from the seventeen colour families — `red`, `orange`, `amber`, `yellow`, `lime`,
`green`, `emerald`, `teal`, `cyan`, `sky`, `blue`, `indigo`, `violet`, `purple`, `fuchsia`, `pink`,
`rose` — or choose **Brand colour…** for your own. That opens a colour picker and a hex box
starting from the colour the site has now. Type a hex such as `#0a7c66`; three digits are written
out to six. Until what you typed is a colour, the field reads `Not a colour yet.` and the accent
stays as it was.

A brand colour is used exactly as given on a light page, and the card says how it will read before
you save:

- A sample button in your colour, labelled in the ink the site will use — white or black,
  whichever reads on it — with the contrast ratio. One of the two always clears WCAG AA, so the
  label is always readable.
- The colour's contrast on a white page, where it is links and small text. Below 3:1 it reads
  `Hard to read as links and text on a white page` — buttons are unaffected, but a darker shade
  would fix the links.
- On a dark page Thallo lightens the colour, keeping its hue, until it can be seen there.

**Neutral** is one of `slate`, `gray`, `zinc`, `neutral` and `stone`, or **Custom — your own
colours**.

### A Custom neutral

Choose **Custom — your own colours** and six fields open, one hex each:

| Field | What it colours |
|---|---|
| Background | the page |
| Surface | panels and cards |
| Surface 2 | raised or alternate panels, bands |
| Text | body text and headings |
| Muted | secondary text |
| Line | borders and dividers |

The first time, they are filled in from the family you had, so you start from what the site shows
now and change only what you want. Switching back to a family keeps your six colours in the form;
**Reset to** the family — `Reset to slate`, say — takes them off.

Your six colours are for light mode. Dark mode is built from a family — **Dark mode base**, shown
when the site has a dark mode (**Colour mode** System or Dark) — because six light colours do not
say what their dark versions are.

### Brand colours

**Brand colours** are named colours of your own, each a name and a hex: `Gold dark`, `#8a6a2a`.
**Add colour** appends a row; fill in its name and colour and save. The count beside them shows how
many you have against your host's limit (`2 of 3`, three by default — see `THALLO_BRAND_COLORS_MAX`
in the [configuration reference](../reference/02-configuration.md)); at the limit **Add colour** is
turned off. A row you haven't saved yet has a remove button instead of **Clear**.

Every block colour picker offers your brand colours by name, in their own **Brand colours** group,
each with its swatch, in the order you set here: drag a row by its handle to reorder. A brand colour
has a text colour too — `Gold dark — text` — which is white or black, whichever reads on it; pickers
keep these under **Text colours**. In dark mode a brand colour used for text, a border or an icon is
lightened, keeping its hue, until it can be read. Used as a background (a block's, a hero's aside, a
feature's marker, an image overlay) it stays the colour you entered in both modes, so a near-black
header stays near-black.

Renaming or re-colouring a brand colour changes every block using it, at once. Each colour keeps a
permanent number that is never given to another colour, so a page that names a colour you later clear
never quietly takes on a different one. If someone else changed the brand colours since you opened
the page, **Save** asks you to reload rather than overwrite their change.

**Clear** takes a brand colour off. Thallo first checks where it is used:

- **Nowhere current:** it is cleared. If older versions of pages still name it, the dialog says how
  many; restoring one shows that colour as `Unavailable colour: Gold dark (removed)` — no colour
  applied — until you choose another.
- **Still used** — on a page's draft or live version, the header or footer, a layout, a saved section
  or a style class: it cannot be cleared. The dialog lists where and offers **Replace with…**: choose
  the colour that takes its place, and Thallo rewrites every one of those places, then clears it.
  Live pages get a new version, so the previous one stays in their history. When the colour you
  choose has no text colour of its own (anything but Accent or another brand colour) and something
  uses `Gold dark — text`, you also choose what that text becomes, and see the pair's contrast in
  light and dark mode.

While a replacement runs, its brand colour shows the progress in place of its fields and cannot be
renamed or cleared; editors saving a page with the old colour store the new one. A replacement that
stops part-way can be resumed, and one can be cancelled — what it already rewrote stays rewritten.

### Contrast

Below the colours, **Contrast** checks the pairs text sits on — Text and Muted on Background,
Surface and Surface 2; Accent on Background and its text on Accent; each brand colour on Background
and its text on it — in light and dark mode, as the unsaved colours stand. A pair under 4.5:1 is a
warning, not a refusal. Other combinations a block can make are not checked.

## Set the corners, page ground and colour mode

The **Design** tab holds three more choices.

- **Corners** — **Sharp** (4px corners, square buttons), **Soft** (12px corners, rounded buttons)
  or **Round** (12px corners, pill buttons), the default.
- **Page ground** — **Plain** (white page, tinted panels) or **Tinted** (tinted page, white
  panels). Tinted changes light mode only; dark mode keeps the theme's own ground.
- **Colour mode** — **System** follows each visitor's device, and a **Color mode** block lets
  visitors switch. **Light** or **Dark** fixes the site to that mode for everyone: the Color mode
  block disappears from the site (the editor notes why), and a choice a visitor made before is
  ignored. A site that has never chosen follows the server's default: System, or Light when
  `THALLO_COLOR_MODE_ENABLED` is `false` (see the [configuration
  reference](../reference/02-configuration.md)).

## Choose the typefaces

On the **Typefaces** tab, **Pairing** picks how the site's text is set, from nine choices.
**Sans**, the default, is the theme's own face (Figtree) throughout. **Serif**, **Humanist**,
**Geometric**, **Mono** and **System** set the whole site in fonts the visitor already has, and the
theme's own face is then not downloaded at all. **Editorial** and **Slab** change the headings only
and leave the body in the theme's face. **Custom** is two families you choose from the font library.

Choosing **Custom** opens two pickers, **Text** and **Headings**. Each lists **Not set**, the
built-ins and your own families, every one written in its own face. Choose a text family only and
the headings follow it; choose neither and the theme's own font stays. **Add a font…**, at the end
of either list, adds a family to the library (below) and picks it.

## Add your own typefaces

Below **Pairing**, the **Typefaces** tab holds the site's **Font library**: what Custom, every block's **Typeface** and every
style class can be set in. **Built-in** lists the seven that cost a visitor nothing to download —
**Theme** (the theme's own face), **Serif**, **Humanist**, **Geometric**, **Slab**, **Mono** and
**System** — each written in its own stack. **Your fonts** lists the families you added, with their
faces, their fallback and how many places use them.

Press **Add family**, give it a name and a fallback — the kind of stack that shows while the font
loads, and for anything it lacks — and drop its `.woff2` files on the box, or choose them. Add one
file per weight and style, or one variable file for every weight. Thallo reads each file for the
weights and styles it really draws, so a label never decides it: the faces line then reads, for
example, `Faces: 400, 700, 400 italic` or `Faces: 300–900 variable`. A file it cannot read is
refused, named with the reason — `Not a WOFF2 font`, for one — and the family is not added; a file
chosen twice is added once. One family takes at most 18 files at a time — nine weights, upright and
italic — and a set that takes too long to read is refused with `These files took too long to read;
add fewer at a time`.

A family's files are served to every visitor, so adding a file to the library makes it public,
whatever the install's default upload visibility. Should one become private later, the family's
row says so and visitors see its fallback; `php glueful thallo:provision` makes it public again.

Each file goes to the media library, which accepts a font only while `font/woff2` is listed in
`allowed_types` in `config/uploads.php`. An install made before that entry existed refuses it as
`Invalid file type`; add the line and add the family again.

**Edit** renames a family or changes its fallback. **Remove** first lists everything that uses
it — pages and posts, the header and footer, layouts, saved sections, style classes and Appearance —
and says what happens there: blocks set in it inherit their parent's font, and Appearance falls back,
Text to the theme's face and Headings to Text. A removed family moves to **Removed families**, at
the bottom of the card, where **Restore** brings it back with everything that names it, and
**Delete permanently** gives its files back to the media library. While a family exists, removed or
not, its files cannot be deleted from the media library.

A family added from files an older Thallo could not read shows **Unknown faces**. **Read again**
asks Thallo to read them now; if it succeeds, the font may render differently, because it is then
declared with the faces the files really hold.

## Upload your logo and favicon

The **Logos & site icon** tab has three pickers. Press one for a chooser with an **Upload** tab
and a **Media library** tab; either way it stores one file. **Remove**, beside a chosen file,
unsets it.

- **Site logo** — shown by the Logo block and by themes. When it is unset, the site name is shown
  instead.
- **Site logo (dark)** — for visitors using a dark colour scheme. It falls back to the main logo,
  and a theme without a dark scheme ignores it.
- **Favicon** — the site's icon in browser tabs and bookmarks. PNG or SVG, square, 512×512 or
  larger. Underneath, Thallo draws it as an app-icon tile and in a mock browser tab carrying the
  site's name, which is how you catch an icon that disappears at that size.

The files themselves: [manage images and files](08-media.md).

## Check the preview at three widths

The preview frames your homepage wearing everything in the form, saved or not. It re-renders a
moment after you stop changing things; the three buttons above it hand the page a desktop width,
768px or 390px, and **Open** opens the same previewed page in a new tab. If a render fails, the
badge **Preview not updated** appears and the last good frame stays.

Logos and the favicon are the one thing it cannot show before a save: a preview session carries the
look, not your uploads.

## Save, and see it on the site

Press **Save**. Thallo answers `Appearance saved — Changes apply on the next page view.` and
writes only this page's settings, so nothing on **Settings › General** is disturbed. A value
outside the lists above is refused rather than stored.

Open the site and reload. Everything on this page is live at once: saving the theme, a colour,
a design setting, a logo or the favicon clears the rendered page cache. A page open in the editor in
another tab reloads its stage to show the change, keeping whatever you had not yet saved there.

Colours of your own no longer need CSS: a **Custom** neutral and **Brand colours** above re-skin the
theme's tokens. For what these settings cannot do — CSS of your own, loaded after everything else —
open **Site › Theme editor** and edit `custom.css`.
