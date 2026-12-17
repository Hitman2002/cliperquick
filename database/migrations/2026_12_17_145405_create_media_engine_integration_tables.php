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
        Schema::create('media_engine_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('channel_id');
            $table->string('active_channel_key')->nullable()->unique();
            $table->unsignedBigInteger('active_event_id')->nullable()->unique();
            $table->string('status');
            $table->string('last_operation_id')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->index(['event_id', 'created_at']);
        });

        Schema::create('media_engine_recording_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_engine_assignment_id')->constrained('media_engine_assignments')->cascadeOnDelete();
            $table->string('external_session_id')->unique();
            $table->string('status');
            $table->string('start_operation_id')->nullable();
            $table->string('stop_operation_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('media_engine_recording_sessions');
        Schema::dropIfExists('media_engine_assignments');
    }
};
