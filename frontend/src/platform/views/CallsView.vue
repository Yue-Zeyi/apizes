<template>
  <section>
    <header class="page-header">
      <div
        ><span class="page-kicker">请求记录追踪</span><h2>调用记录</h2
        ><p>按用户与时间范围使用游标分页，明细载荷与账务事实分离存储。</p></div
      >
      <a-button @click="load"><icon-refresh />刷新</a-button>
    </header>
    <div class="filter-bar">
      <a-range-picker v-model="dateRange" show-time />
      <a-select
        v-model="productId"
        allow-clear
        placeholder="全部商品"
        :style="{ width: '190px' }"
        ><a-option
          v-for="product in products"
          :key="product.id"
          :value="product.id"
          >{{ product.name }}</a-option
        ></a-select
      >
      <a-input
        v-model="requestId"
        allow-clear
        placeholder="请求 ID"
        :style="{ width: '220px' }"
      />
      <a-select
        v-model="status"
        allow-clear
        placeholder="全部状态"
        :style="{ width: '150px' }"
        ><a-option value="success">成功</a-option
        ><a-option value="failed">失败</a-option
        ><a-option value="pending">待补偿</a-option
        ><a-option value="refunded">已退款</a-option></a-select
      >
      <a-button type="primary" @click="load"><icon-search />查询</a-button>
    </div>
    <div class="content-band">
      <a-table
        :loading="loading"
        :data="calls"
        :pagination="false"
        :scroll="{ x: 1180 }"
        row-key="id"
      >
        <template #columns>
          <a-table-column title="请求 ID" :width="220"
            ><template #cell="{ record }"
              ><span class="mono">{{ record.request_id }}</span></template
            ></a-table-column
          >
          <a-table-column title="结果" :width="150"
            ><template #cell="{ record }"
              ><a-tag :color="statusColor(record.status)">{{
                resultCodeLabel(record.result_code)
              }}</a-tag></template
            ></a-table-column
          >
          <a-table-column title="计费来源"
            ><template #cell="{ record }">{{
              billingSourceLabel(record.billing_source)
            }}</template></a-table-column
          >
          <a-table-column title="销售额"
            ><template #cell="{ record }">{{
              formatMoney(record.selling_amount)
            }}</template></a-table-column
          >
          <a-table-column title="耗时"
            ><template #cell="{ record }">{{
              record.latency_ms ? `${record.latency_ms} ms` : '-'
            }}</template></a-table-column
          >
          <a-table-column title="时间" data-index="created_at" :width="190" />
          <a-table-column title="操作" :width="90" fixed="right"
            ><template #cell="{ record }"
              ><a-button
                type="text"
                :loading="detailLoading && detailId === record.id"
                @click="openDetail(record)"
                >详情</a-button
              ></template
            ></a-table-column
          >
        </template>
        <template #empty
          ><div class="empty-wrap"
            ><a-empty description="该时间范围暂无调用" /></div
        ></template>
      </a-table>
      <div v-if="nextCursor" class="load-more"
        ><a-button :loading="loadingMore" @click="loadMore"
          >加载更多</a-button
        ></div
      >
    </div>
    <a-drawer v-model:visible="detailVisible" title="调用详情" :width="760">
      <a-descriptions v-if="detail" :column="2" bordered>
        <a-descriptions-item label="请求 ID">{{
          detail.call.request_id
        }}</a-descriptions-item
        ><a-descriptions-item label="状态">{{
          callStatusLabel(detail.call.status)
        }}</a-descriptions-item>
        <a-descriptions-item label="结果码">{{
          resultCodeLabel(detail.call.result_code)
        }}</a-descriptions-item
        ><a-descriptions-item label="详情状态">{{
          detailsStatusLabel(detail.call.details_status)
        }}</a-descriptions-item>
        <a-descriptions-item label="耗时">{{
          detail.call.latency_ms ? `${detail.call.latency_ms} ms` : '-'
        }}</a-descriptions-item>
        <a-descriptions-item label="销售额">{{
          formatMoney(String(detail.call.selling_amount || '0'))
        }}</a-descriptions-item
        ><a-descriptions-item label="退款金额">{{
          formatMoney(String(detail.call.refund_amount || '0'))
        }}</a-descriptions-item>
      </a-descriptions>
      <a-tabs
        v-if="detail"
        default-active-key="platform-response"
        class="detail-tabs"
      >
        <a-tab-pane key="platform-request" title="平台请求">
          <a-alert type="info" show-icon
            >以下为您提交给平台的原始请求参数。</a-alert
          >
          <pre class="json-block">{{
            pretty(detail.payload?.request_snapshot)
          }}</pre>
        </a-tab-pane>
        <a-tab-pane key="platform-response" title="平台响应">
          <a-alert type="success" show-icon
            >以下为平台最终返回给您的原始响应。</a-alert
          >
          <pre class="json-block">{{
            pretty(detail.payload?.response_snapshot)
          }}</pre>
        </a-tab-pane>
      </a-tabs>
      <a-alert v-if="detail?.payload?.archived_at" type="info"
        >该详情已归档，热库大字段已清理：{{
          detail.payload.archive_path || '归档文件'
        }}</a-alert
      >
    </a-drawer>
  </section>
</template>

<script setup lang="ts">
  import { onMounted, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { request } from '../api/client';
  import { formatMoney } from '../utils/billing';
  import {
    billingSourceLabel,
    callStatusLabel,
    detailsStatusLabel,
    resultCodeLabel,
    statusColor,
  } from '../utils/labels';
  import type { ApiProduct, CallDetailData, PageData } from '../types';

  interface CallRow {
    id: number;
    request_id: string;
    result_code: string;
    status: string;
    billing_source: string;
    selling_amount: string;
    refund_amount: string;
    details_status: string;
    error_message: string | null;
    latency_ms: number | null;
    created_at: string;
  }
  const calls = ref<CallRow[]>([]);
  const products = ref<Pick<ApiProduct, 'id' | 'name'>[]>([]);
  const nextCursor = ref<string | null>(null);
  const loading = ref(false);
  const loadingMore = ref(false);
  const detailLoading = ref(false);
  const detailId = ref<number | null>(null);
  const detailVisible = ref(false);
  const detail = ref<CallDetailData | null>(null);
  const status = ref<string>();
  const productId = ref<number>();
  const requestId = ref('');
  const dateRange = ref<string[]>([]);
  const params = () => ({
    status: status.value,
    product_id: productId.value,
    request_id: requestId.value || undefined,
    from: dateRange.value?.[0],
    to: dateRange.value?.[1],
    page_size: 30,
  });
  const load = async () => {
    loading.value = true;
    try {
      const page = await request<PageData<CallRow>>({
        url: '/console/v1/calls',
        params: params(),
      });
      calls.value = page.data;
      nextCursor.value = page.next_cursor || null;
    } catch {
      Message.error('调用记录加载失败');
    } finally {
      loading.value = false;
    }
  };
  const loadMore = async () => {
    if (!nextCursor.value) return;
    loadingMore.value = true;
    try {
      const page = await request<PageData<CallRow>>({
        url: '/console/v1/calls',
        params: { ...params(), cursor: nextCursor.value },
      });
      calls.value.push(...page.data);
      nextCursor.value = page.next_cursor || null;
    } catch {
      Message.error('更多调用记录加载失败');
    } finally {
      loadingMore.value = false;
    }
  };
  const openDetail = async (row: CallRow) => {
    detailId.value = row.id;
    detailLoading.value = true;
    try {
      detail.value = await request<CallDetailData>({
        url: `/console/v1/calls/${row.id}`,
      });
      detailVisible.value = true;
    } catch {
      Message.error('调用详情加载失败');
    } finally {
      detailLoading.value = false;
    }
  };
  const pretty = (value: unknown) =>
    value ? JSON.stringify(value, null, 2) : '暂无详情';
  onMounted(async () => {
    await Promise.all([
      load(),
      request<ApiProduct[]>({ url: '/console/v1/products' })
        .then((items) => {
          products.value = items.map((item) => ({
            id: item.id,
            name: item.name,
          }));
        })
        .catch(() => Message.error('商品筛选项加载失败')),
    ]);
  });
</script>

<style scoped lang="less">
  .filter-bar {
    display: flex;
    gap: 10px;
    align-items: center;
    margin-bottom: 14px;
    padding: 12px;
    background: var(--surface);
    border: 1px solid var(--color-border-2);
    border-radius: 6px;
  }
  .load-more {
    padding: 14px;
    text-align: center;
    border-top: 1px solid var(--line);
  }
  .json-block {
    max-height: 260px;
    overflow: auto;
    margin: 0;
    padding: 12px;
    color: var(--color-text-2);
    background: var(--color-fill-1);
    border: 1px solid var(--color-border-2);
    border-radius: 4px;
    white-space: pre-wrap;
    word-break: break-word;
  }
  .detail-tabs {
    margin-top: 18px;
  }
  .detail-tabs .arco-alert {
    margin-bottom: 12px;
  }
  .upstream-meta {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 14px;
    color: var(--muted);
    font-size: 12px;
  }
  .raw-response {
    min-height: 180px;
    color: var(--brand-blue-soft);
    background: var(--surface-strong);
    border: 1px solid var(--surface-strong-line);
    font-family: 'SFMono-Regular', Consolas, monospace;
  }
  .transport-error {
    margin-top: 12px;
    padding: 10px 12px;
    color: var(--danger);
    background: var(--color-danger-light-1);
    border: 1px solid var(--color-danger-light-3);
    border-radius: 4px;
    word-break: break-word;
  }
  @media (max-width: 900px) {
    .filter-bar {
      align-items: stretch;
      flex-direction: column;
    }
  }
</style>
