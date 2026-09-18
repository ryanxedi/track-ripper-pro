<?php

namespace App\Actions;

use App\DTOs\PlaylistSyncResult;
use App\DTOs\SpotifyTrackData;
use App\Enums\DownloadStatus;
use App\Jobs\ProcessDownload;
use App\Models\Playlist;
use App\Services\SpotifyPublicPlaylistReader;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SyncSpotifyPlaylist
{
    public function __construct(private SpotifyPublicPlaylistReader $spotify) {}

    public function execute(Playlist $playlist): PlaylistSyncResult
    {
        if (! $playlist->spotify_id) {
            throw new RuntimeException('This playlist does not have a Spotify source ID.');
        }

        return $this->synchronize($playlist, $this->spotify->fetch($playlist->spotify_id));
    }

    public function synchronize(Playlist $playlist, array $payload): PlaylistSyncResult
    {
        $downloadIds = [];
        $addedCount = 0;
        $sourceTrackCount = 0;

        DB::transaction(function () use ($playlist, $payload, &$downloadIds, &$addedCount, &$sourceTrackCount): void {
            $playlist->update([
                'source_provider' => 'spotify',
                'source_id' => $playlist->source_id ?: $playlist->spotify_id,
                'name' => $payload['name'] ?? $playlist->name,
                'owner_name' => $payload['owner']['display_name'] ?? null,
                'artwork_url' => $payload['images'][0]['url'] ?? null,
            ]);

            $existingTracks = $playlist->tracks()->with('download')->get()->keyBy('spotify_id');
            $orderedTracks = collect();

            foreach ($payload['tracks']['items'] ?? [] as $item) {
                if (! isset($item['track']['id'])) {
                    continue;
                }

                $sourceTrackCount++;
                $data = SpotifyTrackData::fromApi($item['track']);
                $track = $existingTracks->get($data->id);
                $attributes = [
                    'source_provider' => 'spotify',
                    'source_id' => $data->id,
                    'isrc' => $data->isrc,
                    'title' => $data->title,
                    'artists' => $data->artists,
                    'album' => $data->album,
                    'album_artist' => $data->albumArtist,
                    'track_number' => $data->trackNumber,
                    'disc_number' => $data->discNumber,
                    'release_date' => $data->releaseDate,
                    'duration_ms' => $data->durationMs,
                    'explicit' => $data->explicit,
                    'artwork_urls' => $data->artworkUrls,
                ];

                if (! $track) {
                    $track = $playlist->tracks()->create(['spotify_id' => $data->id, 'position' => 0, ...$attributes]);
                    $addedCount++;
                } else {
                    $track->update($attributes);
                }

                $orderedTracks->push($track);

                if (! $track->download) {
                    $download = $track->download()->create(['status' => DownloadStatus::Pending]);
                    $downloadIds[] = $download->id;
                }
            }

            $orderedTracks = $orderedTracks->concat(
                $existingTracks->reject(fn ($track): bool => $orderedTracks->contains('id', $track->id))->values(),
            );

            foreach ($orderedTracks as $position => $track) {
                $track->update(['position' => $position]);
            }

            $playlist->update([
                'track_count' => $sourceTrackCount,
                'last_synced_at' => now(),
            ]);
        });

        foreach ($downloadIds as $downloadId) {
            ProcessDownload::dispatch($downloadId);
        }

        return new PlaylistSyncResult(
            playlist: $playlist->fresh()->load('tracks.download'),
            addedCount: $addedCount,
            queuedCount: count($downloadIds),
        );
    }
}
