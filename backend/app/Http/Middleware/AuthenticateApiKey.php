<?php

namespace App\Http\Middleware;

use App\Models\ApiCallLog;
use App\Models\ApiKey;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;

class AuthenticateApiKey
{
    public function __construct(private readonly RateLimiter $limiter)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $plaintext = $request->bearerToken();
        if (! $plaintext || ! str_starts_with($plaintext, 'ak_')) {
            return ApiResponse::error('AUTH_INVALID_KEY', 'API Key 无效', 401);
        }
        $apiKey = ApiKey::query()->with('user')->where('key_hash', hash('sha256', $plaintext))->first();
        if (! $apiKey || $apiKey->status !== 'active' || ($apiKey->expires_at && $apiKey->expires_at->isPast()) || $apiKey->user->status !== 'active') {
            return ApiResponse::error('AUTH_INVALID_KEY', 'API Key 无效或已过期', 401);
        }
        // An existing idempotency record must be replayable even when the
        // caller has reached a rate limit. The gateway will validate the
        // request fingerprint before returning the stored result.
        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));
        if (strlen($idempotencyKey) > 96) {
            return ApiResponse::error('REQUEST_INVALID', 'Idempotency-Key 不能超过 96 个字节', 422);
        }
        $isReplay = $idempotencyKey !== '' && ApiCallLog::query()
            ->where('user_id', $apiKey->user_id)
            ->where('api_key_id', $apiKey->id)
            ->where('idempotency_key', $idempotencyKey)
            ->exists();
        if (! $isReplay) {
            $keyLimit = config('apizes.limits.api_key', ['max_attempts' => 300, 'decay_seconds' => 60]);
            $limitKey = 'gateway:key:'.$apiKey->id;
            if ($this->limiter->tooManyAttempts($limitKey, $keyLimit['max_attempts'])) {
                return ApiResponse::error('RATE_LIMITED', '请求频率过高', 429);
            }
            $this->limiter->hit($limitKey, $keyLimit['decay_seconds']);
            $userLimit = config('apizes.limits.user', ['max_attempts' => 600, 'decay_seconds' => 60]);
            $userLimitKey = 'gateway:user:'.$apiKey->user_id;
            if ($this->limiter->tooManyAttempts($userLimitKey, $userLimit['max_attempts'])) {
                return ApiResponse::error('RATE_LIMITED', '用户请求频率过高', 429);
            }
            $this->limiter->hit($userLimitKey, $userLimit['decay_seconds']);
        }
        // This field is informational. Throttle writes so a high-volume key
        // does not turn every gateway request into an UPDATE contention point.
        $throttleSeconds = max(1, (int) config('apizes.api_key_last_used_throttle_seconds', 60));
        $lastUsedAt = $apiKey->last_used_at;
        if (! $lastUsedAt || $lastUsedAt->lte(now()->subSeconds($throttleSeconds))) {
            $apiKey->newQuery()->whereKey($apiKey->id)
                ->where(function ($query) use ($throttleSeconds) {
                    $query->whereNull('last_used_at')
                        ->orWhere('last_used_at', '<=', now()->subSeconds($throttleSeconds));
                })
                ->update(['last_used_at' => now(), 'updated_at' => now()]);
        }
        $request->setUserResolver(fn () => $apiKey->user);
        $request->attributes->set('api_key', $apiKey);
        return $next($request);
    }
}
