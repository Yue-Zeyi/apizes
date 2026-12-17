<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Align the built-in logistics category with the logo-derived brand
     * palette while preserving any custom colours configured by operators.
     */
    public function up(): void
    {
        DB::table('api_categories')
            ->where('code', 'logistics')
            ->whereRaw('UPPER(color) = ?', ['#087E8B'])
            ->update(['color' => '#2453A6', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('api_categories')
            ->where('code', 'logistics')
            ->whereRaw('UPPER(color) = ?', ['#2453A6'])
            ->update(['color' => '#087E8B', 'updated_at' => now()]);
    }
};
