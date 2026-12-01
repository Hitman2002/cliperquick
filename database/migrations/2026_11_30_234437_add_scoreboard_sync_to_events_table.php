<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->timestampTz('scoreboard_sync_frame_utc', 3)->nullable();
            $table->unsignedInteger('scoreboard_sync_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['scoreboard_sync_frame_utc', 'scoreboard_sync_seconds']);
        });
    }
};
