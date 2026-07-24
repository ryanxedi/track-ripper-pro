<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
#[Fillable(['source_url', 'source_type', 'spotify_id', 'name', 'owner_name', 'artwork_url', 'track_count'])]
class Playlist extends Model { public function tracks(): HasMany { return $this->hasMany(Track::class); } }
