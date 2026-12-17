<template>
  <section>
    <header class="page-header">
      <div
        ><span class="page-kicker">实名审核</span><h2>实名审核</h2
        ><p>仅查看脱敏信息并记录审核结果，原始证件资料不会在后台展示。</p></div
      >
      <a-space
        ><a-select
          v-model="status"
          style="width: 140px"
          @change="onStatusChange"
          ><a-option value="">全部状态</a-option
          ><a-option value="pending">待审核</a-option
          ><a-option value="approved">已通过</a-option
          ><a-option value="rejected">已驳回</a-option></a-select
        ><a-button :loading="loading" @click="refresh"
          ><icon-refresh />刷新</a-button
        ></a-space
      >
    </header>
    <section class="content-band">
      <a-table
        :data="rows"
        :loading="loading"
        :pagination="{ pageSize: 20, total }"
        row-key="id"
        @page-change="changePage"
      >
        <template #columns>
          <a-table-column title="用户" :width="180"
            ><template #cell="{ record }"
              ><strong>{{ record.username }}</strong
              ><span class="subline">{{
                record.email || record.phone || '-'
              }}</span></template
            ></a-table-column
          >
          <a-table-column
            title="证件号码"
            data-index="id_number_masked"
            :width="190"
          />
          <a-table-column
            title="认证手机号"
            data-index="mobile_masked"
            :width="150"
          />
          <a-table-column title="提交时间" :width="180"
            ><template #cell="{ record }">{{
              formatDate(record.submitted_at)
            }}</template></a-table-column
          >
          <a-table-column title="状态" :width="110"
            ><template #cell="{ record }"
              ><a-tag :color="statusColor(record.status)">{{
                statusLabel(record.status)
              }}</a-tag></template
            ></a-table-column
          >
          <a-table-column title="审核备注" data-index="reject_reason" />
          <a-table-column title="操作" :width="180" fixed="right"
            ><template #cell="{ record }"
              ><a-space v-if="record.status === 'pending'"
                ><a-button
                  type="primary"
                  size="small"
                  @click="review(record, 'approved')"
                  >通过</a-button
                ><a-button
                  status="danger"
                  size="small"
                  @click="openReject(record)"
                  >驳回</a-button
                ></a-space
              ><span v-else class="muted">已处理</span></template
            ></a-table-column
          >
        </template>
        <template #empty><a-empty description="暂无实名认证记录" /></template>
      </a-table>
    </section>
    <a-modal
      v-model:visible="rejectVisible"
      title="驳回实名申请"
      :ok-loading="saving"
      :ok-button-props="{ status: 'danger' }"
      @ok="confirmReject"
      ><a-form :model="rejectForm" layout="vertical"
        ><a-form-item label="驳回原因" required
          ><a-textarea
            v-model="rejectForm.reason"
            :max-length="500"
            show-word-limit
            placeholder="请说明需要补充或修正的资料" /></a-form-item></a-form
    ></a-modal>
  </section>
</template>

<script setup lang="ts">
  import { onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import dayjs from 'dayjs';
  import { request } from '../api/client';
  import type { PageData } from '../types';

  interface Row {
    id: number;
    username: string;
    email: string | null;
    phone: string | null;
    id_number_masked: string;
    mobile_masked: string | null;
    status: string;
    reject_reason: string | null;
    submitted_at: string | null;
  }
  const rows = ref<Row[]>([]);
  const loading = ref(false);
  const saving = ref(false);
  const status = ref('');
  const page = ref(1);
  const total = ref(0);
  const rejectVisible = ref(false);
  const selected = ref<Row | null>(null);
  const rejectForm = reactive({ reason: '' });
  const formatDate = (value: string | null): string =>
    value ? dayjs(value).format('YYYY-MM-DD HH:mm:ss') : '-';
  const statusLabel = (value: string): string =>
    ({ pending: '待审核', approved: '已通过', rejected: '已驳回' }[value] ||
    '状态未知');
  const statusColor = (value: string): string =>
    ({ pending: 'arcoblue', approved: 'green', rejected: 'orange' }[value] ||
    'gray');
  const load = async (nextPage = page.value): Promise<void> => {
    loading.value = true;
    page.value = nextPage;
    try {
      const data = await request<PageData<Row>>({
        url: '/admin/v1/identity-verifications',
        params: {
          status: status.value || undefined,
          page: nextPage,
          page_size: 20,
        },
      });
      rows.value = data.data;
      total.value = data.total || data.data.length;
    } catch {
      Message.error('实名认证记录加载失败');
    } finally {
      loading.value = false;
    }
  };
  const changePage = (value: number): Promise<void> => load(value);
  const onStatusChange = (): Promise<void> => load(1);
  const refresh = (): Promise<void> => load(page.value);
  const review = async (
    row: Row,
    nextStatus: 'approved' | 'rejected',
    reason?: string
  ): Promise<void> => {
    saving.value = true;
    try {
      await request({
        url: `/admin/v1/identity-verifications/${row.id}/review`,
        method: 'put',
        data: { status: nextStatus, reject_reason: reason },
      });
      Message.success(nextStatus === 'approved' ? '认证已通过' : '认证已驳回');
      rejectVisible.value = false;
      await load();
    } catch {
      Message.error('审核操作失败');
    } finally {
      saving.value = false;
    }
  };
  const openReject = (row: Row): void => {
    selected.value = row;
    rejectForm.reason = '';
    rejectVisible.value = true;
  };
  const confirmReject = async (): Promise<void> => {
    if (!rejectForm.reason.trim() || !selected.value) {
      Message.warning('请填写驳回原因');
      return;
    }
    await review(selected.value, 'rejected', rejectForm.reason.trim());
  };
  onMounted(() => load(1));
</script>

<style scoped lang="less">
  .subline {
    display: block;
    margin-top: 4px;
    color: var(--muted);
    font-size: 11px;
  }
  .muted {
    color: var(--muted);
    font-size: 12px;
  }
</style>
