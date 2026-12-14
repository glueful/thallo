---
title: "Health checks and troubleshooting"
slug: troubleshooting
section: operations
order: 5
summary: "Find out what is wrong: the doctor, the Health page, the logs, and the usual causes."
---

When a site misbehaves there are four places to look, in this order: the doctor, which checks the
host and the install from a shell; the Health page, which checks the running application; the
logs; and the table of symptoms at the end of this page. Most faults an operator meets are in
that table.

## Run the doctor

From the site's directory:

```bash
$ php glueful thallo:doctor
```

It prints one row per check — OK, WARN or FAIL — and ends with a styled box: the environment
looks healthy, or some checks failed. The command's exit status follows: a FAIL fails it, and
`--strict` makes a WARN fail it too, which is what a deploy script wants. The one exception is
`undrawn-blocks`: it is about content, which an editor can change at any time, so it never stops a deploy.

| Check | What it looks at | Not OK when |
|---|---|---|
| `php` | The PHP version, against the required 8.3.0 | FAIL below 8.3.0 |
| `ext:pdo_pgsql` | The Postgres driver is loaded | FAIL when it is not |
| `env-target` | `.env` is writable, or can be created from `.env.example` | FAIL when `.env` is read-only, or absent with no readable `.env.example` or no writable project root |
| `storage` | `storage/` exists and is writable | FAIL when it is missing or read-only |
| `keys` | `APP_KEY`, `TOKEN_SALT` and `JWT_KEY` all have a value | WARN, naming the ones that are empty |
| `document-root` | Fetches `/admin/` on your public `BASE_URL` | WARN on 403 or 404: the web server's document root is not the project's `public/` folder, so no request reaches PHP. Names the folder to point at. Skipped with `ADMIN_ENABLED=false` |
| `asset-routing` | Fetches `/theme-assets/site.css?t=default` on your public `BASE_URL` | WARN on 404: the web server is serving PHP-generated paths from disk | Not run when `document-root` warns |
| `theme-vocabulary` | The live theme (the one chosen on the Appearance page, else `RENDER_THEME`) has a `theme.json` the site accepts, and stylesheets it can deliver | FAIL, naming the first problem and the command that lists them all. WARN when the problem is only in the CSS and `RENDER_CACHE_ENABLED` is off, because the site may still serve the theme, when a stylesheet cannot be read, or when the doctor cannot tell whether the site uses the theme (below) |
| `theme-fallback` | With a theme chosen on the Appearance page, the `RENDER_THEME` theme the site falls back to. The row appears only when that theme has a problem | WARN, naming the first problem. FAIL when the chosen theme is broken too, because the site is then on this one. When `themes/` has no folder by that name the site falls back to the default theme, and the row says so as a WARN |
| `style-artifact` | The compiled stylesheet for that theme is published under `storage/cache/style/` | WARN, naming the file — run `php glueful thallo:provision` |
| `api-routing` | Fetches `/v1/admin/render/templates/custom.css?theme=default` on your public `BASE_URL` | WARN on 404 or 405: the same web-server fault, for file-shaped API paths. Not run when `document-root` warns |
| `environment` | `APP_ENV` against the host in `BASE_URL` | WARN when a public host runs in anything but production mode |
| `database` | Connects with the credentials in `.env` | FAIL, with the connection error |
| `workspaces` | Turning workspaces on or off that has stopped halfway. The row appears only then, because content cannot be changed until it is finished | WARN when the next step only has to be run, naming the command. FAIL when a step failed or something is missing, and it says what |
| `undrawn-blocks` | Published pages, scheduled drafts, layouts, the header and the footer, for blocks that the theme in use has no template for. With workspaces on, each is looked at with its own theme | WARN, with the number of places and the blocks, for each workspace. Visitors see nothing in their place: switch the extension that has the block on again, put back a template deleted in the Theme editor, or choose a theme that shows it. WARN too when the theme cannot be read. Never fails the command, not even with `--strict`. It takes about 10 seconds at most, and says when not all content was looked at, which blocks may still be there, and which workspaces were not reached. A workspace that is suspended or in the trash is not looked at, and is named |

Some of those rows are not always there. `environment`, `document-root`, `asset-routing` and
`api-routing` need a `.env` to read. The three web probes run only when `BASE_URL` names a public host — `localhost`,
`127.0.0.1`, `::1`, `0.0.0.0` and any host ending in `.localhost`, `.local` or `.test` are treated
as local and skipped — and they give no verdict at all when the host cannot be reached from the
machine you run the command on. The `database` row appears only once the database is configured
in `.env`, and `undrawn-blocks` only when it can be reached and is set up, and Thallo renders the site.

`theme-vocabulary` checks the theme chosen on the **Appearance** page when the database can be
reached, and the one `RENDER_THEME` names otherwise; the row says which it checked. `RENDER_THEME`
and `RENDER_CACHE_ENABLED` are read as the site reads them: one set in the server's own environment
wins over the line in `.env`. An empty `RENDER_THEME=` is not the default theme; remove the line.

With workspaces on, each chooses its own theme, so the row is about the `RENDER_THEME` theme. A
problem in it FAILs when a workspace uses it: one that has chosen no theme, or whose own no longer
loads. When none does it is a WARN. When the database or the workspaces cannot be read, the doctor
cannot tell which theme is in use. A wrong `settings` entry or a CSS problem in the `RENDER_THEME`
theme is then a WARN; a theme with no usable vocabulary or stylesheet list still FAILs.

`thallo:provision` judges the theme that last way, so such a WARN never stops an update, and neither
does a theme that only the server's environment names. A chosen theme that no longer loads does not
take the site down: the site serves the `RENDER_THEME` theme until you fix it or choose another, and
the row says so.

With Commerce on, a broken `theme.json` in the `RENDER_THEME` theme can stop every `php glueful`
command, the check included. Name the default theme for that one command, and it lists what is wrong:
`RENDER_THEME=default php glueful render:theme:check my-theme`.

## Read the Health page

**Utilities › Health** reports on the application as it runs. It needs the `system.access`
permission. **Refresh** re-runs every check.

The page opens with an overall status — ok, warning or error — then lists the checks, each with
its own status and message, and any issues, warnings and recommendations the check produced.

| Check | What it does | Not OK when |
|---|---|---|
| database | Runs a query, then counts the `migrations` table | Warning when the table is missing, suggesting `php glueful migrate:run`; error when the connection fails |
| cache | Writes, reads back and deletes one key | Error when the value does not come back, or the driver throws |
| extensions | `pdo`, `json`, `mbstring` and `openssl` are loaded | Error, naming the missing ones |
| config | `APP_KEY` and `JWT_KEY` are set and not the shipped placeholders, and `.env` exists | Error, listing each issue. In production it also folds in `APP_DEBUG` being on and keys shorter than 32 characters |
| scheduler | How long ago the scheduler last ticked | Warning past five minutes, or when it has never ticked; the recommendation under the message is the cron line to add |
| scheduled_tasks | Which scheduled tasks are failing now, from the outcome each run records | Warning, one issue per failing task and per group of tasks sharing an id; unknown when the outcomes can't be read. See [see a failing task](03-scheduler-and-queues.md#see-a-failing-task) |

The overall status counts every check, the scheduler's included: error when any check errs,
warning when any warns. The config check's recommendations are different — a wildcard
`CORS_ALLOWED_ORIGINS`, an empty `CSP_HEADER`, no `HSTS_HEADER`, `LOG_LEVEL=debug` — they are
listed but never change the status.

Below the checks, **System** gives the Thallo version (or "development checkout"), the newest
published version when the update check has run, the framework version, the environment, the PHP
version, memory used against the limit, peak memory, free disk against total, and the time the
report was taken.

## Find the logs

Logs are files under `storage/logs/`. `LOG_FILE_PATH` in `.env` moves the directory.

| File | What is in it |
|---|---|
| `framework.log` | The framework channel: requests, exceptions, deprecations, boot and lifecycle, slow requests over `SLOW_REQUEST_THRESHOLD` ms and slow queries over `SLOW_QUERY_THRESHOLD` ms |
| `error-YYYY-MM-DD.log` | Application messages at error and above |
| `app-YYYY-MM-DD.log` | Application messages at info, notice and warning |
| `debug-YYYY-MM-DD.log` | Application messages at debug |

The three dated files rotate daily and `LOG_ROTATION_DAYS` (30) of them are kept. The scheduler's
and the worker's own output goes wherever their cron line or unit sends it; see
[the scheduler and the queue](03-scheduler-and-queues.md).

How much is written is set by `LOG_PROFILE`, which falls back to `APP_ENV`. The production
profile logs the framework channel at `warning` and the application channel at `warning`;
development logs `info` and `debug`. `FRAMEWORK_LOG_LEVEL` and `LOG_LEVEL` override the profile
one channel at a time, and `APP_DEBUG=true` forces the framework channel down to debug whatever
else is set. Turn a level up to reproduce a fault, and turn it back down: debug logging on a live
site fills a disk.

Who changed what is not in these files. **Users & Access › Audit Log** holds that.

## Clear a cache, and when that is the answer

**Utilities › Cache** shows the driver, the key prefix, whether tag invalidation is on, the key
count and whatever statistics the driver exposes. It offers two actions. **Clear one content
type** invalidates just that type's delivery cache. **Clear all cache** flushes every entry on
the instance and asks you to confirm first; pages and queries are recomputed on next access.

From a shell, four commands clear four different things:

| Command | What it clears |
|---|---|
| `php glueful cache:clear` | The whole application cache. `--tag` limits it to named tags; `--force` skips the confirmation |
| `php glueful render:cache:clear` | Every rendered page, on any cache driver |
| `php glueful route:cache:clear` | The compiled route table, which otherwise keeps serving the previous release's routes |
| `php glueful extensions:cache` | Rebuilds, rather than empties, the extension manifest that production boot requires |

`php glueful cache:status` and `php glueful cache:inspect` only read.

Clearing a cache is rarely the answer to stale content. Publishing, unpublishing, deleting and
changing a content type all purge the affected pages by tag as they happen, and on a driver that
cannot invalidate tags — the default `file` driver — the whole rendered-page cache is dropped
instead. Changing the appearance, a menu, a region, a style class or a template through the admin
purges too. What none of that covers is a change made to a theme's files on disk: after a deploy
that edits templates or theme CSS, run `render:cache:clear`. A Redis-backed cache survives a
restart, so restarting PHP is not a way to clear it.

## Symptoms and their usual causes

| Symptom | Usual cause | What to do |
|---|---|---|
| `/` answers 403 and `/admin/setup` 404 (nginx's own error page) | The web server's document root is the project folder, or a panel's empty default, not `public/`, so nginx never reaches PHP | Point the root (nginx `root`; CloudPanel: **Settings › Root Directory**) at the project's `public/` folder and reload the web server. `thallo:provision` and `thallo:doctor` report this as `document-root` |
| The rendered site, or the Design view, loads unstyled | A web-server rule serves every `.css`, `.js` and `.woff2` URL from the document root, so `/theme-assets/*` and `/_thallo/*` answer 404 instead of reaching PHP | Add the location rule above the static-file rule: [running in production](../production.md#php-served-asset-paths-web-server). `thallo:doctor` reports this as `asset-routing` |
| Part of a theme's styling is missing, and the log says a stylesheet "cannot be read" | The web server's user may not read that CSS file, so the site is served without it. The theme keeps its card, and `thallo:doctor` warns | Give that user read permission on the file the log names. The next request has the full CSS |
| Saving the site's custom CSS fails | The same rule, eating the file-shaped API path `/v1/admin/render/templates/custom.css` | The same fix; the rule covers `/v1/` and `/api-docs/` too. `thallo:doctor` reports it as `api-routing` |
| `/admin` loads a blank page and its assets 404 | The admin bundle was never published into `public/admin`, so the web server has no files to serve | `php glueful thallo:provision` |
| `/admin` answers 404 entirely | `ADMIN_ENABLED=false` in `.env`, or the bundle has no `index.html`; boot records the skipped mount as a warning in `framework.log` | Unset `ADMIN_ENABLED`, then `php glueful thallo:provision` |
| Every request fails after a deploy, saying the extension cache is missing in production | `composer update` without provision | `php glueful extensions:cache`, or `php glueful thallo:provision` |
| Scheduled publishing never fires | No cron entry ticking the scheduler — the **scheduler** check on **Utilities › Health** is a warning and names the line — or **Settings › General › Publish scheduler** is off | [The scheduler and the queue](03-scheduler-and-queues.md) |
| The **scheduled_tasks** check warns that a task failed | The task threw on its last run; the issue gives the error | Fix the cause, then re-run it with the command on **Utilities › Scheduled Tasks**: [see a failing task](03-scheduler-and-queues.md#see-a-failing-task). **Run now** does not clear the warning |
| An import or export stays "queued" | No worker is taking the `import-export` queue | [Import content from CSV, WordPress or Markdown](../guides/12-import-content.md) |
| The preview bar's **Edit** and **Design** links go somewhere that is not the admin | **Settings › General › Admin URL** holds an address that is not where the admin runs. Left empty, it means this site's own admin | Clear the field, or set it to the admin's real address |
| You changed a theme's templates or CSS on disk and the site still serves the old HTML | The rendered-page cache; nothing on disk raises an event | `php glueful render:cache:clear` |
| **Upload theme** on the Appearance page is greyed out | The user PHP runs as may not write to `themes/` or a folder in it. The text beside the button names the folder and its owner | Open the folder to that user, or install the theme in a terminal: [themes on the server](../production.md#themes-on-the-server) |
| A theme's zip is refused as too large, below the 20 MB that Thallo takes | PHP's `upload_max_filesize` or `post_max_size`, or the web server's own limit | Raise them: [themes on the server](../production.md#themes-on-the-server) |
| A theme cannot be changed, and the message says that Thallo needs a second connection to the database | While a theme changes, Thallo keeps other changes out over a connection of its own. Your database, or your host's plan, allows the site only one, or all of them are taken | Try again. If it stays, ask your host to let the site have at least two database connections open at once. A theme that hides nothing can still be chosen on the Appearance page |
| A theme cannot be changed, and the message says "Finish the update first: run the migrations" | Thallo was updated, and its database was not | `php glueful migrate:run`, or `php glueful thallo:provision` |
| A theme cannot be changed, and the message says that the server cannot list every place | The theme would hide content in tens of thousands of places, and PHP may not use enough memory for the list. 128 MB is enough for about 80,000 places | Ask your host to raise PHP's `memory_limit`. To install, replace or restore a theme you can also use the terminal: `php -d memory_limit=-1 glueful render:theme:replace <name> theme.zip` |
| After a deploy a theme has no card any more, and the site shows another theme | It was installed or duplicated on the server, and the deploy removed it | Bring `themes/` back from [a backup](04-backups.md#restore-a-site), or install the theme again, and [keep it through deploys](../production.md#themes-on-the-server) |
| An installed theme has no card any more, though nobody deleted it, and its files are gone from `themes/.installed/` | Something removed the files and left the theme's `.json` record | Bring `themes/` back from a backup, or put the theme's zip in place: `php glueful render:theme:replace <name> theme.zip`, which works without a card. If the record itself is damaged, the command says so, and only a backup helps |
| A theme you deleted is back | Your project's code has its folder in `themes/`, and a deploy copied it again | Remove the folder from the project, then delete the theme once more |
| You change files in `themes/<name>/` and nothing happens, also after `render:cache:clear` | The theme was replaced from a zip, so the site uses that version. The card says that your own copy is not used | Choose **Restore previous** in the card's menu to use your folder again: [themes](../concepts/04-themes.md) |
| Nothing can be saved after you began to turn workspaces on, and `thallo:tenancy:status` says `reloading` | The last step has not been done. Up to 1.0.0-beta.121 it could not finish while Commerce or Payments was off, and did not say so | Update Thallo, restart PHP and the queue workers, then run `php glueful thallo:tenancy:enable` once more, or **Reload and continue** in **Settings › Workspaces**. Nothing is lost. If it stays, the command lists what is missing: [turn multi-workspace mode on](07-multi-site.md#turn-multi-workspace-mode-on) |
| URLs in the admin and the media library carry an internal host instead of your domain | TLS or the host name is terminated at a proxy whose forwarded headers are not trusted | Set `TRUSTED_PROXIES` in `.env` to the proxy's addresses |
| Canonical and Open Graph URLs are missing from the rendered site | `BASE_URL` is unset or still the bare `http://localhost` default, so Thallo omits absolute URLs rather than publishing localhost | Set `BASE_URL` to the canonical public origin; see [titles, descriptions, sitemaps and redirects](../guides/10-seo.md) |

## A feature did not finish turning on

Commerce, Subscriptions, Payments and any extension's activation capability turn on through an
activation of several steps
([capabilities and packs](../concepts/06-capabilities.md#turning-on-a-capability-with-an-activation)).
When one fails, the feature stays off, the card in **Extensions › Capabilities** names the step and the error, and
**Retry** resumes from that step. From a shell, `php glueful thallo:capabilities:status` shows the same,
and `php glueful thallo:capabilities:resume` retries. Nothing is rolled back: steps already done stay
done, and a retry skips them.

| Failed step | Usual cause | What to do |
|---|---|---|
| Enable the engine, with "Application files can't be written on this host" | `config/extensions.php` or `bootstrap/cache/` is read-only at runtime, as on an immutable deploy | Run `php glueful thallo:capabilities:enable thallo.commerce --prepare` where they are writable (at deploy time), then finish in **Extensions › Capabilities** or with `thallo:capabilities:resume` |
| Enable the engine, with a migration error | One of the engine's migrations failed | Read the error and `storage/logs/`, fix the cause (`php glueful migrate:verify` lists divergent migrations), then **Retry** |
| Check the engine in a fresh request | The engine's provider isn't loaded: the extension cache was built from an out-of-date list, or not rebuilt (the engine step reports "cache stale"), or a long-running PHP process still serves the old one | **Retry**: it rebuilds the extension cache, then checks again. If it fails the same way, run `php glueful extensions:cache`, restart PHP-FPM (with `opcache.validate_timestamps=0` it never rereads changed files) or the workers, then **Retry** |
| Add its blocks | Seeding failed in one or more workspaces, which the error names | Fix the cause and **Retry**: it covers only those workspaces, and drops one that was deleted since |
| Grant its permissions, or switch it on | A database error, usually a lost connection | **Retry** |

Two answers are not failures. "Another request is turning this on" means a second tab or operator
is running the same activation: wait, and the card updates when it finishes. "A newer decision was
made" means someone turned the feature off, or started again, while this one ran; the card shows
where it stands now.

`php glueful thallo:provision` also resumes an unfinished activation, in a fresh process.

## A capability is misconfigured

A card in **Extensions › Capabilities** reads "Misconfigured: … Fix the declarations; until then it
can't be switched." A capability's declarations conflict, or a package's declaration is invalid, so
Thallo blocks it everywhere: it has no switch, the API and `thallo:capabilities` refuse it, and the
packages it claims show **Misconfigured** in **Extensions › Installed** and refuse the generic enable
and disable. `php glueful thallo:doctor` fails its `capability-declarations` check with the same
reason.

| The reason says | What it means | What to do |
|---|---|---|
| "declared differently by …" | Two sources — two packages, or a package and Thallo's own code — declare the same id with different settings; the reason names them | Remove one of the packages, or ask its author to rename the capability |
| "an invalid declaration in …" | A package's `extra.thallo.capabilities` entry can't be read: a missing id, an unknown mode, a malformed field, or a value that isn't a list. The reason says which | Update or remove the package; ask its author to fix the entry |
| "a capability over …, which has an invalid capability entry" | The capability is fine, but another entry in the same package can't be read, so the package is blocked with it | Fix the invalid entry; the capability is listed again on the next request |
| "one of several capabilities that claim …" | Two capabilities that are not plain switches name the same package, or a misconfigured one names a package another activation owns | Remove the package whose capability you don't want |
| "an activation over …, which is required by Thallo" | An activation names a package Thallo can't run without | Remove the package that declares it |
| "an activation over …, which is not installed" | The package the activation enables isn't installed | `composer require` the package, or remove the one that declares the capability |

The fix is in Composer, not in Thallo: once the conflicting package is updated or removed, the
capability is listed normally on the next request. See
[package a feature as an extension](../guides/22-make-an-extension.md#when-thallo-refuses-a-declaration).

## Confirm the site is healthy

- `php glueful thallo:doctor --strict` exits without failing.
- **Utilities › Health** shows an overall status of ok, and the **scheduler** check is ok too.
- The site answers 200 for `/theme-assets/site.css?t=default` and for a page, and the admin loads
  at `/admin`.

If a fault survives all of that, gather the failing request's entry from `storage/logs/`, the
doctor's table and the Health page's checks before you ask for help: they are what anyone
diagnosing it will want first.
