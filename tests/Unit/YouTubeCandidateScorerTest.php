<?php

namespace Tests\Unit;

use App\Models\Track;
use App\Services\YouTubeCandidateScorer;
use Tests\TestCase;

class YouTubeCandidateScorerTest extends TestCase
{
    public function test_it_prefers_an_official_duration_matched_candidate(): void
    {
        $track = new Track(['title' => 'Midnight City', 'artists' => ['M83'], 'duration_ms' => 243000]);
        $result = app(YouTubeCandidateScorer::class)->score($track, ['title' => 'M83 - Midnight City (Official Audio)', 'channel' => 'M83 Official Artist Channel', 'duration' => 243]);
        $this->assertGreaterThan(70, $result['score']);
        $this->assertContains('duration within five seconds', $result['reasons']);
    }

    public function test_it_penalises_live_covers_and_remixes(): void
    {
        $track = new Track(['title' => 'Midnight City', 'artists' => ['M83'], 'duration_ms' => 243000]);
        $result = app(YouTubeCandidateScorer::class)->score($track, ['title' => 'M83 - Midnight City Live Cover Remix', 'channel' => 'Fan Edit', 'duration' => 243]);
        $this->assertLessThan(20, $result['score']);
        $this->assertContains('penalty: live', $result['reasons']);
    }
}
