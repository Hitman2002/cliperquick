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
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });

        $existingUserCount = DB::table('users')->count();

        if ($existingUserCount > 0) {
            $companyId = DB::table('companies')->insertGetId([
                'name' => 'CliperQuick',
                'max_users' => max(100, $existingUserCount),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('users')->update(['company_id' => $companyId]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });
    }
};
