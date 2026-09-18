<?php

namespace App\Services;

final class YouTubeDlpOptions
{
    /** @return list<string> */
    public function arguments(bool $includeBrowserCookies = true): array
    {
        $options = [];

        $cookiesPath = config('tune-ripper.yt_dlp_cookies_path');

        if ($includeBrowserCookies && is_string($cookiesPath) && is_file($cookiesPath)) {
            $options[] = '--cookies';
            $options[] = $cookiesPath;
        } elseif ($includeBrowserCookies && ($browser = config('tune-ripper.yt_dlp_browser'))) {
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

    public function usesBrowserCookies(): bool
    {
        return filled(config('tune-ripper.yt_dlp_browser')) && ! is_file((string) config('tune-ripper.yt_dlp_cookies_path'));
    }
}
