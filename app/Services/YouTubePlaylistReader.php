<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

final class YouTubePlaylistReader
{
    public function __construct(private YouTubeDlpOptions $options) {}

    /** @return array{id: string, name: string, owner: ?string, artwork_url: ?string, entries: list<array<string, mixed>>} */
    public function fetch(string $id): array
    {
        $payload = $this->runJson([
            '--dump-single-json',
            '--flat-playlist',
            '--skip-download',
            '--no-warnings',
            'https://www.youtube.com/playlist?list='.$id,
        ], 'YouTube playlist');

        $entries = [];
        $videoMetadata = [];
        foreach ($payload['entries'] ?? [] as $entry) {
            if (! is_array($entry) || blank($entry['id'] ?? null)) {
                continue;
            }

            $videoId = (string) $entry['id'];
            try {
                $video = $videoMetadata[$videoId] ??= $this->fetchVideoMetadata($videoId);
            } catch (RuntimeException) {
                // Keep unavailable/private videos importable as ordinary entries; their queue job will report the detailed failure.
                $video = [];
            }
            $chapters = $video['chapters'] ?? [];

            if (is_array($chapters) && $chapters !== []) {
                foreach ($chapters as $chapterIndex => $chapter) {
                    if (! is_array($chapter) || ! isset($chapter['start_time'], $chapter['end_time']) || $chapter['end_time'] <= $chapter['start_time']) {
                        continue;
                    }

                    $entries[] = [
                        'id' => $videoId.':chapter:'.$chapterIndex,
                        'video_id' => $videoId,
                        'chapter_index' => $chapterIndex,
                        'chapter_start' => (float) $chapter['start_time'],
                        'chapter_end' => (float) $chapter['end_time'],
                        'title' => (string) ($chapter['title'] ?? 'Chapter '.($chapterIndex + 1)),
                        'channel' => $video['channel'] ?? $video['uploader'] ?? $entry['channel'] ?? $entry['uploader'] ?? null,
                        'duration' => (float) $chapter['end_time'] - (float) $chapter['start_time'],
                        'thumbnail' => $video['thumbnail'] ?? $entry['thumbnail'] ?? null,
                    ];
                }

                continue;
            }

            $entries[] = [
                'id' => $videoId,
                'video_id' => $videoId,
                'title' => (string) ($video['title'] ?? $entry['title'] ?? 'YouTube track'),
                'channel' => $video['channel'] ?? $video['uploader'] ?? $entry['channel'] ?? $entry['uploader'] ?? null,
                'duration' => $video['duration'] ?? $entry['duration'] ?? null,
                'thumbnail' => $video['thumbnail'] ?? $entry['thumbnail'] ?? null,
            ];
        }

        return [
            'id' => $id,
            'name' => (string) ($payload['title'] ?? 'YouTube Playlist'),
            'owner' => $payload['uploader'] ?? $payload['channel'] ?? null,
            'artwork_url' => $entries[0]['thumbnail'] ?? $payload['thumbnail'] ?? null,
            'entries' => $entries,
        ];
    }

    /** @return array<string, mixed> */
    private function fetchVideoMetadata(string $videoId): array
    {
        return $this->runJson([
            '--dump-single-json',
            '--no-playlist',
            '--skip-download',
            '--no-warnings',
            'https://www.youtube.com/watch?v='.$videoId,
        ], 'YouTube video');
    }

    /** @param list<string> $arguments @return array<string, mixed> */
    private function runJson(array $arguments, string $resource): array
    {
        $process = $this->runProcess($arguments, true);
        $error = $process->getErrorOutput();

        if (! $process->isSuccessful() && $this->options->usesBrowserCookies() && str_contains(strtolower($error), 'cookies database')) {
            $process = $this->runProcess($arguments, false);
            $error = $process->getErrorOutput();
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException($resource.' could not be read: '.trim($error));
        }

        try {
            return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException($resource.' metadata was not valid JSON.', previous: $exception);
        }
    }

    /** @param list<string> $arguments */
    private function runProcess(array $arguments, bool $includeBrowserCookies): Process
    {
        $process = new Process([
            config('tune-ripper.yt_dlp_path'),
            ...$this->options->arguments($includeBrowserCookies),
            ...$arguments,
        ]);
        $process->setTimeout(300);
        $process->run();

        return $process;
    }
}
