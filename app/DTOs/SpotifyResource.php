<?php

namespace App\DTOs;

use InvalidArgumentException;

final readonly class SpotifyResource
{
    public function __construct(public string $type, public string $id, public string $url, public string $provider = 'spotify') {}

    public static function fromUrl(string $url): self
    {
        $parts = parse_url(trim($url));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        if ($host === 'youtube.com' || $host === 'm.youtube.com') {
            parse_str((string) ($parts['query'] ?? ''), $query);
            $id = (string) ($query['list'] ?? '');
            if ($id === '' || ! preg_match('/^[A-Za-z0-9_-]{1,100}$/', $id)) {
                throw new InvalidArgumentException('The YouTube URL must contain a valid playlist ID.');
            }

            if (str_starts_with(strtoupper($id), 'RD')) {
                throw new InvalidArgumentException('YouTube Mixes are generated recommendation feeds, not stable playlists. Save the tracks to a normal YouTube playlist and import that playlist instead.');
            }

            return new self('playlist', $id, 'https://www.youtube.com/playlist?list='.$id, 'youtube');
        }

        if ($host !== 'open.spotify.com') {
            throw new InvalidArgumentException('Enter a valid Spotify or YouTube playlist URL.');
        }
        $segments = array_values(array_filter(explode('/', trim($parts['path'] ?? '', '/'))));
        $type = $segments[0] ?? '';
        $id = $segments[1] ?? '';
        if (! in_array($type, ['playlist', 'album', 'track'], true) || ! preg_match('/^[A-Za-z0-9]{22}$/', $id)) {
            throw new InvalidArgumentException('The Spotify URL must point to a playlist, album, or track.');
        }

        return new self($type, $id, 'https://open.spotify.com/'.$type.'/'.$id, 'spotify');
    }
}
