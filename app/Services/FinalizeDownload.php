<?php

namespace App\Services;

use App\Models\Download;
use RuntimeException;

final class FinalizeDownload
{
    public function __construct(private MusicPathGenerator $paths, private DuplicateDetector $duplicates, private Mp3MetadataWriter $metadata) {}

    public function execute(Download $download, string $sourcePath): string
    {
        $track = $download->track;
        $destination = rtrim(config('tune-ripper.music_library_path'), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $this->paths->relativePath($track));
        $duplicate = $this->duplicates->find($track, $destination, $download->id);
        if ($duplicate) throw new RuntimeException('Duplicate recording already exists in the music library.');
        $this->metadata->write($track, $sourcePath, $destination);
        return $destination;
    }
}
