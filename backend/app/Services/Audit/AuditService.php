<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditService
{
    private const SENSITIVE_KEYS = [
        'api_key',
        'app_secret',
        'ciphertext',
        'credentials',
        'credentials_encrypted',
        'real_name',
        'full_name',
        'identity_name',
        'id_number',
        'id_no',
        'mobile',
        'phone',
        'key_hash',
        'password',
        'password_confirmation',
        'plain_text_token',
        'secret',
        'token',
    ];

    public function record(string $action, string $targetType, ?Model $target, ?array $before = null, ?string $remark = null): void
    {
        $this->recordAs(auth()->user(), $action, $targetType, $target, $before, $remark);
    }

    public function recordAs(User|int|null $actor, string $action, string $targetType, ?Model $target, ?array $before = null, ?string $remark = null): void
    {
        $actorId = $actor instanceof User ? $actor->getKey() : $actor;
        AuditLog::query()->create([
            'operator_user_id' => $actorId, 'action' => $action, 'target_type' => $targetType,
            'target_id' => $target?->getKey(), 'request_id' => request()->attributes->get('request_id'),
            'ip_address' => request()->ip(), 'before_snapshot' => $this->sanitizeSnapshot($before),
            'after_snapshot' => $this->sanitizeSnapshot($target?->toArray()), 'remark' => $remark, 'created_at' => now(),
        ]);
    }

    public function sanitizeSnapshot(?array $snapshot): ?array
    {
        if ($snapshot === null) {
            return null;
        }

        $sanitized = [];
        foreach ($snapshot as $key => $value) {
            if (is_string($key)) {
                $normalizedKey = strtolower($key);
                if (in_array($normalizedKey, self::SENSITIVE_KEYS, true)
                    || str_ends_with($normalizedKey, '_ciphertext')
                    || str_ends_with($normalizedKey, '_hash')) {
                    continue;
                }
            }
            $sanitized[$key] = is_array($value) ? $this->sanitizeSnapshot($value) : $value;
        }

        return $sanitized;
    }
}
