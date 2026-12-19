<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $assignedEventIds = [];
        $assignments = DB::table('live_monitor_assignments')
            ->orderByDesc('created_at')
            ->orderByDesc('user_id')
            ->get(['user_id', 'event_id']);

        foreach ($assignments as $assignment) {
            if (isset($assignedEventIds[$assignment->event_id])) {
                DB::table('live_monitor_assignments')
                    ->where('user_id', $assignment->user_id)
                    ->where('event_id', $assignment->event_id)
                    ->delete();

                continue;
            }

            $assignedEventIds[$assignment->event_id] = true;
        }

        Schema::table('live_monitor_assignments', function (Blueprint $table): void {
            $table->unique('event_id');
        });
    }

    public function down(): void
    {
        Schema::table('live_monitor_assignments', function (Blueprint $table): void {
            $table->dropUnique(['event_id']);
        });
    }
};
