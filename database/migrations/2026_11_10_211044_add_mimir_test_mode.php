<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mimir_test_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(false);
        });

        DB::table('mimir_test_settings')->insert(['id' => 1, 'enabled' => false]);

        Schema::table('mimir_streams', function (Blueprint $table) {
            $table->string('test_status')->nullable();
            $table->text('test_source_url')->nullable();
            $table->unsignedBigInteger('test_duration_ms')->nullable();
            $table->json('test_highlights')->nullable();
            $table->text('test_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mimir_streams', function (Blueprint $table) {
            $table->dropColumn(['test_status', 'test_source_url', 'test_duration_ms', 'test_highlights', 'test_error']);
        });

        Schema::dropIfExists('mimir_test_settings');
    }
};
