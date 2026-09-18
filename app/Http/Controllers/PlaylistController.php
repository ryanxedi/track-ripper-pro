<?php

namespace App\Http\Controllers;

use App\Actions\SyncSpotifyPlaylist;
use App\Enums\DownloadStatus;
use App\Jobs\ProcessDownload;
use App\Models\Download;
use App\Models\Playlist;
use App\Services\M3uPlaylistGenerator;
use App\Services\SyncYouTubePlaylist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use RuntimeException;

final class PlaylistController extends Controller
{
    public function show(Playlist $playlist): JsonResponse
    {
        $playlist->load(['tracks.download']);

        return response()->json(['playlist' => $playlist], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function m3u8(Playlist $playlist, M3uPlaylistGenerator $generator): Response
    {
        $playlist->loadMissing(['tracks.download']);

        $notFinished = $playlist->tracks->contains(fn ($track): bool => ! in_array($track->download?->status, [DownloadStatus::Completed, DownloadStatus::Failed], true));

        if ($notFinished) {
            return response('The playlist is still being processed.', 422);
        }

        $filename = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $playlist->name), '-_');
        $filename = $filename !== '' ? strtolower($filename) : 'playlist';

        return response($generator->generate($playlist), 200, [
            'Content-Type' => 'audio/x-mpegurl; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.m3u8"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function sync(Playlist $playlist, SyncSpotifyPlaylist $spotifySync, SyncYouTubePlaylist $youtubeSync): JsonResponse
    {
        try {
            $result = $playlist->source_provider === 'youtube'
                ? $youtubeSync->execute($playlist)
                : $spotifySync->execute($playlist);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'playlist' => $result->playlist,
            'added_count' => $result->addedCount,
            'queued_count' => $result->queuedCount,
        ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function retryFailed(Playlist $playlist): JsonResponse
    {
        $downloads = Download::query()
            ->where('status', DownloadStatus::Failed)
            ->whereHas('track', fn ($query) => $query->where('playlist_id', $playlist->id))
            ->get();

        foreach ($downloads as $download) {
            $download->update([
                'status' => DownloadStatus::Pending,
                'progress' => 0,
                'error_message' => null,
                'started_at' => null,
                'completed_at' => null,
            ]);
            ProcessDownload::dispatch($download->id);
        }

        return response()->json([
            'message' => $downloads->count().' failed '.($downloads->count() === 1 ? 'track was' : 'tracks were').' queued again.',
            'count' => $downloads->count(),
        ]);
    }
}
