<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class BootstrapSuperAdminCommandTest extends PlatformTestCase
{
    public function test_command_creates_a_super_admin_wallet_and_audit_without_overwriting_it(): void
    {
        $this->assertArrayHasKey('apizes:create-super-admin', Artisan::all());
        $username = 'bootstrap_'.Str::lower(Str::random(8));
        $email = $username.'@example.com';
        $password = 'InitialSecure2026!';

        $this->artisan('apizes:create-super-admin', [
            'username' => $username,
            'email' => $email,
            '--password' => $password,
        ])->expectsOutputToContain('超级管理员账户已创建')->assertSuccessful();

        $user = User::query()->where('username', $username)->with(['roles', 'wallet'])->firstOrFail();
        $this->assertSame($email, $user->email);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertTrue($user->roles->contains('code', 'super_admin'));
        $this->assertNotNull($user->wallet);
        $this->assertSame('0.000000', (string) $user->wallet->balance);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'security.super_admin.bootstrap',
            'target_type' => 'user',
            'target_id' => $user->id,
        ]);

        $this->artisan('apizes:create-super-admin', [
            'username' => $username,
            'email' => $email,
            '--password' => 'DifferentSecure2026!',
        ])->expectsOutputToContain('用户名或邮箱已存在，命令不会覆盖现有账户')->assertFailed();

        $this->assertTrue(Hash::check($password, $user->fresh()->password));
    }

    public function test_command_rejects_weak_password_before_creating_user(): void
    {
        $username = 'bootstrap_'.Str::lower(Str::random(8));

        $this->artisan('apizes:create-super-admin', [
            'username' => $username,
            'email' => $username.'@example.com',
            '--password' => 'weak-password',
        ])->expectsOutputToContain('密码至少 14 位，并同时包含大小写字母、数字和特殊字符')->assertFailed();

        $this->assertDatabaseMissing('users', ['username' => $username]);
    }
}
