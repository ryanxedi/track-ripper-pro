<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('playlists', function (Blueprint $table): void {
            $table->timestamp('last_synced_at')->nullable()->after('track_count');
        });

        Schema::table('tracks', function (Blueprint $table): void {
            $table->unsignedInteger('position')->nullable()->after('playlist_id')->index();
        });

        foreach (DB::table('playlists')->pluck('id') as $playlistId) {
            $position = 0;
            foreach (DB::table('tracks')->where('playlist_id', $playlistId)->orderBy('id')->pluck('id') as $trackId) {
                DB::table('tracks')->where('id', $trackId)->update(['position' => $position++]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropIndex(['position']);
            $table->dropColumn('position');
        });

        Schema::table('playlists', function (Blueprint $table): void {
            $table->dropColumn('last_synced_at');
        });
    }
};
