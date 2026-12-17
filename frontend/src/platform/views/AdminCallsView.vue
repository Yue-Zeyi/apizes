<template>
  <section>
    <header class="page-header"
      ><div
        ><span class="page-kicker">调用监控追踪</span><h2>调用监控</h2
        ><p>按周期和业务维度排查失败调用、上游成本及退款事实。</p></div
      ><a-button @click="load"><icon-refresh />刷新</a-button></header
    >
    <div class="filter-bar">
      <a-range-picker v-model="dateRange" show-time /><a-select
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
      /><a-select
        v-model="status"
        allow-clear
        placeholder="全部状态"
        :style="{ width: '150px' }"
        ><a-option value="success">成功</a-option
        ><a-option value="failed">失败</a-option
        ><a-option value="pending">待补偿</a-option
        ><a-option value="refunded">已退款</a-option></a-select
      ><a-button type="primary" @click="load"><icon-search />查询</a-button>
    </div>
    <div class="content-band"
      ><a-table
        :loading="loading"
        :data="calls"
        :pagination="false"
        :scroll="{ x: 1280 }"
        row-key="id"
        ><template #columns>
          <a-table-column title="请求 ID" :width="220"
            ><template #cell="{ record }"
              ><span class="mono">{{ record.request_id }}</span></template
            ></a-table-column
          ><a-table-column
            title="用户"
            data-index="user_id"
            :width="80"
          /><a-table-column title="结果" :width="150"
            ><template #cell="{ record }"
              ><a-tag :color="statusColor(record.status)">{{
                resultCodeLabel(record.result_code)
              }}</a-tag></template
            ></a-table-column
          ><a-table-column title="计费" :width="110"
            ><template #cell="{ record }">{{
              billingSourceLabel(record.billing_source)
            }}</template></a-table-column
          ><a-table-column title="销售额"
            ><template #cell="{ record }">{{
              formatMoney(record.selling_amount)
            }}</template></a-table-column
          ><a-table-column title="成本"
            ><template #cell="{ record }">{{
              formatMoney(record.provider_cost)
            }}</template></a-table-column
          ><a-table-column title="毛利"
            ><template #cell="{ record }">{{
              formatMoney(record.platform_profit)
            }}</template></a-table-column
          ><a-table-column
            title="时间"
            data-index="created_at"
            :width="190"
          /><a-table-column title="操作" :width="140" fixed="right"
            ><template #cell="{ record }"
              ><a-space
                ><a-button
                  type="text"
                  :loading="detailLoading && detailId === record.id"
                  @click="openDetail(record)"
                  >详情</a-button
                ><a-button
                  v-if="record.status === 'success'"
                  type="text"
                  status="danger"
                  @click="openRefund(record)"
                  >退款</a-button
                ></a-space
              ></template
            ></a-table-column
          > </template
        ><template #empty
          ><div class="empty-wrap"
            ><a-empty
              description="该筛选条件暂无调用" /></div></template></a-table
      ><div v-if="nextCursor" class="load-more"
        ><a-button :loading="loadingMore" @click="loadMore"
          >加载更多</a-button
        ></div
      ></div
    >
    <a-drawer v-model:visible="detailVisible" title="调用详情" :width="760"
      ><a-descriptions v-if="detail" :column="2" bordered
        ><a-descriptions-item label="请求 ID">{{
          detail.call.request_id
        }}</a-descriptions-item
        ><a-descriptions-item label="状态">{{
          callStatusLabel(detail.call.status)
        }}</a-descriptions-item
        ><a-descriptions-item label="结果码">{{
          resultCodeLabel(detail.call.result_code)
        }}</a-descriptions-item
        ><a-descriptions-item label="供应商">{{
          detail.call.provider?.name || detail.call.provider_id || '-'
        }}</a-descriptions-item
        ><a-descriptions-item label="上游 HTTP 状态">{{
          detail.payload?.upstream_http_status || '未收到响应'
        }}</a-descriptions-item
        ><a-descriptions-item label="上游响应大小">{{
          formatBytes(detail.payload?.upstream_response_size_bytes)
        }}</a-descriptions-item></a-descriptions
      ><a-tabs
        v-if="detail"
        default-active-key="upstream-response"
        class="detail-tabs"
        ><a-tab-pane key="platform-request" title="平台请求"
          ><a-alert type="info" show-icon
            >平台请求参数为调用方提交的原始内容。</a-alert
          ><pre class="json-block">{{
            pretty(detail.payload?.request_snapshot)
          }}</pre></a-tab-pane
        ><a-tab-pane key="upstream-request" title="上游请求摘要"
          ><a-alert type="info" show-icon
            >请求头、Query 和 Body 已脱敏；用于核对凭证注入位置。</a-alert
          ><pre class="json-block">{{
            pretty(detail.payload?.upstream_request_snapshot)
          }}</pre
          ><div
            v-if="detail.payload?.upstream_transport_error"
            class="transport-error"
            >传输错误：{{ detail.payload.upstream_transport_error }}</div
          ></a-tab-pane
        ><a-tab-pane key="upstream-response" title="上游原始响应"
          ><div class="upstream-meta"
            ><a-tag
              :color="
                detail.payload?.upstream_http_status &&
                detail.payload.upstream_http_status < 400
                  ? 'green'
                  : 'red'
              "
              >HTTP
              {{ detail.payload?.upstream_http_status || '未响应' }}</a-tag
            ><a-tag
              v-if="detail.payload?.upstream_response_is_json"
              color="arcoblue"
              >JSON</a-tag
            ><span>{{
              formatBytes(detail.payload?.upstream_response_size_bytes)
            }}</span></div
          ><a-divider>原始响应头</a-divider
          ><pre class="json-block">{{
            pretty(detail.payload?.upstream_response_headers)
          }}</pre
          ><a-divider>原始响应体（未改写）</a-divider
          ><a-alert
            v-if="detail.payload?.upstream_response_truncated"
            type="warning"
            show-icon
            >响应体超过热库保存上限，当前展示前
            {{
              formatBytes(detail.payload?.upstream_response_body?.length)
            }}；原始大小为
            {{
              formatBytes(detail.payload?.upstream_response_size_bytes)
            }}。</a-alert
          ><pre class="json-block raw-response">{{
            detail.payload?.upstream_response_body || '暂无上游响应体'
          }}</pre
          ><div
            v-if="detail.payload?.upstream_transport_error"
            class="transport-error"
            >传输错误：{{ detail.payload.upstream_transport_error }}</div
          ></a-tab-pane
        ><a-tab-pane key="platform-response" title="平台返回结果">
          <pre class="json-block">{{
            pretty(detail.payload?.response_snapshot)
          }}</pre>
        </a-tab-pane></a-tabs
      >
      <a-alert v-if="detail?.payload?.archived_at" type="info"
        >该详情已归档，热库大字段已清理：{{
          detail.payload.archive_path || '归档文件'
        }}</a-alert
      >
    </a-drawer>
    <a-modal
      v-model:visible="refundVisible"
      title="调用退款"
      :ok-loading="refundLoading"
      :ok-button-props="{ status: 'danger' }"
      @ok="refund"
      ><a-alert type="warning" show-icon
        >退款会返还钱包或套餐次数，并冲正尚未结算的推广佣金。</a-alert
      ><a-form-item label="退款原因" required
        ><a-textarea
          v-model="refundReason"
          :max-length="500"
          show-word-limit /></a-form-item
    ></a-modal>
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
    resultCodeLabel,
    statusColor,
  } from '../utils/labels';
  import type { ApiProduct, CallDetailData, PageData } from '../types';

  interface CallRow {
    id: number;
    request_id: string;
    user_id: number;
    result_code: string;
    status: string;
    billing_source: string;
    selling_amount: string;
    provider_cost: string;
    platform_profit: string;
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
  const refundVisible = ref(false);
  const refundLoading = ref(false);
  const refundReason = ref('');
  const refundId = ref<number | null>(null);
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
        url: '/admin/v1/calls',
        params: params(),
      });
      calls.value = page.data;
      nextCursor.value = page.next_cursor || null;
    } catch {
      Message.error('调用监控加载失败');
    } finally {
      loading.value = false;
    }
  };
  const loadMore = async () => {
    if (!nextCursor.value) return;
    loadingMore.value = true;
    try {
      const page = await request<PageData<CallRow>>({
        url: '/admin/v1/calls',
        params: { ...params(), cursor: nextCursor.value },
      });
      calls.value.push(...page.data);
      nextCursor.value = page.next_cursor || null;
    } catch {
      Message.error('更多监控记录加载失败');
    } finally {
      loadingMore.value = false;
    }
  };
  const openDetail = async (row: CallRow) => {
    detailId.value = row.id;
    detailLoading.value = true;
    try {
      detail.value = await request<CallDetailData>({
        url: `/admin/v1/calls/${row.id}`,
      });
      detailVisible.value = true;
    } catch {
      Message.error('调用详情加载失败');
    } finally {
      detailLoading.value = false;
    }
  };
  const openRefund = (row: CallRow) => {
    refundId.value = row.id;
    refundReason.value = '';
    refundVisible.value = true;
  };
  const refund = async () => {
    if (!refundId.value || refundReason.value.trim().length < 2) {
      Message.warning('请填写退款原因');
      return;
    }
    refundLoading.value = true;
    try {
      await request({
        url: `/admin/v1/calls/${refundId.value}/refund`,
        method: 'post',
        data: { reason: refundReason.value },
      });
      Message.success('调用已退款');
      refundVisible.value = false;
      await load();
    } catch {
      Message.error('调用退款失败，请检查状态');
    } finally {
      refundLoading.value = false;
    }
  };
  const pretty = (value: unknown) =>
    value ? JSON.stringify(value, null, 2) : '暂无详情';
  const formatBytes = (value?: number | null): string => {
    if (!value) return '未记录';
    if (value < 1024) return `${value} B`;
    return `${(value / 1024).toFixed(value < 1024 * 1024 ? 1 : 2)} KB`;
  };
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
    background: var(--color-bg-2);
    border: 1px solid var(--color-border-1);
    border-radius: 6px;
  }
  .load-more {
    padding: 14px;
    text-align: center;
    border-top: 1px solid var(--color-border-1);
  }
  .json-block {
    max-height: 260px;
    overflow: auto;
    margin: 0;
    padding: 12px;
    color: var(--brand-blue-soft);
    background: var(--surface-strong);
    border: 1px solid var(--surface-strong-line);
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
    color: var(--color-text-3);
    font-size: 12px;
  }
  .raw-response {
    min-height: 180px;
    font-family: 'SFMono-Regular', Consolas, monospace;
  }
  .transport-error {
    margin-top: 12px;
    padding: 10px 12px;
    color: rgb(var(--danger-6));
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
