<?php

namespace App\Services;

use App\Models\Track;

final class YouTubeCandidateScorer
{
    /** @param array<string, mixed> $candidate @return array{score: float, reasons: array<int, string>} */
    public function score(Track $track, array $candidate): array
    {
        $text = mb_strtolower((string) ($candidate['title'] ?? '').' '.($candidate['channel'] ?? ''));
        $expected = mb_strtolower($track->title.' '.implode(' ', $track->artists ?? []));
        $score = 0.0; $reasons = [];
        foreach (explode(' ', preg_replace('/[^a-z0-9 ]/i', ' ', $expected)) as $word) {
            if ($word !== '' && str_contains($text, $word)) { $score += 8; }
        }
        if (isset($candidate['duration']) && $track->duration_ms) {
            $difference = abs(((int) $candidate['duration'] * 1000) - $track->duration_ms) / 1000;
            if ($difference <= 5) { $score += 25; $reasons[] = 'duration within five seconds'; }
        }
        foreach (['official artist' => 25, 'topic' => 20, 'vevo' => 15] as $signal => $points) {
            if (str_contains($text, $signal)) { $score += $points; $reasons[] = $signal.' channel'; }
        }
        foreach (['live', 'cover', 'karaoke', 'nightcore', 'bass boosted', 'slowed', 'reverb', 'remix', 'chipmunk', '8d', 'fan edit'] as $negative) {
            if (str_contains($text, $negative)) { $score -= 30; $reasons[] = 'penalty: '.$negative; }
        }
        return ['score' => $score, 'reasons' => $reasons];
    }
}
