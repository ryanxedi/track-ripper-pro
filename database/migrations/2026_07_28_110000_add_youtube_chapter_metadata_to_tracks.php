<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->string('source_video_id')->nullable()->after('source_id')->index();
            $table->unsignedSmallInteger('chapter_index')->nullable()->after('source_video_id');
            $table->unsignedInteger('chapter_start_ms')->nullable()->after('chapter_index');
            $table->unsignedInteger('chapter_end_ms')->nullable()->after('chapter_start_ms');
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropIndex(['source_video_id']);
            $table->dropColumn(['source_video_id', 'chapter_index', 'chapter_start_ms', 'chapter_end_ms']);
        });
    }
};
