<?php

namespace App\Services\Billing;

use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Support\Str;

class ApiKeyService
{
    public function create(User $user, string $name, ?string $expiresAt = null, ?array $scope = null): array
    {
        $plaintext = 'ak_'.Str::random(48);
        $key = ApiKey::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'key_prefix' => substr($plaintext, 0, 12),
            'key_hash' => hash('sha256', $plaintext),
            'scope' => $scope,
            'expires_at' => $expiresAt,
            'status' => 'active',
        ]);

        return ['plaintext' => $plaintext, 'key' => $key];
    }
}

