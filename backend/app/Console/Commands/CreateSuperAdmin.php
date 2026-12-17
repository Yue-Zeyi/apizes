<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CreateSuperAdmin extends Command
{
    protected $signature = 'apizes:create-super-admin
        {username : 登录用户名，3 到 64 位字母、数字、点、下划线或短横线}
        {email : 超级管理员邮箱}
        {--password= : 初始密码；生产环境建议省略并使用终端隐藏输入}';

    protected $description = 'Create the first super administrator without enabling demo seed data';

    public function handle(): int
    {
        $username = trim((string) $this->argument('username'));
        $email = strtolower(trim((string) $this->argument('email')));
        $password = (string) $this->option('password');
        if ($password === '') {
            $password = (string) $this->secret('请输入初始密码（输入内容不会显示）');
        }

        if (preg_match('/^[A-Za-z][A-Za-z0-9_.-]{2,63}$/', $username) !== 1) {
            $this->error('用户名必须以字母开头，并由 3 到 64 位字母、数字、点、下划线或短横线组成');
            return self::FAILURE;
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 128) {
            $this->error('请输入有效的超级管理员邮箱');
            return self::FAILURE;
        }
        if (! $this->strongPassword($password)) {
            $this->error('密码至少 14 位，并同时包含大小写字母、数字和特殊字符');
            return self::FAILURE;
        }

        try {
            $user = DB::transaction(function () use ($email, $password, $username): User {
                if (User::query()->where('username', $username)->orWhere('email', $email)->exists()) {
                    throw new RuntimeException('ACCOUNT_EXISTS');
                }
                $role = Role::query()->where('code', 'super_admin')->lockForUpdate()->first();
                if (! $role) {
                    throw new RuntimeException('ROLE_MISSING');
                }

                $user = User::query()->create([
                    'username' => $username,
                    'email' => $email,
                    'password' => $password,
                    'referral_code' => $this->uniqueReferralCode(),
                    'status' => 'active',
                ]);
                $user->roles()->attach($role->id, ['created_at' => now()]);
                Wallet::query()->create([
                    'user_id' => $user->id,
                    'balance' => '0.000000',
                    'frozen_balance' => '0.000000',
                    'currency' => 'CNY',
                    'status' => 'active',
                ]);
                AuditLog::query()->create([
                    'operator_user_id' => null,
                    'action' => 'security.super_admin.bootstrap',
                    'target_type' => 'user',
                    'target_id' => $user->id,
                    'request_id' => null,
                    'ip_address' => null,
                    'before_snapshot' => null,
                    'after_snapshot' => [
                        'username' => $username,
                        'email' => $email,
                        'role' => 'super_admin',
                    ],
                    'remark' => '命令行创建初始超级管理员',
                    'created_at' => now(),
                ]);

                return $user;
            }, 3);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'ACCOUNT_EXISTS') {
                $this->error('用户名或邮箱已存在，命令不会覆盖现有账户');
            } elseif ($exception->getMessage() === 'ROLE_MISSING') {
                $this->error('缺少 super_admin 系统角色，请先导入数据库基线并执行迁移');
            } else {
                report($exception);
                $this->error('超级管理员创建失败，请检查数据库状态');
            }
            return self::FAILURE;
        } catch (QueryException $exception) {
            report($exception);
            $this->error('用户名、邮箱或推广码已存在，命令不会覆盖现有账户');
            return self::FAILURE;
        }

        $this->info('超级管理员账户已创建：'.$user->username);
        $this->warn('请立即登录并修改初始密码，随后从部署环境和终端历史中移除临时密码。');
        return self::SUCCESS;
    }

    private function strongPassword(string $password): bool
    {
        return strlen($password) >= 14
            && preg_match('/[a-z]/', $password) === 1
            && preg_match('/[A-Z]/', $password) === 1
            && preg_match('/\d/', $password) === 1
            && preg_match('/[^A-Za-z0-9]/', $password) === 1;
    }

    private function uniqueReferralCode(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = 'SA'.Str::upper(Str::random(14));
            if (! User::query()->where('referral_code', $code)->exists()) {
                return $code;
            }
        }
        throw new RuntimeException('REFERRAL_CODE_GENERATION_FAILED');
    }
}
