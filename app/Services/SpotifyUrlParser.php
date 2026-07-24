<?php

namespace App\Services;

use App\DTOs\SpotifyResource;

final class SpotifyUrlParser
{
    public function parse(string $url): SpotifyResource { return SpotifyResource::fromUrl($url); }
}
