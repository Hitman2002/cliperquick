<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->unsignedSmallInteger('fine_cut_before_seconds')->nullable();
            $table->unsignedSmallInteger('fine_cut_after_seconds')->nullable();
        });

        Schema::table('clips', function (Blueprint $table) {
            $table->string('context_video_path')->nullable();
            $table->unsignedInteger('context_cut_in_seconds')->nullable();
            $table->unsignedInteger('context_cut_out_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropColumn(['context_video_path', 'context_cut_in_seconds', 'context_cut_out_seconds']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['fine_cut_before_seconds', 'fine_cut_after_seconds']);
        });
    }
};
