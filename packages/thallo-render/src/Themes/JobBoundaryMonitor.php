<?php

declare(strict_types=1);

namespace Thallo\Render\Themes;

use Glueful\Queue\Contracts\JobInterface;
use Glueful\Queue\Contracts\WorkerMonitorInterface;
use Thallo\Render\Themes\Store\ThemeResolver;

/**
 * Tells the theme resolver that a job starts, and is otherwise the monitor it wraps.
 *
 * A worker's container lives for many jobs, and recordJobStart() is the one thing the worker calls
 * before each of them. From there on the job has the themes as they are then, and keeps them to its
 * end; what the job before held is let go.
 */
final class JobBoundaryMonitor implements WorkerMonitorInterface
{
    public function __construct(
        private readonly WorkerMonitorInterface $monitor,
        private readonly ThemeResolver $themes,
    ) {
    }

    public function recordJobStart(JobInterface $job): void
    {
        $this->themes->forget();
        $this->monitor->recordJobStart($job);
    }

    public function registerWorker(string $workerUuid, array $workerData): void
    {
        $this->monitor->registerWorker($workerUuid, $workerData);
    }

    public function updateWorkerHeartbeat(string $workerUuid, array $data): void
    {
        $this->monitor->updateWorkerHeartbeat($workerUuid, $data);
    }

    public function unregisterWorker(string $workerUuid, array $finalStats = []): void
    {
        $this->monitor->unregisterWorker($workerUuid, $finalStats);
    }

    public function recordJobSuccess(JobInterface $job, float $processingTime): void
    {
        $this->monitor->recordJobSuccess($job, $processingTime);
    }

    public function recordJobFailure(JobInterface $job, \Exception $exception, float $processingTime): void
    {
        $this->monitor->recordJobFailure($job, $exception, $processingTime);
    }

    public function getActiveWorkers(): array
    {
        return $this->monitor->getActiveWorkers();
    }

    public function cleanupOldWorkers(int $daysOld = 7): bool
    {
        return $this->monitor->cleanupOldWorkers($daysOld);
    }

    public function cleanupOldMetrics(int $daysOld = 30): bool
    {
        return $this->monitor->cleanupOldMetrics($daysOld);
    }

    public function isEnabled(): bool
    {
        return $this->monitor->isEnabled();
    }
}
