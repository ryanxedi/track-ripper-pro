<?php

namespace Tests\Feature;

use App\Enums\DownloadStatus;
use App\Jobs\ProcessDownload;
use App\Models\Download;
use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PlaylistSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_queues_only_tracks_that_are_not_already_in_the_playlist(): void
    {
        Queue::fake();
        $playlistId = '7de4KSEldcOom0YrjGfSTC';
        $playlist = Playlist::create([
            'source_url' => "https://open.spotify.com/playlist/{$playlistId}",
            'source_type' => 'playlist',
            'spotify_id' => $playlistId,
            'name' => 'Shared playlist',
        ]);
        $existingTrack = Track::create([
            'playlist_id' => $playlist->id,
            'spotify_id' => 'existing-track',
            'position' => 0,
            'title' => 'Existing Song',
            'artists' => ['Existing Artist'],
        ]);
        $existingDownload = Download::create([
            'track_id' => $existingTrack->id,
            'status' => DownloadStatus::Completed,
            'file_path' => 'Existing Artist/Existing Song.mp3',
        ]);

        $this->fakeSpotifyPlaylist($playlistId, [
            $this->spotifyTrack('existing-track', 'Existing Song', 'Existing Artist'),
            $this->spotifyTrack('new-track', 'New Song', 'New Artist'),
        ]);

        $response = $this->postJson("/api/playlists/{$playlist->id}/sync");

        $response->assertOk()->assertJsonPath('added_count', 1)->assertJsonPath('queued_count', 1);
        $this->assertDatabaseHas('tracks', ['playlist_id' => $playlist->id, 'spotify_id' => 'existing-track', 'position' => 0]);
        $this->assertDatabaseHas('tracks', ['playlist_id' => $playlist->id, 'spotify_id' => 'new-track', 'position' => 1]);
        $this->assertDatabaseHas('downloads', ['track_id' => $existingTrack->id, 'status' => DownloadStatus::Completed->value]);
        $this->assertDatabaseHas('playlists', ['id' => $playlist->id, 'track_count' => 2]);
        Queue::assertPushed(ProcessDownload::class, fn (ProcessDownload $job): bool => $job->downloadId !== $existingDownload->id);

        $response = $this->postJson("/api/playlists/{$playlist->id}/sync");

        $response->assertOk()->assertJsonPath('added_count', 0)->assertJsonPath('queued_count', 0);
        Queue::assertPushedTimes(ProcessDownload::class, 1);
    }

    public function test_sync_imports_tracks_from_every_spotify_page(): void
    {
        Queue::fake();
        $playlistId = '3de4KSEldcOom0YrjGfSTC';
        $playlist = Playlist::create([
            'source_url' => "https://open.spotify.com/playlist/{$playlistId}",
            'source_type' => 'playlist',
            'spotify_id' => $playlistId,
            'name' => 'Large playlist',
        ]);
        $tracks = array_map(
            fn (int $number): array => $this->spotifyTrack("track-{$number}", "Song {$number}", 'Test Artist'),
            range(1, 169),
        );

        $this->fakeSpotifyPlaylist($playlistId, $tracks);

        $response = $this->postJson("/api/playlists/{$playlist->id}/sync");

        $response->assertOk()
            ->assertJsonPath('added_count', 169)
            ->assertJsonPath('queued_count', 169);
        $this->assertDatabaseCount('tracks', 169);
        $this->assertDatabaseHas('playlists', ['id' => $playlist->id, 'track_count' => 169]);
        Queue::assertPushedTimes(ProcessDownload::class, 169);
    }

    private function fakeSpotifyPlaylist(string $playlistId, array $tracks): void
    {
        Process::fake([
            '*' => Process::result(json_encode([
                'id' => $playlistId,
                'name' => 'Shared playlist',
                'owner' => ['display_name' => 'Test owner'],
                'images' => [],
                'tracks' => ['items' => array_map(fn (array $track): array => ['track' => $track], $tracks)],
            ], JSON_THROW_ON_ERROR)),
        ]);
    }

    private function spotifyTrack(string $id, string $title, string $artist): array
    {
        return [
            'id' => $id,
            'name' => $title,
            'artists' => [['name' => $artist]],
            'album' => ['name' => 'Test album', 'artists' => [['name' => $artist]], 'images' => []],
            'track_number' => 1,
            'disc_number' => 1,
            'duration_ms' => 180000,
            'explicit' => false,
            'external_ids' => [],
        ];
    }
}
