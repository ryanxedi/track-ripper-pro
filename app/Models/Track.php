<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['playlist_id', 'spotify_id', 'source_provider', 'source_id', 'source_video_id', 'chapter_index', 'chapter_start_ms', 'chapter_end_ms', 'position', 'isrc', 'title', 'artists', 'album', 'album_artist', 'track_number', 'disc_number', 'release_date', 'duration_ms', 'genres', 'explicit', 'artwork_urls'])]
class Track extends Model
{
    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    public function download(): HasOne
    {
        return $this->hasOne(Download::class);
    }

    protected function casts(): array
    {
        return ['artists' => 'array', 'genres' => 'array', 'artwork_urls' => 'array', 'explicit' => 'boolean', 'release_date' => 'date'];
    }
}
