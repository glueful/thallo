# Handover: blocks and starter pages in a theme

For whoever builds the next tasks, human or AI model. It assumes the same checkout on the same computer.

**Division of work:** you build Tasks 7, 8 and 9 (checkpoint 1B), one at a time. Claude reviews each one. The owner
passes messages between you. Who builds Task 10 and later is decided after 1B: stop after Task 9.

## Read first, in this order

`W` is `.superpowers/sdd/2026-12-14-theme-blocks-and-pages-plan/` (ignored by git, on this computer only).

1. `W/constraints.md`: rules that bind every change. They win over your own habits.
2. `W/task-7-brief.md` (then 8, then 9): your requirements, with exact names, signatures and tests.
3. `docs/internal/plans/2026-12-14-theme-blocks-and-pages-plan.md`: its goal, "Global Constraints" and "Review Focus".
4. `docs/internal/superpowers/specs/2026-12-14-theme-blocks-and-pages-design.md`: why. It wins over the plan.
5. `docs/internal/palette-lock-order.md`: before you write to any content table.
6. `W/progress.md`: the work log, with every decision and its reason. Search it for `Ruling`.

## Where the work stands

- Tasks 1 to 6 (checkpoint 1A) are built, reviewed and committed on the local branch `dev`. Nothing is pushed.
- 1A: when a change of theme would hide blocks that visitors see, the owner gets the complete list and confirms it
  first, and nobody can publish in between. The reports are `W/task-N-report.md` and `W/fix-1a-report.md`.
- 1B: the block and page files of a theme, and the check of them. Nothing goes live in 1B; that is 1C.

The brief of Task 9 and the plan ask for a whole test run at checkpoint 1B. The owner has changed that: run only the
affected groups at 1B. The whole run comes after 1C.

## The owner's rules

- **Never push, tag, split or publish**, in any repository. The work ends at the local commit on `dev`.
- **No AI names in commits:** no `Co-Authored-By`, no "Generated with".
- Never open, print or copy `.env`. Never stop MAMP or a program that you did not start. Leave `themes/fixcpreview` and
  `stash@{0}` alone. Never edit `vendor/` or `../framework`: the framework serves any application, not only Thallo.
- **No site that works today may behave worse.** When in doubt, this rule decides.
- A failing test comes first, and you see it fail for the right reason.
- A change that users notice gets its bullet under `## [Unreleased]` in `CHANGELOG.md`, in the same commit, in plain
  words and without links to files of the repository.
- Read `git diff` of each file just before you commit it. The owner has files open in an editor, and a save there can
  overwrite yours. Add files by name, never `git add .`.
- Messages and documentation are written in plain words for somebody who runs a site.
- If something is unclear or cannot work as described, stop and ask the owner. Do not guess.

## Running tests

```bash
export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH
ps ax | grep "[p]hp vendor/bin/phpunit" && echo BUSY   # before every run: never two at once, they share one database
vendor/bin/phpunit tests/Integration/ThemeBlocks
vendor/bin/phpunit tests/Unit                     # about 4 minutes
vendor/bin/phpcs; echo "exit $?"                  # warnings fail CI too
php scripts/check-pack-boundaries.php
composer test:reset-db && composer test:migrate   # when the database is in an odd state
cd admin && pnpm type-check && pnpm lint && pnpm fmt:check && pnpm vitest run
```

- **Judge by the exit code**, and do not pipe a command whose exit code you need.
- Two runs at once give dozens of false failures. It has happened four times, each time because a tool moved a slow
  command to the background, where it went on. Reset the database and run again, alone.
- If `composer` asks for PHP 8.5, use `W/test-run/bin/composer`.
- `W/test-run/gate.sh` runs named groups and keeps their logs in `W/test-run/logs`: `gate.sh reset unit N O`. The
  letters are the CI shards. `W/test-run/full.sh` is the whole run, about 45 minutes; not needed for 1B.
- A new folder directly under `tests/Integration` has to be in one `INTEGRATION_SHARD_*` list of
  `.github/workflows/ci.yml`. Keep each shard below 3 minutes here: CI is up to four times slower.
- `composer docs:openapi` needs `CACHE_DRIVER=array`; without it, it fails and still exits 0. Put only the changed
  operations into `docs/openapi.json`, by hand.
- Browser tests run in `admin/e2e` with `pnpm test <spec>`, on fixtures that are rebuilt with
  `CACHE_DRIVER=array DB_PGSQL_DATABASE=app_test APP_ENV=testing php scripts/build-builder-proof-fixtures`.

## One task, from start to end

1. The working tree must be clean. Note the commit you start from: `git rev-parse HEAD`.
2. Build the task as its brief says, and commit with the message the brief gives.
3. Run the folders the brief names, `tests/Unit`, phpcs and the pack boundaries; and the admin's checks if you changed
   anything there.
4. Write `W/task-N-report.md`: the start and end commit; what you built; for each test, how it failed first and that it
   passes; every command with its result; where you left the brief and why; what worries you. Say plainly what you did
   not do or could not check.
5. Add one line to `W/progress.md`: `Task N: built (commits A..B), waiting for review`. Every decision that the brief
   does not cover gets its own line: `Ruling: what, why, what it costs if it is wrong`.
6. Leave nothing running, and stop. The owner asks Claude: "review Task N".
7. Claude writes `W/task-N-review.md`. Fix everything under Critical and Important in new commits, add to your report
   what you did for each, and stop again. If you think a finding is wrong, say why in the report instead of leaving it out.
8. Start the next task only when the review says **Approved**.

Only one of you works in this folder at a time.

## For Claude, as the reviewer

- Follow `W/reviewer.md`. Review the range from the report, not only the last commit. The report is a claim: check it
  against the code, and run the tests that matter again, alone.
- Write the findings to `W/task-N-review.md`. Do not fix the code yourself.
- After Task 9, review the whole of 1B: `B..HEAD`, where B is the commit before Task 7.

## What to watch in 1B

- **Task 7** is the risky one. It touches how every page is drawn and cached. Where no block has a default, the cache
  keys, the ETags and the number of queries must be exactly those of today: take the literal values before you change
  anything.
- **Task 8** reads files from strangers: limits come before parsing, and one bad file never takes the others with it.
- **Task 9** must leave a live theme live, whatever is wrong with its new files.

## The first message to the other model

> Read docs/internal/2026-12-14-theme-blocks-handover.md in this repository and every file it names under "Read first".
> Then build Task 7 only, as "One task, from start to end" describes. Commit locally, never push, and put no AI names in
> commits. When the report is written, stop and tell me what you built, the test results, and anything that you left out or are
> unsure about.
