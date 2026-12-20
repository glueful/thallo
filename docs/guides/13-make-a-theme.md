---
title: "Make your own theme"
slug: make-a-theme
section: guides
order: 13
summary: "Start a theme from the default one, override a template, and ship your own CSS."
---

At the end of this page your site runs a theme of your own: a folder under `themes/`, copied
from the default theme, with one template and one stylesheet changed. Nothing under `vendor/` is
touched, so an upgrade leaves your work alone.

You need a shell in the project and a text editor. If you cannot deploy files, skip to
[edit templates from the admin](#edit-templates-from-the-admin), which changes the same templates
from a browser. What a theme is and which template renders which page is
[themes](../concepts/04-themes.md); this page is the work.

## Duplicate the default theme

The default theme ships inside the `glueful/thallo-render` pack. You never edit it; you copy it.

1. Copy it into your project:

   ```bash
   $ php glueful render:theme:clone my-theme
   ```

   The name must start with a lower-case letter or digit and hold only lower-case letters,
   digits, dashes and underscores, 64 at most. `default` is refused, and so is a name that a theme
   already has. `--from=<theme>` copies one of your own themes instead of the default.

   A copy never goes live by itself. If the site, a workspace or `RENDER_THEME` is already set to use
   the name, the command says where and makes nothing. Add `--live` to make the copy there all the
   same: it then asks, and the copy is live at once.

2. Look at what you got:

   ```text
   themes/my-theme/
     theme.json
     screenshot.jpg
     templates/
     assets/
   ```

   It is a full copy — templates, assets and `theme.json` — and it inherits nothing implicitly.
   In `theme.json`, `name` is now `my-theme`, the source theme's `title`, `author` and `tags` are
   gone, and `description` says which theme it came from. The screenshot is kept, which is true
   until you change the look.

The `themes/` directory has to be writable by whoever runs the command. If the copy is made on the
server itself, [keep it through your deploys](../production.md#themes-on-the-server).

## Make the theme live

1. Open **Site › Appearance** in the admin. The **Theme** tab shows a card per theme; the one
   being served is badged **Live**.
2. Press your theme's card. It says **Chosen — Save to make it live**, and the preview beside the
   cards switches to it.
3. Press **Save**. The next page view uses it.

A folder is only offered as a card when the site can load it: it holds `templates/` and a
`theme.json` with a complete vocabulary and a valid `settings` block, and its stylesheets all exist
and pass [the rules the build enforces](#ship-your-own-css). So a half-finished theme cannot reach
the site by accident. If the theme you chose stops loading, the site serves the `RENDER_THEME` one
until you fix it. [Check the theme](#check-the-theme) says what is wrong.

With `RENDER_CACHE_ENABLED=false`, a theme whose only problem is a rule in its CSS keeps its card: a
theme that links its own stylesheets works that way. It stops working when the cache is switched on.

A stylesheet that is there but that the server may not read does not cost a theme its card either. The
site serves the theme without that file, and the log names it, until the server can read it.

`RENDER_THEME` in `.env` names the theme to use when nothing has been chosen in the admin. The
saved choice wins over it, and a change to it takes effect when the app restarts.

## Change one template

Templates live in `themes/my-theme/templates/`, named as the
[template hierarchy](../concepts/04-themes.md#which-template-renders-which-page) names them.

1. Edit a file — `templates/entry.twig`, say, or `templates/blocks/hero.twig`.
2. Reload the site. Twig recompiles a template whose file changed, into
   `storage/cache/twig/{theme}`, so there is nothing to rebuild.
3. If the page still shows the old HTML, the rendered page cache is serving it. Clear it:

   ```bash
   $ php glueful render:cache:clear
   ```

   While you are working on a theme, set `RENDER_CACHE_ENABLED=false` in `.env` instead and the
   cache stays out of the way.

**Fallback is per template file.** Delete a template you have not changed and the default theme's
copy renders in its place, so a theme can be a handful of files. **Templates nest up to 128 deep**,
blocks and macros included. A page that goes deeper, usually a template that includes itself without
end, is stopped: the visitor gets your theme's error page, and the log names the templates going
round. **Stylesheets do not fall back**:
the CSS a page loads is exactly the files your `theme.json` lists, and nothing of the default
theme's.

## Ship your own CSS

The theme's stylesheets are concatenated in manifest order into one artifact, served by content
hash. Add a file by putting it in `assets/` and adding it to `stylesheets` in `theme.json`; never
link it from a template.

The build refuses two things, and names the file and line. While the page cache is on, a theme that
has either is not offered as a card:

- `@import`, `@charset` and `@namespace`. The artifact is delivered inside `@layer theme` and
  cannot carry them; declare the stylesheet in `theme.json` instead.
- `!important` on a property the Style tab writes — padding, margin, width, colours, radius,
  border, shadow, `font-size`, `display` and their kin — in a rule whose selector holds
  `.thallo-block`. A block's settings sit in the layer above the theme and must always win.

Only mentioning one of these is fine: an at-rule's name in a comment or in quotes, and
`!important` in a rule for elements with a class of your own that leaves every block out
(`.card:not(.thallo-block)`) or whose class only looks like a block's (`.thallo-blockade`). This
needs stylesheets that close every comment, quote, bracket and brace they open and finish their last
rule, with a `}` or, as in `@layer reset, base;`, a semicolon. After one that does not, a mention is
refused too.

A relative `url()` in a stylesheet starts from the top of `assets/`, whatever folder the stylesheet
is in, because the artifact is served from there. In `assets/css/site.css`, write `url(img/a.jpg)`
for `assets/img/a.jpg`, not `url(../img/a.jpg)`. `php glueful render:theme:check` warns about a link
that finds its file only from the stylesheet's own folder, and gives the one to write.

One more rule has no error message: `var(--x)` with no fallback, where nothing defines `--x`,
makes the whole declaration invalid and the property silently takes its initial value. Define
every custom property your CSS reads.

## What `theme.json` declares

Three keys are required. `name` is the theme's own name. `vocabulary` maps every name of the
style vocabulary to a CSS value, and `stylesheets` lists the theme's CSS files in load order.
Miss a vocabulary name, or list a stylesheet that is not there, and the theme cannot load, cannot
be switched to, and is reported by `php glueful render:theme:check` and by
`php glueful thallo:doctor` — which checks the theme chosen on the Appearance page, or the one
`RENDER_THEME` names when none is chosen.

These are the names, written `domain.name` — `spacing.lg`, `typography.size.2xl`:

| Domain | Names |
|---|---|
| `spacing` | `none` `xs` `sm` `md` `lg` `xl` `2xl` `3xl` |
| `width` | `narrow` `content` `container` `full` |
| `radius` | `none` `sm` `md` `lg` `full` |
| `color` | `background` `surface` `surface-2` `text` `muted` `line` `accent` `accent-contrast` `transparent` `white` `black` |
| `shadow` | `none` `xs` `sm` `md` `lg` `xl` |
| `typography.size` | `xs` `sm` `md` `lg` `xl` `2xl` `3xl` |

A value is any CSS value, including a reference to a variable of your own: the default theme maps
`spacing.xs` to `var(--space-1)`, so changing one variable re-scales everything the Design view
offers. `color.white` and `color.black` fill themselves in as `#ffffff` and `#000000` when a theme
omits them; every other name has to be there. A name the vocabulary does not have cannot be declared: there are no extra tokens.

The rest is optional and cannot break the theme — a wrong value is left off the card rather than
refused:

| Key | What it is |
|---|---|
| `title` | The name on the card. Without it, the folder's name. |
| `version` | Shown beside the title. |
| `description` | Up to 300 characters. |
| `author` | Who made it. |
| `tags` | Up to six short words. |
| `screenshot` | An image inside the theme's folder: `png`, `jpg` or `webp`, 2 MB at most. A `screenshot.jpg`, `.png` or `.webp` at the theme's root is found without being named. The card is 4:3; the shipped screenshot is 1200×900. |
| `colors` | `background`, `text` and `accent` as hex. When there is no screenshot, the admin draws a small page in these colours, so a card is never blank. |
| `settings` | The theme's presentation defaults: `show_title` (true or false) and `layout` (`full` or `centered`), and a `types` object keyed by content type slug carrying the same two keys for that type. An unknown key here is an error, not an omission. |
| `face` | The theme's own typeface: `family`, its name; `stack`, the CSS font stack it renders in; and `files`, each a `.woff2` inside `assets/` with its `weight` (`400`, or a range such as `300 900`) and `style` (`normal` or `italic`). It is what a block set to **Theme** renders in, and what the admin shows that choice in. Without it, **Theme** is the system stack. A file that is not there is simply not declared. |

The site serves the screenshot at `/_thallo/theme-screenshot/<name>` — that one file of a theme,
and nothing else.

The default theme's `face` reads:

```json
"face": {
  "family": "Figtree",
  "stack": "\"Figtree\", \"Figtree Fallback\", system-ui, -apple-system, \"Segoe UI\", sans-serif",
  "files": [
    { "src": "fonts/figtree-roman-latin.woff2", "weight": "300 900", "style": "normal" },
    { "src": "fonts/figtree-italic-latin.woff2", "weight": "300 900", "style": "italic" }
  ]
}
```

Appearance's typefaces reach a theme as variables on `:root`: `--font-body` and `--font-display`
for the families, and `--font-synthesis-body` and `--font-synthesis-display` for whether the browser
may fake a weight or a slant — an uploaded family is never given a faked bold. Read all four where
the theme sets its fonts, as the default theme does:

```css
body { font-family: var(--font-body); font-synthesis: var(--font-synthesis-body, weight style); }
h1, h2, h3, h4 {
  font-family: var(--font-display);
  font-synthesis: var(--font-synthesis-display, weight style);
}
```

A theme that ignores the synthesis variables still works; the browser then fakes a bold an uploaded
family does not have. A block's own **Typeface** is a setting, and beats the theme's fonts whatever
the selectors. Its faces come from the site's fonts stylesheet: link `fonts_stylesheet_url()` after
the settings stylesheet, as the default `layout.twig` does — a layout that only calls
`theme_colors_style()` gets the link from it.

## The hooks a template must keep

The copy carries all of this already. Keep it as you rewrite the markup.

- **Style targets.** Each block type names the parts of its template that take settings. Write
  `{{ style_element('root', 'its classes') }}` after that element's tag name —
  `<div{{ style_element('root', 'thallo-block thallo-block-hero') }}>` — for every target the type
  declares: the button's `control`, the feature block's `marker`, the tabs block's `bar` and `tab`.
  It writes the classes, the custom sizes and the **Advanced** attributes together. A copy made
  before it existed uses `class="…{{ style_classes('root') }}"{{ style_attrs('root') }}`, which still
  renders but ignores custom padding, margin, width, content width, gaps, corner radius and
  minimum height; saving it in the theme editor lists the elements to change.
- **Slots.** Put `{{ slot_attrs('field') }}` on the element that wraps a `blocks()` call, once per
  `blocks` field, so the builder knows where a dragged block may land. Render that wrapper even
  when the list is empty; `is_canvas()` tells you when you are on the stage.
- **Editable text.** `{{ data.title|editable_text('title') }}` is what makes text editable in
  place. Plain `{{ data.title }}` renders and cannot be edited.
- **No inline style.** A template writes no `style=` attribute and no `<style>` element.
- **Leave the block wrapper alone.** The engine marks blocks with `data-thallo-block` on the
  canvas; the editor finds them by that, never by your classes, which is why the classes are
  yours to change.
- **A template for every block the site uses.** Thallo's own blocks fall back to the default theme's
  templates, and a pack's to the pack's. A block type that someone made has only the template you give
  it, `templates/blocks/<type>.twig`. Without one, visitors get nothing in its place, the stage shows a
  box that says the theme cannot show the block, and choosing your theme asks first, with a list of the
  places that use it.
- **Behaviour is the pack's.** Keep `{{ runtime_script() }}` in a copied `layout.twig`: the
  carousel, tabs, navigation, colour mode and forms all run from it, so a theme needs no JavaScript
  of its own.
- **Ken Burns.** Where a block sets a picture drifting, the picture stays the direct child of the
  element that carries the frame's target, and you set no `transform` of your own on it. An `<img>`
  in a `<picture>` counts: the `<picture>` is the direct child, and the `<img>` is what moves.
- **The container.** If you restyle `.thallo-block-container`, keep `display: flex` and
  `flex-direction: column` on its inner element, keep its `gap`, and keep the rule that clears the
  vertical margin of its children. Without them a container's children touch.

## Edit templates from the admin

**Site › Theme editor** edits the same templates without a deploy. It needs the **Manage
templates** permission.

The switcher at the top left chooses which theme you are editing, and the button beside it
duplicates that theme into a new `themes/{name}` folder — the same copy the command makes. If the
name you give is already in use, the dialog says where, and makes the copy only once you tick **Make it
live on: …**. On an install with workspaces, the button is there only for somebody who
[may change the themes](../concepts/08-workspaces.md#who-may-change-the-themes). The
list below groups the theme's files by folder, each badged with where it comes from: `db`,
`theme`, `package` or `default`.

Open a file and press **Save**: the edit is live at once, as a database override that shadows the
file and never changes it. The badge turns `db`, **History** lists every version and who saved
it, and **Delete override** drops back to the file on disk. `custom.css` is pinned at the top
under **Site**; it loads after everything else on every page, which makes it the last word in the
cascade. `theme.json`, the theme's `assets/`, `blocks/html.twig` and `blocks/shortcode.twig` are
read-only.

A saved template is checked against the template policy, and a refusal is reported line by line —
which is the one difference from editing on disk, where nothing checks your work until you
[check the theme](#check-the-theme).

## Bring blocks and starter pages

A theme can bring block types of its own and whole starter pages. When the theme goes live, its
blocks are offered under **Add block** and listed under **Settings › Block types**, and its pages join
the **Templates** library. This is how a block you made on one site reaches another: the theme carries
it.

Each one is a JSON file of its own, and a block type also needs a template:

```text
themes/my-theme/
  blocks/myshop_offer.json             a block type
  templates/blocks/myshop_offer.twig   how it looks
  pages/home.json                      a starter page
  assets/img/offer.jpg                 a picture the page uses
```

The file's name is the block's slug or the page's name, so the file has no `slug`. Every file starts
with `"format": 1`, and a key Thallo does not know is a problem, so the check finds a typing error. Both
folders are optional.

### A block type

In `blocks/myshop_offer.json`:

```json
{
  "format": 1,
  "label": "Offer",
  "icon": "i-lucide-tag",
  "category": "Content",
  "description": "A picture, a headline and a link.",
  "fields": [
    { "name": "headline", "type": "string", "label": "Headline", "required": true, "default": "This week only" },
    { "name": "picture", "type": "asset", "label": "Picture" },
    { "name": "url", "type": "string", "label": "Link" }
  ],
  "style_capabilities": ["spacing", "colors", "radius"]
}
```

In `templates/blocks/myshop_offer.twig`:

```twig
{% set picture = data.picture ? media(data.picture) : null %}
{% set href = data.url|default('')|safe_url %}
<a{{ style_element('root', 'thallo-block myshop-offer') }} href="{{ href ?: '#' }}">
  {% if picture %}<img class="myshop-offer__picture" src="{{ picture }}" alt="">{% endif %}
  <strong class="myshop-offer__headline">{{ data.headline|editable_text('headline') }}</strong>
</a>
```

`label` and `fields` are required. `icon`, `category` and `description` are as for a block type made
in the admin. A field takes these keys:

| Key | What it is |
|---|---|
| `name` | Lower-case letters, digits and underscores, starting with a letter. Required. |
| `type` | One of [the field types](../concepts/01-content-model.md#the-field-types). Required. |
| `label`, `help` | The field's name in the editor, and a line of help under it. |
| `required` | `true` keeps a page from being published while the field is empty. |
| `default` | See below. |
| `enum`, `enum_labels` | An `enum`'s values, and the names the editor shows for them. |
| `format` | For `text`, `plain` or `rich`. For `string`, `icon`, `brand-icon` or `color`, which give it a picker. |
| `multiple`, `max_items` | A `reference` or an `asset` that holds a list, and how long it may be. |
| `reference_type` | The content type a `reference` points to. |
| `block_types`, `enforce_block_types` | For `blocks`, the blocks the editor offers inside, and `true` to refuse any other. |
| `pattern` | A regular expression a `string` or `text` must match. |
| `min`, `max` | The bounds of a `number`. |
| `domain` | The style vocabulary a `token` draws from, such as `color`. |
| `localized`, `filterable`, `filter_type`, `reference_slug_field`, `group`, `settings` | As in the schema of a field of a block type made in the admin. |
| `options_source` | Choices a `string` takes from the site, as in [search sources](../reference/09-search-sources.md). |

**Style settings.** `style_capabilities` lists the
[setting groups](../reference/05-style-settings.md#which-settings-a-block-offers) the block offers,
by their names: `radius` is **Corners**. With `style_capabilities` alone, as here, every setting lands on
one element, `root`, as for a block made in the admin: write
[`style_element('root', …)`](14-make-a-block-type.md#the-style-helper) after its tag name. One element
takes neither `alignment` nor `layout`, which need targets of their own: declare them in
`style_targets`, as that reference shows. `starter_content` is what a new block starts with, by field
name, and `flags` takes one key, `renders_children_inline`. The template keeps
[the hooks](#the-hooks-a-template-must-keep) like any other, and the check refuses a block whose
template is missing or leaves out a style setting the file declares.

**A default** belongs to a required field that holds one plain value: `string`, `text` with
`"format": "plain"`, `number`, `boolean`, `datetime` and `enum`, without `"multiple": true`. A
`datetime` default is a date, such as `2027-01-01`, not `tomorrow`. A new block leaves the field empty
and shows the default. Where a block has no value, the page shows the default, publishing accepts it,
and the API sends it. It is never written into the content, so a later version can change it. An
`enum` without a default takes its first value.

### A starter page

In `pages/home.json`:

```json
{
  "format": 1,
  "label": "Shop home",
  "description": "A heading and this week's offer.",
  "preview": "img/offer.jpg",
  "placeholders": [
    { "at": [1, "data", "url"], "kind": "link", "label": "Where the offer leads" }
  ],
  "blocks": [
    { "type": "heading", "data": { "text": "Welcome to the shop", "level": "h1" }, "settings": {} },
    {
      "type": "myshop_offer",
      "data": {
        "headline": "This week only",
        "picture": { "theme_asset": "img/offer.jpg", "alt": "A basket of oranges" },
        "url": "#"
      },
      "settings": {}
    }
  ]
}
```

`label` and `blocks` are required. Each block is `type`, `data` and `settings`, all three required
(write `{}` for an empty one), nested as the editor nests them, and **without ids**: the editor gives every block a new one when the page is
inserted.

- **A picture** is `{"theme_asset": "img/offer.jpg", "alt": "…"}`, wherever a media id would be. The
  file is in `assets/`. When the page is inserted, the site copies it into its media library, once,
  and the `alt` becomes its alt text there. A template that writes `alt=""`, as above, does not use it.
- **No ids of your site.** A media id, an entry id or a style class id means nothing on another site.
  The check refuses any value in a reference field, in a picture field other than a packed picture
  (`theme_asset` and `alt`), and in a field whose options are the site's products, categories, menus,
  forms or tags. In a block's settings it refuses style classes and a typeface you uploaded. This holds
  for blocks inside blocks at any depth, in a page, in a block's starter content and in a default.
  A block's starter content takes no picture at all, packed or not: only a page's insert copies one in.
  Everything else is your text and is never refused for its form: a date, a discount code, an
  address on another website, or free JSON.
- **`preview`** is a picture in `assets/` for the page's card in the library.
- **`placeholders`** are what the site has to fill in. `at` is the way to the value in `blocks`: the
  block's place in the list, `"data"`, the field, and further down for a block inside another one, as
  `[2, "data", "inner", 0, "data", "image"]`. `kind` is `link`, `image`, `file`, `product`,
  `category`, `reference` or `font`. `label` is what the editor lists under **To fill in**.
- **`needs`** names the extensions the page needs, by their ids. A page that uses one of an
  extension's blocks must name it: a page with a [Commerce block](../reference/04-block-library.md#commerce),
  such as `product-grid`, has `"needs": ["thallo.commerce"]`. The library offers the page only while
  they are on, and offers it as soon as they are switched on, with no new upload. Each page names its
  own: `theme.json` has no `needs`, so a theme whose shop page needs Commerce still gives a site
  without Commerce its other pages. The upload review lists what each page needs, and whether it is on
  there.

  Your own site cannot tell you that `needs` is missing while Commerce is on there: the block is
  known, so the page passes. On a site with Commerce off, the same page refuses the whole zip. An id
  Thallo does not know, a typing error say, only gets a notice, and the page is never offered.
  [Download the theme from Thallo](#package-the-theme-as-a-zip) and it writes `needs` for you.
- **`category`** and **`description`** are shown in the library, as for Thallo's own pages.

Inserting a page is a copy: [insert a whole page](04-sections-and-pages.md#insert-a-whole-page) shows
what the site owner sees. A later version of the theme never changes a page made from it.

### Give every block a prefix

A slug that belongs to Thallo or to a pack the site has installed is refused, even when the pack is
off. Name your blocks with a prefix of your own, as in `myshop_offer`: a slug without one gets a
notice from the check, because another theme or a later pack may want the same name.

Two themes may bring the same block and share it, as long as each definition can become the other by
the rules below. A block the site made itself is shared only when its fields and style settings are
the same as the theme's. Anything else is refused, and the message names the block and the first
difference.

### Change a block in a later version

When a site installs a new version of your theme, each block is compared with what the site has now,
including what its owner changed:

| You change | On the site |
|---|---|
| A new optional field | Added at the end. |
| A new required field with a `default` | Added. Blocks already on pages show the default. |
| A new required field without one | Refused. |
| A new option, a required field that becomes optional, a wider limit, more blocks allowed inside | Applied. |
| An optional field that becomes required | Applied with a `default`, refused without. |
| A changed `default` | Applied, unless the site changed it. |
| A `default` you removed | The site keeps the old one, because its blocks rely on it. |
| A field you removed | The site keeps the field and what is in it, and it is no longer required. Your template no longer shows it. |
| Another type, an option removed, a narrower limit or pattern, one value instead of several, another kind of reference | Refused: what is stored may not fit. |
| Label, icon, category, description, a field's label, starter content, style settings | Applied, except where the site changed them. |

A refusal names the block and the field, and gives two ways on. Yours: keep the old field and add a
new one. The site owner's: change or delete the field with a block migration under
**Settings › Block types**, and install the version again. Going back to an older version never takes
anything away: fields and what was entered in them stay, and show again with the newer version.

**Never rename a field.** Thallo cannot tell a renamed field from one that was removed and another
that was added. The old field stays on every site with what was entered in it, and your template no
longer shows it. If the new one is required without a default, the version is refused. Add a new
field instead, and leave the old one in the file.

### When the theme goes live

Blocks belong to a workspace, and a theme can be live in several. Each workspace gets the theme's
blocks when the theme goes live there. Choosing the theme on the Appearance page, installing it, and
replacing it are all or nothing: if one workspace has a clash, nothing changes in any of them.

A theme can also go live without anyone choosing it: through `RENDER_THEME`, a deploy that changes
its folder, or a workspace that is new or active again. Its blocks follow on their own. Provision,
the scheduled task `theme_blocks` (every five minutes) and opening Settings › Block types each add
what is missing. To do it now, and see what changes first:

```bash
$ php glueful render:theme:blocks my-shop --dry-run
$ php glueful render:theme:blocks my-shop
```

The repair never brings back a block the site deleted, unless you add `--restore-deleted`, and never
changes a field that a block migration renamed or removed. While a migration of one of its blocks
runs or has failed, it waits. When one of its blocks clashes with a block the site made, it changes
nothing and says so: the admin shows a warning on every page to whoever manages content or templates,
and the doctor names it, until you change or delete that block, or choose another theme.

If you copied the theme onto a live site, an error in a block or starter page file leaves those
additions out. The theme keeps serving existing pages. Look for the warning on its Appearance card or
run `php glueful thallo:doctor`.

### Limits

- 100 block files and 50 page files, each up to 256 KiB, and up to 500 blocks in a page, nested five
  deep at most. A site can
  [set lower limits](../reference/02-configuration.md#what-an-uploaded-theme-may-be).
- A Thallo from before 1.0.0-beta.123 refuses a zip with either folder, and calls the files "not part
  of a theme". A file with a `format` above 1 is refused as made for a newer Thallo.
- With several servers, deploy `themes/` to all of them before you make a new version live, as for
  any theme.
- A renamed field is not recognised as a rename, as above.

## Check the theme

```bash
$ php glueful render:theme:check my-theme
```

It lists every problem as file, line and message, and exits 1 when there is one. Give it a zip
instead of a name, `php glueful render:theme:check my-theme.zip`, to check a theme that is not on the
site yet. It installs nothing.

A theme in a zip is held to more than a folder you copied to the server: **any** problem, in any of
these lists, keeps it from being installed. Notices do not: a block without a prefix, a page that
cannot be checked in full because it needs an extension that is off, or a template that draws a block the
theme does not bring. Problems come in these lists:

- **Stops the site using this theme**: a missing `templates/`, and what is wrong in its `theme.json`
  and its stylesheets. Such a theme has no card, and look here when the site has dropped the one you
  chose. While the page cache is off, a problem in the CSS does not cost a theme its card, so it is
  listed apart, as what will stop the site once the cache is on.
- **Could not be checked**: stylesheets the command may not read. If the web server may not read them
  either, the site uses the theme without them.
- **Template rules**: what the template policy refuses, by the same rules as a template saved in the
  admin, and templates that need one another in a way that cannot work: one that names a template
  that is not there, and a circle that never ends. These do not take a theme you copied to the
  server off the Appearance page.

**CSS to look at** holds warnings, not problems. Each is an `!important` that beats a block's
settings like the ones [the build refuses](#ship-your-own-css), written in a way the build does not
notice: before a nested rule, as `! important`, after a brace or `/*` in a string, in a last rule with
no closing brace, or with an escape in the name. The site uses the theme as it is, but what you set
on the Style tab for that property does nothing in those blocks.

A template that includes itself inside an `if` or a `for` is an ordinary way to draw a tree, so it is
only mentioned. So is a template that is a link to a file elsewhere on the server: it works, and an
upload refuses links. A linked folder works too, but what is in it is not checked.

A template may have at most 512 KB, at most 500 tags inside each other or steps in one expression, and
no name of more than 500 characters, and all of a theme's templates together at most 5 MB. One with
far more in its tags than any real template is over a limit too. A template over a limit is listed and not read
further, and the Theme editor does not save one. A theme you copied to the server goes on being drawn.

A templates folder the command cannot open is a problem, because nothing in it was checked. The site
keeps running and draws the default theme's templates in place of those it cannot open.

The command also lists what it finds that runs in your visitors' browsers: script files, `<script>`
tags other than `runtime_script()`, inline event handlers, `javascript:` links, a page refresh to
`javascript:` or `data:`, and `data:` documents in frames, in templates and in SVG files. It says so
when it cannot tell, such as a link a template may join from parts, or a file it could not read to
its end. It lists up to 50 for one file. That list is a help when you are handed somebody else's
theme, not a guarantee. `blocks/html.twig` and `blocks/shortcode.twig` are never checked, because the
policy does not allow what they do.

## Package the theme as a zip

A zip is how you hand a theme to somebody who installs it
[on the Appearance page](01-appearance.md#upload-a-theme) or in a terminal.

The easiest way is to let Thallo make it: **Site › Appearance**, the three dots on the theme's card,
**Download…**. It leaves out what may not be in it, and says whether another site would refuse it.
For the theme your site uses, **Blocks and pages** writes the blocks and pages you made in the admin
into the zip as `blocks/` and `pages/` files, with the templates the site draws them with
([how](01-appearance.md#with-your-own-blocks-and-pages)). If a page's content type has more than one
blocks field, only the first goes into the page file. Thallo writes `needs` for a page that uses an
extension's block.

To make it yourself, zip the theme's folder, or what is in it. One folder around the theme is fine, and
its name does not matter. With anything beside that folder, the zip is refused. It may hold:

| Where | What |
|---|---|
| The top | `theme.json`, which must be there and may have 1 MB at most. The screenshot, as `.png`, `.jpg`, `.jpeg` or `.webp`. Documentation: `.md` and `.txt` files, and files named `LICENSE`, `LICENCE`, `COPYING`, `NOTICE` or `OFL`. |
| `templates/` | `.twig` files and nothing else. |
| `blocks/` | One JSON file per block, up to 100 files by default. |
| `pages/` | One JSON file per starter page, up to 50 files by default. |
| `assets/` | `.css`, `.js`, `.mjs`, `.json`, `.map`, `.svg`, `.png`, `.jpg`, `.jpeg`, `.gif`, `.webp`, `.avif`, `.ico`, `.woff`, `.woff2`, `.ttf`, `.otf`, and the same documentation. |

The upload review and `php glueful render:theme:check` list the blocks and starter pages by name,
and the raw HTML and shortcode blocks a page holds. What goes in `blocks/` and `pages/` is in
[bring blocks and starter pages](#bring-blocks-and-starter-pages). Fix every problem the check reports
before you hand the zip on.

A theme may have CSS only: without a `templates/` folder every page uses the default theme's templates.
Its `theme.json` still needs its [required keys](#what-themejson-declares).

**Refused**, with the name of the file:

- Any other file, such as `package.json`, a `.scss` source, a video, or anything with a PHP ending.
  Keep your build tools outside the theme's folder.
- A name with a space, an accent or a sign other than a dot, a hyphen or an underscore. Two names that
  differ only in capitals.
- A path of more than 200 characters or 12 folders.
- A link, and a file protected with a password.

**Left out**, and the theme is installed without them:

- Hidden files, and what macOS and Windows add by themselves: `__MACOSX`, `.DS_Store`, `Thumbs.db`,
  `desktop.ini`.
- `blocks/html.twig` and `blocks/shortcode.twig`. Every site uses the default theme's.

The zip may have 20 MB, its files 50 MB once unpacked, and there may be 2,000 of them. A site can
[set other limits](../reference/02-configuration.md#what-an-uploaded-theme-may-be), and its server may
take less. The templates have [limits of their own](#check-the-theme), and the stylesheets that
`theme.json` lists may have 8 MB together. A check that has not ended after about 20 seconds refuses
the theme too.

`name` in `theme.json` is the folder name the site suggests. Whoever installs the theme can change it,
and their site then writes the new name into its own copy. Set `title`, `version` and `author`: they
are what that person sees before they decide.

Check the zip before you send it:

```bash
$ php glueful render:theme:check my-theme.zip
```

## Install a theme in a terminal

Use this where the server does not let the site write to `themes/`, or where the zip is larger than
the server takes as an upload:

```bash
$ php glueful render:theme:install my-theme.zip
```

It shows what the Appearance page shows, and then asks whether you trust where the theme came from.
`--name=another-name` installs it under another name. Where the name is in use the theme would be live
at once, so the command stops, unless you add `--live`. In a script, where nobody can answer, add
`--yes`. The theme is then on the Appearance page, and you
[make it live](#make-the-theme-live) there.

An installed theme is kept in `themes/.installed/`, not in `themes/{name}/`. Do not change files in
there. To change its templates, use the Theme editor. To change its other files, duplicate it: the copy
is an ordinary folder, `themes/{name}/`.

## Replace, restore and delete in a terminal

These do what the menu on a theme's card does
[on the Appearance page](01-appearance.md#replace-a-theme-with-a-newer-version):

```bash
$ php glueful render:theme:replace my-theme my-theme-2.zip
$ php glueful render:theme:restore my-theme
$ php glueful render:theme:delete my-theme
```

Each shows what will change and asks before it does anything. Where the theme is live, `replace` and
`restore` change what visitors see at once, so they stop unless you add `--live`. `--yes` answers the
question for a script, which has nobody to ask, and does not stand in for `--live`. Where the other version
does not show a block that visitors see now, both print every place that uses it and ask about that
separately; a script needs `--hide-blocks`. `replace` ends with
the command that takes you back. Ctrl-C at the question leaves everything as it was. `delete` has no
`--live`: a theme that is in use is not deleted.

Over the API, a key that belongs to one workspace cannot make a change that takes content from visitors of
another: it cannot read what they would lose, so there is nothing it could confirm. Use a key that belongs to
no workspace, the admin, or one of these commands.

Replacing a theme you copied to `themes/{name}/` leaves that folder as it is, and the site no longer uses
it. To work on the files there again, go back with `restore`.

## Check it worked

1. Open the site and reload. Your changed template renders, wearing your CSS.
2. Open **Site › Appearance** and confirm your theme's card is badged **Live**.
3. Run `php glueful thallo:doctor`. It reports whether the theme maps the vocabulary and whether
   the compiled style artifact is published.

Next: [make your own block type](14-make-a-block-type.md), which adds a template of its own to
the theme you just made.
