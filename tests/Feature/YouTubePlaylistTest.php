<?php

namespace Tests\Feature;

use App\Enums\DownloadStatus;
use App\Jobs\ProcessDownload;
use App\Models\Playlist;
use App\Services\SyncYouTubePlaylist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class YouTubePlaylistTest extends TestCase
{
    use RefreshDatabase;

    public function test_youtube_playlist_tracks_are_imported_in_source_order_and_queued(): void
    {
        Queue::fake();
        $playlist = Playlist::create([
            'source_url' => 'https://www.youtube.com/playlist?list=PL1234567890abcdef',
            'source_type' => 'playlist',
            'source_provider' => 'youtube',
            'source_id' => 'PL1234567890abcdef',
            'name' => 'Old name',
        ]);

        $result = app(SyncYouTubePlaylist::class)->synchronize($playlist, [
            'name' => 'YouTube Mix',
            'owner' => 'Example Channel',
            'artwork_url' => 'https://i.ytimg.com/vi/first/maxresdefault.jpg',
            'entries' => [
                ['id' => 'first-video', 'title' => 'Artist - First song', 'channel' => 'Artist', 'duration' => 180, 'thumbnail' => 'https://i.ytimg.com/vi/first/maxresdefault.jpg'],
                ['id' => 'second-video', 'title' => 'Second song', 'channel' => 'Channel', 'duration' => 210, 'thumbnail' => 'https://i.ytimg.com/vi/second/maxresdefault.jpg'],
            ],
        ]);

        $this->assertSame('YouTube Mix', $result->playlist->name);
        $this->assertSame(2, $result->addedCount);
        $this->assertSame(2, $result->queuedCount);
        $this->assertDatabaseHas('tracks', ['source_provider' => 'youtube', 'source_id' => 'first-video', 'title' => 'First song', 'position' => 0]);
        $this->assertDatabaseHas('tracks', ['source_provider' => 'youtube', 'source_id' => 'second-video', 'title' => 'Second song', 'position' => 1]);
        $this->assertDatabaseHas('downloads', ['status' => DownloadStatus::Pending->value]);
        Queue::assertPushed(ProcessDownload::class, 2);
    }

    public function test_chapters_become_individual_tracks_with_download_ranges(): void
    {
        Queue::fake();
        $playlist = Playlist::create([
            'source_url' => 'https://www.youtube.com/playlist?list=PLchapters',
            'source_type' => 'playlist',
            'source_provider' => 'youtube',
            'source_id' => 'PLchapters',
            'name' => 'Long mix',
        ]);

        app(SyncYouTubePlaylist::class)->synchronize($playlist, [
            'name' => 'Long mix',
            'owner' => 'DJ',
            'artwork_url' => null,
            'entries' => [
                ['id' => 'long-video:chapter:0', 'video_id' => 'long-video', 'chapter_index' => 0, 'chapter_start' => 0, 'chapter_end' => 185.5, 'title' => 'Artist - Opening track', 'channel' => 'DJ', 'duration' => 185.5, 'thumbnail' => null],
                ['id' => 'long-video:chapter:1', 'video_id' => 'long-video', 'chapter_index' => 1, 'chapter_start' => 185.5, 'chapter_end' => 400, 'title' => 'Second track', 'channel' => 'DJ', 'duration' => 214.5, 'thumbnail' => null],
            ],
        ]);

        $this->assertDatabaseHas('tracks', ['source_id' => 'long-video:chapter:0', 'source_video_id' => 'long-video', 'chapter_index' => 0, 'chapter_start_ms' => 0, 'chapter_end_ms' => 185500, 'title' => 'Opening track']);
        $this->assertDatabaseHas('tracks', ['source_id' => 'long-video:chapter:1', 'source_video_id' => 'long-video', 'chapter_index' => 1, 'chapter_start_ms' => 185500, 'chapter_end_ms' => 400000, 'title' => 'Second track']);
    }
}
