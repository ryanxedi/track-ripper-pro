<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SpotifyPublicPlaylistReader
{
    public function fetch(string $id): array
    {
        $options = [];
        if (is_file(config('tune-ripper.ca_cert_path'))) $options['verify'] = config('tune-ripper.ca_cert_path');
        $response = Http::withOptions($options)->withHeaders(['User-Agent' => 'Mozilla/5.0'])->timeout(30)->get('https://open.spotify.com/playlist/'.$id);
        if ($response->failed()) throw new RuntimeException('The public Spotify playlist page could not be retrieved.');
        if (! preg_match('/<script id="initialState"[^>]*>(.*?)<\/script>/s', $response->body(), $matches)) throw new RuntimeException('Spotify did not include playlist data in the public page.');
        $decoded = base64_decode(trim($matches[1]), true);
        if ($decoded === false) throw new RuntimeException('Spotify playlist data could not be decoded.');
        try { $state = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $exception) { throw new RuntimeException('Spotify playlist data was not valid JSON.', previous: $exception); }
        $entity = $state['entities']['items']['spotify:playlist:'.$id] ?? null;
        if (! is_array($entity)) throw new RuntimeException('Spotify playlist data was not found in the public page.');
        $items = [];
        foreach ($entity['content']['items'] ?? [] as $item) {
            $track = $item['itemV2']['data'] ?? null;
            if (! is_array($track) || empty($track['uri']) || empty($track['name'])) continue;
            $items[] = ['track' => $this->track($track)];
        }
        return ['id' => $id, 'name' => $entity['name'] ?? 'Spotify Playlist', 'owner' => ['display_name' => $entity['ownerV2']['data']['name'] ?? null], 'images' => $this->sources($entity['images']['items'][0]['sources'] ?? []), 'tracks' => ['items' => $items]];
    }

    private function track(array $track): array
    {
        return ['id' => substr((string) $track['uri'], strrpos((string) $track['uri'], ':') + 1), 'name' => $track['name'], 'artists' => array_map(fn (array $artist) => ['name' => $artist['profile']['name'] ?? 'Unknown Artist'], $track['artists']['items'] ?? []), 'album' => ['name' => $track['albumOfTrack']['name'] ?? null, 'artists' => [] , 'images' => $this->sources($track['albumOfTrack']['coverArt']['sources'] ?? [])], 'track_number' => $track['trackNumber'] ?? null, 'disc_number' => $track['discNumber'] ?? null, 'duration_ms' => $track['duration']['totalMilliseconds'] ?? null, 'explicit' => (($track['contentRating']['label'] ?? '') === 'EXPLICIT'), 'external_ids' => []];
    }

    private function sources(array $sources): array
    { return array_values(array_filter(array_map(fn (array $source) => isset($source['url']) ? ['url' => $source['url']] : null, $sources))); }
}
