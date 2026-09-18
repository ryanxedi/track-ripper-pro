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
                $trackQuery->where(function ($query) use ($track) {
                    $query->where(function ($sourceQuery) use ($track) {
                        $sourceQuery->whereNotNull('source_provider')->where('source_provider', $track->source_provider)->whereNotNull('source_id')->where('source_id', $track->source_id);
                    })->orWhere(function ($spotifyQuery) use ($track) {
                        $spotifyQuery->whereNotNull('spotify_id')->where('spotify_id', $track->spotify_id);
                    })->orWhere(function ($isrcQuery) use ($track) {
                        $isrcQuery->whereNotNull('isrc')->where('isrc', $track->isrc);
                    });
                });
            });
        })->first();

        return $existing;
    }
}
