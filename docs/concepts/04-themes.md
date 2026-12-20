---
title: "Themes"
slug: themes
section: concepts
order: 4
summary: "What a theme is, what it controls, and what it leaves to the site's settings."
---

A theme is what the public site looks like. It holds the Twig templates that turn published
entries and their blocks into HTML, and the CSS those templates paint with. It holds no content,
so changing a site's theme changes every page's look and rewrites nothing.

Thallo ships one theme, named `default`. It comes with the `glueful/thallo-render` pack, styles
every block that ships, and is what a new install serves.

## A theme is a folder

```text
themes/my-theme/
  theme.json
  screenshot.jpg
  templates/
  assets/
  blocks/       optional: block types the theme brings
  pages/        optional: starter pages
```

`theme.json` is the manifest. Two of its keys are required: `vocabulary`, which maps every name
of the style vocabulary — the `spacing`, `width`, `radius`, `color`, `shadow` and
`typography.size` scales the Design view offers — to a CSS value, and `stylesheets`, which lists
the theme's CSS files in load order. A theme missing a vocabulary name, or listing a stylesheet
that is not there, fails to load, cannot be switched to, and is reported by
`php glueful thallo:doctor`. The rest of `theme.json` is optional and describes the theme's card
in the admin: `title`, `description`, `author`, `tags`, `screenshot` and `colors`. A wrong value
there is left off the card rather than treated as an error.

A theme may also bring block types, in `blocks/`, and whole starter pages, in `pages/`. When it goes
live, the site offers its blocks and lists its pages in the Templates library. That is how a block made on
one site reaches another: [bring blocks and starter pages](../guides/13-make-a-theme.md#bring-blocks-and-starter-pages).

A site's own themes live in `themes/` at the root of the project. They get there in three ways:

- **You copy a folder there**, with your deploy for example. It is `themes/{name}/`, and you change its
  files whenever you like.
- **You duplicate a theme**, in the Theme editor or in a terminal. The copy is a `themes/{name}/`
  folder too.
- **You install a zip**, [on the Appearance page](../guides/01-appearance.md#upload-a-theme) or
  [in a terminal](../guides/13-make-a-theme.md#install-a-theme-in-a-terminal). The theme is kept in
  `themes/.installed/`, where you change nothing. You choose it, and edit its templates in the Theme
  editor, like any other theme.

**One name, one theme.** When you [replace](../guides/01-appearance.md#replace-a-theme-with-a-newer-version)
a theme that you copied there, the new version is an installed one. The site uses that, and
your folder `themes/{name}/` stays on the server without being used. What you change in it shows nowhere
until you go back with **Restore previous**.

**To remove a theme**, of whichever kind, [delete it](../guides/01-appearance.md#delete-a-theme) on the
Appearance page or with `php glueful render:theme:delete`. If a deploy brings the folder, take it out of
your project as well, or it comes back.

The default theme lives inside the pack; you never edit it, and you never need to copy all of it — see
[make your own theme](../guides/13-make-a-theme.md).

A theme can run code in your visitors' browsers, so install one only if you trust where it came from:
[what a theme can do](../operations/06-security.md#what-a-theme-can-do).

## Which template renders which page

Every URL the site serves picks one template out of `templates/`.

| The page | The template |
|---|---|
| The homepage, `/` | `index.twig` |
| An entry, `/{type}/{slug}` | `entry/{type}.twig`, else `entry.twig` |
| A type's listing, `/{type}` | `listing/{type}.twig`, else `listing.twig` |
| A term's archive, `/{type}/{field}/{term}` | `archive/{type}.twig`, else `archive.twig` |
| A field's term index, `/{type}/terms/{field}` | `terms/{type}.twig`, else `terms.twig` |
| Nothing found | `404.twig` |
| A removed URL, or a failed render | `error.twig` |

The pattern in the middle four rows is the whole hierarchy: **a template named after a content
type wins over the general one.** Add `entry/recipe.twig` and every recipe renders through it;
every other type keeps using `entry.twig`. Entry templates are also handed the content type's
slug as `type`, so a template that needs to know its type does not have to be named after one.

The default theme ships one of these: `entry/post.twig`. A post shows its categories, title,
date and excerpt above the cover and the body, then the three newest other posts and a link to
**All posts**. The category and **All posts** links appear only when posts are a listed type
(**Settings › General**), so a post never links to a listing or archive page that doesn't exist.
Every other type still uses `entry.twig`.

**A layout comes first.** When a content type has a [layout](../guides/20-layouts.md), its
entries render through `layouts/entry.twig` — the frame around the layout's blocks — whatever
`entry/{type}.twig` the theme ships, until the layout is removed. An entry can opt out on its
**Page** tab; the homepage never uses a layout. The frame is a template like any other: a theme
may ship its own, and one that does not gets the default theme's.

`layout.twig` is the shell every page template extends: the `<head>`, the header and footer, and
the `{% block content %}` the page template fills.

**Fallback is per file.** When the active theme has no copy of a template, the default theme's
copy renders instead. A theme ships only the files it changes.

## Regions and blocks

Two parts of the page are not the page template's: the **header** and the **footer**. They are
regions — chrome rendered around every page, edited under **Site › Header & footer**. A template
asks for a region's saved blocks, its settings and its style classes, and falls back to its own
hardcoded header or footer when nothing is bound. A page can hide either one. See
[edit the header and footer](../guides/02-header-and-footer.md).

Everything between them is blocks. Each block type has one template at
`templates/blocks/<slug>.twig`, which receives that block's fields as `data`. A theme overrides a
block by shipping its own copy of that file. See
[blocks and block types](02-blocks.md#one-template-per-block-type).

## What the owner changes without touching the theme

**Site › Appearance** re-skins the active theme. It changes the theme's design tokens and never a
template, so it works on any theme that reads them.

- **Theme colors.** **Accent** is one of seventeen colour families, or the site's own brand
  colour as a hex. **Neutral** — the backgrounds, text and borders — is one of `slate`, `gray`,
  `zinc`, `neutral` and `stone`; a whole grey scale cannot be derived from a single colour, so a
  hex is not offered here. The defaults are `blue` and `slate`.
- **Design.** **Corners** (`round`, `soft` or `sharp`), **Typefaces** and **Page ground**
  (`plain` or `tinted`). **Typefaces** offers nine choices: the theme's own face, seven pairings
  (five of them built from fonts the visitor already has; Editorial and Slab still use the
  theme's face for the text), and **Custom**, which picks a Text and a Headings family from the
  site's font library.
- **Typefaces card.** The font library itself: the seven built-ins and the families you add from
  `.woff2` files. Any block or style class can then set its own **Typeface** from it, over whatever
  the theme and Appearance chose.
- **Logos & site icon.** The site logo, a dark-scheme variant, and the favicon.

Each choice is emitted as a small `:root` override plus its dark-mode counterpart, after the
theme's own CSS. The defaults emit nothing at all, so a site that changes none of this serves the
theme exactly as written. The page shows your homepage wearing the pending settings at three
device widths; nothing reaches the site until you press **Save**. See
[set your colours, fonts and logo](../guides/01-appearance.md).

Last in the cascade is `custom.css`, edited under **Site › Theme editor**. It loads after
everything else, which makes it the final override.

## Light and dark mode

A visitor chooses light, dark or system. The choice is stored in the browser, under
`thallo.colorMode`, and a small script in the `<head>` stamps `data-theme="light"` or
`data-theme="dark"` on `<html>` before the CSS loads. The rendered HTML carries no mode of its
own, so one cached page serves every visitor.

Dark mode is a token re-map and nothing more: the theme's CSS declares its light values under
`:root` and its dark values under `html[data-theme="dark"]`, and every block paints from those
variables. No block needs a dark rule.

Put the **Color mode** block in the header to give visitors the switch. To turn the whole thing
off, set `THALLO_COLOR_MODE_ENABLED=false` in `.env`: the script and the block stop rendering,
and the site serves its light tokens to everyone.

## Choosing the theme

**Site › Appearance** lists every theme as a card — the default first, then each of the site's own
that loads. Pick one and press **Save**; the next page view uses it.

A folder becomes a card only when it holds `templates/` and a `theme.json` whose vocabulary is
complete and whose `settings` are valid. Its stylesheets must exist and, while the page cache is
on, hold nothing the build refuses. A folder that fails any of that is not offered, which is how a
half-finished theme stays off the live site; `php glueful render:theme:check <name>` says what is
wrong with it.

`RENDER_THEME` in `.env` names the theme to use when nothing has been chosen in the admin. The
saved choice wins over it, and both fall back to `default`.

A site can be set to a name that has no theme: `RENDER_THEME` may hold any name, and the chosen theme
may have been removed from the server. A theme that then gets that name is live at once, so installing
or duplicating one says so first and asks.

Next: [make your own theme](../guides/13-make-a-theme.md), which starts from the default one.
