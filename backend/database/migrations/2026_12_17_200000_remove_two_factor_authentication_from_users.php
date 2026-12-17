<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two-factor authentication was removed from the platform. Existing
     * installations still carry the leftover columns, while fresh installs
     * import a baseline that never had them, so each drop is conditional.
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $columns = array_values(array_filter([
            'two_factor_secret',
            'two_factor_recovery_codes',
            'two_factor_confirmed_at',
            'two_factor_last_used_at',
        ], fn (string $column): bool => Schema::hasColumn('users', $column)));
        if ($columns !== []) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }

    public function down(): void
    {
        // The feature no longer exists, so restoring its columns is meaningless.
    }
};
