<?php

namespace App\DTOs;

use InvalidArgumentException;

final readonly class SpotifyResource
{
    public function __construct(public string $type, public string $id, public string $url) {}

    public static function fromUrl(string $url): self
    {
        $parts = parse_url(trim($url));
        if (($parts['host'] ?? '') !== 'open.spotify.com') {
            throw new InvalidArgumentException('Enter a valid open.spotify.com URL.');
        }
        $segments = array_values(array_filter(explode('/', trim($parts['path'] ?? '', '/'))));
        $type = $segments[0] ?? '';
        $id = $segments[1] ?? '';
        if (!in_array($type, ['playlist', 'album', 'track'], true) || !preg_match('/^[A-Za-z0-9]{22}$/', $id)) {
            throw new InvalidArgumentException('The Spotify URL must point to a playlist, album, or track.');
        }
        return new self($type, $id, 'https://open.spotify.com/'.$type.'/'.$id);
    }
}
