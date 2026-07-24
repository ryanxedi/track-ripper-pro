<?php

namespace App\Services;

use App\Enums\DownloadStatus;
use App\Models\Download;
use App\Models\Track;

final class DuplicateDetector
{
    public function find(Track $track, string $destinationPath, int $currentDownloadId): ?Download
    {
        $existing = Download::query()->where('id', '!=', $currentDownloadId)->where('status', DownloadStatus::Completed)->where(function ($query) use ($track, $destinationPath) {
            $query->where('file_path', $destinationPath)->orWhereHas('track', function ($trackQuery) use ($track) {
                $trackQuery->where(function ($query) use ($track) { $query->whereNotNull('spotify_id')->where('spotify_id', $track->spotify_id)->orWhere(function ($query) use ($track) { $query->whereNotNull('isrc')->where('isrc', $track->isrc); }); });
            });
        })->first();
        return $existing;
    }
}
