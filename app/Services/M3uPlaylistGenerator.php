<?php

namespace App\Services;

use App\Enums\DownloadStatus;
use App\Models\Playlist;

final class M3uPlaylistGenerator
{
    public function generate(Playlist $playlist): string
    {
        $playlist->loadMissing(['tracks.download']);

        $lines = [
            '#EXTM3U',
            '# Track Ripper Pro: '.$this->clean($playlist->name),
        ];

        foreach ($playlist->tracks as $track) {
            $download = $track->download;

            if (! $download || $download->status !== DownloadStatus::Completed || blank($download->file_path)) {
                continue;
            }

            $duration = $track->duration_ms ? (int) round($track->duration_ms / 1000) : -1;
            $artist = implode(', ', $track->artists ?? []);
            $lines[] = '#EXTINF:'.$duration.','.$this->clean($artist.' - '.$track->title);
            $lines[] = $this->exportPath($download->file_path);
        }

        return implode("\r\n", $lines)."\r\n";
    }

    private function exportPath(string $filePath): string
    {
        $libraryPath = rtrim(str_replace('\\', '/', (string) config('tune-ripper.music_library_path')), '/');
        $exportLibraryPath = rtrim(str_replace('\\', '/', (string) (config('tune-ripper.m3u_library_path') ?: $libraryPath)), '/');
        $normalizedFilePath = str_replace('\\', '/', $filePath);

        if (str_starts_with(strtolower($normalizedFilePath), strtolower($libraryPath.'/'))) {
            $relativePath = ltrim(substr($normalizedFilePath, strlen($libraryPath)), '/');
            $normalizedFilePath = $exportLibraryPath.'/'.$relativePath;
        }

        return $this->formatPath($normalizedFilePath);
    }

    private function formatPath(string $path): string
    {
        if (preg_match('/^[A-Za-z]:\//', $path)) {
            return str_replace('/', '\\', $path);
        }

        return $path;
    }

    private function clean(string $value): string
    {
        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $value);

        return $clean === false ? '' : $clean;
    }
}
