<?php

namespace App\Services;

use App\Models\Track;

final class MusicPathGenerator
{
    public function relativePath(Track $track): string
    {
        $values = [
            'artist' => $track->artists[0] ?? 'Unknown Artist',
            'artists' => implode(', ', $track->artists ?? []),
            'album' => $track->album ?: 'Unknown Album',
            'title' => $track->title,
            'track' => (string) ($track->track_number ?: 0),
            'disc' => (string) ($track->disc_number ?: 1),
        ];
        $folder = $this->render((string) config('tune-ripper.folder_template'), $values, true);
        $filename = $this->render((string) config('tune-ripper.filename_template'), $values, false);
        if (! str_ends_with(strtolower($filename), '.mp3')) $filename .= '.mp3';
        return trim($folder.'/'.$filename, '/');
    }

    private function render(string $template, array $values, bool $directories): string
    {
        $rendered = preg_replace_callback('/\{(artist|artists|album|title|track|disc)(?::(\d+))?\}/', function (array $match) use ($values): string {
            $value = $values[$match[1]] ?? '';
            if (isset($match[2])) $value = str_pad((string) ((int) $value), (int) $match[2], '0', STR_PAD_LEFT);
            return $this->sanitize((string) $value);
        }, $template) ?? $template;
        if (! $directories) return $this->sanitize($rendered);
        return implode('/', array_values(array_filter(array_map(fn (string $part) => $this->sanitize($part), preg_split('#[\\\\/]#', $rendered) ?: []))));
    }

    private function sanitize(string $value): string
    {
        $value = preg_replace('/[<>:"|?*\\\\\/\x00-\x1F]/u', '', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = trim($value, " .\t\n\r\0\x0B");
        if ($value === '') return 'Unknown';
        if (preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\..*)?$/i', $value)) return '_'.$value;
        return $value;
    }
}
