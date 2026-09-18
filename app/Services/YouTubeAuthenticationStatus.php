<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

final class YouTubeAuthenticationStatus
{
    public function __construct(private YouTubeDlpOptions $options) {}

    /** @return array{ready: bool, source: string, message: string} */
    public function status(bool $refresh = false): array
    {
        if (! $refresh) {
            return Cache::get('youtube-auth-status', [
                'ready' => false,
                'source' => $this->sourceLabel(),
                'message' => 'YouTube access has not been verified yet.',
            ]);
        }

        Cache::forget('youtube-auth-status');

        return Cache::remember('youtube-auth-status', now()->addMinutes(2), fn (): array => $this->check());
    }

    /** @return array{ready: bool, source: string, message: string} */
    private function check(): array
    {
        $source = $this->sourceLabel();
        $result = Process::path(base_path())
            ->timeout(30)
            ->run([
                config('tune-ripper.yt_dlp_path'),
                ...$this->options->arguments(),
                '--simulate',
                '--no-playlist',
                '--no-warnings',
                '--format', 'bestaudio',
                'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            ]);

        if ($result->successful()) {
            return ['ready' => true, 'source' => $source, 'message' => 'YouTube access is ready.'];
        }

        $error = strtolower($result->errorOutput());
        $message = str_contains($error, 'sign in to confirm') || str_contains($error, 'cookies are no longer valid')
            ? 'YouTube needs a fresh sign-in before downloads can continue.'
            : 'YouTube access could not be verified. Check the sign-in and try again.';

        return ['ready' => false, 'source' => $source, 'message' => $message];
    }

    private function sourceLabel(): string
    {
        $cookiesPath = config('tune-ripper.yt_dlp_cookies_path');
        if (is_string($cookiesPath) && is_file($cookiesPath)) {
            return 'local YouTube cookie file';
        }

        $browser = (string) config('tune-ripper.yt_dlp_browser');
        $name = trim(strtok($browser, ':') ?: 'browser');

        return ucfirst($name).' browser session';
    }
}
