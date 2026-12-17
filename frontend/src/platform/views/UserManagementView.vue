<template>
  <section class="user-management">
    <header class="page-header">
      <div>
        <span class="page-kicker">用户身份与运营</span>
        <h2>用户运营</h2>
        <p>统一查看账户、消费和资金状态，余额变更全程留痕并支持幂等重试。</p>
      </div>
      <a-button :loading="loading" @click="loadUsers(page)"
        ><icon-refresh />刷新</a-button
      >
    </header>

    <section class="content-band filter-band">
      <a-input-search
        v-model="filters.keyword"
        class="keyword-input"
        allow-clear
        placeholder="搜索用户名、邮箱或手机号"
        @search="applyFilters"
        @press-enter="applyFilters"
      />
      <a-select
        v-model="filters.status"
        allow-clear
        placeholder="全部状态"
        @change="applyFilters"
        ><a-option value="active">正常</a-option
        ><a-option value="frozen">已冻结</a-option
        ><a-option value="closed">已关闭</a-option></a-select
      >
      <a-select
        v-model="filters.role"
        allow-clear
        placeholder="全部角色"
        @change="applyFilters"
        ><a-option
          v-for="role in roleOptions"
          :key="role.code"
          :value="role.code"
          >{{ role.name }}</a-option
        ></a-select
      >
      <a-button @click="resetFilters"><icon-undo />重置</a-button>
    </section>

    <section class="content-band table-band">
      <header class="band-header"
        ><div
          ><h3>账户列表</h3
          ><span>共 {{ total.toLocaleString() }} 个账户</span></div
        ></header
      >
      <a-table
        :data="users"
        :loading="loading"
        :pagination="false"
        :scroll="{ x: 1940 }"
        row-key="id"
      >
        <template #columns>
          <a-table-column title="用户" :width="200" fixed="left"
            ><template #cell="{ record }"
              ><div class="identity-cell"
                ><a-avatar :size="34">{{
                  record.username.slice(0, 1).toUpperCase()
                }}</a-avatar
                ><div
                  ><strong>{{ record.username }}</strong
                  ><span class="mono">ID {{ record.id }}</span></div
                ></div
              ></template
            ></a-table-column
          >
          <a-table-column title="联系方式" :width="220"
            ><template #cell="{ record }"
              ><div class="contact-cell"
                ><span>{{ record.email || '未设置邮箱' }}</span
                ><small>{{ record.phone || '未设置手机号' }}</small></div
              ></template
            ></a-table-column
          >
          <a-table-column title="可用余额" :width="140"
            ><template #cell="{ record }"
              ><strong class="money"
                >¥ {{ money(record.wallet?.balance) }}</strong
              ><small
                v-if="record.wallet?.frozen_balance !== '0.000000'"
                class="frozen-text"
                >冻结 ¥ {{ money(record.wallet?.frozen_balance) }}</small
              ></template
            ></a-table-column
          >
          <a-table-column title="调用统计" :width="150"
            ><template #cell="{ record }"
              ><div class="metric-cell"
                ><strong>{{ record.stats.calls_total.toLocaleString() }}</strong
                ><small
                  >成功 {{ record.stats.calls_success.toLocaleString() }}</small
                ></div
              ></template
            ></a-table-column
          >
          <a-table-column title="累计消费" :width="130"
            ><template #cell="{ record }"
              ><span class="money"
                >¥ {{ money(record.stats.spend_amount) }}</span
              ></template
            ></a-table-column
          >
          <a-table-column title="套餐" :width="90"
            ><template #cell="{ record }"
              ><a-tag color="arcoblue"
                >{{ record.stats.active_package_count }} 个有效</a-tag
              ></template
            ></a-table-column
          >
          <a-table-column title="实名" :width="90"
            ><template #cell="{ record }"
              ><a-tag :color="identityColor(record.identity_status)">{{
                identityLabel(record.identity_status)
              }}</a-tag></template
            ></a-table-column
          >
          <a-table-column title="角色" :width="210"
            ><template #cell="{ record }"
              ><div class="role-tags"
                ><a-tag
                  v-for="role in record.roles"
                  :key="role.code"
                  color="arcoblue"
                  >{{ role.name }}</a-tag
                ></div
              ></template
            ></a-table-column
          >
          <a-table-column title="状态" :width="90"
            ><template #cell="{ record }"
              ><a-tag :color="statusColor(record.status)">{{
                statusLabel(record.status)
              }}</a-tag></template
            ></a-table-column
          >
          <a-table-column title="最近登录" :width="170"
            ><template #cell="{ record }">{{
              record.last_login_at || '从未登录'
            }}</template></a-table-column
          >
          <a-table-column title="最近操作" :width="170"
            ><template #cell="{ record }">{{
              record.last_operation_at || '暂无操作'
            }}</template></a-table-column
          >
          <a-table-column title="操作" :width="280" fixed="right"
            ><template #cell="{ record }"
              ><a-space
                ><a-button type="text" @click="openDetail(record)"
                  ><icon-eye />详情</a-button
                ><a-button
                  v-if="canAdjustWallet"
                  type="text"
                  @click="openAdjustment(record)"
                  ><icon-file />调余额</a-button
                ><a-button
                  v-if="canManageUsers"
                  type="text"
                  @click="openEditor(record)"
                  ><icon-edit />权限</a-button
                ></a-space
              ></template
            ></a-table-column
          >
        </template>
        <template #empty
          ><div class="empty-wrap"
            ><a-empty description="没有符合条件的用户" /></div
        ></template>
      </a-table>
      <footer class="pagination-bar"
        ><a-pagination
          :current="page"
          :page-size="20"
          :total="total"
          show-total
          @change="loadUsers"
      /></footer>
    </section>

    <a-drawer
      v-model:visible="detailVisible"
      :width="720"
      :footer="false"
      unmount-on-close
    >
      <template #title>用户详情 · {{ detailUser?.username }}</template>
      <div v-if="detailUser" class="detail-body">
        <div class="detail-hero"
          ><a-avatar :size="48">{{
            detailUser.username.slice(0, 1).toUpperCase()
          }}</a-avatar
          ><div
            ><h3>{{ detailUser.username }}</h3
            ><span>{{
              detailUser.email || detailUser.phone || `用户 ID ${detailUser.id}`
            }}</span></div
          ><a-tag :color="statusColor(detailUser.status)">{{
            statusLabel(detailUser.status)
          }}</a-tag></div
        >
        <div class="stat-grid"
          ><div
            ><span>可用余额</span
            ><strong>¥ {{ money(detailUser.wallet?.balance) }}</strong></div
          ><div
            ><span>冻结余额</span
            ><strong
              >¥ {{ money(detailUser.wallet?.frozen_balance) }}</strong
            ></div
          ><div
            ><span>累计调用</span
            ><strong>{{
              detailUser.stats.calls_total.toLocaleString()
            }}</strong></div
          ><div
            ><span>累计消费</span
            ><strong>¥ {{ money(detailUser.stats.spend_amount) }}</strong></div
          ><div
            ><span>调用密钥</span
            ><strong>{{ detailUser.stats.api_key_count }}</strong></div
          ><div
            ><span>有效套餐</span
            ><strong>{{ detailUser.stats.active_package_count }}</strong></div
          ></div
        >
        <div v-if="detailPermissions.length" class="permission-summary">
          <span>权限摘要</span>
          <a-tag color="arcoblue"
            >已分配 {{ detailPermissions.length }} 项权限</a-tag
          >
        </div>
        <a-tabs default-active-key="ledger">
          <a-tab-pane key="ledger" title="最近钱包流水"
            ><a-table
              :data="detailLedger"
              :pagination="false"
              :scroll="{ y: 300, x: 620 }"
              row-key="id"
              size="small"
              ><template #columns
                ><a-table-column title="类型" :width="90"
                  ><template #cell="{ record }"
                    ><a-tag>{{
                      ledgerTypeLabel(record.entry_type)
                    }}</a-tag></template
                  ></a-table-column
                ><a-table-column title="变动" :width="110"
                  ><template #cell="{ record }"
                    ><strong
                      :class="
                        Number(record.amount) < 0 ? 'negative' : 'positive'
                      "
                      >{{ Number(record.amount) < 0 ? '' : '+'
                      }}{{ money(record.amount) }}</strong
                    ></template
                  ></a-table-column
                ><a-table-column
                  title="变更前"
                  data-index="balance_before"
                  :width="110" /><a-table-column
                  title="变更后"
                  data-index="balance_after"
                  :width="110" /><a-table-column
                  title="备注"
                  data-index="remark"
                  :width="180" /><a-table-column
                  title="时间"
                  data-index="created_at"
                  :width="165" /></template
              ><template #empty
                ><a-empty description="暂无钱包流水" /></template></a-table
          ></a-tab-pane>
          <a-tab-pane key="audits" title="最近操作记录"
            ><a-timeline v-if="detailAudits.length"
              ><a-timeline-item v-for="audit in detailAudits" :key="audit.id"
                ><strong>{{ auditActionLabel(audit.action) }}</strong
                ><span class="timeline-meta"
                  >{{ audit.remark || '系统操作' }} ·
                  {{ audit.created_at }}</span
                ></a-timeline-item
              ></a-timeline
            ><a-empty v-else description="暂无相关操作记录"
          /></a-tab-pane>
        </a-tabs>
      </div>
    </a-drawer>

    <a-modal
      v-model:visible="adjustmentVisible"
      title="调整用户余额"
      width="min(520px, calc(100vw - 32px))"
      :ok-loading="adjusting"
      :ok-button-props="{
        status: adjustmentForm.direction === 'debit' ? 'danger' : 'normal',
      }"
      @ok="submitAdjustment"
    >
      <div v-if="adjustingUser" class="adjustment-body"
        ><a-alert type="info"
          >{{ adjustingUser.username }} 当前可用余额 ¥
          {{ money(adjustingUser.wallet?.balance) }}，冻结余额 ¥
          {{ money(adjustingUser.wallet?.frozen_balance) }}。</a-alert
        ><a-radio-group v-model="adjustmentForm.direction" type="button"
          ><a-radio value="credit"><icon-plus />增加余额</a-radio
          ><a-radio value="debit"
            ><icon-minus />扣减余额</a-radio
          ></a-radio-group
        ><a-form :model="adjustmentForm" layout="vertical"
          ><a-form-item label="调整金额" required
            ><a-input
              v-model="adjustmentForm.amount"
              placeholder="例如 10.000000"
              ><template #prefix>¥</template></a-input
            ></a-form-item
          ><a-form-item label="调整原因" required
            ><a-textarea
              v-model="adjustmentForm.reason"
              :max-length="500"
              show-word-limit
              placeholder="请填写业务原因，便于审计追踪" /></a-form-item></a-form
        ><a-alert v-if="adjustmentForm.direction === 'debit'" type="warning"
          >扣减后余额不能低于冻结余额，操作将立即生效且不可撤销。</a-alert
        ></div
      >
    </a-modal>

    <a-drawer
      v-model:visible="editorVisible"
      :width="440"
      :footer="false"
      unmount-on-close
      ><template #title>编辑账户权限</template
      ><div v-if="editingUser" class="editor-body"
        ><div class="editor-identity"
          ><a-avatar :size="42">{{
            editingUser.username.slice(0, 1).toUpperCase()
          }}</a-avatar
          ><div
            ><strong>{{ editingUser.username }}</strong
            ><span>{{
              editingUser.email ||
              editingUser.phone ||
              `用户 ID ${editingUser.id}`
            }}</span></div
          ></div
        ><a-alert v-if="isEditingSelf" type="info"
          >当前登录账户不能被冻结或关闭，超级管理员也不能移除自己的最高权限。</a-alert
        ><a-form :model="editForm" layout="vertical"
          ><a-form-item label="账户状态" required
            ><a-select v-model="editForm.status" :disabled="isEditingSelf"
              ><a-option value="active">正常</a-option
              ><a-option value="frozen">冻结</a-option
              ><a-option value="closed">关闭</a-option></a-select
            ></a-form-item
          ><a-form-item label="角色" required
            ><a-select
              v-model="editForm.roles"
              multiple
              :max-tag-count="3"
              placeholder="至少选择一个角色"
              ><a-option
                v-for="role in roleOptions"
                :key="role.code"
                :value="role.code"
                :disabled="!role.assignable"
                ><div class="role-option"
                  ><span>{{ role.name }}</span
                  ><small>{{ role.description }}</small></div
                ></a-option
              ></a-select
            ></a-form-item
          ></a-form
        ><div class="editor-actions"
          ><a-button @click="editorVisible = false">取消</a-button
          ><a-button type="primary" :loading="saving" @click="saveUser"
            ><icon-save />保存变更</a-button
          ></div
        ></div
      ></a-drawer
    >
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { request } from '../api/client';
  import { useAuthStore } from '../store';
  import type { AdminRoleOption, AdminUser, PageData } from '../types';
  import { apiErrorMessage } from '../utils/admin-forms';

  interface LedgerRow {
    id: number;
    entry_type: string;
    amount: string;
    balance_before: string;
    balance_after: string;
    remark: string | null;
    created_at: string;
  }
  interface AuditRow {
    id: number;
    action: string;
    remark: string | null;
    created_at: string;
  }
  interface UserDetailResponse {
    user: AdminUser;
    permission_codes: string[];
    wallet_ledger: LedgerRow[];
    audits: AuditRow[];
  }
  const auth = useAuthStore();
  const users = ref<AdminUser[]>([]);
  const roleOptions = ref<AdminRoleOption[]>([]);
  const loading = ref(false);
  const saving = ref(false);
  const adjusting = ref(false);
  const page = ref(1);
  const total = ref(0);
  const filters = reactive({ keyword: '', status: '', role: '' });
  const detailVisible = ref(false);
  const detailUser = ref<AdminUser | null>(null);
  const detailPermissions = ref<string[]>([]);
  const detailLedger = ref<LedgerRow[]>([]);
  const detailAudits = ref<AuditRow[]>([]);
  const adjustmentVisible = ref(false);
  const adjustingUser = ref<AdminUser | null>(null);
  const adjustmentForm = reactive({
    direction: 'credit' as 'credit' | 'debit',
    amount: '',
    reason: '',
  });
  const editorVisible = ref(false);
  const editingUser = ref<AdminUser | null>(null);
  const editForm = reactive<{ status: AdminUser['status']; roles: string[] }>({
    status: 'active',
    roles: [],
  });
  const isEditingSelf = computed(() => editingUser.value?.id === auth.user?.id);
  const canManageUsers = computed(() =>
    Boolean(auth.user?.permissions.includes('user.manage'))
  );
  const canAdjustWallet = computed(() =>
    Boolean(auth.user?.permissions.includes('wallet.adjust'))
  );
  const money = (value: string | null | undefined): string =>
    Number(value || 0).toFixed(6);
  const statusLabel = (status: string): string =>
    ({ active: '正常', frozen: '已冻结', closed: '已关闭' }[status] ||
    '状态未知');
  const statusColor = (status: string): string =>
    ({ active: 'green', frozen: 'orange', closed: 'red' }[status] || 'gray');
  const identityLabel = (status?: string | null): string =>
    ({ approved: '已认证', pending: '审核中', rejected: '已驳回' }[
      status || ''
    ] || '未认证');
  const identityColor = (status?: string | null): string =>
    ({ approved: 'green', pending: 'orange', rejected: 'red' }[status || ''] ||
    'gray');
  const ledgerTypeLabel = (type: string): string =>
    ({
      recharge: '充值',
      consume: '消费',
      refund: '退款',
      adjust: '人工调整',
      reserve: '预占',
      release: '释放',
    }[type] || '其他流水');
  const auditActionLabel = (action: string): string =>
    ({
      'wallet.adjust': '调整用户余额',
      'user.update': '更新用户权限',
      'account.identity.review': '审核实名申请',
    }[action] || '其他操作');
  const loadRoles = async (): Promise<void> => {
    try {
      roleOptions.value = await request<AdminRoleOption[]>({
        url: '/admin/v1/roles',
      });
    } catch (error) {
      Message.error(apiErrorMessage(error, '角色选项加载失败'));
    }
  };
  const loadUsers = async (nextPage = 1): Promise<void> => {
    loading.value = true;
    try {
      const response = await request<PageData<AdminUser>>({
        url: '/admin/v1/users',
        params: {
          page: nextPage,
          keyword: filters.keyword.trim() || undefined,
          status: filters.status || undefined,
          role: filters.role || undefined,
        },
      });
      users.value = response.data;
      total.value = response.total || 0;
      page.value = response.current_page || nextPage;
    } catch (error) {
      Message.error(apiErrorMessage(error, '用户列表加载失败'));
    } finally {
      loading.value = false;
    }
  };
  const applyFilters = (): void => {
    loadUsers(1);
  };
  const resetFilters = (): void => {
    Object.assign(filters, { keyword: '', status: '', role: '' });
    loadUsers(1);
  };
  const openEditor = (user: AdminUser): void => {
    editingUser.value = user;
    editForm.status = user.status;
    editForm.roles = user.roles.map((role) => role.code);
    editorVisible.value = true;
  };
  const saveUser = async (): Promise<void> => {
    if (!editingUser.value) return;
    if (!editForm.roles.length) {
      Message.warning('每个账户至少需要一个角色');
      return;
    }
    saving.value = true;
    try {
      await request<AdminUser>({
        url: `/admin/v1/users/${editingUser.value.id}`,
        method: 'put',
        data: { status: editForm.status, roles: editForm.roles },
      });
      Message.success('用户权限已更新');
      editorVisible.value = false;
      await loadUsers(page.value);
    } catch (error) {
      Message.error(apiErrorMessage(error, '用户权限保存失败'));
    } finally {
      saving.value = false;
    }
  };
  const openDetail = async (user: AdminUser): Promise<void> => {
    detailUser.value = user;
    detailPermissions.value = [];
    detailLedger.value = [];
    detailAudits.value = [];
    detailVisible.value = true;
    try {
      const data = await request<UserDetailResponse>({
        url: `/admin/v1/users/${user.id}`,
      });
      detailUser.value = data.user;
      detailPermissions.value = data.permission_codes;
      detailLedger.value = data.wallet_ledger;
      detailAudits.value = data.audits;
    } catch (error) {
      Message.error(apiErrorMessage(error, '用户详情加载失败'));
    }
  };
  const openAdjustment = (user: AdminUser): void => {
    adjustingUser.value = user;
    Object.assign(adjustmentForm, {
      direction: 'credit',
      amount: '',
      reason: '',
    });
    adjustmentVisible.value = true;
  };
  const submitAdjustment = async (): Promise<void> => {
    if (!adjustingUser.value) return;
    const raw = adjustmentForm.amount.trim();
    if (!/^(?:0|[1-9]\d{0,13})(?:\.\d{1,6})?$/.test(raw) || Number(raw) <= 0) {
      Message.warning('请输入合法的正数金额，最多 6 位小数');
      return;
    }
    if (adjustmentForm.reason.trim().length < 2) {
      Message.warning('请填写至少 2 个字的调整原因');
      return;
    }
    adjusting.value = true;
    try {
      const amount = adjustmentForm.direction === 'debit' ? `-${raw}` : raw;
      await request({
        url: `/admin/v1/users/${adjustingUser.value.id}/wallet-adjustments`,
        method: 'post',
        headers: {
          'Idempotency-Key': `admin-adjust-${
            adjustingUser.value.id
          }-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
        },
        data: { amount, reason: adjustmentForm.reason.trim() },
      });
      Message.success(
        adjustmentForm.direction === 'debit' ? '余额已扣减' : '余额已增加'
      );
      adjustmentVisible.value = false;
      await loadUsers(page.value);
      if (
        detailVisible.value &&
        detailUser.value?.id === adjustingUser.value.id
      )
        await openDetail(detailUser.value);
    } catch (error) {
      Message.error(apiErrorMessage(error, '余额调整失败'));
    } finally {
      adjusting.value = false;
    }
  };
  onMounted(async () => {
    await Promise.all([
      canManageUsers.value ? loadRoles() : Promise.resolve(),
      loadUsers(),
    ]);
  });
</script>

<style scoped lang="less">
  .filter-band {
    display: grid;
    grid-template-columns: minmax(320px, 1fr) 160px 180px auto;
    gap: 10px;
    margin-bottom: 12px;
    padding: 14px;
  }
  .keyword-input {
    min-width: 0;
  }
  .table-band .band-header > div {
    display: flex;
    align-items: baseline;
    gap: 10px;
  }
  .table-band .band-header span {
    color: var(--color-text-3);
    font-size: 12px;
  }
  .identity-cell,
  .editor-identity,
  .detail-hero {
    display: flex;
    align-items: center;
    gap: 10px;
  }
  .identity-cell strong,
  .identity-cell span,
  .contact-cell span,
  .contact-cell small,
  .editor-identity strong,
  .editor-identity span,
  .detail-hero h3,
  .detail-hero span {
    display: block;
  }
  .identity-cell span,
  .contact-cell small,
  .editor-identity span,
  .detail-hero span,
  .frozen-text,
  .metric-cell small,
  .timeline-meta {
    margin-top: 3px;
    color: var(--color-text-3);
    font-size: 11px;
  }
  .contact-cell span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .role-tags {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
  }
  .money {
    font-variant-numeric: tabular-nums;
  }
  .frozen-text {
    display: block;
    color: rgb(var(--warning-7));
  }
  .metric-cell strong,
  .metric-cell small {
    display: block;
  }
  .pagination-bar {
    display: flex;
    justify-content: flex-end;
    padding: 14px 16px;
    border-top: 1px solid var(--color-border-1);
  }
  .detail-body,
  .adjustment-body,
  .editor-body {
    display: grid;
    gap: 18px;
  }
  .detail-hero {
    padding-bottom: 16px;
    border-bottom: 1px solid var(--color-border-1);
  }
  .detail-hero h3 {
    margin: 0 0 3px;
  }
  .detail-hero .arco-tag {
    margin-left: auto;
  }
  .permission-summary {
    display: grid;
    gap: 8px;
    padding: 12px;
    background: var(--color-fill-1);
    border: 1px solid var(--color-border-1);
    border-radius: 6px;
  }
  .permission-summary > span {
    color: var(--color-text-3);
    font-size: 12px;
  }
  .stat-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
  }
  .stat-grid > div {
    padding: 12px;
    background: var(--color-fill-1);
    border: 1px solid var(--color-border-1);
    border-radius: 6px;
  }
  .stat-grid span,
  .stat-grid strong {
    display: block;
  }
  .stat-grid span {
    color: var(--color-text-3);
    font-size: 12px;
  }
  .stat-grid strong {
    margin-top: 5px;
    font-size: 18px;
    font-variant-numeric: tabular-nums;
  }
  .positive {
    color: rgb(var(--success-6));
  }
  .negative {
    color: rgb(var(--danger-6));
  }
  .timeline-meta {
    display: block;
  }
  .editor-identity {
    padding-bottom: 18px;
    border-bottom: 1px solid var(--color-border-1);
  }
  .role-option small {
    display: block;
    color: var(--color-text-3);
    font-size: 11px;
  }
  .editor-actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    padding-top: 16px;
    background: var(--color-bg-popup);
    border-top: 1px solid var(--color-border-2);
  }
  @media (max-width: 900px) {
    .filter-band {
      grid-template-columns: 1fr 1fr;
    }
    .keyword-input {
      grid-column: 1 / -1;
    }
    .stat-grid {
      grid-template-columns: repeat(2, 1fr);
    }
  }
</style>
