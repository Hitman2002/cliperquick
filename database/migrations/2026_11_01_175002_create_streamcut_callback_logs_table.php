<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('streamcut_callback_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->uuid('delivery_id');
            $table->string('event_name')->nullable();
            $table->string('job_id', 16)->nullable();
            $table->unsignedBigInteger('seq')->nullable();
            $table->longText('payload');
            $table->json('response')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->timestamp('received_at');
            $table->index(['received_at', 'id']);
            $table->index(['event_id', 'received_at']);
        });

        DB::statement('INSERT INTO streamcut_callback_logs (event_id, delivery_id, event_name, job_id, seq, payload, http_status, received_at) SELECT event_id, id, event_name, job_id, seq, payload, 202, received_at FROM streamcut_deliveries');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('streamcut_callback_logs');
    }
};
