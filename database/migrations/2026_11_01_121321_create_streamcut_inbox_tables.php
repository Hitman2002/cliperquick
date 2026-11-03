<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('streamcut_sport_event_id')->nullable()->unique();
        });

        Schema::create('streamcut_jobs', function (Blueprint $table) {
            $table->string('id', 16)->primary();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('sport_event_id')->nullable();
            $table->string('stage')->nullable();
            $table->string('status')->nullable();
            $table->unsignedBigInteger('last_seq')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('streamcut_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('job_id', 16);
            $table->foreign('job_id')->references('id')->on('streamcut_jobs')->cascadeOnDelete();
            $table->unsignedBigInteger('seq');
            $table->string('event_name');
            $table->json('payload');
            $table->timestamp('received_at');
            $table->index(['job_id', 'seq']);
        });

        Schema::create('streamcut_highlights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('job_id', 16);
            $table->foreign('job_id')->references('id')->on('streamcut_jobs')->cascadeOnDelete();
            $table->char('highlight_key', 64)->unique();
            $table->text('external_id');
            $table->string('group_id')->nullable();
            $table->string('variant', 32)->nullable();
            $table->unsignedBigInteger('seq');
            $table->string('state', 32);
            $table->json('payload')->nullable();
            $table->foreignId('clip_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->text('archive_error')->nullable();
            $table->timestamps();
            $table->index(['job_id', 'seq']);
            $table->index(['event_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('streamcut_highlights');
        Schema::dropIfExists('streamcut_deliveries');
        Schema::dropIfExists('streamcut_jobs');
        Schema::table('events', function (Blueprint $table) {
            $table->dropUnique(['streamcut_sport_event_id']);
            $table->dropColumn('streamcut_sport_event_id');
        });
    }
};
