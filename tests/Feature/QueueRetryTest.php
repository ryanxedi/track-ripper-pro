<?php

namespace Tests\Feature;

use App\Enums\DownloadStatus;
use App\Jobs\ProcessDownload;
use App\Models\Download;
use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class QueueRetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_download_can_be_requeued(): void
    {
        Queue::fake();
        $playlist = Playlist::create(['name' => 'Retry test', 'source_url' => 'https://open.spotify.com/playlist/retry-test']);
        $track = Track::create(['playlist_id' => $playlist->id, 'title' => 'Failed song', 'artists' => ['Test artist']]);
        $download = Download::create(['track_id' => $track->id, 'status' => DownloadStatus::Failed, 'retry_count' => 3, 'error_message' => 'Temporary YouTube failure.']);

        $this->postJson("/api/downloads/{$download->id}/retry")
            ->assertOk()
            ->assertJsonPath('download_id', $download->id);

        $this->assertDatabaseHas('downloads', [
            'id' => $download->id,
            'status' => DownloadStatus::Pending->value,
            'retry_count' => 3,
            'error_message' => null,
        ]);
        Queue::assertPushed(ProcessDownload::class, fn (ProcessDownload $job): bool => $job->downloadId === $download->id);
    }

    public function test_all_failed_downloads_in_a_playlist_can_be_requeued(): void
    {
        Queue::fake();
        $playlist = Playlist::create(['name' => 'Playlist retry test', 'source_url' => 'https://open.spotify.com/playlist/playlist-retry-test']);
        $first = Track::create(['playlist_id' => $playlist->id, 'title' => 'First failed song', 'artists' => ['Test artist']]);
        $second = Track::create(['playlist_id' => $playlist->id, 'title' => 'Second failed song', 'artists' => ['Test artist']]);
        $otherPlaylist = Playlist::create(['name' => 'Other playlist', 'source_url' => 'https://open.spotify.com/playlist/other-playlist']);
        $otherTrack = Track::create(['playlist_id' => $otherPlaylist->id, 'title' => 'Other failed song', 'artists' => ['Test artist']]);

        $firstDownload = Download::create(['track_id' => $first->id, 'status' => DownloadStatus::Failed, 'retry_count' => 2, 'error_message' => 'Failed']);
        $secondDownload = Download::create(['track_id' => $second->id, 'status' => DownloadStatus::Failed, 'retry_count' => 1, 'error_message' => 'Failed']);
        Download::create(['track_id' => $otherTrack->id, 'status' => DownloadStatus::Failed, 'error_message' => 'Leave this alone']);

        $this->postJson("/api/playlists/{$playlist->id}/retry-failed")
            ->assertOk()
            ->assertJsonPath('count', 2);

        $this->assertDatabaseHas('downloads', ['id' => $firstDownload->id, 'status' => DownloadStatus::Pending->value, 'error_message' => null]);
        $this->assertDatabaseHas('downloads', ['id' => $secondDownload->id, 'status' => DownloadStatus::Pending->value, 'error_message' => null]);
        $this->assertDatabaseHas('downloads', ['track_id' => $otherTrack->id, 'status' => DownloadStatus::Failed->value]);
        Queue::assertPushed(ProcessDownload::class, 2);
    }

    public function test_all_failed_downloads_can_be_requeued_from_the_queue(): void
    {
        Queue::fake();
        $playlist = Playlist::create(['name' => 'Global retry test', 'source_url' => 'https://open.spotify.com/playlist/global-retry-test']);
        $firstTrack = Track::create(['playlist_id' => $playlist->id, 'title' => 'First failed song', 'artists' => ['Test artist']]);
        $secondTrack = Track::create(['playlist_id' => $playlist->id, 'title' => 'Second failed song', 'artists' => ['Test artist']]);
        $firstDownload = Download::create(['track_id' => $firstTrack->id, 'status' => DownloadStatus::Failed, 'error_message' => 'Failed']);
        $secondDownload = Download::create(['track_id' => $secondTrack->id, 'status' => DownloadStatus::Failed, 'error_message' => 'Failed']);

        $this->postJson('/api/queue/retry-failed')
            ->assertOk()
            ->assertJsonPath('count', 2);

        $this->assertDatabaseHas('downloads', ['id' => $firstDownload->id, 'status' => DownloadStatus::Pending->value, 'error_message' => null]);
        $this->assertDatabaseHas('downloads', ['id' => $secondDownload->id, 'status' => DownloadStatus::Pending->value, 'error_message' => null]);
        Queue::assertPushed(ProcessDownload::class, 2);
    }
}
