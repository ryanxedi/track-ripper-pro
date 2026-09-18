<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

final class WorkerStatus
{
    private const HEARTBEAT_KEY = 'tune-ripper:queue-worker:heartbeat';

    private const STARTING_KEY = 'tune-ripper:queue-worker:starting';

    private const PROCESS_ID_KEY = 'tune-ripper:queue-worker:process-id';

    private const PROCESS_IDS_KEY = 'tune-ripper:queue-worker:process-ids';

    public function heartbeat(): void
    {
        Cache::put(self::HEARTBEAT_KEY, now()->toIso8601String(), now()->addSeconds((int) config('tune-ripper.worker.heartbeat_ttl', 15)));
        $this->recordProcess(getmypid());
        Cache::forget(self::STARTING_KEY);
    }

    /** @return array{running: bool, last_heartbeat: string|null, can_start: bool, active_workers: int, desired_workers: int} */
    public function status(): array
    {
        $heartbeat = Cache::get(self::HEARTBEAT_KEY);
        $activeWorkers = count($this->activeProcessIds());

        return [
            'running' => is_string($heartbeat) || $activeWorkers > 0,
            'last_heartbeat' => is_string($heartbeat) ? $heartbeat : null,
            'can_start' => (bool) config('tune-ripper.worker.allow_web_start'),
            'active_workers' => $activeWorkers,
            'desired_workers' => (int) config('tune-ripper.worker.concurrency', 3),
        ];
    }

    public function claimStart(): bool
    {
        return Cache::add(self::STARTING_KEY, true, now()->addSeconds(20));
    }

    public function releaseStart(): void
    {
        Cache::forget(self::STARTING_KEY);
    }

    public function recordProcess(int $processId): void
    {
        if ($processId > 0) {
            $this->recordProcesses([$processId]);
        }
    }

    /** @param array<int, int> $processIds */
    public function recordProcesses(array $processIds): void
    {
        $processIds = array_values(array_unique(array_filter($processIds, fn (mixed $processId): bool => is_int($processId) && $processId > 0)));

        if ($processIds === []) {
            return;
        }

        $knownProcessIds = array_values(array_unique([...$this->knownProcessIds(), ...$processIds]));

        Cache::forever(self::PROCESS_IDS_KEY, $knownProcessIds);
        Cache::forever(self::PROCESS_ID_KEY, $knownProcessIds[array_key_last($knownProcessIds)]);
    }

    public function activeWorkerCount(): int
    {
        return count($this->activeProcessIds());
    }

    /** @return array<int, int> */
    private function activeProcessIds(): array
    {
        return array_values(array_filter($this->knownProcessIds(), fn (int $processId): bool => $this->processIsRunning($processId)));
    }

    /** @return array<int, int> */
    private function knownProcessIds(): array
    {
        $processIds = Cache::get(self::PROCESS_IDS_KEY, []);
        $legacyProcessId = Cache::get(self::PROCESS_ID_KEY);

        if (! is_array($processIds)) {
            $processIds = [];
        }

        if (is_int($legacyProcessId)) {
            $processIds[] = $legacyProcessId;
        }

        return array_values(array_unique(array_filter($processIds, fn (mixed $processId): bool => is_int($processId) && $processId > 0)));
    }

    private function processIsRunning(int $processId): bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return false;
        }

        $cacheKey = 'tune-ripper:queue-worker:process-alive:'.$processId;

        return Cache::remember($cacheKey, now()->addSeconds(5), function () use ($processId): bool {
            $result = Process::timeout(3)->run(['tasklist', '/FI', "PID eq {$processId}", '/FO', 'CSV', '/NH']);

            return $result->successful() && preg_match('/"[^\"]+","'.preg_quote((string) $processId, '/').'"/', $result->output()) === 1;
        });
    }
}
