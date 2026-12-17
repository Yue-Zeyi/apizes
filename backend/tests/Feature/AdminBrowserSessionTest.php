<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\Hash;

class AdminBrowserSessionTest extends PlatformTestCase
{
    public function test_admin_console_accepts_browser_login_session(): void
    {
        $admin = $this->createUser('session_browser_admin', 'admin');

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/dashboard')->assertOk();
    }

    public function test_admin_console_rejects_long_lived_bearer_token(): void
    {
        $admin = $this->createUser('session_token_admin', 'admin');
        $token = $admin->createToken('legacy-console-token');
        $bearer = ['Authorization' => 'Bearer '.$token->plainTextToken];

        // 兼容 Bearer Token 仍可用于用户控制台……
        $this->withHeaders($bearer)->getJson('/api/console/v1/dashboard')->assertOk();
        // ……但即使账号持有管理角色，也不能用于打开管理后台。
        $this->withHeaders($bearer)->getJson('/api/admin/v1/dashboard')
            ->assertStatus(403)
            ->assertJsonPath('code', 'ADMIN_SESSION_REQUIRED');
    }

    private function createUser(string $username, string $role): User
    {
        $user = User::query()->create([
            'username' => $username, 'email' => $username.'@example.com', 'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr($username, 0, 16)), 'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', $role)->value('id'), ['created_at' => now()]);
        Wallet::query()->create([
            'user_id' => $user->id, 'balance' => '0.000000', 'frozen_balance' => 0, 'currency' => 'CNY', 'status' => 'active',
        ]);

        return $user;
    }
}
