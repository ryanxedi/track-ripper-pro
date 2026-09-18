<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

final class SpotifyPublicPlaylistReader
{
    /** @return array<string, mixed> */
    public function fetch(string $id): array
    {
        $result = Process::env(['PLAYWRIGHT_BROWSERS_PATH' => '0'])->timeout(120)->run([
            config('tune-ripper.spotify.browser_node_path'),
            base_path('tools/spotify-playlist-reader.mjs'),
            'https://open.spotify.com/playlist/'.$id,
        ]);

        if ($result->failed()) {
            $error = trim($result->errorOutput());

            throw new RuntimeException('Spotify playlist could not be read in the browser.'.($error !== '' ? ' '.$error : ''));
        }

        try {
            $playlist = json_decode($result->output(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('Spotify browser data was not valid JSON.', previous: $exception);
        }

        if (! is_array($playlist) || ! is_array($playlist['tracks']['items'] ?? null)) {
            throw new RuntimeException('Spotify did not return a usable playlist track list.');
        }

        return $playlist;
    }
}
