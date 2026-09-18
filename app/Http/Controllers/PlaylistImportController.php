<?php

namespace App\Http\Controllers;

use App\Actions\ImportSpotifyPlaylist;
use App\Actions\ImportYouTubePlaylist;
use App\Http\Requests\ImportPlaylistRequest;
use App\Services\SpotifyUrlParser;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use RuntimeException;

class PlaylistImportController extends Controller
{
    public function __invoke(ImportPlaylistRequest $request, SpotifyUrlParser $parser): JsonResponse
    {
        try {
            $resource = $parser->parse($request->string('url')->toString());
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['resource' => ['provider' => $resource->provider, 'type' => $resource->type, 'id' => $resource->id, 'url' => $resource->url]]);
    }

    public function store(ImportPlaylistRequest $request, SpotifyUrlParser $parser, ImportSpotifyPlaylist $spotifyImport, ImportYouTubePlaylist $youtubeImport): JsonResponse
    {
        try {
            $resource = $parser->parse($request->string('url')->toString());
            if ($resource->type !== 'playlist') {
                return response()->json(['message' => 'Only playlist URLs can be imported at this stage.'], 422);
            }
            $playlist = $resource->provider === 'youtube'
                ? $youtubeImport->execute($resource->id, $resource->url)
                : $spotifyImport->execute($resource->id, $resource->url);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'playlist' => $playlist->playlist,
            'added_count' => $playlist->addedCount,
            'queued_count' => $playlist->queuedCount,
        ], 201);
    }
}
