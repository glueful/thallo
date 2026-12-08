<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Integration\Http;

use Glueful\Auth\AuthenticationService;
use Glueful\Extensions\Aegis\AegisPermissionProvider;
use Glueful\Helpers\Utils;
use Glueful\Scheduler\JobScheduler;
use Glueful\Scheduler\ScheduleResolver;
use Symfony\Component\HttpFoundation\Request;
use Thallo\Core\Content\Scheduling\SchedulerOutcomeStore;
use Thallo\Core\Http\Controllers\ScheduledTasksController;
use Thallo\Core\Http\DTOs\Responses\ScheduledTaskData;
use Thallo\Core\Http\DTOs\Responses\ScheduledTaskListData;
use Thallo\Core\Tests\Support\AppTestCase;

/**
 * Utilities › Scheduled Tasks rows carry each task's latest outcome (scheduler failures design,
 * "Scheduled Tasks page"): its stable id, last success and failure, the error while failing, and a
 * shell-safe command that re-runs it. Unreadable outcomes never take the list down.
 */
final class ScheduledTasksOutcomesApiTest extends AppTestCase
{
    private const TABLE = 'thallo_scheduler_task_outcomes';
    private const HANDLER = 'Glueful\\Queue\\Jobs\\SessionCleanupJob';
    private const RERUN = 'php glueful queue:scheduler run --job=';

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

    public function testRowsCarryOutcomeFields(): void
    {
        $job = null;
        foreach (JobScheduler::inventory($this->appContext()) as $candidate) {
            if ($candidate->source === 'config' && !$candidate->ambiguous && $candidate->configIndex !== null) {
                $job = $candidate;
                break;
            }
        }
        self::assertNotNull($job, 'config/schedule.php ships at least one usable task');
        self::assertSame('mem:' . $job->name, $job->id);
        $failedAt = time() - 120;
        $this->store()->record($job->id, $job->name, $job->source, [
            'ok' => false, 'finished_us' => $failedAt * 1_000_000, 'error' => 'disk full', 'phase' => 'run',
        ]);

        $data = $this->list();

        self::assertDataMatchesDtoShape($data, ScheduledTaskListData::class);
        self::assertFalse($data['outcomes_unavailable']);
        $row = $this->row($data['tasks'], $job->name);
        self::assertDataMatchesDtoShape($row, ScheduledTaskData::class);
        self::assertSame($job->id, $row['id']);
        self::assertTrue($row['failing']);
        self::assertSame('disk full', $row['last_error']);
        self::assertNull($row['last_success_at']);
        $iso = '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/';
        self::assertMatchesRegularExpression($iso, $row['last_failure_at']);
        self::assertSame($failedAt, (new \DateTimeImmutable($row['last_failure_at']))->getTimestamp());
        self::assertSame("php glueful queue:scheduler run --job='mem:{$job->name}'", $row['rerun_command']);
    }

    public function testRerunCommandQuotesAwkwardIds(): void
    {
        $controller = $this->controller([
            ['name' => 'awkward', 'schedule' => '* * * * *', 'handler_class' => self::HANDLER, 'id' => "it's a \$job"],
        ]);

        $row = $this->row($this->index($controller)['tasks'], 'awkward');

        self::assertSame("mem:it's a \$job", $row['id']);
        self::assertSame("php glueful queue:scheduler run --job='mem:it'\\''s a \$job'", $row['rerun_command']);
        $quoted = substr((string) $row['rerun_command'], strlen(self::RERUN));
        $echoed = shell_exec("sh -c 'printf %s \"\$@\"' _ " . $quoted);
        self::assertSame("mem:it's a \$job", $echoed);
    }

    public function testDisabledAndAmbiguousRowsHaveNoId(): void
    {
        $controller = $this->controller([
            ['name' => 'paused', 'schedule' => '* * * * *', 'handler_class' => self::HANDLER, 'enabled' => false],
            ['name' => 'twin', 'schedule' => '* * * * *', 'handler_class' => self::HANDLER],
            ['name' => 'twin', 'schedule' => '0 * * * *', 'handler_class' => self::HANDLER],
        ]);
        $this->store()->record('mem:paused', 'paused', 'config', [
            'ok' => false, 'finished_us' => time() * 1_000_000, 'error' => 'boom', 'phase' => 'run',
        ]);

        $tasks = $this->index($controller)['tasks'];

        self::assertCount(3, $tasks);
        foreach ($tasks as $row) {
            self::assertNull($row['id'], $row['name']);
            self::assertNull($row['rerun_command'], $row['name']);
            self::assertFalse($row['failing'], $row['name']);
            self::assertNull($row['last_error'], $row['name']);
            self::assertNull($row['last_failure_at'], $row['name']);
        }
    }

    /**
     * The page lists `config('schedule.jobs')` while the inventory reads the schedule file: if they
     * drift, a row whose name differs from the inventory task at its position gets no id.
     */
    public function testRowWhoseNameDiffersFromTheInventoryHasNoId(): void
    {
        $listed = [['name' => 'renamed', 'schedule' => '* * * * *', 'handler_class' => self::HANDLER]];
        $resolved = [['name' => 'original', 'schedule' => '* * * * *', 'handler_class' => self::HANDLER]];
        $this->store()->record('mem:original', 'original', 'config', [
            'ok' => false, 'finished_us' => time() * 1_000_000, 'error' => 'boom', 'phase' => 'run',
        ]);
        $controller = new ScheduledTasksController(
            $this->appContext(),
            $this->store(),
            static fn (): array => ScheduleResolver::resolve(null, $resolved),
            static fn (): array => $listed,
        );

        $row = $this->row($this->index($controller)['tasks'], 'renamed');

        self::assertNull($row['id']);
        self::assertNull($row['rerun_command']);
        self::assertFalse($row['failing']);
        self::assertNull($row['last_error']);
        self::assertNull($row['last_failure_at']);
    }

    public function testErrorHiddenOnceTaskRecovers(): void
    {
        $controller = $this->controller([
            ['name' => 'backup', 'schedule' => '* * * * *', 'handler_class' => self::HANDLER],
        ]);
        $nowUs = time() * 1_000_000;
        $this->store()->record('mem:backup', 'backup', 'config', [
            'ok' => false, 'finished_us' => $nowUs - 60_000_000, 'error' => 'disk full', 'phase' => 'run',
        ]);
        self::assertTrue($this->row($this->index($controller)['tasks'], 'backup')['failing']);

        $this->store()->record('mem:backup', 'backup', 'config', ['ok' => true, 'finished_us' => $nowUs]);
        $row = $this->row($this->index($controller)['tasks'], 'backup');

        self::assertFalse($row['failing']);
        self::assertNull($row['last_error']);
        self::assertNotNull($row['last_failure_at']);
        self::assertNotNull($row['last_success_at']);
        self::assertSame("php glueful queue:scheduler run --job='mem:backup'", $row['rerun_command']);
    }

    public function testOutcomesUnavailableStillListsTasks(): void
    {
        $store = new class ($this->connection()) extends SchedulerOutcomeStore {
            public function all(): array
            {
                throw new \RuntimeException('outcomes unreadable');
            }
        };
        $entries = [['name' => 'backup', 'schedule' => '* * * * *', 'handler_class' => self::HANDLER]];
        $controller = new ScheduledTasksController(
            $this->appContext(),
            $store,
            static fn (): array => ScheduleResolver::resolve(null, $entries),
            static fn (): array => $entries,
        );

        $response = $controller->index();

        self::assertSame(200, $response->getStatusCode());
        $data = json_decode((string) $response->getContent(), true)['data'];
        self::assertTrue($data['outcomes_unavailable']);
        $row = $this->row($data['tasks'], 'backup');
        self::assertFalse($row['failing']);
        foreach (['last_success_at', 'last_failure_at', 'last_error'] as $field) {
            self::assertNull($row[$field], $field);
        }
    }

    // ── helpers ────────────────────────────────────────────────────────────

    /** @param list<array<string, mixed>> $entries */
    private function controller(array $entries): ScheduledTasksController
    {
        return new ScheduledTasksController(
            $this->appContext(),
            $this->store(),
            static fn (): array => ScheduleResolver::resolve(null, $entries),
            static fn (): array => $entries,
        );
    }

    /** @return array<string, mixed> */
    private function index(ScheduledTasksController $controller): array
    {
        $response = $controller->index();
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return json_decode((string) $response->getContent(), true)['data'];
    }

    /**
     * @param list<array<string, mixed>> $tasks
     * @return array<string, mixed>
     */
    private function row(array $tasks, string $name): array
    {
        foreach ($tasks as $task) {
            if ($task['name'] === $name) {
                return $task;
            }
        }
        self::fail("No row for {$name}");
    }

    private function store(): SchedulerOutcomeStore
    {
        return new SchedulerOutcomeStore($this->connection());
    }

    private function clearOutcomes(): void
    {
        $this->connection()->getPDO()->exec('DELETE FROM ' . self::TABLE);
    }

    /** GET /v1/admin/scheduled-tasks as a `system.access` holder, through the kernel. */
    private function list(): array
    {
        $request = Request::create('/v1/admin/scheduled-tasks', 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->adminToken(),
        ]);
        $response = $this->handle($request);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return json_decode((string) $response->getContent(), true)['data'];
    }

    private function adminToken(): string
    {
        $uuid = Utils::generateNanoID(12);
        $this->connection()->table('users')->insert([
            'uuid' => $uuid,
            'username' => 'tasks_' . $uuid,
            'email' => $uuid . '@scheduled-tasks.test',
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
