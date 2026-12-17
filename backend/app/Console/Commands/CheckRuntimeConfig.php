<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class CheckRuntimeConfig extends Command
{
    protected $signature = 'apizes:check-config {--environment= : Override the environment for validation}';

    protected $description = 'Validate production safety switches and required integration secrets';

    public function handle(): int
    {
        $environment = (string) ($this->option('environment') ?: config('app.env'));
        $errors = [];
        if ($environment === 'production') {
            if ((bool) config('app.debug')) {
                $errors[] = 'APP_DEBUG must be false in production.';
            }
            if (! str_starts_with((string) config('app.url'), 'https://')) {
                $errors[] = 'APP_URL must use HTTPS in production.';
            }
            if (config('apizes.payments.demo_enabled', false)) {
                $errors[] = 'APIZES_DEMO_PAYMENTS_ENABLED must be false in production.';
            }
            if (config('apizes.payments.enabled', true)) {
                if (config('apizes.payments.bridge_enabled', false)) {
                    $errors[] = 'APIZES_PAYMENT_BRIDGE_ENABLED must be false when native payments are enabled in production.';
                }
                if (! config('apizes.payments.alipay.enabled', false)
                    && ! config('apizes.payments.wechat.enabled', false)) {
                    $errors[] = 'At least one native payment channel must be enabled when APIZES_PAYMENTS_ENABLED is true in production.';
                }
            }
            if (config('apizes.providers.mock_enabled', false)) {
                $errors[] = 'APIZES_MOCK_PROVIDERS_ENABLED must be false in production.';
            }
            if (config('apizes.demo_seed_enabled', false)) {
                $errors[] = 'APIZES_DEMO_SEED_ENABLED must be false in production.';
            }
            if ((string) config('apizes.payments.callback_secret', '') === '') {
                $errors[] = 'APIZES_PAYMENT_CALLBACK_SECRET is required in production.';
            }
            if (! str_starts_with((string) config('app.key'), 'base64:')) {
                $errors[] = 'APP_KEY must be configured in production.';
            }
            if (config('session.secure') !== true) {
                $errors[] = 'SESSION_SECURE_COOKIE must be true in production.';
            }
            if ((string) config('session.driver') !== 'database') {
                $errors[] = 'SESSION_DRIVER must be database in production.';
            }
            if ((string) config('cache.default') !== 'redis') {
                $errors[] = 'CACHE_STORE must be redis in production.';
            }
            if ((string) config('queue.default') !== 'redis') {
                $errors[] = 'QUEUE_CONNECTION must be redis in production.';
            }
            if (config('apizes.health.heartbeat_enabled') !== true) {
                $errors[] = 'APIZES_RUNTIME_HEARTBEAT_ENABLED must be true in production.';
            }
            if ((int) config('apizes.security.password.min_length', 0) < 12) {
                $errors[] = 'APIZES_PASSWORD_MIN_LENGTH must be at least 12 in production.';
            }
            $heartbeatFreshSeconds = (int) config('apizes.health.heartbeat_fresh_seconds', 0);
            $heartbeatTtlSeconds = (int) config('apizes.health.heartbeat_ttl_seconds', 0);
            if ($heartbeatFreshSeconds < 60 || $heartbeatFreshSeconds > 600) {
                $errors[] = 'APIZES_RUNTIME_HEARTBEAT_FRESH_SECONDS must be between 60 and 600 in production.';
            }
            if ($heartbeatTtlSeconds <= $heartbeatFreshSeconds) {
                $errors[] = 'APIZES_RUNTIME_HEARTBEAT_TTL_SECONDS must be greater than the freshness window in production.';
            }
            if (config('session.encrypt') !== true) {
                $errors[] = 'SESSION_ENCRYPT must be true in production.';
            }
            if (config('session.http_only') !== true) {
                $errors[] = 'SESSION_HTTP_ONLY must be true in production.';
            }
            if (config('cors.supports_credentials') !== true) {
                $errors[] = 'Credentialed CORS must be enabled for the console in production.';
            }
            $origins = config('cors.allowed_origins', []);
            if (! is_array($origins) || $origins === [] || in_array('*', $origins, true)) {
                $errors[] = 'APIZES_CORS_ALLOWED_ORIGINS must explicitly list allowed HTTPS origins in production.';
            } else {
                foreach ($origins as $origin) {
                    if (! is_string($origin) || ! str_starts_with($origin, 'https://')) {
                        $errors[] = 'All APIZES_CORS_ALLOWED_ORIGINS entries must use HTTPS in production.';
                        break;
                    }
                }
            }
            $statefulDomains = config('sanctum.stateful', []);
            if (! is_array($statefulDomains) || $statefulDomains === [] || in_array('*', $statefulDomains, true)) {
                $errors[] = 'SANCTUM_STATEFUL_DOMAINS must explicitly list the trusted console hosts in production.';
            } else {
                foreach ($statefulDomains as $domain) {
                    if (! is_string($domain) || trim($domain) === '' || str_contains($domain, '://') || str_contains($domain, '/')) {
                        $errors[] = 'SANCTUM_STATEFUL_DOMAINS entries must use host[:port] without a scheme or path.';
                        break;
                    }
                }
            }
        }
        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }
        $this->info('Runtime configuration is valid for '.$environment.'.');
        return self::SUCCESS;
    }
}
