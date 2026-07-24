<?php
namespace App\DTOs;
final readonly class SpotifyTrackData
{
    public function __construct(public string $id, public string $title, public array $artists, public ?string $album, public ?string $albumArtist, public ?int $trackNumber, public ?int $discNumber, public ?string $releaseDate, public ?int $durationMs, public ?string $isrc, public bool $explicit, public array $artworkUrls) {}
    public static function fromApi(array $data): self
    {
        $artwork = array_map(fn (array|string $image) => is_array($image) ? ($image['url'] ?? null) : $image, $data['album']['images'] ?? []);
        return new self($data['id'], $data['name'], array_map(fn (array $artist) => $artist['name'], $data['artists'] ?? []), $data['album']['name'] ?? null, $data['album']['artists'][0]['name'] ?? null, $data['track_number'] ?? null, $data['disc_number'] ?? null, $data['album']['release_date'] ?? null, $data['duration_ms'] ?? null, $data['external_ids']['isrc'] ?? null, (bool) ($data['explicit'] ?? false), array_values(array_filter($artwork)));
    }
}
