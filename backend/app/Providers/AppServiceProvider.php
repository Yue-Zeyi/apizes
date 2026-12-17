<?php

namespace App\Providers;

use App\Services\Settings\SystemSettingService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Database settings override deployment defaults after the settings
        // table exists. The guard keeps migrations and first boot healthy.
        try {
            if (Schema::hasTable('system_settings')) {
                app(SystemSettingService::class)->applyToConfig();
            }
        } catch (\Throwable) {
            // Configuration loading must never make the application unusable.
        }
    }
}
