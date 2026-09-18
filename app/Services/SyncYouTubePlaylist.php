<?php

namespace App\Services;

use App\DTOs\PlaylistSyncResult;
use App\Enums\DownloadStatus;
use App\Jobs\ProcessDownload;
use App\Models\Playlist;
use App\Models\Track;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SyncYouTubePlaylist
{
    public function __construct(private YouTubePlaylistReader $youtube) {}

    public function execute(Playlist $playlist): PlaylistSyncResult
    {
        if ($playlist->source_provider !== 'youtube' || ! $playlist->source_id) {
            throw new RuntimeException('This playlist does not have a YouTube source ID.');
        }

        return $this->synchronize($playlist, $this->youtube->fetch($playlist->source_id));
    }

    public function synchronize(Playlist $playlist, array $payload): PlaylistSyncResult
    {
        $downloadIds = [];
        $addedCount = 0;
        $sourceTrackCount = 0;

        DB::transaction(function () use ($playlist, $payload, &$downloadIds, &$addedCount, &$sourceTrackCount): void {
            $playlist->update([
                'name' => $payload['name'] ?? $playlist->name,
                'owner_name' => $payload['owner'] ?? null,
                'artwork_url' => $payload['artwork_url'] ?? null,
                'source_provider' => 'youtube',
            ]);

            $existingTracks = $playlist->tracks()->with('download')->get()->filter(fn (Track $track): bool => filled($track->source_id))->keyBy('source_id');
            $orderedTracks = collect();

            foreach ($payload['entries'] ?? [] as $entry) {
                if (! is_array($entry) || blank($entry['id'] ?? null)) {
                    continue;
                }

                $sourceTrackCount++;
                $trackId = (string) $entry['id'];
                [$artist, $title] = $this->trackLabels((string) ($entry['title'] ?? 'YouTube track'), $entry['channel'] ?? null);
                $attributes = [
                    'source_provider' => 'youtube',
                    'source_id' => $trackId,
                    'source_video_id' => (string) ($entry['video_id'] ?? $trackId),
                    'chapter_index' => isset($entry['chapter_index']) ? (int) $entry['chapter_index'] : null,
                    'chapter_start_ms' => isset($entry['chapter_start']) ? (int) round((float) $entry['chapter_start'] * 1000) : null,
                    'chapter_end_ms' => isset($entry['chapter_end']) ? (int) round((float) $entry['chapter_end'] * 1000) : null,
                    'title' => $title,
                    'artists' => [$artist],
                    'album' => $playlist->name,
                    'album_artist' => $artist,
                    'duration_ms' => isset($entry['duration']) ? (int) round((float) $entry['duration'] * 1000) : null,
                    'artwork_urls' => array_values(array_filter([$entry['thumbnail'] ?? null])),
                ];

                $track = $existingTracks->get($trackId);
                if (! $track) {
                    $track = $playlist->tracks()->create(['position' => 0, ...$attributes]);
                    $addedCount++;
                    $download = $track->download()->create(['status' => DownloadStatus::Pending]);
                    $downloadIds[] = $download->id;
                } else {
                    $track->update($attributes);
                }

                $orderedTracks->push($track);
            }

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

    /** @return array{0: string, 1: string} */
    private function trackLabels(string $rawTitle, mixed $channel): array
    {
        $rawTitle = trim($rawTitle) ?: 'YouTube track';
        $artist = trim((string) $channel) ?: 'YouTube';
        $title = $rawTitle;

        if (str_contains($rawTitle, ' - ')) {
            [$possibleArtist, $possibleTitle] = explode(' - ', $rawTitle, 2);
            if (trim($possibleArtist) !== '' && trim($possibleTitle) !== '') {
                $artist = trim($possibleArtist);
                $title = trim($possibleTitle);
            }
        }

        return [$artist, $title];
    }
}
