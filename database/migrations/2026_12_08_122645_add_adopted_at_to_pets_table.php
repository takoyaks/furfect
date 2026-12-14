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
        Schema::table('pets', function (Blueprint $table): void {
            $table->timestamp('adopted_at')->nullable()->after('listed_at');
        });

        DB::table('pets')
            ->where('status', 'adopted')
            ->whereNull('adopted_at')
            ->update([
                'adopted_at' => DB::raw('COALESCE(updated_at, created_at)'),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pets', function (Blueprint $table): void {
            $table->dropColumn('adopted_at');
        });
    }
};
