<?php

namespace Tests\Feature;

use App\Enums\DownloadStatus;
use App\Models\Download;
use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlaylistM3u8Test extends TestCase
{
    use RefreshDatabase;

    public function test_it_waits_until_every_track_is_terminal(): void
    {
        $playlist = Playlist::create(['name' => 'Export test', 'source_url' => 'https://open.spotify.com/playlist/export-test']);
        $track = Track::create(['playlist_id' => $playlist->id, 'title' => 'Still working', 'artists' => ['Artist'], 'position' => 0]);
        Download::create(['track_id' => $track->id, 'status' => DownloadStatus::Pending]);

        $this->get("/api/playlists/{$playlist->id}/m3u8")
            ->assertStatus(422)
            ->assertSee('still being processed');
    }

    public function test_it_exports_completed_tracks_in_playlist_order_and_skips_failures(): void
    {
        config(['tune-ripper.music_library_path' => 'C:/Music/Apple Music/Media']);
        $playlist = Playlist::create(['name' => 'Chopstix Radio', 'source_url' => 'https://open.spotify.com/playlist/export-test']);

        $first = Track::create(['playlist_id' => $playlist->id, 'title' => 'First Song', 'artists' => ['Artist'], 'position' => 0, 'duration_ms' => 185000]);
        $failed = Track::create(['playlist_id' => $playlist->id, 'title' => 'Missing Song', 'artists' => ['Artist'], 'position' => 1]);
        $last = Track::create(['playlist_id' => $playlist->id, 'title' => 'Last Song', 'artists' => ['Artist'], 'position' => 2]);

        Download::create(['track_id' => $first->id, 'status' => DownloadStatus::Completed, 'file_path' => 'C:/Music/Apple Music/Media/Artist/Album/01 - First Song.mp3']);
        Download::create(['track_id' => $failed->id, 'status' => DownloadStatus::Failed, 'error_message' => 'No match']);
        Download::create(['track_id' => $last->id, 'status' => DownloadStatus::Completed, 'file_path' => 'C:/Music/Apple Music/Media/Artist/Album/03 - Last Song.mp3']);

        $response = $this->get("/api/playlists/{$playlist->id}/m3u8")->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('#EXTM3U', $content);
        $this->assertStringContainsString('#EXTINF:185,Artist - First Song', $content);
        $this->assertStringNotContainsString('Missing Song', $content);
        $this->assertStringContainsString('C:\\Music\\Apple Music\\Media\\Artist\\Album\\03 - Last Song.mp3', $content);
        $this->assertLessThan(strpos($content, 'C:\\Music\\Apple Music\\Media\\Artist\\Album\\03 - Last Song.mp3'), strpos($content, 'C:\\Music\\Apple Music\\Media\\Artist\\Album\\01 - First Song.mp3'));
        $response->assertHeader('Content-Disposition', 'attachment; filename="chopstix-radio.m3u8"');
    }
}
