<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('playlists', function (Blueprint $table): void {
            $table->string('source_provider')->nullable()->after('source_type')->index();
            $table->string('source_id')->nullable()->after('source_provider')->index();
        });

        Schema::table('tracks', function (Blueprint $table): void {
            $table->string('source_provider')->nullable()->after('spotify_id')->index();
            $table->string('source_id')->nullable()->after('source_provider')->index();
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table): void {
            $table->dropIndex(['source_id']);
            $table->dropIndex(['source_provider']);
            $table->dropColumn(['source_provider', 'source_id']);
        });

        Schema::table('playlists', function (Blueprint $table): void {
            $table->dropIndex(['source_id']);
            $table->dropIndex(['source_provider']);
            $table->dropColumn(['source_provider', 'source_id']);
        });
    }
};
