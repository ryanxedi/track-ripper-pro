<?php

namespace App\Services;

use App\Contracts\DownloadProvider;
use App\Models\Track;
use RuntimeException;
use Symfony\Component\Process\Process;

final class YouTubeDownloadProvider implements DownloadProvider
{
    public function __construct(private YouTubeCandidateScorer $scorer, private YouTubeDlpOptions $options) {}

    public function search(Track $track): array
    {
        $query = trim(implode(' ', $track->artists).' '.$track->title);
        $process = new Process([
            config('tune-ripper.yt_dlp_path'), ...$this->options->arguments(),
            '--dump-single-json', '--flat-playlist', '--no-warnings', '--skip-download',
            '--playlist-end', (string) config('tune-ripper.search_limit'), 'ytsearch:'.$query,
        ]);
        $process->setTimeout(120);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new RuntimeException('YouTube search failed: '.trim($process->getErrorOutput()));
        }
        $payload = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $entries = $payload['entries'] ?? [$payload];
        $candidates = [];
        foreach ($entries as $entry) {
            if (! is_array($entry) || empty($entry['id'])) {
                continue;
            }
            $candidate = ['id' => $entry['id'], 'url' => 'https://www.youtube.com/watch?v='.$entry['id'], 'title' => $entry['title'] ?? '', 'channel' => $entry['channel'] ?? $entry['uploader'] ?? '', 'duration' => $entry['duration'] ?? null];
            $rank = $this->scorer->score($track, $candidate);
            $candidates[] = $candidate + $rank;
        }
        usort($candidates, fn (array $left, array $right) => $right['score'] <=> $left['score']);

        return $candidates;
    }

    public function download(Track $track, array $candidate, string $temporaryPath, ?callable $onProgress = null): string
    {
        if (empty($candidate['url'])) {
            throw new RuntimeException('The selected YouTube candidate has no URL.');
        }
        if (! is_dir($temporaryPath) && ! mkdir($temporaryPath, 0775, true) && ! is_dir($temporaryPath)) {
            throw new RuntimeException('Temporary download directory could not be created.');
        }
        $outputId = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) ($candidate['output_id'] ?? $candidate['id'])) ?: bin2hex(random_bytes(8));
        $outputTemplate = rtrim($temporaryPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$outputId.'.%(ext)s';
        $arguments = [config('tune-ripper.yt_dlp_path'), ...$this->options->arguments(), '--no-playlist'];
        if (! empty($candidate['section'])) {
            $arguments[] = '--download-sections';
            $arguments[] = $candidate['section'];
        }
        $arguments = array_merge($arguments, [
            '--extract-audio', '--audio-format', 'mp3', '--audio-quality', config('tune-ripper.audio_quality'),
            '--ffmpeg-location', config('tune-ripper.ffmpeg_path'), '--newline',
            '--progress-template', 'download:__TRP_PROGRESS__%(progress._percent_str)s',
            '--output', $outputTemplate, $candidate['url'],
        ]);
        $process = new Process($arguments);
        $process->setTimeout(900);
        $process->start();
        $lastProgress = -1;
        $reportProgress = function (string $output) use (&$lastProgress, $onProgress): void {
            if (! $onProgress || ! preg_match_all('/__TRP_PROGRESS__\s*([0-9]+(?:\.[0-9]+)?)%/', $output, $matches)) {
                return;
            }

            $capturedProgress = end($matches[1]);
            $progress = min(100, max(0, (int) round((float) $capturedProgress)));
            if ($progress !== $lastProgress) {
                $lastProgress = $progress;
                $onProgress($progress);
            }
        };

        while ($process->isRunning()) {
            $reportProgress($process->getIncrementalOutput());
            usleep(250000);
        }
        $reportProgress($process->getIncrementalOutput());
        if (! $process->isSuccessful()) {
            throw new RuntimeException('YouTube download failed: '.trim($process->getErrorOutput()));
        }
        $files = glob(rtrim($temporaryPath, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$outputId.'.mp3');
        if (! $files) {
            throw new RuntimeException('yt-dlp completed without producing an MP3 file.');
        }

        return $files[0];
    }
}
