<?php

namespace App\Contracts;

use App\Models\Track;

interface DownloadProvider
{
    /** @return array<int, array<string, mixed>> */
    public function search(Track $track): array;
    /** @param array<string, mixed> $candidate */
    public function download(Track $track, array $candidate, string $temporaryPath, ?callable $onProgress = null): string;
}
