<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AdminAccessManagementTest extends PlatformTestCase
{
    public function test_super_admin_can_create_and_update_custom_role_permissions(): void
    {
        $admin = $this->userWithRole('access_super', 'super_admin');
        $permission = Permission::query()->where('code', 'api.call.log.view')->firstOrFail();

        $created = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/access/roles', [
            'code' => 'support_operator', 'name' => '客服运营', 'description' => '查看调用异常',
            'permissions' => [$permission->code],
        ])->assertCreated()->json('data');

        $this->assertSame('support_operator', $created['code']);
        $this->assertContains($permission->code, collect($created['permissions'])->pluck('code')->all());

        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/v1/access/roles/'.$created['id'], [
            'name' => '客服运营（只读）', 'permissions' => ['api.product.view'],
        ])->assertOk()->assertJsonPath('data.name', '客服运营（只读）');

        $this->assertDatabaseHas('audit_logs', ['action' => 'access.role.create', 'operator_user_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'access.role.update', 'operator_user_id' => $admin->id]);
    }

    public function test_system_roles_are_editable_by_system_access_managers_but_not_deletable(): void
    {
        $admin = $this->userWithRole('access_operator', 'operator');
        $systemRole = Role::query()->where('code', 'user')->firstOrFail();

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/access/roles', [
            'code' => 'blocked_role', 'name' => '不应创建', 'permissions' => [],
        ])->assertForbidden();

        $super = $this->userWithRole('access_super_immutable', 'super_admin');
        $this->actingAs($super, 'sanctum')->putJson('/api/admin/v1/access/roles/'.$systemRole->id, [
            'name' => '系统用户角色', 'description' => '可由超级管理员维护',
        ])->assertOk()->assertJsonPath('data.name', '系统用户角色');
        $this->actingAs($super, 'sanctum')->deleteJson('/api/admin/v1/access/roles/'.$systemRole->id)
            ->assertUnprocessable()->assertJsonPath('code', 'SYSTEM_ROLE_IMMUTABLE');
    }

    public function test_unused_custom_role_can_be_deleted_but_assigned_role_is_protected(): void
    {
        $admin = $this->userWithRole('role_delete_manager', 'super_admin');
        $unusedRole = Role::query()->create([
            'code' => 'temporary_unused_role',
            'name' => '临时未使用角色',
            'is_system' => false,
        ]);
        $assignedRole = Role::query()->create([
            'code' => 'temporary_assigned_role',
            'name' => '临时已分配角色',
            'is_system' => false,
        ]);
        $assignedUser = $this->userWithRole('role_delete_assigned_user', 'user');
        $assignedUser->roles()->sync([$assignedRole->id]);

        $this->actingAs($admin, 'sanctum')->deleteJson('/api/admin/v1/access/roles/'.$assignedRole->id)
            ->assertUnprocessable()->assertJsonPath('code', 'ROLE_IN_USE');
        $this->actingAs($admin, 'sanctum')->deleteJson('/api/admin/v1/access/roles/'.$unusedRole->id)
            ->assertOk()->assertJsonPath('data.deleted', true);

        $this->assertDatabaseMissing('roles', ['id' => $unusedRole->id]);
        $this->assertDatabaseHas('audit_logs', [
            'operator_user_id' => $admin->id,
            'action' => 'access.role.delete',
        ]);
    }

    public function test_access_listing_returns_permission_groups_and_roles(): void
    {
        $admin = $this->userWithRole('access_listing', 'super_admin');
        $response = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/access/permissions');
        $response->assertOk()->assertJsonStructure(['data' => [['group', 'permissions']]]);
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/access/roles')
            ->assertOk()->assertJsonFragment(['code' => 'super_admin']);
    }

    public function test_permission_manager_can_create_update_and_delete_custom_permission(): void
    {
        $admin = $this->userWithRole('permission_manager', 'super_admin');

        $permission = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/access/permissions', [
            'resource' => 'support.ticket',
            'operation' => 'view',
            'name' => '查看客服工单',
            'description' => '查看客服工单列表和详情',
        ])->assertCreated()
            ->assertJsonPath('data.code', 'support.ticket.view')
            ->assertJsonPath('data.resource', 'support.ticket')
            ->assertJsonPath('data.operation', 'view')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.is_system', false)
            ->json('data');

        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/v1/access/permissions/'.$permission['id'], [
            'name' => '查看工单',
            'description' => '仅允许查看工单',
            'status' => 'inactive',
        ])->assertOk()
            ->assertJsonPath('data.name', '查看工单')
            ->assertJsonPath('data.status', 'inactive');

        $this->actingAs($admin, 'sanctum')->deleteJson('/api/admin/v1/access/permissions/'.$permission['id'])
            ->assertOk()->assertJsonPath('data.deleted', true);

        $this->assertDatabaseMissing('permissions', ['id' => $permission['id']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'access.permission.create', 'operator_user_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'access.permission.update', 'operator_user_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'access.permission.delete', 'operator_user_id' => $admin->id]);
    }

    public function test_system_permissions_are_editable_by_system_access_managers_and_inactive_permissions_cannot_be_assigned(): void
    {
        $admin = $this->userWithRole('permission_boundaries', 'super_admin');
        $systemPermission = Permission::query()->where('code', 'api.product.view')->firstOrFail();

        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/v1/access/permissions/'.$systemPermission->id, [
            'name' => '查看 API 商品（系统）',
            'description' => '超级管理员可维护说明',
        ])->assertOk()->assertJsonPath('data.name', '查看 API 商品（系统）');

        $custom = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/access/permissions', [
            'resource' => 'support.ticket',
            'operation' => 'export',
            'name' => '导出客服工单',
        ])->assertCreated()->json('data');
        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/v1/access/permissions/'.$custom['id'], [
            'status' => 'inactive',
        ])->assertOk();

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/access/roles', [
            'code' => 'inactive_permission_role',
            'name' => '停用权限角色',
            'permissions' => [$custom['code']],
        ])->assertUnprocessable()->assertJsonPath('code', 'PERMISSION_INACTIVE');
    }

    public function test_assigned_custom_permission_must_be_disabled_instead_of_deleted_and_stops_authorizing(): void
    {
        $admin = $this->userWithRole('permission_in_use', 'super_admin');
        $custom = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/access/permissions', [
            'resource' => 'support.case',
            'operation' => 'manage',
            'name' => '管理支持案例',
        ])->assertCreated()->json('data');
        $role = Role::query()->create([
            'code' => 'support_case_manager',
            'name' => '支持案例管理员',
            'is_system' => false,
        ]);
        $role->permissions()->attach($custom['id']);
        $user = User::query()->create([
            'username' => 'support_case_user',
            'email' => 'support_case_user@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'SUPPORTCASE',
            'status' => 'active',
        ]);
        $user->roles()->attach($role->id);
        $this->assertTrue($user->hasPermission($custom['code']));

        $this->actingAs($admin, 'sanctum')->deleteJson('/api/admin/v1/access/permissions/'.$custom['id'])
            ->assertUnprocessable()->assertJsonPath('code', 'PERMISSION_IN_USE');
        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/v1/access/permissions/'.$custom['id'], [
            'status' => 'inactive',
        ])->assertOk();

        $this->assertFalse($user->hasPermission($custom['code']));
    }

    public function test_custom_role_with_access_management_permission_can_manage_roles_without_fixed_role_name(): void
    {
        $managerRole = Role::query()->create([
            'code' => 'custom_access_manager',
            'name' => '自定义权限管理员',
            'description' => '通过权限而不是角色名获得访问能力',
            'is_system' => false,
        ]);
        $managerRole->permissions()->attach(Permission::query()
            ->whereIn('code', ['admin.console.access', 'access.role.manage', 'api.call.log.view'])
            ->pluck('id')->all());
        $manager = User::query()->create([
            'username' => 'custom_access_manager',
            'email' => 'custom_access_manager@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'CUSTOMACCESS',
            'status' => 'active',
        ]);
        $manager->roles()->attach($managerRole->id);

        $this->actingAs($manager, 'sanctum')->postJson('/api/admin/v1/access/roles', [
            'code' => 'privilege_escalation_attempt',
            'name' => '越权角色',
            'permissions' => ['system.settings'],
        ])->assertForbidden()->assertJsonPath('code', 'PERMISSION_DELEGATION_FORBIDDEN');

        $this->actingAs($manager, 'sanctum')->postJson('/api/admin/v1/access/roles', [
            'code' => 'custom_support_agent',
            'name' => '自定义客服',
            'permissions' => ['api.call.log.view'],
        ])->assertCreated()->assertJsonPath('data.code', 'custom_support_agent');

        $supportRole = Role::query()->where('code', 'custom_support_agent')->firstOrFail();
        $supportRole->permissions()->attach(Permission::query()->where('code', 'admin.console.access')->value('id'));
        $support = User::query()->create([
            'username' => 'custom_support_user',
            'email' => 'custom_support_user@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'CUSTOMSUPPORT',
            'status' => 'active',
        ]);
        $support->roles()->attach($supportRole->id);

        $this->assertFalse($support->roles()->whereIn('code', ['operator', 'finance', 'admin', 'super_admin'])->exists());
        $this->actingAs($support, 'sanctum')->getJson('/api/admin/v1/dashboard')->assertOk();
    }

    private function userWithRole(string $username, string $role): User
    {
        $user = User::query()->create([
            'username' => $username, 'email' => $username.'@example.com',
            'password' => Hash::make('Secret123!'), 'referral_code' => strtoupper($username), 'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', $role)->value('id'));
        return $user;
    }
}
