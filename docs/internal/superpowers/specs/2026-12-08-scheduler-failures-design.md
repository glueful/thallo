# Scheduler failures on the Health page — design

## Intent

A scheduled task that fails today is written only to the log and to the cron run's exit code, and
nobody sees it. The Health page's only scheduler check is a heartbeat. It proves the minute tick
runs, but not that any task works.

Staff who can see Health should learn:
- that a task is failing, and which one;
- the error;
- when it last failed and when it last succeeded.

The warning should clear by itself once the task succeeds again.

## Goals

- Every task the scheduler runs reports its outcome, with no wiring per task. That covers:
  - Thallo's `config/schedule.php` tasks;
  - database-stored tasks, including ones registered from code (docs sync's
    `registerInDatabase()`);
  - tasks an install or package adds later.
- Health shows a "Scheduled tasks" check. It warns for each failing task, giving its error and when
  it last failed and last succeeded.
- Utilities › Scheduled Tasks shows each task's last success and last failure.
- Existing installs get it on update. Their own copy of `config/schedule.php` needs no change.

## Non-goals

- Failure counts and "failing since". This release keeps the latest success and the latest failure
  per task, not a run history.
- Failures a task swallows itself. Docs sync and similar per-workspace loops log one workspace's
  failure and report success. Fixing those is per task, separately.
- Cron lines run outside the scheduler (the guide's three Commerce entries).
- Queue failures, including "Run now". It queues the handler directly, so it never updates these
  outcomes (see "Scheduled Tasks page").
- Notifications or emails.

(The second "Lock error:" `job_executions` row a failing database task used to get was first left
as a separate fix; at the user's request it is removed in this framework release, so "Lock error"
now means the lock itself failed.)

## Anti-goals

- A framework change shaped for Thallo. The framework is general-purpose. Its events, identity,
  inventory and command must serve any app on any database, and existing apps must keep working
  (see "Compatibility").
- A tick that fails because recording an outcome failed.
- A clean Health result when the outcomes could not actually be read.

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
- An in-memory config task can share a name with a stored task.

Every task the scheduler holds gets an `id` in one of two namespaces. The prefix keeps the two
apart, and no ID is derived from position or order.

- **Stored tasks** (a `scheduled_jobs` row) are `db:{name}`.
  - `registerInDatabase()` already keeps one row per name, so the name is unique among stored
    tasks.
  - The ID is known before the row exists, so a persistent config task has its ID from the start.
- **In-memory tasks** are `mem:{key}`. The key is the task's explicit `id` when one is given, and
  its name otherwise.
  - An explicit ID can be given as `register(..., id: 'x')`, or as `'id' => 'x'` on a config
    entry.
- **Ambiguous keys.** When two in-memory tasks resolve to the same key, both still register and run
  exactly as today. Both are marked `ambiguous` and a warning is logged naming them.
  - An ambiguous task has no usable ID.
  - Its events carry `ambiguous: true`. A recorder must not attribute those outcomes to a single
    task.
  - The fix for the app is to give each one an explicit `id`.

### Inventory: one resolver for running and listing

Today `loadJobsFromDatabase()` and `loadCoreJobsFromConfig()` interleave reads with
`registerInDatabase()` writes. Their order decides what runs: a persistent config entry replaces any
in-memory task of the same name.

That resolution moves into one pure resolver. It takes the stored rows and the config entries,
writes nothing, and returns the resolved task list (`id`, `name`, `schedule`, `source`,
`ambiguous`, plus what execution needs).

- Constructing a `JobScheduler` runs the resolver, then performs the registration writes it calls
  for.
- `JobScheduler::inventory(ApplicationContext)` runs the same resolver with no writes.

Parity therefore holds by construction. The rules for a config entry:

| Config entry | Stored row | Resolved task |
|---|---|---|
| `enabled => false`, missing fields, or the handler class is missing | — | Skipped, as today. A persistent entry also leaves its existing row alone. |
| Persistent | Exists, enabled | `db:{name}`, enabled |
| Persistent | Exists, disabled | Excluded. The row's disabled state wins, as `registerInDatabase()` keeps `is_enabled` today. |
| Persistent | None yet | `db:{name}`, enabled. Execution would insert it enabled; inventory reports it without inserting. |
| In-memory | — | `mem:{key}`. A persistent entry with the same name replaces it, as today. |
| — | Enabled row with no config entry | `db:{name}` (tasks registered from code) |

If the stored rows can't be read, `inventory()` throws rather than returning a partial list.

### One outcome per run

Due runs (`runDueJobs()`), forced runs (`--force` → `runAllJobs()`) and single runs (`runJob()`)
all go through one execution path. It acquires the task's lock, runs the task, and releases the
lock.

- Forced and single runs therefore take the lock too.
- A run that finds the lock held is skipped and reported as "already running", as a due run is
  today.

The path dispatches exactly one event, after the release:

- `ScheduledJobSucceeded(id, name, schedule, ambiguous, startedAt, finishedAt, durationMs)`
- `ScheduledJobFailed(id, name, schedule, ambiguous, startedAt, finishedAt, durationMs, phase,
  error, exceptionClass, releaseError)`

Times are `DateTimeImmutable` with microseconds.

| What happened | Event | `phase` | `releaseError` |
|---|---|---|---|
| The lock couldn't be acquired (an error, not a conflict). The task did not run. | Failed | `acquire` | null |
| The task threw. The release succeeded, or there was no lock. | Failed | `run` | null |
| The task threw, and the release threw too | Failed | `run` (the task's error) | the release message |
| The task succeeded, but the release threw. The task did run. | Failed | `release` | null (`error` holds the release message) |
| The task succeeded and the release succeeded | Succeeded | — | — |
| Another process holds the lock | none | — | — |

`executeWithLock()` releases in `finally`, so an exception thrown there can replace or chain the
task's own. The scheduler therefore records the phase itself, by setting flags inside the callback.
It never infers the phase from the exception.

Dispatch goes through the container's event dispatcher when one is bound; with none bound, nothing
is dispatched. A listener that throws is caught and logged. It never changes a run's result, and
never stops the tick or the other tasks. The existing log lines, `job_executions` writes and run
results stay as they are.

### Single-task command

`queue:scheduler run --job=<id>` runs one task by its ID, through the shared path. It exits
non-zero when:
- the task fails;
- the ID is unknown;
- the ID belongs to an ambiguous task. The error names the tasks and asks for explicit IDs.

### Compatibility (CHANGELOG)

- **New, additive:**
  - the events;
  - `id` on `getJobs()` entries;
  - the optional `id` on `register()` and on config entries;
  - `inventory()`;
  - `--job`.
- **Changed:**
  - **Forced runs and `runJob()` take the task's lock.** A forced run skips a task that is
    already running instead of running it twice.
  - **A repeated in-memory key logs a warning.**
- **Unchanged:**
  - `runJob($identifier)` still runs the first task matching a name or uuid. It also accepts an
    ID.
  - Duplicate names still register and run.

The entry goes under [Unreleased]. The version is decided when the user cuts the release; nothing
pins it beforehand.

## The Thallo part

The first Thallo task bumps the framework constraint to whichever release the user publishes.

### Recording

`SchedulerOutcomeRecorder` listens to both events and keeps one row per task ID. The rows live in a
new install-wide table, `thallo_scheduler_task_outcomes`. It is registered as unscoped wherever
Thallo lists its install-wide tables, as `thallo_system_flags` is. Events marked `ambiguous` aren't
recorded.

| Column | Holds |
|---|---|
| `job_id` | The task's ID (primary key) |
| `name` | The task's name |
| `source` | `config` or `database` |
| `last_success_us` | The latest success's finish time, in integer microseconds since the epoch, so it works on any database |
| `last_failure_us` | The latest failure's finish time, same format |
| `last_error` | The latest failure's error, whitespace collapsed and cut to 500 characters |
| `last_exception_class` | The latest failure's exception class |
| `last_failure_phase` | `acquire`, `run` or `release` |
| `last_release_error` | The latest failure's release error, if any |
| `failing` | The stored verdict |
| `updated_at` | When the row last changed |

**Ordering.** Outcomes are ordered by `finishedAt`, never by the order they arrive in, so the
stored state is the same whichever completion lands first.
- A success replaces `last_success_us` only if it is later.
- A failure replaces `last_failure_us` and its details only if it is later. An equal time keeps
  whatever is stored.
- `failing` is then recomputed from the two times. It is true when a failure exists and
  `last_failure_us` is at or after `last_success_us`. So a failure and a success with the same
  finish time read as failing, and only a strictly later success clears it.

**Serialization.** Each update is one transaction:
1. Insert the row if it's missing, ignoring a conflict.
2. Re-read the row locked (`FOR UPDATE` where the driver has it; SQLite serializes writers).
3. Apply the event.
4. Write the row back.

A recording that fails is logged and swallowed. The run's result is untouched.

### Health

A new check, `scheduled_tasks`, sits beside the heartbeat check. It reads `JobScheduler::inventory()`
and the outcome rows. Only rows whose `job_id` is a non-ambiguous inventory ID count. A record for
a task that has been removed or disabled is ignored.

- **OK:** "No recorded scheduled-task failures."
- **Warning:** one issue per failing task, the most recent failure first. Each issue reads:
  - "{label} failed {when}: {error}"
  - then " Last succeeded {when}." or " It has never succeeded."
  - plus, for phase `release`: " The task ran, but its lock could not be released."
  - or, for phase `acquire`: " The task did not run: its lock could not be acquired."
  - `{label}` is the name, with " (stored task)" added for `db:` IDs.
- **Ambiguous tasks:** each one is a warning issue. "{n} scheduled tasks share the name
  {name}, so their failures can't be tracked. Give each an `id` in config/schedule.php."
- **Unknown:** status `unknown` when the inventory or the outcome table can't be read. The message
  is "Scheduled task outcomes are unavailable.", with the reason as an issue.

`HealthAdminController::overallStatus()` changes so that an `unknown` check counts as at least a
warning overall. Today anything other than error or warning reads OK.
- This also covers any existing check that `shapeCheck()` marks `unknown`, which is right: nothing
  unread is reported as healthy.
- Framework statuses such as `healthy` or `ok` stay OK.

### Scheduled Tasks page

Each config-task row gains Last success and Last failure. While the task is failing, its error shows
under them.

- **The data** comes from `GET /scheduled-tasks`. Each row now also returns `id`, `last_success_at`,
  `last_failure_at`, `failing`, `last_error` and `rerun_command`. The OpenAPI doc is updated to
  match.
- **`rerun_command`** is built on the server, for example `php glueful queue:scheduler run --job='mem:backup'`.
  - The ID is shell-quoted with `escapeshellarg()`.
  - It is null for an ambiguous task.
  - The page shows it, with a copy button, beside a failing task.
- **Stored tasks** get no rows. Health names them, with their errors.
- **"Run now"** and its result message say that it queues the task in the background. They also say
  it doesn't update Last success or Last failure, and doesn't clear a Health warning. To clear one,
  re-run the task with the command shown.

### Who sees it

As today, `system.access` (install-wide staff). Error text can include paths or hostnames, and is
shown only there.

### Docs

`docs/operations/03-scheduler-and-queues.md` gains a "See a failing task" section covering:
- the Health check;
- the page's columns;
- re-running a task with `--job=<id>`;
- that "Run now" doesn't clear the warning;
- giving tasks with duplicate names an `id`.

The troubleshooting page points to it. A CHANGELOG bullet goes in with the change.

## Testing

### Framework (unit tests on `JobScheduler`)

- **Identity:**
  - the `db:` and `mem:` namespaces never collide, even for the same literal name;
  - an explicit `id` is used;
  - removing one of two explicitly IDed duplicates leaves the other's ID unchanged;
  - two tasks resolving to the same key are both run and both marked `ambiguous`.
- **Resolver parity:**
  - for each row of the inventory table above, `inventory()` and a constructed scheduler's
    `getJobs()` resolve to the same IDs and enabled set;
  - `inventory()` performs no writes (statement capture on the connection);
  - `inventory()` throws when the stored rows can't be read.
- **One event per run,** on each of:
  - due runs, with and without a lock manager;
  - forced runs;
  - single runs.

  For each, these cases give the right event, phase, error and `releaseError`:
  - the task succeeds;
  - the task fails;
  - the lock can't be acquired;
  - the release fails after a success;
  - the task fails and the release fails too.

  A lock conflict fires nothing.
- **Dispatch:**
  - a throwing listener leaves results and other tasks alone;
  - with no dispatcher bound, runs still work.
- **`--job` exit codes:**
  - success;
  - a failing task;
  - an unknown ID;
  - an ambiguous task.

### Thallo integration

- **A real tick:**
  - with one task that throws and one that succeeds, both are recorded;
  - Health shows the failing one;
  - a later success clears it.
- **Ordering:**
  - an older failure arriving after a newer success leaves the task OK;
  - an older success arriving after a newer failure leaves it failing;
  - an equal-time failure and success read as failing, in both arrival orders.
- **Concurrency:** two processes record the same task concurrently, using forked PHP processes
  against the test database, and both outcomes land.
- **Inventory:**
  - a removed task's record is ignored;
  - a disabled stored task's record is ignored;
  - a same-named config task and stored task are tracked separately;
  - ambiguous tasks show the duplicate-name issue and nothing is recorded for them.
- **Unreadable data:** when the inventory or the outcome table can't be read, the check is
  `unknown` and the overall status is a warning.
- **Recorder failure:** a failing recorder write never fails the tick.
- **`rerun_command` quoting:** an ID containing a space or a quote is quoted correctly.

### Admin specs

- The Health check's issues render.
- Scheduled Tasks shows:
  - the two columns;
  - the error only while the task is failing;
  - the rerun command beside a failing task;
  - the "Run now" wording.

## Left to the builder

- The exact relative-time copy (reuse the heartbeat's "X ago").
- Where the listener is registered (the provider that registers Thallo's other framework
  listeners).
- The column layout.
- The migration's column types, within the semantics above.

## Calls made in this design (not raised with the user)

- Latest success and failure only, with a stored verdict. A failure and a success at the same time
  read as failing.
- A dedicated install-wide table, not system flags.
- IDs are `db:{name}` and `mem:{id or name}`. Duplicates without an explicit ID are flagged as
  ambiguous rather than rejected, so existing apps keep running.
- `runJob()` keeps its first-match-by-name behaviour. Only `--job` is strict.
- Forced and single runs take the task's lock.
- A lock acquire or release error counts as a failure, and names its phase.
- An `unknown` Health check raises the overall status to at least a warning.
- The 500-character error cut and the whitespace collapse.
- Stored tasks stay off the Scheduled Tasks page. Health labels them "(stored task)".
