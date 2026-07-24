<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;
    public function test_dashboard_returns_live_library_shape(): void
    {
        $this->getJson('/api/dashboard')->assertOk()->assertJsonStructure([
            'stats' => ['downloaded_today', 'current_downloads', 'queue_length', 'failed_downloads'],
            'queue',
            'recent_playlists',
        ]);
    }
}
