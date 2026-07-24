<?php

namespace App\Jobs;

use App\Enums\DownloadStatus;
use App\Models\Download;
use App\Models\DownloadLog;
use App\Services\YouTubeDownloadProvider;
use App\Services\FinalizeDownload;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessDownload implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries = 3;
    public function __construct(public int $downloadId) {}
    public function handle(YouTubeDownloadProvider $provider, FinalizeDownload $finalizer): void
    {
        $download = Download::with('track')->findOrFail($this->downloadId);
        if ($download->status === DownloadStatus::Cancelled) return;
        $this->stage($download, DownloadStatus::Searching, 'Searching YouTube candidates.');
        $candidates = $provider->search($download->track);
        if (! $candidates) throw new \RuntimeException('No YouTube candidates matched this track.');
        $this->stage($download, DownloadStatus::Ranking, 'Ranking YouTube candidates.');
        $candidate = $candidates[0];
        $download->update(['provider' => 'youtube', 'source_id' => $candidate['id'], 'candidate_score' => $candidate['score'], 'candidate_reasons' => $candidate['reasons']]);
        $this->stage($download, DownloadStatus::Downloading, 'Downloading the selected YouTube candidate.');
        $path = $provider->download($download->track, $candidate, config('tune-ripper.temporary_path'));
        $this->stage($download, DownloadStatus::Converting, 'Preparing the downloaded audio for tagging.');
        $this->stage($download, DownloadStatus::Tagging, 'Writing ID3 metadata.');
        $this->stage($download, DownloadStatus::Artwork, 'Downloading and embedding album artwork.');
        $this->stage($download, DownloadStatus::Moving, 'Moving the finalized track into the music library.');
        $finalPath = $finalizer->execute($download, $path);
        @unlink($path);
        $download->update(['status' => DownloadStatus::Completed, 'progress' => 100, 'file_path' => $finalPath, 'completed_at' => now(), 'error_message' => null]);
        DownloadLog::create(['download_id' => $download->id, 'stage' => 'completed', 'message' => 'Download completed.', 'context' => ['candidate' => $candidate]]);
    }
    public function failed(Throwable $exception): void
    {
        $download = Download::find($this->downloadId);
        if ($download) { $download->update(['status' => DownloadStatus::Failed, 'retry_count' => $download->retry_count + 1, 'error_message' => $exception->getMessage()]); DownloadLog::create(['download_id' => $download->id, 'stage' => 'failed', 'level' => 'error', 'message' => $exception->getMessage()]); }
    }
    private function stage(Download $download, DownloadStatus $status, string $message): void
    {
        $progress = match ($status) {
            DownloadStatus::Searching => 15,
            DownloadStatus::Ranking => 25,
            DownloadStatus::Downloading => 45,
            DownloadStatus::Converting => 70,
            DownloadStatus::Tagging => 82,
            DownloadStatus::Artwork => 92,
            DownloadStatus::Moving => 97,
            default => $download->progress,
        };

        $download->update(['status' => $status, 'progress' => $progress, 'started_at' => $download->started_at ?? now()]);
        DownloadLog::create(['download_id' => $download->id, 'stage' => $status->value, 'message' => $message]);
    }
}
