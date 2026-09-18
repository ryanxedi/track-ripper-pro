<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class YouTubeAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_youtube_auth_status_reports_the_configured_browser_before_validation(): void
    {
        Cache::forget('youtube-auth-status');
        config(['tune-ripper.yt_dlp_browser' => 'firefox:C:/Profiles/default', 'tune-ripper.yt_dlp_cookies_path' => storage_path('app/missing-cookies.txt')]);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('youtube_auth.ready', false)
            ->assertJsonPath('youtube_auth.source', 'Firefox browser session');
    }

    public function test_youtube_auth_status_can_validate_a_ready_session(): void
    {
        Cache::forget('youtube-auth-status');
        Process::fake(['*' => Process::result('')]);

        $this->getJson('/api/youtube-auth/status?refresh=1')
            ->assertOk()
            ->assertJsonPath('youtube_auth.ready', true)
            ->assertJsonPath('youtube_auth.message', 'YouTube access is ready.');
    }
}
