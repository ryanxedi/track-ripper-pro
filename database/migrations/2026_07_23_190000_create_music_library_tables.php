<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('playlists', function (Blueprint $table) {
            $table->id(); $table->string('source_url'); $table->string('source_type')->default('playlist');
            $table->string('spotify_id')->nullable()->index(); $table->string('name'); $table->string('owner_name')->nullable();
            $table->string('artwork_url')->nullable(); $table->unsignedInteger('track_count')->default(0); $table->timestamps();
        });
        Schema::create('tracks', function (Blueprint $table) {
            $table->id(); $table->foreignId('playlist_id')->constrained()->cascadeOnDelete(); $table->string('spotify_id')->nullable()->index();
            $table->string('isrc')->nullable()->index(); $table->string('title'); $table->json('artists'); $table->string('album')->nullable();
            $table->string('album_artist')->nullable(); $table->unsignedSmallInteger('track_number')->nullable(); $table->unsignedSmallInteger('disc_number')->nullable();
            $table->date('release_date')->nullable(); $table->unsignedInteger('duration_ms')->nullable(); $table->json('genres')->nullable();
            $table->boolean('explicit')->default(false); $table->json('artwork_urls')->nullable(); $table->timestamps();
        });
        Schema::create('downloads', function (Blueprint $table) {
            $table->id(); $table->foreignId('track_id')->constrained()->cascadeOnDelete(); $table->string('status')->default('pending')->index();
            $table->unsignedTinyInteger('progress')->default(0); $table->string('provider')->nullable(); $table->string('source_id')->nullable();
            $table->decimal('candidate_score', 6, 2)->nullable(); $table->json('candidate_reasons')->nullable(); $table->string('file_path')->nullable();
            $table->unsignedInteger('retry_count')->default(0); $table->text('error_message')->nullable(); $table->timestamp('started_at')->nullable(); $table->timestamp('completed_at')->nullable(); $table->timestamps();
        });
        Schema::create('download_logs', function (Blueprint $table) {
            $table->id(); $table->foreignId('download_id')->constrained()->cascadeOnDelete(); $table->string('stage'); $table->string('level')->default('info');
            $table->text('message'); $table->json('context')->nullable(); $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('download_logs'); Schema::dropIfExists('downloads'); Schema::dropIfExists('tracks'); Schema::dropIfExists('playlists'); }
};
