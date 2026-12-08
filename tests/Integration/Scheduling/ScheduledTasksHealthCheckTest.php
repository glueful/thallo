<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Scheduling;

use Glueful\Auth\AuthenticationService;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Helpers\Utils;
use Glueful\Scheduler\JobScheduler;
use Glueful\Scheduler\ResolvedJob;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Content\Scheduling\ScheduledTasksHealthCheck;
use Thallo\Core\Content\Scheduling\SchedulerOutcomeStore;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * The Health page's `scheduled_tasks` check (scheduler failures design, "Health"): one warning
 * issue per failing task in today's inventory, one per group of tasks sharing an id, and
 * `unknown` (never a quiet ok) when the inventory or the outcome table can't be read.
 */
final class ScheduledTasksHealthCheckTest extends AppTestCase
{
    private const TABLE = 'thallo_scheduler_task_outcomes';

    /** @var list<string> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearOutcomes();
    }

    protected function tearDown(): void
    {
        $this->clearOutcomes();
        foreach ($this->users as $uuid) {
            $this->connection()->table('user_roles')->where('user_uuid', '=', $uuid)->delete();
            $this->connection()->table('users')->where('uuid', '=', $uuid)->delete();
        }
        parent::tearDown();
    }

    public function testNoFailuresIsOk(): void
    {
        $check = $this->check([self::job('mem:backup', 'backup')]);

        $result = $check->check();

        self::assertSame('ok', $result['status']);
        self::assertSame('No recorded scheduled-task failures.', $result['message']);
    }

    public function testFailingTaskIssueCopy(): void
    {
        $this->recordFailure('mem:backup', 'backup', 'config', 'disk full', 'run', time());
        $check = $this->check([self::job('mem:backup', 'backup')]);

        $result = $check->check();

        self::assertSame('warning', $result['status']);
        self::assertCount(1, $result['issues']);
        $issue = $result['issues'][0];
        self::assertStringStartsWith('backup failed ', $issue);
        self::assertStringContainsString(': disk full', $issue);
        self::assertStringEndsWith(' It has never succeeded.', $issue);

        $nowUs = time() * 1_000_000;
        $this->store()->record('mem:backup', 'backup', 'config', [
            'ok' => true,
            'finished_us' => $nowUs - 3_600_000_000,
        ]);
        $this->store()->record('mem:backup', 'backup', 'config', [
            'ok' => false, 'finished_us' => $nowUs, 'error' => 'disk full', 'phase' => 'run',
        ]);
        $issue = $check->check()['issues'][0];
        self::assertMatchesRegularExpression('/ Last succeeded .+\.$/', $issue);
        self::assertStringNotContainsString('never succeeded', $issue);
    }

    /**
     * The error is free text: the issue ends it as a sentence (a period unless it already ends in
     * . ! or ?) before the fixed copy, and an empty error reads "(no error message)".
     */
    public function testIssueEndsTheErrorSentence(): void
    {
        $jobs = [self::job('mem:backup', 'backup')];
        $cases = [
            'disk full' => ': disk full. It has never succeeded.',
            'disk full.' => ': disk full. It has never succeeded.',
            'disk full!' => ': disk full! It has never succeeded.',
            'is it full?' => ': is it full? It has never succeeded.',
            '' => ': (no error message). It has never succeeded.',
        ];
        $at = time() - 300;
        foreach ($cases as $error => $tail) {
            $this->recordFailure('mem:backup', 'backup', 'config', $error, 'run', ++$at);
            $issue = $this->check($jobs)->check()['issues'][0];
            self::assertStringEndsWith($tail, $issue, "error '{$error}'");
            self::assertStringNotContainsString('  ', $issue);
        }

        $this->store()->record('mem:backup', 'backup', 'config', [
            'ok' => true,
            'finished_us' => ($at - 3600) * 1_000_000,
        ]);
        $this->recordFailure('mem:docs', 'docs', 'config', 'lock busy', 'acquire', time());
        $issue = $this->check([self::job('mem:docs', 'docs')])->check()['issues'][0];
        self::assertStringEndsWith(
            ': lock busy. It has never succeeded. The task did not run: its lock could not be acquired.',
            $issue,
        );
        $issue = $this->check($jobs)->check()['issues'][0];
        self::assertMatchesRegularExpression('/: \(no error message\)\. Last succeeded 1 h ago\.$/', $issue);
    }

    public function testStoredTaskLabelAndPhases(): void
    {
        $jobs = [self::job('db:docs_sync_recover', 'docs_sync_recover', 'database')];
        $this->recordFailure('db:docs_sync_recover', 'docs_sync_recover', 'database', 'lock stuck', 'release', time());
        $issue = $this->check($jobs)->check()['issues'][0];
        self::assertStringStartsWith('docs_sync_recover (stored task) failed ', $issue);
        self::assertStringEndsWith(' The task ran, but its lock could not be released.', $issue);

        $this->recordFailure('db:docs_sync_recover', 'docs_sync_recover', 'database', 'no lock', 'acquire', time() + 1);
        $issue = $this->check($jobs)->check()['issues'][0];
        self::assertStringEndsWith(' The task did not run: its lock could not be acquired.', $issue);
    }

    public function testRemovedOrRenamedTaskRecordIsIgnored(): void
    {
        $this->recordFailure('mem:old_name', 'old_name', 'config', 'boom', 'run', time());

        $result = $this->check([self::job('mem:new_name', 'new_name')])->check();

        self::assertSame('ok', $result['status']);
    }

    public function testDisabledStoredTaskRecordIsIgnored(): void
    {
        // A disabled stored task is not in the inventory at all.
        $this->recordFailure('db:paused', 'paused', 'database', 'boom', 'run', time());

        self::assertSame('ok', $this->check([])->check()['status']);
    }

    public function testSameNamedConfigAndStoredTasksTrackedSeparately(): void
    {
        $this->recordFailure('db:x', 'x', 'database', 'boom', 'run', time());
        $this->store()->record('mem:x', 'x', 'config', ['ok' => true, 'finished_us' => time() * 1_000_000]);

        $result = $this->check([
            self::job('db:x', 'x', 'database'),
            self::job('mem:x', 'x'),
        ])->check();

        self::assertCount(1, $result['issues']);
        self::assertStringStartsWith('x (stored task) failed ', $result['issues'][0]);
    }

    public function testAmbiguousTasksAreGroupedById(): void
    {
        $sameName = [self::job('mem:x', 'x', 'config', true), self::job('mem:x', 'x', 'config', true)];
        $sameId = [
            self::job('mem:nightly', 'backup', 'config', true),
            self::job('mem:nightly', 'prune', 'config', true),
        ];
        $tail = ' scheduled tasks share the id ';
        $copy = ", so their failures can't be tracked. Give each a unique `id` in config/schedule.php.";

        $issues = $this->check($sameName)->check()['issues'];
        self::assertSame(["2{$tail}mem:x (x, x){$copy}"], $issues);

        $issues = $this->check($sameId)->check()['issues'];
        self::assertSame(["2{$tail}mem:nightly (backup, prune){$copy}"], $issues);

        $result = $this->check([...$sameName, ...$sameId])->check();
        self::assertSame('warning', $result['status']);
        self::assertCount(2, $result['issues']);
    }

    public function testUnreadableInventoryIsUnknown(): void
    {
        $check = new ScheduledTasksHealthCheck(
            $this->appContext(),
            $this->store(),
            static function (): array {
                throw new \RuntimeException('no scheduled_jobs table');
            },
        );

        $result = $check->check();

        self::assertSame('unknown', $result['status']);
        self::assertSame('Scheduled task outcomes are unavailable.', $result['message']);
        self::assertSame(['no scheduled_jobs table'], $result['issues']);
    }

    public function testUnreadableOutcomeTableIsUnknown(): void
    {
        $store = new class ($this->connection()) extends SchedulerOutcomeStore {
            public function all(): array
            {
                throw new \RuntimeException('outcomes unreadable');
            }
        };
        $check = new ScheduledTasksHealthCheck($this->appContext(), $store, static fn (): array => []);

        $result = $check->check();

        self::assertSame('unknown', $result['status']);
        self::assertSame('Scheduled task outcomes are unavailable.', $result['message']);
        self::assertSame(['outcomes unreadable'], $result['issues']);
    }

    public function testHealthEndpointCarriesTheCheckAndOverallWarning(): void
    {
        $job = null;
        foreach (JobScheduler::inventory($this->appContext()) as $candidate) {
            if (!$candidate->ambiguous) {
                $job = $candidate;
                break;
            }
        }
        self::assertNotNull($job, 'config/schedule.php ships at least one usable task');
        $this->recordFailure($job->id, $job->name, $job->source, 'disk full', 'run', time());
        $token = $this->adminToken();

        $health = $this->health($token);
        $byName = array_column($health['checks'], null, 'name');
        self::assertSame('warning', $byName['scheduled_tasks']['status']);
        self::assertContains($health['status'], ['warning', 'error']);

        // Unreadable outcomes: the check is unknown, and the page is not "ok".
        $this->connection()->getPDO()->exec('ALTER TABLE ' . self::TABLE . ' RENAME TO ' . self::TABLE . '_away');
        try {
            $health = $this->health($token);
        } finally {
            $this->connection()->getPDO()->exec('ALTER TABLE ' . self::TABLE . '_away RENAME TO ' . self::TABLE);
        }
        $byName = array_column($health['checks'], null, 'name');
        self::assertSame('unknown', $byName['scheduled_tasks']['status']);
        self::assertNotSame('ok', $health['status']);
    }

    // ── helpers ────────────────────────────────────────────────────────────

    /** @param list<ResolvedJob> $jobs */
    private function check(array $jobs): ScheduledTasksHealthCheck
    {
        return new ScheduledTasksHealthCheck($this->appContext(), $this->store(), static fn (): array => $jobs);
    }

    private function store(): SchedulerOutcomeStore
    {
        return new SchedulerOutcomeStore($this->connection());
    }

    private static function job(
        string $id,
        string $name,
        string $source = 'config',
        bool $ambiguous = false,
    ): ResolvedJob {
        return new ResolvedJob($id, $name, '* * * * *', $source, $ambiguous, false, null, null, null);
    }

    private function recordFailure(
        string $id,
        string $name,
        string $source,
        string $error,
        string $phase,
        int $atSeconds,
    ): void {
        $this->store()->record($id, $name, $source, [
            'ok' => false,
            'finished_us' => $atSeconds * 1_000_000,
            'error' => $error,
            'phase' => $phase,
        ]);
    }

    private function clearOutcomes(): void
    {
        $this->connection()->getPDO()->exec('DELETE FROM ' . self::TABLE);
    }

    /** @return array<string, mixed> */
    private function health(string $token): array
    {
        $request = Request::create('/v1/admin/health', 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        ]);
        $response = $this->handle($request);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return json_decode((string) $response->getContent(), true)['data']['health'];
    }

    private function adminToken(): string
    {
        $uuid = Utils::generateNanoID(12);
        $this->connection()->table('users')->insert([
            'uuid' => $uuid,
            'username' => 'health_' . $uuid,
            'email' => $uuid . '@scheduled-health.test',
            'password' => 'x',
            'status' => 'active',
            'two_factor_enabled' => false,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->users[] = $uuid;
        $aegis = $this->container()->get(AegisPermissionProvider::class);
        self::assertTrue($aegis->assignRole($uuid, 'administrator'));
        $aegis->invalidateAllCache();
        $row = $this->connection()->table('users')->where('uuid', '=', $uuid)->first();
        $session = $this->container()->get(AuthenticationService::class)->issueSession($row);

        return (string) $session['access_token'];
    }
}
