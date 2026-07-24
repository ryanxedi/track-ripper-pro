<?php

namespace App\Http\Controllers;

use App\Actions\SyncSpotifyPlaylist;
use App\Models\Playlist;
use Illuminate\Http\JsonResponse;
use RuntimeException;

final class PlaylistController extends Controller
{
    public function show(Playlist $playlist): JsonResponse
    {
        $playlist->load(['tracks.download']);
        return response()->json(['playlist' => $playlist]);
    }

    public function sync(Playlist $playlist, SyncSpotifyPlaylist $sync): JsonResponse
    {
        try {
            $result = $sync->execute($playlist);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'playlist' => $result->playlist,
            'added_count' => $result->addedCount,
            'queued_count' => $result->queuedCount,
        ]);
    }
}
