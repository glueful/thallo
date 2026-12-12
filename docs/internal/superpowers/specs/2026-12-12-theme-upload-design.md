# Theme upload and download — design

Status: draft for approval (2026-12-12).

## Why

A finished theme can only be installed by copying its folder to `themes/{name}/` on the server.
Everything after that (choosing it, previewing it, editing its templates) happens in the admin. A
site owner without shell or SFTP access cannot install a theme at all, and a theme author has no
way to hand one over that the buyer can use alone.

## What exists today

- **Site › Theme editor** already writes to `themes/`: Duplicate theme copies a whole theme there
  (`ThemeCloner`, `POST /v1/admin/render/themes`, behind `templates.manage`).
- `TemplateLinter` checks templates saved in the admin against a fixed allowlist. Templates on disk
  are never checked.
- `ThemeGallery` offers a card for each folder `RenderThemeValidator` accepts.
- `MarkdownZip` already unpacks an untrusted zip safely: it refuses paths that climb out, and
  counts the bytes it really reads. It only extracts Markdown.
- Themes on disk are shared by every workspace. Edits made in the Theme editor are database rows
  owned by one workspace, keyed by theme name, and they win over the file.

### Two problems found while reading the code

Both were reproduced with a script on 2026-12-12.

1. **A theme can have a card and still break the site.** The validator checks the vocabulary and
   that the stylesheets exist. It does not check the `settings` block, or the CSS rules the
   stylesheet build enforces. A theme with an unknown `settings` key, or with `!important` on a
   managed property, gets a card; choosing it then throws `ThemeConfigError` on the live site.
2. **Swapping a theme's folder can keep serving the old templates.** Twig recompiles a template
   only when its file is newer than the compiled copy. A new file unpacked before the old one was
   last compiled looks older, so the old version keeps rendering. Going back to a previous version
   has the same problem, because its files are older by definition.

## Goals, non-goals, anti-goals

- **Goal:** an owner installs a theme from a zip in the admin, sees what is wrong with a bad one,
  and loses nothing if it fails.
- **Goal:** an owner downloads a theme, including their Theme editor changes, as a zip another
  Thallo site accepts.
- **Goal:** an installed theme can be replaced by a newer version, put back, and deleted.
- **Non-goal:** a marketplace, installing from a URL, licences, or automatic theme updates.
- **Non-goal:** editing a theme's CSS or `theme.json` in the admin.
- **Non-goal:** carrying content, Appearance settings or layouts in a theme.
- **Anti-goal:** an upload that takes the live site down.
- **Anti-goal:** a weaker rule for an uploaded template than for one saved in the Theme editor.

## Approaches considered

- **Store uploaded themes in the database.** Works where the disk is read-only and on several
  servers. But assets, fonts, stylesheets and screenshots are all read from a folder today, so
  most of the render pack would change. Rejected for now.
- **Unpack straight into `themes/{name}/`.** Least code, but a failure halfway leaves a broken
  theme, and a replacement breaks the live site while it unpacks. Rejected.
- **Chosen: unpack aside, check, then move into place.** The zip is unpacked into a holding folder
  inside `themes/`, checked completely, shown to the owner, and moved in by a rename. Every later
  step reads a normal theme folder, so nothing in rendering changes.

## What the owner sees

On **Site › Appearance**, Theme tab, above the cards:

```
Theme                                                  [ Upload theme ]
+-----------+  +-----------+
| Default   |  | Aurora    |  ...
|           |  | Live      |    Download
+-----------+  +-----------+    Replace / Restore previous / Delete
```

**Upload theme** takes a `.zip` and answers with a review before anything is installed:

```
Aurora 1.2.0 · by Studio North
[ screenshot ]
Folder name  [ aurora        ]
84 templates · 3 stylesheets · 2 fonts
! This theme runs JavaScript on your site (assets/menu.js).
                                     [ Cancel ]  [ Install ]
```

- A theme that fails its check shows every problem, as file, line and message, and no Install
  button. "Not a theme" and "too large" say so plainly.
- Installing does not make a theme live. The new card is offered like any other: choose it, see it
  in the preview, press **Save**.
- If the folder name is taken, the review says so and offers another name or **Replace**.
- When the server cannot write to `themes/`, the button is disabled, with the reason and the
  command that installs the zip from a terminal.

Each card's menu is a separate control beside the radio card, never nested in it, so the gallery's
arrow keys keep working.

## The zip

- It holds a theme folder's contents, either at the root or inside one wrapping folder. The
  wrapper, `__MACOSX` and hidden files are passed over.
- **Allowed:** `theme.json`, `templates/**/*.twig`, a root screenshot, root `.md` and `.txt` files,
  and under `assets/` the types the site already serves (CSS, JS, JSON, images, fonts, maps,
  text). Anything else refuses the zip and names the file. No PHP is ever written.
- **Refused outright:** a path that climbs out or is absolute, a symlink, an encrypted entry, two
  names that differ only by case, and a path segment outside `[A-Za-z0-9._-]`.
- **Limits:** 20 MB zipped, 50 MB unpacked (counted as read), 2,000 files. They live in
  `config/render.php`. The dialog shows the real upload limit, which PHP may set lower.

## The check

One service, `ThemeCheck`, reads a theme folder and returns every problem plus notices. It runs
the same code the site runs, so "passes" means "loads":

1. `theme.json`: name, vocabulary, the stylesheet list and the `settings` block.
2. The stylesheet build, with its CSS rules.
3. `TemplateLinter` on every template.
4. The compiled style settings for the theme's vocabulary.

**The two disk-only templates** (`blocks/html.twig`, `blocks/shortcode.twig`) can never pass the
linter by design. They are left out of an uploaded theme, the default theme's copies render in
their place, and the review says so. A normal copy of the default theme therefore installs.

**JavaScript is allowed, and announced.** The linter already lets a template hold a `<script>`, so
refusing `.js` files would look like protection without being any. The review names the script
files and templates with a `<script>` other than `runtime_script()`. The docs say it plainly:
install themes only from someone you trust.

`RenderThemeValidator` gains steps 1 and 2, which closes problem 1 for hand-copied themes too. The
result is cached against the files' modification times, because the validator runs on each request.
**If the theme that is live today would fail the stricter rule, the site already fails on it**, so
no working site changes.

## Installing

1. **Upload** unpacks into `themes/.incoming/{id}/`, checks it, and returns the review. The id
   belongs to the user who uploaded it and expires after an hour; expired ones are cleared by the
   next upload. Folders starting with a dot are never offered as themes.
2. **Install** takes the id and a folder name, under a lock. It runs the check again, writes the
   chosen name into `theme.json`, renames the folder into place, then sets every template's
   modification time to now. That last step closes problem 2, and has its own test.

The name follows the rule Duplicate uses and cannot be `default`. If old Theme editor changes are
still active under that name, the review says how many, because they would override the new theme.

## Replacing, putting back, deleting

- **Replace** passes the same upload and check. The current folder moves to
  `themes/.previous/{name}/` and the new one takes its place. If the second move fails, the first
  is undone. One previous version is kept.
- If the theme is live, the button reads **Replace live theme**: the site changes at once. The
  dialog suggests installing under another name first to preview it.
- Theme editor changes are kept and still win over the new files. The review lists those paths, so
  nobody wonders why an update changed nothing.
- **Restore previous** swaps the two folders, so it can itself be undone.
- **Delete** is refused while any workspace uses the theme, or while `RENDER_THEME` names it, and
  says which. The dialog offers Download first, because deleting is permanent. It also switches off
  the Theme editor changes for that name in every workspace, keeping their history.
- Replace and Restore clear the rendered pages of every workspace using the theme, and the shop's
  cache with them, through the existing `ThemeChanged` event.

## Downloading

**Download** gives `{name}-{version}.zip`, by default with the current workspace's Theme editor
changes written over the files. A checkbox downloads the files as they are on disk instead.

- The default theme can be downloaded, since most people edit it in place. Installing that zip
  asks for a new folder name, because `default` is taken.
- `custom.css` belongs to the site, not the theme, and is left out. The dialog says so.
- A download is checked first. If it would be refused elsewhere, the dialog says why and still
  lets the owner download it.

## Who can do this

- On a single site: `templates.manage`, as Duplicate requires today.
- With workspaces on: Upload, Replace, Restore and Delete also need `tenancy.access_any`, because
  one workspace would otherwise change another's site. Download needs only `templates.manage`.
- `RENDER_DB_TEMPLATES=false` removes these routes with the rest of the template API.
- Every install, replacement, restore and deletion is written to the audit log.

## From a terminal

`render:theme:install <zip> [--name=] [--replace]` and `render:theme:check <name|zip>` use the same
services. They serve hosts where the web user cannot write the code, and theme authors who want to
test before sharing. Run as the code owner, they need no change to folder permissions.

## Limits to document

- A theme is installed on the server that handled the upload. A site on several servers deploys
  themes with its code, as now.
- A deploy that replaces or mirrors the project folder removes uploaded themes. Download them into
  version control, or exclude `themes/` from the deploy.
- `themes/` joins the list of what to back up.

## Delivery

Each part has its own commits, tests, docs and changelog entry, and can ship alone.

1. **The check.** `ThemeCheck`, the stricter validator, and `render:theme:check`. A fix on its own.
2. **Upload, install and download**, in the admin and the terminal.
3. **Replace, restore and delete.**

Tests that must exist:

- A hostile zip of each refused kind writes nothing outside the holding folder, and leaves nothing.
- A copy of the default theme survives download, upload and choosing, and renders the same pages.
- The two reproduced problems: a bad `settings` key and a bad CSS rule lose their card, and a
  replaced theme renders its new templates when the old ones were compiled later.
- A failure between the two moves of a replacement leaves the old theme serving.
- A workspace manager without `tenancy.access_any` is refused; a theme used in another workspace
  cannot be deleted.

## Decisions to confirm

1. JavaScript in a theme is allowed with a warning, not refused.
2. With workspaces on, only someone with authority across workspaces can install or change themes.
3. Theme editor changes survive a replacement and keep winning over the new files.

## Left to the builder

Route names, the holding-folder cleanup details, the validator's cache, and whether `MarkdownZip`
and the theme reader share an unpacking helper.
