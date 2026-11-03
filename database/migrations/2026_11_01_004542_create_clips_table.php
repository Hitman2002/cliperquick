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
        Schema::create('clips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->boolean('is_replay')->default(false);
            $table->string('team_name')->nullable();
            $table->string('player_name')->nullable();
            $table->unsignedTinyInteger('minute')->nullable();
            $table->unsignedTinyInteger('home_score_at_clip')->nullable();
            $table->unsignedTinyInteger('away_score_at_clip')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->unsignedSmallInteger('duration_seconds');
            $table->string('video_path')->nullable();
            $table->dateTime('occurred_at')->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clips');
    }
};
