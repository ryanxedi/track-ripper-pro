<?php

namespace App\Http\Controllers;

use App\Enums\DownloadStatus;
use App\Models\Download;
use App\Models\Playlist;
use App\Services\WorkerStatus;
use App\Services\YouTubeAuthenticationStatus;
use Illuminate\Http\JsonResponse;

final class DashboardController extends Controller
{
    public function __invoke(WorkerStatus $worker, YouTubeAuthenticationStatus $youtubeAuthentication): JsonResponse
    {
        $today = now()->startOfDay();
        $queueStatuses = [DownloadStatus::Pending, DownloadStatus::Searching, DownloadStatus::Ranking, DownloadStatus::Downloading, DownloadStatus::Converting, DownloadStatus::Tagging, DownloadStatus::Artwork, DownloadStatus::Moving];
        $activeStatuses = [DownloadStatus::Searching, DownloadStatus::Ranking, DownloadStatus::Downloading, DownloadStatus::Converting, DownloadStatus::Tagging, DownloadStatus::Artwork, DownloadStatus::Moving];

        return response()->json([
            'stats' => [
                'downloaded_today' => Download::where('status', DownloadStatus::Completed)->where('completed_at', '>=', $today)->count(),
                'current_downloads' => Download::whereIn('status', [DownloadStatus::Downloading, DownloadStatus::Converting, DownloadStatus::Tagging, DownloadStatus::Artwork, DownloadStatus::Moving])->count(),
                'queue_length' => Download::whereIn('status', $queueStatuses)->count(),
                'failed_downloads' => Download::where('status', DownloadStatus::Failed)->count(),
            ],
            'worker' => $worker->status(),
            'youtube_auth' => $youtubeAuthentication->status(),
            'queue' => Download::with('track')
                ->whereIn('status', $queueStatuses)
                ->orderByRaw(
                    'CASE WHEN status IN ('.implode(', ', array_fill(0, count($activeStatuses), '?')).') THEN 0 ELSE 1 END',
                    array_map(fn (DownloadStatus $status): string => $status->value, $activeStatuses),
                )
                ->oldest()
                ->get()
                ->map(fn (Download $download) => [
                'id' => $download->id,
                'title' => $download->track->title,
                'artist' => implode(', ', $download->track->artists ?? []),
                'status' => $download->status->value,
                'progress' => $download->progress,
                'score' => $download->candidate_score,
                ]),
            'completed' => Download::with('track')->where('status', DownloadStatus::Completed)->latest('completed_at')->get()->map(fn (Download $download) => [
                'id' => $download->id,
                'title' => $download->track->title,
                'artist' => implode(', ', $download->track->artists ?? []),
                'completed_at' => $download->completed_at?->toIso8601String(),
            ]),
            'failed' => Download::with('track')->where('status', DownloadStatus::Failed)->latest('updated_at')->limit(50)->get()->map(fn (Download $download) => [
                'id' => $download->id,
                'title' => $download->track->title,
                'artist' => implode(', ', $download->track->artists ?? []),
                'error_message' => $download->error_message,
                'retry_count' => $download->retry_count,
                'updated_at' => $download->updated_at?->toIso8601String(),
            ]),
            'recent_playlists' => Playlist::withCount('tracks')->latest()->limit(5)->get(['id', 'name', 'owner_name', 'artwork_url', 'track_count']),
        ], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
