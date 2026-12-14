# Theme upload and download — design

Status: approved (2026-12-12). The architecture, the delivery order and every choice listed at the
end were approved after three reviews; *What the reviews changed* lists what they added.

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
- `MarkdownZip` already unpacks an untrusted zip safely. It only extracts Markdown.
- Themes on disk are shared by every workspace. Edits made in the Theme editor ("overrides" below)
  are database rows owned by one workspace, keyed by theme name, and they win over the file.
- `ActiveThemeSource` keeps a workspace's chosen theme name when the folder disappears, and serves
  `RENDER_THEME` until it returns.

### Problems found while reading the code

The first two were reproduced with a script on 2026-12-12; the others were read from the code.

1. **A theme can have a card and still break the site.** The validator does not check the
   `settings` block, or the CSS rules the stylesheet build enforces. Choosing such a theme throws
   `ThemeConfigError` on the live site.
2. **Swapping a theme's folder can keep serving the old templates.** Twig recompiles only when a
   file is newer than its compiled copy, and an older file put in its place is not.
3. **Creating a theme can make it live.** If a workspace's chosen theme is missing, anything that
   creates a folder with that name activates it. Duplicate can do this today.
4. **The linter does not follow dependencies.** It requires a constant `include` target, not an
   existing one, and it does not look at the template named in `block('x', 'other.twig')` at all.

## Goals, non-goals, anti-goals

- **Goal:** an owner installs a theme from a zip in the admin, sees what is wrong with a bad one,
  and loses nothing if it fails.
- **Goal:** an owner downloads a theme, including their overrides, as a zip another Thallo site
  accepts.
- **Goal:** an installed theme can be replaced by a newer version, put back, and deleted.
- **Non-goal:** a marketplace, installing from a URL, licences, or automatic theme updates.
- **Non-goal:** editing a theme's CSS or `theme.json` in the admin.
- **Non-goal:** carrying content, Appearance settings or layouts in a theme.
- **Anti-goal:** an upload that takes the live site down, or goes live without someone saying so.
- **Anti-goal:** a weaker rule for an uploaded template than for one saved in the Theme editor.

## Approaches considered

- **Store uploaded themes in the database.** Works on a read-only disk and on several servers, but
  assets, fonts, stylesheets and screenshots are all read from a folder. Rejected for now.
- **Swap `themes/{name}/` with two renames.** The first version of this design. Between the renames
  the folder does not exist: a request can see the gap, and a killed process leaves it. Rejected.
- **Swap a symlink.** Atomic, but an existing folder cannot be atomically turned into a link, PHP
  caches resolved link targets, and links are often refused on shared hosting. Rejected.
- **Chosen: immutable version folders and one small file that names the current one.** Replacing
  that file is a single atomic rename, so a reader sees the old answer or the new one.

## How an installed theme is stored

```
themes/
  aurora/                      a hand-copied theme: works exactly as today
  .installed/
    aurora.json                current version, previous version, revision, recently retired
    aurora/<version id>/       one complete theme; never changed once named by aurora.json
  .incoming-<user>/            what waits for a decision: unpacked uploads, copies, reviews
```

- **The record** (`aurora.json`) is written to a temporary file beside it, flushed, and renamed over
  the old one. That rename is the commit point of Install, Replace, Restore and Delete. It holds
  JSON, not PHP, so no opcode cache can serve an old copy.
- **Duplicate** still makes an ordinary folder, so its commit point is different: it copies into
  `.incoming-<user>/`, finishes `theme.json` there, and renames the folder to `themes/{name}/`.
- **Every user of the server has a waiting folder of their own**, private to them. The site and a
  deploy login may both write to `themes/`, through the owner, a group or an ACL, and whatever one of
  them makes first must never shut the other out. Nothing that waits is needed by the other. When a
  deploy hands the folder to somebody else (`chown -R`), the next one is used, and what waited is
  uploaded again.
- **One resolver turns a name into a folder**, and everything that builds a `themes/{name}` path
  today uses it: the locator, validator, gallery, cloner, template catalog, style compiler, both
  preview paths and the doctor. A record wins over a hand-copied folder of the same name.
- **A request or a queue job resolves a theme once** and uses that folder and revision to its end.
  The resolver is one shared service, so validating, locating, compiling and previewing all agree. It
  forgets when a theme operation takes the lock and when it commits. A worker starts afresh before
  every job, and the services it built for an earlier job follow: the shared locator re-reads the
  choice and the folder, so no job runs on the last one's theme and no job changes theme half way.
- **A reader holds a lease.** Resolving an installed version takes a shared file lock on that
  version's lease file, kept until the request or job ends. The system drops it if the process dies.
  Cleanup deletes a version only when it can lock its lease alone, so a job longer than an hour keeps
  its folder.
- A retired version is deleted an hour or more after it was retired, by a later theme operation,
  never by the operation that retired it. **Cleanup re-reads the record under the lock and never
  removes a version it names as current or previous**, whatever its retired list says. Restoring a
  version takes it off that list, so going back and forth any number of times is safe.
- **The record keeps every revision** each version on disk has been served under, so a page rendered
  before any number of Restores still gets its own files. An address naming a revision the record does
  not know answers 404, never another version's file. An address with no revision behaves as today.
- The site updater does not touch this folder: it replaces `vendor/` and what provision generates.

### A hand-copied folder once a record names it

- Replacing a hand-copied theme leaves its folder untouched, and the record names it as the previous
  version. Edits to it change nothing until it is restored; the card says so.
- **It is never cleaned up as a retired version.** After a second replacement it stays on disk,
  hidden, and the card still says so. Only Delete removes it, and the dialog names the folder.
- Restoring it makes it editable in place again, with modification times counting as they do today.
  Because it can change without a new revision, its files are always fingerprinted as well.
- When a Delete has finished, the record goes too. A deploy that brings the folder back brings back
  an ordinary hand-copied theme.

### The revision

Each install, replacement and restore gives the theme a new, unique revision, stored in the record.
Restoring an old version gets a new revision too; it never reuses its first one. The revision joins:

- the Twig cache folder and the in-process stylesheet memos, which are keyed by theme name today;
- the appearance fingerprint, so page, error and shop cache keys all change. A render that began
  before a replacement stores its page under the old key, where nobody looks for it;
- theme asset URLs, **in the path**: `/theme-assets/~{theme}/{revision}/…`, the layered stylesheet's
  included. A picture or font a stylesheet links with a relative `url()`, and a module a script
  imports, then come from the same version with no rewriting of the theme's files. The gallery
  screenshot is one file and keeps its query. An asset request naming the previous or a retired
  revision is served from that version while it is kept.

A hand-copied theme with no record has no revision: its keys and URLs stay exactly as they are.
Pages are also purged after each change in every workspace using the theme, as tidiness only.

### Locking and recovery

One PostgreSQL advisory lock covers theme changes, from the admin and the terminal alike:

- **Install, Duplicate, Replace, Restore and Delete** take it exclusively for the final checks and
  the commit. Unpacking and the first check happen before it.
- **Saving a theme choice** takes it around the whole settings save and checks the theme again
  inside, so a theme cannot be deleted or replaced between the check and the save, and a refusal
  leaves nothing half saved. **Saving, restoring or removing an override** takes it shared, so the override check below sees
  a settled set.
- It has a database connection of its own, and is held by a transaction on that connection. The
  settings save runs several transactions on the site's connection meanwhile, and the palette fence
  refuses to start inside someone else's, so it can never be the work's own transaction. A session
  lock would stay behind on a site whose connections are shared by a pooler such as PgBouncer, and
  then every template save would be refused. It is the outermost lock, taken
  before the palette, region and layout locks and never inside a transaction, and it joins the
  documented lock order. It waits at most ten seconds, then answers that another change is running.

**Everything decided under the lock is read again under the lock.** Taking it clears the resolver's
memory and PHP's file cache. The record, the destination's files, the workspaces using the theme and
their overrides are then read from disk and database, never from what the request learned before.

What a crash leaves behind:

| Killed | What visitors see | What the next operation does |
| --- | --- | --- |
| while unpacking or copying, Duplicate included | the old theme | deletes the unfinished folder |
| before the record is renamed | the old theme, with its previous version still restorable | deletes the unused version |
| after the record is renamed | the new theme | clears pages and retired versions |
| during a delete, before the record is marked | the theme, untouched | nothing |
| during a delete, after it is marked | the theme is gone | finishes the delete |

An ordinary failure (disk full, permission refused) takes the same path: nothing before the rename
changes the record, so the current **and** the previous version are still there.

### What "live" and "uses" mean

- A theme is **live** in a workspace when that workspace's pages render with it now: its own choice
  if that is valid, otherwise `RENDER_THEME`. Every live workspace is listed, including those that
  only follow `RENDER_THEME`.
- A workspace **names** a theme when its stored setting does, valid or not.
- Every operation works out the theme in effect in each workspace **before and after** itself. A
  workspace that chose Aurora and fell back because Aurora broke gets Aurora back the moment a valid
  version replaces it. It counts as going live: the dialog lists it, the confirmation covers it, and
  its override problems refuse the operation.
- Suspended and archived workspaces count for both, and are listed as such. The tenancy helper that
  visits each workspace skips them, so these lookups read across workspaces directly. A purged
  workspace has no settings left and does not count.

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
Install a new theme
Aurora 1.2.0 · by Studio North                        [ screenshot ]
Folder name  [ aurora        ]
84 templates · 3 stylesheets · 2 fonts

! A theme can run code in your visitors' browsers.
  This one does: assets/menu.js, templates/layout.twig line 44.
  [ ] I trust where this theme came from.
                                     [ Cancel ]  [ Install ]
```

- A theme that fails its check shows every problem, as file, line and message, and no Install
  button. "Not a theme" and "too large" say so plainly.
- **Installing and replacing are separate actions** with separate titles, buttons and API
  operations. Upload never offers to overwrite: a taken name asks for another one, and points to
  Replace on that theme's card.
- Installing does not make a theme live. The new card is offered like any other: choose it, see it
  in the preview, press **Save**.
- When the server cannot write to `themes/`, the button is disabled, with the reason and the
  command that installs the zip from a terminal.
- Each card's menu sits beside the radio card, never nested in it, so the gallery's arrow keys keep
  working.

### The trust warning

JavaScript is allowed: a template may already hold a `<script>`, so refusing `.js` files would
protect nobody. Instead:

- Every install and replacement shows the warning and needs the box ticked, scripts found or not.
  The review lists what it found: script files, `<script>` tags other than `runtime_script()`,
  inline event handlers, `javascript:` links, and SVG files holding scripts. The list is a help,
  not a guarantee, and the text says so.
- **The review never runs anything from the theme.** It shows text, and a screenshot re-checked as a
  PNG, JPEG or WebP. Files that wait have no URL, and an uploaded theme cannot be previewed
  before it is installed: the preview renders real pages, scripts included.

### Names already spoken for

A name is **reserved** when any workspace's stored setting or `RENDER_THEME` names it, even if no
such theme exists. Install and Duplicate refuse a reserved name and say who uses it, for example
"Aurora is the chosen theme of *Shop*, so installing it there would make it live at once". The owner
picks another name, or ticks a separate **Make it live on: Shop** confirmation.

Names are lower case, and reserved names, folders and records are compared without regard to case:
an old setting of `Aurora` must not match a new `aurora` on a disk that ignores case.

A name nobody has chosen may still have old overrides switched on in some workspace, left from a
theme that once had it. The review lists them by workspace, and they go through the override check
below.

## The zip

One class holds the archive rules, and both upload and download use it:

- A theme folder's contents, at the root or inside one wrapping folder. The wrapper, `__MACOSX`,
  hidden files, and what Windows and macOS add by themselves (`Thumbs.db`, `desktop.ini`, `Icon`) are
  passed over.
- **Allowed:** `theme.json`; `templates/**/*.twig`; a root screenshot; under `assets/`, the types the
  site already serves (CSS, JS, JSON, images, fonts, maps, text); and documentation at the root or
  under `assets/`: `.md`, `.txt`, and files named `LICENSE`, `LICENCE`, `COPYING`, `NOTICE` or
  `OFL`. Anything else refuses an upload and names the file. No PHP is ever written.
- **Refused in an upload:** a path that climbs out or is absolute, a symlink, an encrypted entry,
  two names that differ only by case, and a path segment outside `[A-Za-z0-9._-]`.
- **Left out of a download, and listed:** symlinks, which are never followed, and any file an upload
  would refuse.
- **Limits:** 20 MB zipped, 50 MB unpacked (counted as read), 2,000 files, 200 characters and 12
  folders for a path, and 20,000 entries of any kind, counted before the zip is opened. The first
  three live in `config/render.php`, and the entries are ten times the files. The dialog shows the real upload limit, which PHP may set lower.

**The two disk-only templates** (`blocks/html.twig`, `blocks/shortcode.twig`) can never pass the
linter by design. Both directions leave them out and say so, and the default theme's copies render
in their place.

## The check

One service, `ThemeCheck`, reads a theme folder and returns every problem plus notices. It runs the
same code the site runs:

1. `theme.json`: name, vocabulary, the stylesheet list and the `settings` block.
2. The stylesheet build with its CSS rules, and the compiled style settings.
   CSS that breaks the rules in a way they miss today is a warning in `render:theme:check` and costs
   no theme its card. CSS that only mentions a forbidden rule, in a comment or a quoted string, is
   accepted before uploads arrive. Stricter rules for uploads alone are a later decision.
3. `TemplateLinter` on every template.
4. **Template dependencies**, over the order the site really uses: the theme, then the active
   packs' templates, then the default theme.
   - In the theme, every target of `extends`, `include` and the two-argument `block()` must be
     constant and exist. An include marked `ignore missing` is optional.
   - A circle of `extends`, or of includes that always run, is refused. A template that includes
     itself inside an `if` or `for` is an ordinary way to draw a tree: it is allowed, with a notice.
   - The walk covers packs' and default templates too, since a theme file can break one of them. A
     target there that is not constant is skipped, and the two disk-only templates are not walked:
     the shortcode block picks its template by name, by design.

**On install the check runs twice:** for the review, then on the folder about to be committed, after
the chosen name has been written into `theme.json`.

**Against overrides.** Install, Duplicate, Replace and Restore also check the new files with each
workspace's active overrides for that name on top, because an override may include a partial the new
files do not have. A problem in a workspace where the theme is live, or is about to be, refuses the
operation and names the workspace and file. In any other workspace it is a warning.

**A template that belongs to a pack that is switched off is not missing.** Edits to shop templates stay
when Commerce is switched off, and nothing draws those pages then. What such a pack would supply gives
a notice that names the pack, here and in the check of the theme itself. It is a refusal only where
a page is drawn all the same: a template that is not one of the pack's own, and is not reached only
through those, that always needs one, such as an `index.twig` that includes a product card outside any
condition. That page fails while the pack is off.

**Activation checks them again.** Choosing a theme runs the same override check for that workspace,
and refuses the save until the problem is fixed, naming the files. That is where an earlier warning
is settled. It covers every way to change what a workspace serves through Thallo: the Appearance
page, the settings API behind it, and clearing the choice, which activates `RENDER_THEME`. It runs
only when the theme in effect would change, so a site with an old problem can still save its other
settings. Changing `RENDER_THEME` on the server is not checked, as today.

### A limit on nesting

An `if` or a `for` does not prove that recursion ends, so the renderer also enforces a limit. A
render that nests more than 128 templates, blocks and macros deep is stopped, and the log says which
templates were going round, for example `_tree.twig > _tree.twig > _tree.twig`. It fails the way any
template error does, instead of running the server out of memory. The limit applies to every
template, from a theme, a pack or the Theme editor. A prototype caught includes, branching includes,
macros, `block()` and `extends` circles, and drew a 40-level menu at a depth of 44.

`RenderThemeValidator` gains steps 1 and 2, which closes the first problem for hand-copied themes
too, cached against the files. With the page cache on, the default, a live theme that fails them
already errors on every page. With it off, a theme that links its own CSS never runs the stylesheet
build and works today, so step 2 then costs no theme its card; `render:theme:check` still reports it. If a workspace chose it, the site now falls back to `RENDER_THEME`, as for any
invalid choice, with a log line. If `RENDER_THEME` itself names it, the error stays loud, as today:
that is a setting on the server, and the doctor reports it. Steps 3 and 4 never apply to hand-copied
themes.

## What a confirmation is tied to

Every review gets its own token, and the server keeps what that review showed. A stored review is
never changed: looking again, in this tab or another, makes a new one, so a confirmation can only
approve what its own dialog showed. Install, Duplicate, Replace, Restore and Delete all take a token,
and a token works once, for its own action. It succeeds only if all of this is still true, checked
under the lock:

- the same user uploaded it, less than an hour ago;
- the unpacked files still match the fingerprint taken at review (path, size and hash of each);
- the action and the destination name are the ones reviewed, and for Duplicate the source theme too;
- the destination is as it was: still absent, or still at the same revision, and for a hand-copied
  folder still the same files;
- the same workspaces use the theme or would go live with it, and have the same active overrides.

Each is read afresh after the lock is taken, not remembered from earlier in the request.

Otherwise nothing changes and the dialog shows a fresh review with what is different, such as
"Aurora was replaced by someone else two minutes ago". Changing the folder name in the dialog asks
for a new review of that destination. Restore and Delete are tied to the same facts.

## Replacing, putting back, deleting

- **Replace** starts from a theme's card and goes through the same upload, check and warning. The
  version in use becomes the previous one; the one before that is retired. If the theme is live, the
  button reads **Replace live theme** and lists the workspaces that change at once. The dialog
  suggests installing under another name first to preview it.
- **Overrides are kept** through Replace and Restore, and still win over the files. The review lists
  each overridden file, by workspace.
- **Restore previous** swaps the two versions in one record write, so it can itself be undone. The
  previous version passes the same checks first.
- **Delete** is refused while any active workspace's setting or `RENDER_THEME` names the theme, and
  says which. A version a running job still reads is removed by a later operation; the record is gone either way, so a new theme may take the name at once and is never hidden or removed with the old one. A suspended or archived workspace does not refuse it, since nobody could release the
  name from there: the dialog warns that it would come back on `RENDER_THEME`. Deleting is permanent,
  so the dialog offers Download first. The record is first marked deleted (one is written for a
  hand-copied theme), which hides the theme and any hand-copied folder at once. Its overrides
  are then switched off in every workspace, keeping their history, and the files removed.
- `default` cannot be replaced or deleted.

## Downloading

**Download** gives `{name}-{version}.zip`, by default with the current workspace's overrides written
over the files. A checkbox downloads the files as they are on disk instead.

- The default theme can be downloaded, since most people edit it in place. Installing that zip asks
  for a new folder name, because `default` is taken.
- `custom.css` belongs to the site, not the theme, and is left out. The dialog says so.
- A download is checked first. If it would be refused elsewhere, the dialog says why and still lets
  the owner download it.

## Who can do this

- On a single site: `templates.manage`, as Duplicate requires today.
- With workspaces on: Upload, Install, Replace, Restore, Delete **and Duplicate** need both
  `templates.manage` and `tenancy.access_any`, because the files are shared. Duplicate needs only
  the first today, so this narrows it. Download needs only `templates.manage`.
- A single site does not ask for `tenancy.access_any`: administrators do not hold it there, and
  would lose Duplicate.
- The list of themes stays open to `content.manage`, as today: the Appearance page needs it.
- `RENDER_DB_TEMPLATES=false` removes these routes with the rest of the template API.
- Every install, replacement, restore and deletion is written to the audit log.

## From a terminal

The same services, for hosts where the web user cannot write the code, and for theme authors:

- `render:theme:check <name|zip>`
- `render:theme:install <zip> [--name=]`: refuses a name that exists, and a reserved one without
  `--live`. `render:theme:clone` follows the same rule.
- `render:theme:replace <name> <zip>`: refuses a name that does not exist.
- `render:theme:restore <name>` and `render:theme:delete <name>`

Each prints the review, warning included, and asks. An operation that changes a live site, a reserved
name included, needs `--live` and then lists the workspaces and asks. Without a terminal to ask in,
`--yes` is required as well.

## Limits to document

- A theme is installed on the server that handled the upload. A site on several servers deploys
  themes with its code, as now.
- A deploy that mirrors the project folder removes uploaded themes. Download them into version
  control, or exclude `themes/.installed/` from the deploy.
- `themes/`, including `.installed/`, joins the list of what to back up.
- To edit an installed theme's files, Duplicate it: copies are ordinary folders in `themes/{name}/`.

## Delivery

Each part has its own commits, tests, docs and changelog entry, and can ship alone.

1. **The check.** `ThemeCheck` with dependencies, the nesting limit, the stricter validator, and
   `render:theme:check` for a theme on disk.
2. **Upload, install and download**, in the admin and the terminal, with the resolver, version
   folders, revision, lock, reserved names, bound confirmation, and the **override check for Install,
   Duplicate and activation**. Duplicate moves to the new permission, lock and reserved names here.
3. **Replace, restore and delete**, reusing the override check.

### Tests that must exist

**Part 1**
- A bad `settings` key and a bad CSS rule lose their card.
- A missing include, a missing parent, a missing `block()` template, an `extends` circle and one that
  passes through a pack's template are each refused. A conditional self-include passes, and so does
  the shipped default theme, shortcode block included.
- A finite nested menu renders. A conditional self-include that never ends is stopped, for the theme
  file and for a Theme editor template alike, and the log names the template.

**Part 2**
- A hostile zip of each refused kind writes nothing outside the holding folder, and leaves nothing.
- The **shipped default theme**, with its font documentation and licence and a workspace's
  overrides, survives download, upload and choosing, and renders the same pages. A symlink added to
  a theme is in neither the zip nor its contents.
- Installing a name that a workspace's setting, or `RENDER_THEME`, refers to is refused for both, and
  the pages are unchanged. With the confirmation it goes live. Duplicate behaves the same. A name
  chosen only by a suspended workspace, or in another case, is reserved too.
- Installing over an old override that needs a partial the theme lacks is refused where the theme
  would go live, and a warning elsewhere. Choosing that theme later is refused, through the
  Appearance page's request and by clearing the choice, saves none of the other settings sent with
  it, and succeeds once the override is fixed.
- A confirmation paused before it takes the lock, while another install takes the same name, asks
  for a fresh review.
- A Duplicate killed while copying leaves no card and no folder in `themes/`.
- One request that validates, renders and links assets while a theme is installed uses one folder
  and one revision for all of it.
- A confirmation is refused for another user, after an hour, with a changed file, another
  destination, or a name taken meanwhile.
- With workspaces on, `templates.manage` alone is refused, for Duplicate too.
- Two tabs review one upload for different names: each confirmation does only what its own tab showed.
- A workspace starts naming the theme between Duplicate's warning and its confirmation: refused, with
  a fresh review.
- Two jobs in one worker, with a theme changed between them, each use the right one. One job that
  spans a change uses the same version throughout, and cleanup leaves its folder alone.
- The review response holds no URL into the uploaded files.
- A hand-copied theme's cache keys and asset URLs are unchanged.

**Part 3**
- Replace and Restore each show the new version with: unchanged CSS; templates older than the ones
  they replace; a changed JavaScript file, whose URL must change; and a render that began before
  and is stored after.
- A process killed at each step of Replace and Restore, and a write failure at each step, leave one
  complete theme serving and the previous version restorable. The next operation cleans up.
- A process killed at each step of Delete leaves the theme intact before the record is marked, and
  gone after it, with the next operation finishing the job.
- Replacing a broken theme that workspaces chose needs the live confirmation and checks their overrides.
- Install A, replace with B, restore A, restore B: the first page's addresses still get A's files, and
  an unknown revision gets 404.
- Removing an override waits for a replacement that is checking it, and the other way round.
- Two replacements of a hand-copied theme, and a wait past the hour, leave its folder on disk.
- Requests made throughout repeated replacements only ever see one complete version.
- A second admin's replacement makes the first admin's confirmation ask for a fresh review, also when
  the first request had already resolved the theme and was waiting for the lock.
- After repeated Restores, and with every retired version past its hour, cleanup leaves the current
  and previous versions on disk.
- Delete a theme whose version a job is reading, Duplicate another under the same name, release the
  lease, and clean up: the duplicate is still there, visible and intact.
- Choosing a theme while it is being deleted ends with one refused, whichever comes first.
- A replacement that drops a partial used by a live workspace's override is refused and named.

## Approved decisions

1. JavaScript is allowed, behind an explicit trust warning before installing and replacing.
2. With workspaces on, shared theme changes need `templates.manage` and `tenancy.access_any`.
3. Overrides survive Replace and Restore, and the review shows them by workspace.

## What the reviews changed

1. Names already chosen somewhere are reserved, even with no folder.
2. Version folders and one record replace the two renames.
3. A revision replaces resetting modification times.
4. The check follows template dependencies and, for a live theme, overrides.
5. Documentation and licences are allowed, and one set of archive rules serves both directions.
6. A confirmation is tied to what was reviewed, and install and replace are separate actions.
7. Activation runs the override check too, so a warning cannot become a broken site later.
8. A confirmation reads everything again after taking the lock.
9. A nesting limit stops a template that never ends.
10. Cleanup never removes a version the record still names.
11. Every review has its own token that never changes, Duplicate's included.
12. What goes live is worked out before and after, so a workspace returning from fallback is covered.
13. Every revision of a kept version is remembered, and an unknown one is a 404.
14. Themes are resolved per job, and a lease protects the folder a long job reads.
15. Removing an override takes the lock too.

Approved calls: a conditional self-include is allowed; an override
problem in a workspace not using the theme warns instead of refusing; a hand-copied theme stays in
place, hidden, until it is deleted; a suspended workspace reserves a name but does not refuse a
Delete; and a broken `RENDER_THEME` stays a loud error.

## Left to the builder

Route names, the record's exact fields, the validator's cache, and whether `MarkdownZip` and the
theme archive share an unpacking helper.
