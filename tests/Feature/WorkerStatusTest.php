<?php

namespace Tests\Feature;

use App\Services\WorkerStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class WorkerStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_worker_heartbeat_is_reported_as_running(): void
    {
        config(['tune-ripper.worker.allow_web_start' => true]);

        app(WorkerStatus::class)->heartbeat();

        $status = app(WorkerStatus::class)->status();
        $this->assertTrue($status['running']);
        $this->assertTrue($status['can_start']);
        $this->assertNotNull($status['last_heartbeat']);
        $this->assertSame(3, $status['desired_workers']);
    }

    public function test_known_windows_worker_process_is_reported_as_running_while_a_job_is_active(): void
    {
        Process::fake(['*' => Process::result('"php.exe","4321","Console","1","10,000 K"')]);
        app(WorkerStatus::class)->recordProcess(4321);

        $status = app(WorkerStatus::class)->status();

        $this->assertTrue($status['running']);
        $this->assertSame(1, $status['active_workers']);
        Process::assertRan(fn ($process): bool => in_array('tasklist', $process->command, true));
    }

    public function test_web_worker_start_can_be_disabled_for_managed_environments(): void
    {
        config(['tune-ripper.worker.allow_web_start' => false]);

        $this->postJson('/api/worker/start')
            ->assertForbidden()
            ->assertJsonPath('message', 'The worker is managed by the host environment.');
    }

    public function test_web_worker_start_launches_a_detached_windows_process(): void
    {
        config(['tune-ripper.worker.allow_web_start' => true]);
        Process::fake(['*' => Process::result('1234')]);

        $this->postJson('/api/worker/start')
            ->assertOk()
            ->assertJsonPath('started', true)
            ->assertJsonPath('message', '3 queue workers are starting.');

        Process::assertRan(fn ($process): bool => str_contains(implode(' ', $process->command), 'Start-Process'));
    }
}
