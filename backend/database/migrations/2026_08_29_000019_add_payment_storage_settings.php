<?php

use App\Services\Settings\SystemSettingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The settings service owns the canonical definitions and defaults. Seed
     * them here as well so a deployment gets the new payment/storage fields
     * before the admin page is opened for the first time.
     */
    public function up(): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        app(SystemSettingService::class)->seedDefaults();
    }

    public function down(): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        \Illuminate\Support\Facades\DB::table('system_settings')
            ->where(function ($query): void {
                $query->where('key', 'like', 'payment.alipay.%')
                    ->orWhere('key', 'like', 'payment.wechat.%')
                    ->orWhere('key', 'like', 'storage.s3_%')
                    ->orWhere('key', 'storage.object_provider');
            })
            ->delete();
    }
};
