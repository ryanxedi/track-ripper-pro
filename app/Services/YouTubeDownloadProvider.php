<?php

namespace App\Services;

use App\Contracts\DownloadProvider;
use App\Models\Track;
use RuntimeException;
use Symfony\Component\Process\Process;

final class YouTubeDownloadProvider implements DownloadProvider
{
    public function __construct(private YouTubeCandidateScorer $scorer) {}

    public function search(Track $track): array
    {
        $query = trim(implode(' ', $track->artists).' '.$track->title);
        $process = new Process([
            config('tune-ripper.yt_dlp_path'), ...$this->ytDlpOptions(),
            '--dump-single-json', '--flat-playlist', '--no-warnings', '--skip-download',
            '--playlist-end', (string) config('tune-ripper.search_limit'), 'ytsearch:'.$query,
        ]);
        $process->setTimeout(120);
        $process->run();
        if (! $process->isSuccessful()) throw new RuntimeException('YouTube search failed: '.trim($process->getErrorOutput()));
        $payload = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $entries = $payload['entries'] ?? [$payload];
        $candidates = [];
        foreach ($entries as $entry) {
            if (! is_array($entry) || empty($entry['id'])) continue;
            $candidate = ['id' => $entry['id'], 'url' => 'https://www.youtube.com/watch?v='.$entry['id'], 'title' => $entry['title'] ?? '', 'channel' => $entry['channel'] ?? $entry['uploader'] ?? '', 'duration' => $entry['duration'] ?? null];
            $rank = $this->scorer->score($track, $candidate);
            $candidates[] = $candidate + $rank;
        }
        usort($candidates, fn (array $left, array $right) => $right['score'] <=> $left['score']);
        return $candidates;
    }

    public function download(Track $track, array $candidate, string $temporaryPath): string
    {
        if (empty($candidate['url'])) throw new RuntimeException('The selected YouTube candidate has no URL.');
        if (! is_dir($temporaryPath) && ! mkdir($temporaryPath, 0775, true) && ! is_dir($temporaryPath)) throw new RuntimeException('Temporary download directory could not be created.');
        $outputTemplate = rtrim($temporaryPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'%(id)s.%(ext)s';
        $process = new Process([config('tune-ripper.yt_dlp_path'), ...$this->ytDlpOptions(), '--no-playlist', '--extract-audio', '--audio-format', 'mp3', '--audio-quality', config('tune-ripper.audio_quality'), '--ffmpeg-location', config('tune-ripper.ffmpeg_path'), '--output', $outputTemplate, $candidate['url']]);
        $process->setTimeout(900);
        $process->run();
        if (! $process->isSuccessful()) throw new RuntimeException('YouTube download failed: '.trim($process->getErrorOutput()));
        $files = glob(rtrim($temporaryPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$candidate['id'].'.mp3');
        if (! $files) throw new RuntimeException('yt-dlp completed without producing an MP3 file.');
        return $files[0];
    }

    /** @return list<string> */
    private function ytDlpOptions(): array
    {
        $options = [];

        if ($browser = config('tune-ripper.yt_dlp_browser')) {
            $options[] = '--cookies-from-browser';
            $options[] = $browser;
        }

        if ($runtime = config('tune-ripper.yt_dlp_js_runtime')) {
            $options[] = '--js-runtimes';
            $options[] = $runtime;
        }

        if ($components = config('tune-ripper.yt_dlp_remote_components')) {
            $options[] = '--remote-components';
            $options[] = $components;
        }

        return $options;
    }
}
