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
        Schema::table('clips', function (Blueprint $table) {
            $table->text('source_video_url')->nullable();
            $table->unsignedInteger('cut_in_seconds')->nullable();
            $table->unsignedInteger('cut_out_seconds')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropColumn(['source_video_url', 'cut_in_seconds', 'cut_out_seconds']);
        });
    }
};
