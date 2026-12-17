<template>
  <section>
    <header class="page-header">
      <div>
        <span class="page-kicker">运营数据中心</span>
        <h2>运营概览</h2>
        <p>基于日汇总数据观察调用质量、收入毛利与上游服务状态。</p>
      </div>
      <div class="overview-actions">
        <a-radio-group v-model="range" type="button" @change="load">
          <a-radio :value="7">近 7 天</a-radio>
          <a-radio :value="30">近 30 天</a-radio>
        </a-radio-group>
        <a-button :loading="loading" @click="load"
          ><icon-refresh />刷新</a-button
        >
      </div>
    </header>

    <a-spin :loading="loading" tip="正在汇总运营数据">
      <div class="operations-metrics">
        <article
          v-for="metric in metricCards"
          :key="metric.label"
          class="metric-card"
        >
          <span>{{ metric.label }}</span>
          <strong>{{ metric.value }}</strong>
          <footer>
            <component :is="metric.icon" />
            <small>{{ metric.note }}</small>
          </footer>
        </article>
      </div>

      <div class="chart-grid">
        <section class="content-band chart-panel">
          <header class="band-header">
            <div
              ><h3>调用量与成功率</h3
              ><span>按日聚合，不扫描历史调用明细</span></div
            >
          </header>
          <Chart
            class="overview-chart"
            :options="callsChartOption"
            height="280px"
          />
        </section>
        <section class="content-band chart-panel">
          <header class="band-header">
            <div
              ><h3>销售额与平台毛利</h3><span>金额按六位小数口径汇总</span></div
            >
          </header>
          <Chart
            class="overview-chart"
            :options="financeChartOption"
            height="280px"
          />
        </section>
      </div>

      <div class="operations-grid">
        <section class="content-band">
          <header class="band-header">
            <div
              ><h3>供应商状态</h3
              ><span>{{ healthyProviderCount }} 个健康服务</span></div
            >
            <router-link to="/admin/providers"
              >进入配置 <icon-arrow-right
            /></router-link>
          </header>
          <a-table
            :data="data.providers"
            :pagination="false"
            :scroll="{ x: 650 }"
            row-key="id"
          >
            <template #columns>
              <a-table-column title="供应商" :width="200">
                <template #cell="{ record }"
                  ><div class="provider-cell"
                    ><strong>{{ record.name }}</strong
                    ><span class="mono">{{ record.code }}</span></div
                  ></template
                >
              </a-table-column>
              <a-table-column title="健康状态" :width="120">
                <template #cell="{ record }"
                  ><span class="health-state"
                    ><i :class="`health--${record.health_status}`"></i
                    >{{ healthStatusLabel(record.health_status) }}</span
                  ></template
                >
              </a-table-column>
              <a-table-column title="服务状态" :width="100">
                <template #cell="{ record }"
                  ><a-tag
                    :color="record.status === 'active' ? 'green' : 'gray'"
                    >{{ statusLabel(record.status) }}</a-tag
                  ></template
                >
              </a-table-column>
              <a-table-column
                title="关联路由"
                data-index="route_count"
                :width="100"
              />
              <a-table-column title="成功率" :width="100">
                <template #cell="{ record }"
                  >{{
                    record.metrics?.success_rate?.toFixed(2) || '0.00'
                  }}%</template
                >
              </a-table-column>
              <a-table-column title="P95" :width="90">
                <template #cell="{ record }"
                  >{{ record.metrics?.p95_latency_ms || 0 }} ms</template
                >
              </a-table-column>
              <a-table-column
                title="更新时间"
                data-index="updated_at"
                :width="180"
              />
            </template>
            <template #empty
              ><div class="empty-wrap"><a-empty description="暂无供应商" /></div
            ></template>
          </a-table>
        </section>

        <section class="content-band">
          <header class="band-header">
            <div
              ><h3>最近失败调用</h3
              ><span>最多展示当前周期内最近 8 条</span></div
            >
            <router-link to="/admin/calls"
              >查看监控 <icon-arrow-right
            /></router-link>
          </header>
          <a-table
            :data="data.recent_failures"
            :pagination="false"
            :scroll="{ x: 720 }"
            row-key="id"
          >
            <template #columns>
              <a-table-column title="请求" :width="230">
                <template #cell="{ record }"
                  ><div class="provider-cell"
                    ><strong>{{ record.product_name }}</strong
                    ><span class="mono">{{ record.request_id }}</span></div
                  ></template
                >
              </a-table-column>
              <a-table-column title="供应商" :width="150">
                <template #cell="{ record }">{{
                  record.provider_name || '未选定'
                }}</template>
              </a-table-column>
              <a-table-column title="结果" :width="150">
                <template #cell="{ record }"
                  ><a-tag color="red">{{
                    resultCodeLabel(record.result_code)
                  }}</a-tag></template
                >
              </a-table-column>
              <a-table-column title="耗时" :width="100">
                <template #cell="{ record }">{{
                  record.latency_ms === null ? '-' : `${record.latency_ms} ms`
                }}</template>
              </a-table-column>
              <a-table-column
                title="时间"
                data-index="created_at"
                :width="180"
              />
            </template>
            <template #empty
              ><div class="empty-wrap"
                ><a-empty description="当前周期没有失败调用" /></div
            ></template>
          </a-table>
        </section>
      </div>

      <section class="content-band package-panel">
        <header class="band-header"
          ><div
            ><h3>套餐运营</h3><span>销量、消耗、退款与额度失效收入</span></div
          ></header
        >
        <a-table
          :data="data.packages"
          :pagination="false"
          :scroll="{ x: 980 }"
          row-key="package_id"
        >
          <template #columns>
            <a-table-column title="套餐" data-index="name" :width="220" />
            <a-table-column title="售出订单" data-index="sold_orders" />
            <a-table-column title="售出次数" data-index="sold_units" />
            <a-table-column title="已消耗" data-index="consumed_units" />
            <a-table-column title="已过期" data-index="expired_units" />
            <a-table-column title="退款订单" data-index="refunded_orders" />
            <a-table-column title="分摊收入"
              ><template #cell="{ record }">{{
                formatMoney(record.allocated_revenue)
              }}</template></a-table-column
            >
            <a-table-column title="失效收入"
              ><template #cell="{ record }">{{
                formatMoney(record.breakage_revenue)
              }}</template></a-table-column
            >
          </template>
          <template #empty
            ><a-empty description="当前周期暂无套餐数据"
          /></template>
        </a-table>
      </section>

      <p class="freshness"><icon-clock-circle />{{ freshnessText }}</p>
    </a-spin>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import type { EChartsOption } from 'echarts';
  import Chart from '../../components/chart/index.vue';
  import { request } from '../api/client';
  import type { AdminDashboardData } from '../types';
  import { apiErrorMessage, normalizeTrend } from '../utils/admin-forms';
  import { formatMoney } from '../utils/billing';
  import {
    healthStatusLabel,
    resultCodeLabel,
    statusLabel,
  } from '../utils/labels';

  const emptyData = (): AdminDashboardData => ({
    metrics: {
      calls_today: 0,
      revenue_today: '0.000000',
      profit_today: '0.000000',
      success_rate_today: 0,
      pending_payouts: 0,
      unhealthy_providers: 0,
      package_sold_orders: 0,
      package_consumed_units: 0,
      package_breakage_revenue: '0.000000',
    },
    trend: [],
    providers: [],
    recent_failures: [],
    packages: [],
    stats_updated_at: null,
  });

  const data = reactive<AdminDashboardData>(emptyData());
  const range = ref<7 | 30>(7);
  const loading = ref(false);
  const normalizedTrend = computed(() =>
    normalizeTrend(data.trend, range.value)
  );
  const metricCards = computed(() => [
    {
      label: '今日调用',
      value: data.metrics.calls_today.toLocaleString(),
      note: '聚合调用次数',
      icon: 'icon-history',
    },
    {
      label: '今日销售额',
      value: formatMoney(data.metrics.revenue_today),
      note: '确认成功调用',
      icon: 'icon-bar-chart',
    },
    {
      label: '今日平台毛利',
      value: formatMoney(data.metrics.profit_today),
      note: '销售额减上游成本',
      icon: 'icon-trophy',
    },
    {
      label: '今日成功率',
      value: `${data.metrics.success_rate_today.toFixed(2)}%`,
      note: '成功调用 / 总调用',
      icon: 'icon-check-circle',
    },
    {
      label: '待审核提现',
      value: data.metrics.pending_payouts.toLocaleString(),
      note: '等待财务处理',
      icon: 'icon-file',
    },
    {
      label: '异常供应商',
      value: data.metrics.unhealthy_providers.toLocaleString(),
      note: '启用且健康异常',
      icon: 'icon-exclamation-circle',
    },
    {
      label: '套餐订单',
      value: data.metrics.package_sold_orders.toLocaleString(),
      note: '统计周期内已售订单',
      icon: 'icon-storage',
    },
    {
      label: '套餐消耗',
      value: data.metrics.package_consumed_units.toLocaleString(),
      note: '统计周期内确认次数',
      icon: 'icon-check-circle',
    },
    {
      label: '额度失效收入',
      value: formatMoney(data.metrics.package_breakage_revenue),
      note: '到期未使用额度',
      icon: 'icon-file',
    },
  ]);
  const healthyProviderCount = computed(
    () =>
      data.providers.filter(
        (provider) =>
          provider.status === 'active' && provider.health_status === 'healthy'
      ).length
  );
  const freshnessText = computed(() =>
    data.stats_updated_at
      ? `统计数据更新于 ${data.stats_updated_at}`
      : '尚无汇总数据，调度任务将在整点更新'
  );

  // ECharts renders on canvas, so its palette cannot resolve CSS variables.
  const chartColors = {
    axisText: '#6F6F6F',
    primary: '#0F62FE',
    success: '#198038',
    warning: '#B28600',
    line: '#E0E0E0',
    primarySoft: '#EDF5FF',
  } as const;
  const axisText = { color: chartColors.axisText, fontSize: 11 };
  const callsChartOption = computed<EChartsOption>(() => ({
    animationDuration: 350,
    color: [chartColors.primary, chartColors.warning],
    tooltip: { trigger: 'axis' },
    legend: { right: 14, top: 8, textStyle: axisText },
    grid: { left: 48, right: 52, top: 48, bottom: 30 },
    xAxis: {
      type: 'category',
      data: normalizedTrend.value.map((item) => item.date.slice(5)),
      axisLabel: axisText,
      axisLine: { lineStyle: { color: chartColors.line } },
    },
    yAxis: [
      {
        type: 'value',
        minInterval: 1,
        axisLabel: axisText,
        splitLine: { lineStyle: { color: chartColors.primarySoft } },
      },
      {
        type: 'value',
        min: 0,
        max: 100,
        axisLabel: { ...axisText, formatter: '{value}%' },
        splitLine: { show: false },
      },
    ],
    series: [
      {
        name: '调用量',
        type: 'bar',
        barMaxWidth: 24,
        data: normalizedTrend.value.map((item) => item.total_calls),
        itemStyle: { borderRadius: [2, 2, 0, 0] },
      },
      {
        name: '成功率',
        type: 'line',
        yAxisIndex: 1,
        smooth: true,
        symbolSize: 6,
        data: normalizedTrend.value.map((item) => item.success_rate),
      },
    ],
  }));
  const financeChartOption = computed<EChartsOption>(() => ({
    animationDuration: 350,
    color: [chartColors.primary, chartColors.success],
    tooltip: {
      trigger: 'axis',
      valueFormatter: (value) => formatMoney(String(value)),
    },
    legend: { right: 14, top: 8, textStyle: axisText },
    grid: { left: 64, right: 24, top: 48, bottom: 30 },
    xAxis: {
      type: 'category',
      data: normalizedTrend.value.map((item) => item.date.slice(5)),
      axisLabel: axisText,
      axisLine: { lineStyle: { color: chartColors.line } },
    },
    yAxis: {
      type: 'value',
      axisLabel: { ...axisText, formatter: (value: number) => `¥${value}` },
      splitLine: { lineStyle: { color: chartColors.primarySoft } },
    },
    series: [
      {
        name: '销售额',
        type: 'line',
        smooth: true,
        symbolSize: 5,
        areaStyle: { opacity: 0.08 },
        data: normalizedTrend.value.map((item) => item.revenue),
      },
      {
        name: '平台毛利',
        type: 'line',
        smooth: true,
        symbolSize: 5,
        data: normalizedTrend.value.map((item) => item.profit),
      },
    ],
  }));

  const load = async (): Promise<void> => {
    loading.value = true;
    try {
      Object.assign(
        data,
        await request<AdminDashboardData>({
          url: '/admin/v1/dashboard',
          params: { range: range.value },
        })
      );
    } catch (error) {
      Message.error(apiErrorMessage(error, '运营数据加载失败'));
    } finally {
      loading.value = false;
    }
  };

  onMounted(load);
</script>

<style scoped lang="less">
  .overview-actions {
    display: flex;
    align-items: center;
    gap: 8px;
  }
  .operations-metrics {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 16px;
  }
  .operations-metrics .metric-card {
    min-height: 136px;
    padding: 18px 20px;
  }
  .operations-metrics .metric-card strong {
    font-size: 22px;
  }
  .metric-card footer {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: 12px;
    color: var(--muted);
  }
  .metric-card footer svg {
    color: var(--accent);
  }
  .metric-card small {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .chart-grid,
  .operations-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 16px;
  }
  .chart-panel {
    min-height: 350px;
  }
  .operations-grid > .content-band {
    min-width: 0;
  }
  .band-header > div {
    min-width: 0;
  }
  .band-header h3,
  .band-header span {
    display: block;
  }
  .band-header span {
    margin-top: 3px;
    color: var(--muted);
    font-size: 11px;
  }
  .band-header a {
    display: flex;
    align-items: center;
    flex: none;
    gap: 5px;
    color: var(--accent);
    font-size: 12px;
  }
  .overview-chart {
    padding: 4px 10px 8px;
  }
  .provider-cell strong,
  .provider-cell span {
    display: block;
  }
  .provider-cell span {
    margin-top: 3px;
    color: var(--muted);
    font-size: 10px;
  }
  .health-state {
    display: inline-flex;
    align-items: center;
    gap: 7px;
  }
  .health-state i {
    width: 7px;
    height: 7px;
    background: var(--muted);
    border-radius: 50%;
  }
  .health-state .health--healthy {
    background: var(--success);
  }
  .health-state .health--unhealthy {
    background: var(--danger);
  }
  .freshness {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 5px;
    margin: 8px 0 0;
    color: var(--muted);
    font-size: 11px;
  }
  @media (max-width: 1320px) {
    .operations-metrics {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }
  }
  @media (max-width: 1000px) {
    .chart-grid,
    .operations-grid {
      grid-template-columns: 1fr;
    }
  }
  @media (max-width: 700px) {
    .overview-actions {
      width: 100%;
      justify-content: space-between;
    }
    .operations-metrics {
      grid-template-columns: repeat(2, minmax(0, 1fr));
    }
  }
  @media (max-width: 430px) {
    .operations-metrics {
      grid-template-columns: 1fr;
    }
  }
</style>
