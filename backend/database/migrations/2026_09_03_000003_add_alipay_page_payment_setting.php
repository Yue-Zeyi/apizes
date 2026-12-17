<?php

use App\Services\Settings\SystemSettingService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('system_settings')) {
            app(SystemSettingService::class)->seedDefaults();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('system_settings')) {
            \Illuminate\Support\Facades\DB::table('system_settings')
                ->where('key', 'payment.alipay.page.enabled')
                ->delete();
        }
    }
};
