# Scheduler Failures on the Health Page — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Staff with `system.access` can see which scheduled task is failing, with its error and when
it last failed and last succeeded. The warning clears once the task succeeds again.

**Architecture:**

The framework gains three things:
- stable task IDs;
- a read-only resolver, shared by running the scheduler and by listing what it would run;
- one execution path that dispatches exactly one `ScheduledJobSucceeded` or `ScheduledJobFailed`
  event per run, plus a strict `--job=<id>` command.

After the user cuts that release, Thallo builds on it:
- it records the latest outcome per task ID in an install-wide table, ordered by finish time and
  serialized per row;
- it adds a Health check;
- it adds columns and a re-run command to the Scheduled Tasks page.

**Tech Stack:** PHP 8.4, Glueful framework (PHPUnit 10, phpstan, phpcs), Thallo (PHPUnit integration
against Postgres), Vue 3 + Nuxt UI admin (vitest, vue-tsc).

**Spec:** `docs/internal/superpowers/specs/2026-12-08-scheduler-failures-design.md`

## Global Constraints

- The framework is general-purpose. Nothing in `../framework` names Thallo.
- Existing apps keep working:
  - `runJob($identifier)` keeps running the first task matching a name or uuid;
  - duplicate names still register and run;
  - existing log lines, `job_executions` writes and run results are unchanged.
- **Task IDs:**
  - a stored task is `db:{name}`;
  - an in-memory task is `mem:{key}`, where the key is the explicit `id` or else the name;
  - no ID ever comes from position or order.
- **One event per run,** dispatched after the lock is released. The phases are `acquire`, `run` and
  `release`. A lock conflict fires nothing.
- **Outcomes are ordered by `finishedAt`:**
  - the verdict is failing when a failure exists and `last_failure_us >= last_success_us`;
  - an equal-time failure keeps the failure details already stored. The verdict doesn't depend on
    arrival order; the details deliberately do.
- **Error text:** whitespace collapsed, cut to 500 characters.
- **Health copy, verbatim:**
  - "No recorded scheduled-task failures."
  - "Scheduled task outcomes are unavailable."
  - "{label} failed {when}: {error}"
  - " Last succeeded {when}." / " It has never succeeded."
  - " The task ran, but its lock could not be released."
  - " The task did not run: its lock could not be acquired."
  - "{n} scheduled tasks share the id {id} ({names}), so their failures can't be tracked. Give each a unique `id` in config/schedule.php." (grouped by resolved ID; refines the spec's name-based wording)
  - The label suffix " (stored task)".
- An `unknown` check makes the overall Health status at least `warning`.
- **Release gate:** no Thallo task starts until the user has published the framework release.
  Thallo requires the version they publish; nothing pins a number beforehand.
- **Thallo environment:**
  - `export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH` before any PHP command;
  - composer through `$S/bin/composer`;
  - git through `/Library/Developer/CommandLineTools/usr/bin/git`.
- **Gates:**
  - never run concurrently, and suites run attached;
  - judge phpcs by its exit code;
  - the admin gate is `pnpm type-check`;
  - `npx oxfmt` only on touched admin files;
  - after integration tests, run `$S/bin/composer test:reset-db && $S/bin/composer test:migrate`.
- **Commits and changelog:**
  - a CHANGELOG bullet goes under [Unreleased] in the same commit as its change, in each repo;
  - no Co-Authored-By or AI trailers;
  - never push or tag in either repo.

## Review Focus

1. **An install with the database store turned off** (`schedule.database_store` false, so no
   `scheduled_jobs` table). Inventory must skip stored rows exactly as execution does, not throw
   and leave Health permanently `unknown`. Test in Task F1.
2. **A config task whose ID contains a space, quote or `$`.** The re-run command must still paste
   into a shell and run that task. Test in Task T3.
3. **The recorder running in the scheduler's process,** with no tenant context and the
   database briefly unreachable. The tick still exits as it would have, and the table is never
   tenant-scoped. Test in Task T1.
4. **A task renamed in `config/schedule.php`.** The old ID's record is ignored, and the new ID
   starts clean rather than inheriting a failure. Test in Task T2.
5. **A forced run (`--force`) while the cron tick holds a task's lock.** That task is reported
   as "already running", fires no event, and the others still run. Test in Task F2.

---

## Part 1 — Framework (`/Users/michaeltawiahsowah/Sites/glueful/framework`)

Commands run from the framework root:
- tests: `vendor/bin/phpunit <path>`;
- static analysis: `composer analyse`;
- style: `vendor/bin/phpcs <files>; echo "phpcs exit $?"`.

### Task F1: Task IDs, the shared resolver and `inventory()`

**Files:**
- Create: `src/Scheduler/ResolvedJob.php`
- Create: `src/Scheduler/ScheduleResolver.php`
- Modify: `src/Scheduler/JobScheduler.php` (constructor, `register()`, `registerInDatabase()`,
  `loadJobsFromDatabase()`, `loadCoreJobsFromConfig()`, `getJobs()`, new `inventory()`)
- Modify: `CHANGELOG.md` ([Unreleased] → Added)
- Test: `tests/Unit/Scheduler/ScheduleResolverTest.php`
- Test: `tests/Unit/Scheduler/JobSchedulerInventoryTest.php`, using the SQLite harness from
  `PersistentConfigJobRegistrationTest`

**Interfaces:**
- **Produces:**
  - `final class ResolvedJob` with readonly properties:
    - `string $id`, `string $name`, `string $schedule`;
    - `string $source` (`'database'|'config'`);
    - `bool $ambiguous`, `bool $persist`;
    - `?int $configIndex`, the position in `schedule.jobs`, null for a stored row with no config
      entry;
    - `?array $config` and `?array $row`.
  - `ScheduleResolver::resolve(?array $storedRows, array $configEntries): list<ResolvedJob>`.
    It is pure. `$storedRows === null` means the database store is off.
  - `ScheduleResolver::memoryId(string $key): string` returns `'mem:' . $key`, and
    `ScheduleResolver::storedId(string $name): string` returns `'db:' . $name`.
  - `JobScheduler::register(string $schedule, callable $callback, string $name = '', ?string $id = null): void`.
  - Every `getJobs()` entry carries `id` and `ambiguous`.
  - `JobScheduler::inventory(ApplicationContext $context): list<ResolvedJob>` is static and
    read-only. It throws `\RuntimeException` when the store is on but its rows can't be read.

**Resolution rules** (spec table). Config entries are processed in order:
- **Skip** an entry that is `enabled === false`, is missing `name`, `schedule` or
  `handler_class`, or names a handler class that doesn't exist. A skipped persistent entry leaves its
  row alone.
- **Persistent entry with an enabled row:** `db:{name}`, using the row's `next_run` and the
  entry's schedule.
- **Persistent entry with a disabled row:** excluded.
- **Persistent entry with no row:** `db:{name}` (execution inserts it enabled).
- **In-memory entry:** `mem:{id ?? name}`. A later persistent entry with the same name removes
  it, as `registerInDatabase()` does today.
- **Enabled stored row with no config entry:** `db:{name}`, source `database`.
- **Ambiguity:** two in-memory jobs with the same key are both kept and both get
  `ambiguous = true`.

`register()` recomputes ambiguity across in-memory jobs and logs
`'Scheduled jobs share an id'` (warning, with `['id' => ..., 'names' => [...]]`) when a key repeats.

**With the database store off** (`schedule.database_store` false):
- No stored rows are read. `resolve()` receives `null`.
- A `persistence: true` config entry resolves as an in-memory task (`mem:{id ?? name}`, source
  `config`, `persist: false`). The scheduler logs one warning per entry:
  `'Scheduled job persistence ignored: the database store is off'` (`['job' => name]`).
- Execution never calls `registerInDatabase()` and never touches `scheduled_jobs`.

This changes execution behaviour. Today the constructor reads the table unconditionally and a
persistent entry calls `registerInDatabase()`, which fails without the table. The CHANGELOG records
it under Fixed.

- [ ] **Step 1: Write the failing resolver tests** in `ScheduleResolverTest`:
  - `testStoredAndMemoryNamespacesNeverCollide`: a stored row `backup` and an in-memory config
    `backup` resolve to ids `['db:backup', 'mem:backup']`, neither ambiguous.
  - `testExplicitIdIsUsed`: config `{name:'backup', id:'nightly'}` resolves to `mem:nightly`.
  - `testRemovingOneExplicitlyIdedDuplicateKeepsTheOthersId`:
    - `[{name:'x', id:'a'}, {name:'x', id:'b'}]` resolves to `['mem:a', 'mem:b']`;
    - dropping the first entry leaves `['mem:b']`.
  - `testDuplicateKeysAreBothKeptAndMarkedAmbiguous`: two `{name:'x'}` entries resolve to two jobs,
    both `mem:x`, both `ambiguous`.
  - `testPersistentEntryWithEnabledRow`, `testPersistentEntryWithDisabledRowIsExcluded`,
    `testPersistentEntryWithNoRowYetIsIncluded`,
    `testSkippedPersistentEntryLeavesItsRowAlone` (`enabled => false`, row enabled: `db:{name}`
    stays, from the row), `testStoredRowWithoutConfigEntryIsIncluded`.
  - `testPersistentEntryReplacesEarlierInMemoryEntryOfSameName`.
  - `testStoreOffSkipsStoredRows`: `resolve(null, [...])` returns only config jobs (Review Focus
    1).
  - `testStoreOffResolvesPersistentEntryInMemory`: `resolve(null, [{name:'prune', persistence:true, ...}])`
    gives one job with `id === 'mem:prune'`, `persist === false`, `source === 'config'`.
  - `testLiteralNameThatLooksLikeAnIdDoesNotCollide`: in-memory names `mem:x` and `x` resolve to
    `mem:mem:x` and `mem:x`.
- [ ] **Step 2: Run** `vendor/bin/phpunit tests/Unit/Scheduler/ScheduleResolverTest.php`.
  - Expected: FAIL, class `ScheduleResolver` not found.
- [ ] **Step 3: Implement** `ResolvedJob` and `ScheduleResolver::resolve()` to the rules above.
- [ ] **Step 4: Run Step 2's command.** Expected: PASS.
- [ ] **Step 5: Write the failing scheduler tests** in `JobSchedulerInventoryTest`:
  - `testInventoryAndConstructedSchedulerAgree`: set up one config file and stored rows covering
    every row of the table. Then
    `array_map(fn ($j) => $j->id, JobScheduler::inventory($ctx))` equals
    `array_column((new JobScheduler(null, $ctx))->getJobs(), 'id')` (as sets), and the ambiguous
    flags match.
  - `testInventoryWritesNothing`: proves it with the SQL itself, not with row counts.
    - Config: one persistent entry with no row yet, one persistent entry whose row has a
      different schedule (the case where execution would `UPDATE`), and one in-memory entry.
    - Capture every statement the connection executes during `inventory()`. Use the framework's
      `Glueful\Database\QueryLogger` if it sees every statement on that connection, including
      raw `getPDO()` calls. Otherwise install a statement-capturing PDO for the test connection.
    - Assert the capture is non-empty, and that every statement, after stripping leading
      whitespace and comments, begins with `SELECT` or `PRAGMA`. A trailing `FOR UPDATE` fails it.
    - Assert the same capture taken around `new JobScheduler(...)` does contain an `INSERT` and an
      `UPDATE`. That proves the capture sees writes.
  - `testInventoryThrowsWhenStoredRowsCannotBeRead`: with the store on but the table dropped,
    `expectException(\RuntimeException::class)`.
  - `testInventoryWithStoreOffListsConfigJobs`: with `schedule.database_store` false and no
    `scheduled_jobs` table, the inventory has the config jobs (the persistent one as `mem:`), and
    doesn't throw.
  - `testExecutionWithStoreOffRunsPersistentEntryWithoutTheTable`:
    - With the store off and no table, construct a scheduler and call `runDueJobs()` on a config
      that has a persistent entry.
    - The entry runs as `mem:{name}` and nothing throws.
    - The captured SQL contains no `scheduled_jobs` statement.
    - The "persistence ignored" warning was logged once.
  - `testRegisterWarnsOnRepeatedKey`: two `register(..., 'x')` calls leave both jobs in
    `getJobs()` with `ambiguous === true`. Assert the warning through an injected test logger.
  - `testRunJobStillRunsFirstNameMatch`: with two jobs named `x`, `runJob('x')` runs only the
    first (legacy behaviour).
- [ ] **Step 6: Run** `vendor/bin/phpunit tests/Unit/Scheduler/JobSchedulerInventoryTest.php`.
  - Expected: FAIL, `inventory()` undefined.
- [ ] **Step 7: Rework `JobScheduler`.**
  - **Constructor:**
    1. Read the stored rows only when `schedule.database_store` is true; otherwise pass null.
    2. Read the config entries.
    3. Call `ScheduleResolver::resolve()`.
    4. For each `ResolvedJob`, perform today's side effect: `registerInDatabase()` when
       `persist`, `databaseJobCallback($row)` for a row-only job, the in-memory closure for config
       jobs.
  - **Errors:** keep today's warning-and-continue when reading rows fails.
  - **`inventory()`:** runs only steps 1–3, with no `registerInDatabase()` call. It throws instead
    of warning when the store is on and the read fails.
  - **The store switch:** reuse the existing `schedule.database_store` config key.
  - **`registerInDatabase()`** sets `id` to `db:{name}`.
- [ ] **Step 8: Run** `vendor/bin/phpunit tests/Unit/Scheduler`.
  - Expected: PASS, including the four existing scheduler tests.
- [ ] **Step 9: Add the CHANGELOG entry** under [Unreleased] → Added. It covers task IDs (`db:` and
  `mem:`), the optional `id` on `register()` and config entries, `getJobs()` `id`/`ambiguous`,
  `JobScheduler::inventory()`, and the repeated-key warning.
  - Under Fixed: "With `schedule.database_store` off, the scheduler no longer reads
    `scheduled_jobs`, and a `persistence: true` task runs in memory with a warning instead of
    failing."
- [ ] **Step 10: Run the gates.**
  - Run `composer analyse` and `vendor/bin/phpcs src/Scheduler tests/Unit/Scheduler; echo "phpcs exit $?"`.
  - Expected: no phpstan errors; phpcs exit 0.
- [ ] **Step 11: Commit.**
  - `git add src/Scheduler tests/Unit/Scheduler CHANGELOG.md`
  - `git commit -m "feat(scheduler): stable task ids, a read-only resolver and inventory()"`

### Task F2: One execution path, one outcome event per run

**Files:**
- Create: `src/Events/Scheduler/ScheduledJobSucceeded.php`
- Create: `src/Events/Scheduler/ScheduledJobFailed.php`
- Modify: `src/Scheduler/JobScheduler.php` (`runDueJobs()`, `runAllJobs()`, `runJob()`,
  `runJobWithLock()`, `executeJob()`, constructor)
- Modify: `CHANGELOG.md` ([Unreleased] → Added, Changed)
- Test: `tests/Unit/Scheduler/ScheduledJobOutcomeEventsTest.php`

**Interfaces:**
- **Consumes:** F1's `id` and `ambiguous` on each job.
- **Produces** both event classes, each extending `Glueful\Events\Contracts\BaseEvent` with public
  readonly properties:
  - `ScheduledJobSucceeded(string $id, string $name, string $schedule, bool $ambiguous, \DateTimeImmutable $startedAt, \DateTimeImmutable $finishedAt, float $durationMs)`
  - `ScheduledJobFailed(string $id, string $name, string $schedule, bool $ambiguous, \DateTimeImmutable $startedAt, \DateTimeImmutable $finishedAt, float $durationMs, string $phase, string $error, string $exceptionClass, ?string $releaseError)`
- `public const PHASE_ACQUIRE = 'acquire'`, `PHASE_RUN = 'run'` and `PHASE_RELEASE = 'release'` live
  on `ScheduledJobFailed`.
- **`JobScheduler::__construct`** gains a third parameter,
  `?EventDispatcherInterface $events = null` (PSR-14). When it's null, the scheduler resolves
  `Psr\EventDispatcher\EventDispatcherInterface` from the context's container if bound, and otherwise
  dispatches nothing.
- **Result entries** from `runDueJobs()` and `runAllJobs()` become
  `{job, ok, error, skipped}`. `skipped` is true for a lock conflict, which still has
  `ok: true, error: null`. That keeps today's meaning for callers that ignore `skipped`.

**The path** is `protected function runOne(array $job): array{ok:bool, error:?string, skipped:bool, result:mixed, throwable:?\Throwable}`.
- `throwable` is the original object:
  - for phase `run`, the task's own throwable (`$taskError`), never the release exception that
    may have replaced it;
  - for `acquire` and `release`, the caught throwable.
- `runJob()` rethrows exactly that object, so callers keep its type, identity and previous-chain.

The path behaves as follows:
- Due, forced and single runs all call it.
- With a lock manager it wraps the callback in `executeWithLock()`. Without one it runs the
  callback directly.
- **Flags inside the callback:** `$started` is set on entry. `$taskError` is the task's throwable,
  if any, recorded before it's rethrown.
- **Outside, classify:**
  - `LockConflictedException` with `!$started`: skipped, no event.
  - Any other throwable with `!$started`: phase `acquire`.
  - `$taskError` set: phase `run`. If the caught throwable isn't `$taskError`, its message is
    `releaseError`.
  - Started, no task error, and a throwable caught: phase `release`.
  - No throwable: succeeded.
- **Dispatch** happens once, after classification, inside `try { … } catch (\Throwable $e)`, which
  logs `'Scheduled job outcome listener failed'` and continues.
- `runJob()` keeps returning the task's result and rethrowing a failure. On a lock conflict it
  returns null.
- The existing `job_executions` writes stay where they are.

- [ ] **Step 1: Write the failing tests** in `ScheduledJobOutcomeEventsTest`.
  - **Setup:**
    - a recording PSR-14 dispatcher (an anonymous class collecting events);
    - a `LockManagerInterface` test double whose `executeWithLock()` can be told to:
      - throw on acquire before calling the callback;
      - throw `LockConflictedException`;
      - throw after the callback returns;
      - throw after the callback throws (chaining the task's exception as previous).
  - **Data provider `paths`:** `'due'`, `'due without lock manager'`, `'forced'`, `'single'`. Each
    of these tests runs once per path:
    - `testSuccessFiresOneSucceeded`: exactly one event, a `ScheduledJobSucceeded` with the job's
      id and name, and `finishedAt >= startedAt`.
    - `testTaskFailureFiresOneFailedRun`: one `ScheduledJobFailed` with phase `run`, the error
      `'boom'`, the exception class `\RuntimeException::class`, and `releaseError` null.
  - **Lock-manager tests** (the `due`, `forced` and `single` paths, each with a lock manager):
    - `testAcquireErrorFiresOneFailedAcquire`: phase `acquire`, and the task callback was never
      called.
    - `testReleaseFailureAfterSuccessFiresOneFailedRelease`: phase `release`, `error` is the release
      message, and the task ran exactly once.
    - `testTaskFailureThenReleaseFailureFiresOneFailedRunWithReleaseError`: phase `run`, error
      `'boom'`, and `releaseError` is the release message.
    - `testLockConflictFiresNothing`: no events, and the result has `skipped === true`.
  - `testForcedRunSkipsTaskAlreadyRunningAndRunsTheRest` (Review Focus 5). With two jobs, the lock
    double conflicts on the first. `runAllJobs()` returns it `skipped`; the second runs and fires
    one `ScheduledJobSucceeded`.
  - `testThrowingListenerLeavesResultsAndOtherJobsAlone`. With a dispatcher that throws on every
    event and two jobs (one fails, one succeeds), `runDueJobs()` returns
    `[ok:false, ok:true]` and both callbacks ran.
  - `testNoDispatcherBoundStillRuns`. With no dispatcher passed and none bound, the job runs and
    the result is ok.
  - `testAmbiguousFlagIsCarried`. With two `register(..., 'x')` jobs, both events have
    `ambiguous === true`.
  - `testRunJobRethrowsTheTasksOwnThrowable`. The task throws `$e = new \DomainException('boom')`.
    - With no lock manager, `runJob()` throws an object `assertSame($e, $caught)`.
    - With the lock double set to throw on release after the task throws, `runJob()` still throws
      `$e` itself, and the event's `releaseError` holds the release message.
- [ ] **Step 2: Run** `vendor/bin/phpunit tests/Unit/Scheduler/ScheduledJobOutcomeEventsTest.php`.
  - Expected: FAIL, class `ScheduledJobSucceeded` not found.
- [ ] **Step 3: Implement** the two events, the constructor parameter and `runOne()`.
  - Route `runDueJobs()`, `runAllJobs()` and `runJob()` through `runOne()`.
  - Remove the duplicate catch logic from `runJobWithLock()` and `executeJob()`. Keep their log
    messages and `job_executions` writes byte-for-byte, including the "Lock error:" row.
- [ ] **Step 4: Run** `vendor/bin/phpunit tests/Unit/Scheduler`. Expected: PASS.
- [ ] **Step 5: Update the CHANGELOG** under [Unreleased]:
  - **Added:** the two events and their fields, with the phase table in one sentence.
  - **Changed:** "`runAllJobs()` (`--force`) and `runJob()` now take the task's lock; a forced run
    skips a task already running instead of running it twice. Result entries gain `skipped`."
- [ ] **Step 6: Run the gates.**
  - `composer analyse`; `vendor/bin/phpcs src/Scheduler src/Events/Scheduler tests/Unit/Scheduler; echo "phpcs exit $?"`.
  - Expected: clean; exit 0.
- [ ] **Step 7: Commit.**
  - `git add src/Scheduler src/Events/Scheduler tests/Unit/Scheduler CHANGELOG.md`
  - `git commit -m "feat(scheduler): one outcome event per run, across due, forced and single runs"`

### Task F3: `queue:scheduler run --job=<id>`

**Files:**
- Modify: `src/Scheduler/JobScheduler.php` (new `runJobById()`)
- Modify: `src/Console/Commands/Queue/SchedulerCommand.php` (option `job`, `executeRun()`)
- Modify: `CHANGELOG.md`
- Test: `tests/Unit/Scheduler/RunJobByIdTest.php`
- Test: `tests/Unit/Console/SchedulerCommandJobOptionTest.php`

**Interfaces:**
- **Consumes:** F1's IDs and F2's `runOne()`.
- **Produces:**
  `JobScheduler::runJobById(string $id): array{job:string, ok:bool, error:?string, skipped:bool}`.
  - It compares `$id` only against each job's `id`, never against `name` or `uuid`.
  - It throws `\InvalidArgumentException` with `"No scheduled task has the id {$id}."` when none
    matches.
  - It throws with `"Scheduled task id {$id} is shared by more than one task ({names}). Give each an explicit id."`
    when the match is ambiguous.
- **Option:** `--job=<id>` (`InputOption::VALUE_REQUIRED`), combinable with `run` only.
  - The output line is ✓, ✗ or "already running".
  - Exit codes: 0 on ok or skipped, 1 on failure, 1 on an unknown or ambiguous ID (the message
    printed with `io->error`).

- [ ] **Step 1: Write the failing tests.**
  - In `RunJobByIdTest`:
    - `testRunsTheTaskWithThatId`: `register(..., 'backup', id: 'nightly')`, then
      `runJobById('mem:nightly')` runs it.
    - `testNeverFallsBackToName`. Jobs `A` (name `beta`, id `alpha`) and `B` (name `mem:alpha`, no
      id, so id `mem:mem:alpha`).
      - `runJobById('mem:alpha')` runs A only.
      - `runJobById('beta')` throws "No scheduled task has the id beta." and runs nothing.
      - `runJobById('mem:beta')` throws and runs nothing.
    - `testUuidIsNotAnId`: for a stored job, `runJobById($uuid)` throws, and
      `runJobById('db:' . $name)` runs it.
    - `testAmbiguousIdIsRefused`: two `register(..., 'x')` jobs. `runJobById('mem:x')` throws the
      ambiguity message and neither ran.
  - In `SchedulerCommandJobOptionTest`, driven through Symfony's `CommandTester`:
    - `testExitCodes`: exit 0 for a succeeding ID, 1 for a failing ID, 1 for an unknown ID
      (output contains "No scheduled task has the id"), 1 for an ambiguous ID.
    - `testJobOptionDoesNotMatchName`: `--job=backup`, where only `mem:nightly` is named `backup`,
      exits 1 and the job didn't run.
- [ ] **Step 2: Run** `vendor/bin/phpunit tests/Unit/Scheduler/RunJobByIdTest.php tests/Unit/Console/SchedulerCommandJobOptionTest.php`.
  - Expected: FAIL, method `runJobById` undefined.
- [ ] **Step 3: Implement** `runJobById()` through `runOne()`, and the `--job` option in
  `executeRun()`.
- [ ] **Step 4: Run Step 2's command, then `vendor/bin/phpunit tests/Unit/Scheduler tests/Unit/Console`.**
  Expected: PASS.
- [ ] **Step 5: Update the CHANGELOG** under [Unreleased]:
  - **Added:** `queue:scheduler run --job=<id>` and `runJobById()`, strict, with no name fallback.
  - **Upgrade Notes:**
    - "`runJob()` keeps matching by name or uuid";
    - "Give tasks that share a name an explicit `id` (config `'id' => '...'`) to track and re-run
      them separately."
- [ ] **Step 6: Run the gates and the full unit suite.**
  - `composer analyse`; `vendor/bin/phpcs src tests/Unit/Scheduler tests/Unit/Console; echo "phpcs exit $?"`;
    `vendor/bin/phpunit --testsuite Unit`.
  - Expected: clean; exit 0; all pass.
- [ ] **Step 7: Commit.**
  - `git add src tests/Unit CHANGELOG.md`
  - `git commit -m "feat(scheduler): run one task by id with queue:scheduler run --job"`

### GATE — stop here

Tell the user the framework commits are ready, with their hashes. **The user cuts and publishes
the release.** Wait for them to say which version they published. Do not start Part 2 before that.

---

## Part 2 — Thallo (`/Users/michaeltawiahsowah/Sites/glueful/thallo`)

Set up before running anything:
- `export PATH=/Applications/MAMP/bin/php/php8.4.17/bin:$PATH`;
- `S=/private/tmp/claude-501/-Users-michaeltawiahsowah-Sites-glueful-thallo/51cbdaab-f507-4631-beb2-4f7541e30757/scratchpad`.

Run integration tests with `vendor/bin/phpunit <file>`, one run at a time. After each task's test
runs, run `$S/bin/composer test:reset-db && $S/bin/composer test:migrate`.

### Task T1: Bump the framework, the outcomes table and the recorder

**Files:**
- Modify: `composer.json`, `composer.lock` (`glueful/framework` → `^{published version}`)
- Create: `core/database/migrations/050_CreateSchedulerTaskOutcomesTable.php`
- Create: `core/src/Content/Scheduling/SchedulerOutcomes.php` (the pure ordering)
- Create: `core/src/Content/Scheduling/SchedulerOutcomeStore.php` (serialized reads and writes)
- Create: `core/src/Content/Scheduling/SchedulerOutcomeRecorder.php` (listener)
- Modify: `core/src/Providers/CoreServiceProvider.php` (services, plus `$listeners` entries for both
  events next to the other framework listeners)
- Test: `tests/Unit/Scheduling/SchedulerOutcomesTest.php`
- Test: `tests/Integration/Scheduling/SchedulerOutcomeStoreTest.php`
- Test: `tests/Integration/Scheduling/fixtures/record-outcome.php` (child-process script)
- Modify: `tests/Unit/Tenancy/ThalloTenantTablesTest.php`

**Interfaces:**
- **Consumes:** the framework events (F2).
- **Table** `thallo_scheduler_task_outcomes`:

  | Column | Type |
  |---|---|
  | `job_id` | string(191), primary key |
  | `name` | string(191) |
  | `source` | string(16) |
  | `last_success_us` | bigint, nullable |
  | `last_failure_us` | bigint, nullable |
  | `last_error` | text, nullable |
  | `last_exception_class` | string(255), nullable |
  | `last_failure_phase` | string(16), nullable |
  | `last_release_error` | text, nullable |
  | `failing` | boolean, default false |
  | `updated_at` | timestamp |

- `SchedulerOutcomes::apply(array $row, array $outcome): array` is pure.
  - `$outcome` is `{ok:bool, finished_us:int, error?:string, exception_class?:string, phase?:string, release_error?:?string}`.
  - It returns the new row.
- `SchedulerOutcomes::normalizeError(string $raw): string` collapses whitespace and cuts to 500
  characters (`mb_substr`).
- `SchedulerOutcomeStore::inLockedRow(string $jobId, string $name, string $source, \Closure $change): void`
  runs one `transaction()`:
  1. insert-if-missing, ignoring the conflict;
  2. select the row with `lockForUpdate()`;
  3. `$next = $change($row)`;
  4. update the row to `$next`.
- `SchedulerOutcomeStore::record(string $jobId, string $name, string $source, array $outcome): void`
  is `inLockedRow(..., fn (array $row) => SchedulerOutcomes::apply($row, $outcome))`. The
  concurrency test drives the real locked path through `inLockedRow()`, so production code carries
  no test hook.
- `SchedulerOutcomeStore::all(): array<string, array>` is keyed by `job_id`. It throws on a read
  error.
- `SchedulerOutcomeRecorder::__invoke(ScheduledJobSucceeded|ScheduledJobFailed $event): void`:
  - returns at once when `$event->ambiguous`;
  - derives `source` from the ID prefix (`db:` → `database`, otherwise `config`);
  - converts `finishedAt` with `(int) $event->finishedAt->format('Uu')`;
  - wraps `record()` in `try`/`catch (\Throwable)`, logging `'Scheduler outcome not recorded'`.

**`apply()` rules** (spec):
- **Success:** set `last_success_us = max(stored, t)`.
- **Failure with `t > last_failure_us`** (or none stored): replace `last_failure_us` and all four
  failure-detail fields.
- **Failure with `t <= last_failure_us`:** change nothing. An equal time keeps the details stored
  first; that is intended.
- **Then** `failing = last_failure_us !== null && (last_success_us === null || last_failure_us >= last_success_us)`.

- [ ] **Step 1: Bump the framework** with
  `$S/bin/composer require "glueful/framework:^{published version}" -W`.
  - Then run `vendor/bin/phpunit tests/Unit` to confirm nothing regressed.
  - Expected: PASS.
- [ ] **Step 2: Write the failing unit tests** in `SchedulerOutcomesTest`:
  - `testOlderFailureAfterNewerSuccessStaysOk`: apply a success at 200, then a failure at 100. The
    row has `failing === false`, `last_failure_us 100`, `last_success_us 200`.
  - `testOlderSuccessAfterNewerFailureStaysFailing`: a failure at 200, then a success at 100,
    gives `failing === true`.
  - `testEqualTimeReadsFailingInBothOrders`: a success at 100 then a failure at 100, and a failure
    at 100 then a success at 100, both give `failing === true`.
  - `testEqualTimeFailureKeepsFirstRecordedDetails`: failure A at 100 (`'first'`), then failure B
    at 100 (`'second'`), keeps `last_error === 'first'`. The reverse order keeps `'second'`.
    Document in the test's docblock that the verdict doesn't depend on order and the details
    deliberately do.
  - `testLaterSuccessClears`: a failure at 100, then a success at 101, gives `failing === false`,
    with `last_error` kept.
  - `testNormalizeError`: `"a\n\n  b\tc"` becomes `"a b c"`, and a 600-character string is cut to
    500.
- [ ] **Step 3: Run** `vendor/bin/phpunit tests/Unit/Scheduling/SchedulerOutcomesTest.php`.
  Expected: FAIL, class not found.
- [ ] **Step 4: Implement `SchedulerOutcomes`.** Run Step 3's command. Expected: PASS.
- [ ] **Step 5: Write the failing integration tests** in `SchedulerOutcomeStoreTest` (extends
  `AppTestCase`, truncating the table in `setUp` and `tearDown`):
  - `testRecordsAFailureThenClearsOnLaterSuccess`: through `record()`, then `all()`.
  - **Concurrency.** These tests prove real contention, not a timing hope. They use the fixture
    `record-outcome.php <mode> <job_id> <ok> <t> <error> <signal_dir>`, which boots the app and
    writes `{signal_dir}/{mode}.pid` with its `pg_backend_pid()` first. Its modes:
    - `hold`: calls `inLockedRow()` with a closure that:
      1. writes `{signal_dir}/hold.locked`;
      2. polls (10 ms, 10 s cap) for `{signal_dir}/go`;
      3. returns `SchedulerOutcomes::apply($row, outcome)`.
    - `record`: calls `record()`, then writes `{signal_dir}/record.done`.

    The parent drives each case:
    1. Start `hold` with `proc_open`. Wait (5 s cap) for `hold.locked`.
    2. Start `record`. Poll `pg_stat_activity` for the record child's backend pid until
       `wait_event_type = 'Lock'` (5 s cap), and assert `record.done` doesn't exist yet. That
       observes the second process waiting.
    3. Write `go`, wait for both children to exit 0, and assert `record.done` exists.
    4. Assert exactly one row for the ID, with both outcomes applied.

    The cases:
    - `testConcurrentRecordWaitsOnAnExistingRow`:
      - The row is seeded first.
      - `hold` applies a failure at `t=100` (`'boom'`); `record` applies a success at `t=200`.
      - The row ends `last_failure_us 100`, `last_success_us 200`, `failing === false`.
      - Run it again with the times swapped: the row ends failing with `'boom'`. Neither update is
        lost.
    - `testConcurrentFirstRecordCreatesOneRow`:
      - There is no row beforehand. `hold`'s insert-if-missing creates it inside its open
        transaction.
      - `record`'s insert-if-missing waits on the uncommitted key (observed as above).
      - After `go`, there is exactly one row, and it carries both outcomes.
  - `testRecorderIgnoresAmbiguousEvents`: dispatch a `ScheduledJobFailed` with
    `ambiguous: true` through the container's dispatcher. No row is written.
  - `testRecorderSwallowsAStoreFailure` (Review Focus 3): bind a store whose `record()` throws. A
    real `JobScheduler` run of one failing job returns `ok: false` with the task's error, and
    nothing else throws.
  - `testRealTickRecordsBothOutcomes`:
    - register two in-memory jobs on a `JobScheduler` built with the app context, one throwing
      `'boom'` and one succeeding;
    - call `runDueJobs()`;
    - `all()` has both IDs, the first failing with `'boom'`.
- [ ] **Step 6: Add the tenancy assertion.** In `ThalloTenantTablesTest`, add
  `self::assertNotContains('thallo_scheduler_task_outcomes', ThalloTenantTables::tableNames());`.
- [ ] **Step 7: Run** `vendor/bin/phpunit tests/Integration/Scheduling/SchedulerOutcomeStoreTest.php`.
  Expected: FAIL, table missing.
- [ ] **Step 8: Implement** the migration, `SchedulerOutcomeStore`, `SchedulerOutcomeRecorder` and
  their registration.
  - Run `$S/bin/composer test:migrate`, then Step 7's command and
    `vendor/bin/phpunit tests/Unit/Tenancy/ThalloTenantTablesTest.php tests/Unit/Scheduling`.
  - Expected: PASS.
- [ ] **Step 9: Run the gates and reset the DB.**
  - `vendor/bin/phpcs core/src/Content/Scheduling core/database/migrations/050_CreateSchedulerTaskOutcomesTable.php tests/Unit/Scheduling tests/Integration/Scheduling; echo "phpcs exit $?"`
  - then `$S/bin/composer test:reset-db && $S/bin/composer test:migrate`.
  - Expected: exit 0.
- [ ] **Step 10: Commit.** No CHANGELOG bullet: nothing is visible yet. T2 carries it.
  - `git add composer.json composer.lock core tests`
  - `git commit -m "feat(scheduling): record each scheduled task's latest outcome"`

### Task T2: The Health check

**Files:**
- Create: `core/src/Content/Scheduling/ScheduledTasksHealthCheck.php`
- Modify: `core/src/Http/Controllers/HealthAdminController.php` (inject the check; add it after
  `scheduler`; `overallStatus()`)
- Modify: `CHANGELOG.md`
- Test: `tests/Unit/Http/HealthAdminCheckShapeTest.php` (overall status)
- Test: `tests/Integration/Scheduling/ScheduledTasksHealthCheckTest.php`

**Interfaces:**
- **Consumes:** `JobScheduler::inventory()` (F1) and `SchedulerOutcomeStore::all()` (T1).
- **Produces:** `ScheduledTasksHealthCheck::__construct(ApplicationContext $context, SchedulerOutcomeStore $store, ?\Closure $inventory = null)`.
  - The closure defaults to `fn () => JobScheduler::inventory($context)`.
- `check(): array{status:string, message:string, issues?:list<string>}`.
- The check's name in the Health response is `scheduled_tasks`.
- **Behaviour:**
  1. Load the inventory and the outcome rows. If either throws: `unknown`, with the message
     "Scheduled task outcomes are unavailable." and the exception message as the only issue.
  2. Group the ambiguous inventory jobs by resolved ID, never by name. Two differently named
     tasks can both declare `id: nightly`. Each group becomes one issue:
     - `"{n} scheduled tasks share the id {id} ({names}), so their failures can't be tracked. Give each a unique `id` in config/schedule.php."`
     - `{names}` is the group's task names, comma-separated, in registration order.
     - This refines the spec's wording, which assumed only shared names caused a collision.
  3. For each non-ambiguous inventory ID whose row is `failing`, write one issue, most recent
     `last_failure_us` first:
     - `"{label} failed {when}: {error}"`, then `" Last succeeded {when}."` or
       `" It has never succeeded."`;
     - then the phase sentence for `release` or `acquire`;
     - `{label}` is the name, plus `" (stored task)"` for `db:` IDs;
     - `{when}` comes from the heartbeat's existing relative-time wording.
  4. Status is `warning` if there are any issues. Otherwise `ok`, with
     "No recorded scheduled-task failures."
- **`overallStatus()`:** `error` if any check errs. Otherwise `warning` if any is `warning` or
  `unknown`. Otherwise `ok`.

- [ ] **Step 1: Write the failing tests.**
  - In `HealthAdminCheckShapeTest`:
    - `testUnknownCheckMakesOverallAtLeastWarning`: `overallStatus([['status' => 'ok'], ['status' => 'unknown']])`
      returns `'warning'`.
    - `testHealthyAndOkStayOk`: `[['status'=>'healthy'], ['status'=>'ok']]` returns `'ok'`.
    - `testErrorStillWins`: `[['status'=>'unknown'], ['status'=>'error']]` returns `'error'`.
  - In `ScheduledTasksHealthCheckTest` (records seeded through `SchedulerOutcomeStore::record()`,
    the inventory injected):
    - `testNoFailuresIsOk`: status `ok`, message `'No recorded scheduled-task failures.'`.
    - `testFailingTaskIssueCopy`:
      - `mem:backup`, failed with `'disk full'`, never succeeded. The issue starts with
        `'backup failed '`, contains `': disk full'` and ends `' It has never succeeded.'`.
      - With a success recorded earlier than the failure, it ends `' Last succeeded '` + a
        relative time + `'.'`.
    - `testStoredTaskLabelAndPhases`:
      - `db:docs_sync_recover`, failing in phase `release`. The issue starts
        `'docs_sync_recover (stored task) failed '` and ends
        `' The task ran, but its lock could not be released.'`.
      - Phase `acquire` ends `' The task did not run: its lock could not be acquired.'`.
    - `testRemovedOrRenamedTaskRecordIsIgnored` (Review Focus 4): a failing record for
      `mem:old_name` and an inventory with only `mem:new_name` gives status `ok`.
    - `testDisabledStoredTaskRecordIsIgnored`.
    - `testSameNamedConfigAndStoredTasksTrackedSeparately`: a failing `db:x` and a succeeding
      `mem:x` give one issue, labelled `'x (stored task)'`.
    - `testAmbiguousTasksAreGroupedById`:
      - Two ambiguous entries named `x` (ID `mem:x`) give exactly one issue:
        `"2 scheduled tasks share the id mem:x (x, x), so their failures can't be tracked. Give each a unique `id` in config/schedule.php."`
      - Separately, `backup` and `prune` both declaring `id: nightly` give one issue naming
        `mem:nightly (backup, prune)`. No issue mentions `backup` or `prune` as a shared name.
      - Both cases in one inventory give two issues.
    - `testUnreadableInventoryIsUnknown`: a throwing inventory closure gives status `unknown`,
      message `'Scheduled task outcomes are unavailable.'`.
    - `testUnreadableOutcomeTableIsUnknown`: a store double whose `all()` throws gives `unknown`.
    - `testHealthEndpointCarriesTheCheckAndOverallWarning`:
      - `GET /v1/admin/health` with a `system.access` key and one failing in-memory config task.
        `checks` contains `name: 'scheduled_tasks', status: 'warning'`, and `health.status` is
        `'warning'` or worse.
      - With the inventory unreadable, `health.status` isn't `'ok'`.
- [ ] **Step 2: Run** `vendor/bin/phpunit tests/Unit/Http/HealthAdminCheckShapeTest.php tests/Integration/Scheduling/ScheduledTasksHealthCheckTest.php`.
  - Expected: FAIL, class not found and the `unknown` overall assertion fails.
- [ ] **Step 3: Implement** the check and the `overallStatus()` change, and wire the check into
  `show()`.
- [ ] **Step 4: Run Step 2's command.** Expected: PASS.
- [ ] **Step 5: Add the CHANGELOG bullet** under [Unreleased]: "Health warns when a scheduled task
  is failing, naming it with its error and when it last failed and succeeded. It clears on the
  task's next success. A check that can't be read now raises the overall status to a warning
  instead of reading healthy."
- [ ] **Step 6: Run the gates, then reset the DB.** Run phpcs on the touched files and check the
  exit code. Expected: exit 0.
- [ ] **Step 7: Commit.**
  - `git add core tests CHANGELOG.md`
  - `git commit -m "feat(health): warn about failing scheduled tasks"`

### Task T3: The Scheduled Tasks page, the API fields and the docs

**Files:**
- Modify: `core/src/Http/Controllers/ScheduledTasksController.php` (`index()`, `present()`)
- Modify: the item DTO under `core/src/Http/DTOs/Responses/ScheduledTaskListData.php`, and the
  OpenAPI document. Regenerate with `CACHE_DRIVER=array php glueful docs:openapi` and hand-splice
  only the changed operation.
- Modify (generated): `admin/src/api/schema.d.ts` and `admin/src/api/core-schema.d.ts`, via
  `cd admin && pnpm gen:api` after the OpenAPI update
- Modify: `admin/src/queries/scheduledTasks.ts`
- Modify: `admin/src/pages/utilities/scheduled-tasks/index.vue`
- Modify: `docs/operations/03-scheduler-and-queues.md`
- Modify: `docs/operations/05-troubleshooting.md`
- Modify: `CHANGELOG.md`
- Test: `tests/Integration/Http/ScheduledTasksOutcomesApiTest.php`
- Test: `admin/src/__tests__/scheduledTasksOutcomes.spec.ts`

**Interfaces:**
- **Consumes:** `JobScheduler::inventory()`, matched by `ResolvedJob::$configIndex` to each config
  row; `SchedulerOutcomeStore::all()`.
- **Produces** these per-row fields:
  - `id: string|null`, null when the task isn't in the inventory or is ambiguous;
  - `last_success_at: string|null` and `last_failure_at: string|null` (ISO 8601 from
    microseconds);
  - `failing: bool`;
  - `last_error: string|null`, set only while failing;
  - `rerun_command: string|null`, which is
    `'php glueful queue:scheduler run --job=' . escapeshellarg($id)`, and null when `id` is null.
- **When the outcomes can't be read,** the list still returns: each row's outcome fields are null
  and `failing` is false. The response gains `outcomes_unavailable: true`, and the page shows
  "Task outcomes are unavailable." above the table.
- **Run now copy** (button tooltip and success toast): "Queues the task to run in the background.
  This doesn't update Last success or Last failure or clear a Health warning — to do that, re-run
  it with the command shown for the task."

- [ ] **Step 1: Write the failing API tests** in `ScheduledTasksOutcomesApiTest` (a `system.access`
  key):
  - `testRowsCarryOutcomeFields`:
    - seed a failing record for the first config task's ID;
    - the row has `failing: true`, the `last_error`, and an ISO `last_failure_at`;
    - its `rerun_command` is `"php glueful queue:scheduler run --job='mem:{name}'"`.
  - `testRerunCommandQuotesAwkwardIds` (Review Focus 2):
    - a config entry `'id' => "it's a \$job"`;
    - `rerun_command` equals the literal
      `"php glueful queue:scheduler run --job='mem:it'\\''s a \$job'"`;
    - feeding it to `sh -c 'printf %s "$@"' _` with the quoted part round-trips to
      `mem:it's a $job`.
  - `testDisabledAndAmbiguousRowsHaveNoId`: `id` and `rerun_command` are null.
  - `testErrorHiddenOnceTaskRecovers`: after a later success, `failing` is false and `last_error`
    is null.
  - `testOutcomesUnavailableStillListsTasks`: bind a throwing store. The response is 200, has
    `outcomes_unavailable: true`, and the rows are listed.
- [ ] **Step 2: Run** `vendor/bin/phpunit tests/Integration/Http/ScheduledTasksOutcomesApiTest.php`.
  Expected: FAIL, the fields are missing.
- [ ] **Step 3: Implement** the controller fields, the DTO properties and the OpenAPI splice.
  - Run Step 2's command. Expected: PASS. Then reset the DB.
  - Run `cd admin && pnpm gen:api`. Expected: `src/api/schema.d.ts` and/or
    `src/api/core-schema.d.ts` gain the new row fields and `outcomes_unavailable`.
  - Type `admin/src/queries/scheduledTasks.ts` from the generated types, not by hand.
- [ ] **Step 4: Write the failing admin spec**, `scheduledTasksOutcomes.spec.ts`, mounting the
  page with a fetch stub:
  - `shows last success and last failure columns`: the column headers `Last success` and
    `Last failure`.
  - `shows the error and the rerun command only while failing`:
    - for a failing row, `[data-test="task-last-error"]` has the text and
      `[data-test="task-rerun-command"]` shows `rerun_command`;
    - for a healthy row, neither exists.
  - `copy button copies the rerun command`: with `navigator.clipboard.writeText` stubbed, the
    button calls it with `rerun_command`.
  - `run now explains it does not clear the warning`: the Run now tooltip or toast contains
    "doesn't update Last success or Last failure or clear a Health warning".
  - `shows outcomes unavailable`: `outcomes_unavailable: true` renders
    "Task outcomes are unavailable."
- [ ] **Step 5: Run** `cd admin && pnpm vitest run src/__tests__/scheduledTasksOutcomes.spec.ts`.
  Expected: FAIL.
- [ ] **Step 6: Implement** the query types and the page.
  - Run Step 5's command, then `pnpm type-check`, then `npx oxfmt` on the touched admin files.
  - Expected: PASS; type-check clean.
- [ ] **Step 7: Write the docs.**
  - **`03-scheduler-and-queues.md`** gains a "See a failing task" section covering:
    - the Health check and its copy;
    - the page's columns;
    - re-running with `php glueful queue:scheduler run --job='<id>'`;
    - that Run now doesn't clear the warning;
    - giving each task that shares a name or an ID a unique `'id'`.
  - **`05-troubleshooting.md`** links to it.
- [ ] **Step 8: Add the CHANGELOG bullet** under [Unreleased]: "Utilities › Scheduled Tasks shows
  each task's last success and last failure, the error while it is failing, and the command that
  re-runs it. Run now says it doesn't clear a failure."
- [ ] **Step 9: Run the gates.**
  - phpcs on the touched PHP, checking the exit code;
  - `cd admin && pnpm type-check && pnpm vitest run`;
  - the CI shard holding `tests/Integration/Http` and `tests/Integration/Scheduling` via
    `$S/rg.sh <shard>`, after checking that both new directories are listed in an
    `INTEGRATION_SHARD_*` entry (add them to the shard with spare time if not);
  - then reset the DB.
  - Expected: all green.
- [ ] **Step 10: Commit.**
  - `git add core admin docs tests CHANGELOG.md`, the OpenAPI file and the generated
    `admin/src/api/*.d.ts`
  - `git commit -m "feat(admin): scheduled tasks show last success, last failure and a re-run command"`
