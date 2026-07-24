<?php

namespace App\Services;

use App\Models\Track;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class ArtworkDownloader
{
    public function download(Track $track): ?string
    {
        $urls = $track->artwork_urls ?? [];
        $url = end($urls);
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || ! in_array(parse_url($url, PHP_URL_SCHEME), ['https'], true)) return null;
        $options = [];
        if (is_file(config('tune-ripper.ca_cert_path'))) $options['verify'] = config('tune-ripper.ca_cert_path');
        $response = Http::withOptions($options)->timeout(30)->get($url);
        if ($response->failed()) throw new RuntimeException('Album artwork could not be downloaded.');
        $temporaryPath = config('tune-ripper.temporary_path');
        if (! is_dir($temporaryPath) && ! mkdir($temporaryPath, 0775, true) && ! is_dir($temporaryPath)) throw new RuntimeException('Temporary directory could not be created for artwork.');
        $path = tempnam($temporaryPath, 'artwork_');
        if ($path === false || file_put_contents($path, $response->body()) === false) throw new RuntimeException('Album artwork could not be saved.');
        $image = @getimagesize($path);
        if (! $image || ! in_array($image['mime'], ['image/jpeg', 'image/png'], true)) { @unlink($path); throw new RuntimeException('Album artwork is not a supported JPEG or PNG image.'); }
        return $path;
    }
}
