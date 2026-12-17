<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('streamcut_kickoff_1_utc', 32)->nullable();
            $table->string('streamcut_kickoff_2_utc', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['streamcut_kickoff_1_utc', 'streamcut_kickoff_2_utc']);
        });
    }
};
