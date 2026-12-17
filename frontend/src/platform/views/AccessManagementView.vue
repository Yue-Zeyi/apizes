<template>
  <section>
    <header class="page-header">
      <div>
        <span class="page-kicker">权限控制</span>
        <h2>权限管理</h2>
        <p>按资源与操作维护权限，再将启用的权限组合为业务角色。</p>
      </div>
      <a-space>
        <a-button @click="load"><icon-refresh />刷新</a-button>
        <a-button
          v-if="activeTab === 'roles' && canManageRoles"
          type="primary"
          @click="openCreateRole"
        >
          <icon-plus />新建角色
        </a-button>
        <a-button
          v-if="activeTab === 'permissions' && canManagePermissions"
          type="primary"
          @click="openCreatePermission"
        >
          <icon-plus />新建权限
        </a-button>
      </a-space>
    </header>

    <div class="content-band">
      <a-tabs v-model:active-key="activeTab" type="line">
        <a-tab-pane key="roles" title="角色配置">
          <header class="band-header">
            <div>
              <h3>角色列表</h3>
              <span
                >系统角色编码不可变更；超级管理员可调整名称、说明和权限分配</span
              >
            </div>
          </header>
          <a-table
            :data="roles"
            :loading="loading"
            :pagination="false"
            row-key="id"
            :scroll="{ x: 980 }"
          >
            <template #columns>
              <a-table-column title="角色" :width="190">
                <template #cell="{ record }">
                  <div class="primary-cell">
                    <strong>{{ record.name }}</strong>
                    <span class="mono">{{ record.code }}</span>
                  </div>
                </template>
              </a-table-column>
              <a-table-column
                title="说明"
                data-index="description"
                :width="260"
              >
                <template #cell="{ record }">
                  <span class="muted">{{
                    record.description || '未填写说明'
                  }}</span>
                </template>
              </a-table-column>
              <a-table-column title="类型" :width="90">
                <template #cell="{ record }">
                  <a-tag :color="record.is_system ? 'arcoblue' : 'green'">
                    {{ record.is_system ? '系统' : '自定义' }}
                  </a-tag>
                </template>
              </a-table-column>
              <a-table-column
                title="权限数"
                data-index="permissions_count"
                :width="90"
              />
              <a-table-column
                title="用户数"
                data-index="users_count"
                :width="90"
              />
              <a-table-column title="已分配权限" :width="420">
                <template #cell="{ record }">
                  <a-space v-if="record.permissions.length" wrap>
                    <a-tag
                      v-for="permission in record.permissions.slice(0, 6)"
                      :key="permission.code"
                      :color="
                        permission.status === 'active' ? undefined : 'gray'
                      "
                    >
                      {{ permission.name }}
                    </a-tag>
                    <span v-if="record.permissions.length > 6" class="muted">
                      +{{ record.permissions.length - 6 }}
                    </span>
                  </a-space>
                  <span v-else class="muted">未分配权限</span>
                </template>
              </a-table-column>
              <a-table-column title="操作" :width="150" fixed="right">
                <template #cell="{ record }">
                  <a-space
                    v-if="
                      canManageRoles &&
                      (!record.is_system || canManageSystemAccess)
                    "
                  >
                    <a-button type="text" @click="openEditRole(record)">
                      <icon-edit />编辑
                    </a-button>
                    <a-popconfirm
                      content="删除后无法恢复，确认删除这个角色？"
                      :ok-button-props="{ status: 'danger' }"
                      @ok="deleteRole(record)"
                    >
                      <a-button
                        type="text"
                        status="danger"
                        :disabled="record.users_count > 0"
                      >
                        删除
                      </a-button>
                    </a-popconfirm>
                  </a-space>
                  <span v-else class="muted">只读</span>
                </template>
              </a-table-column>
            </template>
            <template #empty><a-empty description="暂无角色" /></template>
          </a-table>
        </a-tab-pane>

        <a-tab-pane key="permissions" title="权限资源">
          <header class="band-header">
            <div>
              <h3>资源与操作</h3>
              <span
                >权限编码不可变更；超级管理员可调整名称、说明和启停状态</span
              >
            </div>
          </header>
          <a-table
            :data="permissions"
            :loading="loading"
            :pagination="{ pageSize: 20, showTotal: true }"
            row-key="id"
            :scroll="{ x: 980 }"
          >
            <template #columns>
              <a-table-column title="权限名称" :width="190">
                <template #cell="{ record }">
                  <div class="primary-cell">
                    <strong>{{ record.name }}</strong>
                    <span class="mono">{{ record.code }}</span>
                  </div>
                </template>
              </a-table-column>
              <a-table-column title="资源" data-index="resource" :width="190">
                <template #cell="{ record }"
                  ><code>{{ record.resource }}</code></template
                >
              </a-table-column>
              <a-table-column title="操作" data-index="operation" :width="120">
                <template #cell="{ record }"
                  ><a-tag>{{
                    operationLabel(record.operation)
                  }}</a-tag></template
                >
              </a-table-column>
              <a-table-column title="说明" :width="260">
                <template #cell="{ record }">
                  <span class="muted">{{
                    record.description || '未填写说明'
                  }}</span>
                </template>
              </a-table-column>
              <a-table-column title="状态" :width="90">
                <template #cell="{ record }">
                  <a-badge
                    :status="record.status === 'active' ? 'success' : 'normal'"
                    :text="record.status === 'active' ? '启用' : '停用'"
                  />
                </template>
              </a-table-column>
              <a-table-column
                title="角色引用"
                data-index="roles_count"
                :width="90"
              />
              <a-table-column title="类型" :width="90">
                <template #cell="{ record }">
                  <a-tag :color="record.is_system ? 'arcoblue' : 'green'">
                    {{ record.is_system ? '系统' : '自定义' }}
                  </a-tag>
                </template>
              </a-table-column>
              <a-table-column title="操作" :width="150" fixed="right">
                <template #cell="{ record }">
                  <a-space
                    v-if="
                      canManagePermissions &&
                      (!record.is_system || canManageSystemAccess)
                    "
                  >
                    <a-button type="text" @click="openEditPermission(record)">
                      <icon-edit />编辑
                    </a-button>
                    <a-popconfirm
                      content="删除后无法恢复，确认删除这个权限？"
                      :ok-button-props="{ status: 'danger' }"
                      @ok="deletePermission(record)"
                    >
                      <a-button
                        type="text"
                        status="danger"
                        :disabled="record.roles_count > 0"
                      >
                        删除
                      </a-button>
                    </a-popconfirm>
                  </a-space>
                  <span v-else class="muted">只读</span>
                </template>
              </a-table-column>
            </template>
            <template #empty><a-empty description="暂无权限资源" /></template>
          </a-table>
        </a-tab-pane>
      </a-tabs>
    </div>

    <a-modal
      v-model:visible="roleVisible"
      :title="editingRole ? '编辑角色' : '新建角色'"
      :width="720"
      :ok-loading="savingRole"
      @ok="saveRole"
    >
      <a-form :model="roleForm" layout="vertical">
        <div class="form-grid">
          <a-form-item label="角色编码" required>
            <a-input
              v-model="roleForm.code"
              :disabled="Boolean(editingRole)"
              placeholder="support_operator"
            />
          </a-form-item>
          <a-form-item label="角色名称" required>
            <a-input v-model="roleForm.name" placeholder="例如：客服运营" />
          </a-form-item>
        </div>
        <a-form-item label="角色说明">
          <a-textarea
            v-model="roleForm.description"
            :max-length="255"
            show-word-limit
          />
        </a-form-item>
        <a-form-item label="分配权限">
          <a-checkbox-group
            v-model="roleForm.permissions"
            class="permission-selector"
          >
            <section
              v-for="group in permissionGroups"
              :key="group.group"
              class="permission-group"
            >
              <header>
                <strong>{{ group.group }}</strong>
                <span
                  >{{
                    group.permissions.filter((item) => item.status === 'active')
                      .length
                  }}
                  项启用</span
                >
              </header>
              <a-checkbox
                v-for="permission in group.permissions"
                :key="permission.code"
                :value="permission.code"
                :disabled="
                  permission.status !== 'active' &&
                  !roleForm.permissions.includes(permission.code)
                "
              >
                {{ permission.name }}
                <span class="mono">{{
                  operationLabel(permission.operation)
                }}</span>
                <a-tag
                  v-if="permission.status !== 'active'"
                  color="gray"
                  size="small"
                  >已停用</a-tag
                >
              </a-checkbox>
            </section>
          </a-checkbox-group>
        </a-form-item>
      </a-form>
    </a-modal>

    <a-modal
      v-model:visible="permissionVisible"
      :title="editingPermission ? '编辑权限' : '新建权限'"
      :width="560"
      :ok-loading="savingPermission"
      @ok="savePermission"
    >
      <a-form :model="permissionForm" layout="vertical">
        <div class="form-grid">
          <a-form-item label="资源编码" required>
            <a-input
              v-model="permissionForm.resource"
              :disabled="Boolean(editingPermission)"
              placeholder="support.ticket"
            />
          </a-form-item>
          <a-form-item label="操作编码" required>
            <a-input
              v-model="permissionForm.operation"
              :disabled="Boolean(editingPermission)"
              placeholder="view"
            />
          </a-form-item>
        </div>
        <p class="code-preview">
          权限编码
          <code>{{ permissionCodePreview || '填写资源和操作后自动生成' }}</code>
        </p>
        <a-form-item label="权限名称" required>
          <a-input
            v-model="permissionForm.name"
            placeholder="例如：查看客服工单"
          />
        </a-form-item>
        <a-form-item label="权限说明">
          <a-textarea
            v-model="permissionForm.description"
            :max-length="255"
            show-word-limit
          />
        </a-form-item>
        <a-form-item v-if="editingPermission" label="状态">
          <a-radio-group v-model="permissionForm.status" type="button">
            <a-radio value="active">启用</a-radio>
            <a-radio value="inactive">停用</a-radio>
          </a-radio-group>
        </a-form-item>
      </a-form>
    </a-modal>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { request } from '../api/client';
  import { useAuthStore } from '../store';
  import type {
    AccessPermission,
    AccessPermissionGroup,
    AccessRole,
  } from '../types';
  import { apiErrorMessage } from '../utils/admin-forms';
  import { operationLabel } from '../utils/labels';

  const auth = useAuthStore();
  const activeTab = ref<'roles' | 'permissions'>('roles');
  const roles = ref<AccessRole[]>([]);
  const permissionGroups = ref<AccessPermissionGroup[]>([]);
  const loading = ref(false);
  const savingRole = ref(false);
  const savingPermission = ref(false);
  const roleVisible = ref(false);
  const permissionVisible = ref(false);
  const editingRole = ref<AccessRole | null>(null);
  const editingPermission = ref<AccessPermission | null>(null);

  const canManageRoles = computed(() =>
    Boolean(auth.user?.permissions.includes('access.role.manage'))
  );
  const canManagePermissions = computed(() =>
    Boolean(auth.user?.permissions.includes('access.permission.manage'))
  );
  const canManageSystemAccess = computed(() =>
    Boolean(auth.user?.permissions.includes('access.system_role.assign'))
  );
  const permissions = computed(() =>
    permissionGroups.value.flatMap((group) => group.permissions)
  );
  const roleForm = reactive({
    code: '',
    name: '',
    description: '',
    permissions: [] as string[],
  });
  const permissionForm = reactive({
    resource: '',
    operation: '',
    name: '',
    description: '',
    status: 'active' as 'active' | 'inactive',
  });
  const permissionCodePreview = computed(() => {
    const resource = permissionForm.resource.trim();
    const operation = permissionForm.operation.trim();
    return resource && operation ? `${resource}.${operation}` : '';
  });

  const load = async (): Promise<void> => {
    loading.value = true;
    try {
      const [roleRows, groups] = await Promise.all([
        request<AccessRole[]>({ url: '/admin/v1/access/roles' }),
        request<AccessPermissionGroup[]>({
          url: '/admin/v1/access/permissions',
        }),
      ]);
      roles.value = roleRows;
      permissionGroups.value = groups;
    } catch (error) {
      Message.error(apiErrorMessage(error, '权限数据加载失败'));
    } finally {
      loading.value = false;
    }
  };

  const openCreateRole = (): void => {
    editingRole.value = null;
    Object.assign(roleForm, {
      code: '',
      name: '',
      description: '',
      permissions: [],
    });
    roleVisible.value = true;
  };
  const openEditRole = (role: AccessRole): void => {
    editingRole.value = role;
    Object.assign(roleForm, {
      code: role.code,
      name: role.name,
      description: role.description || '',
      permissions: role.permissions.map((item) => item.code),
    });
    roleVisible.value = true;
  };
  const saveRole = async (): Promise<void> => {
    if (
      !roleForm.name.trim() ||
      (!editingRole.value && !roleForm.code.trim())
    ) {
      Message.warning('请完整填写角色编码和名称');
      return;
    }
    savingRole.value = true;
    try {
      await request({
        url: `/admin/v1/access/roles${
          editingRole.value ? `/${editingRole.value.id}` : ''
        }`,
        method: editingRole.value ? 'put' : 'post',
        data: {
          code: roleForm.code,
          name: roleForm.name.trim(),
          description: roleForm.description.trim() || null,
          permissions: roleForm.permissions,
        },
      });
      Message.success('角色已保存');
      roleVisible.value = false;
      await load();
    } catch (error) {
      Message.error(apiErrorMessage(error, '角色保存失败'));
    } finally {
      savingRole.value = false;
    }
  };
  const deleteRole = async (role: AccessRole): Promise<void> => {
    try {
      await request({
        url: `/admin/v1/access/roles/${role.id}`,
        method: 'delete',
      });
      Message.success('角色已删除');
      await load();
    } catch (error) {
      Message.error(apiErrorMessage(error, '角色删除失败'));
    }
  };

  const openCreatePermission = (): void => {
    editingPermission.value = null;
    Object.assign(permissionForm, {
      resource: '',
      operation: '',
      name: '',
      description: '',
      status: 'active',
    });
    permissionVisible.value = true;
  };
  const openEditPermission = (permission: AccessPermission): void => {
    editingPermission.value = permission;
    Object.assign(permissionForm, {
      resource: permission.resource,
      operation: permission.operation,
      name: permission.name,
      description: permission.description || '',
      status: permission.status,
    });
    permissionVisible.value = true;
  };
  const savePermission = async (): Promise<void> => {
    if (
      !permissionForm.resource.trim() ||
      !permissionForm.operation.trim() ||
      !permissionForm.name.trim()
    ) {
      Message.warning('请完整填写资源、操作和权限名称');
      return;
    }
    savingPermission.value = true;
    try {
      await request({
        url: `/admin/v1/access/permissions${
          editingPermission.value ? `/${editingPermission.value.id}` : ''
        }`,
        method: editingPermission.value ? 'put' : 'post',
        data: editingPermission.value
          ? {
              name: permissionForm.name.trim(),
              description: permissionForm.description.trim() || null,
              status: permissionForm.status,
            }
          : {
              resource: permissionForm.resource.trim(),
              operation: permissionForm.operation.trim(),
              name: permissionForm.name.trim(),
              description: permissionForm.description.trim() || null,
            },
      });
      Message.success('权限已保存');
      permissionVisible.value = false;
      await load();
    } catch (error) {
      Message.error(apiErrorMessage(error, '权限保存失败'));
    } finally {
      savingPermission.value = false;
    }
  };
  const deletePermission = async (
    permission: AccessPermission
  ): Promise<void> => {
    try {
      await request({
        url: `/admin/v1/access/permissions/${permission.id}`,
        method: 'delete',
      });
      Message.success('权限已删除');
      await load();
    } catch (error) {
      Message.error(apiErrorMessage(error, '权限删除失败'));
    }
  };

  onMounted(load);
</script>

<style scoped lang="less">
  .primary-cell strong,
  .primary-cell span {
    display: block;
  }
  .primary-cell span {
    margin-top: 3px;
    color: var(--muted);
    font-size: 11px;
  }
  .muted {
    color: var(--muted);
  }
  code {
    color: var(--brand-blue-deep);
    font-family: 'SFMono-Regular', Consolas, monospace;
    font-size: 12px;
  }
  .form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
  }
  .permission-selector {
    display: block;
    width: 100%;
    max-height: 390px;
    overflow-y: auto;
    border: 1px solid var(--line);
  }
  .permission-group {
    padding: 14px 16px;
  }
  .permission-group + .permission-group {
    border-top: 1px solid var(--line);
  }
  .permission-group header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 10px;
  }
  .permission-group header span {
    color: var(--muted);
    font-size: 12px;
  }
  .permission-group :deep(.arco-checkbox) {
    width: calc(50% - 8px);
    margin: 4px 4px 4px 0;
  }
  .permission-group .mono {
    margin-left: 5px;
    color: var(--muted);
    font-size: 11px;
  }
  .code-preview {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin: -4px 0 18px;
    padding: 9px 12px;
    color: var(--muted);
    background: var(--color-fill-1);
    border: 1px solid var(--color-border-2);
    border-radius: 4px;
    font-size: 12px;
  }
  @media (max-width: 900px) {
    .form-grid {
      grid-template-columns: 1fr;
      gap: 0;
    }
    .permission-group :deep(.arco-checkbox) {
      width: 100%;
    }
  }
</style>
