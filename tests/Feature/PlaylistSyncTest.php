<?php

namespace Tests\Feature;

use App\Enums\DownloadStatus;
use App\Jobs\ProcessDownload;
use App\Models\Download;
use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
        $this->assertDatabaseHas('tracks', ['playlist_id' => $playlist->id, 'spotify_id' => 'new-track', 'position' => 0]);
        $this->assertDatabaseHas('tracks', ['playlist_id' => $playlist->id, 'spotify_id' => 'existing-track', 'position' => 1]);
        $this->assertDatabaseHas('downloads', ['track_id' => $existingTrack->id, 'status' => DownloadStatus::Completed->value]);
        $this->assertDatabaseHas('playlists', ['id' => $playlist->id, 'track_count' => 2]);
        Queue::assertPushed(ProcessDownload::class, fn (ProcessDownload $job): bool => $job->downloadId !== $existingDownload->id);

        $response = $this->postJson("/api/playlists/{$playlist->id}/sync");

        $response->assertOk()->assertJsonPath('added_count', 0)->assertJsonPath('queued_count', 0);
        Queue::assertPushedTimes(ProcessDownload::class, 1);
    }

    private function fakeSpotifyPlaylist(string $playlistId, array $tracks): void
    {
        $state = [
            'entities' => [
                'items' => [
                    "spotify:playlist:{$playlistId}" => [
                        'name' => 'Shared playlist',
                        'ownerV2' => ['data' => ['name' => 'Test owner']],
                        'images' => ['items' => []],
                        'content' => ['items' => array_map(fn (array $track): array => ['itemV2' => ['data' => $track]], $tracks)],
                    ],
                ],
            ],
        ];

        Http::fake(['https://open.spotify.com/playlist/*' => Http::response('<script id="initialState">'.base64_encode(json_encode($state)).'</script>')]);
    }

    private function spotifyTrack(string $id, string $title, string $artist): array
    {
        return [
            'uri' => "spotify:track:{$id}",
            'name' => $title,
            'artists' => ['items' => [['profile' => ['name' => $artist]]]],
            'albumOfTrack' => ['name' => 'Test album', 'coverArt' => ['sources' => []]],
            'trackNumber' => 1,
            'discNumber' => 1,
            'duration' => ['totalMilliseconds' => 180000],
            'contentRating' => ['label' => 'NONE'],
        ];
    }
}
