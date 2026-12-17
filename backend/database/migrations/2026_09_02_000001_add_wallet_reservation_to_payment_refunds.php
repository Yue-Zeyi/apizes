<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payment_refunds', 'wallet_reserved')) {
            Schema::table('payment_refunds', function (Blueprint $table): void {
                $table->boolean('wallet_reserved')
                    ->default(false)
                    ->after('status')
                    ->comment('充值退款金额是否已在用户钱包中预占');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_refunds', 'wallet_reserved')) {
            Schema::table('payment_refunds', function (Blueprint $table): void {
                $table->dropColumn('wallet_reserved');
            });
        }
    }
};
