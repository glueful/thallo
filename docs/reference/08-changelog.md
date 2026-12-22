---
title: "Changelog"
slug: changelog
section: reference
order: 8
summary: "What changed in each release of Thallo, newest first."
---
All notable changes to Thallo are documented here. Format:
[Keep a Changelog](https://keepachangelog.com/en/1.0.0/); versioning:
[SemVer](https://semver.org/spec/v2.0.0.html). Release tags are immutable — corrections ship
as the next release, never a mutated tag.

## [1.0.0-beta.125] - 2026-12-22 — Developer Preview

A small release: the Documentation menu can be hidden for a user or a role.

### Fixed
- **The Documentation menu can be hidden.** Under Users & Access, saving a user's or role's menus
  with Documentation set to Hide or Show was refused with "Validation failed", because it links
  outside the admin. "After signing in, go to" no longer offers Documentation or API Reference, which
  aren't admin pages.

## [1.0.0-beta.124] - 2026-12-21 — Developer Preview

New installs work again: `composer create-project` no longer stops because there is no database yet.
This release also has security fixes, for password-reset codes, emails, Symfony and Twig, and a theme
that can't load no longer stops the admin.

### Security
- **A password-reset code allows five attempts.** Codes emailed for a password reset, in the admin
  and on the storefront, had no limit of their own on wrong guesses. After five wrong ones a code is
  dead and a new one must be requested. A code also works only for what it was sent for. Thallo now
  requires glueful/users ^2.8.
- **A name can't put HTML in an email.** A value such as a customer's name, shown through an email's
  header, footer or another shared part, could contain template code and put a link in the email.
  Values are now only ever text. Thallo now requires glueful/email-notification ^1.15.3.
- **Security updates of Symfony and Twig.** Seven of the packages Thallo is built on had known
  security issues, one of them critical. `composer update glueful/thallo-core -W` brings the fixed
  versions: 7.4.27 of the Symfony packages (8.2.2 of the HTML sanitizer) and Twig 3.32.1.

### Changed
- **Requires glueful/framework 1.110**, which the update brings:
  - Someone who leaves the admin open overnight stays signed in, and two tabs refreshing at once no
    longer sign them out.
  - The web address of a private file is no longer given out in downloads or answers.
  - The nightly cache cleanup removes expired entries only; it could empty the whole cache folder.
  - `php glueful` ends with an error code when Thallo can't start. It said 0, so a deploy script
    carried on after a failure.
- Three wrong reset codes no longer stop an address's reset emails for 30 minutes. It now takes
  fifty within an hour.

### Fixed
- **An email's heading is its subject.** Emails sent without a title of their own were headed with
  the word "subject", and the button of the default and welcome emails read "OpenGet Started".
- **A new install starts without a database.** `composer create-project` ended in a server error at
  `extensions:cache`, and `php glueful thallo:provision` stopped the same way before it could ask for
  your database, because startup tried to reach the one named in the sample `.env`. Both now run on
  the `.env` you were given. A site whose own database can't be reached still refuses to start.
- **A theme that can't load no longer stops the whole site.** With Commerce on, a mistake in the
  `theme.json` of the theme `RENDER_THEME` names stopped everything: the admin, its API and every
  `php glueful` command, `render:theme:check` included. Now only the public pages fail until the
  theme is put right.
- The first `php glueful thallo:provision` no longer warns that the theme's blocks were not repaired
  because there is no encryption key: it uses the key it has just made.

### Upgrade notes
- Run `php glueful blobs:variants:prune --all` once after the update. Resized copies of images stored
  before it have names that can be guessed; each copy is made again when it is next needed.
- Behind a proxy or load balancer, check `TRUSTED_PROXIES`: it now applies to every request.
- A password-reset code sent just before the update stops working; request a new one.

## [1.0.0-beta.123] - 2026-12-20 — Developer Preview

A theme can bring blocks and whole starter pages, and you can download your theme with the blocks
and pages you made, to install on another site. New installs accept templates with `??` again, after
Twig 3.32 refused them, and order emails get the header and footer of your other emails.

### Added
- **The theme upload review names what each starter page needs.** Under Starter pages, a page that
  needs an extension, such as Commerce, says so, and says when that extension is off on your site:
  the page then appears in the Templates library as soon as you switch the extension on, with no
  new upload. The theme's other pages are offered either way.
- **Download a theme with the blocks and pages you made.** On the Appearance page, the download of
  the theme your site uses has a step called Blocks and pages. Tick pages and blocks, and the zip
  holds them as the theme's own blocks and starter pages, with the templates your site draws them
  with, edits from the Theme editor included (an edit the site no longer draws leaves the theme's
  own file in its place). A review comes first and says what becomes of everything only your site
  has: links to your other pages, products, menus and forms become placeholders to fill in, style
  classes are written into each block's own style, and pictures go along as copies, which you can
  leave out when the zip would be too large. An address of your site inside plain text is listed,
  to check. The zip is exactly what
  was reviewed: if anything changed since, nothing is downloaded and the review is made again. If a
  file would still hold an id of your site, nothing is downloaded either, and the dialog names the
  place. Choosing content needs the right to view content as well as the right to manage templates.
  Nothing is written to the theme on the server, and with nothing ticked the zip is as before.
- **A theme's starter pages are in the Templates library.** The pages a theme brings in its
  `pages/` folder are listed after Thallo's and the extensions' pages, while the theme is in use.
  Choosing one copies its pictures into your media library once, and inserts the page as an
  ordinary edit: nothing is saved or published until you do it. Where uploads are switched off,
  the page comes without its pictures, and the editor says so. Replacing or deleting the theme leaves
  pages you made from it, and their pictures, as they are. A page that needs a feature you have
  switched off appears when you switch it on.
- **After choosing a starter page, the editor lists what is left to fill in.** A theme's page can
  leave places for your own links, pictures, products and the like. The list shows each one and takes
  you to its block and field, wherever you have moved the block since. Each is marked done once you
  give it a value of your own. The list is not saved: it goes when you leave the page. A required field left empty
  still stops the page from being published, and says which one. The library shows the theme's own
  picture of each page, also when you edit a workspace other than the one the site's address
  belongs to.
- **The guide to making a theme shows how to bring blocks and starter pages.** A complete small
  example of each file, the keys a field takes, what a later version may change and what it may
  not, why a block needs a prefix, and why a field is never renamed. A block file that lists style
  settings without saying where they go puts them on the block's outer element, as a block made in
  the admin does, and the check holds the template to that. A block you made is shared with a
  theme's block of the same name when their style settings are the same, in whatever order they
  are listed. The configuration reference lists the limits for these files, and the command
  reference `render:theme:blocks`.
- **A new version of a theme updates its blocks and keeps what was entered.** Replace and Restore
  previous now say, block by block, which blocks are new, which change and how, which fields the site
  migrated away, and which published pages lack a field that is now required. A version whose block
  does not fit the one the site has is refused with the block, the field and both ways out. Pages
  are asked about before a version stops showing the blocks held in a field it drops.
- **A theme's blocks are offered while the theme can show them.** After a switch to a theme that
  has no template for a block the old theme brought, Add block leaves it out. Switching back, or
  adding a template in the Theme editor, offers it again. Nothing is saved for this, and blocks
  already on your pages still open. A block you made yourself is always offered. Settings › Block
  types says which theme a block is from, and **Changed here** once you have edited it.
- **Themes bring their blocks when they go live.** Choosing a theme saves its blocks with
  your choice. Installing, replacing or restoring a live theme updates all active workspaces
  that use it in one step. A conflict in any workspace stops the change for all of them.
  The review names conflicting blocks and any inactive workspaces that will be skipped.
- **A theme that goes live without a save brings its blocks too.** After a change of
  `RENDER_THEME`, a deploy that changes a theme's files, or a workspace that is new or active
  again, the theme's missing blocks are added by provision, by a task every five minutes, or when
  Settings › Block types opens. `php glueful render:theme:blocks <name>` does it now, and
  `--dry-run` shows what it would change. A block you deleted stays deleted, and a field a block
  migration renamed stays renamed. A block that clashes with one you made changes nothing: a
  warning stays at the top of every admin page for whoever can solve it, and the theme's card on
  Appearance and the doctor name it.
- **Theme changes can wait for their blocks.** Visitors keep seeing the old theme until the
  database confirms the change. The doctor reports a missing confirmed version or a change
  still waiting after 15 minutes. If a previous change cannot be checked, Appearance
  explains why it could not save and leaves all settings unchanged. If you switch back to
  an older release and change a theme, an earlier pending change cannot undo your choice.
  A change still being saved keeps its files even if the process that started it stops.
  Appearance offers Restore as soon as the first replacement goes live.
- **Theme blocks keep their definitions** if an extension later uses the same names.
  The doctor lists the clashes so you can resolve them. During an upgrade it still reports
  published blocks the theme cannot show, even before the new tables are ready.
- **See the blocks and starter pages a theme brings** before you install it. The upload review
  names them and points out problems by file. A problem in these files keeps a zip from being
  installed; a page that needs a switched-off extension does not. A theme you copied to the server stays live without the blocks and starter pages.
  Its card and the doctor tell you when that happens. Appearance remembers the result for
  each theme version and warns you if the check takes too long.
- **Theme archives can carry block definitions and starter pages.** Upload and download keep
  one JSON file per block in `blocks/` and per page in `pages/`. The default limits are
  100 block files, 50 page files and 256 KiB per file. A block's starter content takes no
  picture: only a starter page's pictures are copied in. Use absolute dates for block field
  defaults in theme files. Thallo converts them to UTC.
- **Required block fields can have a default.** In Settings → Block types, set a default for a
  required text, number, date and time, yes or no, or choice field. An empty field uses that value
  on the site and in the delivery API. Changing the default updates published pages without
  rewriting their content. A value an author entered always wins. Icon and colour pickers show
  the default too. Opening text on the canvas and leaving it unchanged keeps the default in use.
  Dates are fixed when you save the default. Older block definitions with unsupported defaults
  keep working and ignore those values. Defaults also apply to blocks inside other blocks and
  to entries included by reference. The delivery API refreshes archives when either the term
  or a listed entry uses a changed default.

### Changed
- **The review of a theme change lists what it does to blocks in a section of its own.** The API's
  review answer has `blocks` in place of `block_conflicts` and `lacking`, and block notices and
  conflicts are no longer in `notices`.
- **A theme that would hide content asks first.** If the theme you choose does not show a block that your
  site uses, Thallo now looks for that block in your pages, layouts, header and footer, in every language.
  A block whose type was deleted counts too, if your pages still show it. The save is refused with the list of
  what visitors would no longer see, and nothing of it is stored until you confirm that list. A draft that is
  scheduled counts too; other drafts and saved sections are listed, and do not need confirming. If something is
  published in the meantime, you are asked again. Your content itself is never changed, so choosing the old
  theme again brings everything back. Choosing a theme that shows all your blocks works as before. Run the
  migrations of this release first: until then a theme that would hide content is refused, and the message
  names the command. It is refused too where your host gives the site only one database connection, and the
  message says what to ask your host for. **If you have a script that switches themes over the API, it may now
  be refused** with a 409 and the code `CONTENT_WOULD_DISAPPEAR`: go on with the search it names until
  that is complete, then send the same settings again with its id as `hide_blocks`.
- **Replacing a live theme asks before it hides content.** The same question now comes when you install,
  replace, restore or duplicate a theme where visitors get it at once: if it does not show a block they see
  now, nothing is changed until the whole list is confirmed. With workspaces on, the list has the places of
  every workspace that uses the theme, and says which one each is in. A workspace that is not active asks for
  nothing, and the review names it and the blocks it would lose. In a terminal, `render:theme:install`,
  `render:theme:replace`, `render:theme:restore` and `render:theme:clone` print every place and ask about it
  separately. **A script that does this needs the new option `--hide-blocks`** where content would be hidden;
  `--yes` and `--live` do not stand in for it. Over the API the change is refused with a 409 and the same
  code, and its confirmation takes `hide_blocks` too. An API key that belongs to one workspace is refused where
  another workspace would lose content, because it cannot read it: use a key that belongs to no workspace, the
  admin, or the command on the server. A theme that shows all your blocks is changed as before.
  A site with very many places needs more memory for the list than PHP may allow. The change is then refused, and
  the message says what to do.
  The review also says when the version in use is gone from the server, so that it cannot be restored later.
- **A block that the theme cannot show can still be edited.** It used to be missing from the Design view
  without a word. The stage now has a box in its place that names it and says that the current theme cannot
  show it. Select the box to edit the block's fields, to move it or to delete it. A block whose type was
  deleted can only be deleted. Visitors never get the box: your pages are exactly what they were.
- **`thallo:doctor` counts blocks that visitors should see and the theme cannot show.** The new row
  `undrawn-blocks` looks at published pages, scheduled drafts, layouts, the header and the footer. It warns
  with the number of places and the blocks, for each workspace, and says what to do. It looks for about 10
  seconds, and says when that was not enough for all your content. The row is about content, so it never fails
  the command, not even with `--strict`: no deploy stops because of it.
- **The usage of a block type counts every place it is used.** Settings › Block types showed only drafts and
  published pages. It now counts layouts, the header and footer, and saved sections too. A block type that
  is used only in one of those can no longer be deleted, because that place would lose the block: take it
  out there first. **If you have a script that reads the usage over the API,** its `total` counts those places
  too, so it can be higher than before for the same content.
- **`thallo:account:retire-account-link` also stops for layouts and saved sections.** They can hold the
  block it removes, and it does not clean them. It now changes nothing there, and says what still uses it.

### Fixed
- Appearance can save a theme choice even when the previous or fallback theme has a damaged
  record. A theme with saved blocks still requires the theme change lock.
- When a theme's block conflicts with one in the current workspace, Appearance says
  “This workspace” instead of showing an internal ID.
- **A brand colour changed while Appearance is saving stays unsaved.** If you changed a brand colour again
  before a slow save had finished, the page took the new colour for saved, and leaving the page lost it. It
  now says that there is something left to save.
- **The webhook URL in Settings › Payments is the right one.** It left out `/payvia`, so Paystack and
  Stripe could not reach the site, and paid orders stayed on "pending payment". **If you take online
  payments, copy the Webhook URL from Settings › Payments again and paste it into your provider's
  dashboard**, in both test and live mode. It now ends in `/payvia/webhooks/paystack` or
  `/payvia/webhooks/stripe`. For orders that were paid before this, send the payment event again from
  the provider's dashboard, or check the payment there and mark the order paid.
- **Templates with `??` are accepted again on a new install.** Twig 3.32, released on 19 December,
  holds the left side of `??` in a new kind of node that Thallo's template check did not know. On a
  site installed or updated since then, uploading a theme failed with "Something on this line is not
  allowed in a template", even for a theme downloaded from another Thallo site, and a template edited
  in the Theme editor that uses `??` stopped loading. Thallo now uses Twig 3.32 and accepts it.
- **A page from the Templates library goes into a new, empty page.** On a page with no blocks yet,
  every page in the library was greyed out with "That slot no longer exists". It now goes in as on a
  page with blocks.
- **Order emails have the header and footer of your other emails.** The order emails and the payment
  request had neither, so they showed no logo. They now use the header, footer and button style from
  Settings › Email, and the footer names your store. An email you edited in Commerce › Settings ›
  Emails stays as you wrote it: reset it to get the new layout, or add `{{> header}}` and
  `{{> footer}}` to it yourself. The logo is the one in `MAIL_LOGO_URL`.

## [1.0.0-beta.122] - 2026-12-14 — Developer Preview

Upload a theme in the admin, replace it with a newer version, go back, download it or delete it.
Turning workspaces on no longer gets stuck, and a security fix closes a gap in the template rules.

### Added
- **Upload a theme in the admin.** Site › Appearance has an Upload theme button. Choose the zip of a
  theme, and Thallo checks it and shows what it is: its picture, its author, and what in it runs in your
  visitors' browsers. A theme with problems is not installed, and each problem is listed with its file
  and line. Otherwise you say that you trust where it came from, and install it. It then has a card
  like the others: choose it to see it in the preview, and Save makes it live. Where its name is
  already chosen on your site, it would be live at once, so the page says where and asks you for that
  as well. If the server does not let the site add themes, the button is off, and beside it are the
  reason and the command that installs a theme in a terminal.
- **Replace a theme with a newer version, and go back.** The menu on a theme's card has Replace: choose
  the new zip, and Thallo checks it and shows what it is, as with an upload. Where the theme is live,
  visitors get the new version at once, so the page names the sites and asks you for that as well. The
  version you had is kept, and Restore previous brings it back. Restore again, and you have the newer
  one. Only one previous version is kept. Your changes in the Theme editor stay. If one of them cannot
  work with the new version on a live site, nothing is replaced, and the page names the file. A folder
  that you copied to the server yourself stays there unchanged and is not used, which the card says.
- **Delete a theme you do not need.** It is in the same menu, with a download offered first. It is for
  good: every version goes, and the theme's folder in `themes/` too. A theme that a site uses cannot be
  deleted, and the page says what uses it. Changes made to it in the Theme editor are switched off, and
  their history stays.
- **Replace, restore and delete in a terminal.** `render:theme:replace <name> <zip>`,
  `render:theme:restore <name>` and `render:theme:delete <name>` show what will change and ask first.
  The first two take `--live` where the theme is live, and all take `--yes` for a script.
- **Download a theme from its card.** The menu on each card has Download, with or without what you
  changed in the Theme editor. It says first what is left out of the zip, and what another site would
  refuse.
- **Check a theme before you use it.** `php glueful render:theme:check <name>` lists every problem in
  a theme on disk, with the file and line. What stops the site using the theme comes first, apart
  from what the template rules refuse and templates that name a missing one or go round for ever. It
  also lists the scripts it finds in the theme, and warns about CSS that overrides what you set on a
  block's Style tab where the site does not refuse it, such as `! important` with a space. It warns,
  too, about a link to a picture or font that cannot work: the site serves every stylesheet from the
  top of `assets/`, so in `assets/css/site.css` a `url(../img/a.jpg)` finds nothing, and the warning
  gives the address to write. A warning does not stop the site using the theme. The list of scripts
  includes ones that are easy to miss, such as a page written inside a frame's address or a link
  joined from parts, and says when it cannot tell. A templates folder that cannot be opened is
  reported, and a linked template is mentioned, as is one that needs a template of Commerce or
  Accounts while that is switched off.
- **A template can no longer be too large to read.** Saving a template in the Theme editor, or
  restoring an old version of one, is refused when it is over 512 KB, has more than 500 tags inside
  each other, has a name of more than 500 characters, or has far more in its tags than any real
  template. Such a template could use all of the server's memory. The message names the limit.
  Checking a theme reports the same, and also templates that come to more than 5 MB together. A theme
  or a template you have already goes on working as it did.
- **Install a theme from a zip, in a terminal.** `php glueful render:theme:install theme.zip` says who
  made the theme, what is wrong with it and what in it runs in your visitors' browsers, and then asks
  whether you trust where it came from. `--name=` gives it another name, and `--yes` installs it
  without asking. Where the name is already chosen by the site, a workspace or `RENDER_THEME`, the
  theme would be live at once, and that takes `--live` as well. A theme with a problem is not
  installed. `render:theme:check` now takes a `.zip` too, so you can look at a theme before it is on
  the site.
- **Themes over the admin API.** New addresses under `/v1/admin/render/themes` upload the zip of a
  theme, review it, install what was reviewed, replace, restore and delete a theme, and download one as a
  zip, with what you changed in the Theme editor if you ask for it. They take the permission to manage
  templates. With workspaces on, all but the download also take somebody who may open every workspace,
  because every workspace uses the same themes. The API reference lists them, and the answers that
  saving a template or the settings gives while a theme is being changed. `GET /v1/admin/render/themes`
  now also says whether you may upload themes, whether the server can take one, and where each theme
  comes from.
- **The audit log's filters know themes.** There is a Themes category, and an action each for a theme
  that was installed, duplicated, replaced, restored or deleted.

### Changed
- **Duplicating a theme over the API takes two requests.** `POST /v1/admin/render/themes` took a
  `name` and the theme to copy `from`. It now takes the token of a review, which
  `POST /v1/admin/render/themes/duplicate/review` gives for that name and source, and refuses the old
  request. With workspaces on, it also takes somebody who may open every workspace.

### Fixed
- **Choosing a theme checks what you changed for it in the Theme editor.** A template you edited can
  need a file that the theme no longer has, and choosing that theme made the pages that use the
  template fail. Site › Appearance now refuses the choice and names the templates and what each is
  missing, so you can correct them or remove your changes first. With more than five problems it
  names the first five and says how many more there are, and the message stays under the themes until
  you save again. Nothing else in that save is stored. A
  problem the theme has without your changes, and changes made for the theme the site is already
  using, do not stop a save. While Commerce or Accounts is switched off, a template that needs one of
  theirs stops it only if it is always part of the front page, the general page for entries or an
  error page.
- **A chosen theme that stopped working no longer blocks the Appearance page.** The page sends the
  current theme with every save, so when that theme was broken or gone, no other setting on the page
  could be saved.
- **Duplicating a theme never changes the live site unasked.** A copy whose name the site, or any
  workspace, had already chosen, or that `RENDER_THEME` names, went live the moment it was made.
  Duplicate, and `render:theme:clone`, now say where such a name is chosen, also for a workspace
  that is not active now, and make the copy only when you say that it may be live there: with a tick
  in the Theme editor, over the API with `live`, in a terminal with `--live` and a yes to the
  question, or `--yes`. They refuse a name that differs only in capitals from a theme you have, and
  one that a link in the `themes` folder leads to. A copy that fails halfway, on a full disk for
  example, leaves no folder behind. When the server cannot write to one of its folders, the message
  names it and says what to do.
- **The admin never saves what belongs to one workspace into another.** On a site with several
  workspaces, a page kept what it showed when another workspace was selected, and the next Save wrote
  it to that one, live. This could happen on Settings › General, Accounts and Signup, Appearance,
  Navigation, Header & footer, Layouts, Commerce › Settings, block types, content types, Collections
  and the Theme editor. Now the admin loads again when you switch, and every page starts afresh. A
  page about one thing, such as an order, leads to its list. With unsaved edits you are asked first on
  these pages and in the entry editor, and can stay. A few smaller forms and dialogs cannot ask: save
  those before you switch. If you lose access to a workspace, the page stays on the screen so that you
  can copy what you typed. It says why nothing can be saved any more, and you go on in another workspace
  when you choose to.
- **A page is no longer empty right after you sign in.** On a site with several workspaces, the first
  page could ask for its content before the admin knew your workspace, and stayed empty. It now waits.
  Where your workspaces take very long to load, the page opens without them and reads its content again
  once they are there. Email, Accounts and a few other pages do not: open those again.
- **A form that could not load its values can no longer be saved.** After a failed or interrupted
  request, some forms stood there empty, and Save replaced what was stored with nothing or with the
  defaults: Settings › General, Appearance, Email and Accounts, your profile, a block type, a collection,
  the SEO of an entry and the permissions of a role. Save is now off until the values are there, and the
  page says when they could not be loaded; open it again to get them. Publishing an entry whose address could not be loaded also no longer replaces
  that address with one made from the title.
- **Leaving an entry you did not change asks nothing.** A new entry counted as edited before you typed.
- **Undo in the Theme editor stays in the template you have open.** After you opened a second template,
  Undo brought back the text of the first, and Save then put it into the second. Each template you open
  now has its own history.
- **The Theme editor no longer saves over a newer version without asking.** When somebody else saved
  the template you have open, or its theme was replaced, your Save took the place of what they had made.
  Now it is not saved at first: the page says that the template was changed, keeps what you typed, and
  lets you save it anyway or open the new one. A template you have not typed in is read again when the
  themes are changed in another tab.
- **A new theme's name has 64 characters at most.** An edit of a theme with a longer name could not be
  stored, and saving one in the Theme editor failed with a server error. A theme that has a longer name
  already goes on working, and the Theme editor now says why a template of it cannot be saved.
- **The Theme editor names what a template may not use.** It said, for example, that `Template
  construct "Twig\Node\Expression\Filter\RawFilter"` is not allowed. It now says `Filter "raw" is not
  allowed.`, and names a tag, an operator or a test the same way. `render:theme:check` says the same.
  When you open a saved edit that breaks the rules, or is too large to check, the editor now says that
  the site may not be using it, and names the lines. Before, only the log did.
- **Template changes and theme changes no longer run into each other.** Saving, restoring or removing
  a template in the Theme editor waits while a theme is being changed, and the other way round. If it
  takes too long you are asked to try again in a moment.
- **A theme that would break the site is no longer offered.** A theme with a wrong `settings` entry
  in its `theme.json`, or with CSS that Thallo cannot deliver, had a card under Site › Appearance,
  and choosing it made the pages fail. It now has no card until it is fixed. If it is already the
  chosen theme, the site serves the `RENDER_THEME` theme until then, and the log says so. With the
  page cache off (`RENDER_CACHE_ENABLED=false`), CSS alone does not cost a theme its card. The line
  given for a stylesheet problem is now the line it is on.
- **`thallo:doctor` names what is wrong with the live theme.** It said the theme was fine when its
  `settings` or its CSS kept the site from serving it. It now gives the first problem and the
  command that lists them all. A problem in a `RENDER_THEME` theme the site is not using is a
  warning; with workspaces on, it is a failure only when a workspace uses that theme. When the chosen
  theme is broken and `RENDER_THEME` names a folder that is not there, it says the site is on the
  default theme. It now also counts `RENDER_THEME` and `RENDER_CACHE_ENABLED` when the server sets
  them outside `.env`. None of this stops a `thallo:provision` that went through before: it prints
  a warning. Duplicating such a theme says the same, where it said the theme was unknown.
- **CSS that only mentions a forbidden rule is accepted.** A theme could not be used when its CSS had
  the word `@import`, `@charset` or `@namespace` in a comment or in quotes, or `!important` in a rule
  that leaves blocks out, such as `.card:not(.thallo-block)`, or that only looks like one for a block,
  such as `.thallo-blockade`. These now pass. A real `@import`, and `!important` that overrides what
  you set on a block's Style tab, are refused as before, and so is a mention in CSS that leaves a
  comment, a quote, a brace or its last rule open.
- **A theme with a lot of CSS no longer runs the server out of memory.** A few megabytes of ordinary
  CSS were enough to end a page. Five megabytes now take well under a second and little memory. A
  comment of a megabyte or more also hid a forbidden `!important` after it; Thallo now finds it, and
  lists at most 50 problems for one stylesheet.
- **A stylesheet the server cannot read no longer spoils the site.** A theme's CSS file with the
  wrong permissions gave an error page, or dropped out of the site's CSS without a word. The page now
  shows without that file, and the next request after you fix it has the full CSS. The theme stays in
  use and keeps its card. The log names the file, and so do `thallo:doctor` and `render:theme:check`.
- **A template that never ends no longer takes the server down.** A template that kept including
  itself, from a theme or from the Theme editor, ran until the server was out of memory. Thallo now
  stops a page whose templates, blocks and macros nest more than 128 deep: the visitor gets your
  theme's error page, and the log names the templates going round, such as
  `_tree.twig > _tree.twig > _tree.twig`. Ordinary nesting, like a menu 40 levels deep, draws as
  before.
- **A Container's background video is a background again.** Since beta.29, a video file set as a
  Container's background, uploaded or from an address, sat above the content as a small picture and
  made the Container taller. It now fills the Container behind the content and follows its corners,
  and the content alone sets the height. YouTube and Vimeo backgrounds were never affected and look
  as they did. **Check your pages after the update:** a Container with a
  background video file may look different, and shorter. If your theme has its own copy of the
  default theme's `blocks.css`, the copy keeps the fault. A little above
  `.thallo-block-container__video` in it, a comment lists names such as `t-bg-*`: put a comma and a
  space in place of each slash between them. Copy two rules to the end of the file as well, for the
  next two fixes: the one on `.thallo-block-container > .thallo-picture`, and the one that ends in
  `.thallo-block-container__video-frame) { pointer-events: none; }`.
- **A Container's background image follows its rounded corners.** Where the server makes WebP copies,
  a JPEG or PNG background kept square corners in a Container with rounded ones. It is now cut to
  them, whatever the image's format. Only Containers with both a background image and rounded
  corners look different.
- **A background video no longer blocks a Container's link.** In a Container that is a link, a
  Container inside it with a YouTube or Vimeo background took the clicks on its words and empty
  space, and a video file did where it showed. Those clicks now follow the link, and the inner
  Container's own links and buttons still work. A Video block inside a linked Container plays as before.
- **Ken Burns moves a picture in every format.** Where the server makes WebP copies, a JPEG or PNG
  with Ken Burns on stood still, as a Container's background or a Hero's image. It now drifts,
  and Play shows it for a Container in the editor. **Some pictures that are still today will start to
  move:** only those you turned Ken Burns on for, and never for a visitor who asks for less motion.
  To keep one still, set its Ken Burns to None. In your own theme, the drift is now on the `<img>`
  inside a `<picture>`, so do not place that `<img>` with a `transform`.
- **Turning workspaces on finishes when Commerce or Payments is off.** It stayed at "reloading" for
  ever, as both are off on a new site: nothing could be saved, and nothing said why. It now finishes
  with either or both off. **If your site is stuck there,** update, restart PHP and the queue workers,
  and run `php glueful thallo:tenancy:enable` once more, or choose Reload and continue under
  Settings › Workspaces. Nothing is lost.
- **Data from before workspaces joins the first one, also when Commerce was off.** Products and orders
  that a switched-off Commerce had left in the database stayed without a workspace, so nobody saw
  them. They now join the first workspace with the rest, or when you next switch Commerce on, if there
  is no newer shop data yet that they clash with. Where there is, Commerce is on all the same and
  nothing is moved: its card, the command and `php glueful thallo:tenancy:diagnose` say how many
  belong to no workspace and are not shown. The same goes for payments. While Commerce or Payments has
  never been on, `php glueful tenant:diagnose` warns that its tables do not exist, which is normal.
- **Payments switched on after workspaces are guarded too.** The database now refuses a payment that
  has no workspace, as it already did when Payments was on from the start. If the site's database user
  may not add that check, Payments is on without it, and says so.
- **Turning workspaces on says what it waits for.** When the last step cannot finish, the command, the
  status, Settings › Workspaces and `php glueful thallo:doctor` name what is missing and what to do.
  The command then exits with an error. Asking to cancel or to turn workspaces off at that point
  names the way out. A confirm step that failed can be finished in the terminal too: run the command
  with `--retry`, then with `--slug`, `--name` and `--owner` again.

### Security
- **A template's `sort` filter takes no argument.** A template edited in the admin could pass the name
  of a PHP function to `sort`, which the template rules should have refused. Whoever has the Manage
  templates permission could do it. It is refused now when a template is saved, and reported with its
  line. `|sort` by itself works as before, and so do themes on the server's disk. A saved edit that gives `sort` an
  argument is no longer used until you correct it, and the same goes for any saved edit that a newer
  version's template rules refuse; before, its pages showed an error. The theme's own template is drawn
  instead. Where the theme has none, an entry type gets the general entry template, and a custom block
  is left out of the page. The log in `storage/logs` names each such edit. The Theme editor names the
  lines to correct when you open it.

### Upgrade Notes
- **Keep and back up the `themes` folder.** A theme that is installed or duplicated on the server is
  only there, installed ones in the hidden folder `themes/.installed/`. Add `themes` to your backups,
  and make sure that a deploy does not remove what it does not know. With several servers, give each
  the same `themes` folder.
- Add the line `/themes/.incoming-*/` to your project's `.gitignore`. Uploaded themes wait there for an
  answer.

## [1.0.0-beta.121] - 2026-12-11 — Developer Preview

A template's test email names your site instead of Glueful.

### Fixed
- **A template's test email names your site.** Under Settings → Email, a template's test send
  filled `{{app_name}}` with the sample "Glueful" and left the year out, so the test read "Welcome
  to Glueful" and "© Glueful." while real emails named the site. It now uses your site's name
  (`APP_NAME`) and the current year, as a real email does, and the template list shows your site's
  name as `{{app_name}}`'s example. Thallo now requires glueful/email-notification ^1.15.2.

## [1.0.0-beta.120] - 2026-12-10 — Developer Preview

Fade a Container's overlay from one colour to another, set it in one place, and stay signed in to
the admin with several tabs open.

### Added
- **An overlay can fade from one colour to another.** The Overlay row is now None or On; **From**
  picks White, Black or a palette colour; with Fade on Linear, **Fade to** picks Transparent or a
  colour with its own opacity, and **Fade starts at** holds From solid before the blend. **None**
  turns the whole overlay off at that screen size.
- **An Image or a Container can be a link.** Both gain **Link** (`url`) and **Open the link in a
  new tab** (`new_tab`), through `safe_url`, so an unsafe link leaves the block as it was. An
  Image's picture becomes the link and its caption stays outside it; with no alt text, the caption
  names the link. In a Gallery, which already links each picture to its full size, an image's own
  link is not drawn. A Container is covered by its link, under its content: a click on its text,
  padding or background follows it, while the links, buttons and form fields it holds keep working
  above it, and a linked Container inside another is its own link. **Link text** (`link_label`)
  names it for screen readers; left blank, the Container's first heading or text block does. In the
  editor the Container's blocks can still be picked and edited. `thallo:provision` adds the fields
  to an existing site.

### Changed
- **The Overlay is set in the Style tab only.** On upgrade, each Container's Content-tab Overlay
  and its opacity move into its Style settings where the page is proven to look the same. A block
  where that is not proven keeps them, provision's conversion report lists it, and the Style tab
  shows "From the Content field". Provision also says when the Container type keeps the two
  fields, and why.
- **An overlay drawn by custom CSS needs its switch.** Every Container's overlay now starts off
  (`--thallo-overlay-on: 0`); custom CSS or a theme override that sets `--thallo-overlay-bg` on its
  own also sets `--thallo-overlay-on: 1`.

### Deprecated
- **The Container's `overlay` and `overlay_opacity` data fields.** The default template still reads
  them for this release cycle; set `overlay.tone` and `overlay.opacity` in the style settings
  instead. The fallback goes in a later beta.

### Fixed
- **The admin no longer signs you out when several tabs are open.** Each tab refreshed its sign-in
  on its own, and a tab that reused a refresh token another tab had already used made the server
  end the session for every tab, about every 15 minutes. Tabs now take turns refreshing and share
  the result.
- **Rewriting published pages no longer changes their publication date.** A field renamed or
  deleted on a content type or a block type, a style class removed or detached, and this release's
  Overlay move each save a published page as a new version; that version was stamped as published
  now, by the migration, which reordered blog lists and sitemaps. The page now keeps its
  publication date and publisher.

## [1.0.0-beta.119] - 2026-12-10 — Developer Preview

Set a Container's overlay to any strength, not only 25, 50 or 75%.

### Added
- **A Container's overlay opacity takes any value.** Beside 25, 50 and 75%, the Overlay group's
  **Opacity** offers Custom, 0–100%, per screen size. A Container template that does not use
  `style_element()` keeps the presets: there a custom opacity is not drawn, and the next preset
  applies.

## [1.0.0-beta.118] - 2026-12-09 — Developer Preview

Fade a Container's overlay to clear so text stays readable over a bright photo, point gradients
Up, and see at a glance where a gradient starts.

### Added
- **A Container's overlay can fade to clear.** The Overlay group gains **Fade** (None or Linear),
  **Direction** (the gradient's picker — Up, Down, Across, Diagonal — or a custom angle) and **Fade
  ends at** (Half, Three quarters, Full or a custom point), each per screen size. The overlay's
  colour, at its opacity, is solid at the start and clear at the end: a scrim behind text that
  leaves the rest of the photo bright. A preview shows which end is solid. Custom angles and ends
  need a Container template that uses `style_element()`; the presets draw on any.
- **Background gradients gain Up**, solid From at the bottom, Fade to at the top.

### Changed
- **The gradient says where it starts.** The Style tab's Gradient field now opens with a line on
  what it does and a **From** line naming the colour the gradient starts from — the block's
  Background, the theme's colour, or none — with **Change** to go to Background. Once a Fade to is
  picked, a bar under it previews the gradient from From to Fade to.

## [1.0.0-beta.117] - 2026-12-09 — Developer Preview

Fade a block's background into a second colour, and give its type an exact size, line height
and letter spacing.

### Added
- **Custom type values.** A block's **Size**, **Line height** and **Letter spacing**, and a Feature
  marker's **Size**, take an exact value beside their presets, as padding and widths already do:
  `px`, `rem` or `em` for a size, a plain number (**Unitless**), `px` or `rem` for a line height,
  and `em` or `px` — negative too — for letter spacing. The Product grid's title, price and meta
  take them as well. A theme's override of the grid's card partial or its template keeps working
  unchanged; there these three keep their presets, and a custom value is not drawn. Units and
  limits are in the
  [style settings reference](../reference/05-style-settings.md#custom-values).
- **Gradient backgrounds.** A block's Background can fade into a second palette colour: **Fade to**,
  each colour's opacity, a direction (down, across, diagonal, radial or a custom angle) and a
  two-handle **Blend** for where the fade starts and ends. A style class can carry a gradient, and a
  block can turn a class's off with **None**. A part drawn over another — Navigation's current page
  over its menu item — shows the gradient the two make together; the block-type payload's
  `drawn_over` says which. Gradients are for blocks drawn with `style_element()`; page styles and
  the header, footer and layout frames refuse them. See
  [Gradients](../reference/05-style-settings.md#gradients).

### Changed
- **The default theme names every resting fill.** Each built-in element that paints a background —
  cards, buttons, heroes, panels, the Commerce pack's buttons and badges — now declares the colour
  it paints in `--t-surface-default`, as the header and footer already did; a transparent variant (a
  ghost card, an outline button) declares `transparent`. Nothing looks different on the built-in
  blocks. One thing changes for a custom block whose template uses a built-in fill class and whose
  type offers Background Opacity: an opacity alone now fades that fill, where before it cleared the
  background. A third-party theme can do the same; THEMING.md §5 describes the variable.

### Fixed
- **Previews work again on a site whose Neutral is Custom.** The Appearance page's preview, and
  the entry previews it opens, answered `unknown neutral color`; they now take Custom as a save does
  and paint its colours.
- **A Product grid title's line height now applies when it is tighter than the card's.** The
  title's Line height, preset or custom, could only make its line taller; a long title still ends
  in an ellipsis on one line.

## [1.0.0-beta.116] - 2026-12-09 — Developer Preview

Type an exact size on a block, and choose the site's colour mode in Appearance.

### Changed
- **Block templates write their styled elements with `style_element()`.** Every built-in block —
  and the Commerce, Account and Search blocks — now writes each styled element with one call,
  `<div{{ style_element('root', 'thallo-block thallo-block-hero') }}>`, which puts the element's
  classes, its custom sizes and its **Advanced** attributes on it together. A theme that overrides
  a block template keeps working as it is, with one exception: a custom padding, margin, width,
  content width, gap, corner radius or minimum height is ignored on an element that still writes
  `class="…{{ style_classes('x') }}"{{ style_attrs('x') }}`, and the theme's own value stays. To
  take them, replace that with `{{ style_element('x', '…') }}`. Saving such a template in
  **Site › Theme editor** lists the elements that would ignore them. An override of a partial a
  block hands its elements to — `shop/_grid_card.twig`, `search/_form.twig` — also keeps working,
  with either the block template or the partial older than the other. A template that draws one
  target on two elements puts its **Advanced** attributes — the anchor among them — on the first.

### Added
- **Type an exact size on a block.** Padding, the top and bottom margins, Width, Content width,
  Minimum height, the gaps and Corners now have a **Custom** option beside their presets: type a
  number and choose a unit (`px`, `rem`, `em`, `%`, `vh`, `vw` and the other units each setting
  allows, within its limits). It works per screen size, in a block's parts and in style classes.
  It is for blocks only: page styles and header, footer and layout frames keep their presets. On a
  block whose template has not moved to `style_element()`, the option is shown disabled with the
  reason.
- **Choose the site's colour mode in Appearance.** **Design › Colour mode** sets **System** (each
  visitor's device decides, and the Color mode block lets them switch), **Light** or **Dark**.
  Light and Dark fix the site for everyone and hide the Color mode block. A site that has not
  chosen still follows `THALLO_COLOR_MODE_ENABLED`, so nothing changes until someone picks. A
  strict Content Security Policy that lists the colour-mode script's hash also needs
  `sha256-IL7rwv2VOjU6vInkRwJTvFERJLVY80azmQFKaT/moJg=` for a site set to Dark.

### Fixed
- **A brand colour used as a background keeps its colour in dark mode.** Dark mode lightened every
  brand colour until it could be read as text, so a near-black header or footer turned mid-grey. A
  block, hero aside, feature marker or image overlay in a brand colour now shows the colour you
  entered in both modes, with its text colour worked out against it. Text, borders and icons in a
  brand colour are still lightened in dark mode.

## [1.0.0-beta.115] - 2026-12-08 — Developer Preview

Commerce works for a workspace that doesn't have a web address yet.

### Fixed
- **Commerce no longer fails for a workspace without a web address.** Until a workspace had a
  verified domain or the install set a base domain, the request every commerce page makes for
  its permissions and store details failed. It now answers, without a link to the shop.
- **A product's page no longer fails for a workspace without a web address.** Its linked-content
  panel showed "Couldn't load the link". It now loads, and leaves out **Preview on storefront**
  and the live preview until the workspace has an address.

## [1.0.0-beta.114] - 2026-12-08 — Developer Preview

Staff can discount an order by hand, scan barcodes into an order, record what each variant costs
and see gross margin, and follow every stock change. Health now warns when a scheduled task is
failing.

### Upgrade notes
- **Add `'commerce.costs.view'` and `'commerce.costs.edit'` to the `owner` and `admin` lists in
  your `config/tenancy.php`** if you run workspaces and those roles should see and set costs.
  That file is your own copy, so the update leaves it alone. Until you add them, workspace owners
  and admins don't see costs. Settings › Workspaces › Diagnostics lists the roles that can manage
  commerce without them.
- **API keys and custom roles that read or set costs need the new permissions.** Until now any
  key or role with commerce access could see costs, and one that could manage commerce could set
  them. After updating, an API key needs `commerce.costs.view` (and `commerce.costs.edit` to set
  costs) in its scopes, and a custom role needs View costs / Edit costs under Roles & Permissions;
  without them cost fields drop out of responses and cost changes are refused. Superusers and
  administrators get both automatically.

### Added
- **Health warns when a scheduled task is failing.** It names the task with its error and when it
  last failed and succeeded, and clears on the task's next success. A check that can't be read now
  raises the overall status to a warning instead of reading healthy.
- **Scheduled Tasks shows when each task last succeeded and failed.** Utilities › Scheduled Tasks
  shows each task's last success and last failure, the error while it is failing, and the command
  that re-runs it. Run now says it doesn't clear a failure.
- **Manual discounts on orders.** On the new order page, give a discount on any item or on the
  whole order, as an amount off or a percentage, with a reason. Item discounts come first, then
  any discount code, then the order discount; shipping is never reduced. Each item shows its total
  line discount. The order page shows each discount with its reason, who gave it and when, and the
  timeline records every discount set or removed. Order totals list merchandise discounts, and a
  free-shipping saving appears under the total instead of in the sum. Invoices show each item's
  discount, with the same totals.
- **Manual discount limit.** Store settings › **Manual discount limit** caps how much of an
  order's merchandise staff can take off with manual discounts, per store: the server default, no
  limit, or a percentage (0% turns manual discounts off). Discount codes don't count toward it.
  Changing it needs Manage commerce.
- **View costs and Edit costs permissions.** Who can see and set product costs is now its own
  permission, separate from managing commerce. Superusers, administrators, and workspace owners
  and admins hold both by default; editing costs needs viewing them.
- **Costs follow those permissions everywhere in the admin API.** Staff without View costs get
  every product, order, stock and report response with cost fields removed, and any change that
  includes a cost, clearing one included, is refused. Thallo's own commerce routes apply the same
  rule. Inside a workspace, the workspace role decides.
- **Cost and barcode on product variants.** **Pricing & stock** has a **Cost** field (what one
  unit costs you; empty means unknown) and a **Barcode** field (up to 64 letters, digits or
  symbols). Receiving stock with **Received from supplier** can record a **Unit cost**. Without
  View costs the cost field isn't shown; with View costs but not Edit costs it's read-only, and
  saving a price or SKU never sends a cost.
- **Stock history on each product.** **History** on a variant lists every stock change with its
  reason and note, links sales and refunds to their orders, and can show only write-offs. With
  View costs it shows the unit cost recorded with each change.
- **Stock history page.** **Commerce › Stock history** lists every stock change across the store
  by date (UTC), reason or write-offs only, with a summary of all write-offs in the period by
  reason. With View costs it shows their value, or what's known of it.
- **Notes on stock changes.** Adjusting stock takes an optional **Note** (up to 255 characters),
  kept with the change in its history.
- **Cost of goods and gross margin on the dashboard.** With View costs, **Top products** shows each
  product's cost of goods and gross margin, or "—" with the reason when a figure can't be trusted.
  Periods with refunds made before refunds named their products show "—" for gross margin,
  because those refunds aren't assigned to products.
- **Refunds name what they refund.** **Issue refund** lists the order's items: enter how many
  came back and how much to refund for each, restock returned items line by line, and refund
  shipping separately, up to what's left of it. Refunds now count against each product's sales
  and cost in reports.
- **A deleted product's page says so.** Opening a product that was deleted (from its stock
  history, say) shows "This product no longer exists" instead of an error asking you to try again.
- **Scan to add items to an order.** The new order page has a scan box: scan a barcode or type a
  SKU and press Enter to add one unit. Scanning the same item again adds another, several matches
  ask you to pick, and a scan is never added twice, even when the connection drops.

### Changed
- **Requires glueful/commerce 1.22.** Orders now record each line's sales after discounts and
  excluding tax, costs follow staff permissions, refunds can restock line by line, and stock
  history names what moved. Updating runs four database migrations.
- **Requires glueful/framework 1.107.** Scheduled tasks get stable ids and report each run's
  outcome, which the Health check and the Scheduled Tasks page read. Updating runs one more
  database migration.

## [1.0.0-beta.113] - 2026-12-07 — Developer Preview

Prices can include tax. Each workspace chooses whether the prices it enters include tax, and the
storefront, checkout, orders and invoices say so.

### Added
- **Prices can include tax, per workspace.** Store settings › Prices include tax: the prices,
  fixed discounts and shipping rates you enter include tax, which checkout takes out instead of
  adding (a 12.00 item at 20% costs 12.00, 2.00 of it tax). Off unless
  `COMMERCE_TAX_PRICES_INCLUDE_TAX` says otherwise; turning it on doesn't change product prices,
  so check them. Past orders keep the mode they were placed under. Cart and checkout show the
  tax a total includes instead of adding a Tax line. Product prices say "incl. tax". Orders,
  drafts and invoices placed that way show the tax they include, and the product form's price
  fields say whether they include tax.

## [1.0.0-beta.112] - 2026-12-06 — Developer Preview

A security release. Administrators lose the ways they could raise their own access, public APIs
Thallo does not use are off, and API keys and webhooks can belong to one workspace. Administrators
can now manage webhooks, and a new install runs `thallo:provision` again.

### Changed
- **Requires glueful/framework 1.106 and the current extensions:** aegis 1.17, audit 1.5,
  commerce 1.18.1, email-notification 1.15.1, i18n 1.3, import-export 1.3, media 1.2.1,
  meilisearch 2.1, payvia 2.11, subscriptions 2.6.1, tenancy 2.6 and users 2.7. The update brings
  their fixes, below.
- **A stock adjustment's reason is picked from a list.** Commerce now accepts only its listed
  reasons (Received from supplier, Damaged, Expired, Lost, Count correction and the rest), each
  for an addition or a removal, so the product editor offers the ones that fit the change instead
  of a free-text field that a typed reason would fail.
- **Administrators can manage webhooks.** Developers › Webhooks now needs the new
  `webhooks.view` and `webhooks.manage` permissions instead of `system.config`, which only the
  superuser held and which also opens the extension manager. Administrators, workspace managers
  and superusers get both. With workspaces on, a workspace's owners and admins hold them there, and
  anyone without `tenancy.manage` sees, changes, tests and retries only the webhooks of the
  workspace they are working in; a webhook they create belongs to that workspace.
- **Account emails name the site as `APP_NAME`.** Verification and password-reset subjects said
  "Glueful Application" when nothing named the site; they now use `APP_NAME` from `.env`.

### Security
- **Administrators can no longer raise their own access through the roles API.** The roles screen
  called the RBAC extension's `/rbac` routes, which checked only that the caller could edit roles.
  An administrator could give the administrator role `system.config`, remove the superuser's role,
  change their own roles and create roles above their own level. Roles and permissions now change
  through `/v1/admin/rbac`, where only the superuser changes roles at or above an administrator's
  level. Anyone else changes only roles below their own level, grants only permissions they hold,
  and never changes their own access. The `/rbac` routes are off. Refusals are 403s, recorded in
  the audit log.
- **APIs Thallo does not use are off.** Generic table access at `/v1/data/{table}`, Meilisearch's
  `/api/search`, Payvia's `/payvia/plans` and `/payvia/invoices`, and the subscriptions engine's
  own `/subscriptions/plans` are no longer registered. They answered to a permission check alone,
  outside Thallo's workspace and capability rules.
- **`RENDER_DB_TEMPLATES=false` removes the template editor's routes on a site with a cached route
  table.** The routes were kept until the route cache was cleared.
- **A webhook can be limited to one workspace.** Developers › Webhooks gains a Workspace choice:
  "All workspaces" (the default, and every existing webhook) receives matching events from every
  workspace; a chosen workspace receives only events raised in it, including queued and retried
  deliveries. The workspace is set when the webhook is created and can't be changed. Choosing one
  needs `tenancy.manage` and an active workspace. Creating a webhook no longer accepts a raw
  `binding`, which skipped those checks; send `workspace_uuid`. The list filters by workspace and
  shows a deleted workspace as deleted, with its identifier.
- **The framework's `/v1/webhooks` API is off, and no webhook or API key can be bound to a missing
  or inactive workspace.** That API managed the same webhooks as the admin but took a raw binding
  without Thallo's checks. Binding a webhook or key now needs an existing, active workspace
  however it is created (framework 1.106, tenancy 2.6).
- **An API key bound to a workspace works only in that workspace.** Content delivery, search and
  the collections API now check a key's workspace as the admin API does. Another workspace's host,
  or an `X-Tenant-Id` naming another workspace, is refused (403). A key stops working while its
  workspace is inactive, or once its owner is no longer a member of it, unless the owner holds
  `tenancy.access_any`. With workspaces on, the collections API refuses a key that is not bound to
  a workspace. A key's workspace is set when the key is created and can't be changed; rotating a
  key keeps it, and deleting a workspace revokes its keys.

### Fixed
- **A new install runs `thallo:provision` again.** With this framework, an extension that fails
  while starting up stops the whole app, and the email extension failed when `APP_KEY` was empty,
  so a fresh install could not run the command that generates the key. email-notification 1.15.1
  needs the key only to save or read the SMTP password.
- **A new install's docs sync recovery and cleanup run.** Provision registers both scheduled
  tasks in the same run that generates `APP_KEY`, but it registered them before it could use the
  new key, so they were stored unsigned and the scheduler refused them on every run until the next
  provision. Provision now uses the keys it just wrote for the rest of the run.
- **A cart holding a product that was archived or deleted opens without it.** The cart, the
  mini-cart and checkout failed with an error for every shopper holding that product; the line is
  now removed and the cart and checkout pages say an item is no longer available.
- **The route table is compiled once, not on every request.** The table saved after each boot
  was keyed differently from the one the next boot looked for, so none was ever reused.
- **Editing a user to an email or username another account has says so.** It fell through to the
  database and failed without the field message.
- **Large images get their thumbnails and resized copies.** Images over 2048 px wide or tall were
  refused by the resizer, so they had no library thumbnail and no smaller copies for the site.
- **Paystack webhooks are checked against their signed timestamp.** With a `whsec_` signing
  secret in Settings › Payments, a webhook replayed more than five minutes later is refused, and a
  restricted `rk_` key no longer breaks webhook checks. A retry after Paystack's "reference not
  found" no longer fails every later attempt.

### Upgrade Notes
- `composer update glueful/thallo-core -W && php glueful thallo:provision`, then
  `php glueful queue:restart`. Provision runs the new migrations: Commerce's stock locations, cost
  and barcode columns, the API-key and webhook binding columns, and the webhook permissions
  for administrators, workspace managers and superusers. Commerce's stock-locations
  migration backfills stock levels, so run it with no stock being written (not as a rolling
  deploy).
- **Set `APP_NAME` to the site's name** in `.env`, or account emails say "Thallo".
- **Workspace plans set with dates and no payment provider now lapse on those dates.** A plan
  whose trial or period end has passed drops to the default plan at once. Thallo's own plan
  assignment writes no dates; to keep the old behaviour while you check, set
  `SUBSCRIPTIONS_LAPSE_UNBILLED_PERIODS=false`.
- `queue:scheduler run` now exits non-zero when any scheduled job fails, so a cron monitor that
  alerts on the exit code reports those failures. In production the Health page shows "Database
  error" or "Cache error" without the detail, which goes to the framework log.
- **The `/rbac` routes are off.** A script or integration that calls them must move to
  `/v1/admin/rbac` (roles, a role's permissions, permissions, a user's roles and direct
  permissions), which applies the rules above. To restore the unrestricted routes, set
  `AEGIS_ROUTES_ENABLED=true`.
- **`/v1/data/{table}`, `/api/search`, `/payvia/plans` and `/payvia/invoices` are off.** To serve
  one again, set `RESOURCE_ROUTES_ENABLED`, `MEILISEARCH_ROUTES_ENABLED` or
  `PAYVIA_BILLING_ROUTES_ENABLED` to `true`. The subscriptions engine's `/subscriptions/plans`
  stays off; manage plans at `/v1/admin/subscriptions/plans`.
- **`/v1/webhooks` is off.** A script that manages webhooks through it must move to
  `/v1/admin/webhooks`, or set `WEBHOOKS_ROUTES_ENABLED=true`. Webhooks are sent either way.
- **Existing webhooks stay on "All workspaces".** For one that serves a single workspace, create a
  new webhook for that workspace, then disable or delete the old one: otherwise both keep receiving
  that workspace's events.
- **API keys bound to a workspace need `thallo:provision` before they work again.** Until provision
  copies each key's workspace onto the key, a key bound to a workspace is refused by content
  delivery, search and the collections API (the admin API is unaffected). Provision reports each
  key it could not copy, with the reason (its workspace was deleted, say); create a new key for
  that workspace and revoke the old one.
- **A key's workspace can no longer be changed** (`PATCH /v1/admin/api-keys/{uuid}/tenant` is
  gone). Create a new key for the other workspace, then revoke the old one.
- **Check workspace API keys owned by people who have left the workspace.** Such a key now stops
  working unless its owner holds `tenancy.access_any` (superusers and workspace managers).
- `LOG_MAX_SIZE` and the `weekly` and `size` rotation strategies are no longer read: logs rotate
  `daily` or `monthly`. App errors are written to `error-*.log`.

## [1.0.0-beta.111] - 2026-11-25 — Developer Preview

Documentation from GitHub moves to the docs pages list, and Release no longer stops a sync that is
only waiting for its worker.

### Changed
- **Documentation from GitHub moved to the docs pages list.** It was a card under Settings ›
  Import / Export; now a bar above the docs section's pages says what they were synced from and
  whether the repository has moved, with **Sync now**, and **⋯** opens the history, Preview and the
  source. A docs section with no source shows **Sync from GitHub** there.

### Fixed
- **Release no longer stops a sync that is only waiting for its worker.** It was offered the moment
  a sync started, so pressing it ended a sync that had not begun ("Interrupted after 0 pages"). It
  now appears only when no worker has taken the sync two minutes after it started, or its worker
  stopped reporting in for two minutes, and the server refuses it otherwise.

### Upgrade Notes
- `composer update glueful/thallo-core -W && php glueful thallo:provision`, then
  `php glueful queue:restart`. Nothing else to run: the sync's source and history are kept, and
  the bar appears on the docs pages list of the type the source imports into.

## [1.0.0-beta.110] - 2026-11-25 — Developer Preview

A site's documentation can follow a public GitHub repo: set it up once, then Sync now. Check for
updates from the sidebar version; a failing queued job stops after the attempts it is allowed.
Requires glueful/framework 1.93.1.

### Added
- **Documentation from a GitHub repo.** Settings › Import / Export can follow a public GitHub
  repo's docs folder, at its latest release tag or a branch: **Sync now** brings the pages to it,
  **Preview** shows what would change, and the card keeps each sync's outcome and pages. It says
  when the repo has moved since the last sync. `thallo:provision` schedules the recovery of a sync
  whose worker died. See [a documentation section on your site](../documentation-sites.md).
- **Check for updates from anywhere in the admin.** Clicking the Thallo version at the foot of the
  sidebar opens **Check for updates**, with when the site last checked. It was only on Utilities ›
  Health, so finding out about a release before the daily 04:00 check meant knowing to look there.

### Fixed
- **A queued job that keeps failing stops after the attempts it is allowed.** On the database queue
  (Thallo's default) every failing job ran once more than its limit: a job allowed one attempt was
  retried once. Requires glueful/framework 1.93.1, which the update brings.
- **A Markdown import of an empty folder is refused.** It reported every page as gone; now it says
  the folder holds no Markdown files and writes nothing.

### Upgrade Notes
- `composer update glueful/thallo-core -W && php glueful thallo:provision`, then
  `php glueful queue:restart`. Provision runs the new migration (the docs sync's tables) and
  registers its two scheduled tasks, `docs_sync_recover` and `docs_sync_prune`, in the scheduler's
  database store; with that store off it says so.
- Documentation from GitHub runs on the `import-export` queue: the documented worker command already
  takes it. A stuck sync is picked up again by the scheduler, so keep `queue:scheduler run` in cron.
- On the database queue, a job that keeps failing now runs `--tries` times, not once more.

## [1.0.0-beta.109] - 2026-11-25 — Developer Preview

Resized images are made once, at upload, and kept, so no visitor waits for one; images on cloud
storage can load straight from the bucket; renaming a file no longer counts as changing it.
Requires glueful/framework 1.93.

### Changed
- **Resized images are made once, at upload, and kept.** Each width a page or the media library asks
  for was rendered on its first request (about a second) and held in the app cache for a week, then
  rendered again. With glueful/framework 1.93, each copy is a file beside its image under
  `_variants/`, kept until the image changes, and the queue worker makes every width the theme's
  srcsets and the media library use (160 to 1920 pixels, in the image's own format and WebP) as soon
  as a JPEG, PNG or WebP image is uploaded, so no visitor waits for one. **Optimize image** queues
  them again for the smaller file. `UPLOADS_PREGENERATE_VARIANTS=false` leaves copies to be made on
  request. That is twenty copies per image, and at most 32 are kept. Existing installs get this too:
  Thallo applies it unless a site's `config/uploads.php` sets its own `pregenerate` block.
- **Images on cloud storage can load straight from the bucket.** With `glueful/storage-s3` (and R2,
  MinIO, Spaces or Wasabi through it), `glueful/storage-gcs` or `glueful/storage-azure`, setting
  `UPLOADS_VARIANT_REDIRECT_TTL=3600` answers a public image's stored copy with a redirect to a
  signed URL instead of streaming it through PHP. Off by default.

### Fixed
- **Renaming a file in the media library no longer counts as changing it.** A new title moved the
  file's version, so its page URLs changed (browsers and a CDN fetched it again) and every resized
  copy was made again. Only replacing the file, or **Optimize image**, does that now.

### Upgrade Notes
- `composer update glueful/thallo-core -W && php glueful thallo:provision`, then
  `php glueful queue:restart`. Requires glueful/framework 1.93, which the update brings.
- Copies are made at upload by a queue worker taking the `default` queue; without one they are made
  on first request, as before. Images already in the library are not backfilled: each width is made
  on its first request and kept from then on.
- Resized copies now take disk space under `_variants/` beside your uploads (twenty per image from
  the upload, at most 32) instead of app cache memory, and are part of what `storage/uploads/`
  backups carry. Nothing to add to `config/uploads.php`.

## [1.0.0-beta.108] - 2026-11-19 — Developer Preview

Text on a White or Black background is readable in both colour modes: a white card no longer shows
dark mode's near-white text. Requires glueful/framework 1.92.

### Fixed
- **Text on a white or black background in the other colour mode.** A block set to the White
  background kept dark mode's near-white text, so in dark mode it was light grey on white (and a
  Black background had dark text in light mode). Inside a White background (a block's or a hero
  aside's) the light palette now applies, and inside a Black one the dark palette, whatever the
  visitor's mode: text, muted text, lines, surfaces and the accent. A site's own colours apply to
  both. Theme authors: see THEMING.md §8.2a; the style artifact is recompiled (compiler version 33).

## [1.0.0-beta.107] - 2026-11-10 — Developer Preview

Faster images: a JPEG or PNG on a page is also offered as WebP at the size it is shown, the logo and
the shop load sized copies instead of each full upload, and every such image URL can be cached for a
year by browsers and a CDN. Also **Order** and **Push** set per device. Requires glueful/framework
1.92.

### Added
- **Images in WebP, at the size they are shown**: a JPEG or PNG on a page is also offered as WebP
  at every width (`?width=…&format=webp`), in a `<picture>` beside the `<img>`, which keeps the
  upload's format for a browser that cannot read WebP. A PNG photo's copy is often a tenth of the
  size. It needs an image driver that writes WebP and `webp` in
  `uploads.image_processing.allowed_formats`; without either, nothing changes. The site logo, the
  shop's product cards, a product page's image and its thumbnails, which loaded each full upload,
  now load sized copies too: a header logo is a few kilobytes on every page instead of the file you
  uploaded. Template authors: `media_image()` returns `webp` beside `src` and `srcset`, and
  `site_logo_image()` is new; `<picture class="thallo-picture">` is `display: contents`, so layout
  and selectors see the `<img>` as before.
- **Images cached for a year**: every image URL from `media_image()`, the site logo and the shop
  names the file's version (`?v=`), which glueful/framework 1.92 answers with
  `public, max-age=31536000, immutable`. Browsers stop asking again for images they already have,
  and a CDN can serve them. Replacing an image changes its URL, so no one sees the old copy.
  `media_url()` and the Delivery API's asset `url` stay plain. Behind Cloudflare, add one Cache Rule
  for `/v1/blobs/` (see the media guide) so images are served from Cloudflare instead of your
  server.

### Changed
- **Requires glueful/framework 1.92**, which also keeps private files out of shared caches.
- **Order and Push are per device**: a block's **Order** and **Push** (Layout tab, As an item)
  change the screen size being edited and no other. A Desktop or Tablet value is no longer copied
  to phones, and a Mobile or Tablet value no longer reaches the wider sizes: each wider size without
  a value of its own is saved with the one it showed. Putting a header's menu button first on Mobile
  leaves Tablet and Desktop as they were. Every other setting keeps the 1.0.0-beta.105 rule.

## [1.0.0-beta.106] - 2026-10-14 — Developer Preview

Updating from the admin without the setup: where PHP-FPM can write the site's code, the same thing
installing extensions needs, the Update button needs only `THALLO_ADMIN_UPDATES=true` and a provision.
Also padding for the menu button, a Container overlay in any palette colour, and a side gutter for
the search page on a phone.

### Added
- **Updating from the admin in simple mode**: where PHP-FPM can write the site's code — what
  installing extensions from the admin already needs — turning it on is `THALLO_ADMIN_UPDATES=true`
  and `php glueful thallo:provision`. Thallo detects it from what PHP-FPM can write. Pressing
  **Update** starts the runner in the background from PHP-FPM, as the extension store runs
  Composer, so there is no cron line, no restart to confirm, no deploy user and no folder modes.
  PHP-FPM can already write the code on such a server, so the separation those steps enforce
  protected nothing there. The backup, the closed site during the
  swap and the automatic rollback stay. The release is checked from PHP-FPM through `BASE_URL`
  when it can be reached, from the command line otherwise. Servers with a separate web user keep
  the cron runner and every check. Provision now also adds the update guard's include to
  `public/index.php` and `glueful` on installs made before 1.0.0-beta.102.
- **Padding for the menu button**: the Navigation block's **Menu button** section has **Padding**,
  per side and per screen size, the room between the bars and the button's edge. Unset sides keep
  the theme's. A provision adds it to existing Navigation block types.
- **A Container's overlay in any colour**: the Style tab's **Overlay** gains **Colour**, and the
  section an **Overlay colour**, any colour of the site's palette, Brand colours included, so a
  colour the palette lacks is added in Appearance with its hex value. Overlay stays per screen size
  (Colour on Mobile, None on Desktop); the colour is one for every size. Settings version 23;
  StyleCompiler 32.

### Fixed
- **A second PHP-FPM on the server no longer blocks `confirm-restart`**: with a separate web user,
  the restart check counted every PHP-FPM on the server, so one serving something else, such as a
  control panel's own, held it back until restarted. It now counts only the PHP-FPM that answers
  for the site and that PHP-FPM's workers, and every PHP-FPM when that one cannot be told apart.
- **The search results page on a phone**: `/search` has a side gutter, as the shop's pages do. On a
  phone the heading, field and results ran to the screen's edges.

## [1.0.0-beta.105] - 2026-10-13 — Developer Preview

Phones and tablets: a page designed on Desktop keeps its spacing and columns on smaller screens, a
Container's overlay can be set per screen size, a large header logo fits a phone's header row, and
the menu button follows the header's text colour.

### Added
- **A Container's overlay per screen size**: the Style tab has an **Overlay** section, Overlay
  (None, Light, Dark) and Overlay opacity (25%, 50%, 75%), each set per screen size, so a photo
  behind text can be darkened on phones and left clear on a wide screen. Where a size has a value it
  wins over the block's Overlay fields, which keep working at every size; a nested container never
  takes the overlay of the one around it. Settings version 22; StyleCompiler 31.

### Changed
- **A page designed on Desktop keeps its design on phones and tablets**: the editor opens on
  Desktop, and a setting given a value there was saved for Desktop alone, so phones and tablets
  got none of it: no side margins, no padding, no columns. Now the first value a setting gets on
  Desktop or Tablet, when the block has none for it at any width, is saved for every width, and the
  width you were on keeps its own copy, so changing it later on Mobile leaves Desktop as it was.
  The same holds in a header's or footer's Style tab. Pages saved before keep their values: fix one
  by setting the value on Mobile, or with **Apply to all breakpoints**.
- **A large header logo fits a phone's header row**: on a phone a Large logo in the header is drawn
  at the Medium height, and no header logo is wider than 40% of the screen. Before, a wide Large
  logo pushed the last icon (often the cart) onto a second line.

### Fixed
- **The menu button follows the header's text colour**: with no style of its own, a phone or
  tablet's menu button drew its bars in the theme's dark ink, so they all but vanished on a dark
  header while the search and cart icons beside it were light. They now take the text colour around
  them. A Navigation block's **Menu button** section still sets its own colour.

## [1.0.0-beta.104] - 2026-10-13 — Developer Preview

Check for updates from the admin: Utilities → Health asks Packagist on demand instead of waiting
for the daily check. Provision now clears `SETUP_TOKEN` once setup has run.

### Added
- **Check for updates from the admin**: Utilities → Health has a **Check for updates** button that
  asks Packagist now instead of waiting for the daily 04:00 check, and says whether a newer Thallo
  is out, you are on the newest version, or Packagist could not be reached. The Home card, the
  sidebar and the nav badge follow straight away. New endpoint `POST /v1/admin/update-status/check`
  (`system.access`, six a minute per user); the update status gains `failedAt`.

### Fixed
- **`SETUP_TOKEN` no longer stays in `.env` after setup**: provision, and so every update, blanks it
  once setup has run, and no longer creates a new one each time it runs. Provision also stops
  printing the "create the first admin" link once setup has run. Before, a site whose PHP-FPM
  cannot write `.env` (code owned by another user) kept the token, and on every site a later
  provision put a fresh one back. The token was already unusable after setup, which locks itself.

## [1.0.0-beta.103] - 2026-10-13 — Developer Preview

Arrange the header on phones: the menu button can sit before the logo, a block can be pushed or
centred in the row, and the menu button has a Style section of its own. A phone's open menu is now a
panel under the header.

### Added
- **Arrange the header on phones, and style its menu button**: two settings in a block's Layout tab,
  under **As an item**, both per screen size. **Order** (`layout.order`: First, Default, Last) moves
  a block to the front or the back of its row, so the menu button can sit before the logo on phones
  and the links after it on wider screens. **Push** (`layout.push`: None, Space before, Space after,
  Both sides) gives the row's free space to one side of a block or both; Both sides centres a logo
  between the button and the icons. A Navigation block's new **Menu button** section styles the
  button itself: the icon's colour, background, border, corners and **Icon size** (Small, Medium,
  Large). Settings version 21; StyleCompiler 30.

### Changed
- **A header's phone menu opens as a panel under the header**: the open menu now drops down over the
  top of the page, in the header's colour, and the header row stays where it is. Before, it pushed
  the page down and took the row with it, so blocks after the Navigation block (a search or cart
  icon) dropped below the list. On phones the free space of the header row now goes after the logo
  rather than before the menu, which looks the same for a header of a logo, a menu and icons.

## [1.0.0-beta.102] - 2026-10-12 — Developer Preview

Update Thallo from the admin: on a single server an owner can press Update, and a separate runner
installs the release behind a verified backup and puts the old code back if it fails early. Also a
menu change that reaches the shop's pages, and editor sidebar tabs that show their whole labels.

### Added
- **Update Thallo from the admin** (off unless you turn it on): on a single server, an owner presses
  Update on the update notice. A separate runner, run by cron as the code owner, stages the release,
  closes the site, takes a verified backup, installs and provisions it, and checks that PHP-FPM
  serves it before reopening. A failure before the database could change puts the old code back;
  any later failure keeps the site closed and offers recovery at `/_update`. PHP-FPM only files
  requests: what the runner trusts lives in `.thallo-update/`, which only the code owner can read,
  and the runner checks every request against the installed version and your Composer setup. See
  *Updating from the admin* in the upgrading guide. The terminal upgrade is now `composer update glueful/thallo-core -W && php
  glueful thallo:provision`, followed by `php glueful queue:restart`.

### Fixed
- **A menu edit now reaches the shop's pages**: a menu shows on the shop's pages too (the shop, its
  categories and products), but a menu change cleared only the cache of the site's other pages. The
  shop kept the old menu until its own cache expired (an hour by default), so an item added to the
  header showed on `/about` and not on `/shop/categories/men`. A menu change now clears the shop's
  cache as a header or footer save already did.
- **The editor's sidebar tabs read whole**: with Publishing, SEO, Versions and Commerce side by
  side, the tabs overran the sidebar's width and every label was cut to an ellipsis ("Publishi…",
  "S…"). The tabs are now a size smaller and fit with room to spare.

## [1.0.0-beta.101] - 2026-10-11 — Developer Preview

A Feature with a headline: an optional short line above its title with its own lettering, a padding
for its marker, and an Appearance page that keeps its preview up to date when a contrast check comes
back empty.

### Added
- **A Feature can have a headline above its title**: a new **Headline** field (`headline`) shows a
  short line above the title ("ONLINE STORE"), edited in place on the stage like the title. The
  default theme sets it small, uppercase and spaced out in the accent. Its own **Headline** section
  in the Style tab sets its Typography, Text colour and the space below it. A Feature without one
  renders as before. `thallo:provision` adds the field and section to an existing site.
- **A Feature's marker has a padding**: **Padding** in the Style tab's Marker section
  (`marker.padding`) sets the room inside the icon chip or number badge, one value for all four sides,
  on the spacing scale and per screen size. A number badge given a Padding is its number with that
  padding all round instead of a fixed box. Settings version 20; StyleCompiler 29.

### Fixed
- **The Appearance page keeps following the form when a contrast check comes back empty**: an answer
  from the contrast check without its list of pairs now shows "The contrast checks are unavailable
  right now." Before, it broke the Contrast card, and with it every update of the page, so the
  preview stopped following the colours being chosen.

## [1.0.0-beta.100] - 2026-10-11 — Developer Preview

Hover for links, and finer edges: a linked Heading or Rich text block has a hover look, a link can
turn bolder or underline on hover, a Feature's number badge has its own lettering, and corners and
borders can take any set of sides.

### Added
- **A linked Heading or Rich text block has a hover look**: under the pointer, on keyboard focus and in
  the stage's Hover preview, a linked Heading's text and a linked Rich text block's text underline, and
  a tap on a phone leaves nothing behind. In the Style tab, a Heading's new **Link** section sets the
  link's text colour at rest and on hover. A Rich text block gains a hover text colour, which applies
  only while the block has a link. Because a Rich text block takes focus through the link that covers
  it, each hover utility also shows while a block's covering link (`.thallo-block-link`) has keyboard
  focus. `thallo:provision` adds the settings to an existing site.
- **A Feature's number badge has its own lettering**: a **Number** section in the Style tab sets the
  badge's Typeface, Font style, Weight and Transform. It shows only while the marker is a number, and
  the badge's size stays the marker's Size. A style part can now declare `when`
  (`{"field": …, "equals": …}`), and the Style tab shows its section only while that content field has
  that value. `thallo:provision` adds it to an existing site.
- **Round only some corners, and draw a border on any set of sides**: a **Rounded corners** setting
  beside Corners rounds the corners you choose (top left, top right, bottom right, bottom left, in any
  combination) and leaves the others square. **Border sides** now takes any set of sides instead of
  one. Both are toggles in the Style tab, every one on until you turn some off. Every block, part and
  region that has Corners has Rounded corners. Stored, each is one value naming the set (`corners`:
  `tl-bl`; `border.sides`: `top-bottom`); the old single sides keep their names, so existing pages
  render as before. Settings version 18; StyleCompiler 27.
- **A link can turn bolder or underline on hover**: the Hover state gains **Weight** and **Text
  decoration** (`hover.typography.weight`, `hover.typography.decoration`), shown under Typography
  wherever an element has them at rest: a Links link, a linked Rich text block, a product card's
  Title, a Button. A Heading's **Link** section gains Weight and Text decoration, at rest and on
  hover; on hover, Text decoration None takes away the underline the theme gives a linked heading.
  Like every hover value they show under the pointer, on keyboard focus and in the stage's Hover
  preview, never after a tap. `thallo:provision` adds the Heading's to an existing site. Settings
  version 19; StyleCompiler 28.

### Fixed
- **A linked Heading's underline no longer stays after a tap on a phone**, and the stage's Hover preview
  now shows it.

## [1.0.0-beta.99] - 2026-10-10 — Developer Preview

Links that work as typed: a Heading or a Rich text block can be a link, a link typed without
`https://` leaves the site instead of finding nothing, and phone (`tel:`) and text (`sms:`) links
are kept.

### Added
- **A Heading or a Rich text block can be a link**: both gain **Link** (`url`) and **Open the link in
  a new tab** (`new_tab`). A Heading's text becomes the link. A Rich text block is covered by one, named
  by its text, while the links inside its text stay clickable above it. The URL goes through
  `safe_url`, so an unsafe one leaves the block as it was. Animated text has no link. A rich-text block
  with these two fields is still edited as text in place: the prose convention (one rich-text field)
  now allows a `url` string and a `new_tab` boolean beside it, in the admin and on the server alike.
  `thallo:provision` adds the fields to an existing site.

### Fixed
- **Links typed without a scheme now leave the site**: in a rich-text link box, on the stage or in the
  panel, `www.example.com` or `example.com/shop` is linked as `https://…`, an email address as
  `mailto:…` and a phone number as `tel:…`. Typed as it was, a bare domain was a page on your own site,
  and a click on it found nothing. A leading `/`, `#` or `?` and anything with a scheme stay as typed.
- **Phone and text links work**: `tel:` and `sms:` links are kept in rich text, pass `safe_url` (so a
  Button, a Links item or any block URL can call or text a number) and are accepted on the stage.
  Before, the link was removed when the page rendered and its text showed as plain words.

## [1.0.0-beta.98] - 2026-10-10 — Developer Preview

Your own colours: a Custom neutral for the backgrounds, text and borders, brand colours you add up
to your host's limit and pick by name in every block's colour picker, and contrast checks of the
pairs they make — with Appearance split into tabs: Theme, Colours, Design, Typefaces, Logos & site
icon.

### Added
- **Custom palette settings**: General settings gain a Custom neutral (`theme_neutral: custom` with six
  hex colours in `theme_neutral_custom`), a dark-mode base family (`theme_dark_base`) and brand colours
  — a list you add to with **Add colour**, up to your host's limit (`THALLO_BRAND_COLORS_MAX`, default
  3, 0–12; 0 turns them off), stored as `theme_brand_colors`. Each colour keeps a permanent id, never
  given to another colour, so a cleared colour's references stay unavailable rather than taking a
  later one. A save names the revision it was edited from: one made from an older list is refused
  (409) instead of overwriting someone else's change, and a save or a Clear answers with the list it
  wrote.
- **Brand colour tokens**: `brand-N` and its `-contrast` text colour for any id `N` from 1 to 9999 are
  site-controlled colour names. Their values come from Appearance; a theme that maps one has the
  mapping ignored, and the Doctor warns. Their utilities come from a per-workspace colours stylesheet,
  so the shared theme stylesheet carries none (StyleCompiler 25).
- The site's palette is emitted with its colours: the Custom neutral's six values in light mode, the
  dark-mode base family in dark mode, and each configured brand colour with a derived dark value and a
  black-or-white text colour.
- **A cleared brand colour applies no colour**: a block, part, hover state, page, layout frame or region
  style naming a brand colour that is not configured renders as if it never set that colour — a style
  class's value or the theme default shows through, and a hover colour leaves the resting colour in
  place. Animated text's colour fields follow the same rule. The palette enters the page cache key.
- **Restore to draft happens on the server**: the Versions tab names the version, the form asks before
  it replaces the draft (and any unsaved changes), and the server restores it
  (`POST /v1/admin/entries/{uuid}/draft/{locale}/restore`), so a restored brand colour that has since
  been cleared stays on its block through later saves, undo and redo. Editors adopt the
  colours a save's palette normalisation changed without losing an edit in progress, and apply each
  completed brand colour replacement to their undo history once, in order
  (`GET /v1/admin/appearance/palette/replacements`); an editor left open past the 90-day replacement
  history asks to be reloaded.
- **Clearing a brand colour checks where it is used**: `DELETE /v1/admin/appearance/palette/brand/{id}`
  clears it only when no draft, current publication, region, layout, saved section or style class
  names it (409 with the usage otherwise, and 409 when it is already cleared; historical versions
  never block); a cleared colour keeps its name, so a page still naming it can say which colour it
  was. While a replacement runs, the colour it replaces cannot be renamed, re-coloured or cleared and
  the colours it writes to cannot be cleared (409). `POST /v1/admin/appearance/palette/preview` returns the contrast checks for unsaved
  palette values. Palette changes take the palette row, so they never interleave with a save.
- **Replace a brand colour**: `POST /v1/admin/appearance/palette/brand/{id}/replace` starts a job that
  rewrites every current document naming the colour — drafts, current publications (as new versions,
  authored by whoever started it), regions and their own style, layouts and their frame, saved
  sections, style classes — to the chosen colour and its text colour to the destination's own pair (or
  `contrast_to`), then clears the colour; history is never rewritten. While it runs, editors saving the
  old colour store the new one. The job is resumable and cancellable
  (`/v1/admin/appearance/palette/jobs`, `…/{id}`, `…/{id}/cancel`, `…/{id}/resume`), runs in the
  workspace it was started in, and purges each rewritten page as it goes. Each version it appends is
  noted in the Versions tab ("Replaced Gold with Accent"), and its audit entry counts what it rewrote
  in each kind of document, across resumes, and how many older versions still name the colour.
- **Appearance › Colours**: Neutral gains **Custom — your own colours**: six hex colours
  (Background, Surface, Surface 2, Text, Muted, Line), pre-filled from the family you had the first
  time, a **Dark mode base** family (shown when the site has a dark mode) and **Reset to** the family.
  **Brand colours** are rows of a name and a hex: **Add colour** appends one (the count shows against
  the limit, "2 of 3"), a row's handle drags it to a new place in the pickers' order, an unsaved row
  has a remove button and a saved one **Clear**; one being replaced shows the replacement's progress,
  and one a replacement writes to says so. **Contrast**
  checks the text pairs of the unsaved palette in light and dark mode, warning under 4.5:1. The preview
  wears the unsaved palette. The style schema's palette says whether the site has a dark mode
  (`color_mode`).
- **Colour pickers show swatches and names**: every colour choice in the inspector, a style class and a
  colour content field shows its swatch and its name — your brand colours by the names you gave them,
  in their own **Brand colours** group in your order, their text colours under **Text colours**, with a
  **Manage brand colours** link to Appearance for whoever may change them. A cleared brand colour, or
  one being replaced, is not offered for new choices; a block still naming a cleared one says
  **Unavailable colour: Teal (removed)** (or **Brand 7** for an id never used here) — **No colour
  applied**, with **Choose another** and **Clear** — and one being replaced says what it is becoming. Inside a Style block that re-skins accent
  or neutral, the swatches are marked as the site's. A save refused because a colour has left the
  palette says so, refreshes the pickers and selects the block, in the design view, the header and
  footer, layouts, the content form and style classes.
- **Clear asks first**: clearing a brand colour in Appearance checks where it is used. Unused, it clears
  (saying how many older versions still name it). Used, it lists where — pages, header and footer,
  layouts, saved sections, style classes — and offers **Replace with…** a colour the rules allow; when
  that colour has no text colour of its own and something uses its text colour, it asks what text on it
  becomes and shows that pair's contrast in light and dark mode.

### Changed
- **Appearance is split into tabs** — Theme, Colours, Design, Typefaces, Logos & site icon — with
  the preview beside every tab. One Save still saves them all; a tab with unsaved changes or with a
  field a save refused shows a dot, and the open tab is in the address (`/appearance?tab=colours`),
  so Back and Forward move between tabs.
- `GET /v1/admin/render/style-schema` is readable by any style editor — `content.edit`,
  `content.manage`, `templates.manage` or `styles.manage` — and carries the site's palette (the brand
  colour limit, the brand colours in order with their states, cleared colours by name, swatches,
  labels, whether the reader may manage them, its generation and the recent replacements), which the
  colour pickers read; its colour vocabulary lists the configured brand colours after the theme's.

### Fixed
- Enabling multi-store tenancy no longer drops the header and footer's settings-schema stamp
  (`regions.schema_stamp`): the table rebuild kept every other column, and anything reading the regions
  as block documents — block migrations, the settings converter, brand colour usage — failed afterwards.
  A migration puts the column back on installs already retrofitted.

## [1.0.0-beta.97] - 2026-10-09 — Developer Preview

A Separator can be a short accent line, placed at the start, centre or end of its row.

### Added
- **A Separator can be a short accent line**: Length — Full width, Medium (8rem) or Short (3.5rem) —
  and Align — Start, Centre or End — for where a shorter line sits.

## [1.0.0-beta.96] - 2026-10-09 — Developer Preview

The Navigation block's Style tab styles the menu — its type, the space between items, the items and
their hover look, the current page's pill and the submenu — and the Style tab's Hover rows keep
their order.

### Added
- **The Navigation block's Style tab styles the menu**: Typography for every link, the Gap between
  items, and Menu item (with a Hover state), Current page — the pill — Submenu and Submenu item
  sections. The current page's look wins over the menu item's, under the pointer too.

### Fixed
- **The Style tab's Hover rows keep the Normal rows' order**: Background, then Text colour, then
  Border colour, in either state. Hover listed Text colour first, so a click meant for the
  background set the text colour.

## [1.0.0-beta.95] - 2026-10-09 — Developer Preview

The shop home and category layouts' card can show the product's tags.

### Added
- **A Product tags block for the shop home and category pages' card**: the product's tags as small
  labels under its name, as the Product grid's **Show tags** shows them, with **Show the categories
  too** and a Label section in its Style tab.

## [1.0.0-beta.94] - 2026-10-09 — Developer Preview

The shop home and category layouts' card gets the Product grid's options — an Add to cart button
block, picture options, Sale and New badges and Style sections — and a layout's Frame gets a page's
Styles. The shop's pages line up with the header's logo.

### Added
- **An Add to cart button block for the shop home and category pages' card**: a labelled button —
  Add to cart for a product with one variant, Choose options for one with choices, or a disabled
  Sold out — with a Button section in its Style tab, as on the Product grid.
- **The shop pages' Product tile has the Product grid card's options**: quick add and the wishlist
  hide apart; Image ratio, Image fit and zoom on hover; Sale and New badges; and Image, Quick add,
  Wishlist, Category chip and Badge sections in its Style tab.
- **The shop pages' Product list styles every card**: a Card section (background, border, corners,
  shadow, padding, opacity, hover) and a Card hover effect that lifts or shadows a card.
- **A layout's Frame has Styles**: Padding, Margin and Background, at each breakpoint, for every page
  of the kind — a page's own Styles, which still win where a page sets them.

### Changed
- **The shop pages' product pictures sit on the card as they are**: the tile's frame is
  transparent, as the Product grid's, until its Image section sets a background; the wishlist heart
  is an outline until saved.
- **The shop's pages sit in the theme's page box**: the shop home, its categories, a product and
  the wishlist take the theme's page width and side gutter, so their content starts where the
  header's logo does, as a page's blocks do — wider than before (72rem in the default theme, from
  64rem). A layout's Frame set to Full width now spans the page.

### Upgrade Notes
- `composer update && php glueful thallo:provision` adds the Add to cart button block and the
  Product tile's and Product list's new settings and Style tab sections. With workspaces on, also
  run `php glueful thallo:tenant:sync --all --kind=block_type`.

## [1.0.0-beta.93] - 2026-10-08 — Developer Preview

The Product grid is rebuilt: a source narrowed by categories and tags, cards rendered on the
server with display options, badges and a full Style tab, and add to cart as an icon or a button.
Saving a category, tag or attribute no longer hangs.

### Fixed
- **Creating, editing or deleting a category, tag or attribute no longer hangs** (glueful/framework
  1.88.5). The change was saved, but the request then looped until it ran out of memory, so the
  admin's button spun until the server or a proxy gave up (Cloudflare answers 524); a refresh
  showed the change. Thallo requires `glueful/framework ^1.88.5`.

### Added
- **Product grid display options**: show or hide the image, title, price, rating, categories, tags,
  add to cart and wishlist; the title's heading level (H3 by default). Cards show every category.
  A card's rating sits under the name and appears only once the product has a review; the price
  has the last line to itself. **Add to cart** is an icon on the picture (the default) or a button
  under the price, always visible: Add to cart, Choose options for a product with choices, or a
  disabled Sold out; the Style tab's Button section styles either.
- **Sale and New badges** on Product grid cards, with their own text, a New window in days, and a
  position.
- **Product grid Style tab**: Card, Image, Details, Title, Price, Meta, Button, Wishlist and Badge
  sections; the Card, Title, Button and Wishlist have hover looks, and the Card, Button and
  Wishlist opacity. The Image section sets the background of the frame around the picture
  (transparent until you set one); Details pads the text under the picture on its own, apart from
  the card's padding; Wishlist styles the heart apart from the cart button, an outline until saved
  and filled once saved, whatever its colours. The grid's own Gap sets the space between cards,
  across and down (1rem and 1.5rem until set).
- **Product grid card effects**: a **Card** group sets the hover effect (lift, shadow), the image
  ratio and fit, and image zoom on hover — only where the device can hover, and without movement for
  visitors who ask for reduced motion.
- **Block fields can show help text, and a field with server-provided choices is a dropdown or a
  multi-select (at most a set number)** in blocks, entries and collection rows alike; contributed
  block types can start a new block with default content.

### Changed
- **The Product grid is a source narrowed by categories and tags** (breaking): Source is All
  products, On sale or Manual selection; Categories and Tags are multi-select dropdowns (any of
  them, and both when both are set); Exclude out of stock; Order by newest, price or name;
  Products to show; Columns. Grids saved before this release must have their source and
  categories or tags chosen again.
- **The Product grid has no View all products link** (breaking): add a button or link beside the
  grid where the page needs one. `ProductGridView` no longer carries `viewAllUrl`.
- **Product grid cards render on the server, and the stage shows them.** The
  `/_shop/blocks/product-grid` endpoint and shop.js's grid loading are gone.
- **Pages holding a Product grid refresh with the catalog** on both the render and shop page caches,
  and a page rendered from a catalog that changed meanwhile is never served from the cache.
- **Shop blocks and pages no longer link the shop stylesheet themselves**: it arrives once, inside
  the theme stylesheet's `@layer theme`, instead of being downloaded a second time on every page
  holding a mini cart, wishlist link or featured product, and on every shop page.
- **Thallo requires `glueful/commerce ^1.14.0`**: the category page and the category layout pass
  the engine's list filters.
- **Commerce → Products: categories, tags and attributes are added and edited in a slide-over
  panel**, as are an attribute's values, instead of a form below the list.
- **The Categories, Tags and Attributes tabs of Commerce → Products are centred** like
  Settings → General; the tabs and the Products table stay full width.
- **Commerce → Products remembers its tab**: the open tab is in the address (`?tab=categories`,
  `tags`, `attributes`), so a refresh or a shared link opens the same tab.

### Upgrade Notes
- `composer update && php glueful thallo:provision`. Requires `glueful/commerce ^1.14.0`.
  Provision replaces the Product grid's fields with the new ones (the pack's definition owns
  them, so the old ones are removed) and gives it its starter content and Style tab parts.
- **A Product grid saved before this release must have its source and categories or tags chosen
  again**: the `category`, `tag` and `newest` sources and the `category_slug` / `tag_slug` fields
  are gone, and such a grid shows all products until edited.
- A theme that overrides `product-grid.twig` must be rewritten: the cards render on the server
  (see the default template); the `/_shop/blocks/product-grid` endpoint is gone.
- Thallo's templates no longer link `/_thallo/shop/shop.css` — it arrives in the theme stylesheet.
  A theme template that links it itself can drop the link: the file is served inside
  `@layer theme`, so the link changes nothing but downloads it a second time.
- Product grid cards name the product in an `h3` by default (the Block tab's **Title tag**).

## [1.0.0-beta.92] - 2026-10-07 — Developer Preview

The Feature block's icon can sit at the start, centre or end of its title and description, with
Align icon in its Style tab.

### Added
- **Align icon on the Feature block** (settings version 17), in its Style tab's Spacing section:
  where the marker sits against the title and description — Start, Center or End. Beside the text
  that is top, middle or bottom; above it, left, centre or right. It can differ per breakpoint. A
  Feature without it renders as before, with the marker level with the top of the text.

### Upgrade Notes
- `composer update`. Nothing else to run: Align icon belongs to the same Feature settings group as
  Space after icon, which the block already declares, so it appears in existing installs without
  `thallo:provision`; the compiled stylesheet regenerates on its own.

## [1.0.0-beta.91] - 2026-10-07 — Developer Preview

Buttons, links, social icons and File links can say what they look like under the pointer and on
keyboard focus, with a Normal / Hover switch in the Style tab and a live preview on the stage. The
Feature block gains its marker's colour, background and size, the space after its icon, and a
Description section. Line height Relaxed now changes the text. Run `php glueful thallo:provision`
after `composer update`; read the Upgrade Notes.

### Added
- **Opacity and a hover state in the style system** (settings version 15). Blocks can offer an
  Opacity setting and a Hover state: the text colour, background, border colour and opacity an
  element takes under the pointer and on keyboard focus. A hover value only exists beside the
  setting it changes, on the same part of the block.
- **Hover and Opacity on buttons and links.** A Button's control, each link of a Links block, the
  icon of a Social link (and a Social links row's Icon section, which every link inherits) and a
  File block's link can set what they look like under the pointer and on keyboard focus, and how
  opaque they are. A Social link's own hover value beats its row's, one value at a time.
- **The Style tab's Normal / Hover switch.** The Colours and Effects sections of a block, a part
  or a style class that offers a hover state switch between the resting look and the hover look; a
  dot marks a section with hover values set.
- **The stage previews the hover look while Hover is on**: every element the selected block owns
  for that section — each link of a Links block, each link of a Social links row — shows the
  theme's hover look and yours together, through edits and stage reloads, until you switch back to
  Normal, select another block or leave the Style tab.
- **A File block's link has its own Link section**: background, text and border colour, corners,
  size, padding, opacity and hover.
- **More Style settings for the Feature block** (settings version 16): the marker's Colour,
  Background and Size in its Marker section, beside Corners and Shadow; **Space after icon**, the
  space between the marker and the text, beside it or above it; and a **Description** section with
  the description's own Typography, Text colour and the space above it. The block's Typography
  styles the title. A marker background set here gets the same chip padding as the Block tab's.

### Changed
- **On phones and tablets, a tap no longer leaves a hover look behind.** The default theme's hover
  effects on buttons, Links block links, File links and social links (the lift, the tint, the darker
  text) now apply only where the device's main input can hover; keyboard focus behaves as before. The
  editor's Hover preview shows exactly what the pointer would.
- **Buttons no longer animate their hover for visitors who ask for reduced motion**, like the
  theme's other links already did; their hover colour, border and opacity now fade with the rest.

### Fixed
- **Line height Relaxed now changes the text.** It was 1.65, the default theme's own body line
  height, so a Rich text block (or any body text) set to Relaxed looked unchanged; it is now 1.75,
  between Normal (1.5) and Loose (1.9).

### Upgrade Notes
- `composer update && php glueful thallo:provision`. Provision gives existing installs the new
  settings: Opacity and Hover on Button, Links (each link), Social links and Social link (the
  icon), the File block's Link section, and the Feature block's marker, spacing and Description
  settings. Until then they do not show.
- A theme that overrides `blocks/feature.twig` adds `{{ style_classes('description') }}` inside the
  class attribute of `thallo-block-feature__description`, or the Description section has no effect
  there. The default theme now spaces a vertical Feature with `gap` alone (no margin under the
  marker); a theme rule that sets that margin adds to the new setting.
- Text set to Line height **Relaxed** is now drawn at 1.75 instead of 1.65 — a little more open,
  including headings set to Relaxed.
- A theme that overrides `blocks/file.twig` adds `{{ style_classes('link') }}` inside the class
  attribute of `thallo-block-file__link`, or the File block's Link section has no effect there.
- A custom theme's hover rules keep working on a pointer. For the editor's Hover preview to show
  them, and for them not to stay on a phone after a tap, write each in three branches: the pointer
  inside `@media (hover: hover)`, keyboard focus where the rule had it, and `[data-thallo-hover]`
  ([Hover rules in a theme](../reference/05-style-settings.md#hover-rules-in-a-theme)).

## [1.0.0-beta.90] - 2026-10-07 — Developer Preview

Each Social link has its own Icon section, and its Text colour now colours the icon. The Search
icon's panel shows suggestions and messages under the field again, and its arrow button keeps its
size. Run `php glueful thallo:provision` after `composer update`; read the Upgrade Notes.

### Added
- **Each Social link has its own Icon section** (Background, Text colour, Border, Corners, Size,
  Padding), so one icon can look different from the rest of the row. Where a link and its Social
  links block both set something, the link's value wins. `thallo:provision` gives an existing
  install's Social link blocks the section.

### Fixed
- **A Social link's Text colour colours its icon.** The theme's own grey on the link beat it.
- **The Search icon's panel shows suggestions and messages under the field.** They sat inside the
  field's row, squeezing the text box, so a message such as "Search is being rebuilt" appeared
  beside the input.
- **The arrow in the Search panel's button keeps its size.** Padding from the **Button** section
  squeezed it to a dot; the button now widens instead.

### Upgrade Notes
- `composer update && php glueful thallo:provision`. Provision gives existing Social link blocks
  their Icon section; until then it does not show.
- A Social link's icon now inherits its colour from the block, so a theme rule that coloured
  `.thallo-block-social_link__link` directly still wins over the block's Text colour; move such a
  rule to `.thallo-block-social_link`.
- A theme that overrides `search/_form.twig` or `blocks/search.twig` keeps the old panel layout
  until it copies the new templates (and the new `search/_suggestions.twig`).

## [1.0.0-beta.89] - 2026-10-07 — Developer Preview

The Search block and the results page get a finished default look, and the Search icon a Size
setting. Font style joins Typography, the Footer block's divider can be styled, and Social links
take their look from the Style tab. Blocks in the header and footer bars can be aligned
vertically. Run `php glueful thallo:provision` after `composer update`; read the Upgrade Notes.

### Added
- **Font style:** Normal or Italic, a Typography setting on every block and part that has
  Typography, and in style classes. Set once for every width. **Normal** takes the italic off text
  the theme sets italic.
- **The Footer block's divider can be styled.** A **Divider** group (Colour, Width, Style) styles
  the line under the footer's top section, and only that line: width **None** hides it.
- **Social links take their look from the Style tab.** The block's **Icon** section (Background,
  Text colour, Border, Corners, Size, Padding) styles every icon in the row at once. Settings
  version 14; style compiler 19. `thallo:provision` gives an existing install's Footer and Social
  links blocks their new settings.
- **The Search block and the results page look finished out of the box.** The field is one
  rounded control with a magnifier, a clear button and the Search button set into it, and an
  accent ring on focus; `/` jumps to it. The icon is a round button the size of the header's other
  icons, opening a panel under the header, or a sheet with Cancel across the top of a phone's
  screen. Suggestions are grouped by kind, each with its picture and price, the matching words
  highlighted, and **See all results** at the foot. The results page puts the query in the heading
  and the count under it, adds tabs for each kind that can be searched, and shows each result as
  one clickable row; empty and error states say what to do next. Everything follows the theme's
  colours and **Appearance › Corners**.
- **The Search icon's size is a setting:** **Size** in the Search block's **Icon** style section.

### Fixed
- **The Search icon lines up with the header's other icons.** It sat a few pixels high: its
  button stopped short of the row's height and left the line's spacing under the magnifier.
- **The Search field's label stays hidden on sites without Commerce.** The hidden "Search" label
  relied on a class only the shop stylesheet defined.
- **A Search block's Field styles apply to the whole field.** They now land on the rounded control
  rather than the text box inside it.
- **Blocks in the header and footer can be aligned vertically.** A block placed straight in the
  header or footer bar now has the Layout tab's **As an item** settings, so **Align self** lines it
  up (top, centre, bottom or stretch) beside its neighbours. They appeared only inside a Container
  before, though the bars lay their blocks out in a row like one.

### Upgrade Notes
- `composer update && php glueful thallo:provision`. Provision gives the Footer and Social links
  blocks their new style settings and every block with Typography its Font style; until then an
  existing install shows none of them.
- A Search block's **Field** styles now land on the whole rounded control instead of the text box
  inside it, so a background or border set there draws around the magnifier and the button too.
- A theme that overrides the Search block's or the results page's templates keeps its own
  markup; copy the new templates to pick up the new look.
- The template policy version is now 32 (`parent_style_classes()` joined the allowlist), so every
  saved template recompiles on its next render.

## [1.0.0-beta.88] - 2026-10-06 — Developer Preview

Mini cart, Wishlist link and Search take their look from the Style tab, with sections for their
panels, button and icon. Blocks can be added to a Footer block's sections from the Block tab, and
a Shortcode in the header or footer. Run `php glueful thallo:provision` after `composer update`;
read the Upgrade Notes.

### Added
- **Mini cart, Wishlist link and Search take their look from the Style tab.** Background, Text
  colour, Border, Corners and Shadow now apply to the Mini cart's button, the Wishlist link's link
  and the Search block's field; the Wishlist link and Search also take Typography. Spacing,
  Visibility and Layout stay on the block. Their other pieces have sections of their own in the
  Style tab: the Mini cart's drop-down (**Panel**), and the Search block's submit button
  (**Button**) and, in the icon display, its icon (**Icon**) and drop-down (**Panel**). A style
  class applies to the block, not to these sections. `thallo:provision` gives an existing
  install's blocks the new settings.

### Fixed
- **Style settings beat the shop's own stylesheet.** Shop blocks link the shop stylesheet
  themselves, and it was served outside the theme's cascade layer, so its rules beat any style
  setting: a Mini cart could not be given a background or a border. It is now served inside
  `@layer theme`, as the copy in the theme stylesheet already was, under a new fingerprinted URL.
- **The + buttons on a block's Block tab work on the Header & footer and Layouts pages.** Each
  list a block holds, such as a Footer block's top, copyright, links and social, or an Entry
  list's card, shows a + on the Block tab. On those two pages clicking it did nothing. It now
  opens the Blocks tab aimed at that list, as on the Design page, and the next block you click
  goes there.
- **A Shortcode block can be added in the header and footer.** The Header & footer stage refused
  any change containing a Shortcode whose name wasn't chosen yet ("name is required"), so adding
  one undid itself. The stage now accepts a block that is still being filled in, as the Design
  page does; Save still requires the name, since a saved region goes live. A Shortcode with no
  name also shows on the stage as an "Empty shortcode" box you can select, instead of nothing.

### Upgrade Notes
- `composer update && php glueful thallo:provision`. Provision gives the Mini cart, Wishlist link
  and Search blocks their new style settings; until then an existing install shows none of them.
- The shop stylesheet moves to a new fingerprinted URL, served inside `@layer theme`. A theme that
  relied on the old copy outranking style settings now sees the settings win, as they do for every
  other block.

## [1.0.0-beta.87] - 2026-10-06 — Developer Preview

A fix for the editor's stage: a block added with nothing in it, such as a Links block in a
footer section, is visible again. Read the Upgrade Notes.

### Fixed
- **A block added to the stage with nothing in it shows up again.** A block that draws nothing,
  such as a new Links block with no links, gets a dashed "Empty links — select it to add content,
  or delete it" box on the stage. The stage checked for that box on every update but measured the
  box itself, so it flipped on and off. Depending on how many updates followed, the block could
  vanish, and on the Regions page adding a Links or Social links block to a footer section looked
  like nothing had happened. The box now stays until the block has content.

### Upgrade Notes
- `composer update && php glueful thallo:provision`. The fix is in the stage script, which the
  site serves from the updated package; reload an open editor to pick it up.

## [1.0.0-beta.86] - 2026-10-06 — Developer Preview

A fix for beta.85: a Logos block no longer opens on 40px of space no setting could change. Read
the Upgrade Notes.

### Fixed
- **A Logos block no longer starts with 40px of space the inspector cannot change.** The theme gave
  the row of logos a top margin, even when the block had no title, and stacked it under a title's
  own bottom margin. It is gone: an untitled strip starts at its top edge, a title is spaced by its
  own margin, and the block's Margin top and Padding top decide the rest. A site that set Margin
  top to make up for it may want less now.

### Upgrade Notes
- `composer update && php glueful thallo:provision`. Provision republishes the admin into
  `public/admin`; skipping it leaves the admin asking for files that are not there.
- A Logos block now sits 40px tighter to whatever is above its logos. Reduce any Margin top added
  to make up for the old gap, and drop a `custom.css` rule that removed it.

## [1.0.0-beta.85] - 2026-10-06 — Developer Preview

Logo size, max width and gaps for the Logos block, and an Add media window whose Upload button can
be clicked again. Run `php glueful thallo:provision` after `composer update`; read the Upgrade
Notes.

### Added
- **Logo size, max width and gaps for the Logos block.** In the Style tab's new Logos group, Logo
  size is Small, Medium (today's size), Large or Extra large. Logo max width is Narrow, Medium,
  Wide or Extra wide: it caps each logo, so a long wordmark scales down whole while narrower logos
  are unchanged. Both can differ by screen width, both keep each logo's proportions, and a
  scrolling strip's repeated logos take them too. The Layout tab's Gap, Column and Row, sets the
  space between logos. Unset, it names the theme's own logo gaps. Settings version 13; style
  compiler 18. `thallo:provision` gives an existing install's Logos block the new settings.

### Fixed
- **The Upload button in the Add media window can be clicked again** after choosing an image for
  a field that takes several, such as Logos. The drop area kept a fixed height, so a tall preview
  spilled over the button and took its clicks. The area now grows to fit its previews.

### Upgrade Notes
- `composer update && php glueful thallo:provision`. Provision gives the Logos block its new style
  declaration (Logo size, Logo max width and Gap). Until then an existing install's Logos block
  shows none of them.
- Stored settings need no conversion: the Logos settings are additive (settings version 13), and
  the style artifact re-keys itself (compiler 18).

## [1.0.0-beta.84] - 2026-10-06 — Developer Preview

Letter spacing, text transform and text decoration for every block that shows text, and a
Separator whose border colour reaches its line. Run `php glueful thallo:provision` after
`composer update`; read the Upgrade Notes.

### Added
- **Letter spacing, Text transform and Text decoration** in Typography, after Line height, on every
  block and part that has Typography and in style classes. Each is set once for every width.
  Letter spacing is Tight, Normal, Wide or Wider. Normal overrides the theme's tracking, and
  Uppercase adds no spacing of its own. Text transform is None, Uppercase, Lowercase or Capitalize.
  Text decoration is None, Underline or Line-through, and sets only `text-decoration-line`, so the
  theme's decoration colour, thickness and offset stay. None writes an explicit `none`, which
  removes decoration set on the element itself but not an ancestor's. Use theme default restores
  the theme's value, and Remove lets a style class or the theme show through. Settings version 12;
  style compiler 16.

### Fixed
- **A Separator's border colour now colours its line.** The colour was set on the block, which has
  no border, while the line is drawn by elements inside it, so the line kept the theme's colour. It
  now lands on every line. The label and its icon also gain Typography: typeface, size, weight,
  line height, letter spacing, casing and decoration. `thallo:provision` applies the new
  declaration to an existing install, and a colour already chosen is kept.

### Upgrade Notes
- `composer update && php glueful thallo:provision`. Provision gives the Separator its new style
  declaration: its line takes the border colour and its label takes Typography. Until then an
  existing install's Separator line keeps the theme's colour.
- Stored settings need no conversion: the new Typography settings are additive (settings version
  12), and the style artifact re-keys itself (compiler 16).

## [1.0.0-beta.83] - 2026-10-06 — Developer Preview

Fixes for beta.82: uploaded fonts render on the site, and large background images load again
after their first view. Run `php glueful thallo:provision` after `composer update`; read the
Upgrade Notes.

### Fixed
- **Large images load again after their first view.** A resized copy over 1MB (a wide banner or
  background at 1536px and up, from an original over 2048px) was served once, then answered 500
  on every request after it: the Redis cache stored it but could not read it back. glueful/framework
  1.88.4 renders such a copy again instead, and stops storing what it cannot read. A copy over the
  cache's limit is now resized on each request.
- **An uploaded font now renders on the site.** Its files were uploaded private on an install whose
  default upload visibility is private, so the fonts stylesheet left their faces out and blocks set
  in the family showed its fallback. Adding a file to the library now makes it public, and
  `php glueful thallo:provision` makes the files of families added before this public.
- **The Typefaces card's header no longer wraps**: Add family is a single + button, named for
  screen readers and with its label as a tooltip.

### Upgrade Notes
- `composer update && php glueful thallo:provision`. Provision makes the font library's files
  public, so families added in beta.82 render; it reports how many files it changed. The update
  brings glueful/framework 1.88.4, which ends the 500s on large resized images.

## [1.0.0-beta.82] - 2026-10-05 — Developer Preview

Typefaces for every block that shows text, from a font library of your own: seven built-ins and
families added from `.woff2` files, read for the weights and styles they really draw. Appearance's
Custom fonts move into the library, open editors reload when the look changes elsewhere, and Black
joins the colour choices. Run `php glueful thallo:provision` after `composer update`; read the
Upgrade Notes.

### Added
- **A Typeface on every block that shows text**, in the Style tab's Typography group, and in style
  classes. Each target and part keeps its own — a card's title and its text can differ. The list
  shows each family in its own face, says which weights and styles it has, and marks the weights a
  family lacks. A removed or unknown family is named, renders as inherited, and offers Choose
  another, Clear and Restore.
- **A font library** under **Site › Appearance › Typefaces**: seven built-ins (Theme, Serif,
  Humanist, Geometric, Slab, Mono, System) and families you add from `.woff2` files, each file read
  for the weights and styles it really draws. Removing a family first lists every page, region,
  layout, saved section, style class and Appearance choice that uses it; Restore brings it back
  whole, and Delete permanently gives its files back. A font file a family uses can't be deleted
  from the media library.
- **Open editors stay current.** A change to the theme, Appearance or the font library — made in
  another tab, or by someone else — reloads the stage of every open page, header and footer, and
  layout editor, keeping unsaved work and undo history.
- **Black is a colour choice** for a block's Background, Text, Border and Aside panel colours, as
  `#000000` in light and dark mode alike, like White. A theme of your own that doesn't map
  `color.black` gets `#000000`.
- **`/v1/admin/fonts`** — list, add, edit, remove, restore, delete permanently, read again, usage,
  and usage counts for every family — and **`GET /v1/admin/render/appearance-fingerprint`**,
  which tells an open stage when to reload. Any editor can read the font list; usage and changes
  need `content.manage`. `DELETE /v1/blobs/{uuid}` refuses a font library file, as the media
  library does.

### Changed
- **Appearance's Custom picks Text and Headings from the font library**, with **Add a font…** to
  add one on the spot; the upload fields are gone.
- **The Theme face is always declared**, so a block set to Theme renders in the theme's own face
  even when the site's text uses another; it is still only preloaded when the site's text uses it.
- **A theme may declare its own face in `theme.json`** (`face`: family, stack, files) — what a block
  set to Theme renders in. Without it, Theme is the system stack; nothing else changes.

### Fixed
- **Images wider or taller than 2048px get thumbnails and resized copies again.** The media library
  showed a broken thumbnail for them, and a Container's background, or any responsive image made
  from them, did not load. Originals up to 6000px on either side are resized now — an ordinary
  banner or a phone photo — and `IMAGE_MAX_WIDTH`/`IMAGE_MAX_HEIGHT` still set the limit.

### Upgrade Notes
- `composer update && php glueful thallo:provision`, which adds the font library's tables and
  moves Appearance's Custom fonts into it.
- **Appearance's Custom fonts move into the font library.** `php glueful thallo:provision` turns
  the text and headings files you uploaded into font library families — "Site text", "Site
  headings", or one "Site font" when both were the same file — and Custom's Text and Headings
  then name them; until provision runs, a site using Custom shows the theme's own font. It runs
  once per workspace and never changes a choice you made since. The page changes in three
  deliberate ways: each file now declares the weight and style read from the file (not every
  weight from 100 to 900), the family is named by its library ID, and an uploaded font is never
  given a faked bold — headings in a single-weight file show that weight, as the file draws it.
- **Themes:** the default theme reads `--font-synthesis-body` and `--font-synthesis-display`, which
  Appearance sets so an uploaded family is never given a faked bold. A theme of your own keeps
  working without them; add them where it sets `font-family` (see the theme guide) to match.
- **Themes with their own `layout.twig`:** the font library's faces arrive in a new stylesheet,
  `fonts_stylesheet_url()`. Link it after `settings_stylesheet_url()`; until you do,
  `theme_colors_style()` links it for you.

## [1.0.0-beta.81] - 2026-10-04 — Developer Preview

Search, on the site and across kinds: a Search block (a field, or an icon that opens one, header
ready), a `/search` results page, and products found alongside pages, with Settings › Search to
watch and rebuild the index. Indexing now runs in the background on the queue and the scheduler.
Run `php glueful thallo:provision` after `composer update`; read the Upgrade Notes.

### Added
- **A Search block**: a search field, or an icon that opens one. It can sit in the header, and its scope
  chooses all results or one kind (pages, products). It hides itself when its scope isn't available.
- **A `/search` results page** in the theme, with clear messages for no results, an unavailable scope,
  rebuilding and too many searches. It works without JavaScript.
- **Products appear in search** when Search and Commerce are both on, always showing the current name,
  price and picture.
- **Settings › Search** shows each kind's index status, progress and last error, with Rebuild
  buttons, and says when background processing isn't running. Extensions › Capabilities shows
  Search's state.
- **`/v1/search` gains `kind` (`all`, `products`) and `cursor`/`next`**, and every response says
  `total_approximate`. It keeps its entries-only default, its `type` filter and its error responses.
- **Block fields can draw their choices from the server** (`options_source`), keeping a stored choice
  that is no longer available and saying why. Authors who can edit pages see them.
- **`thallo:doctor` and `thallo:provision` name the scheduled jobs your schedule is missing** —
  any of `schedules_run`, `render_availability_purge`, `search_reconcile` and
  `search_reconcile_full` — since a site's `config/schedule.php` replaces the shipped list.

### Changed
- **The product grid takes how many products and how many on a row.** **Limit** is a number from
  1 to 48 (12 by default), replacing the small, medium and large sizes. **Columns** sets how many
  cards sit on a row at desktop, 2 to 6, stepping down to 3 on tablets and 2 on phones; **auto**
  keeps fitting as many as the width allows.
- **Every capability switch records the state version it changed at** (`capability.{id}.changed_at`),
  so a consumer can notice an off/on cycle it never saw.
- **Cached pages are keyed by which features are on**, so a page rendered before a feature was
  switched on or off is never served after it.
- **Switching any feature on or off purges cached pages and the CDN from core**, including a change
  made only in configuration. A second CDN purge retries after five minutes and survives a restart.
  Commerce's own purge is retired.
- **`search:reindex` now requests a rebuild** and returns. Add `--wait` to run it in the foreground.
  `--type` and `--locale` are removed: search rebuilds whole kinds; use `--kind=entries`. Rebuilds are
  coordinated and recovered automatically by the scheduled `search:reconcile`.
- **Search keeps one index per kind**, and per workspace on an install with workspaces. Upgrading
  starts it empty: search answers “rebuilding” until the first build finishes, usually within a
  minute or two, and the old index is no longer read.
- **Search results are checked against current records**, so a withdrawn item, or text removed since it
  was indexed, is never shown. Snippets come from the current text.

### Upgrade Notes
- `composer update && php glueful thallo:provision`, which adds the search pack's index-lifecycle
  tables. The queue worker and the scheduler must be running: indexing now happens in the
  background.
- **Add three jobs to your `config/schedule.php`** (copy them from a new site's file):
  `search_reconcile` and `search_reconcile_full`, which build and repair the search index, and
  `render_availability_purge`, which finishes the delayed CDN purge after a feature is switched on
  or off. Your schedule is your own copy and replaces the shipped list, so without them search
  only builds when a visitor's request or a **Rebuild** press wakes the queue. `thallo:provision`
  and `thallo:doctor` name any of them your schedule is missing.
- **A page of your own at `/search` is replaced** by the search results page; with Search off,
  `/search` is a 404. Move such a page to another path before upgrading.
- **`search:reindex` now only records a rebuild request.** Add `--wait` to run the rebuild in the
  foreground and see the result, as before. Scripts that relied on it finishing should add
  `--wait`.
- **`search:reindex --type` and `--locale` are removed** and exit non-zero without touching the
  index. Search rebuilds whole kinds: use `search:reindex --kind=entries`.
- `/v1/search` keeps its entries-only default, its `type` filter and its error responses. It gains
  `kind` and `cursor`, and every response now carries `total_approximate` and `next`.
- **Meilisearch sites need server 1.10 or newer.** An older server leaves search unavailable, and
  Settings › Search names the version it found.
- **After upgrading, search starts empty and rebuilds itself.** The old index is not read or
  carried over: `thallo:provision` clears its rows, and search answers "rebuilding" until the
  scheduler's first build finishes, usually within a minute or two. On Meilisearch the scheduled
  reconcile deletes the old `content` index; nothing reads it.

## [1.0.0-beta.80] - 2026-10-03 — Developer Preview

Turning a feature on from the admin no longer stops at "the extension cache is out of date" on a
server running PHP-FPM with OPcache. Requires glueful/framework 1.88.3, which `composer update`
brings in. No migrations and nothing to provision.

### Fixed
- **Turning Commerce or Subscriptions on no longer stops at "the extension cache is out of date".**
  Under PHP-FPM with OPcache, the step that enables the engine could rebuild the extension cache
  from an out-of-date copy of the enabled list, and the check that follows found the engine
  missing; **Retry** only repeated the check. Retry now rebuilds the cache and checks again, and
  with glueful/framework 1.88.3 the rebuild reads the list it just wrote.

## [1.0.0-beta.79] - 2026-10-03 — Developer Preview

A new project installs cleanly again: `composer create-project` no longer stops at its
`extensions:cache` step. Requires glueful/framework 1.88.2, which `composer update` brings in. No
migrations and nothing to provision.

### Fixed
- **A new project installs cleanly.** `composer create-project` failed at its `extensions:cache`
  step ("password authentication failed") because the extension-state lock needed the database
  before `.env` was filled in. It is a file lock now (glueful/framework 1.88.2), and Thallo's own
  writers of the extension list take that same lock. If an install stopped there, run
  `php glueful thallo:provision` to carry on.

## [1.0.0-beta.78] - 2026-10-03 — Developer Preview

Features turn on in one place. **Extensions › Capabilities** lists every capability, and
Commerce, Subscriptions and now Payments turn on with one action that prepares everything first.
Extensions can add capabilities of their own, and turning a feature off removes its pages at once.
Requires glueful/framework 1.88.1, which `composer update` brings in. Two migrations (capability
activations, and the record that keeps an upgraded site's features as they were); run
`php glueful thallo:provision` after updating, as usual: until it runs, Commerce, Subscriptions
and Payments read off.

### Added
- **`thallo:capabilities:enable`, `resume` and `status`.** Turn a capability on from the terminal,
  prepare it at deploy time with `--prepare` and finish on the running site, and see where every
  capability with an activation stands.
- **Payments is a capability.** Turn it on in Extensions to take online payments; turning it off
  stops new online payments and plan changes, but keeps settling the ones in flight, refunds and
  renewals already billed by your provider. A site where Payvia was enabled with its schema ready
  keeps Payments on once `php glueful thallo:provision` runs after the update.
- **Extensions can add their own capabilities.** A package declares one in its `composer.json`
  (`extra.thallo.capabilities`): it appears in Extensions while the package is still disabled, and
  an activation capability turns on with one action that enables the package, adds its blocks and
  grants its permissions (never before it). Conflicting or invalid declarations are blocked, with
  their packages, and reported by `php glueful thallo:doctor`. `thallo.required_packages` adds
  packages no switch may disable.

### Changed
- **Packs declare capabilities instead of registering them.** A package declares its capabilities
  from its provider (`DeclaresCapabilities`) or in `composer.json` (`extra.thallo.capabilities`).
  Calling `CapabilityRegistry::register()` from a pack's boot no longer works: it throws outside
  production and is ignored, with a log entry, in production.
- **Commerce and Subscriptions stay as they were on upgrade.** A site where they were on keeps them
  on; from now on they turn on through Extensions, which prepares everything first. Run
  `php glueful thallo:provision` after updating, as usual: until it runs, they read off.
- **Extensions turns features on in one place.** **Extensions › Capabilities** lists every
  capability. Commerce and Subscriptions turn on with one action that prepares everything, shows what
  was added, and can be retried if a step fails. **Extensions › Installed** shows who manages each
  package.
- **Thallo's own engines can't be switched off by accident.** Packages Thallo needs, and engines a
  feature manages (Commerce, Subscriptions, Payments), refuse the generic extension switch and
  `extensions:enable` / `extensions:disable`, and name the right place instead.

### Removed
- **The Extensions page's Browse tab and the in-admin installer.** It listed framework packages,
  not Thallo features, and offered switches without the checks the rest of the page uses.

### Fixed
- **Turning a feature off removes its pages at once.** A compiled route table built before the
  switch is never served after it.
- **An admin enable and an `extensions:enable` at the same time no longer deadlock.** Each used to
  hold the lock the other needed until the admin gave up with "Another schema operation holds the
  migration lock". Two changes to the same package still run one after the other.
- **Overlapping provisions keep every role grant**, and a permission you revoke stays revoked. Role
  grants and their record of what was offered are now decided in one serialized transaction.

## [1.0.0-beta.77] - 2026-10-02 — Developer Preview

Fixes from a first production install. The superuser and administrator roles get every
permission on a new install, and a migration repairs sites that missed them. A pack's blocks
appear when its capability turns on. Provision says when the web server is not serving
`public/`. One migration (a role-grant repair); run `php glueful thallo:provision` after
updating, as usual.

### Added
- **Provision and doctor say when the web server is not serving `public/`.** A new
  `document-root` check fetches `/admin/` on a public `BASE_URL`. A 403 or 404 there means the
  document root (nginx `root`) is the project folder or a panel's empty default, so no request
  reaches PHP. The warning names the folder to point at. Before, the setup link opened on nginx's
  bare 404 page.

### Fixed
- **The superuser and administrator roles get every permission on a new install.** Aegis creates
  both roles holding its own permissions, and the first provision took that for an existing site.
  It recorded every permission the packs seed (`commerce.view`, `commerce.manage`,
  `templates.manage` and, on superuser, `content.manage` among others) as offered and granted none,
  and every later provision skipped them. A site that is not installed yet is now offered
  everything. A new migration repairs a site that went through the old first run: superuser gets
  every permission it lacks, administrator gets `commerce.view`, `commerce.manage` and
  `templates.manage`. Run `php glueful thallo:provision` after updating, as usual. It runs once, so
  a grant you revoke afterwards stays revoked.
- **Commerce's blocks appear when Commerce is switched on, without running provision.** On a
  production install the blocks a pack brings were seeded only by `thallo:provision`. The seed was
  meant to run on the first request after the switch, but a production container has no request
  hook, so it never ran. The block library (the editor's palette and Settings › Block types) now
  seeds what is missing when it loads.
- **Provision drops the compiled container on upgrade.** Production builds its container once and
  reuses it while the list of services stays the same. A release that only changed what a service
  is built with kept the old build. It is rebuilt from the new code on the next request.
- **Provision shows the web-server warnings.** It ran its checks before `.env` held the
  `BASE_URL`, so on a fresh install the web probes never ran, and it kept only failures. It now runs
  them again at the end and prints any warning under the setup link.

## [1.0.0-beta.76] - 2026-10-01 — Developer Preview

The Thallo version stays put in the sidebar's footer, above the line that sets off your account
button, however long the nav. No migrations and nothing to provision.

### Fixed
- **The version stays put at the foot of the sidebar.** It sat at the end of the nav, so a long
  nav scrolled it out of sight. It is now in the sidebar's footer, above the line that sets off
  your account button.

## [1.0.0-beta.75] - 2026-10-01 — Developer Preview

Fixes for a new site's first hour: the scheduler no longer fails every hour where Commerce is off,
and English is a real default language in Settings › Languages. Collections and Subscriptions start
off on a new install, the version moves to the foot of the sidebar, and warnings read on white. No
migrations; run `php glueful thallo:provision` after updating, as usual.

### Changed
- **Collections and Subscriptions start off on a new install.** Most sites need neither a data
  API of their own nor workspace billing; switch them on in Settings › Capabilities. A site
  installed before keeps the state it had.
- **Data collections is now Collections**, described as what it is: your own backend, with tables
  defined in the admin and an instant REST API for each.
- **Warning text is easier to read.** Warnings are amber, and in light mode a darker shade that
  reads on white (about 5:1, where the old yellow was about 2:1).
- **The Thallo version sits at the foot of the sidebar.** It moved out of the account menu to a
  line just above your account button, with an arrow linking to Home when a newer release is
  published. A collapsed sidebar keeps just the arrow.
- **Developers › Documentation opens the docs.** It links to thallo.dev/docs instead of the
  site's home page.

### Fixed
- **English is listed in Settings › Languages.** It was the default language only as a fallback,
  so the page listed no languages. Adding a first language made that one the default, and English
  could not be chosen again without adding it by hand. Provision now adds the configured default
  (`en`) as a real, enabled, default language wherever no language is the default. Run
  `php glueful thallo:provision` after updating, as usual. A site that already chose its default
  is left as it is.
- **The scheduler no longer fails every hour on a site without Commerce.** The cart cleanup job
  ran at 20 past each hour even where Commerce is installed but not enabled, and failed with
  `Service 'Glueful\Extensions\Commerce\Cart\CartPruner' not found`. A scheduled command of an
  extension now runs only while that extension is enabled. Nothing to change in your
  `config/schedule.php`.

## [1.0.0-beta.74] - 2026-09-30 — Developer Preview

Layouts for pages and docs: a single page or doc gets its own templates (Standard page, Page header
band, Full width) and a Page header band section, and the article layouts go only to types that read
like articles. The Templates view shows its cards two to a row, and pattern pictures are never stale
after an update. No migrations and nothing to provision.

### Added
- **Pages and docs get layouts of their own.** A single page or doc now offers Standard page,
  Page header band (the title and a lead line in a tinted band) and Full width (the body edge to
  edge), plus a Page header band section. The article layouts and sections (Classic article,
  Magazine, Minimal, Article header, Related posts) are offered only to types that read like
  articles: they have an excerpt or summary, or are filed under a category or tag.

### Changed
- **Templates sit two to a row.** In the Blocks tab's Templates view, page and layout templates
  are shown as cards two to a row, as on the Design page. A short layout's picture is shown whole
  at the top of its card. Header and footer templates keep a row each.

### Fixed
- **Pattern pictures are never stale after an update.** Each card's picture is addressed by its
  content, so a browser that cached an earlier picture loads the new one. Before, an updated admin
  could show last release's layout pictures in this release's card shapes: blank or cropped cards.

## [1.0.0-beta.73] - 2026-09-30 — Developer Preview

Real pictures for the layout editor's templates and sections, and for the shop page templates: each
shows its layout filled with sample posts, covers and a written body, a listing with its page
navigation, a product with its story, and a shop of named, pictured products. No migrations and
nothing to provision.

### Fixed
- **Layout templates and sections have real pictures.** Their cards showed a near-empty page,
  zoomed and cropped until little was left. The pictures now show each layout filled with sample
  posts, covers and a written body, a listing with its page navigation, a product with its story,
  and the sample shop's named, pictured products. A card is
  tall only when its picture is tall. The shop page templates' pictures show named, pictured products
  too.

## [1.0.0-beta.72] - 2026-09-30 — Developer Preview

Sections and templates in the layout editor: a single post, a listing, an archive, and with Commerce
on the product page and the shop's pages each offer sections and three templates built for their own
content type, and a section saved from a layout keeps its field blocks. Site › Layouts lists only
what can be designed. Two migrations, `038` and `039` (`saved_sections` gains a layout surface and
the labels of the fields a layout section shows): run `thallo:provision` on an existing site.

### Added
- **Sections and templates in the layout editor.** **Site › Layouts** has the Design view's
  **Sections** and **Templates**. Each kind of page — a single post, a listing, an archive, and with
  Commerce on the product page, the shop home and the shop categories — offers sections and three
  templates built for the layout's own content type. A template replaces the whole layout, its Frame
  settings included, and asks first when there are unsaved changes; one undo brings the old layout
  back. **Save as section** in a layout keeps its field blocks, and the section is offered in every
  layout of the same kind; one that shows a field the layout's type doesn't have says which. Saving,
  renaming and deleting a layout's section needs **Manage templates**.

### Changed
- **Site › Layouts lists only what can be designed.** A content type without listing pages has no
  listing or archive rows; they appear once its listing pages are on in **Settings › General**. A
  listing or archive layout a type keeps while its listing pages are off is still listed, to be
  removed. A type without listing pages has one row, named as the type (**Pages**); **— single
  post** is kept only beside **Posts — listing pages**.

## [1.0.0-beta.71] - 2026-09-30 — Developer Preview

Shop sections and page templates: with Commerce on, the Design view's library offers eight shop
sections and four shop pages. The shop's Featured product, Add to cart and Product grid blocks no
longer show "Loading…" forever. No migrations and nothing to provision: update and the library
has them.

### Added
- **Shop sections and page templates.** With Commerce on, **Sections** and **Templates** in the
  Design view offer shop parts — new arrivals, a collection grid, a featured product, an
  add-to-cart call to action, a sale banner, reasons to buy, a product FAQ and a shop call to
  action — and four page templates built from them: **Shop landing**, **Product launch**,
  **Sale / collection** and **New arrivals**. A part with a featured product or add-to-cart block
  says so on its card: choose the product after inserting it. With Commerce off they are hidden.

### Fixed
- **A Featured product or Add to cart block with no product no longer shows "Loading…" forever.**
  On the stage it says to choose a product, or names the product it shows, keeping its styling.
  On the site it hides when it has no product, whether none was chosen or the product is gone.
  The exception is an Add to cart whose chosen product is gone, which says the product is not
  available. If the shop cannot be reached, Featured product hides and Add to cart says the
  product could not be loaded. Without JavaScript both show a link to the shop instead of a
  product link that might be gone.
- **A Product grid no longer shows "Loading products…" forever.** On the stage it names what it
  will show, such as `Product grid — the newest products`, keeping its styling. If the shop cannot
  be reached, it says the products could not be loaded. Without JavaScript it shows only its link
  to the shop.

## [1.0.0-beta.70] - 2026-09-29 — Developer Preview

Layouts for the shop home and category pages — design every page of the shop home, or every
category, once around the Product list — and payments that follow their orders when workspaces are
turned on: none left behind, none paid twice, none read mid-switch. No migrations; run
`thallo:provision` on an existing site for the new blocks (with workspaces on, also
`thallo:tenant:sync --all --kind=block_type`).

### Added
- **Layouts for the shop home and category pages.** With Commerce on, **Site › Layouts** has
  **Products — shop home** and **Products — shop categories**. Design the page once around the
  **Product list**, whose card you design once for every product from the **Product tile** (the
  picture, the category and the quick Add to cart and wishlist buttons), the product's name,
  rating and price, and **Save** applies it to every page — every page of the shop home, or every
  category. The **Shop title** and **Category chips** blocks show the page's heading and the
  category chips; **Page navigation** moves between pages. The Product list's cards are the shop's
  own adaptive grid until you arrange them, and the Layout tab shows that grid as the theme's
  default. With no layout the pages are as today; with Commerce off the rows are hidden and the
  layouts kept. On an existing site run `thallo:provision` for the new blocks (with workspaces on,
  also `thallo:tenant:sync --all --kind=block_type`).
- **`thallo:tenancy:payments:repair` finds payments a site left without a workspace.** On a site
  that turned workspaces on before this release, payments taken earlier have no workspace. The
  command lists them table by table, with every key the default workspace already holds, every
  row another workspace owns, and every order that got a second payment intent; `--apply` moves
  them into the default workspace, keeping their ids and links, or changes nothing if anything
  above is in the way. Duplicate intents are listed for you to reconcile with your payment
  provider — moving rows does not undo a double charge — and `--retire-intent=<uuid> --apply`
  supersedes the one the customer did not pay, in Thallo only: it cancels nothing at the
  provider, and never supersedes an attempt that has meanwhile been paid. Running it again is
  safe. Payment work already under way when it starts finishes first, and a payment webhook that
  arrives while it moves rows is refused and retried by the payment queue afterwards, so no update
  is lost.

### Changed
- **Header & footer has its own icon in the side panel** — a page between a top and a bottom bar —
  so it no longer looks like **Layouts** under **Site**.

### Fixed
- **A shop page no longer keeps an old layout after a save.** A product page, the shop home or a
  category page that was being rendered while its layout was saved or removed could go back into
  the shop cache with the old layout and stay there until the cache expired. The shop cache now
  keys those pages by the layout's current version, so the next visit always shows the saved
  layout.
- **An admin page whose code fails to load reloads instead of staying blank.** If a page's code
  could not be fetched — the server was busy, or an update replaced it while the tab was open —
  the admin showed neither the page nor the sign-in screen. It now reloads that page once.
- **Checkout starts payments again while workspaces are being set up.** Once the workspace
  extension was installed, every payment failed to start — the order was placed but its
  confirmation page showed a payment failure — until enforcement was fully on. Payments now
  resolve their workspace exactly as orders do: the single store before workspaces, the default
  workspace while they are being set up, and the request's workspace once they are on, still
  refusing a payment that arrives with no workspace.
- **Payments taken before workspaces were turned on stay visible after.** Enabling workspaces moved
  orders into the default workspace but left their payments behind, so an order's payments,
  refunds and webhooks could no longer find them, and paying an order again could open a second
  payment. Payments — and marketplace payouts still in progress, which could otherwise be paid out
  twice — now move into the default workspace at the same moment as the switch. A payment already
  under way finishes first, one that starts during the switch is refused so it can be retried,
  and afterwards the database refuses a payment with no workspace. The shop's
  orders and products are kept apart from the switch the same way, so no page ever reads them
  mid-move.

## [1.0.0-beta.69] - 2026-09-28 — Developer Preview

Layouts for listing and archive pages — design a type's listing once around the Entry list, whose
card you design once for every entry — a product buy box no CSS class can hide, and forms and
mini-carts that keep their own ids however often they appear. No migrations; run
`thallo:provision` on an existing site for the new blocks (with workspaces on, also
`thallo:tenant:sync --all --kind=block_type`).

### Added
- **Layouts for listing and archive pages.** **Site › Layouts** has a row for each listed type's
  listing pages and each archived field. Design the page once around the **Entry list**, whose
  card you design once for every entry, and **Save** applies it to every page. With no layout the
  pages are as today; an unlisted type's rows say how to turn listing pages on, and a layout kept
  while its pages are off the site can be removed from its row. On an existing site run
  `thallo:provision` for the new blocks (with workspaces on, also
  `thallo:tenant:sync --all --kind=block_type`).
- **`block.dom_key` for block templates.** A theme template that names a group or builds an id
  from the block — a radio group, an exclusive `<details name>`, a `for`/`id` pair — uses
  `block.dom_key`: the block's id on a page, and one per card inside an Entry list, so each card's
  tabs and accordion are its own. The default theme's `tabs`, `accordion`, `navigation` and `form`
  do, and the shop's mini-cart; a theme that overrides them should too.

### Changed
- **The product page's buy box can't be hidden by a CSS class.** A product layout's **Product
  buy box**, and any block holding it, no longer takes **CSS classes** on the **Advanced** tab: a
  class name can be hidden by any stylesheet the site loads, so no screen size could be sure to
  show the buy button. Style them with style classes, which are checked. A saved layout that
  already has such a class keeps rendering; its next save asks for the class to be removed.

### Fixed
- **Two forms on one page, or a mini-cart that shows twice, no longer share ids.** Each form's
  fields have their own ids, so every label names its own form's field; each mini-cart's button
  names its own drawer. A form or mini-cart in every card of a listing layout gets its own too.

## [1.0.0-beta.68] - 2026-09-27 — Developer Preview

Layouts for the shop's product page — design every product's page at once, on the stage, from the
product's own blocks around one of your products — block updates that reach every workspace again,
and header and footer saves that keep working once workspaces are on. No migrations; run
`thallo:provision` on an existing site for the product blocks (with workspaces on, also
`thallo:tenant:sync --all --kind=block_type`).

### Added
- **Layouts for product pages.** With Commerce on, **Site › Layouts** has a **Products — product
  page** row: design the product page once, on the stage, around one of your products (or a sample
  product while the shop has none), and **Save** applies it to every product. Nine product blocks
  place the breadcrumb, the gallery, the category, the name, the rating, the price, the description,
  the linked product story and the **Product buy box** — the options, quantity and **Add to cart**
  button — which every product layout keeps exactly once, at every screen size (the editor says so
  if you try to delete it, and a container holding it cannot be hidden, even by a later edit of its
  style class). However it is designed, the page keeps its canonical link, its structured data and
  an Add to cart that works without JavaScript, and styles set on a block win over the shop's
  defaults. The starter follows today's page, with equal columns and a slightly wider gap. Turning
  Commerce off hides the row and keeps the layout. On an existing site, run `thallo:provision` to
  add the product blocks (with workspaces on, also `thallo:tenant:sync --all --kind=block_type`);
  until then the row explains what to run and does not open.

### Fixed
- **Block updates reach every workspace again.** A block sync read almost every block type as edited
  on the site from its second run on — its definition and the row it seeded fingerprinted apart — so
  `thallo:tenant:sync --kind=block_type` stopped bringing workspaces a block's newer definition.
  They now agree, and the next sync picks up the block types an earlier release left behind.
- **Turning on workspaces keeps header and footer saves working.** Enabling workspaces rebuilt the
  regions table without its save version, so saving the header or footer failed afterwards; the
  rebuild now keeps it, and each region's version, intact.

## [1.0.0-beta.67] - 2026-09-27 — Developer Preview

Layouts for content types — design every post of a type at once, with the post's title, date,
cover, fields and content placed on the stage — the Design view showing a post inside its layout,
the changelog as a page of the docs, and one form across the site for a form in the header or
footer. Migrations `036` and `037`; run `thallo:provision` on an existing site for the Fields
blocks.

### Added
- **Layouts for content types.** Design every page of a kind at once: **Site › Layouts** lists each
  content type's single post, and **Edit** opens it on the stage, around one of its published
  posts (or a placeholder while there are none). Place the post's own **title**, **date**,
  **cover**, **excerpt**, **categories** and any other field with the new **Fields** blocks, put
  the post's content where it belongs with **Entry content**, add **Previous and next** and
  **Related entries**, and style the lot with the blocks and classes you already use. The **Frame**
  tab sets the width and whether the header and footer show. **Save** applies to every post of the
  type at once — the reach says so beside the button; someone else's save shows **Changed by
  someone else** with **Reload**. **Remove layout** returns every post to the theme's design.
  Editing layouts needs the **Manage templates** permission. Renaming a field moves the layouts
  that show it; deleting a field a layout shows is refused, naming the layout. Migration `037` adds
  the `layouts` table; on an existing site, `thallo:provision` adds the nine Fields blocks — until
  it runs, a layout cannot place them.
- **The changelog is a page of the docs**, at `/docs/changelog` under Reference: every released
  version, word for word, without the work in progress under [Unreleased]. Each release's cut
  refreshes it (`php scripts/sync-docs-changelog`), and a test fails while it is behind.

### Changed
- **The Design view shows a post inside its type's layout.** A strip above the stage names the
  layout, with **Edit layout** beside it; the post's own blocks are edited as before, and the
  layout's are edited on its own page. **Page › Design** chooses **Type layout** or **Theme
  template** for this one page, and the view follows the choice as soon as the stage accepts it.
  **Show page title** does not apply under a layout — the layout places the title — and the Page
  tab says so instead. The **Header & footer** page shows its sample page through its type's layout
  too, as the site serves it.

### Fixed
- **A form in the header or footer is one form across the site.** It used to count as a separate
  form on each page it appeared on, so the Submissions menu listed it once per page. Submissions
  sent before keep their grouping. A form in a page's content is still that page's form.
- **Saved sections now follow block and style-class changes.** A block type's migration rewrites
  saved sections, as it does pages and the header and footer; a style class's usage counts them;
  and **Detach everywhere** and **Remove everywhere** reach them. Saving a section that applies an
  archived class, or one a job is rewriting, is refused as a page save is. Migration `036` adds a
  version to saved sections so these writes never overwrite a rename made meanwhile.

## [1.0.0-beta.66] - 2026-09-26 — Developer Preview

A Map block — your address on a Google map, with directions and no API key, and an option to load
it only when a visitor asks — a new-tab switch for each link in a Links block, and the licence as
a page of the docs, with no "Edit this page" link on it or the changelog. No migrations.

### Added
- **A Map block.** Show your location on a Google map, with no API key: type an address or place,
  set the zoom, map or satellite view and height, and optionally a **Get directions** link. For an
  exact pin, paste Google's **Share › Embed a map** link; anything but Google's own embed link is
  ignored. **Load the map only when clicked** keeps Google (and its cookies) off the page until the
  visitor asks. On the stage a click selects the map instead of panning it. The footer takes it
  too. New template function `map_embed()` and block script `block-map.js`.
- **A Links block link can open in a new tab**, as a menu item can: the **Open in a new tab**
  button on its row. Such a link gets `target="_blank"` and `rel="noopener noreferrer"`; the
  others open where they are.
- **The licence is a page of the docs**, at `/docs/license` under Reference: `LICENSE` word for
  word, titled with its first line. A test holds the two identical, so they cannot drift apart.

### Changed
- **A changelog or licence page has no "Edit this page" link.** The Markdown import gives no edit
  link to a page made from a file named `CHANGELOG`, `LICENSE` or `LICENCE`: the one is written
  by releases, the other is held to the project's licence, and a changelog copied in from the
  project root has no file at the edit address.

## [1.0.0-beta.65] - 2026-09-26 — Developer Preview

Posts get a page of their own in the default theme: categories, title, date and lead above the
cover and the body, then the newest other posts and All posts, linking only to pages that exist.
Also fixed: the Header & footer page's page picker on a standard install, and header and footer
template pictures. No migrations.

### Added
- **A post page in the default theme.** Posts render through a new `entry/post.twig`: their
  categories, title, date and excerpt as the lead above the cover and the body, then the three
  newest other posts and **All posts**. The category and **All posts** links appear only where
  those pages exist (posts listed, the field archived). Entry templates receive a new
  `type_listing` (the type's listing path and archive paths, or null when it is not listed), and
  the Design view patches a post's stage in place as it does a page's.

### Fixed
- **The Header & footer page's page picker works on a standard install.** It asked for entries
  of a content type called `page`, which a new install doesn't have (it seeds `pages`), so the
  request failed and only the homepage was offered. It now lists the type whose entries live at the
  site root, whatever its slug, and asks for nothing when there is none.
- **Header and footer templates show as headers and footers.** Their pictures were cropped into
  tall page-shaped cards, leaving a blur or a blank. They are now shown whole and full width, as
  sections are, and drawn larger.

## [1.0.0-beta.64] - 2026-09-26 — Developer Preview

Your own sections, saved from the stage and reused as copies; a header and footer library of its
own, with whole-header and whole-footer templates that replace a region after asking; the palette's
Pages view renamed Templates; and, under Users & Access, menus and a landing page per role and per
user. Two migrations: `034` (`saved_sections`) and `035` (`admin_ui_settings`).

### Added
- **Save your own sections.** Select a block on the stage and press **Save as section** beside its
  name: it joins the Blocks tab's **Sections**, under a category of your choice, and is inserted
  as a copy wherever you use it next. Rename or delete it from its card. A saved section is one
  block (a container holds several); it leaves the library if its block type is switched off. One
  saved from the header or footer belongs to that region and is offered only there. New
  `saved_sections` table and `POST /v1/admin/saved-sections`,
  `PATCH`/`DELETE /v1/admin/saved-sections/{id}`.
- **Menus and landing page per role and per user.** Under **Users & Access**, a role's or a
  user's new **Menus** tab hides the sidebar items they don't need and picks the page signing in
  takes them to. A user's own choice beats their roles', and an item is hidden when any of their
  roles hides it. Tidying only: a hidden page still opens for anyone whose permissions allow it.
  New `admin_ui_settings` table, `GET`/`PUT /v1/admin/ui-settings/roles/{uuid}` (needs
  `users.roles.manage`) and `/v1/admin/ui-settings/users/{uuid}` (needs `users.edit`), and a `ui`
  object on `GET /v1/admin/account`.
- **Header and footer sections and templates.** The header and footer editor now has a library of
  its own: header sections (Logo, menu and button; Announcement bar; Centred logo and menu) and
  footer ones (Link columns; Copyright and social links; Tagline and social links; Copyright line).
  Its **Templates** view holds whole headers and footers; the Design view's **Pages** view is
  renamed **Templates** too. A template replaces the region's blocks
  after asking, and one undo puts them back. The Design view no longer offers these, and the header
  and footer no longer offer a page body's sections. Every library entry in `GET /v1/admin/patterns`
  now carries `scope` (`page` or `region`), `region`, `saved` and `id`.

## [1.0.0-beta.63] - 2026-09-25 — Developer Preview

The user menu's Profile and Security open real pages: your name and photo, your password, and email
two-factor authentication — for any signed-in user, over new self-service endpoints under
`/v1/admin/account`. No migrations. Two-factor stays off for an install until `TWO_FACTOR_ENABLED`
is set; the Security page says so meanwhile.

### Added
- **Profile and Security pages for your own account.** The user menu's **Profile** sets your name
  and photo (shown as your avatar); **Security** changes your password — signing out your other
  sessions — and turns email two-factor authentication on or off with a code. Any signed-in user
  can use them, through `GET`/`PATCH /v1/admin/account` and `POST /v1/admin/account/password`,
  which only ever act on the signed-in account; email and username stay an administrator's to
  change.

## [1.0.0-beta.62] - 2026-09-25 — Developer Preview

A Links block's links are styled on their own — size, weight, line height, colour and padding, in a
Link section of its Style tab — through block *parts*, a new way for a block type to declare
repeated elements with a style of their own. A logo image no longer has a gap below it. No
migrations: `thallo:provision` gives existing Links blocks the new section.

### Added
- **A Links block's links have a style of their own.** Its Style tab now has a **Link** section
  below the title’s settings: each link’s size, weight, line height and colour, and
  the padding around it. Under the hood a block type can declare *parts* — repeated elements
  styled on their own, with their own record under `settings.parts` — and a template styles one
  with `style_classes('<part>')`; `thallo:provision` gives existing Links blocks the new section.

### Fixed
- **A logo image no longer has a gap below it.** The logo's link sat on a line of text and kept
  the room a line reserves below the letters, space no setting could reach; the logo block is now
  exactly as tall as its image, so its padding and the bar's are the only space around it.

## [1.0.0-beta.61] - 2026-09-25 — Developer Preview

The header and footer are edited on the stage: the Header & footer page shows a real page with its
chrome live, edited as on the Design view, and one Save writes both regions, refusing if someone
else saved first. No migrations. A custom theme's `layout.twig` needs the stage's hooks — the
`data-thallo-canvas` marker and `region_slot_attrs()` on each region's wrapper (see THEMING.md) — to
be edited there; API clients of `PUT /v1/admin/regions/{slug}` must now send `expected`.

### Added
- **The header and footer are edited on the stage.** The Header & footer page shows a real page
  with its chrome live: click a header or footer block to open its settings, drag to move it, drag
  new blocks in from the Blocks tab, edit text in place, and undo — as on the Design view. The page
  body is shown for context and can't be selected. Edits stay yours until Save, which saves both
  regions at once and says so if someone else saved first.

### Changed
- **Every write to the header and footer is serialized.** Region saves, starter updates and
  renames, style-class jobs and block backfills all take one database lock, so none can overwrite
  another mid-write; a starter rename now also bumps the region's version.
- **Saving the header or footer checks that neither changed since it was loaded.** A save names
  both regions' versions, and one saved by someone else in the meantime answers with a conflict
  instead of being overwritten; `PUT /v1/admin/regions/{slug}` now requires `expected`, and a new
  `PUT /v1/admin/regions` saves both regions at once, all or nothing (each posted region with both
  its `blocks` and its `settings`).

### Fixed
- **A block dropped into a row that wraps lands where you point, while the row is still one
  line.** The stage used to place any drop into a wrapping row last and point you to the outline;
  it now does that only once the row has actually wrapped onto a second line.

### Removed
- The Header & footer page's separate preview (`POST /v1/admin/regions/preview` and
  `region-preview.twig`): the stage replaces it.

## [1.0.0-beta.60] - 2026-09-24 — Developer Preview

The Regions page's block settings gain a Content tab, a links block's title can be styled and its
items are edited as a list of links, and a footer block in the footer region spans it. No
migrations: `thallo:provision` gives existing links blocks the new settings and editor.

### Added
- **A region block's settings have a Content tab.** On the Regions page, a block's settings panel
  has the Design view's four tabs — Content, Layout, Style, Advanced — and opens on Content, the
  block's own fields; before, only Layout, Style and Advanced were there, and the fields were on the
  card alone. A rich text body and the blocks inside a block stay on its card.
- **A links block's title can be styled.** Its Style tab now has Typography (size, weight, line
  height), Text colour and Text alignment, and they land on the title — a footer column's heading —
  while spacing stays on the block. Existing sites take the settings on `thallo:provision`.
- **A links block's items are edited as a list.** Each link is a row — label and URL — added,
  moved and removed, instead of JSON typed into a text box. The items are the same JSON underneath,
  so nothing is migrated. A json field may declare the `link-list` format for this editor, and
  `thallo:provision` gives an existing links block the format.

### Fixed
- **A footer block in the footer region spans it.** The region lays its blocks out in a row, and a
  footer block there shrank to its content: pushed to the right, its copyright squeezed onto two
  lines. It now takes the region's full width, the copyright on the left and the social links on
  the right.

## [1.0.0-beta.59] - 2026-09-24 — Developer Preview

The Design view's tabs fit the panel: Outline, SEO and Versions are icons, so Block, Content, Blocks
and Page show their labels in full. No migrations.

### Changed
- **The Design view's tabs fit the panel.** With a block selected, seven labelled tabs were each cut
  short ("Blo…", "Cont…"). Outline, SEO and Versions are now icons — Outline's the one a blocks
  field's outline toggle uses — named by a tooltip and for screen readers, so Block, Content, Blocks
  and Page show their labels in full.

## [1.0.0-beta.58] - 2026-09-24 — Developer Preview

A version can now be restored to the draft, and the old Restore is named for what it does: Make
live. Headings balance their lines, rich-text lists sit tight, and a hero's aside is padded a side
at a time. No migrations; an aside padding saved on beta.56 or 57 needs setting again.

### Added
- **Restore a version to the draft.** Each version on the editor's Versions tab has **Restore to
  draft**: its content becomes the draft — in the Design view as one change that one undo takes
  back out, in the form as edits the next save keeps. Nothing goes live until it is published. The
  old Restore button is now **Make live**, which is what it always did: the live page shows that
  version again and the draft is unchanged.

### Changed
- **A hero's aside is padded a side at a time.** The Style tab's Aside group draws its padding as
  the same four-cell box, with the link toggle, as the block's own Padding: `aside.padding.top`,
  `.right`, `.bottom` and `.left`. The single `aside.padding` of 1.0.0-beta.56 and 57 is retired: a
  stored value has no effect and is dropped the next time the page is saved, so set the aside's
  padding again in the new box. Style settings schema 10, compiler 11.
- **A list in a rich_text reads as a list.** Its items sit a short step apart instead of a
  paragraph's gap (the editor writes each item as a paragraph), indented by a bullet's width rather
  than the browser's 40px.
- **Headings balance their lines.** A heading that wraps now shares its words between its lines
  instead of filling the first and leaving a word or two alone on the last: the default theme sets
  `text-wrap: balance` on h1–h4. A browser without it wraps as before.

## [1.0.0-beta.57] - 2026-09-24 — Developer Preview

A fix for upgrades and a tidier block editor. `thallo:provision` now drops compiled templates, so
new block fields render straight after an upgrade. Number fields are plain text boxes, and an
image's width and height share a row. No migrations.

### Changed
- **Number fields are plain text boxes.** A block's number fields take typed digits (anything else
  is dropped) instead of a stepper, and clearing one unsets it. An image's width and height sit on
  one row — `Width × Height`, in pixels, empty meaning auto.

### Fixed
- **An optional choice that has its own `default` lists Default once.** The code block's size, the
  carousel's style and similar fields showed the admin's "Default" (unset) and the field's own
  `default` side by side; they are now one entry, and choosing it clears the value.
- **An upgrade no longer renders with the previous release's templates.** `thallo:provision` now
  empties the compiled template cache (`storage/cache/twig`) along with the route table and the
  rendered pages. Release archives stamp every file with the release time, so a compiled template
  from before the upgrade could look fresh and keep winning — new block fields (the image's size,
  the code block's note) were saved but never rendered.

## [1.0.0-beta.56] - 2026-09-23 — Developer Preview

Three things for building pages: a compact code block with a note in its caption, a hero whose
aside can be padded and filled as a panel, and images that take an exact size or fill their column.
No migrations: `thallo:provision` adds the new fields and settings to an existing site.

### Added
- **A compact code block, with a note in its caption.** The Code block takes `size` — `compact` sets
  a dense snippet (an API response, a config excerpt) smaller and closer — and `note`, short text
  on the caption's right such as `200 OK` or `~/my-site`, beside the Copy button or in its place.
  Existing sites gain both fields on `thallo:provision`.
- **A hero's aside can be styled as a panel.** The Style tab has an **Aside** group for the Hero
  block: Padding (per breakpoint) and Background, landing on the aside — the blocks in the media
  column — while the block's own spacing and background stay the band's. The aside's corners and
  shadow are the block's Corners and Shadow, as before. Style settings schema 9, compiler 10.
- **An image can take an exact size, or fill its column.** The Image block takes `width` and
  `height` in pixels, each optional: one alone keeps the picture's proportions, both make a box it
  fills — cropped, never stretched — and it is never wider than its column. `fill` makes it the
  column's full width. Sizes are the image's own attributes, so the browser also picks a source
  that fits. Existing sites gain the fields on `thallo:provision`.

## [1.0.0-beta.55] - 2026-09-23 — Developer Preview

Two fixes found while rebuilding thallo.dev's homepage: the version pill runs its prefix into the
version, and the Design view could load the whole admin inside its own stage.

### Fixed
- **The version pill read "Developer Preview1.0.0-beta.54".** The `thallo-version` shortcode printed
  its prefix and the version back to back, relying on a trailing space typed into the prefix — which
  the params editor trims on save. The template now puts one space between them itself, however the
  prefix was saved.
- **The Design view could load the admin inside its own stage.** The stage renders the page as a
  preview, and the preview bar came with it — repeating what the admin already shows, with links
  that navigated the frame: "Design" opened the whole admin inside the canvas. The bar is left out of
  the canvas, and its links target the top window wherever else a preview is framed, such as
  Appearance.

## [1.0.0-beta.54] - 2026-09-23 — Developer Preview

A small release: a menu link can be told to open in a new window, the admin's lists honour the
rows-per-page you pick, and the documentation sidebar can be scrolled to its end without moving
the page under it.

### Added
- **A menu link can open in a new window.** A toggle on each item in Settings › Navigation, for
  links to a page and to a web address alike. The rendered link carries `target="_blank"` with
  `rel="noopener noreferrer"`, and a visually hidden "(opens in a new tab)" so a screen reader
  knows the tab changed. Off for every item that exists. Adds a `new_tab` column to
  `navigation_items`, so an upgrade runs `php glueful thallo:provision`.

### Fixed
- **Rows per page did nothing on the admin's lists.** The chosen size reached the request but not
  the query's cache key, so the cached page came back unchanged: the table kept ten rows while
  the footer counted twenty-five of them. Content lists, media, users, API keys, the audit log
  and both webhook lists.
- **The documentation sidebar could not be scrolled to its end.** The sticky sidebar and "On this
  page" were sized as though they began where they stick, but the page's top padding sits above
  them until it scrolls past — so the foot of each panel ran under the fold, its last rows out of
  reach, and the panel's own scrolling appeared dead until the whole page was scrolled to the
  bottom. A preview banner made it worse.

## [1.0.0-beta.53] - 2026-09-23 — Developer Preview

A small release behind beta.52: the email settings page now shows the settings the chosen mailer
actually uses instead of empty boxes, `.env.example` lists two switches it had left out, and the
guide to publishing a docs folder says which section names the import matches folders against.

### Fixed
- **Settings › Email showed boxes the chosen mailer never reads.** A site sending through a
  provider bridge — Brevo, SendGrid, Mailgun, SES, Postmark — saw Host, Encryption and Port empty
  however they were set in `.env`, because those belong to the `smtp` mailer and an API bridge
  reads none of them. The form now takes its shape from the mailer: an API bridge shows no SMTP
  boxes at all, and says so, warning when its key is not set in the environment. Needs
  glueful/email-notification 1.14.
- **A provider that can send two ways can be told which to use.** Brevo sends through its own API
  or its SMTP relay; the page now offers the choice, and the relay's username and password reach
  the Brevo mailer instead of only the `smtp` one, which is where a credential saved against the
  relay used to go nowhere.
- `VERSION_PRUNE_ENABLED` and `FORMS_PRUNE_ENABLED` are read by the shipped `config/schedule.php`
  but appeared in no `.env.example`.

### Changed
- **The BCC field is gone from Settings › Email.** The setting was stored and written into the
  effective configuration, but nothing ever applied it to a send. A blind copy of every message is
  worth having; it will come back when it sends.
- Thallo now requires glueful/email-notification 1.14.
- `docs/documentation-sites.md` names the five sections `thallo:docs:setup` makes and says what a
  folder matching none of them does: the page imports with no section, and the sidebar holds those
  pages in one unnamed group. The guide had explained how to override the default sections without
  ever saying what they were.

### Upgrade Notes
- `composer update && php glueful thallo:provision`. No migrations, no new `.env` keys — the two
  prune switches are commented defaults, already on.
- **If your site sends through a provider bridge**, open Settings › Email after upgrading: Host,
  Port and Encryption are no longer shown against it, and where the provider offers both ways out
  the page now asks which one to use. It changes nothing until you save.

## [1.0.0-beta.52] - 2026-09-22 — Developer Preview

A visitor can buy a plan without an operator: signup from a pricing card, prices on the plans, and
Change plan. Customers get a profile page and their own emails. The delivery API describes an
asset when you ask it to. Setup, the scheduler and the command line each gained what they were
missing, and a handful of long-standing faults are gone — signup mail that reported itself
undelivered after it was sent, a rich-text body printed as escaped HTML, searches that ignored
case only on some databases, and a Ken Burns drift that never stopped.

### Security
- **Request logs were written into the web root, where anyone could download them.**
  `.env.example` set `LOG_FILE_PATH=storage/logs`, and the logging config used that relative path
  as given; a web request's working directory is `public/`, so every request logged to
  `public/storage/logs/`, which the web server serves. A relative path is now relative to the site,
  `.env.example` no longer sets it, and `thallo:doctor` warns about any `.log` file under `public/`.
  **An existing site must act** (see Upgrade Notes).
- **The rendered site sent no security headers of its own.** A site had them only if its web
  server added them. Every rendered page now carries `X-Content-Type-Options: nosniff`,
  `Referrer-Policy: strict-origin-when-cross-origin`, `X-Frame-Options: SAMEORIGIN` and, over
  HTTPS, `Strict-Transport-Security: max-age=31536000` — never replacing one already set, and never
  a framing header on a preview or inside the Design view's stage, which the admin frames. Thallo
  still does not redirect HTTP to HTTPS: `.env.example` said it did, and now says to do it in the
  web server. Its unread `HSTS_HEADER` line is gone.

### Added
- **Self-serve signup from the pricing page.** A **Pricing plan** card with a plan key now links to
  the admin's new public signup page (`/signup?plan=…`). A visitor creates their workspace and
  owner account there, confirms their email, is signed in, and lands on **Workspace billing** with
  the plan chosen to pay for it. A signed-in visitor goes straight to billing. It needs **Workspace
  signup** on in Settings › Workspaces.
- **Plans show what they cost.** The plan editor takes a display price (amount, currency and
  interval), and the workspace plan picker shows it beside each plan's name. It is for display;
  the payment provider still decides the charge. Needs glueful/subscriptions 2.4.
- **Workspaces change plan themselves.** **Change plan** on Workspace billing switches an active
  Stripe subscription to another purchasable plan, prorated, through the new
  `POST /v1/admin/billing/plan`. Paystack cannot, so the dialog offers cancelling at period end
  instead. Needs glueful/payvia with plan-change support, and glueful/subscriptions 2.4 so the
  switch shows up once the provider's webhook lands.
- The workspace plan picker now receives plan prices; the billing query dropped them.
- **Asset fields expand in the delivery API.** Name one in `?expand=` and each file comes back as
  `{uuid, url, alt, caption, mime_type}`, so a headless front end gets the alt text and caption
  set in the media library. A private file expands to `null`; unnamed asset fields stay uuids.
- **Customers have a profile page.** `/account/profile`, linked from the account dashboard,
  changes a signed-in customer's name and password. A password change asks for the current one
  and signs every other device out. New contract: `StorefrontAccountProfile`.
- **Customers' emails are edited apart from the admin's.** Settings › Accounts › Emails edits the
  verification and password reset mails a site's visitors get; the admin's own stay in Settings ›
  Email. The reset mail uses its template with glueful/users 2.5.
- **The scheduler runs the maintenance commands.** Version pruning (while `VERSION_KEEP` or
  `VERSION_MAX_AGE_DAYS` is set), `import-export:cleanup`, `analytics:prune`, cart pruning and,
  with the marketplace on, its payout, reserve and webhook sweeps. Each has an `.env` switch.
- **The tenancy status commands print a table.** `thallo:tenancy:status` and
  `thallo:tenancy:resolution:status` read like the rest of the CLI; `--json` keeps the raw status
  for scripts.
- **`thallo:blocks:list` and `thallo:capabilities`.** A shell can list the block types, and list
  capabilities and turn one on or off under the admin's rules.
- **A content type turns its own listing page on.** A **Listing page** switch on the content type
  edits the same list as Settings › General › Listing types.
- **Content-type fields have labels.** A field's **Label** is what the entry form shows; without
  one the form shows the name made readable ("Starts at", not `starts_at`).
- **Unpublish on a schedule from the admin.** The Publishing tab's schedule chooses Publish or
  Unpublish; the API already accepted both.
- **Form submissions: a per-form filter, bulk delete and retention.** Submissions filters by form
  and deletes ticked rows together; `FORMS_RETENTION_DAYS` has the scheduler delete older ones,
  and `thallo:forms:prune` does it by hand.
- **Deleting a menu says where it is shown.** The confirmation lists the regions and entries whose
  Navigation blocks use it (`GET /v1/admin/navigation/menus/{slug}/usage`, contract
  `MenuUsageReader`). The tree editor's row buttons are named for screen readers.
- **A style class job shows its id and can be run again.** The Everywhere card prints the job id
  (with the `thallo:style-classes:run-job` command while it runs) and offers **Run again** on a
  failed job.
- **A new site's `themes/` says how to start a theme.** Its README gives the clone command, what a
  theme holds, and what falls back to the default theme (templates) and what does not (CSS).
- **Known limitations name the rest.** `docs/limitations.md` adds the boundaries of installing,
  content, design and site features: no database creation, no field retyping, the default theme's
  two fields, create-only format imports, one homepage, fixed section library, regions and menus
  without history, site-wide SEO fallbacks and more.

### Fixed
- **A collection's `like` filter matched case on PostgreSQL** and read a `%` or `_` in the term as
  a wildcard. It matches whatever the case, and takes both characters literally, like every other
  text search in Thallo. Test.
- **Media and API key search matched case on PostgreSQL**, though the API key filter promised
  otherwise, and read `%` and `_` as wildcards. Both use the framework's case-folding, literal
  `whereContains()`. Test.
- **Deleted uploads stayed on disk for good.** The scheduler's `blob_purge` job removes them after
  `UPLOADS_PURGE_DELETED_AFTER_DAYS` (30).
- **A rich-text body showed its HTML tags.** The default entry template printed every text `body`
  escaped. A body whose format is rich text now renders as sanitised HTML; entry templates get
  `rich_fields` to tell. Test.
- **`site.locales` was always empty.** It lists the enabled languages' codes. Test.
- **A listing page's heading printed the type's slug.** It prints the name; templates get
  `type_name`. Test.
- **Ken Burns never stopped.** A drift runs there and back once and rests, and holds still under
  the pointer or keyboard focus, so a moving background can be stopped (WCAG 2.2.2). Test.
- **A starter page gave the page two headings.** Inserting one hides the theme's page title, since
  its first section carries the h1, in the same change as the blocks — one undo takes both back.
  Test.
- **Design was offered on entries with nothing to design.** The button is shown only for types
  with a blocks field; there, every insert silently did nothing. Test.
- **The first admin's password rules held only in the browser.** The web setup form's rules (a
  number, both cases, a special character, no whitespace, no `1234`) are now checked on the server
  and by `thallo:create-admin`, which accepted any 8 characters. Test.
- **`thallo:create-admin` left `SETUP_TOKEN` in `.env`.** It blanks it, as web setup does.
- **Provision printed a setup link nobody else could open without saying so.** A local or unset
  `BASE_URL` now comes with a warning. Test.
- **Signup and form notification mail was reported undelivered after it was sent.** Both read the
  notification service's answer in a shape it has not used since framework 1.42, so every
  successful send counted as a failure. A registering customer got a code for a signup that had
  already been thrown away, and workspace signup answered 503. Test.
- **One default language.** The default language in Settings › Languages, the default locale in
  Settings › General and `config/i18n.php` could each say something different, and most of the site
  read the config value. The default language is the only one now: Settings › General shows and
  sets it (only an enabled language can be the default), and every part of the site reads it.
  `I18N_DEFAULT_LOCALE` only names the default a new install starts with; `ADMIN_DEFAULT_LOCALE`
  is no longer read.
- **A new customer is signed in once they verify their address.** Registering ended on the sign-in
  page, asking for the password they had just chosen. Verifying now signs them in and takes them to
  their account, or to **After sign in** when set.
- **A disabled language is no longer served by the content API.** `?locale=` was used as given, so
  a language switched off in Settings › Languages stayed readable through the API for as long as
  it had published content. A language that is not enabled now answers `404`.
- **A file's alt text and caption reach the page.** Set in the media library, they were read by
  nothing: an Image block with no alt of its own shipped `alt=""`. An Image block whose own alt or
  caption is empty now uses the file's, and templates can read them with the new `media_text()`.
- **"Used in" counts images placed inside blocks.** The media library's list of entries using a
  file read an entry's top-level asset fields only, so an image in an Image, Hero or Gallery block
  was never counted and could look safe to delete. Block images count now, however deeply nested.
  `php glueful thallo:media:rebuild-usage` recomputes the list for content saved before.
- **The media panel's File URL is a web address.** It showed the file's storage path, which no
  browser can open. It shows the address the file is served at, and for a private file the signed
  link, labelled as one that expires.
- **Settings › Workspaces says what stands in the way before you enable.** A defined data
  collection refused enabling only at the confirm step, after the tenancy extension had been
  installed and migrated, and a cache driver that cannot purge by pattern only after you pressed
  **Enable**. The status now lists both as `blockers` up front (also in `thallo:tenancy:status`),
  the admin keeps **Enable workspaces** off while one stands, and a collection refuses the first
  stage instead of the last.
- **A permission revoked from Superuser or Administrator stays revoked.** `thallo:provision`, which
  every upgrade runs, granted the two install roles whatever they lacked, so a revocation came back
  on the next upgrade. It now keeps a record of what it has offered each role and grants only
  permissions that are new since. On the first provision after this upgrade, every permission that
  already existed counts as offered, so revocations made before it stay too.
- **A block type's template can be started from the admin.** The block type page now links to
  its template in the Theme editor, and a template the theme does not have yet opens as a starter
  that already carries the type's style settings and slots, so it saves on the first try. The
  field-migration card also says the backfill needs a running queue worker.
- **A menu conflict keeps your edits.** When someone else saved the menu first, the editor threw
  away the unsaved tree and reloaded. It now keeps it on screen and offers **Load the latest** or
  **Save mine over it**. The editor also stops nesting at the six levels a save accepts, and marks
  items deeper than the three levels the default theme draws.
- **An API key's scopes can be changed after it is created.** The detail pane showed them
  read-only though the endpoint existed; **Edit** beside **Scopes** now changes them in place.
- **A failed workspace enablement can be resumed or abandoned from the terminal.**
  `thallo:tenancy:enable` printed the failed state and stopped; retry and cancel were in the admin
  only. It now prints the reason and takes `--retry` and `--cancel`, and a failure before the
  retrofit can be cancelled (the admin gains that too). `--owner` takes an email as well as a uuid,
  and `thallo:create-admin` prints the new account's uuid.
- **The cart works on a site served over plain http.** The cart and guest-order cookies were always
  `Secure`, which a browser drops on a host it does not treat as secure (Safari on `localhost`, a
  `.test` site), so the cart silently emptied. They follow `SESSION_COOKIE_SECURE`, the storefront
  session cookie's switch, which stays on by default.
- **An import whose publish waits for review reports a warning, not a failure.** With the approval
  workflow on, a CSV, Markdown or WordPress row the importer could not publish was saved as a
  draft but counted as a failed record, so retrying the job imported it again as a second draft. It
  now counts as imported, with a "Saved as a draft, not published" warning.
- **The users import no longer shows on Settings › Import / Export**, where it had no column
  mapping and appeared even with the importers switched off. It lives under **Users › Import**.
- **Shop and account blocks can be sized inside a Container.** The five shop blocks and four
  account blocks did not declare the item settings (basis, span, grow, shrink, align self), so they
  were the only blocks a layout could not size. `thallo:provision` updates existing block types.
- **A scheduler that is not running turns the Health page's status to warning.** The overall
  status was the framework's, taken before Thallo's scheduler check was added, so a site with no
  cron entry read "ok" above a warning. It now counts every check.
- **A workspace's owner and admin can publish without a review.** `workflow.bypass` was missing from
  the capability catalogue, so no workspace role could hold it, not even through a role override:
  with workspaces on, every publish needed a review. It is in the catalogue now, and the built-in
  `owner` and `admin` roles hold it; an owner can grant it to other roles.
- **A `token` field can be finished in the field builder, and `box` is offered.** The builder
  listed `token` without asking for its vocabulary domain, which the server requires, so it could
  never be saved; it now has a **Token domain** picker. `box`, which the server accepted, was never
  offered. Neither shows the Filterable switch, which the server refuses for both.
- **Downloading an export failed on every stock install.** Export results were recorded on a
  `local` storage disk that no storage config defined, so **Download** on the job's row broke. Core
  now supplies that disk, rooted at the site's `storage/` (a site's own `local` disk wins), and the
  exporter writes through `import_export.result_disk` instead of a path of its own, so the disk a
  job records is the disk its files are on.
- **`thallo:doctor` checks the live theme.** It checked the theme `RENDER_THEME` names, but the
  theme chosen on the Appearance page wins at runtime. When the database can be reached it now
  checks the chosen theme, names which one it checked, and says that a chosen theme which no longer
  loads leaves the site on the `RENDER_THEME` theme.
- **A failed schedule says why, and a schedule that cannot run says so.** The Publishing tab
  showed a failed schedule as a badge, with the reason stored but hidden, and nothing warned that
  a missing scheduler cron meant a pending schedule would never fire. The reason now shows under
  the failed schedule, and while one is pending and the scheduler has not ticked for five minutes
  the tab says it will not happen on time.
- **A chosen image can be removed.** A single-image field (the site logo, dark logo, favicon, the
  invoice logo, any single asset field in an entry) had no remove control, so once set it could
  only be replaced. It has a **Remove** button now; the settings pages save the removal as unset.
- **The delivery API's `published_at` is ISO-8601** (`2026-02-11T09:30:00+00:00`), as the API
  reference declares; it was the raw database timestamp.
- **`?expand=` no longer narrows the response.** The field selector folded it into `?fields=`, so
  expanding one reference returned only that field. Alone it now expands and keeps every field;
  with `?fields=` it expands within the fields asked for.
- **Pages built in the Design view are searchable.** Search indexed only `string` and `text` fields,
  so a page whose content is blocks was found by its title alone. A `blocks` field now contributes
  the text of every block, nested blocks included, read by each block type's schema (so settings,
  links and colours stay out). Run `php glueful search:reindex` to index existing pages.
- **An account with two-factor on can sign in.** Login answers such an account with a challenge,
  and neither the admin nor the storefront had a second step: the admin failed with "Malformed
  login response" and the storefront refused. The admin's sign-in now asks for the emailed code;
  the storefront sends the visitor to `/account/login/verify` (the challenge token rides a
  short-lived HttpOnly cookie, never the URL) and the code completes sign-in. No session is issued
  before the code, and an enrollment token can never sign anyone in.
- **Framework 1.86.2 is required (repinned).** Content webhooks now deliver, and a failed delivery
  is retried on its own: they were recorded and never queued, and a scheduled retry never ran. Deleting a webhook deletes its delivery history (the dialog says so again), a
  nightly `webhook_cleanup` job keeps delivery records to 7 days (delivered) and 30 (failed), and
  **Send test event** refuses local and private addresses. Failed queue jobs can be listed and
  retried (`queue:failed`, `queue:retry`, `queue:forget`, `queue:flush`). The scheduled database
  backup takes a real `pg_dump` (still off by default). `security:check` runs the checks it
  reports. The docs cover each, and the documented worker line now takes the `webhooks` queue.
- **The shipped config listed settings nothing reads.** The `sync` and `null` queue connections
  (no such drivers), the schedule's `settings` block, `queue_mapping` and each job's `queue`,
  `timeout` and `retry_attempts` (scheduled jobs run inline in the scheduler; **Run now** uses the
  `default` queue), the extension installer's `auto_enable`, the API's `allowed_operators` and
  `MAIL_BCC` are gone. The notification retry job now gets its limit under `options`, where it
  reads it; the configuration reference no longer claims `SCHEDULE_QUEUE_*` route anything.
- **`permissions:diff` can see Thallo's permissions.** Thallo declares its `content_permission`
  middleware in `permissions.enforcing_middleware`, so the framework's diff counts the permissions
  it enforces once the framework release that reads the setting is installed.
- **Analytics kept recording content and collection events after it was switched off in the
  admin.** The event bridge read only the config file's capability map at boot. It now checks the
  Extensions › Capabilities switch on every event.
- **`LOG_RETENTION_DAYS` changed nothing.** The scheduled log cleanup reads its retention from
  `options.retention_days`; the shipped schedule passed `retentionDays`, so every site kept thirty
  days of logs whatever it set. The schedule now passes the key the job reads.
- **Removing a field said migrations were "planned for a later release".** Delete and rename
  migrations have shipped; the refusal now names the migration route and says a field cannot be
  retyped. The API key form's scope example was `write:posts`, which grants nothing Thallo
  checks; it now shows `read:content` and `read:content:posts`.
- **A referenced entry's page settings leaked into the delivery API.** The editor-only
  `_presentation` key was stripped from the requested entry but not from the entries its
  reference fields expand to, so each one carried its title and layout settings into the public
  JSON. They are now dropped at every depth, in reference and blocks fields alike.
- **Admin messages that said something false.** Restoring a version said the draft now carried
  that version; the restore makes it the live page again and leaves the draft alone, and the toast
  now says so. The workspaces capability told you to run `extensions:enable`, which refuses a
  protected provider; it now points at Settings › Workspaces. Deleting a webhook no longer claims
  its delivery history goes with it. The doctor's failure line, the bulk-locale error, the
  Rendered-delivery hint, the shared-fields banner, the roles page, the block-type template hint
  and the import hint for Markdown each described behaviour Thallo does not have, and now describe
  what it does.
- **The Design view could publish a page that has no URL.** Publishing succeeds without a route
  and the page then renders nowhere; the form editor saves the slug first, but the Design view has
  no slug field and published anyway. It now refuses, and says to set the slug in the editor's
  Publishing panel.
- **A new logo, favicon or site name was served stale.** The page cache was cleared when colours
  or the design changed, not when these did, so visitors saw the old ones for up to
  `render.cache_ttl`. Saving any of them now clears it.
- **Renaming the site in the admin changed nothing visitors see.** Settings › General › Site name
  fed only the starter header; templates and `og:site_name` read `RENDER_SITE_NAME`, the SEO title
  read `SEO_SITE_NAME`, and the shop and account pages kept copies of the first. The setting is now
  the one source for all of them, read per request. `RENDER_SITE_NAME` and `SEO_SITE_NAME` are
  gone: set the name in the admin (`SITE_NAME` remains its default).
- **The sitemap and `robots.txt` answered 409 on a stock install.** They read only
  `PUBLIC_URL_BASE`, a key no `.env.example` names. They now use the site's canonical origin —
  `BASE_URL`, or a workspace's own address — resolved per request, with `PUBLIC_URL_BASE` still an
  override. The `localhost` default still answers 409, and the message now names `BASE_URL`.
- **Contact forms never emailed anyone.** The form block promised an email to its recipient, but
  nothing implemented the mail sender, so the notifier returned without sending or logging. Form
  notifications now go through the email channel and **Settings › Email**, like the rest of
  Thallo's mail. And an `email_only` form used to lose every submission it could not send — with
  no mailer, all of them; it now stores a submission whose email did not go.
- **The nightly database backup ran on every production site and backed up nothing.** The
  framework's backup task reads connection settings the stock `config/database.php` does not have,
  takes the MySQL path on a PostgreSQL site and logs its own failure as a finished job. It is now
  off by default (`DB_BACKUP_ENABLED`) until the task works. Take your own dumps
  (docs/operations/04-backups.md).
- **Every import started from the admin failed to find its file on a real install.** The upload
  writes to the site's `storage/uploads`; the root the import job read it back through was
  computed inside the `thallo-core` package's own config, which on an install lives under
  `vendor/`, so the job looked in `vendor/glueful/storage/uploads`. The root now defaults to the
  uploads disk's own root, where the upload writes; a site that sets it itself still wins. Nothing
  to change on an existing site. Found by the writer of the import guide.
- **The production guide's queue worker never ran an import.** Its systemd unit listed the queues
  `default,maintenance`, and the guide said Thallo dispatches to those two only. Imports and
  exports go to `import-export`, and a worker runs only the queues it is given, so an import
  started under Settings › Import / Export stayed "queued". The unit now lists `import-export`,
  and the guide names tenancy's two queues as well (docs/production.md).
- **The production guide recommended a queue setting that does not exist.** It told a small site
  to set `QUEUE_CONNECTION=sync` to run jobs inline, and `.env.example` listed `sync` and `null`
  as choices. Only the `database` and `redis` drivers exist: with `sync` no driver resolves and
  no job runs. The guide now says so and points at draining the queue from cron instead
  (docs/operations/03-scheduler-and-queues.md).
- The README sent readers to "Settings → Extensions", and the documentation guide to "Settings ›
  Capabilities". Both are **Extensions › Capabilities**.

### Changed
- `.env.example` leaves mail unset: its placeholder host and sender counted as configured, so a
  new site reported mail as available and failed at the first send. It also documents
  `SESSION_COOKIE_SECURE`. `config/uploads.php` drops two keys nothing read
  (`validate_mime_by_content`, `max_filename_length`).
- `docs/` is laid out as the documentation's five sections (`getting-started`, `concepts`,
  `guides`, `reference`, `operations`), and the four existing pages carry front matter that puts
  each in its section. They stay where they are: other files link to them by path.
- `.env.example` lists every setting the shipped config reads that it left out: `PREVIEW_TTL`,
  `CONTENT_SCHEDULER_ENABLED`, `VERSION_KEEP`, `VERSION_MAX_AGE_DAYS`,
  `WORKFLOW_ALLOW_SELF_REVIEW`, `PUBLIC_URL_BASE`, `MEILISEARCH_HOST`, `MEILISEARCH_KEY`,
  `TENANCY_TRASH_RETENTION_DAYS` and `TENANCY_HOST_COOLDOWN_DAYS`, each commented with its default.
- `config/payvia.php` is no longer shipped. It copied the payment extension's defaults because a
  cached boot once skipped extension `register()`; the framework now runs it, and the copy had
  already fallen behind the extension. The default theme's `menus` key, which nothing read, is gone.

### Upgrade Notes
- **A collection's `filter[field][like]` changed.** It ignores case now (it was case-sensitive on
  PostgreSQL), and a `%` or `_` in the term matches that character instead of acting as a
  wildcard. A client that relied on either gets more rows, or fewer.
- **Thallo now requires glueful/framework 1.87, glueful/meilisearch 2.0, glueful/subscriptions
  2.4, glueful/payvia 2.9, glueful/users 2.5 and glueful/import-export 1.2.1.** The documented
  sequence applies — `composer update && php glueful thallo:provision` — which runs the plan
  price migration with the rest.
- **Add the `blob_purge` job to your `config/schedule.php`** (copy it from a new site's file) so
  deleted uploads leave the disk; your schedule replaces the framework's list.
- **Set `MAIL_HOST` and `MAIL_FROM`** if they are unset: mail no longer falls back to a placeholder
  host and sender, and reports itself unconfigured instead.
- **Uploaded images are now stripped of their metadata.** `UPLOADS_STRIP_EXIF=false` keeps it.
- **Meilisearch's own commands moved to `meilisearch:*`.** `search:status` and `search:reindex`
  are Thallo's and unchanged.
- **Check the default language** in Settings › Languages: the site now uses it everywhere. A
  default locale saved in Settings › General before this release, and `I18N_DEFAULT_LOCALE`, no
  longer override it.
- **Run `php glueful thallo:media:rebuild-usage` once** so the media library's **Used in** lists
  include images already placed inside blocks.
- **Add `'workflow.bypass'` to the `owner` and `admin` lists in your `config/tenancy.php`** if you
  run workspaces: that file is your own copy, and a new install's copy lists it.
- **Delete `config/payvia.php` unless you edited it.** An existing site keeps its copy, and it
  shadows the payment extension's defaults, including ones added since it was written.
- **Delivery API clients: `published_at` changed format**, from `2026-02-11 09:30:00` to
  `2026-02-11T09:30:00+00:00`. A client that parsed the old string by hand should parse ISO-8601.
- If your `.env` sets `RENDER_SITE_NAME` or `SEO_SITE_NAME`, put that name in Settings › General
  › Site name instead; both keys are no longer read.
- **Decide on the backup job.** Your `config/schedule.php` is your own copy and runs
  `database_backup` whenever `APP_ENV=production`. With framework 1.86 it takes a real `pg_dump`
  (needs `pg_dump` on the scheduler host) and fails its job when it cannot. Keep it with
  `DB_BACKUP_ENABLED=true`, or set it to `false` and take your own backups
  (docs/operations/04-backups.md).
- **Add `webhooks` to your queue worker**
  (`--queue=default,webhooks,import-export,tenancy-maintenance`): content webhook deliveries wait
  on that queue.
- **Add the `webhook_cleanup` job to your `config/schedule.php`.** From framework 1.86 your schedule
  list replaces the framework's whole, so the job runs only if it is listed; copy it from the
  shipped `config/schedule.php`.
- **Run `php glueful security:check`** after upgrading: it now runs real checks and can fail where
  it passed.
- **Drop settings nothing reads.** Your own `config/schedule.php`, `config/queue.php`,
  `config/extensions.php`, `config/api.php` and `.env` keep the dead keys listed under Fixed; they
  change nothing, so delete them when convenient. In `config/schedule.php`, give the
  `notification_retry_processor` job `'parameters' => ['options' => ['limit' => 50]]`.
- **Make `LOG_RETENTION_DAYS` count.** In your `config/schedule.php`, change the `log_cleanup`
  job's `'parameters' => ['retentionDays' => …]` to
  `'parameters' => ['options' => ['retention_days' => env('LOG_RETENTION_DAYS', 30)]]`.
- **Check for exposed logs.** Remove a `LOG_FILE_PATH=storage/logs` line from `.env` (logs then go
  to `storage/logs/` under the site), then delete `public/storage/logs/`. Your `config/logging.php`
  is your own copy and keeps the old behaviour until the line is gone; `php glueful thallo:doctor`
  reports any log file still under `public/`. If logs were served, rotate any secret they could
  hold.

## [1.0.0-beta.51] - 2026-09-21 — Developer Preview

A documentation section can be set up and published from the admin, with no shell. And two
things the editor got wrong are put right: the preview bar's Edit and Design links, and the
Tablet stage.

### Upgrade Notes
- No migrations, no new permissions, no dependency changes. The documented sequence applies
  (docs/upgrading.md).
- **Admin URL** (Settings › General, or `RENDER_ADMIN_URL`) is now optional: empty means this
  site's own admin, and the preview bar's Edit and Design links show with nothing set. They used
  to be hidden when it was empty. A site installed from the setup screen holds the site's address
  there, without `/admin`; it needs no change — that value is now read as the admin on the site.
- Importing a `.zip` of Markdown needs PHP's `zip` extension. Nothing else does.

### Added
- **Documentation from the admin, with no shell.** Settings › Import / Export has a new adapter,
  **Markdown folder (.zip)**: zip your docs folder, choose the content type, name any folders to
  leave out, and run it as a dry run and then a commit. It is the same import
  `thallo:import:markdown` runs, so it is repeatable: upload the folder again whenever the files
  change, only what changed is written, a renamed page keeps its entry and redirects, and nothing
  is deleted. The job's **Report** says what each file became, which links lead nowhere and which
  pages no longer have a file. On a site with no docs section the page offers **Set up
  documentation**, which does in one click what `thallo:docs:setup` does (`POST
  /v1/admin/docs/setup`). An uploaded archive is unpacked with care: only Markdown is read out of
  it, a name that points outside the import refuses the whole archive, and its unpacked size and
  page count are capped. Needs PHP's `zip` extension (docs/documentation-sites.md).

### Fixed
- **The preview bar's Edit and Design links led to a 404 on every site installed from the setup
  screen.** Setup saved the admin's address as the site's origin, without `/admin`, so the links
  pointed at the site instead of the admin; the billing return was built from the same value.
  Setup now saves the admin's full address. Sites already installed need do nothing: the site's
  own address, given as the admin's, is read as the admin on it. **Admin URL** (Settings ›
  General) is now optional — empty means this site's own admin, and the links work with nothing
  set. It is for an admin hosted elsewhere, and the page warns, with a one-click correction,
  when the value is not where the admin you are using runs.
- **CSV, Markdown and WordPress imports could not be started from the admin.** The upload on
  Settings › Import / Export accepted only NDJSON and stored every file as `.ndjson`, while each
  importer knows its own files by their extension: a CSV was refused outright. The upload now
  takes what the importers take and keeps the file's kind.
- **The Tablet stage showed the phone layout.** On the Design page, Site › Appearance and Header &
  footer, the Tablet frame was 768px wide but drew its border inside that width, so the page got
  a 766px viewport: two pixels short of where Tablet settings begin. A grid set to two columns on
  Tablet stacked in one, and the Layout tab said Tablet while the stage showed Base. The frame's
  edge is now drawn outside it, so Tablet is 768px and Mobile 390px to the page. Published pages
  were never affected; only what the editor showed.

## [1.0.0-beta.50] - 2026-09-21 — Developer Preview

A design release: your brand colour and your own fonts, animation presets, a theme gallery, and
a library of sections and pages. Beside it, a documentation section any site can use, and search
that runs on the database you already have.

### Upgrade Notes
- One new migration, `search_documents` (the PostgreSQL search index): `php glueful
  thallo:provision` creates it. It is created on every install, whether or not search is on.
- The `thallo.search` capability no longer depends on the `glueful/meilisearch` extension. A
  site that already runs Meilisearch has `MEILISEARCH_HOST` set and keeps using it; to be
  explicit, set `SEARCH_ENGINE=meilisearch`.
- After upgrading, run `php glueful search:reindex` so an existing index holds clean text.
- To upload your own fonts, an existing site's `config/uploads.php` needs `'font/woff2'` in
  `allowed_types`. A new install has it.
- One new dependency, `league/commonmark` (it renders the docs section's Markdown): `composer
  update` brings it in. No new permissions. Otherwise the documented sequence applies
  (docs/upgrading.md).

### Added
- **Your brand colour, and your own fonts.** The accent was one of seventeen colour families;
  it can now also be the site's own brand colour. On Site › Appearance choose **Brand colour…**
  and pick or type a hex. The colour is used exactly as given on a light page; the label on it
  is whichever of white and black reads (one of the two always clears AA, so a button is always
  readable), and on a dark page the colour is lightened until it can be seen. The page says all
  of this before you save, and warns where Thallo changes nothing: a light brand colour is hard
  to read as link text on white. **Typefaces** gained five system pairings — Humanist,
  Geometric, Slab, Mono and System, which cost a visitor nothing to download — and **Custom**:
  upload a `.woff2` for the text, one for the headings, or both, and see each as a live
  specimen. A variable font covers every weight from one file. The theme's own font is no
  longer downloaded on a site whose text is set in another face. Both are previewed in the pane
  before they are saved. The media library now accepts `.woff2` and lists fonts as a type of
  their own. Theme authors: read `--accent-ink` for anything placed on `--accent`, never assume
  white (THEMING.md §9.1, §9.6).
- **Search with nothing to install, and a docs search box.** Content search needed a Meilisearch
  server. It now also runs on the database every site already has: PostgreSQL full-text search,
  with stemming in the page's language, prefix matching for search-as-you-type, titles ranked
  above bodies and highlighted snippets, behind the same `GET /v1/search`. `SEARCH_ENGINE` is
  `auto` (the default: Meilisearch where `MEILISEARCH_HOST` is set, PostgreSQL otherwise),
  `postgres` or `meilisearch`; a choice that cannot be honoured is never swapped for the other
  engine — search is unavailable and `php glueful search:status` says why. Turn search on under
  Settings › General › Content search and run `php glueful search:reindex`. Documentation pages
  then carry a search box in the sidebar and on the index: results as you type, scoped to the
  docs, walked with the arrow keys, focused with `/`; without JavaScript there is no box rather
  than a dead one. Themes get `search_enabled()`. What is indexed is now the words a reader sees:
  rich text without its tags, Markdown without its syntax, and never a field that only holds a
  URL or a file path — run `search:reindex` once to refresh an existing index.
- **A documentation section for any site.** A folder of Markdown in git becomes a docs section:
  a sidebar of sections, the page, an "On this page" outline, previous and next, and an "Edit this
  page" link, with `/docs` as its index. `php glueful thallo:docs:setup` makes the content type (a
  Markdown body kept as plain text, a section and an order for the sidebar, a summary) and lets
  the site list it; `php glueful thallo:import:markdown docs --type=docs --publish` imports the
  folder. The import is built for a deploy script: a file lands on the page it made last time,
  only changed pages are written, a changed slug leaves a redirect, a file that is gone is
  reported and never deleted, and `--dry-run` says what would change. Front matter is optional —
  a file's name, folder, `NN-` prefix and first heading say the rest — and links between `.md`
  files become links between the pages. The body is GitHub-flavoured Markdown (tables, task
  lists, fenced code through the theme's own code block); raw HTML in a source file is stripped.
  Themes get three functions: `markdown()`, `markdown_toc()` and `entry_tree()`, and every entry
  template now receives its `type`. Not yet: colouring inside code listings, and images that
  travel with the import (docs/documentation-sites.md).
- **A section and page library.** The designer's Blocks tab has three views: **Blocks**, **Sections**
  and **Pages**. Sections are ready-made parts of a page, each shown by a thumbnail of its real
  render: four heroes, feature grids, how-it-works steps, numbers, testimonials, pricing plans, an
  FAQ, two calls to action, an about section, latest posts and a contact form. A section is one
  block, so it is added like any block — click it, press Enter in the filter, or drag it onto the
  stage — and once on the page it is simply your blocks, to edit, restyle and rearrange. Pages are
  starter pages made of those sections — Landing, About, Pricing, Contact, Services — and one click
  lays the whole page down as a single step, so one undo takes it back out. Sections are built the
  way the structure picker's Section preset builds one, carry placeholder copy and need no media,
  so each is complete as inserted; a contact form asks for its recipient, as a new form block does.
  A section that would nest too deep where it would land is refused with the reason, and a section
  that needs a block type the site has switched off is not offered, nor is a page made of it. The
  library is Thallo's own for now: themes and packs cannot add to it yet.
- **A theme gallery.** Site › Appearance showed the live theme as a name in a select. It is now a
  gallery: each theme is a card with its screenshot, title, version, author, description and
  tags, and the live one is marked. Choosing a card shows that theme in the preview beside it;
  Save makes it live, as before. A theme describes itself with optional `theme.json` keys —
  `title`, `description`, `author`, `tags`, `screenshot`, `colors` — and a `screenshot.jpg` at its
  root is found without being named. A theme with no screenshot gets a thumbnail drawn in its
  own `colors`, so a card is never blank. None of the keys is required, and a wrong value is left
  off the card rather than breaking the theme. The default theme ships its card and a real
  screenshot, rendered from its own templates; a duplicated theme starts with a card of its own
  that says where it came from (THEMING.md §1).
- **Animation presets.** The designer's Style tab has a **Motion** group. **Entrance** brings a
  block in as it scrolls into view — fade, fade up or down, slide from the left or right, zoom in —
  with a **Duration**, a **Delay**, and **Repeat** (once, or every time it comes back into view).
  A container's **Stagger children** brings its children in one after another. **Ken Burns** makes
  a picture drift slowly inside its frame — zoom in or out, pan left or right — on a Container's
  background image or video and on a Hero's picture, a hero slide in a carousel included. Every
  block takes an entrance except the parts of another block (a tab, an accordion item), the spacer
  and animated text; a block type made in the admin takes one when its **Motion** style group is
  ticked. Motion can be saved in a style class like any other setting.
  A theme writes nothing for it. A page with no entrance loads no script; a page with one gets a
  small inline flag in its head and a deferred script, so nothing flashes before hiding. Visitors who ask for reduced motion, browsers without `IntersectionObserver`, and
  a page whose script never arrives all see the block simply shown. In the designer motion is held
  still, since a hidden or moving block cannot be edited, and the Motion group's **Play** replays
  the selected block on the stage. Under a strict Content-Security-Policy, add the flag's hash to
  `script-src` (THEMING.md §12.6). The settings reach an existing site with
  `php glueful thallo:provision`.
- **Style settings for the block types you make.** A block type created under Settings › Block
  types could have fields and a template, but its Style tab in the designer stayed empty: only
  block types declared in code could be styled. Its editor now has a **Style settings** card —
  tick the groups the block should offer (spacing, width, placement, typography, colours,
  backdrop, corners, border, shadow, visibility, minimum height, overflow, sizing in a parent
  layout) and they appear in the designer's Style and Layout tabs for that block, style classes
  included. The settings land on the block's outermost element, so its template adds
  `{{ style_classes('root') }}` and `{{ style_attrs('root') }}` there; the card shows the snippet.
  Choosing groups for a block whose template does not emit them yet is refused, with the line to
  add, rather than breaking the block. The style settings of Thallo's own block types are shown
  read-only (THEMING.md §12.3).

### Changed
- The Appearance page's settings column is 25rem wide, the width of the side panel on the Design
  and Header & footer pages, so the three pages line up. Accent and Neutral sit one under the
  other, like every other field in the column: side by side at that width, the longer description
  wrapped and pushed its select out of line.

### Fixed
- In dark mode the **Dark hero** and the **solid pricing plan** showed white text on a light
  fill: both paint with the ink colour, which turns light in dark mode, but took their text
  from the accent's label colour, which stayed white. They now take the page ground, the pair
  that inverts in both modes; text over pictures reads a new fixed `--on-media` token. Found
  while making the accent's label colour follow a brand colour.
- The structure picker's **Section** and **Section split** presets wrote the colour of their
  eyebrow and lead text in a shape only responsive settings take, so a page holding a freshly
  made section was refused on save with "is not responsive". They now write the colour as the
  plain value it is, and a test holds every preset's children to the shape the server accepts.

## [1.0.0-beta.49] - 2026-09-20 — Developer Preview

The Appearance page gives the room back to its preview.

### Upgrade Notes
- No migrations, no new permissions, no dependency changes. The documented sequence applies
  (docs/upgrading.md).

### Changed
- The Appearance page's settings column is back to its original width, leaving the room to the
  preview. The logo fields stay one under the other, which is what stopped them crowding.

## [1.0.0-beta.48] - 2026-09-20 — Developer Preview

Previews, the storefront and the account pages load their styles and scripts on hosts set up as
the production guide says.

### Upgrade Notes
- No migrations, no new permissions, no dependency changes. The documented sequence applies
  (docs/upgrading.md). **No web-server change is needed**: the asset URLs that moved are now
  inside `/_thallo/*`, a prefix the production guide already has a host hand to PHP.
- `thallo:provision` clears the rendered-page cache, so pages pick up the new asset URLs. If a
  CDN or Varnish sits in front of the site, purge it too: a page it still holds links the old
  `/_shop/assets/…` or `/_account/assets/…` URLs, which no longer exist.
- A theme or template of your own that links `/_shop/assets/…` or `/_account/assets/…` directly
  should link `/_thallo/shop/…` and `/_thallo/account/…` instead.

### Fixed
- **The Appearance page's preview loaded unstyled** on a host set up as the production guide
  says (nginx with a static-file rule, CloudPanel's included): the framed page asked for its theme
  stylesheets and font at `/_preview-assets/…`, which is outside the prefixes the guide has a host
  hand to PHP, so the web server answered them 404 itself. Two causes, both fixed. A *themed*
  preview's assets are now served under `/_thallo/preview-assets/…`, inside the documented
  `/_thallo/*` prefix — this had been broken for every themed preview on such hosts, not only
  this page. And the Appearance preview no longer names a theme unless you have chosen a
  different one from the live theme, so an ordinary preview is an ordinary preview again, served
  from the site's usual asset URLs. No web-server change is needed.
- **The storefront's and the account pages' scripts and stylesheets could not load** on the same
  kind of host, for the same reason: they were served from `/_shop/assets/…` and
  `/_account/assets/…`, outside the prefixes the guide has a host hand to PHP, so the web server
  answered them 404 — a shop or an account page without its script or its styling. They are served
  under `/_thallo/shop/…` and `/_thallo/account/…` now. A test now sweeps every route for this
  fault, so a new asset route outside the proxied prefixes fails the suite.

### Changed
- The Appearance page's settings column is wider, and its logo fields sit one under the other:
  side by side, their descriptions wrapped to different heights and pushed the two upload boxes
  out of line. Each field now says in a line what it is for, with its fallback rule under the box.
- The notice on Settings › General is one line: "For the theme, colours, design or logos, go to
  Site › Appearance."

## [1.0.0-beta.47] - 2026-09-20 — Developer Preview

A security fix for installs with workspaces, and the site's look gets a page of its own with a
live preview.

### Upgrade Notes
- **Security — upgrade if you use workspaces.** Provision had been re-granting cross-workspace
  authority to the `administrator` role; see Security below. This release's one migration, run by
  `thallo:provision`, takes it off that role. An administrator who should reach every workspace
  needs the `workspace_manager` role from now on.
- One migration, no new permissions, no dependency changes. The documented sequence applies
  (docs/upgrading.md).
- The theme, colours, design settings and logos are edited under **Site › Appearance** now, not
  Settings › General. The settings themselves are unchanged.

### Added
- **A live preview on the Appearance page**: your homepage, framed beside the settings, wearing
  the look as you choose it — theme, accent, neutral, corners, typefaces and page ground — at
  desktop, tablet or phone width, before anything is saved. It replaces the "Preview on site"
  button, which opened a new tab and showed colours only; the design settings could not be
  previewed at all. **Open** still gives you the full page in a tab. It needs a homepage to be set
  (Settings › General); logos and the site icon show once saved.

### Changed
- **The theme, its colours, the design settings and the logos moved** from Settings › General to a
  page of their own, **Site › Appearance**, first in the Site group beside Header & footer and
  the Theme editor: everything about how the site looks is now in one group, and General keeps how
  it behaves — identity, homepage, listings, localization, delivery and feature toggles. General
  links to the new page. Nothing about the settings themselves changed, and nothing needs
  migrating. Each page now saves only its own settings, so a save on one can no longer write a
  stale copy of the other's back.

### Security
- **Provision re-granted cross-workspace authority to every administrator.** The authority
  migration keeps `tenancy.access_any` and `tenancy.manage` — entering and managing ANY
  workspace — off the `administrator` role: they belong to the superuser and to the
  `workspace_manager` role. But `thallo:provision`, run on every upgrade, granted the
  administrator role every permission it did not currently hold, and so handed both back. On an
  install with more than one workspace, an administrator could then enter workspaces they were
  never given. Both permissions are now withheld from that role, and a migration removes them
  where a provision had re-granted them. It affects installs using workspaces (the tenancy pack);
  on a single-site install the permissions unlock nothing. **If an administrator of yours should
  reach every workspace, give them the `workspace_manager` role** — that is what it is for — since
  this upgrade takes the permission off the administrator role itself.

### Fixed
- A themes response that lacked its list left the settings page on its loading skeletons for
  good. It now hides the Theme card, as a failed request always did.

## [1.0.0-beta.46] - 2026-09-19 — Developer Preview

The header and footer are styled from the admin — the bars and the blocks in them — and the Style
tab gains border sides, background opacity, backdrop blur and line height.

### Upgrade Notes
- One migration, no new permissions, no dependency changes.
- The documented sequence applies (docs/upgrading.md). The style schema and the compiler both move
  on, so the compiled stylesheet is rebuilt under a new hash on the first request after PHP-FPM is
  reloaded; `thallo:provision` brings the Container block's new settings to an existing install.
  One migration, run by provision: it adds the hero's two gradient fields to an existing install.
  A region's style needs none — it is stored in the settings a region already has.
- A theme with its own `layout.twig` keeps working, and its header and footer ignore the new Style
  tab until the template emits `region_style_classes()` on the bar and its inner element. A theme
  with its own stylesheet should also name each bar's colour in `--t-surface-default`, or a
  Background opacity with no colour chosen paints the bar transparent. Both are in THEMING.md
  ("Regions").

### Added
- **The header and the footer have a Style tab**, on the Regions page beside their content:
  padding, margins, shadow, corners, a border, colours, Background opacity and Backdrop blur. The
  viewport buttons choose the breakpoint being edited, and the preview shows every change before
  it is saved. Untouched, a bar looks exactly as the theme draws it, and **Use theme default** on
  any setting gives the theme's value back. A rounded, lifted, see-through header that floats off
  the page edge is now a matter of settings.
- **Blocks in the header and footer have their settings on the Regions page.** Every card there
  has a **Block settings** button: it opens that block's Layout, Style and Advanced tabs — the
  ones the Design page shows — so a logo, a menu or a button in the header can be padded, coloured,
  laid out, given style classes, an anchor or CSS classes without leaving the page. The preview
  shows each change, and Save stores them with the region. Saving a block's styling *as* a style
  class stays on the Design page; classes made there can be applied here.
- **The hero's gradient takes a colour and a strength.** Two new fields beside Background in the
  Block tab: *Gradient color* — the theme accent, as before, or any of the seventeen colour
  families the site accent offers, in their light and dark values — and *Gradient strength*:
  subtle (the faint wash a hero always had), medium or strong. They apply to the gradient
  background only, and an untouched hero is unchanged.
- **Line height** joins Size and Weight under Typography in the Style tab, for every block with
  typography settings: tight, snug, normal, relaxed or loose, per breakpoint. The values are
  ratios, so a line's height follows the text's size.
- **Border sides**: a border on all sides or on one — top, right, bottom or left — for every block
  that has border settings, under Effects.
- **Background opacity and Backdrop blur**, beside Background, for the Container block and the two
  regions: how much of the background colour shows, and how much of what lies behind it is
  blurred. The opacity works with a chosen colour or, with none, on the colour the theme paints.

### Fixed
- Switching **Sticky** on cost the header its translucency: the sticky rule repainted the bar with
  a solid background, over the theme's see-through one, so the blur behind it showed nothing.
  Sticky now only pins the bar.
- The style class editor offered to "Save as style class" — from inside a style class. The offer
  is now the block inspector's alone.

## [1.0.0-beta.45] - 2026-09-19 — Developer Preview

One style class goes on as many blocks as you choose it for.

### Upgrade Notes
- No migrations, no new permissions, no dependency changes. The documented sequence applies
  (docs/upgrading.md).

### Fixed
- A style class could be applied to only one block per visit to the Design page. In the Advanced
  tab, choosing a class worked once; choosing the same class on the next block did nothing, with
  no message — so a class meant for every tab's panel or every card reached the first of them.
  The picker emptied its own value after a choice while the select kept the last one inside
  itself, and choosing it again was no change. The picker's value is now held empty, so every
  choice is reported, a repeated one included. Until you upgrade, reloading the page before each
  block works around it.

## [1.0.0-beta.44] - 2026-09-19 — Developer Preview

A feature's marker and a tab strip take their own corners in the Style tab, and the Design view
no longer offers a layout the server refuses.

### Upgrade Notes
- No migrations, no new permissions, no dependency changes.
- The documented sequence applies (docs/upgrading.md). `thallo:provision` brings the Feature
  block's new Marker settings and the Tabs block's new Tabs settings to an existing install. The
  style schema and the compiler both move on, so the compiled stylesheet is rebuilt under a new
  hash on the first request after PHP-FPM is reloaded. A theme that overrides `feature.twig` or
  `tabs.twig` keeps working; to make the marker styleable, add `{{ style_classes('marker') }}` to
  the marker's class attribute, and for the tab strip `{{ style_classes('bar') }}` to the list's
  and `{{ style_classes('tab') }}` to every label's (THEMING.md §12.3).
- A theme of your own should define `--radius-sm` and `--radius-md` beside `--radius` and
  `--radius-lg` if it reuses the default theme's block styles.

### Added
- **A feature's marker has its own corners and shadow**, in the Style tab under **Marker** — for
  its icon chip or its number badge. They are separate from the block's own Corners and Shadow
  under Effects, which stay the card's: a round, lifted badge on a square card, or the reverse.
- **A tabs block's strip has its own corners**, in the Style tab under **Tabs**: *Bar corners* for
  the whole strip and *Active tab corners* for the pill behind the selected tab — a fully round
  bar with round pills, say. The block's own Corners under Effects stay the panel's, below the
  strip. The strip's variant and colours are still the Block tab's.

### Fixed
- The Design view offered layouts the server then refused. A container cannot sit at the deepest
  level — it holds blocks, and they need a level below it — but the editor counted an empty
  container as if it held nothing, so it offered a column split inside a tab's content, or let a
  container be dropped five levels down, and only Apply said no: a "Validation failed" naming a
  field path, "exceeds maximum block nesting depth (5)". The editor now applies the server's rule:
  those splits are shown disabled with the reason ("Would nest deeper than 5 levels") and such a
  drop is refused where you make it.
- The default theme's badges and tabs had square corners where its stylesheet says rounded: the
  feature block's number badge and icon chip, the tabs' pill strip and its tabs, and the boxed
  tabs. They read `--radius-md` and `--radius-sm`, which the theme never defined, and a declaration
  that reads an undefined variable silently does nothing. Both are defined now — 6px, and the
  theme's base radius — matching the Style tab's own `sm` and `md`. The code block's text colour
  read an undefined variable too, and now names the theme's text colour.

## [1.0.0-beta.43] - 2026-09-19 — Developer Preview

The Block tab edits a block completely, a shortcode can be styled, and a shell snippet reads as a
terminal.

### Upgrade Notes
- No migrations, no new permissions, no dependency changes.
- The documented sequence applies (docs/upgrading.md). `thallo:provision` brings the Shortcode
  block's new style settings to an existing install. A theme that overrides
  `shortcodes/thallo-version.twig` or `shortcodes/copyright.twig`, or ships shortcodes of its
  own, keeps working unchanged; to make one styleable, add `{{ style.classes|default('') }}`
  inside its element's class attribute (THEMING.md, "shortcode").

### Added
- A Shortcode block can be styled from the Design view: **background, text and border colour,
  border, radius and shadow**. They land on what the shortcode renders — the version pill, the
  copyright line — and not on the full-width wrapper around it, where a background would have
  painted a bar across the page. Spacing, visibility and the item settings stay on the wrapper.
- **A shell snippet reads as a terminal.** In a Code block set to `bash`, a line you start with
  `$ ` shows its prompt in the accent colour and a line starting with `#` is muted. The prompt is
  drawn, not written: the Copy button — and a selection made by hand — takes the command without
  it, and the copied text no longer ends in a newline, which pasted into a terminal would have run
  the last command. A long command still wraps rather than scrolling, and now wraps under the
  command instead of under the prompt. Other languages are untouched.
- The version pill's dot follows the text colour, so recolouring the text brings it along. Two
  entries in the shortcode's params adjust it: `"dot": false` hides it, and `"dot_color"` takes
  one of the theme's colour names (`accent`, `text`, `muted`, `accent-contrast`, `background`).

### Changed
- **In the Design view, the Block tab's Content is the block's whole form**, as the main Content tab
  has it. A field that holds other blocks — a container's content, a hero's links, an accordion's
  items, a tab set's tabs — now shows those blocks as cards you can open, edit, reorder, duplicate
  and remove, where it used to be one line ("links: 2 blocks") and an Add button; you no longer
  leave the block to work on what is inside it. A rich text body has its editor there too, where
  the tab used to say only "Edit the text directly on the stage": useful for a block hidden at the
  breakpoint you are viewing, a narrow column, or a long text. While that text is being edited on
  the stage the panel's editor is read-only and says so, so the two never hold it at once.
- The default theme draws the Code block as a window: a tinted title bar with three lights over a
  light body, and a filled Copy button. A theme that overrides `blocks/code.twig` keeps its own
  markup; to get the prompt and comment treatment, copy the `bash` branch of the shipped template.

## [1.0.0-beta.42] - 2026-09-18 — Developer Preview

The Design view's side panel fits its content: no sideways scroll, and nothing under the scrollbar.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM. No migrations, no new permissions, no
  contract or theme changes — this release changes the admin only.

### Fixed
- The Design view's side panel scrolled sideways and its scrollbar sat on top of the content —
  over the state badges, the breakpoint chips, the link toggle, the last column of track swatches,
  and the right-hand tiles of the Blocks tab. The panel's content ran flush to the edge it scrolls
  at, which is where macOS draws its scrollbar, and a marker that overhangs the last breakpoint
  chip by two pixels was enough to make the whole panel scroll — whenever a setting was made at
  the desktop breakpoint, the one the page opens on. The panel now keeps a gutter clear of the
  scrollbar on every tab, and its content keeps the width it had.
- In the Outline, the row for an empty slot was wider than the panel by exactly its indent, so a
  nested empty container made the panel scroll sideways, further with every level.

## [1.0.0-beta.41] - 2026-09-18 — Developer Preview

A container is Flex or Grid and nothing else; a grid can be seen and filled on the stage; and a
style class can edit the layout it carries.

### Upgrade Notes
- **Breaking, with no content migration.** A container's layout is now Flex or Grid; the stacked
  ("block") mode that beta.40 offered is gone. A container that was never given a mode needs
  nothing: the default is a flex column that spaces its children as the stack did. A container or
  a style class that *stored* the stacked mode is invalid — saving it is refused, naming the
  field — and the Layout tab shows it as such with the way out (below).
- The documented sequence applies (docs/upgrading.md), and nothing more is needed for the
  stylesheet: the style schema and the compiler each move by one version, both are part of the
  compiled stylesheet's hash, and it is compiled under the new hash on the first request after
  PHP-FPM is reloaded. No migrations, no new permissions.
- A theme that ships its own `blocks.css` must carry the container's new defaults
  (THEMING.md §12.3a): the content area is a flex column with a `--space-5` gap, and no child of a
  container has a default vertical margin in any mode.

### Added
- A grid is drawn on the stage. The Design view outlines a grid container's tracks — while it is
  empty, while it or one of its children is selected, and while a block is dragged over it — so
  choosing Grid and a track count shows something. The outline follows the breakpoint being
  edited, takes no clicks, and exists only in the editor: nothing is stored and nothing reaches
  the public page. An empty grid's "Drag a block here" now sits in the first cell rather than
  across the whole row.
- **Fill empty cells.** A grid whose last row has room offers to complete it with column
  containers, each a place to build on its own — from the Layout tab under the Grid controls, and
  from the placeholder of an empty grid on the stage. The whole fill is one change, so undo takes
  every cell back together. When it cannot run the button stays, disabled, and says why: the last
  row is full, or the grid sits too deep for a cell to hold a block.
- A layout the contract no longer offers is shown as invalid rather than hidden. The Layout tab
  names the value and the breakpoint it sits at and offers **Replace with Flex** and **Remove**;
  when a style class supplies it, the tab names the class and opens it, and the class editor lists
  it under "Needs attention" with the same two actions.

- **A Layout tab in the style class editor.** A class can carry width, placement, content
  alignment and every layout setting — mode, direction, wrap, tracks, alignment, gaps, content
  width, gutter, minimum height, overflow, and the item settings — and now has somewhere to edit
  them, beside Style. A class is applied to many blocks in many places, so its tab hides nothing
  on the strength of a mode or a parent it does not have: every setting is always there, under a
  label saying where it takes effect — Applies in Flex, Applies in Grid, Applies in a Grid parent,
  Applies in a Flex parent. Where a class sets one mode and also holds the other's settings, the
  tab says they are retained and where they apply, and predicts nothing: a block or another class
  may set the mode differently and still take this class's direction. Both tabs carry a standing
  note that a declaration applies only to blocks that support that property.

### Changed
- A container arranges its children as **Flex or Grid** — the separate stacked mode is removed,
  since a flex column is a stack. An untouched container is a flex column whose gaps default to
  the theme's block spacing (`spacing.xl`), so a stack keeps the distances it had. One rule covers
  both modes and both axes, with a recorded consequence: a flex row or a grid whose gaps were never
  set had none, and now gains `spacing.xl` between its items. Set the gap to None to have them
  touch again.
- The Layout tab opens on **Container**, then Box, then As an item. The mode is set once, under
  the label Layout, as Flex or Grid, and the controls that mode uses — direction and wrap, or
  tracks, then alignment and gaps — sit directly beneath it; the separate Children section is
  gone. Controls that are unset show the default in force (dashed) instead of reading as empty.
- An authored **Width** now asks for the width as well as limiting it: "fill the available space, up
  to this maximum". Inside a container's default column a placed block therefore fills up to its
  width instead of shrinking to its text, and in a flex row an authored width is the block's
  starting size — which can change how a row's items are sized and where they wrap. A theme that
  does not use `box-sizing: border-box` must account for a padded block with an authored width.

- **In the style class editor, a setting says what the class declares.** An untouched setting
  read "theme", which is true of a block and not of a class: what a block ends up with is decided
  by its other classes, its own settings and the theme. It now reads **Not set in this class** —
  only when nothing reaches that breakpoint from an earlier one — and otherwise **Inherited from
  base** (or md), naming the breakpoint that declares it, **Theme default, set here**, or **Theme
  default, from base**. A setting that does not vary by screen size — overflow, radius, the
  colours, the border — says **Applies at all sizes**. The two actions are named for what they do:
  **Remove** deletes the declaration at the breakpoint being edited, which may bring an earlier
  one back into view, and **Use theme default** sets the theme's value from that breakpoint up.
  The block inspector's wording is unchanged.

### Fixed
- Since beta.40 a style class could *hold* width, placement, content alignment and layout settings
  — Save as style class lifts them, and they take effect on the page — and could not show or edit
  any of them: those properties had moved to the block inspector's Layout tab, and the class
  editor had only Style. See the new Layout tab, above.
- In the style class editor, linked sides — padding, margin, and now gap — saved only one of the
  sides they were meant to set: one click writes every side, and each write was built on the value
  from before the click. All of them are kept now.
- A style class that could not be saved said only that: the confirm dialog stayed open over the
  form and nothing named the problem. The refusal now closes the dialog, lists each refused field
  above the editor — the setting, its breakpoint and the reason — and leaves everything you typed
  in place. A class that still holds a layout value the contract no longer offers is refused
  until that value is repaired, whatever else you were editing; it is listed under Needs
  attention on the same page, and once repaired the same draft saves.
- In the Design view, ⌘Z and ⇧⌘Z did nothing after a click on the stage — selecting, moving,
  duplicating or deleting a block there — because the keystroke stayed in the preview and never
  reached the editor; only the toolbar's buttons worked. The stage now passes undo and redo on.
  While you are typing in a block, ⌘Z is still the undo of your typing.
- The Design view of a page that had never held a block — created with a title and nothing else —
  showed no "Drag a block here" and no +, and a block dragged onto the empty page did nothing;
  only clicking a block in the Blocks tab worked, after which both appeared. The stage now has its
  empty body to drop into from the start.

## [1.0.0-beta.40] - 2026-09-18 — Developer Preview

Layout is a setting: one Container arranges its children as a stack, a flex row or a grid, and
Columns, Grid and Section are compositions of it.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes. No migrations, no new permissions; framework 1.85.8 remains the requirement.
- **Breaking, with no content migration.** The Columns, Grid and Section blocks are removed, and
  the Container's layout moved from data fields to style settings. Stored content is not
  converted: a Columns, Grid or Section block already in an entry renders nothing on the public
  page (an HTML comment, and a logged miss), and a Container keeps its children but loses the
  width, minimum height and alignment it was given. Rebuild those parts from a Container — the
  structure picker's presets produce each of the old arrangements.
- A theme that overrides `container.twig` must follow the new contract (THEMING.md §12.3a): the
  root tag comes from `data.element`, and `style_classes('inner')` goes on the inner element.
  Overrides of `columns.twig`, `grid.twig` and `section.twig` are no longer rendered.
- Column layouts now begin at 768px rather than 641px.

### Added
- A Layout tab in the block inspector, beside Content: Box (width, placement, minimum height,
  overflow), Container (how children are arranged, the content width and its gutter) and Children
  (the controls the mode in force actually uses — tracks for a grid, direction and wrap for a flex
  row). A block sitting inside a container also gets As an item: span against a grid parent, basis,
  grow and shrink against a flex one. Tab membership is per property, so a control appears wherever
  it belongs rather than wherever its capability group does.
- Layout is part of the style contract: display, direction, wrap, alignment, track counts, both
  gaps, content width, gutter, minimum height and overflow, each responsive and resettable per
  breakpoint, each written as a class the compiled stylesheet carries.
- A structure picker: a container you have just inserted offers Stack, Row, the column splits, a
  grid and the two Section compositions in its empty slot. Choosing one writes the whole
  arrangement as a single change, so undo takes it back in one step.
- Switching a container between stacked, flex and grid keeps the settings the other mode used, and
  the tab says which ones are being kept and ignored.

### Changed
- The Container carries its layout as settings rather than data fields, and gains an element
  choice: div, section, article, aside, header or footer.
- Heading and Rich text gained Placement and width, so a block can size and place itself inside a
  container.
- A block that clamps itself to the page measure has that clamp released inside a container, so it
  fills its cell instead of carrying a second gutter into it. An authored width, placement or
  padding still wins.
- Spacing inside a container comes from the container: the gaps space the children in flex and grid
  modes, and the container's own padding governs its edges. A single-paragraph rich text
  contributes no margin of its own.
- A Section composition's title and description take the theme's heading and text scales, so they
  are smaller on narrow screens and larger on wide ones than the fixed sizes they replace. On an
  inverted band the description reads at full contrast.
- A reversed Section composition places the content before the header in the reading order, which
  now follows the visual order.
- Column layouts sit side by side from 768px rather than 641px, and stack below that; a Grid's
  two-column step likewise begins at 768px. The contract's breakpoints are 768px and 1024px.

### Fixed
- Clicking a block on the stage while the editor was still loading could leave the Block inspector
  on "Select a block on the stage or in the outline" for a block the stage showed as selected,
  until it was selected again. The inspector now picks the block up as soon as the editor is ready.
- A block clicked on the stage before the page's schema had loaded was not selected at all, though
  the stage ringed it. The click is now kept and the block selected once the schema arrives; a
  later click or a deselect replaces it.

### Removed
- The Columns, Grid and Section blocks, and the masonry flow. A Container composition replaces
  each: columns and grids are a container with track settings, and the two Section presets build
  the band, its header group, its content area and its links row.

## [1.0.0-beta.39] - 2026-09-17 — Developer Preview

A page styles itself: padding, margin and background from the Page tab.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes. No migrations, no new permissions; framework 1.85.8 remains the requirement.
- A theme that overrides `layout.twig` should add `presentation.style_classes` to its `<main>`
  class list for the Page tab's Styles to reach its pages.

### Added
- The Page tab has a Styles section: the page's own padding and margin (box rows, per
  breakpoint) and background (a theme colour token), painted on the page's main element with
  the same utility classes blocks use, saved and published with the page under
  `_presentation.style`. Unset keeps the theme's.

## [1.0.0-beta.38] - 2026-09-17 — Developer Preview

The Style tab's spacing as box rows, and the empty-block stub no longer claiming separators.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes. No migrations, no new permissions; framework 1.85.8 remains the requirement.
- The preview bridge changed (the empty-block rule). Provision publishes it with the admin
  bundle; a stage still holding the old bridge reloads on the next apply.

### Changed
- The Style tab's four-sided properties (padding, margin) present as one box row each: a cell
  per side showing its token and state, a link toggle that writes every side at once, and the
  token pills opening under the cell you click. The breakpoint chips sit once on each group's
  header instead of on every row. Every write, breakpoint and reset path is unchanged.

### Fixed
- The stage's empty-block stub (beta.37) also claimed a separator, whose line is drawn by CSS
  alone. A block now counts as empty only when it holds nothing AND paints no box.

## [1.0.0-beta.37] - 2026-09-16 — Developer Preview

Blocks that build the landing page: styleable tabs that switch on the stage, a sized feature
marker, an aligned call-to-action row with a description that takes its colour, a white token,
and an empty block that can no longer hide from the canvas or the publish error.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes. Three migrations (030, 031, 032) append optional fields to the `tabs`, `feature` and
  `cta` block types; each keeps the row's label and description and runs once. Migration 030
  also adopts the tabs starter's new style declaration on a row that still carries the old one.
  No new permissions; framework 1.85.8 remains the requirement.
- The colour vocabulary gains `white`. A theme copied before this release loads unchanged: the
  token carries a literal default when a manifest omits it. A theme that wants its own value
  maps `color.white` in theme.json.
- The preview bridge and stylesheet changed (empty-block stub, tab switching on the stage).
  Provision publishes them with the admin bundle; a stage still holding the old bridge reloads
  on the next apply.
- The tabs, feature and call-to-action templates' markup changed; a theme that overrides them
  keeps its own markup, one that only styles them should check the new modifiers in blocks.css.

### Added
- The tabs block is styleable: a Tabs group in its Block tab sets the strip's variant (pill,
  underline, boxed), alignment, and the strip, tab, active-tab background and text colours from
  the theme's colour tokens; a Panel group sets the padding around the shown panel; and the
  Style tab's colours, radius, border and shadow land on the one panels area, whichever tab is
  shown, rather than on each tab. Migration 030 adds the fields to an existing install and, on a
  tabs row still carrying the starter's old style declaration, adopts the new one.

- The feature block's marker takes a size (small, medium, large, extra large) that scales the
  icon and the number badge alike, beside its existing colour. Migration 031 adds the field.

- `white` joins the theme colour tokens: a literal `#ffffff` in every scheme, for text on an
  accent or inverted band. A theme copied before this still loads; it may map the token itself.
- The call-to-action block aligns its buttons row (start, center, end) from a Links group in its
  Block tab; unset keeps the orientation's default. Migration 032 adds the field.

### Fixed
- The call-to-action's description ignored the panel's text colour from the Style tab, since the
  theme pinned it to the muted token; it now softens whatever text colour the panel has.
- A page-level separator spanned the viewport instead of the page's width; it now carries the
  same width clamp as the other page-level blocks, released by the full-width layout.
- Tabs could not be switched on the stage: every in-block click is inert there, so a tab label
  never reached its radio. A label click now switches the tab and selects that tab's block, and
  selecting a block inside a hidden panel (from the outline) brings its panel forward.
- A block that paints nothing (a feature with no title, marker or description) was invisible on
  the stage yet still in the document, so a publish could fail on a block nobody could see.
  The stage now shows such a block as a labelled stub ("Empty feature — select it to add
  content, or delete it"), a refused publish selects the block it names and the toast says
  which block and field ("Feature: title is required"), and a block card's summary in the
  block list reads the block's title before an icon name, never an enum choice.

## [1.0.0-beta.36] - 2026-09-16 — Developer Preview

The feature block builds the landing page's cards, the stage placeholder fills its row, and the
site's custom stylesheet reaches the page on a web server that serves `.css` from disk.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes. One migration (029) appends six optional fields to the `feature` block type; it keeps
  the row's label and description and runs once. No new permissions; framework 1.85.8 remains
  the requirement.
- The site's custom stylesheet moved from `/custom.css` to `/_thallo/custom.css`. An install
  whose web server already routes `/_thallo/*` to PHP (docs/production.md) needs nothing; a
  rule added by hand for `/custom.css` can go. Purge `/custom.css` from any CDN cache.
- The feature template's markup changed (title and description now sit in one body element);
  a theme that overrides `blocks/feature.twig` keeps its own markup, one that only styles it
  should check `.thallo-block-feature__body`.

### Added
- The feature block builds a card: a marker choice (the icon, a number badge such as "01", or
  none) with the badge's background and colour picked from the theme's colour tokens, a variant
  (plain, outline, soft, subtle — the card block's names) and an orientation (the marker beside
  the text or above it). Title and description now stack in one body whatever the layout.
  Migration 029 adds the six fields to an existing install's feature block type.

### Fixed
- The stage placeholder inside a grid or a flex row took one cell or one item's width; it now
  spans the slot's full row.
- The site's custom stylesheet was served at `/custom.css`, outside the documented PHP-served
  prefixes, so a web server with a static-file rule for `.css` answered it 404 and the rules
  never reached the page. It is now `/_thallo/custom.css`, which the documented nginx block
  already hands to PHP.

## [1.0.0-beta.35] - 2026-09-16 — Developer Preview

A one-fix release: the stage placeholder belongs at the end of the page, not after every block
inside every block.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes. No migrations, no new permissions; framework 1.85.8 remains the requirement.
- The preview bridge changed (where the slot placeholder mounts). Provision publishes it with
  the admin bundle; a stage still holding the old bridge reloads on the next apply.

### Fixed
- The stage placeholder trailed every block inside every block; it now ends the page's own
  slots only, and fills a block's slot while that slot is empty.

## [1.0.0-beta.34] - 2026-09-16 — Developer Preview

The section block's headline, title and description align separately; every stage slot ends in
the placeholder that says where the next block goes; the Style tab's groups fold and stay
folded; an optional choice in the block editor can go back to its default.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes. One migration (028) appends three optional fields to the `section` block type; it
  keeps the row's label and description and runs once. No new permissions; framework 1.85.8
  remains the requirement.
- The preview bridge and its stylesheet changed (the slot placeholder follows the last block of
  every slot). Provision publishes both with the admin bundle; a stage still holding the old
  bridge reloads on the next apply.

### Added
- The section block aligns its headline, title and description separately (start, center or
  end; unset keeps the orientation's default) from an Alignment group in the Block tab.
  Migration 028 adds the three fields to an existing install's section block type.
- An optional enum field in the block editor offers "Default" first, which clears the value, so
  a chosen alignment, background or orientation can go back to the theme's default.
- The Style tab's groups (Spacing, Size, Typography, Colours, Effects, Visibility) fold and
  unfold from their headers; a fold holds across blocks and sessions in that browser, and a
  folded group says how many of its properties the block sets.

### Changed
- The stage placeholder sits after the last block in every slot, not only in empty ones, so the
  next block's place is always in view; its + arms the Blocks tab at the end of that slot.

## [1.0.0-beta.33] - 2026-09-16 — Developer Preview

A day of building with the Design page: the Blocks tab grouped as cards, an empty slot on the
stage as a real target with its own +, the Block tab opening on what was just inserted, the
sidebar out of the way, and the columns picker, the blank inspector and the phantom third column
fixed.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes. No migrations, no new permissions; framework 1.85.8 remains the requirement.
- The preview bridge and its stylesheet changed (an empty slot mounts a placeholder whose +
  posts `thallo:slot-add`). Provision publishes both with the admin bundle; a stage still
  holding the old bridge reloads on the next apply.

### Added
- The Blocks tab groups its tiles by category in the block-types page's order (Layout, Content,
  Media, Items, then the rest, Other last), two to a row, as bordered cards with hover and focus
  states and a grab cursor.
- A block inserted from the Blocks tab (click or drop) opens the Block tab on it, so the next
  step is configuring what just landed.
- The Block tab's slot rows carry an Add button that arms the Blocks tab into that slot of the
  selected block.
- An empty slot on the stage is a placeholder: a dashed frame, one + that arms the Blocks tab
  into that slot (`thallo:slot-add` from the bridge), and the hint "Drag a block here". The old
  placeholder was a line of text with nothing to click.
- The sidebar collapses on entering the Design page and comes back as it was on leaving; a
  sidebar the user reopens by hand while designing stays open.

### Fixed
- A block inserted from the Blocks tab below the fold was invisible: the stage now scrolls to
  the inserted block and rings it once the apply has painted it.
- The columns layout picker's three-column choice stayed at two: its two back-to-back writes
  (layout, widths) each started from the tree before the other. Writes within one tick now stage
  their result, so the second reads what the first produced.
- Deleting the selected block from the stage or the outline left the inspector blank: the Block
  tab left the strip with its selection but stayed chosen. The pane falls back to Content.
- The outline showed an empty `col_3` slot under a two-column columns block.

## [1.0.0-beta.32] - 2026-09-15 — Developer Preview

Visual builder Phase C.1: the Blocks tab is the Design page's one palette — every "add here"
surface arms it, a click inserts at the armed target, and a new block drags from the tab onto
the stage through the same coordinator and proposals as a move.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes. No migrations, no new permissions; framework 1.85.8 remains the requirement.
- The preview bridge changed (`thallo:block-add-after` carries the id alone; a session leaving
  every slot posts a null proposal; `thallo:drag-drop` answers with the zone under the released
  pointer). Provision publishes the new bridge with the admin bundle; a stage still holding the
  old one reloads on the next apply.

### Added
- The Blocks tab: the Design page's one palette. Every active block type as a tile in the
  picker's order (typing a block's name offers that block first); a click inserts at an armed
  target — the stage `+` arms "after this block", the block list's gaps, its Add block button and
  the card header's `/` arm a position, the outline's empty slots arm "into that slot" — or,
  with nothing armed, after the selected block or at the end of the first blocks field. A target
  is an intent resolved when it is used: "after Hero" follows Hero, "into Columns › col_2" keeps
  landing at the slot's end, a gap dies with the next structural change and says so. A tile the
  target's allow-list refuses says why and is not clickable, but stays draggable.
- Drag a new block from the Blocks tab onto the stage. The tile keeps the pointer, the stage
  answers each hover with a zone and its legality, and the drop is the zone under the released
  pointer — never a remembered one — judged against the current document before it commits.
  Escape, a release outside the stage, or a lost pointer cancel with nothing changed.

### Removed
- The stage's add-after popover and its anchoring; the `+` arms the Blocks tab instead.

## [1.0.0-beta.31] - 2026-09-15 — Developer Preview

Visual builder Phase B: style classes as site-owned records with a per-site generation, a
lifecycle and bulk jobs; blocks five levels deep; one drag coordinator behind the stage, the
outline and the block list, with real slot geometry, sibling multi-selection, a server block
factory and browser proofs for every structural scenario.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes. Provisioning runs four migrations: `style_classes`, `style_generations`,
  `style_class_jobs`, and a `lock_version` column on regions and retained entry versions. Every
  existing document stays valid.
- A new `styles.manage` permission (Experience group) gates the Style classes settings page and
  its API; the owner and admin roles receive it on provision.
- Block templates a theme overrides must name their slots: every `blocks` field is wrapped by an
  element carrying `slot_attrs('<field>')` (types that render their children inline are
  exempt). The template lint refuses an override without it; the shipped templates all carry it.
- Framework 1.85.8 is required (repinned): the five scheduled framework jobs resolved their
  logger from the container unguarded, and a skeleton install, which binds none, failed every
  tenth-minute scheduler tick. 1.85.8 guards the lookup.

### Added
- Style classes exist as site-owned records (`style_classes`) and resolve through the cascade as
  layers below a block's own settings, in the order of its `settings.classes`; nothing applies one
  yet. A reference is validated for ownership, not mere existence: an archived class the site owns
  is a valid reference (old revisions restore), an unknown or foreign id and a repeated id are
  rejected.
- The site style generation is the version of the site's style-class definitions: one row per
  site, incremented atomically inside every class write's transaction and by nothing else. Every
  render works from one generation-named snapshot of the classes; the page-cache key, the apply
  response, the canvas page (`data-thallo-style-generation`) and the stage's refresh
  acknowledgement all name that generation, and a class write purges the rendered pages.
- Style classes are managed on their own Settings page behind the new `styles.manage`
  permission (Experience group; owner and admin roles), through `/v1/admin/style-classes`: the
  list names its generation, a save carries the version it loaded and conflicts when the record
  moved on, delete archives so old revisions still restore, and before every save the page shows
  where the class is used — one reference per occurrence in a stored document across drafts,
  published entries, retained revisions and regions (the published revision counted once), each
  declared property active or dormant per block type — and says that published pages change
  immediately.
- A block composes style classes from its Advanced tab: the Style classes list (kept apart from
  CSS classes) applies a class from a picker of the site's classes, removes one, reorders by drag
  and detaches one or all — a detach writes what the class contributed into the block at every
  breakpoint, so the block keeps its look and stops following the class. The Style tab names the
  class a value comes from, marks an applied class the site no longer holds as missing, and
  offers Save as style class, which lifts the block's own declarations into a new class applied
  last, once the resolver confirms the page looks the same. Every carrier of the style
  generation — an apply, a stage refresh, a fragment swap — re-resolves inherited values when the
  site's classes changed, and a detach or a lift refetches the classes first.
- A style class has a lifecycle: archiving keeps the definition so old revisions still restore;
  "Detach everywhere" writes what the class contributed into every block that carries it and
  removes the reference, "Remove everywhere" removes the reference only and is labelled as
  changing how pages look. Both run as idempotent, pass-based queue jobs pinned to the class
  version they were queued against, holding the class locked until completion — no edit and no
  newly authored reference meanwhile, checked inside every document write — with a CLI
  counterpart (`thallo:style-classes:run-job`). Regions and retained versions now carry a lock
  version and every source persists through a conditional write, so a concurrent change is a
  refused write, never a lost one.
- Blocks nest five levels deep (section → columns → card → container → heading) on every
  surface: the validator, the renderer, the fragments and the editor agree, and a composition
  fixture proves the depth-five block's setting in Chromium, Firefox and WebKit. A drop or an
  insert is judged on the whole candidate tree — the moving blocks removed, then placed —
  against one set of rules shared with the server through fixtures: the slot exists, nothing
  moves into its own subtree, the depth cap holds for the whole subtree, the slot's allow-list
  admits every moved type (the builder always enforces it; `enforce_block_types` stays the
  server's switch), and the tabs cap holds. A refused drop says why.
- One drag coordinator generates every structural change for every surface — the palette, the
  outline, the stage and the inspector list. Movement is a proposal judged on the candidate
  tree; a drop is one operation or one transaction, so a group move replays exactly, and a
  cancel discards the session with the tree untouched.
- Block templates name their slots: `slot_attrs('field')` on the element that wraps a
  `blocks()` call renders `data-thallo-slot` on the canvas, the template lint requires one per
  `blocks` field (types that render their children inline are exempt), and an empty slot shows
  a dashed placeholder so there is always somewhere to drop. The stage drag works on that real
  geometry: the insertion line is placed inside the slot under the pointer — split left/right in
  a row, top/bottom in a column, the end of a grid with a hint to use the outline — the
  coordinator answers each proposal's legality (a refused zone turns red and says why), and a
  drop across containers applies as one transaction. The same-parent live reorder is gone.
- The Design page's outline drags and reparents blocks — into a slot, between siblings, at the
  end of a list — and its context menu offers Move to…, a dialog that names a parent, a slot and
  a position and judges the move the same way.
- New blocks come from the server block factory: `POST /block-types/{slug}/instance` returns a
  type's canonical fresh block (every blocks field an empty list, every enum field its first
  option, no id) with its starter content alongside; the editor merges the starter, mints the
  ids and inserts one block. Eight everyday types ship starter content (heading, rich text,
  button, call to action, hero, section, columns, card).
- Sibling multi-selection: shift-click extends to a range within a slot and cmd/ctrl-click
  toggles a sibling, on the stage, in the outline and in the block list. A group moves,
  duplicates, removes and styles as one transaction; the inspector shows only Style for several
  blocks, rendering the capability intersection and marking a property the blocks resolve
  differently as mixed.
- A rejected apply never becomes history: when the server refuses one transaction that is still
  the unchanged tip against the pair the request named, it is rolled back with no redo and the
  stage keeps the displayed truth; otherwise the edits stay, the toast says to undo, and the next
  apply retries from the current document.
- Browser proofs for structural editing (`admin/e2e`, Chromium): the real Design page against
  responses captured from the real controllers, proving a cross-container stage drag, Move to…
  from the outline, a rejected depth drop, a subtree whose deepest child does not fit, two
  siblings down in place, two siblings across with the index shift, and cancel — each through
  the tree, history, the accepted pair and the sent operations.

### Fixed
- The Design page handed the stage a reactive array in its highlight message, which the browser
  refused to post; every bridge message is plain data now. A stage drag started from an outline
  selection left keyboard focus in the parent, so Escape never reached the stage; the grip takes
  focus, and the parent ends the session on Escape regardless.

## [1.0.0-beta.30] - 2026-09-15

### Added
- The hero's horizontal split is a choice: equal columns, a wider copy column or a wider media
  column (three fifths to two).

### Fixed
- A publish is visible on the live site on the next request whatever the cache driver. The
  default `file` driver cannot invalidate cache tags, so rendered pages, error bodies and the
  shop's pages stayed as they were for up to the cache TTL after a publish, a menu, region,
  template or theme change; on such a driver every rendered page is dropped instead
  (`RenderedPageCachePurge`, bound by the render pack and used by core and the packs).
- Corners and shadow land where the theme paints them. The code block's framed figure, the
  cta's inner box (colours and border too) and the video's frame are their blocks' `panel` and
  `frame` style targets, and the hero's media box carries its own corners and shadow, so
  "Corners: none" and a shadow choice take effect on every one of them. The code block's
  spacing and width stay on its root. The snippet wraps long lines instead of scrolling sideways, and the Copy
  button shows in the design canvas as it does on the page.
- The stage patches in place again after an apply. Since the revision pair joined `<main>`,
  every post-apply refresh compared page shells that differed only by that pair, answered
  "shell drift" and reloaded the iframe; the comparison ignores the pair and a successful patch
  advances it, and a patched wrapper is handed to the theme runtime to enhance.
- Every admin page's panel takes the height of the layout's rounded shell instead of the
  viewport: Nuxt UI's `min-h-svh` default overflowed the shell by its margins, and the
  overflow-hidden shell scrolled on focus, clipping the page title and its Save button.
- A block's Background setting owns the whole background: it compiles to the `background`
  shorthand, so a theme gradient (the hero's band) yields to a managed colour and `transparent`
  clears it, where before only `background-color` changed and the gradient stayed. Compiler
  version 2 (the settings artifact recompiles at provision); proven in all three engines.
- Framework 1.85.7 is required (repinned): the scheduled framework jobs keep the application
  context they are handed, so `queue:scheduler run` no longer fails every tenth minute on a
  fresh install with `NotificationRetryTask requires an ApplicationContext`.

## [1.0.0-beta.29] - 2026-09-14

### Added
- **Typed block settings** (visual builder, slice A1). Every stored block carries `settings`
  (schema v1) next to `data`: managed style as typed values (`token`, `choice`, `reset`; `literal`
  reserved) over sparse `base`/`md`/`lg` breakpoint maps, an ordered list of style class ids, and
  `advanced` (anchor, CSS classes, `data-*` attributes, accessibility label). Block types declare
  `style_capabilities`, named `style_targets`, `flags` (rendering hints) and `starter_content`;
  undeclared means none. The breakpoint-first cascade resolver ships in PHP and TypeScript
  against one fixture contract.
- **Layered style delivery** (visual builder, slice A2). A theme maps the platform style
  vocabulary in `theme.json` (`vocabulary`) and lists its CSS (`stylesheets`); the layout links
  three stylesheets — the layer order sheet, the theme artifact (`@layer theme`, every manifest
  and package-contributed sheet, served by content hash) and the compiled settings artifact
  (`@layer settings`: `--t-*` custom properties, one utility per managed property, value and
  breakpoint, `revert-layer` resets), compiled from the vocabulary and published before
  anything links it. Every shipped block type declares its style capabilities and named
  targets, every block template styles them through `style_classes()`, `style_attrs()` and
  `token_class()`, and the template lint holds a block template to its declaration. Computed
  styles are proven in Chromium, Firefox and WebKit; the public-site browser floor is Chrome
  111, Firefox 113 and Safari 16.2.
- **Editor history and the revision protocol** (visual builder, slice A3). The canvas records
  intent: every change to the tree becomes a reversible operation (fields, settings, advanced
  paths, style classes, inserts, removals, moves, duplicates, page settings) in a
  sequence-numbered history with undo and redo (toolbar, ⌘Z / ⇧⌘Z); a slider drag or a typing
  burst commits as one step, structure at once, and the saved position is tracked apart from
  the current one. The preview working copy is a revisioned record accepted by compare-and-set:
  an apply names the epoch and revision it last accepted and is refused (409
  `PREVIEW_REVISION_STALE`, carrying the current pair) when the copy moved on; a save clears
  the copy only at the revision it was submitted from; the mint and the rendered canvas page
  carry the accepted pair; every apply response names the site style generation.

- **Canvas fragments, disabled** (visual builder, slice A6). An accepted apply can answer the
  affected roots' markup instead of a whole-page refresh: the server derives the affected blocks
  from the operations (validated against the accepted-before and validated-after documents),
  the render-scope resolver lifts to parents that render their children inline, absorbs
  descendants and escalates to the whole page for anything page-order or page dependent (a
  reachable priority-image claim, a block reading its list index, `entries()`, the request
  path, a block type new to the page that loads runtime assets), and only templates recorded
  as verified — every fixture rendered block-by-block equals the whole page — take part.
  The stage swaps fragments only after every guard holds — its displayed pair is the patch's
  baseline, the epoch matches, the revision is newer, every target exists, every fragment is
  exactly its own wrapper, no target nests in another — re-enhances what came in, re-anchors the
  selection and advances the displayed pair; a refused patch falls back to the whole-page
  refresh. Every apply carries input, request, response and paint performance marks, and a
  development-only overlay on the canvas shows the medians, p95s and fallback count per path.
  Ships behind `render.fragments.enabled` (`RENDER_FRAGMENTS_ENABLED`, default off); the apply
  answers `fragments: null` and the stage refreshes as before.

### Changed
- **Breaking (Developer Preview): block presentation fields are settings now.** Heading
  `align` and `color`, button `align` and `shape`, animated text's hex colours, image `size`,
  `width` and `height`, and the carousel's `transition_duration` are gone in favour of typed
  settings and `token`/`choice` fields. No content written before this release is carried
  over: reinstall. The converter (`thallo:blocks:convert-settings`: stages, a decisions file,
  a provision preflight, the cutover contract in `docs/production.md`) ships with no stage,
  ready for the first future retirement. Themes must map the vocabulary and list their
  stylesheets (`theme.json`).
- **Breaking (Developer Preview): the container and style blocks are styled through settings.**
  The container's background colour, overlay colour, padding preset and boxes, margin, radius,
  border, shadow, pixel width, height and gap and the style block's padding, margin, shadow,
  shadow colour and opacity and class hook are retired: colours, spacing, corners, border and
  shadow are settings on the block's root target, the overlay is a choice (`none|light|dark`) with
  an opacity step (`25|50|75`), the flex gap is a spacing token, a background image is a
  positioned image layer, and a class hook is the Advanced tab's CSS classes. The `hex_color`
  and `style_hook` filters and the `thallo-shadow-*` utilities are gone; template policy cache
  version 23.
- **Breaking (Developer Preview): templates emit no inline styles.** The template lint refuses a
  `style=` attribute and a `<style>` element, at save and before render, so an operator template
  carrying either no longer renders until it styles through settings or the theme stylesheet;
  `theme_colors_style()`, `theme_style_scope()` and `font_faces_style()` are the only inline
  style emitters. The pricing plans' column count is a `--count-{n}` modifier and the admin's
  chrome preview styles through the theme sheet.
- Every conversion report line names its stage, and a region stamped by one conversion stage
  can be written by the next (the write checked a fingerprint without the stamp the read
  included).
- The transitional `legacy_presentation` block flag is gone: every block type is styled through
  settings, the validator no longer withholds managed style, and the inspector's Style tab shows
  the block's controls or "declares no styling"; `flags` carries rendering hints only.
- `thallo:provision` syncs the evolved starter block-type definitions onto the existing rows
  (new fields, and the style declaration every render relies on) — an upgraded instance no
  longer needs `thallo:blocks:sync` by hand — and `thallo:blocks:sync`
  refreshes a starter's style declaration that differs from the definition, not only one that
  is missing.
- `thallo:provision` compiles the active theme's settings artifact before clearing caches and
  fails when it cannot; a theme switch compiles the incoming theme first and answers 422 on
  failure; `thallo:doctor` reports the theme vocabulary and whether the artifact is published.
- A theme's stylesheets are no longer linked one by one, `shop_styles_url()` is gone (the
  storefront sheet rides inside the theme artifact), and a theme stylesheet may not use
  `@import` or `!important` on a managed property of a block selector. Template policy cache
  version 22.

## [1.0.0-beta.28] - 2026-09-14

### Added
- **Design without code** (website plan, phase 1b): building the thallo.dev homepage from
  the blueprint needed custom CSS for four things; each is a choice in the admin now.
  - The **hero** takes any blocks beside its copy (`aside`: a code snippet, a card) instead
    of only an image, and its **background** is a choice — gradient (unchanged default),
    none, muted, inverted.
  - The **button** has a **shape**: pill, rounded (the theme radius) or square; unset follows
    the site's radius setting.
  - **Settings → General → Design**: corner radius (round, soft, sharp), typeface pairing
    (sans, editorial with serif headings, serif) and page ground (plain, tinted), next to the
    theme colours. Closed enums; the defaults are today's look and emit nothing. The theme
    reads `--font-body`, `--font-display` and `--radius-btn` as tokens.
  - Every appearance choice is in the render and shop cache fingerprint, so a change
    re-keys cached pages.

### Changed
- **The `thallo-version` shortcode is a status pill by default.** It rendered as bare text; the
  default theme now dresses it as a pill with a dot, driven by three tokens (`--version-fg`,
  `--version-bg`, `--version-dot`) so a site's custom CSS only has to recolour it.

### Fixed
- **The admin's header/footer preview looked unlike the live page**: it linked only the theme
  sheets. It loads the theme colours, the design tokens and the site's custom CSS now.

## [1.0.0-beta.27] - 2026-09-13

### Fixed
- Framework 1.85.6 is required (repinned): a login whose token generation fails (an empty JWT
  key) no longer stores a session with an empty refresh token, whose constant hash made every
  later login answer 409; the cause is logged, and unique-constraint violations are reported
  (1.85.5); an SVG served with a width hint is the original, not a 422 (1.85.6).
- **Uploaded media answered 401 on a fresh install.** The framework's upload access default is
  `private` (auth for retrieval too), so every image on the site and every preview in the admin
  was unauthorized until `UPLOADS_ACCESS` was set by hand. Thallo's default is `upload_only`
  now: uploading and deleting need the admin session, retrieval is public per blob (the media
  library uploads site media as public; private blobs still need auth or a signed URL).
- **Saving the site's custom CSS answered 405 from nginx.** `/v1/admin/render/templates/custom.css`
  ends like a file, so the common static-file location took it. The production guide's location
  rule covers `/v1/` and `/api-docs/` now, and `thallo:doctor` probes an API path that ends like
  a file (`api-routing`) next to the theme-asset probe.
- **SVG thumbnails in the media library answered 422.** The list asked for a 160px variant of
  every `image/*` blob, and the framework's resizer refuses vector images (its raster validator
  knows JPEG, PNG, GIF and WebP only). The thumbnail URL is the original for anything but those
  four formats now; framework 1.85.6 also serves an SVG's original when a width is requested.

### Added
- **Code block** (website plan, phase 1): a snippet with a language label and a Copy button,
  for the install command on a landing page. The snippet is text (never markup), the
  language rides as `data-language` and a `language-*` class for a later highlighter, the
  caption is optional, and Copy can be switched off. Without JavaScript the block is a plain
  `<pre><code>`; `block-code.js` adds the button (same-origin, the `block_script()` catalog).
- **`thallo-version` shortcode** (website plan decision 7): renders the running install's
  version from `site.version`, now available to every template, with an optional prefix
  (`params.prefix`); a development checkout says so. `site.version` comes from the new
  `SiteVersionProvider` contract, bound to Composer's installed-version registry.

## [1.0.0-beta.26] - 2026-09-13

Findings from the first real upgrade on thallo.dev: the version is visible to every admin user,
and the guide stops asking for a PHP-FPM reload nobody needs by default. Framework 1.85.4
required.

### Added
- The user menu shows the Thallo version this admin runs ("Thallo 1.0.0-beta.25"; "development
  checkout" in the development repository) and, when a newer one is published, an "Update
  available" entry that leads to the Home card. `GET /v1/admin/update-status` is readable by
  any signed-in admin user now, operator-only before; it stays off the anonymous `/admin/config`.

### Changed
- The upgrade guide, the template README and the update card ask for a PHP-FPM reload only when
  OPcache runs with `opcache.validate_timestamps=0`; with PHP's default, changed files are
  picked up without one.
- `pnpm gen:api` formats the generated schema files, so regenerating the typed client no
  longer fails the admin's format check.

### Upgrade Notes
- `composer update && php glueful thallo:provision`. No PHP-FPM reload unless OPcache runs with
  `opcache.validate_timestamps=0`.

## [1.0.0-beta.25] - 2026-09-13

The first upgrade release: provision now finishes an upgrade completely, and the website's
separate deploy path is gone. Framework 1.85.4 required.

### Fixed
- `thallo:provision` drops the compiled route table and the rendered page cache, so
  `composer update && php glueful thallo:provision` is the whole upgrade. The route table's
  signature does not cover the routes shipped in `vendor/`, so after an update a stale table
  kept serving the previous release's routes until `route:cache:clear` was run by hand — a step
  the upgrade guide listed but the upgrade command did not do.

### Upgrade Notes
- `composer update && php glueful thallo:provision`, then reload PHP-FPM. Provision now clears
  the route table and the rendered pages itself; no manual cache clear is needed.

### Removed
- `scripts/deploy-site`, the website's deploy-from-a-tag flow written before the package split.
  It was never used: thallo.dev is an ordinary template install now, upgraded like every site
  with `composer update && php glueful thallo:provision`. The runbook's website gate says so.

## [1.0.0-beta.24] - 2026-09-13

Housekeeping for the published repositories: they are read-only mirrors now, and they say so.
No application code changed since beta.23; framework 1.85.4 required.

### Changed
- `scripts/mirror-protect` makes the 15 mirrors read-only for everyone but the release pusher
  through the GitHub API: branch and tag rulesets (no creation, update or deletion; the
  repository admin bypasses) and issues, wiki, projects and discussions switched off. Applied
  once; re-run after adding a mirror.
- Every published repository's README carries a Contributing note: the mirrors are read-only,
  overwritten on each release, and issues and pull requests belong in glueful/thallo. The three
  packs without a README (account, subscriptions, tenancy) have one now, and the archive check
  requires it.

## [1.0.0-beta.23] - 2026-09-13

A small release after beta.22's install gate: the documented install command works as written,
the admin tells you when nothing is ticking the scheduler, and the admin code base is formatted
and gated. Framework 1.85.4 required.

### Added
- Health reports a **Scheduler** check: the scheduled-publishing runner leaves a heartbeat in
  the system flags every tick, and the check is ok while it is recent, a warning naming the
  cron line (`* * * * * php /path/to/site/glueful queue:scheduler run`) when it is stale or
  has never happened. A missing cron entry is now visible in the admin instead of showing up
  as publishing that never fires.

### Changed
- The documented install command carries `--stability=beta` (`create-project` defaults to
  stable, and Thallo is beta-only), and `./thallo update-check` maps to `thallo:update:check`.
- The admin is formatted with oxfmt in one whitespace-only commit, and CI's admin job lints,
  format-checks and tests before it builds.

### Upgrade Notes
- `composer update && php glueful thallo:provision`, then check Utilities → Health: the new
  Scheduler check should be green within a minute if your cron entry is in place.

## [1.0.0-beta.22] - 2026-09-12

The first release installable from Packagist as the split, and the first that tells you when
the next one exists. Beta.21's content ships under this number: the `glueful/thallo` Packagist
entry had crawled the development repository's `v1.0.0-beta.21` tag before it was repointed at
the install template, and a published version's reference is immutable there. Every artifact
carries beta.22. Framework 1.85.4 required.

### Added
- **The update notice** (charter decision 11). Once a day the install asks Packagist's public
  metadata for the newest published `glueful/thallo-core` it may move to — a plain GET, no
  install identifier — and keeps the answer in the system flags. Administrators with
  `system.access` see a dismissible card on Home and an **Update** badge on Utilities → Health,
  both with the release notes link and `composer update && php glueful thallo:provision`; the
  Health page shows the installed and newest versions; `GET /v1/admin/update-status` serves the
  same to the API. A pre-release install is offered newer pre-releases and stable, a stable
  install only stable; the notice clears the moment the upgrade has run. `UPDATE_CHECK_ENABLED=false`
  turns it off; `php glueful thallo:update:check [--force]` shows it on the command line. Never an
  updater: Composer runs as the deploy user, not under the web worker.
- `thallo:provision` generates the API reference: `docs/openapi.json` and the `/api-docs` UI,
  from the install's live routes, refreshed on every provision (what `php glueful
  generate:openapi -f --ui` writes). An install from the template answered 404 at `/api-docs`
  before: the docs route serves those two files, and only the development repository had them.
- The install template ships the `thallo` launcher beside `glueful`: `./thallo setup`,
  `./thallo doctor`, `./thallo provision`, `./thallo create-admin`, and every other command
  passed through to the console.

### Changed
- `scripts/release-split` is idempotent and resumable: a local split tag that already names
  the split head is kept (an annotated tag is a new object each time it is written, which a
  mirror that holds it rejects), a mirror that already publishes the tag receives only `main`,
  a mirror publishing it at another commit is refused, and every mirror is pushed before the
  summary names what did not land. The runbook pushes the mirrors before the development
  repository's own tag and never registers the development repository with Packagist.

### Upgrade Notes
- Framework 1.85.4 is required (repinned): jobs declared in `config/schedule.php` actually run
  under `queue:scheduler run`; before it, the tick logged them as executed and ran nothing.
- **One scheduler cron entry is required:** `* * * * * php /path/to/site/glueful queue:scheduler run`.
  It evaluates every job in `config/schedule.php` — scheduled publishing, the update check, the
  signup and domain-reverification sweeps. Earlier guides listed only `thallo:schedules:run`,
  which fires scheduled publishing alone, and called the sweeps automatic; they were not running
  on an install without this tick. Queue workers do not tick the scheduler. See
  [production.md](../production.md), "Running the scheduler and the queue".
- Installs on beta.21 upgrade as usual: `composer update && php glueful thallo:provision`.

## [1.0.0-beta.21] - 2026-09-12 — Developer Preview

Thallo becomes a Composer package. `composer create-project glueful/thallo` installs a thin
template whose `vendor/` holds `glueful/thallo-core` and the thirteen capability packs, and
`composer update && php glueful thallo:provision` is every upgrade from here on. Existing
installs move once; their databases need nothing. Framework 1.85.3 required.

### Upgrade Notes
- **Installs created before this release move once to the template.** `create-project` beside
  the old site, carry `.env`, `storage/`, theme overrides and any code of your own across,
  provision, switch the document root. The database needs nothing: Thallo's migrations were
  recorded under `app` / `app:dependent` and are adopted under the core package's lanes
  (framework 1.85 `previous_sources`) — nothing re-runs, nothing looks pending. Exact steps in
  `docs/upgrading.md`.
- Customisations made inside Thallo's own files under a previous release's `app/`, `routes/` or
  `database/migrations/` are not carried by an upgrade; those directories are now yours and
  start empty, so re-apply such changes as overrides in `config/` and your own files there.
- Framework 1.85.3 is required (repinned): `previous_sources` on migration descriptors, its
  `migrate:run` adoption fix, `env()` reading the real process environment (a CI job or
  container that exports `DB_*` no longer sends a fresh install's first connections to sqlite),
  and the boot environment read the same way, with the extension cache stamped for the
  environment it was compiled under.
- The bootstrap passes `env('APP_ENV', 'development')` to the framework instead of the `$_ENV`
  array alone, so an `APP_ENV` the process exports is honoured under PHP's default
  `variables_order`.

### Changed
- **Thallo is a Composer package.** The application — `core/` in the development repository,
  namespace `Thallo\Core` — is published as `glueful/thallo-core`, a library with a Glueful
  manifest declaring its provider and its two migration lanes; the packs are published at the
  same version and pinned to it. The template (`skeleton/`) ships only the operator's tree:
  entry points, config overrides, `app/`, `routes/`, `database/migrations/`, `themes/`,
  `storage/`. Thallo loads its routes, migrations, config defaults and the admin bundle from
  `vendor/glueful/thallo-core`; `thallo:provision` publishes the bundle into `public/admin` so
  the web server keeps serving it from disk.
- **The release is fifteen artifacts.** `scripts/release-split` subtree-splits the core, the
  template and the packs to read-only mirror repositories and tags them together;
  `scripts/verify-dist-archive` checks every artifact from the release commit;
  `scripts/skeleton-smoke` installs the template against the local packages (also in CI).

### Added
- **`scripts/deploy-site`** — the website's deploy-from-tag: checks out this repository at a
  release tag (a complete, lock-pinned install) into a `releases/` + `shared/` + `current`
  layout with instant rollback; refuses branches and commits; `--dry-run` prints every step.

## [1.0.0-beta.20] - 2026-09-11 — Developer Preview

The framework's API reference moves to `/api-docs`, freeing `/docs` for the site's own
documentation, and the admin's API Reference link works again. No schema changes; beta.19
installs upgrade in place.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes.
- Framework 1.84.0 is required (repinned). **The framework's API reference moved from `/docs`
  to `/api-docs`** (`API_DOCS_PATH`), so `/docs` now belongs to the site — Thallo will deliver
  its own documentation there. The regenerated reference page ships in this release; links to
  `/docs/` for the API need updating, or set `API_DOCS_PATH=/docs`.

### Fixed
- **The admin's "API Reference" link works.** It pointed at a hardcoded (and misspelled) host;
  it now opens the running site's API reference at the configured path, delivered through
  `/admin/config` as `apiDocsPath`.
- The render pack reserves `/api-docs` from page slugs and no longer needs `/docs`.

## [1.0.0-beta.19] - 2026-09-11 — Developer Preview

The Site › Regions preview renders again in production, publishing confirms with one toast,
and the review divider no longer dangles for direct publishers. No schema changes; beta.18
installs upgrade in place.

### Upgrade Notes
- The documented sequence applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes.
- Framework 1.83.4 is required (repinned): the regions preview iframe was blocked by the
  admin document's Content Security Policy (no `frame-src`, so a `blob:` preview document was
  refused); 1.83.4 allows a mounted SPA to frame itself and its own blobs.

### Fixed
- **Site › Regions preview renders again.** The header/footer preview showed nothing in
  production — see the framework note above; no Thallo code changed.
- **One toast per publish.** Publish/Update in the editor and the design canvas now reports a
  single "Published" (or "Updated") toast; the draft and route saves it performs stay silent,
  while their failures still report. Save draft on its own still confirms.
- **No stray divider under Unpublish.** The line between the publishing controls and the
  Review section now belongs to the Review section, so it disappears with it (a direct
  publisher on a bare draft saw an empty rule).

## [1.0.0-beta.18] - 2026-09-11 — Developer Preview

Block-type icons render again, a pack's starter blocks arrive the moment its capability is
switched on and leave the listing when it is switched off, publishing saves the page's route,
direct publishers no longer see a review prompt, and Settings › Block types is searchable. No
schema changes; beta.17 installs upgrade in place.

### Upgrade Notes
- The documented sequence still applies (docs/upgrading.md): `composer update`, then
  `php glueful thallo:provision`, then reload PHP-FPM so OPcache drops the previous release's
  classes. Provision heals any starter block type the instance lacks; nothing else is required.
- Switching Commerce or Accounts on now seeds that pack's block types on the next request;
  switching it off hides them (rows kept). No command either way on a single-store install.
- Pack authors: `StarterBlockTypeDefinition` gained an optional `requiresCapability` argument.
  A contribution that sets it is seeded only while that capability is on and hidden while it
  is off; contributors should now be registered unconditionally and rely on that field.

### Added
- **Search on Settings › Block types.** A search box filters the cards by label, slug or
  description as you type; an empty result says what was searched for.

### Fixed
- **The admin ships the whole lucide icon set.** The block picker, block cards and Settings ›
  Block types showed blank icons for 20 starter block types (accordion, blog posts, call to
  action, …): icon names on block types are data — seeded from PHP or chosen in the icon
  picker — and reach the admin through the API, so the build's source scan could never see
  them and the browser fell back to api.iconify.design, which the CSP blocks. The build now
  embeds every lucide icon (~90KB gzipped, cached with the bundle), and the release gate
  requires it.
- **Publish saves the route.** The editor's Publish/Update button now saves the slug shown in
  the Publishing panel (the title suggestion on a new page, or an edit) before publishing, so
  a page never goes live without a URL; a failed route save stops the publish.
- **No "Submit for review" for direct publishers.** The review overview reports whether the
  requesting user holds `workflow.bypass` (`can_bypass`); the Review section hides for them
  while nothing is in review, and never offers Submit — reviewer actions on a submission are
  unchanged.

### Changed
- **A pack's starter blocks seed themselves when its capability turns on.** The first request
  after Commerce or Accounts is switched on creates that pack's missing block types — no
  `thallo:provision` or `thallo:blocks:seed` run. Existing rows are never touched. A system flag
  records which capabilities were seeded, so it happens once per switch-on. Single-store only:
  with workspaces on, `thallo:blocks:seed --all` / `thallo:tenant:sync --kind=block_type` remain
  the per-workspace path.
- **A disabled pack's block types leave the listing, not the table.** Settings › Block types and
  the block picker omit Commerce (and Accounts) block types while the capability is off; their
  rows and any content using them are kept, and they reappear when it is on again. Starter
  block-type definitions carry the capability that gates them
  (`StarterBlockTypeDefinition::$requiresCapability`, new optional field), and packs now declare
  their contributions unconditionally — the app applies the switch, seeding a gated definition
  only while its capability is on.

## [1.0.0-beta.17] - 2026-09-09 — Developer Preview

A fresh install gets the whole starter block library, a refused homepage says why, the
production container is compiled once instead of on every request, and the docs carry the
web-server block that makes PHP-served assets work. No schema changes; beta.16 installs upgrade
in place.

### Upgrade Notes
- **Run `php glueful thallo:provision` once after updating, then reload PHP-FPM.** Provision
  seeds the starter block types a beta.16 install is missing (30 of 46) and grants the install
  roles any new permission; the FPM reload drops the previous release's OPcache copies. This is
  now the documented upgrade sequence (docs/upgrading.md).
- Framework 1.83.3 is required (repinned).

### Changed
- **Framework 1.83.3.** The production container is compiled once, atomically, under a name
  signed by its definitions — no more per-request rewrites of `CompiledContainer.runtime.php`,
  half-written files falling back to the runtime container, or stale OPcache copies surviving a
  deploy. The old runtime artifact is pruned on the first boot.

### Fixed
- **A fresh install gets the whole starter block library.** Setup seeded content types, settings
  and regions but not block types, so an instance had only the 16 slugs migration 021 (re)seeded
  — no rich text, hero, image, heading, CTA, gallery, video, pricing, HTML … — until someone ran
  `thallo:blocks:seed`, which nothing mentioned. Setup now seeds the full library (fixed set plus
  pack contributions), and `thallo:provision` seeds any starter block type an installed
  single-store instance lacks, never touching existing rows — so beta.16 installs are completed
  by the next provision run, and a starter added in a later release lands on upgrade.
- **"Set as homepage" says why it refused, and no longer offers what it would refuse.** The
  homepage check needs a published locale AND a saved route (slug); the Pages list shows only
  the first, so a page reading "published" could still be turned down with "must be a published
  entry of a publicly delivered content type" and nothing else. The 422 now names the failing
  condition ("published in locale "en" but has no route yet — save a slug in the Publishing
  panel", "not published in locale "en"", "content type "category" is not publicly delivered"),
  and the editor's house button stays disabled with a matching tooltip until both hold.

## [1.0.0-beta.16] - 2026-09-09 — Developer Preview

The first admin can publish: a refused publish explains itself, empty required fields are marked
where they are, a bypass holder is never trapped by their own submission, and the designer's
support assets live under the one proxied prefix pair. No schema changes; beta.15 installs
upgrade in place.

### Upgrade Notes
- **Web server:** every PHP-served asset now sits under `/theme-assets/*` or `/_thallo/*`. If
  your vhost serves `.css`/`.js`/`.woff2` from disk, the location rule for those two prefixes
  must sit above that rule (docs/production.md); `php glueful thallo:provision` now warns
  (`asset-routing`) when it does not.
- Seeded Pages/Posts on existing installs keep a required `body`; make it optional on the
  content type in the admin if you want the fresh-install behaviour.

### Fixed
- **Canvas preview assets are served under `/_thallo/`.** The preview injected `/_preview.css`
  and `/_preview-bridge.js` at the site root; a web-server rule that serves every `.css`/`.js`
  URL from disk answered 404 even on a host that had proxied the documented prefixes, so the
  designer loaded unstyled and without its bridge. Every PHP-served asset now lives under the
  documented `/theme-assets/*` + `/_thallo/*` pair.
- **`thallo:provision` and `thallo:doctor` warn when the web server eats PHP-served assets.**
  A new `asset-routing` check probes one theme asset on a public `BASE_URL`; a 404 names the
  misconfiguration and the docs row that fixes it, instead of an unstyled site being the first sign.
- **A bypass holder may approve their own submission.** The self-review rule protects nothing
  against someone who can publish directly; applying it to them only trapped an admin who had
  submitted their own page.
- **A refused publish says why.** A review-gated publish now reads "Needs a review before
  publishing" with the next step, and a forbidden one names `content.publish`, instead of a
  bare "Couldn't publish".
- **Required-field misses are marked inline.** A 422 on save now highlights each failing field
  under the editor ("body is required") instead of a toast that read as a failed save.
- **No commerce request on installs without Commerce.** The entry editor's commerce panel gate
  fetched `/v1/admin/commerce/meta` on every entry page regardless of the capability (gate
  hooks run before the capability filter); the query now stays idle while `thallo.commerce` is off.

### Changed
- **Seeded Pages and Posts no longer require a body.** A page must be publishable with a title
  alone (a landing page composed in the designer, a placeholder); the first-run Publish must
  not 422. Existing installs keep the schema they were seeded with — make `body` optional on the
  content type in the admin if you want the same.
- **glueful/audit 1.4.1.** The audit log lists newest first even for rows that share a second
  (a login, a first-run setup burst): the insertion id now breaks `occurred_at` ties.

## [1.0.0-beta.15] - 2026-09-08 — Developer Preview

A fresh install works end to end: `thallo:provision` from the sample `.env` with real credentials
typed at the prompt migrates, grants the install roles the whole catalog, and hands off to the
setup link; the first admin can administer everything. Proven by provisioning a clean database
from the archive. No schema changes; beta.14 installs upgrade in place.

### Upgrade Notes
- **beta.14 installs: run `php glueful thallo:provision` once after updating.** beta.14's grant
  step skipped itself on the server; this one applies the grants.
- Framework 1.83.2 is required (repinned).

### Changed
- **Framework 1.83.2.** The Installer publishes freshly written database credentials to the
  provisioning process, so third-party migrations that open their own connection (Aegis's role
  seed) see the real database on a fresh install.

### Fixed
- **Pack permission seeds migrate the database they are handed.** Seven seed migrations opened
  their own `new Connection()`, which reads the live environment — on a fresh `create-project`
  that is the sample's placeholder user, and provision failed at migrate with "role
  your_database_user does not exist" whenever the real credentials were typed at the prompt.
  They now use `$schema->getConnection()`, and a unit test refuses any migration that opens its
  own connection. Pairs with framework 1.83.2, which also publishes the written credentials to
  the provisioning process for third-party migrations (Aegis's role seed).
- **`thallo:provision` grants the install roles on a fresh install.** Aegis decides at boot
  whether to activate its permission provider (the RBAC tables must already exist) and provision
  runs the migrations that create them in the same process, so the grant step found no active
  provider and printed "Install role grants skipped (No persistent RBAC provider …)". The grantor
  now activates the provider itself, the way the extension's boot would once the tables exist.

## [1.0.0-beta.14] - 2026-09-08 — Developer Preview

The first admin can actually administer: the install roles now hold the whole permission
catalog, every admin icon ships inside the bundle, the health report names its findings, and a
fresh install's switchboard and sample `.env` describe what is really on. No schema changes;
beta.13 installs upgrade in place.

### Upgrade Notes
- **Existing installs: run `php glueful thallo:provision` once after updating.** It grants the
  install roles the full catalog (the 403s on form submissions, the audit log and analytics for
  the first admin) and rebuilds the caches. `thallo:create-admin` and the web setup do the same
  for new installs.
- **`.env` copied from an earlier sample:** set `API_USE_PREFIX=false` (Thallo mounts everything
  under `/v1`; the old sample's `/api` prefix left the login route unreachable), then
  `php glueful route:cache:clear`.
- Framework 1.83.1 is required (repinned).

### Fixed
- **Every admin icon is embedded; none is fetched from api.iconify.design.** beta.13 bundled
  the icons named in `.vue` files but the scan's default globs skip `.ts`, so the 28 icons
  named only in the module registries (`src/registry/*.ts`: analytics, code-xml, settings,
  wrench …) were still requested from the Iconify API at runtime and blocked by the admin's
  `connect-src 'self'` policy — blank icons in production. The scan now covers `.ts`, and
  `scripts/verify-dist-archive` refuses a release whose baked bundle lacks any referenced icon.
- **The first admin really has full access.** Aegis seeds the install roles with its own 15
  permissions only; Thallo's packs seed theirs by migration and Thallo's core catalog
  (`content.manage`, `content.publish`, `content.routes`, `tenant.*.manage`, `billing.manage`)
  was never persisted at all — so the superuser could not manage content models, triage form
  submissions, read the audit log or see analytics (403 on every one of them). The provider now
  declares the catalog to the framework's permission registry, and web setup, `thallo:create-admin`
  and `thallo:provision` run `InstallRoleGrants`: persist the catalog, then grant `superuser`
  every permission and `administrator` everything but `system.config`. Additive and idempotent;
  re-running provision on an existing install heals it.
- **The dashboard's first-run card asks for a page, not a "categorie".** The picker looked for
  slug `page` (the seed is `pages`) and fell through to the first type alphabetically; the
  singular was made by chopping a trailing "s". It now prefers Pages, then Posts, then any
  non-taxonomy type, and singularizes properly (Categories → Category).

### Changed
- **Sample `.env`.** `API_USE_PREFIX=false` so framework routes (login, blobs) sit under `/v1`
  like everything else; `CSP_HEADER` ships as a permissive policy in report-only mode
  (`CSP_REPORT_ONLY=true`), so nothing is blocked and the production recommendation is quiet;
  the users lookup/list endpoints are on.
- **Framework 1.83.1.** Production recommendations are logged once per boot cache instead of
  on every request, and a recommendation no longer degrades the config health check — so a
  thallo.dev-style host with an empty `CSP_HEADER` stops filling the error log and reports
  `ok` health.
- **The admin health report says what is wrong.** `GET /v1/admin/health` flattened every
  framework check to name/status/message, so "Configuration warnings detected" reached the
  operator with no way to learn which setting. Each check now carries its `issues`, `warnings`
  and `recommendations` lists when the framework provides them, and the Health page lists them
  under the check. Pairs with framework 1.83.2, where a recommendation no longer degrades the
  check's status.
- **An untouched capability switch follows its engine.** The switchboard defaulted every
  capability to requested, so a fresh install showed Commerce and Multi-tenancy switched on
  with a "Requested · engine unavailable" warning — on-looking rows for features that are not
  active. With no explicit answer (no stored row, no `thallo.capabilities` config entry) a
  capability is now requested only while its owning engine is available: tier-2 packs read
  plainly Off until the extension is enabled from the extensions browser, and the tenancy
  switch reads Off until the Workspaces flow enables enforcement. An explicit switchboard
  choice still outranks the engine. Existing installs that never touched a switch see the same
  rows as a fresh install.
- **"Storefront accounts" is now "Accounts"** in the capabilities switchboard, described as the
  site's visitor accounts — it is not a commerce feature.

## [1.0.0-beta.13] - 2026-09-08 — Developer Preview

Admin icons ship inside the bundle, and the browser first-run works on a production host:
provision prints a one-time setup link. No schema or API changes beyond the setup gate's
messages; beta.12 installs upgrade in place.

### Changed
- **The browser first-run is a link.** Provision prints `<BASE_URL>/admin/setup?st=<SETUP_TOKEN>`;
  the setup page reads the token once, drops it from the address bar, and sends it back as the
  `X-Setup-Token` header the production gate requires. A completed setup blanks `SETUP_TOKEN` in
  `.env`, so the link is single-use on top of the endpoint's own 409 lock. Re-running provision
  prints the link again; the production 403 says so. Local zero-config setup (no token, not
  production) is unchanged.

### Fixed
- **Admin icons are embedded in the build instead of fetched from the Iconify API.** The Vite
  plugin's `icon.clientBundle.scan` only embeds icons from an INSTALLED collection, and the admin
  had none, so every icon was resolved at runtime from `api.iconify.design` — which the admin's
  document Content-Security-Policy (`connect-src 'self'`, framework 1.82.2) now blocks, leaving
  icons blank. `@iconify-json/lucide` is a dev dependency; the scan bundles the lucide icons the
  admin uses and the runtime fetch is no longer attempted.

### Removed
- **`CSP_HEADER` is gone from `.env.example`.** Framework 1.83.0 (repinned here) makes the
  variable real: a non-empty value is sent verbatim as `Content-Security-Policy` on every
  response that does not set its own. Thallo's rendered site is not written for a blanket policy
  (inline colour-mode resolver, theme assets, headless media), so the sample no longer suggests
  one. Operators who want a CSP can still set `CSP_HEADER` — the admin's own document policy
  keeps precedence — and audit it first with `CSP_REPORT_ONLY=true`.

## [1.0.0-beta.12] - 2026-09-08 — Developer Preview

First-run and admin housekeeping on beta.11: provision mints `SETUP_TOKEN`, and the admin moves
to Nuxt UI 4.11. No schema or API changes; beta.11 installs upgrade in place.

### Changed
- **Admin: Nuxt UI 4.11.1.** The Vite plugin's `icon` option is typed correctly upstream, so the
  local cast is gone. The switch component's render tree changed; the admin tests that drive
  switches now resolve them through the rendered `<button role="switch">`.
- **`SETUP_TOKEN` is minted by provision and listed in `.env.example`.** The unauthenticated
  first-run `POST /admin/setup` is gated by it in production (sent as the `X-Setup-Token`
  header); until now nothing generated or documented it, so a production host answered
  "First-run setup is disabled" with no hint where the value came from. Provision now mints it
  exactly like `APP_KEY`/`JWT_KEY`/`TOKEN_SALT` (only when empty, never overwritten) and prints
  it at the end.

## [1.0.0-beta.11] - 2026-09-07 — Developer Preview

A lock-only release on beta.10: framework 1.82.3 serves the admin's HTML document with a
Content-Security-Policy a built front-end can run under, and the `php -S` quickstart serves
admin deep links. No Thallo code, schema, API, or admin changes; beta.10 installs upgrade in
place.

### Changed
- `glueful/framework` 1.82.3 in the lock:
  - (1.82.3) **The `php -S … router.php` quickstart serves admin deep links.** With the admin
    bundle at `public/admin/index.html`, PHP's built-in server resolved `/admin/setup` to that
    directory index and Symfony stripped `/admin` as a base path, so every admin deep link or
    reload 404'd locally (nginx/Apache were unaffected). The router script now presents the
    front controller the way a real web server does.
  - (1.82.2) The SPA mount controller applied the static-asset
  header set — `style-src 'self'`, no inline allowance — to `index.html` too, so the admin's
  runtime-injected styles were blocked in every environment where PHP serves the bundle: the
  primary button on the setup screen rendered with no background. `index.html` now carries a
  document policy (inline styles allowed, `data:`/`blob:` images, scripts still self-only);
  assets keep the strict policy. Surfaced on thallo.dev's `/admin/setup`.

## [1.0.0-beta.10] - 2026-09-07 — Developer Preview

A small follow-up to beta.9 from the first thallo.dev walkthrough: provision hands off to the
browser setup screen, and the production checklist covers the web-server rule that otherwise
leaves the rendered site unstyled. No schema, API, or admin changes; beta.9 installs upgrade
in place.

### Changed
- **Provision ends by naming both ways to create the first admin**, browser first:
  `<BASE_URL>/admin/setup` (recommended) and `php glueful thallo:create-admin`. The README
  quickstart says the same. Surfaced by dogfooding: the old one-liner only mentioned the CLI.
- **Production checklist: PHP-served asset paths must reach PHP.** `/theme-assets/*` and
  `/_thallo/runtime/*` are served by Thallo, not from disk; a web-server rule that answers every
  `.css`/`.js`/`.woff2` URL straight from the document root (CloudPanel's template does) turns
  them into 404s and every rendered page loads unstyled. `docs/production.md` now carries the
  required row with the nginx location to add above the static-file rule.

## [1.0.0-beta.9] - 2026-09-07 — Developer Preview

Framework 1.82.1 makes the compiled container real and lets a never-installed production
checkout boot quietly; Thallo's two boot-time container re-pins now guard on the framework's new
`RebindableContainer` interface so they reach that compiled container. No schema, API, or admin
changes; beta.8 installs upgrade in place.

### Changed
- **Boot-time re-pins reach the compiled container.** The subscriptions pre-engine seam and the
  commerce payment-link seams re-bind services on the built container from `boot()`; both
  guarded on the concrete runtime `Container` class, which production's compiled container is
  not. With compilation now succeeding they would have silently no-op'd — exactly what
  `SubjectResolverCompiledContainerGateTest` was written to catch, and it did. The guards target
  `Glueful\Container\RebindableContainer` (framework ≥ 1.82.1) and the gate test now asserts
  the production contract directly: build the compiled container, run the re-pin, resolve.
- `glueful/framework` 1.82.1 in the lock:
  - **The compiled container actually engages in production.** Every production boot used to
    log `[Container][WARNING] container compilation failed` and run the runtime container;
    static factories, closure factories and the live `ApplicationContext` now all compile or
    hydrate, and the artifact lives in `storage/cache/container/`.
  - **A fresh production checkout is quiet before provision.** Until the security keys exist,
    the framework skips its boot-time security validation and resolves extensions live once,
    writing the cache — so the `composer create-project` hook and the first `php glueful`
    call print no warnings and no "Extension cache missing" failure. The remaining
    pre-provision line, Aegis' "RBAC tables not found", is handled by Aegis 1.16.0 below.
  - The "FORCE_HTTPS not enabled" recommendation no longer fires on production hosts that
    leave it unset (unset = enabled).
  - Compiled autowiring mirrors the runtime autowirer for optional dependencies and for
    object defaults built in the initializer (1.82.1), and compiled containers accept
    boot-time `load()` re-pins through `RebindableContainer`.
- **A fresh production checkout prints nothing before provision.** Two Thallo lines the
  quiet framework boot exposed are gone: the commerce pack no longer declares webhook
  settlement "DEAD" on installs where Payvia is not active (tier 2 is off by default and
  payments degrade to manual collection by design — it now checks for Payvia's own services,
  not merely its classes), and `thallo:payments:migrate-platform-credentials` no longer
  resolves its encryption-backed collaborators at construction, so the console can register it
  before `APP_KEY` exists.
- `glueful/aegis` 1.16.0 in the lock: the boot-time "RBAC tables not found" warning is silent
  before first run (no security keys yet) and unchanged once installed. With it, a fresh
  production checkout prints nothing at all before `thallo:provision`.

### Upgrade Notes
- **Production now runs the compiled container.** If anything behaves differently only in
  production, set `APP_DEBUG=true` to compare against the runtime container and report it.
  Delete `storage/cache/container/` to force a fresh compile.

## [1.0.0-beta.8] - 2026-09-07 — Developer Preview

A lock-only release on beta.7: framework 1.81.2 stops a stale, host-shared command manifest
from breaking every production boot. No Thallo code, schema, API, or admin changes; beta.7
installs upgrade in place.

### Changed
- `glueful/framework` 1.81.2 in the lock: the production console command manifest now lives
  in the app's `storage/cache` and is re-validated on load. Before, every host shared one
  `/tmp/glueful_commands_manifest.php` and trusted it verbatim, so a manifest left by an older
  framework on the same VPS fed a phantom command class into every production boot — container
  compilation failed and the console threw a 500 before `thallo:provision` could run. Surfaced
  on thallo.dev's server, which once ran a pre-1.41 framework.

### Upgrade Notes
- **If a host ever showed `Cannot compile autowire definition for unknown class` at boot**:
  after `composer update`, run `php glueful commands:clear` once to delete the old shared
  temp manifest, or simply delete `/tmp/glueful_commands_manifest.php` as root.

## [1.0.0-beta.7] - 2026-09-07 — Developer Preview

Hotfix on beta.6: the production mode beta.6 made the default could not provision a fresh
install. Three defects in Thallo and one in the framework, all surfaced by the first
production-mode deploy of thallo.dev and each pinned by a test; a fresh install from the dist
archive now provisions in production mode end to end. No schema, API, or admin changes.

### Fixed
- **A fresh install boots in production mode** — three defects the first production-mode
  provision on thallo.dev surfaced, all fixed and pinned by tests:
  - The app provider used two closure factories. The compiled container refuses closures and
    skips the WHOLE provider, so the capability registry vanished, every pack failed to boot,
    and no `thallo:*` command existed. Both are static factories now, and an architecture test
    forbids closure factories in every Thallo provider.
  - Production boot needs the compiled extension cache, which a fresh checkout lacks.
    `composer create-project` now builds it right after copying `.env`, and `thallo:provision`
    rebuilds it after migrating.
  - `thallo:doctor`, `thallo:provision` and `thallo:create-admin` register in the provider's
    register() phase, not boot(): boot needs a reachable database, and a production boot failure
    is logged and skipped, which silently removed the very commands that diagnose it. The boot
    also no longer dies when the tenancy flag cannot be read pre-provision.
- `glueful/framework` 1.81.1 in the lock: providers loaded from the extension cache now get
  `register()` called. Without it the first-run commands above never existed in production,
  because production boots from that cache.


### Upgrade Notes
- **beta.6 installs that never completed first run**: update to beta.7 and run
  `php glueful thallo:provision` again — it now builds the extension cache itself.
- **Installs running in production already**: `composer update` then
  `php glueful extensions:cache`, because the framework 1.81.1 fix changes what the cached
  boot registers.

## [1.0.0-beta.6] - 2026-09-06 — Developer Preview

A first-run polish release on beta.5: `thallo:provision` recognises a hand-filled `.env` and
asks for one confirmation instead of seven answers, and `.env.example` ships in production
mode. No schema, API, or admin changes; beta.5 installs upgrade in place.

> **Known issue — fixed in beta.7.** A FRESH beta.6 install cannot complete its first run in
> the new default production mode (`thallo:provision` reports no `thallo` commands). Install
> beta.7, or set `APP_ENV=development` in `.env` for the first run. Existing installs upgraded
> in place are unaffected.

### Changed
- **`thallo:provision` confirms a pre-filled `.env` instead of re-asking**: when `.env` already
  holds real `DB_PGSQL_*` values (non-empty database and user, none of them the `.env.example`
  placeholders), the interactive run shows the settings — password masked — and asks one
  question. "No" walks the usual prompts with those values prefilled, and an empty password
  answer keeps the stored one. A placeholder or empty `.env` gets the plain prompts as before;
  `-n` is unchanged. Surfaced by dogfooding: with credentials written by hand, seven prompts
  after three boot warnings read like the command had stopped.
- **`.env.example` ships in production mode.** Thallo is installed to be deployed, so the
  template now defaults to `APP_ENV=production`, `APP_DEBUG=false`, API docs off, HTTPS
  enforcement on, production logging, and no CORS origins (the admin is same-origin). The
  commented block at the end of the file is the local-development baseline, and the README
  quickstart says to apply it before starting the built-in server. `thallo:doctor` now warns
  when a public `BASE_URL` runs in development mode.
### Upgrade Notes
- **Existing `.env` files are untouched** — this only changes what a fresh copy of
  `.env.example` contains. Installs that copied the previous template and never changed
  `APP_ENV` are running in development mode on their public host; set `APP_ENV=production`
  and `APP_DEBUG=false` (or run `php glueful system:production`), then clear the compiled
  container and run `php glueful extensions:cache` — production boot refuses to start
  without that cache.

## [1.0.0-beta.5] - 2026-09-06 — Developer Preview

A maintenance release on beta.4: framework 1.81.0, whose boot profiler no longer aborts boot
on hosts where `/tmp/boot_profile.log` belongs to another OS user — the defect that stopped
`thallo:provision` on the first thallo.dev deploy. No schema, API, or admin changes; beta.4
installs upgrade in place.

### Changed
- `glueful/framework` 1.81.0 in the lock: the framework's boot profiler no longer writes a
  hard-coded `/tmp/boot_profile.log` on every boot. On a host where another OS user had
  created that file first (a second site, or a root CLI run followed by the site user), the
  denied write became a fatal `ErrorException` and no command — `thallo:provision`
  included — could boot. The dump is now opt-in via `BOOT_PROFILE_LOG` and best-effort.
  Surfaced by dogfooding thallo.dev on CloudPanel.
- `.env.example` leads with PostgreSQL: the database block named SQLite as the no-setup
  default and listed PostgreSQL as an alternative, while the effective values were already
  PostgreSQL. SQLite and MySQL are now commented blocks marked unsupported, matching
  `docs/limitations.md`.

## [1.0.0-beta.4] - 2026-09-06 — Developer Preview

A maintenance release on beta.3: the framework lock moves to 1.80.2 so `migrate:verify`
never misclassifies an untouched migration source on a healthy install. No schema, API, or
admin changes; beta.3 installs upgrade in place.

### Changed
- `glueful/framework` 1.80.2 in the lock: an untouched migration source (a disabled engine's
  schema on a fresh install) classifies `pending`, never `divergent`, so `migrate:verify`
  exits 0 on healthy installs. Beta.3 artifacts lock 1.80.1 but never hit the defect — the
  first-run sequence doesn't run verify, and the upgrade chain's `composer update` pulls the
  fix before verify executes.

## [1.0.0-beta.3] - 2026-08-18 — Developer Preview

The schema-on-enable release: schema exists exactly when the feature that owns it is
provisioned or enabled — never as a side effect of boot — and every migration operation is
locked, truthful, and recorded.

### Changed — the schema-on-enable program

- **BREAKING — pre-beta.3 installs are not upgradable in place.** Developer Preview builds up
  to `1.0.0-beta.2` recorded pack migration receipts under pre-manifest ledger names
  (`thallo-*`, render's bare `migrations`); beta.3's ledger is canonical from provision and
  ships no migration path for those receipts. Re-provision, or rewrite the ledger `source`
  values by hand before upgrading (see [docs/upgrading.md](../upgrading.md)).
- **Fresh provision is ONE locked, failure-aware complete pass**: `thallo:provision` applies
  the app schema, every core pack descriptor (the eight schema-owning packs and the tenancy
  platform tier), and every shipped-enabled engine together under an all-source migration
  lock, and a failed migration fails provision naming the file — never a quiet success.
  Disabled engines (Commerce, Payvia) get their schema later through the executor's
  migrate-first enable, which is the point of the program. The create-admin catch-up pass now
  applies only the app's dependent-grants lane; its first-pass-ordering retry is obsolete
  (render's permission seed moved to the dependent tier with the other packs).
- **Extension toggling works in production, truthfully**: the admin SPA and CLI both drive the
  shared schema executor — migrate-first, lock-serialized, with a persisted operation record
  (id, terminal status, failed migration, error) surfaced through the API and UI. A stale
  provider cache is a warning on success; failures and manual-repair states are 409s carrying
  the record. The extensions list shows each package's schema state (ready/pending/divergent/
  none/undeclared) with reasons and the CLI equivalent; a divergent schema blocks the toggle.
- **Capabilities know their owning engine**: each engine-backed capability declares the
  Composer package whose activation defines it (accounts→glueful/users, commerce→
  glueful/commerce, importers→glueful/import-export, search→glueful/meilisearch,
  subscriptions→glueful/subscriptions, tenancy→glueful/tenancy). Effective capability state is
  now *requested AND available* — an engine that is missing, disabled, or schema-unready turns
  its capability off everywhere at once, with the reason and remedy named, instead of leaving
  a half-alive surface.
- **One system-scoped capability switchboard**: requested state lives in
  `capability.<id>.enabled` system rows with an operator-only management surface
  (`GET /v1/admin/capabilities/manage`, `PUT /v1/admin/capabilities/{id}`, and a Capabilities
  tab on the extensions page). Disable is always allowed; enable refuses while the owning
  engine cannot back it; the Settings › General search toggle now reads and writes through
  the same authority (its legacy `search_enabled` row is retired on first write).
- Dependency stack: `glueful/framework` `^1.80` (1.80.1 in the lock — complete provision,
  the protected migration lane, unconditional manifest enforcement) and the adopted extension
  minors (aegis ^1.15, audit ^1.4, commerce ^1.13, email-notification ^1.13, i18n ^1.2,
  import-export ^1.2, media ^1.2, meilisearch ^1.7, payvia ^2.8, subscriptions ^2.3,
  tenancy ^2.1, users ^2.4). Tenancy's enablement flow migrates through the executor's
  protected lane (`protected_migrate` operations) while keeping sole custody of the provider
  state write.

### Changed
- `glueful/framework` requirement raised to `^1.78.4`: application boot performs no schema
  work at all — migration discovery and registration are database-free, and only an actual
  `migrate` operation creates the migrations ledger. (Beta.2's framework fix covered the
  migrate commands; this closes the remaining boot path through extension providers.)

### Fixed
- **Provision accepts passwordless (trust/peer-auth) PostgreSQL**: `thallo:provision -n`
  refused any empty password, so the common local trust-auth setup could not pass validation
  at all. Password *presence* is now tracked separately from its value — `--db-password=""`
  or a present-but-empty `DB_PGSQL_PASSWORD=` line means "none" and validates; a fully absent
  password still refuses. The host now defaults to `localhost` only when absent (an
  explicitly empty host still fails), and the preflight connection test remains the real
  arbiter of the credentials.

## [1.0.0-beta.2] - 2026-08-16 — Developer Preview

Corrections from the beta.1 clean-machine artifact gate (tags are immutable — beta.1 stands
as published; install from beta.2).

### Fixed
- **Fresh installs could not run any console command**: the framework console connected to the
  `.env` database on boot, and the shipped `.env.example` pointed at a database name no
  quickstart ever created. Fixed on both sides: `.env.example` now names the quickstart
  database (`thallo`) and documents the credentials requirement, and `glueful/framework`
  1.78.3 resolves migration services lazily so the console works before the database does.
- **PostgreSQL table detection was privilege-blind**: a table owned by another role (e.g.
  created during a mis-credentialed first boot) surfaced as an inexplicable "Duplicate
  table" error. `glueful/framework` 1.78.3 reads `pg_catalog` instead of the
  privilege-filtered information schema.

### Changed
- `glueful/framework` requirement raised to `^1.78.3` (carries both fixes above).
- **Dependency advisories**: `league/commonmark` updated past its published advisories
  (2.8.3 → 2.10.0). The one remaining `composer audit` finding is a dev-only tool
  (`php_codesniffer`) that never ships in `--no-dev` installs.

## [1.0.0-beta.1] - 2026-08-15 — Developer Preview

The initial public release: a self-hosted, composable CMS and commerce platform for
developers, on the Glueful PHP framework with a Vue 3 admin.

### The platform

- **Content & rendering** — block-based pages and entries with revisioning, themeable
  server rendering with caching (+ edge purge), scheduled publish/unpublish, previews
  through the theme, navigation, SEO (canonical/OG heads, sitemaps), collections and term
  index pages, forms with spam guarding, media, i18n, import/export.
- **Commerce** (installed-but-disabled tier: enable from the admin) — catalog with variants
  and stock, carts and storefront checkout, walk-in draft orders finalized through a single
  atomic authority, printable invoices/receipts (A4 + thermal), refunds, marketplace
  seller machinery, and **payment links**: hash-custodied bearer URLs with a zero-third-party
  landing page, provider webhook settlement, and a session-exposure guard that blocks
  automatic cancellation while a live checkout session could still collect money.
- **Payments** (Payvia; installed-but-disabled) — Stripe + Paystack behind one fail-closed
  collector: ensure-live hosted sessions, reference-addressable attempts with durable
  idempotency, verify-first Paystack recovery, amount-revalidated session reuse,
  attribution-bound manual confirmation. Keyless installs degrade to manual collection.
- **Subscriptions** (bundled billing engine, enabled) — provider-agnostic hosted checkout
  with its own origination ledger and reconciliation; workspace SaaS billing.
- **Multi-workspace tenancy** — full lifecycle (enable → widen → confirm → finalize) managed
  in Settings → Workspaces; tenant purge/adoption with coherence probes.
- **Admin** — Vue 3 SPA (shipped prebuilt in release tags), capability-gated areas,
  extensions browser, audit log, analytics.

### Operational contract

The production obligations (cron entries, log redaction, key generation, gateway settings)
are documented per capability in `docs/production.md`; deliberate boundaries in
`docs/limitations.md`; the upgrade sequence — including the required compiled-state clear —
in `docs/upgrading.md`.

### Pre-release development

Thallo was built May–August 2026 through successive reviewed programs: the render/content
core and collections; forms; multi-tenancy (through `glueful/tenancy` 2.0.0); the commerce
slices (catalog → checkout → invoices/receipts → walk-in draft orders); payment links
(payvia 2.6.0 / commerce 1.11.0 / framework 1.78.0); a cross-repo hardening train
(payvia 2.7.0 / commerce 1.12.0 / framework 1.78.1 — attribution binding, settlement
idempotency, draft-artifact lifecycle); and the distribution posture split behind this
release. The complete engineering record is the git history and the extension changelogs
(`vendor/glueful/*/CHANGELOG.md`).
