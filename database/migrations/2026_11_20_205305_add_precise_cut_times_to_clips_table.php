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
            $table->unsignedInteger('cut_in_milliseconds')->nullable();
            $table->unsignedInteger('cut_out_milliseconds')->nullable();
            $table->unsignedBigInteger('cut_end_epoch_milliseconds')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table) {
            $table->dropColumn(['cut_in_milliseconds', 'cut_out_milliseconds', 'cut_end_epoch_milliseconds']);
        });
    }
};
