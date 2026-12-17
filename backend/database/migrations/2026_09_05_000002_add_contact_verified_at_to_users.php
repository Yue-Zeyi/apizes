<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'email_verified_at')) {
                $table->dateTime('email_verified_at')->nullable()->comment('邮箱完成验证码验证的时间')->after('email');
            }
            if (! Schema::hasColumn('users', 'phone_verified_at')) {
                $table->dateTime('phone_verified_at')->nullable()->comment('手机号完成验证码验证的时间')->after('phone');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $columns = array_values(array_filter([
            Schema::hasColumn('users', 'email_verified_at') ? 'email_verified_at' : null,
            Schema::hasColumn('users', 'phone_verified_at') ? 'phone_verified_at' : null,
        ]));
        if ($columns !== []) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};

