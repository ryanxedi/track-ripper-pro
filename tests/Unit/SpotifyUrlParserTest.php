<?php

namespace Tests\Unit;

use App\Services\SpotifyUrlParser;
use InvalidArgumentException;
use Tests\TestCase;

class SpotifyUrlParserTest extends TestCase
{
    public function test_it_parses_supported_spotify_urls(): void
    {
        $resource = app(SpotifyUrlParser::class)->parse('https://open.spotify.com/playlist/37i9dQZF1DXcBWIGoYBM5M?si=abc');
        $this->assertSame('playlist', $resource->type);
        $this->assertSame('37i9dQZF1DXcBWIGoYBM5M', $resource->id);
    }

    public function test_it_parses_the_supplied_playlist_url_with_tracking_parameters(): void
    {
        $resource = app(SpotifyUrlParser::class)->parse('https://open.spotify.com/playlist/7de4KSEldcOom0YrjGfSTC?si=7KcpkDPFQoG-D8dRjYsE2g&utm_source=copy-link&pi=Dpc_qQGJQkSkw');
        $this->assertSame('playlist', $resource->type);
        $this->assertSame('7de4KSEldcOom0YrjGfSTC', $resource->id);
        $this->assertSame('https://open.spotify.com/playlist/7de4KSEldcOom0YrjGfSTC', $resource->url);
        $this->assertSame('spotify', $resource->provider);
    }

    public function test_it_parses_youtube_playlist_urls(): void
    {
        $resource = app(SpotifyUrlParser::class)->parse('https://www.youtube.com/playlist?list=PL1234567890abcdef');

        $this->assertSame('playlist', $resource->type);
        $this->assertSame('PL1234567890abcdef', $resource->id);
        $this->assertSame('youtube', $resource->provider);
        $this->assertSame('https://www.youtube.com/playlist?list=PL1234567890abcdef', $resource->url);
    }

    public function test_it_rejects_unsafe_or_unsupported_urls(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(SpotifyUrlParser::class)->parse('https://example.com/playlist/not-a-spotify-id');
    }

    public function test_it_explains_that_youtube_mix_feeds_are_not_importable_playlists(): void
    {
        $this->expectExceptionMessage('YouTube Mixes are generated recommendation feeds');

        app(SpotifyUrlParser::class)->parse('https://www.youtube.com/playlist?list=RDGkCuSeftIrE');
    }
}
