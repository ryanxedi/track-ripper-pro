<?php

namespace App\Http\Controllers;

use App\Enums\DownloadStatus;
use App\Jobs\ProcessDownload;
use App\Models\Download;
use Illuminate\Http\JsonResponse;

final class QueueController extends Controller
{
    public function retry(Download $download): JsonResponse
    {
        if (! in_array($download->status, [DownloadStatus::Failed, DownloadStatus::Cancelled], true)) return response()->json(['message' => 'Only failed or cancelled downloads can be retried.'], 422);
        $download->update(['status' => DownloadStatus::Pending, 'progress' => 0, 'error_message' => null, 'started_at' => null, 'completed_at' => null]);
        ProcessDownload::dispatch($download->id);
        return response()->json(['message' => 'Download queued again.', 'download_id' => $download->id]);
    }

    public function retryAllFailed(): JsonResponse
    {
        $downloads = Download::where('status', DownloadStatus::Failed)->get();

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
            'message' => $downloads->count().' failed '.($downloads->count() === 1 ? 'track was' : 'tracks were').' added back to the queue.',
            'count' => $downloads->count(),
        ]);
    }

    public function cancel(Download $download): JsonResponse
    {
        if (in_array($download->status, [DownloadStatus::Completed, DownloadStatus::Cancelled], true)) return response()->json(['message' => 'This download cannot be cancelled.'], 422);
        $download->update(['status' => DownloadStatus::Cancelled, 'error_message' => 'Cancelled by user.']);
        return response()->json(['message' => 'Download cancelled.', 'download_id' => $download->id]);
    }

    public function cancelRemaining(): JsonResponse
    {
        $count = Download::whereIn('status', [DownloadStatus::Pending, DownloadStatus::Failed])->update(['status' => DownloadStatus::Cancelled, 'error_message' => 'Cancelled by user.']);
        return response()->json(['message' => 'Remaining downloads cancelled.', 'count' => $count]);
    }
}
