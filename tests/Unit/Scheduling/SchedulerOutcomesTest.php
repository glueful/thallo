<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Scheduling;

use PHPUnit\Framework\TestCase;
use Thallo\Core\Content\Scheduling\SchedulerOutcomes;

final class SchedulerOutcomesTest extends TestCase
{
    public function testOlderFailureAfterNewerSuccessStaysOk(): void
    {
        $row = $this->applyAll([self::success(200), self::failure(100, 'boom')]);

        self::assertFalse($row['failing']);
        self::assertSame(100, $row['last_failure_us']);
        self::assertSame(200, $row['last_success_us']);
    }

    public function testOlderSuccessAfterNewerFailureStaysFailing(): void
    {
        $row = $this->applyAll([self::failure(200, 'boom'), self::success(100)]);

        self::assertTrue($row['failing']);
        self::assertSame(200, $row['last_failure_us']);
        self::assertSame(100, $row['last_success_us']);
    }

    public function testEqualTimeReadsFailingInBothOrders(): void
    {
        self::assertTrue($this->applyAll([self::success(100), self::failure(100, 'boom')])['failing']);
        self::assertTrue($this->applyAll([self::failure(100, 'boom'), self::success(100)])['failing']);
    }

    /**
     * Two failures finished at the same microsecond: the verdict doesn't depend on the order they
     * are recorded in (both read failing), but the details deliberately do — the failure stored
     * first keeps its error, exception class, phase and release error.
     */
    public function testEqualTimeFailureKeepsFirstRecordedDetails(): void
    {
        $first = self::failure(100, 'first');
        $second = self::failure(100, 'second');

        $row = $this->applyAll([$first, $second]);
        self::assertSame('first', $row['last_error']);
        self::assertTrue($row['failing']);

        $row = $this->applyAll([$second, $first]);
        self::assertSame('second', $row['last_error']);
        self::assertTrue($row['failing']);
    }

    public function testLaterSuccessClears(): void
    {
        $row = $this->applyAll([self::failure(100, 'boom'), self::success(101)]);

        self::assertFalse($row['failing']);
        self::assertSame('boom', $row['last_error']);
        self::assertSame(100, $row['last_failure_us']);
        self::assertSame(101, $row['last_success_us']);
    }

    /** A failure that names no exception class or phase leaves those columns NULL, not ''. */
    public function testMissingExceptionClassAndPhaseStoreNull(): void
    {
        $row = $this->applyAll([['ok' => false, 'finished_us' => 100, 'error' => 'boom']]);
        self::assertNull($row['last_exception_class']);
        self::assertNull($row['last_failure_phase']);

        $row = $this->applyAll([
            ['ok' => false, 'finished_us' => 100, 'error' => 'boom', 'exception_class' => '', 'phase' => ''],
        ]);
        self::assertNull($row['last_exception_class']);
        self::assertNull($row['last_failure_phase']);
    }

    public function testNormalizeError(): void
    {
        self::assertSame('a b c', SchedulerOutcomes::normalizeError("a\n\n  b\tc"));
        self::assertSame(500, mb_strlen(SchedulerOutcomes::normalizeError(str_repeat('x', 600))));
    }

    /**
     * @param list<array<string, mixed>> $outcomes
     * @return array<string, mixed>
     */
    private function applyAll(array $outcomes): array
    {
        $row = [
            'job_id' => 'mem:job',
            'name' => 'job',
            'source' => 'config',
            'last_success_us' => null,
            'last_failure_us' => null,
            'last_error' => null,
            'last_exception_class' => null,
            'last_failure_phase' => null,
            'last_release_error' => null,
            'failing' => false,
        ];
        foreach ($outcomes as $outcome) {
            $row = SchedulerOutcomes::apply($row, $outcome);
        }

        return $row;
    }

    /** @return array<string, mixed> */
    private static function success(int $t): array
    {
        return ['ok' => true, 'finished_us' => $t];
    }

    /** @return array<string, mixed> */
    private static function failure(int $t, string $error): array
    {
        return [
            'ok' => false,
            'finished_us' => $t,
            'error' => $error,
            'exception_class' => \RuntimeException::class,
            'phase' => 'run',
            'release_error' => null,
        ];
    }
}
