<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Services\Audit\AuditService;
use App\Support\ApiResponse;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminAccessController extends Controller
{
    public function permissions()
    {
        return ApiResponse::success(Permission::query()
            ->withCount('roles')
            ->orderBy('resource')->orderBy('operation')->orderBy('id')
            ->get()
            ->groupBy('resource')
            ->map(fn ($items, $group) => [
                'group' => $group,
                'permissions' => $items->map(fn (Permission $permission) => $this->permissionResource($permission))->values(),
            ])->values());
    }

    public function roles()
    {
        return ApiResponse::success(Role::query()
            ->with(['permissions'])
            ->withCount(['permissions', 'users'])
            ->orderBy('is_system', 'desc')->orderBy('code')
            ->get()
            ->map(fn (Role $role) => $this->roleResource($role)));
    }

    public function storeRole(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'code' => ['required', 'regex:/^[a-z][a-z0-9_]{1,63}$/', Rule::unique('roles', 'code')],
            'name' => ['required', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array', 'max:100'],
            'permissions.*' => ['string', 'distinct', 'exists:permissions,code'],
        ]);
        if ($inactive = $this->inactivePermissionError($data['permissions'] ?? [])) {
            return $inactive;
        }
        if ($forbidden = $this->delegationError($request, $data['permissions'] ?? [])) {
            return $forbidden;
        }

        $role = DB::transaction(function () use ($data, $audit) {
            $permissionCodes = collect($data['permissions'] ?? [])->unique()->sort()->values();
            $permissions = $this->assignablePermissions($permissionCodes);
            $role = Role::query()->create([
                'code' => $data['code'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_system' => false,
            ]);
            $role->permissions()->sync($permissions->pluck('id')->all());
            $role = $role->load('permissions');
            $audit->record('access.role.create', 'role', $role);
            return $role;
        }, 3);
        return ApiResponse::success($this->roleResource($role), 201);
    }

    public function updateRole(Request $request, Role $role, AuditService $audit)
    {
        if ($role->is_system && ! $this->canManageSystemAccess($request)) {
            return ApiResponse::error('SYSTEM_ROLE_IMMUTABLE', '系统角色不可修改，请创建自定义角色', 422);
        }
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:64'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'permissions' => ['sometimes', 'nullable', 'array', 'max:100'],
            'permissions.*' => ['string', 'distinct', 'exists:permissions,code'],
        ]);
        if (array_key_exists('permissions', $data)) {
            if ($inactive = $this->inactivePermissionError($data['permissions'] ?? [])) {
                return $inactive;
            }
            if ($forbidden = $this->delegationError($request, $data['permissions'] ?? [])) {
                return $forbidden;
            }
        }
        $before = $this->roleResource($role->load('permissions'));

        $updated = DB::transaction(function () use ($data, $role, $audit, $before) {
            $lockedRole = Role::query()->whereKey($role->id)->lockForUpdate()->firstOrFail();
            if (array_key_exists('name', $data) || array_key_exists('description', $data)) {
                $lockedRole->fill(collect($data)->only(['name', 'description'])->all())->save();
            }
            if (array_key_exists('permissions', $data)) {
                $codes = collect($data['permissions'] ?? [])->unique()->sort()->values();
                $permissionIds = $this->assignablePermissions($codes)->pluck('id')->all();
                $lockedRole->permissions()->sync($permissionIds);
            }
            $updatedRole = $lockedRole->fresh('permissions');
            $audit->record('access.role.update', 'role', $updatedRole, $before);
            return $updatedRole;
        }, 3);
        return ApiResponse::success($this->roleResource($updated));
    }

    public function destroyRole(Role $role, AuditService $audit)
    {
        if ($role->is_system) {
            return ApiResponse::error('SYSTEM_ROLE_IMMUTABLE', '系统角色不可删除', 422);
        }

        return DB::transaction(function () use ($audit, $role) {
            $lockedRole = Role::query()->whereKey($role->id)->lockForUpdate()->firstOrFail();
            if ($lockedRole->users()->exists()) {
                return ApiResponse::error('ROLE_IN_USE', '角色已分配给用户，请先调整用户角色', 422);
            }
            $before = $this->roleResource(
                $lockedRole->load('permissions')->loadCount(['permissions', 'users'])
            );
            $audit->record('access.role.delete', 'role', $lockedRole, $before);
            $lockedRole->permissions()->detach();
            $lockedRole->delete();

            return ApiResponse::success(['deleted' => true]);
        }, 3);
    }

    public function storePermission(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'resource' => ['required', 'string', 'max:96', 'regex:/^[a-z][a-z0-9_.]{1,95}$/'],
            'operation' => ['required', 'string', 'max:32', 'regex:/^[a-z][a-z0-9_]{1,31}$/'],
            'name' => ['required', 'string', 'max:128'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        $code = $data['resource'].'.'.$data['operation'];
        if (Permission::query()->where('code', $code)->orWhere(fn ($query) => $query
            ->where('resource', $data['resource'])->where('operation', $data['operation']))->exists()) {
            return ApiResponse::error('PERMISSION_DUPLICATED', '相同资源和操作的权限已存在', 422);
        }

        $permission = Permission::query()->create([
            'code' => $code,
            'resource' => $data['resource'],
            'operation' => $data['operation'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_system' => false,
            'status' => 'active',
        ]);
        $audit->record('access.permission.create', 'permission', $permission);

        return ApiResponse::success($this->permissionResource($permission->loadCount('roles')), 201);
    }

    public function updatePermission(Request $request, Permission $permission, AuditService $audit)
    {
        if ($permission->is_system && ! $this->canManageSystemAccess($request)) {
            return ApiResponse::error('SYSTEM_PERMISSION_IMMUTABLE', '系统权限不可修改', 422);
        }
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:128'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'inactive'])],
        ]);
        $before = $this->permissionResource($permission->loadCount('roles'));
        $permission->fill($data)->save();
        $audit->record('access.permission.update', 'permission', $permission, $before);

        return ApiResponse::success($this->permissionResource($permission->fresh()->loadCount('roles')));
    }

    public function destroyPermission(Permission $permission, AuditService $audit)
    {
        if ($permission->is_system) {
            return ApiResponse::error('SYSTEM_PERMISSION_IMMUTABLE', '系统权限不可删除', 422);
        }
        if ($permission->roles()->exists()) {
            return ApiResponse::error('PERMISSION_IN_USE', '权限已分配给角色，请先停用或解除关联', 422);
        }
        $before = $this->permissionResource($permission->loadCount('roles'));
        $audit->record('access.permission.delete', 'permission', $permission, $before);
        $permission->delete();

        return ApiResponse::success(['deleted' => true]);
    }

    private function roleResource(Role $role): array
    {
        return [
            'id' => $role->id,
            'code' => $role->code,
            'name' => $role->name,
            'description' => $role->description,
            'is_system' => (bool) $role->is_system,
            'permissions_count' => (int) ($role->permissions_count ?? $role->permissions?->count() ?? 0),
            'users_count' => (int) ($role->users_count ?? 0),
            'permissions' => $role->permissions?->map(fn (Permission $permission) => [
                'id' => $permission->id,
                'code' => $permission->code,
                'name' => $permission->name,
                'description' => $permission->description,
                'resource' => $permission->resource,
                'operation' => $permission->operation,
                'is_system' => (bool) $permission->is_system,
                'status' => $permission->status,
            ])->values()->all() ?? [],
            'created_at' => $role->created_at?->toISOString(),
            'updated_at' => $role->updated_at?->toISOString(),
        ];
    }

    private function permissionResource(Permission $permission): array
    {
        return [
            'id' => $permission->id,
            'code' => $permission->code,
            'resource' => $permission->resource,
            'operation' => $permission->operation,
            'name' => $permission->name,
            'description' => $permission->description,
            'is_system' => (bool) $permission->is_system,
            'status' => $permission->status,
            'roles_count' => (int) ($permission->roles_count ?? 0),
            'created_at' => $permission->created_at?->toISOString(),
            'updated_at' => $permission->updated_at?->toISOString(),
        ];
    }

    private function assignablePermissions($codes)
    {
        $requested = collect($codes)->unique()->sort()->values();
        $permissions = Permission::query()
            ->whereIn('code', $requested)
            ->where('status', 'active')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        if ($permissions->count() !== $requested->count()) {
            // A concurrent permission deactivation can happen after the
            // preflight check. Throw the same response envelope used by all
            // other API errors so request IDs and client parsing stay stable.
            throw new HttpResponseException(ApiResponse::error(
                'PERMISSION_INACTIVE',
                '角色只能分配已启用权限',
                422,
            ));
        }

        return $permissions;
    }

    private function delegationError(Request $request, array $permissionCodes)
    {
        $notOwned = collect($permissionCodes)->diff($request->user()->permissionCodes())->values();
        if ($notOwned->isNotEmpty()) {
            return ApiResponse::error(
                'PERMISSION_DELEGATION_FORBIDDEN',
                '不能向角色授予当前账户自身不具备的权限',
                403,
                ['permissions' => $notOwned->all()]
            );
        }

        return null;
    }

    /**
     * System access records are editable only by an operator explicitly
     * granted the system-access capability. This keeps the rule configurable
     * and avoids coupling authorization to a hard-coded role name.
     */
    private function canManageSystemAccess(Request $request): bool
    {
        return $request->user()?->hasPermission('access.system_role.assign') === true;
    }

    private function inactivePermissionError(array $permissionCodes)
    {
        $inactive = Permission::query()
            ->whereIn('code', $permissionCodes)
            ->where('status', '!=', 'active')
            ->orderBy('code')
            ->pluck('code');
        if ($inactive->isNotEmpty()) {
            return ApiResponse::error(
                'PERMISSION_INACTIVE',
                '角色只能分配已启用权限',
                422,
                ['permissions' => $inactive->all()]
            );
        }

        return null;
    }
}
