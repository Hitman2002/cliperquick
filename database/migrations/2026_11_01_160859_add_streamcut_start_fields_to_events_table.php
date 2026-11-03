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
            $table->string('streamcut_source_path')->nullable();
            $table->string('streamcut_start_job_id', 64)->nullable();
            $table->timestamp('streamcut_started_at')->nullable();
            $table->timestamp('streamcut_start_attempted_at')->nullable();
            $table->text('streamcut_start_error')->nullable();
            $table->index(['streamcut_started_at', 'kickoff_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['streamcut_started_at', 'kickoff_at']);
            $table->dropColumn(['streamcut_source_path', 'streamcut_start_job_id', 'streamcut_started_at', 'streamcut_start_attempted_at', 'streamcut_start_error']);
        });
    }
};
