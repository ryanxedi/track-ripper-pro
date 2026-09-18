<?php

namespace App\Actions;

use App\DTOs\PlaylistSyncResult;
use App\Models\Playlist;
use App\Services\SyncYouTubePlaylist;
use App\Services\YouTubePlaylistReader;
use Illuminate\Support\Facades\DB;

final class ImportYouTubePlaylist
{
    public function __construct(
        private YouTubePlaylistReader $youtube,
        private SyncYouTubePlaylist $sync,
    ) {}

    public function execute(string $id, string $sourceUrl): PlaylistSyncResult
    {
        $payload = $this->youtube->fetch($id);
        $playlist = DB::transaction(fn (): Playlist => Playlist::updateOrCreate(
            ['source_provider' => 'youtube', 'source_id' => $id],
            [
                'source_url' => $sourceUrl,
                'source_type' => 'playlist',
                'name' => $payload['name'],
                'owner_name' => $payload['owner'],
                'artwork_url' => $payload['artwork_url'],
            ],
        ));

        return $this->sync->synchronize($playlist, $payload);
    }
}
