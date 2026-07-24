<?php

namespace App\Services;

use App\Models\Track;
use RuntimeException;
use Symfony\Component\Process\Process;

final class Mp3MetadataWriter
{
    public function __construct(private ArtworkDownloader $artwork) {}

    public function write(Track $track, string $sourcePath, string $destinationPath): void
    {
        $artworkPath = $this->artwork->download($track);
        $temporaryOutput = $destinationPath.'.'.bin2hex(random_bytes(6)).'.tmp.mp3';
        if (! is_dir(dirname($destinationPath)) && ! mkdir(dirname($destinationPath), 0775, true) && ! is_dir(dirname($destinationPath))) throw new RuntimeException('Music library folder could not be created.');
        $arguments = [config('tune-ripper.ffmpeg_path'), '-y', '-i', $sourcePath];
        if ($artworkPath) $arguments = array_merge($arguments, ['-i', $artworkPath, '-map', '0:a:0', '-map', '1:v:0', '-c:v', 'mjpeg', '-disposition:v:0', 'attached_pic']);
        else $arguments = array_merge($arguments, ['-map', '0:a:0']);
        $arguments = array_merge($arguments, ['-map_metadata', '-1', '-c:a', 'copy', '-id3v2_version', '3', '-metadata', 'title='.$track->title, '-metadata', 'artist='.implode(', ', $track->artists ?? []), '-metadata', 'album='.($track->album ?: ''), '-metadata', 'album_artist='.($track->album_artist ?: ($track->artists[0] ?? '')), '-metadata', 'track='.($track->track_number ?: ''), '-metadata', 'disc='.($track->disc_number ?: ''), '-metadata', 'date='.($track->release_date?->format('Y') ?: ''), '-metadata', 'genre='.implode(', ', $track->genres ?? []), '-metadata', 'comment=Source: Spotify metadata; YouTube provider', '-metadata', 'ISRC='.($track->isrc ?: ''), $temporaryOutput]);
        $process = new Process($arguments);
        $process->setTimeout(300);
        $process->run();
        if (! $process->isSuccessful() || ! is_file($temporaryOutput)) throw new RuntimeException('FFmpeg metadata writing failed: '.trim($process->getErrorOutput()));
        if (file_exists($destinationPath)) @unlink($destinationPath);
        if (! rename($temporaryOutput, $destinationPath)) throw new RuntimeException('Tagged MP3 could not be moved into the music library.');
        if ($artworkPath) @unlink($artworkPath);
    }
}
