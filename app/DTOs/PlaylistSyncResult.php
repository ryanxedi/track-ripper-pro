<?php

namespace App\DTOs;

use App\Models\Playlist;

final readonly class PlaylistSyncResult
{
    public function __construct(
        public Playlist $playlist,
        public int $addedCount,
        public int $queuedCount,
    ) {}
}
