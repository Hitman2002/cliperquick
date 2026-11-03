<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->unsignedInteger('home_club_api_id')->nullable()->after('away_team');
            $table->unsignedInteger('away_club_api_id')->nullable()->after('home_club_api_id');
            $table->unsignedInteger('competition_api_id')->nullable()->after('competition');
            $table->string('venue_image_path')->nullable()->after('competition_api_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['home_club_api_id', 'away_club_api_id', 'competition_api_id', 'venue_image_path']);
        });
    }
};
