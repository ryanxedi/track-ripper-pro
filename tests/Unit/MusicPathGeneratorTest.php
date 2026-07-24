<?php

namespace Tests\Unit;

use App\Models\Track;
use App\Services\MusicPathGenerator;
use Tests\TestCase;

class MusicPathGeneratorTest extends TestCase
{
    public function test_it_renders_templates_and_sanitizes_windows_characters(): void
    {
        config(['tune-ripper.folder_template' => '{artist}/{album}', 'tune-ripper.filename_template' => '{track:02} - {title}.mp3']);
        $track = new Track(['artists' => ['AC/DC'], 'album' => 'Back: In Black', 'title' => 'Hells < Bells >', 'track_number' => 8]);
        $this->assertSame('ACDC/Back In Black/08 - Hells Bells.mp3', app(MusicPathGenerator::class)->relativePath($track));
    }
}
