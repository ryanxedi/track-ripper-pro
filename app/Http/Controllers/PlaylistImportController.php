<?php
namespace App\Http\Controllers;
use App\Http\Requests\ImportPlaylistRequest;
use App\Actions\ImportSpotifyPlaylist;
use App\Services\SpotifyUrlParser;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use RuntimeException;
class PlaylistImportController extends Controller
{
    public function __invoke(ImportPlaylistRequest $request, SpotifyUrlParser $parser): JsonResponse
    {
        try { $resource = $parser->parse($request->string('url')->toString()); }
        catch (InvalidArgumentException $exception) { return response()->json(['message' => $exception->getMessage()], 422); }
        return response()->json(['resource' => ['type' => $resource->type, 'id' => $resource->id, 'url' => $resource->url]]);
    }

    public function store(ImportPlaylistRequest $request, SpotifyUrlParser $parser, ImportSpotifyPlaylist $import): JsonResponse
    {
        try {
            $resource = $parser->parse($request->string('url')->toString());
            if ($resource->type !== 'playlist') return response()->json(['message' => 'Only Spotify playlists can be imported at this stage.'], 422);
            $playlist = $import->execute($resource->id, $resource->url);
        } catch (InvalidArgumentException|RuntimeException $exception) { return response()->json(['message' => $exception->getMessage()], 422); }
        return response()->json([
            'playlist' => $playlist->playlist,
            'added_count' => $playlist->addedCount,
            'queued_count' => $playlist->queuedCount,
        ], 201);
    }
}
