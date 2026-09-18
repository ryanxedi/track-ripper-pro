<?php

namespace Tests\Feature;

use App\Enums\DownloadStatus;
use App\Models\Download;
use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_returns_live_library_shape(): void
    {
        $this->getJson('/api/dashboard')->assertOk()->assertJsonStructure([
            'stats' => ['downloaded_today', 'current_downloads', 'queue_length', 'failed_downloads'],
            'worker' => ['running', 'last_heartbeat', 'can_start', 'active_workers', 'desired_workers'],
            'youtube_auth' => ['ready', 'source', 'message'],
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

    public function test_dashboard_returns_the_entire_queue_with_active_downloads_first(): void
    {
        $playlist = Playlist::create(['name' => 'Large queue', 'source_url' => 'https://open.spotify.com/playlist/large-queue']);

        foreach (range(1, 13) as $number) {
            $track = Track::create(['playlist_id' => $playlist->id, 'title' => "Pending {$number}", 'artists' => ['Test artist']]);
            Download::create(['track_id' => $track->id, 'status' => DownloadStatus::Pending]);
        }

        $activeTrack = Track::create(['playlist_id' => $playlist->id, 'title' => 'Active song', 'artists' => ['Test artist']]);
        $activeDownload = Download::create(['track_id' => $activeTrack->id, 'status' => DownloadStatus::Downloading, 'progress' => 45]);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonCount(14, 'queue')
            ->assertJsonPath('queue.0.id', $activeDownload->id)
            ->assertJsonPath('queue.0.status', DownloadStatus::Downloading->value);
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
