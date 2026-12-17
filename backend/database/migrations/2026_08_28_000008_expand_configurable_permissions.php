<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permissions', function (Blueprint $table): void {
            if (! Schema::hasColumn('permissions', 'resource')) {
                $table->string('resource', 96)->default('')->comment('受控资源编码，例如 api.product')->after('description');
            }
            if (! Schema::hasColumn('permissions', 'operation')) {
                $table->string('operation', 32)->default('')->comment('资源操作编码，例如 view 或 manage')->after('resource');
            }
            if (! Schema::hasColumn('permissions', 'is_system')) {
                $table->boolean('is_system')->default(true)->comment('是否系统内置权限，系统权限不可修改或删除')->after('operation');
            }
            if (! Schema::hasColumn('permissions', 'status')) {
                $table->string('status', 20)->default('active')->comment('权限状态：active/inactive')->after('is_system');
            }
        });

        DB::table('permissions')->orderBy('id')->get(['id', 'code'])->each(function ($permission): void {
            $separator = strrpos($permission->code, '.');
            DB::table('permissions')->where('id', $permission->id)->update([
                'resource' => $separator === false ? $permission->code : substr($permission->code, 0, $separator),
                'operation' => $separator === false ? 'access' : substr($permission->code, $separator + 1),
                'is_system' => true,
                'status' => 'active',
            ]);
        });

        if (! $this->indexExists('permissions', 'uk_permissions_resource_operation')) {
            Schema::table('permissions', fn (Blueprint $table) => $table->unique(
                ['resource', 'operation'],
                'uk_permissions_resource_operation'
            ));
        }
        if (! $this->indexExists('permissions', 'idx_permissions_status_resource')) {
            Schema::table('permissions', fn (Blueprint $table) => $table->index(
                ['status', 'resource', 'id'],
                'idx_permissions_status_resource'
            ));
        }

        $now = now();
        foreach ([
            ['code' => 'access.role.manage', 'resource' => 'access.role', 'operation' => 'manage', 'name' => '管理角色', 'description' => '创建和维护自定义角色及其权限分配'],
            ['code' => 'access.permission.manage', 'resource' => 'access.permission', 'operation' => 'manage', 'name' => '管理权限资源', 'description' => '创建、维护、停用和删除自定义权限资源'],
            ['code' => 'access.system_role.assign', 'resource' => 'access.system_role', 'operation' => 'assign', 'name' => '授予高权限角色', 'description' => '允许授予或移除包含本权限的高权限角色'],
        ] as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['code' => $permission['code']],
                $permission + ['is_system' => true, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]
            );
        }

        $permissionIds = DB::table('permissions')
            ->whereIn('code', ['access.role.manage', 'access.permission.manage'])
            ->pluck('id');
        $roleIds = DB::table('roles')->whereIn('code', ['admin', 'super_admin'])->pluck('id');
        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $roleId, 'permission_id' => $permissionId],
                    ['created_at' => $now]
                );
            }
        }
        $systemRoleAssignmentId = DB::table('permissions')->where('code', 'access.system_role.assign')->value('id');
        $superAdminRoleId = DB::table('roles')->where('code', 'super_admin')->value('id');
        if ($systemRoleAssignmentId && $superAdminRoleId) {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $superAdminRoleId, 'permission_id' => $systemRoleAssignmentId],
                ['created_at' => $now]
            );
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereIn('code', ['access.role.manage', 'access.permission.manage', 'access.system_role.assign'])
            ->pluck('id');
        DB::table('role_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();

        Schema::table('permissions', function (Blueprint $table): void {
            if ($this->indexExists('permissions', 'uk_permissions_resource_operation')) {
                $table->dropUnique('uk_permissions_resource_operation');
            }
            if ($this->indexExists('permissions', 'idx_permissions_status_resource')) {
                $table->dropIndex('idx_permissions_status_resource');
            }
            foreach (['status', 'is_system', 'operation', 'resource'] as $column) {
                if (Schema::hasColumn('permissions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function indexExists(string $table, string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', $table)
            ->where('index_name', $index)
            ->exists();
    }
};
