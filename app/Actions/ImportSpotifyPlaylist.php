<?php

namespace App\Actions;

use App\DTOs\PlaylistSyncResult;
use App\Models\Playlist;
use App\Services\SpotifyPublicPlaylistReader;
use Illuminate\Support\Facades\DB;

final class ImportSpotifyPlaylist
{
    public function __construct(
        private SpotifyPublicPlaylistReader $spotify,
        private SyncSpotifyPlaylist $sync,
    ) {}

    public function execute(string $id, string $sourceUrl): PlaylistSyncResult
    {
        $payload = $this->spotify->fetch($id);
        $playlist = DB::transaction(function () use ($id, $sourceUrl, $payload): Playlist {
            return Playlist::updateOrCreate(
                ['spotify_id' => $id],
                [
                    'source_url' => $sourceUrl,
                    'source_type' => 'playlist',
                    'source_provider' => 'spotify',
                    'source_id' => $id,
                    'name' => $payload['name'] ?? 'Spotify Playlist',
                    'owner_name' => $payload['owner']['display_name'] ?? null,
                    'artwork_url' => $payload['images'][0]['url'] ?? null,
                ],
            );
        });

        return $this->sync->synchronize($playlist, $payload);
    }
}
