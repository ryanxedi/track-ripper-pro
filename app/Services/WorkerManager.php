<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

final class WorkerManager
{
    public function __construct(private WorkerStatus $status) {}

    /** @return array{started: bool, message: string} */
    public function start(): array
    {
        $desiredWorkers = (int) config('tune-ripper.worker.concurrency', 3);
        $activeWorkers = $this->status->activeWorkerCount();
        $workersToStart = max(0, $desiredWorkers - $activeWorkers);

        if ($workersToStart === 0) {
            return ['started' => false, 'message' => "All {$desiredWorkers} queue workers are already running."];
        }

        if (! $this->status->claimStart()) {
            return ['started' => false, 'message' => 'The queue worker is already starting.'];
        }

        try {
            $processIds = [];

            for ($worker = 0; $worker < $workersToStart; $worker++) {
                $processIds[] = $this->launchDetachedWorker();
            }

            $this->status->recordProcesses($processIds);
        } catch (RuntimeException $exception) {
            $this->status->releaseStart();

            return ['started' => false, 'message' => $exception->getMessage()];
        }

        $label = $workersToStart === 1 ? 'worker is' : 'workers are';

        return ['started' => true, 'message' => "{$workersToStart} queue {$label} starting."];
    }

    private function launchDetachedWorker(): int
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            throw new RuntimeException('Start the queue worker through your host environment on this operating system.');
        }

        $arguments = $this->windowsArgument(base_path('artisan')).' queue:work --tries=3 --timeout=0';
        $script = sprintf(
            '$worker = Start-Process -FilePath %s -ArgumentList %s -WorkingDirectory %s -WindowStyle Hidden -PassThru; if ($null -eq $worker) { exit 1 }; Write-Output $worker.Id',
            $this->powerShellLiteral(PHP_BINARY),
            $this->powerShellLiteral($arguments),
            $this->powerShellLiteral(base_path()),
        );
        $result = Process::path(base_path())
            ->timeout(10)
            ->run(['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-Command', $script]);

        if ($result->failed()) {
            $error = trim($result->errorOutput());

            throw new RuntimeException('The queue worker could not be started.'.($error !== '' ? ' '.$error : ''));
        }

        if (! preg_match('/^\s*(\d+)\s*$/m', $result->output(), $matches)) {
            throw new RuntimeException('The queue worker was started but did not return its process ID.');
        }

        return (int) $matches[1];
    }

    private function powerShellLiteral(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }

    private function windowsArgument(string $value): string
    {
        return '"'.str_replace('"', '\\"', $value).'"';
    }
}
