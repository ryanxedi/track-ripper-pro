<?php

namespace Tests\Feature;

use App\Enums\DownloadStatus;
use App\Models\Download;
use App\Models\Playlist;
use App\Models\Track;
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

    public function test_dashboard_includes_failed_download_details_for_retrying(): void
    {
        $playlist = Playlist::create(['name' => 'Retry test', 'source_url' => 'https://open.spotify.com/playlist/retry-test']);
        $track = Track::create(['playlist_id' => $playlist->id, 'title' => 'Failed song', 'artists' => ['Test artist']]);
        $download = Download::create(['track_id' => $track->id, 'status' => DownloadStatus::Failed, 'error_message' => 'YouTube download failed.']);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('failed.0.id', $download->id)
            ->assertJsonPath('failed.0.title', 'Failed song')
            ->assertJsonPath('failed.0.error_message', 'YouTube download failed.');
    }

    public function test_dashboard_substitutes_malformed_track_text_instead_of_failing(): void
    {
        $playlist = Playlist::create(['name' => 'Encoding test', 'source_url' => 'https://open.spotify.com/playlist/encoding-test']);
        $track = Track::create([
            'playlist_id' => $playlist->id,
            'title' => "Bad byte \xC3\x28",
            'artists' => ['Test artist'],
        ]);
        Download::create(['track_id' => $track->id, 'status' => DownloadStatus::Failed, 'error_message' => 'Encoding test.']);

        $this->getJson('/api/dashboard')->assertOk();
    }
}
