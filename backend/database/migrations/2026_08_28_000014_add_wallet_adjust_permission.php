<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('permissions')->updateOrInsert(
            ['code' => 'wallet.adjust'],
            [
                'name' => '调整用户余额',
                'description' => '为用户增加或扣减余额，并写入不可变流水和审计记录',
                'resource' => 'wallet',
                'operation' => 'adjust',
                'is_system' => true,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $permissionId = DB::table('permissions')->where('code', 'wallet.adjust')->value('id');
        foreach (DB::table('roles')->whereIn('code', ['finance', 'admin', 'super_admin'])->pluck('id') as $roleId) {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => $now]
            );
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('code', 'wallet.adjust')->value('id');
        if ($permissionId) {
            DB::table('role_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
