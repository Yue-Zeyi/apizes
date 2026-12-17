<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->updateOrInsert(
            ['code' => 'admin.console.access'],
            ['name' => '进入运营后台', 'description' => '允许进入运营后台，具体资源仍按其他权限编码控制', 'created_at' => now(), 'updated_at' => now()]
        );
        $permissionId = DB::table('permissions')->where('code', 'admin.console.access')->value('id');
        $roleIds = DB::table('roles')->whereIn('code', ['operator', 'finance', 'admin', 'super_admin'])->pluck('id');
        foreach ($roleIds as $roleId) {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => now()]
            );
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('code', 'admin.console.access')->value('id');
        if ($permissionId) {
            DB::table('role_permissions')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->whereKey($permissionId)->delete();
        }
    }
};
