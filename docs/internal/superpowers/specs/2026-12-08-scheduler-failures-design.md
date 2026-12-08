# Scheduler failures on the Health page — design

## Intent

A scheduled task that fails today is written to the log and to the cron run's exit code, and
nobody sees it. The Health page's only scheduler check is a heartbeat: it proves the minute tick
runs, not that any task works. Staff who can see Health should learn that a task is failing,
which one, the error, and since when — and see it clear by itself once the task succeeds again.

## Goals

- Every scheduled task the scheduler runs reports its outcome: Thallo's 24 `config/schedule.php`
  tasks, the database-stored ones (docs sync), and any an install or package adds later, with no
  per-task wiring.
- Health shows a "Scheduled tasks" check: OK when nothing is failing, a warning naming each failing
  task with its error and when it last failed and last succeeded.
- Scheduled Tasks (Utilities) shows each task's last success and last failure.
- Existing installs get it on update; their own copy of `config/schedule.php` needs no change.

## Non-goals

- Failures a task swallows itself (docs sync and similar per-workspace loops log one workspace's
  failure and report success). Fixing those is per task, separately.
- Cron lines run outside the scheduler (the guide's three Commerce entries).
- Queue failed jobs, including tasks started with "Run now", which run on the queue.
- Run history, notifications or emails.

## Anti-goals

- A framework change shaped for Thallo. The framework is general-purpose: the events must make
  sense for any app on any database.
- A tick that fails because recording an outcome failed.

## Approaches

1. **Framework events (chosen).** The scheduler dispatches an event when each task succeeds or
   fails; Thallo listens and keeps the latest outcome per task. Covers every task, including
   existing installs. Needs a framework release, which the user cuts.
2. **Thallo wraps each task's handler** in `config/schedule.php`. No framework release, but
   existing installs keep their own copy of the config and get nothing, and a task added without
   the wrapper is invisible.

The user chose 1.

## The framework part (glueful/framework, next minor)

`Glueful\Events\Scheduler\ScheduledJobSucceeded` and `ScheduledJobFailed`, both extending
`BaseEvent`, dispatched by `JobScheduler` for each job it runs, on every run path: due jobs
(`runDueJobs()` → `runJobWithLock()` → `executeJob()`), forced runs (`queue:scheduler run --force`
→ `runAllJobs()`) and single runs (`runJob($name)`). A forced run is how an operator checks a fix,
so its success must clear the failure.

- `ScheduledJobSucceeded(string $name, string $schedule, float $durationMs)`
- `ScheduledJobFailed(string $name, string $schedule, float $durationMs, string $error,
  string $exceptionClass)`

Rules:
- Both in-memory and database jobs fire them; `$name` is the job's name as listed by
  `queue:scheduler list`.
- Exactly one event per run. Today a job that throws inside the lock is caught twice — by
  `executeJob()` and again by `runJobWithLock()`'s `catch (\Throwable)`, because the lock manager
  passes the job's exception through. The job's own outcome fires from `executeJob()`; the lock
  path fires `ScheduledJobFailed` only for an error the job did not raise (the lock manager failing,
  e.g. its store unreachable — the task did not run, so it is failing).
- A job skipped because another process holds its lock fires neither (it did not run).
- Dispatch goes through the container's event dispatcher when one is bound; with none bound, nothing
  is dispatched. A listener that throws is caught and logged; it never changes the job's result or
  stops the tick.
- The existing log lines, `job_executions` writes and `runDueJobs()` result stay as they are —
  including the second "Lock error:" `job_executions` row a failing database job gets today.
  Fixing that is a separate framework change.
- CHANGELOG under [Unreleased]; the release, tag and push are the user's.

## The Thallo part

Requires the framework release (composer bump in the first Thallo task).

**Recording.** A listener, `SchedulerOutcomeRecorder`, keeps one install-wide record per task in
the system flags store (`SystemChannel`, key prefix `scheduler.` already listed as install-wide in
`SystemKeys`): key `scheduler.task.{name}`, value
`{last_success_at, last_failure_at, last_error, failures_in_a_row}`. Success sets
`last_success_at` and resets `failures_in_a_row` to 0; failure sets `last_failure_at`,
`last_error` and adds 1. `last_error` is the exception message with whitespace collapsed, cut to
500 characters. A write that fails is logged and swallowed.

**A task is failing** when its `last_failure_at` is later than its `last_success_at` (or it has
never succeeded).

**Health.** A new check, `scheduled_tasks`, beside the heartbeat check:
- OK: "All scheduled tasks are succeeding." (or "No scheduled task has run yet." before any).
- Warning, one issue per failing task, oldest failure first:
  "{name} has failed {n} times in a row (last {when}): {error}" — with "once" for 1, and
  "never succeeded" or "last succeeded {when}" after it.
- Only tasks the scheduler would run now count (listed in config and enabled, or enabled in the
  database); a record for a task since removed or disabled is ignored.
- A warning, never an error: the overall status follows as it does for the heartbeat.

**Scheduled Tasks page.** Each row gains Last success and Last failure (time, and the error under
it while the task is failing), from the same records via `GET /scheduled-tasks`. The page keeps
listing only the `config/schedule.php` tasks; database-stored tasks (docs sync) get no rows. Health
names them with their error, which is enough to act on.

**Who sees it.** As today: `system.access` (install-wide staff). Error text can include paths or
hostnames; it is shown only there.

**Docs.** `docs/operations/03-scheduler-and-queues.md` gains "See a failing task"; the troubleshooting
page points to it. CHANGELOG bullet with the change.

## Testing

- Framework: unit tests on `JobScheduler` — success and failure fire the right event with the
  job's name, through `runDueJobs()` with and without a lock manager, `runAllJobs()` and `runJob()`;
  a job failing inside the lock fires exactly one `ScheduledJobFailed`; a lock-manager error fires
  one; a lock conflict fires nothing; a throwing listener leaves the result and the other
  jobs untouched; no dispatcher bound works.
- Thallo integration: a real tick (`queue:scheduler run` path, `runDueJobs`) with one task that
  throws and one that succeeds records both; Health shows the failing one; a later success clears
  it; a removed task's record is ignored; a failing flag write never fails the tick.
- Admin specs: the Health check renders issues like any other check (existing list); Scheduled
  Tasks shows the two columns and the error only while failing.

## Left to the builder

Exact copy of relative times (reuse the heartbeat's "X ago" wording), the listener's registration
point (the provider that registers Thallo's other framework listeners), and the column layout.

## Calls made in this design (not raised with the user)

- Latest outcome per task, no history; stored in system flags rather than a new table.
- Warning, not error, on Health.
- The 500-character error cut and whitespace collapse.
- Scheduled Tasks columns included, as the natural home of per-task detail; database-stored
  tasks stay off that page.
- Forced and single runs report outcomes too, so a forced run after a fix clears the warning.
- A lock-manager failure counts as the task failing; the job's own failure fires once, not twice.
- The duplicate "Lock error:" `job_executions` row is left alone (existing behaviour).
