<?php
namespace App\Actions;
use App\DTOs\SpotifyTrackData;
use App\Enums\DownloadStatus;
use App\Jobs\ProcessDownload;
use App\Models\Download;
use App\Models\Playlist;
use App\Services\SpotifyPublicPlaylistReader;
use Illuminate\Support\Facades\DB;
final class ImportSpotifyPlaylist
{
    public function __construct(private SpotifyPublicPlaylistReader $spotify) {}
    public function execute(string $id, string $sourceUrl): Playlist
    {
        $payload = $this->spotify->fetch($id);
        $playlist = DB::transaction(function () use ($payload, $id, $sourceUrl) {
            $playlist = Playlist::updateOrCreate(['spotify_id' => $id], ['source_url' => $sourceUrl, 'source_type' => 'playlist', 'name' => $payload['name'], 'owner_name' => $payload['owner']['display_name'] ?? null, 'artwork_url' => $payload['images'][0]['url'] ?? null]);
            foreach ($payload['tracks']['items'] ?? [] as $item) {
                if (!isset($item['track']['id'])) continue;
                $data = SpotifyTrackData::fromApi($item['track']);
                $track = $playlist->tracks()->updateOrCreate(['spotify_id' => $data->id], ['isrc' => $data->isrc, 'title' => $data->title, 'artists' => $data->artists, 'album' => $data->album, 'album_artist' => $data->albumArtist, 'track_number' => $data->trackNumber, 'disc_number' => $data->discNumber, 'release_date' => $data->releaseDate, 'duration_ms' => $data->durationMs, 'explicit' => $data->explicit, 'artwork_urls' => $data->artworkUrls]);
                $track->download()->firstOrCreate(['track_id' => $track->id], ['status' => 'pending']);
            }
            $playlist->update(['track_count' => $playlist->tracks()->count()]);
            return $playlist->load('tracks.download');
        });
        $playlist->tracks->each(function ($track): void {
            if ($track->download && $track->download->status === DownloadStatus::Completed) return;
            if (! $track->download) $track->download()->create(['status' => DownloadStatus::Pending]);
            ProcessDownload::dispatch($track->download()->first()->id);
        });
        return $playlist;
    }
}
