<?php

namespace App\Http\Controllers;

use App\Models\Playlist;
use Illuminate\Http\JsonResponse;

final class PlaylistController extends Controller
{
    public function show(Playlist $playlist): JsonResponse
    {
        $playlist->load(['tracks.download']);
        return response()->json(['playlist' => $playlist]);
    }
}
