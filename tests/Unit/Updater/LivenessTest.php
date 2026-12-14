<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Updater;

use PHPUnit\Framework\TestCase;
use Thallo\Core\Updater\Liveness;
use Thallo\Core\Updater\Paths;

/** @requires extension posix */
final class LivenessTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/thallo-live-' . bin2hex(random_bytes(4));
        mkdir($this->base . '/storage/framework/updates', 0777, true);
        mkdir($this->base . '/.thallo-update', 0700);
    }

    protected function tearDown(): void
    {
        $this->killGrandchild();
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function testAGrandchildKeepsTheOperationAlive(): void
    {
        $op = $this->runStandIn('sleep 30');
        $paths = new Paths($this->base);
        self::assertNull(Liveness::claimIfDead($op, $paths), 'the grandchild holds the lock and the group');
        self::assertTrue($this->killGrandchild());
        $this->waitUntil(fn () => !Liveness::groupAlive($op['pgid']));
        self::assertNotNull(Liveness::claimIfDead($op, $paths), 'dead only once every descendant is gone');
    }

    public function testAGrandchildThatClosedTheLockStillKeepsItAliveThroughTheGroup(): void
    {
        $op = $this->runStandIn('sh -c "exec 3>&-; sleep 30"');
        self::assertNull(Liveness::claimIfDead($op, new Paths($this->base)), 'the process group still has a member');
    }

    public function testAKilledRecoveryRunnerWithASurvivingGrandchildIsStillAlive(): void
    {
        // A first run died; its group is long gone. A recovery runner claims with ITS OWN group,
        // starts a grandchild and is killed. Liveness must follow the recovery runner's group.
        $paths = new Paths($this->base);
        $ops = new \Thallo\Core\Updater\OperationStore($paths, static fn (): int => 1);
        $token = bin2hex(random_bytes(32));
        $op = $ops->start('2', '1', 'u', hash('sha256', $token));
        $dead = $ops->claim($op['id'], 1, 999_999); // a group that does not exist
        $ops->finish($op['id'], $dead['owner'], \Thallo\Core\Updater\Status::RECOVERY_REQUIRED);
        self::assertTrue($ops->requestRecovery($token, 'reopen'));
        $p = proc_open([PHP_BINARY, $this->fixture('recover-and-die.php'), $this->base], [], $pipes);
        $this->waitUntil(fn () => !proc_get_status($p)['running']
            && (int) @file_get_contents($this->base . '/grandchild.pid') > 0);
        proc_close($p);
        $now = $ops->current();
        self::assertNotSame(999_999, $now['pgid'], 'recovery recorded fresh ownership');
        self::assertNull(Liveness::claimIfDead($now, $paths), 'the grandchild keeps the recovery run alive');
        self::assertTrue($this->killGrandchild());
        $this->waitUntil(fn () => !Liveness::groupAlive($now['pgid']));
        self::assertNotNull(Liveness::claimIfDead($now, $paths));
    }

    public function testAChildIgnoringSigtermAndItsGrandchildAreStoppedWithinBounds(): void
    {
        $p = proc_open([PHP_BINARY, $this->fixture('timeout-with-grandchild.php'), $this->base], [], $pipes);
        // 2 s timeout + up to 10 s of SIGTERM grace + SIGKILL: allow 30 s, the bound the test asserts.
        $this->waitUntil(fn () => !proc_get_status($p)['running'], 600);
        $code = proc_close($p);
        self::assertSame(0, $code, (string) @file_get_contents($this->base . '/log'));
        [$code, $took] = explode(' ', trim((string) file_get_contents($this->base . '/result')));
        self::assertSame('124', $code);
        self::assertLessThan(30, (int) $took, 'termination is bounded even when SIGTERM is ignored');
        $grandchild = (int) file_get_contents($this->base . '/grandchild.pid');
        self::assertGreaterThan(0, $grandchild);
        self::assertFalse(posix_kill($grandchild, 0), 'the grandchild is gone');
    }

    public function testANotRunningOperationIsNeverDead(): void
    {
        self::assertNull(Liveness::claimIfDead(['status' => 'recovery_required', 'pgid' => 1], new Paths($this->base)));
    }

    /** @return array{status:string,pgid:int} */
    private function runStandIn(string $grandchild): array
    {
        $cmd = [PHP_BINARY, dirname(__DIR__, 2) . '/fixtures/updater/hold-and-die.php', $this->base, $grandchild];
        $p = proc_open($cmd, [], $pipes);
        // The file exists before the pid is in it, and signalling pid 0 would hit this very run.
        $this->waitUntil(fn () => !proc_get_status($p)['running']
            && (int) @file_get_contents($this->base . '/grandchild.pid') > 0);
        proc_close($p);
        return ['status' => 'running', 'pgid' => (int) file_get_contents($this->base . '/pgid')];
    }

    /** Pid 0, as an empty file reads, is the group of this very run: never signal it. */
    private function killGrandchild(): bool
    {
        $pid = (int) @file_get_contents($this->base . '/grandchild.pid');
        return $pid > 0 && @posix_kill($pid, SIGKILL);
    }

    private function fixture(string $name): string
    {
        return dirname(__DIR__, 2) . '/fixtures/updater/' . $name;
    }

    private function waitUntil(callable $ok, int $tries = 100): void
    {
        for ($i = 0; $i < $tries && !$ok(); $i++) {
            usleep(50_000);
        }
        self::assertTrue($ok(), 'timed out');
    }
}
