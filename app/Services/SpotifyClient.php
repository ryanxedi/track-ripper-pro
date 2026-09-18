<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SpotifyClient
{
    private function token(): string
    {
        $response = Http::asForm()->withBasicAuth(config('tune-ripper.spotify.client_id'), config('tune-ripper.spotify.client_secret'))->post('https://accounts.spotify.com/api/token', ['grant_type' => 'client_credentials']);
        if ($response->failed()) throw new RuntimeException('Spotify authentication failed. Check your credentials.');
        return $response->json('access_token');
    }
    public function playlist(string $id): array
    {
        $response = Http::withToken($this->token())->get("https://api.spotify.com/v1/playlists/{$id}", ['fields' => 'id,name,owner.display_name,images,tracks.items(track(id,name,artists,album,track_number,disc_number,duration_ms,explicit,external_ids))']);
        if ($response->failed()) throw new RuntimeException('Spotify playlist could not be retrieved.');
        return $response->json();
    }
}
