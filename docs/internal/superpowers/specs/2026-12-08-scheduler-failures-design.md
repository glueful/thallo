# Scheduler failures on the Health page — design

## Intent

Today a failing scheduled task shows up only in the log and the cron run's exit code, so nobody
sees it. The Health page has one scheduler check, a heartbeat. It proves the minute tick runs, not
that any task works.

Staff who can see Health should learn:
- that a task is failing, and which one;
- the error;
- since when.

The warning should clear by itself once the task succeeds again.

## Goals

- Every task the scheduler runs reports its outcome, with no per-task wiring. That covers:
  - Thallo's 24 `config/schedule.php` tasks;
  - database-stored tasks, including ones registered from code (docs sync's
    `registerInDatabase()`);
  - tasks an install or package adds later.
- Health has a "Scheduled tasks" check that warns about each failing task. It names the task and
  gives the error, when the failing started, and when the task last failed and last succeeded.
- Utilities › Scheduled Tasks shows each task's last success and last failure.
- Existing installs get it on update. Their own copy of `config/schedule.php` needs no change.

## Non-goals

- Failures a task swallows itself. Docs sync and similar per-workspace loops log one workspace's
  failure and report success. Fixing those is per task, separately.
- Cron lines that run outside the scheduler (the guide's three Commerce entries).
- Queue failures, including "Run now". "Run now" queues the handler directly, so it never updates
  these outcomes (see "Scheduled Tasks page").
- Run history, notifications or emails.
- The second "Lock error:" `job_executions` row a failing database job gets today. That is a
  separate framework fix.

## Anti-goals

- A framework change shaped for Thallo. The framework is general-purpose, so the events, identity
  and inventory must make sense for any app on any database.
- A tick that fails because recording an outcome failed.
- A clean Health result when Thallo couldn't actually read the outcomes.

## Approaches

1. **Framework events (chosen).** The scheduler dispatches an event when each task run finishes,
   and Thallo listens and records it.
   - Covers every task, including on existing installs.
   - Needs a framework release, which the user cuts.
2. **Thallo wraps each task's handler** in `config/schedule.php`.
   - Needs no framework release.
   - But existing installs keep their own copy of the config and get nothing, and a task added
     without the wrapper is invisible.

The user chose 1.

## The framework part (glueful/framework, next minor)

### Task identity

Names aren't unique today:
- `register()` accepts duplicates.
- A non-persistent config task can share a name with a stored task, because
  `loadJobsFromDatabase()` runs before `loadCoreJobsFromConfig()`.

So each job the scheduler holds gets an `id` that is stable across processes:

- `db:{uuid}` for a stored task (its `scheduled_jobs` row).
- `mem:{name}` for an in-memory task whose name no earlier in-memory task has used.
- `mem:{name}#{n}` for the n-th in-memory task with that name (n ≥ 2), counted in registration
  order. This is stable for as long as the config order is.
- `register()` logs a warning when a name repeats.

`getJobs()` entries carry `id`, and `runJob($identifier)` accepts an `id` as well as a name. A name
that matches more than one job is refused, with an error listing the ids.

### Inventory

`JobScheduler::inventory(ApplicationContext): list<array{id, name, schedule, source}>` lists the
jobs a fresh `queue:scheduler run` would hold:
- enabled stored rows;
- config tasks that are enabled, complete, and have a handler class that exists;
- `source` is `database` or `config`, with the same ids as above.

The inventory is read-only. Constructing a `JobScheduler` is not, because it calls
`registerInDatabase()` for persistent config tasks, so a Health request must never construct one.
If the stored rows can't be read, `inventory()` throws rather than returning a partial list.

### One outcome per run

Every run path goes through one execution path, so each gets the same lock and the same outcome
boundary:
- due runs (`runDueJobs()`);
- forced runs (`queue:scheduler run --force` → `runAllJobs()`);
- single runs (`runJob()`).

Forced and single runs therefore take the job's lock too. A run that finds the lock held is
skipped and reported as "already running", as a due run is today.

That path covers acquiring the lock, running the job and releasing the lock. It dispatches exactly
one event, after all three finish:

- `ScheduledJobSucceeded(id, name, schedule, startedAt, finishedAt, durationMs)`
- `ScheduledJobFailed(id, name, schedule, startedAt, finishedAt, durationMs, phase, error,
  exceptionClass, releaseError)`

Times are `DateTimeImmutable` with microseconds. `phase` and `releaseError` work like this:

| What happened | Event | `phase` | `releaseError` |
|---|---|---|---|
| The lock couldn't be acquired (an error, not a conflict). The job did not run. | Failed | `acquire` | null |
| The job threw; the release succeeded or there was no lock | Failed | `run` | null |
| The job threw and the release threw too | Failed | `run` (the job's error) | the release message |
| The job succeeded and the release threw | Failed | `release` (the job ran) | null; `error` is the release message |
| The job succeeded and the release succeeded | Succeeded | — | — |
| Another process holds the lock | no event | — | — |

`LockManager::executeWithLock()` releases in `finally`, so an exception there can replace or chain
the job's own exception. The scheduler therefore records the phase itself, by flagging inside the
callback when the job started and how it ended. It never infers the phase from the exception.

### Dispatch rules

- Events go through the container's event dispatcher when one is bound. With none bound, nothing
  is dispatched.
- A listener that throws is caught and logged. It never changes the run's result, and never stops
  the tick or the other jobs.
- The existing log lines, `job_executions` writes and run results stay as they are.

### Single-task command

`queue:scheduler run --job=<name|id>` runs one job through `runJob()`. This is the supported way to
re-run a fixed task and clear its warning. It exits non-zero on failure, on an unknown job and on an
ambiguous name.

CHANGELOG entry under [Unreleased]. The version is decided when the user cuts the release; nothing
pins it beforehand.

## The Thallo part

Requires the framework release. The first Thallo task bumps the constraint to whichever version the
user publishes.

### Recording

`SchedulerOutcomeRecorder` listens to both events and keeps one row per task id. The row lives in a
new install-wide table, `thallo_scheduler_task_outcomes`, registered as unscoped wherever Thallo
lists its install-wide tables (as it does `thallo_system_flags`). It doesn't use `SystemChannel`,
which only offers a cached get and put with no atomic update.

Columns:

| Column | What it holds |
|---|---|
| `job_id` | Primary key |
| `name` | The task's name |
| `source` | `config` or `database` |
| `last_success_us` | Last success, as integer microseconds since the epoch, so it works on any database |
| `last_failure_us` | Last failure, same format |
| `last_error` | Whitespace collapsed, cut to 500 characters |
| `last_exception_class` | The failure's exception class |
| `last_failure_phase` | `acquire`, `run` or `release` |
| `last_release_error` | The release error, if there was one |
| `streak` | The current failure streak (below) |
| `updated_at` | When the row last changed |

**Ordering.** Outcomes are ordered by `finishedAt`, never by when they're written. The stored
state is the same whatever order two completions arrive in:
- `last_success_us` and `last_failure_us` are each the latest of their kind. `last_error` and the
  other failure fields belong to that latest failure.
- `streak` is the finish times of failures later than `last_success_us`, oldest first, keeping at
  most 100. Its length is `failures_in_a_row`, shown as "100+" at the cap. Its first entry is
  `first_failure_us`, the start of the current failure.
- A success drops every streak entry at or before its own time. A failure older than
  `last_success_us` changes only `last_failure_us`, and only if it is newer.

**Latest outcome.** This is explicit, not a comparison of two columns at read time. A task is
failing when its streak is non-empty. That is, its latest failure is strictly later than its latest
success. A success and a failure with the same `finishedAt` resolve to failing, so the warning
stays until a strictly later success.

**Serialization.** Each update is one transaction:
- insert the row if it is missing, ignoring a conflict;
- re-read it locked (`FOR UPDATE` where the driver has it; SQLite serializes writers);
- apply the event;
- write it back.

Two processes finishing the same task concurrently both land, in either order.

A recording that fails is logged and swallowed. The run's result is untouched.

### Health

A new check, `scheduled_tasks`, sits beside the heartbeat check. It reads `JobScheduler::inventory()`
and the outcome rows. Only rows whose `job_id` is in the inventory count; a record for a removed or
disabled task is ignored.

The check reports one of three states:

- **OK.** "No recorded scheduled-task failures."
- **Warning.** One issue per failing task, oldest `first_failure_us` first:
  - The issue reads "{label} has failed {n} times in a row since {first} (last {when}):
    {error}".
    - "{n} times" reads "once" for 1 and "100+ times" at the cap.
    - It ends with "Never succeeded." or "Last succeeded {when}."
  - It adds "The run finished, but its lock could not be released." for phase `release`, and
    "The task did not run: its lock could not be acquired." for phase `acquire`.
  - `{label}` is the name, plus "(stored task)" for `db:` ids and "(#n)" for duplicated names.
- **Unavailable.** Status `unknown`, message "Scheduled task outcomes are unavailable." and the
  reason as an issue. This applies when the inventory or the outcome table can't be read. It is
  never reported as OK.

Status is a warning at most; the overall status follows as it does for the heartbeat.

### Scheduled Tasks page

Each config-task row gains Last success and Last failure. While a task is failing, its error shows
under them.

- The data comes from `GET /scheduled-tasks`, which now also returns each row's `id`, `last_success_at`,
  `last_failure_at`, `failing` and `last_error`. The OpenAPI doc is regenerated for it.
- The page keeps listing only `config/schedule.php` tasks. Stored tasks get no rows; Health names
  them with their error.
- The "Run now" button and its result say it queues the task in the background and does not update
  Last success or Last failure or clear a Health warning. To re-run a fixed task and clear its
  warning, use `php glueful queue:scheduler run --job=<name>`. The page shows that command, with a
  copy button, beside a failing task.

### Who sees it

As today, `system.access` (install-wide staff). Error text can include paths or hostnames, so it is
shown only there.

### Docs

- `docs/operations/03-scheduler-and-queues.md` gains a "See a failing task" section. It covers:
  - the Health check;
  - the page columns;
  - re-running with `--job`;
  - that "Run now" doesn't clear the warning.
- The troubleshooting page points to it.
- A CHANGELOG bullet goes in with the change.

## Testing

**Framework** (unit tests on `JobScheduler`):
- Identity:
  - duplicate in-memory names get `#2`;
  - a config task and a stored task sharing a name get distinct ids;
  - `runJob()` refuses an ambiguous name and accepts an id.
- Inventory is read-only: no `scheduled_jobs` writes, and it throws when the table can't be read.
- One event per run, on each of `runDueJobs()` (with and without a lock manager), `runAllJobs()`
  and `runJob()`:
  - success;
  - task failure;
  - acquire failure;
  - release failure after success;
  - task failure followed by release failure.
- Each case gets the right event, phase, error and `releaseError`.
- A lock conflict fires nothing.
- A throwing listener leaves the results and the other jobs alone.
- With no dispatcher bound, runs still work.
- `--job` exit codes.

**Thallo integration:**
- A real tick with one throwing task and one succeeding task records both. Health shows the
  failing one, and a later success clears it.
- Ordering:
  - out-of-order arrival (a newer success, then an older failure) leaves the task OK;
  - a success and a failure with the same `finishedAt` read as failing;
  - a mid-streak success drops only the earlier failures.
- Two processes record the same task concurrently and both outcomes land. This uses forked PHP
  processes against the test database.
- A removed task's record is ignored.
- A same-named config task and stored task are tracked separately.
- The inventory or outcome table being unreadable gives `unknown`, not OK.
- A failing recorder write never fails the tick.

**Admin specs:**
- The Health check's issues render like any other check.
- Scheduled Tasks shows the two columns, the error only while failing, the `--job` command beside a
  failing task, and the Run now wording.

## Left to the builder

- The exact relative-time copy (reuse the heartbeat's "X ago").
- Where the listener is registered (the provider that registers Thallo's other framework
  listeners).
- The column layout.
- The migration's exact column types, within the semantics above.

## Calls made in this design (not raised with the user)

- Latest outcome per task plus a bounded failure streak of 100. No history.
- A dedicated install-wide table rather than system flags, for atomic per-task updates.
- Task ids: `db:{uuid}`, `mem:{name}`, `mem:{name}#n`. Stored tasks are labelled "(stored task)" on
  Health.
- A same-time success and failure resolve to failing.
- Forced and single runs take the job's lock.
- A lock acquire or release error counts as a failure, with its phase named.
- Health's status is a warning at most, or `unknown` when it can't read.
- The 500-character error cut and whitespace collapse.
- Stored tasks stay off the Scheduled Tasks page.
- `--job` is the recovery command; "Run now" is explained, not changed.
