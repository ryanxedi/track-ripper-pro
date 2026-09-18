<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['source_url', 'source_type', 'source_provider', 'source_id', 'spotify_id', 'name', 'owner_name', 'artwork_url', 'track_count', 'last_synced_at'])]
class Playlist extends Model
{
    public function tracks(): HasMany
    {
        return $this->hasMany(Track::class)->orderBy('position')->orderBy('id');
    }

    protected function casts(): array
    {
        return ['last_synced_at' => 'datetime'];
    }
}
