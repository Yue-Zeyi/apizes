<template>
  <section class="dashboard-page">
    <header class="dashboard-hero">
      <div class="hero-copy">
        <span class="hero-kicker">开发者控制台</span>
        <h2>{{ greeting }}，{{ auth.user?.username || '开发者' }}</h2>
        <p>集中查看账户资源、调用质量和最近请求，快速完成接口接入。</p>
        <div class="hero-statuses">
          <span>
            <i class="status-dot status-dot--online"></i>
            账户状态正常
          </span>
          <span>{{ data.active_api_keys }} 个有效密钥</span>
          <span>{{ data.active_packages }} 个活跃套餐</span>
        </div>
      </div>
      <div class="hero-actions">
        <span v-if="loadedAt" class="updated-at">
          <icon-clock-circle />数据更新于 {{ loadedAt }}
        </span>
        <div>
          <router-link to="/market">
            <a-button class="hero-market-button">
              <icon-apps />进入接口市场
            </a-button>
          </router-link>
          <a-button
            class="hero-refresh-button"
            :loading="loading"
            @click="load"
          >
            <icon-refresh />刷新数据
          </a-button>
        </div>
      </div>
    </header>

    <a-spin :loading="loading" tip="正在同步账户数据">
      <section class="dashboard-metrics" aria-label="今日核心指标">
        <article class="metric-card metric-card--balance">
          <div class="metric-head">
            <span class="metric-icon"><icon-storage /></span>
            <span>可用余额</span>
          </div>
          <strong>{{ formatMoney(data.balance) }}</strong>
          <p>支持余额计费接口抵扣</p>
        </article>
        <article class="metric-card metric-card--quota">
          <div class="metric-head">
            <span class="metric-icon"><icon-gift /></span>
            <span>可用套餐次数</span>
          </div>
          <strong>{{ formatNumber(data.available_quota) }}</strong>
          <p>当前全部活跃套餐额度</p>
        </article>
        <article class="metric-card metric-card--calls">
          <div class="metric-head">
            <span class="metric-icon"><icon-bar-chart /></span>
            <span>今日调用</span>
          </div>
          <strong>{{ formatNumber(data.calls_today) }}</strong>
          <p>按自然日实时汇总</p>
        </article>
        <article class="metric-card metric-card--spend">
          <div class="metric-head">
            <span class="metric-icon"><icon-fire /></span>
            <span>今日消费</span>
          </div>
          <strong>{{ formatMoney(data.spend_today) }}</strong>
          <p>今日成功调用产生的支出</p>
        </article>
        <article class="metric-card metric-card--success">
          <div class="metric-head">
            <span class="metric-icon"><icon-check-circle /></span>
            <span>今日成功率</span>
          </div>
          <strong>{{ formatPercent(data.success_rate) }}</strong>
          <p>{{ healthSummaryText }}</p>
        </article>
      </section>

      <router-link
        class="account-notice"
        :class="`account-notice--${accountNotice.tone}`"
        :to="accountNotice.to"
      >
        <span class="notice-icon">
          <icon-check-circle v-if="accountNotice.tone === 'success'" />
          <icon-exclamation-circle v-else />
        </span>
        <span class="notice-copy">
          <strong>{{ accountNotice.title }}</strong>
          <small>{{ accountNotice.description }}</small>
        </span>
        <span class="notice-action">
          {{ accountNotice.action }}<icon-arrow-right />
        </span>
      </router-link>

      <div class="dashboard-overview-grid">
        <section class="content-band trend-panel">
          <header class="band-header dashboard-band-header">
            <div>
              <span class="section-eyebrow">调用概览</span>
              <h3>近 7 日调用趋势</h3>
            </div>
            <div class="trend-total">
              <span>7 日累计</span>
              <strong>{{ formatNumber(periodCalls) }} 次</strong>
            </div>
          </header>
          <div v-if="data.usage_trend.length" class="trend-chart">
            <div
              v-for="item in data.usage_trend"
              :key="item.date"
              class="trend-column"
            >
              <span class="trend-value">{{
                formatCompactNumber(item.total_calls)
              }}</span>
              <div class="trend-track">
                <span
                  class="trend-bar"
                  :class="{ 'trend-bar--empty': item.total_calls === 0 }"
                  :style="{ height: `${trendBarHeight(item.total_calls)}%` }"
                ></span>
              </div>
              <span class="trend-date">{{ formatDateLabel(item.date) }}</span>
            </div>
          </div>
          <div v-else class="trend-empty">
            <a-empty description="暂无趋势数据" />
          </div>
          <footer class="trend-footer">
            <span>
              <i class="legend-dot legend-dot--total"></i>
              成功调用 {{ formatNumber(periodSuccessCalls) }} 次
            </span>
            <span>7 日成功率 {{ formatPercent(periodSuccessRate) }}</span>
          </footer>
        </section>

        <section class="content-band health-panel">
          <header class="band-header dashboard-band-header">
            <div>
              <span class="section-eyebrow">实时质量</span>
              <h3>调用健康</h3>
            </div>
            <a-tag :color="healthTagColor">{{ healthLevelText }}</a-tag>
          </header>
          <div class="health-body">
            <div class="health-score">
              <a-progress
                type="circle"
                :percent="successRateFraction"
                :width="112"
                :stroke-width="7"
                :color="healthColor"
              />
              <strong>{{ formatPercent(data.success_rate) }}</strong>
              <span>今日成功率</span>
            </div>
            <dl class="health-breakdown">
              <div>
                <dt><i class="status-dot status-dot--online"></i>成功请求</dt>
                <dd>{{ formatNumber(todaySuccessCalls) }}</dd>
              </div>
              <div>
                <dt><i class="status-dot status-dot--error"></i>失败请求</dt>
                <dd>{{ formatNumber(todayFailedCalls) }}</dd>
              </div>
              <div>
                <dt><i class="status-dot status-dot--neutral"></i>今日总量</dt>
                <dd>{{ formatNumber(data.calls_today) }}</dd>
              </div>
            </dl>
          </div>
        </section>
      </div>

      <div class="dashboard-support-grid">
        <section class="content-band resource-panel">
          <header class="band-header dashboard-band-header">
            <div>
              <span class="section-eyebrow">账户接入</span>
              <h3>接入资源</h3>
            </div>
            <router-link to="/api-keys">管理资源</router-link>
          </header>
          <div class="resource-grid">
            <article>
              <span class="resource-icon"><icon-lock /></span>
              <div>
                <span>有效密钥</span>
                <strong>{{ data.active_api_keys }}</strong>
                <small>可用于正式接口鉴权</small>
              </div>
            </article>
            <article>
              <span class="resource-icon"><icon-gift /></span>
              <div>
                <span>活跃套餐</span>
                <strong>{{ data.active_packages }}</strong>
                <small>剩余 {{ formatNumber(data.available_quota) }} 次</small>
              </div>
            </article>
            <article>
              <span class="resource-icon"><icon-storage /></span>
              <div>
                <span>余额账户</span>
                <strong>{{
                  Number(data.balance) > 0 ? '可用' : '待充值'
                }}</strong>
                <small>{{ formatMoney(data.balance) }}</small>
              </div>
            </article>
          </div>
        </section>

        <section class="content-band action-panel">
          <header class="band-header dashboard-band-header">
            <div>
              <span class="section-eyebrow">快速导航</span>
              <h3>常用操作</h3>
            </div>
          </header>
          <nav class="action-grid" aria-label="常用操作">
            <router-link to="/market">
              <span class="action-icon"><icon-apps /></span>
              <span class="action-copy">
                <strong>选择接口</strong>
                <small>查看接口文档与价格</small>
              </span>
              <icon-arrow-right class="action-arrow" />
            </router-link>
            <router-link to="/api-keys">
              <span class="action-icon"><icon-lock /></span>
              <span class="action-copy">
                <strong>管理密钥</strong>
                <small>创建或停用调用凭证</small>
              </span>
              <icon-arrow-right class="action-arrow" />
            </router-link>
            <router-link to="/wallet">
              <span class="action-icon"><icon-storage /></span>
              <span class="action-copy">
                <strong>财务订单</strong>
                <small>充值、购买与查看流水</small>
              </span>
              <icon-arrow-right class="action-arrow" />
            </router-link>
            <router-link to="/calls">
              <span class="action-icon"><icon-history /></span>
              <span class="action-copy">
                <strong>调用记录</strong>
                <small>核对请求与计费结果</small>
              </span>
              <icon-arrow-right class="action-arrow" />
            </router-link>
          </nav>
        </section>
      </div>

      <section class="content-band recent-panel">
        <header class="band-header dashboard-band-header">
          <div>
            <span class="section-eyebrow">请求明细</span>
            <h3>最近调用</h3>
          </div>
          <router-link to="/calls">查看全部记录</router-link>
        </header>
        <a-table
          :data="data.recent_calls"
          :pagination="false"
          row-key="id"
          :scroll="{ x: 760 }"
        >
          <template #columns>
            <a-table-column
              title="请求 ID"
              data-index="request_id"
              :width="250"
            >
              <template #cell="{ record }">
                <span class="mono table-ellipsis">{{ record.request_id }}</span>
              </template>
            </a-table-column>
            <a-table-column
              title="计费来源"
              data-index="billing_source"
              :width="120"
            >
              <template #cell="{ record }">
                <a-tag>{{ billingSourceLabel(record.billing_source) }}</a-tag>
              </template>
            </a-table-column>
            <a-table-column title="请求结果" data-index="status" :width="130">
              <template #cell="{ record }">
                <a-tag :color="callStatusColor(record.status)">
                  {{ resultCodeLabel(record.result_code) }}
                </a-tag>
              </template>
            </a-table-column>
            <a-table-column
              title="消费金额"
              data-index="selling_amount"
              :width="130"
            >
              <template #cell="{ record }">
                {{ formatMoney(record.selling_amount) }}
              </template>
            </a-table-column>
            <a-table-column
              title="请求时间"
              data-index="created_at"
              :width="180"
            >
              <template #cell="{ record }">
                <span class="table-ellipsis">{{ record.created_at }}</span>
              </template>
            </a-table-column>
          </template>
          <template #empty>
            <div class="empty-wrap dashboard-empty">
              <a-empty description="暂无调用记录">
                <template #extra>
                  <router-link to="/market">
                    <a-button type="primary">前往接口市场</a-button>
                  </router-link>
                </template>
              </a-empty>
            </div>
          </template>
        </a-table>
      </section>
    </a-spin>
  </section>
</template>

<script setup lang="ts">
  import { computed, onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { request } from '../api/client';
  import { useAuthStore } from '../store';
  import { formatMoney } from '../utils/billing';
  import { billingSourceLabel, resultCodeLabel } from '../utils/labels';

  interface CallRow {
    id: number;
    request_id: string;
    billing_source: string | null;
    status: string;
    result_code: string;
    selling_amount: string;
    created_at: string;
  }

  interface UsageTrendItem {
    date: string;
    total_calls: number;
    success_calls: number;
    spend_amount: string;
  }

  interface DashboardData {
    balance: string;
    available_quota: number;
    calls_today: number;
    spend_today: string;
    success_rate: number;
    recent_calls: CallRow[];
    active_packages: number;
    active_api_keys: number;
    usage_trend: UsageTrendItem[];
  }

  interface AccountNotice {
    tone: 'success' | 'warning' | 'danger';
    title: string;
    description: string;
    action: string;
    to: string;
  }

  const auth = useAuthStore();
  const data = reactive<DashboardData>({
    balance: '0',
    available_quota: 0,
    calls_today: 0,
    spend_today: '0',
    success_rate: 100,
    recent_calls: [],
    active_packages: 0,
    active_api_keys: 0,
    usage_trend: [],
  });
  const loading = ref(false);
  const loadedAt = ref('');

  const greeting = computed(() => {
    const hour = new Date().getHours();
    if (hour < 6) return '夜深了';
    if (hour < 12) return '上午好';
    if (hour < 18) return '下午好';
    return '晚上好';
  });

  const successRateFraction = computed(() =>
    Math.max(0, Math.min(1, data.success_rate / 100))
  );
  const todaySuccessCalls = computed(() =>
    Math.round(data.calls_today * successRateFraction.value)
  );
  const todayFailedCalls = computed(() =>
    Math.max(0, data.calls_today - todaySuccessCalls.value)
  );
  const periodCalls = computed(() =>
    data.usage_trend.reduce((total, item) => total + item.total_calls, 0)
  );
  const periodSuccessCalls = computed(() =>
    data.usage_trend.reduce((total, item) => total + item.success_calls, 0)
  );
  const periodSuccessRate = computed(() =>
    periodCalls.value > 0
      ? (periodSuccessCalls.value * 100) / periodCalls.value
      : 100
  );
  const maxTrendCalls = computed(() =>
    Math.max(1, ...data.usage_trend.map((item) => item.total_calls))
  );
  const healthLevelText = computed(() => {
    if (data.calls_today === 0) return '等待调用';
    if (data.success_rate >= 99) return '运行优秀';
    if (data.success_rate >= 95) return '运行稳定';
    return '需要关注';
  });
  const healthSummaryText = computed(() => {
    if (data.calls_today === 0) return '尚无请求，等待首次调用';
    if (data.success_rate >= 99) return '调用链路运行优秀';
    if (data.success_rate >= 95) return '调用链路总体稳定';
    return '存在失败请求，请及时排查';
  });
  const healthTagColor = computed(() => {
    if (data.calls_today === 0) return 'gray';
    return data.success_rate >= 95 ? 'green' : 'orange';
  });
  const healthColor = computed(() => {
    if (data.calls_today === 0) return '#8D8D8D';
    if (data.success_rate >= 95) return '#16845b';
    return '#c87814';
  });

  const accountNotice = computed<AccountNotice>(() => {
    if (data.active_api_keys === 0) {
      return {
        tone: 'warning',
        title: '尚未创建有效密钥',
        description: '创建调用密钥后，才可以在业务系统中正式接入接口。',
        action: '创建密钥',
        to: '/api-keys',
      };
    }
    if (Number(data.balance) <= 0 && data.available_quota <= 0) {
      return {
        tone: 'danger',
        title: '账户暂无可用调用额度',
        description: '请充值余额或购买次数套餐，避免正式请求因额度不足失败。',
        action: '补充额度',
        to: '/wallet',
      };
    }
    if (data.calls_today > 0 && data.success_rate < 95) {
      return {
        tone: 'warning',
        title: '今日调用成功率偏低',
        description: '建议查看失败记录，核对请求参数、密钥状态与接口响应。',
        action: '查看记录',
        to: '/calls',
      };
    }
    return {
      tone: 'success',
      title: '账户接入状态正常',
      description: '密钥和调用额度均已就绪，可以继续进行接口调用。',
      action: '浏览接口',
      to: '/market',
    };
  });

  const formatNumber = (value: number): string =>
    new Intl.NumberFormat('zh-CN').format(value);
  const formatCompactNumber = (value: number): string =>
    new Intl.NumberFormat('zh-CN', {
      notation: 'compact',
      maximumFractionDigits: 1,
    }).format(value);
  const formatPercent = (value: number): string => `${value.toFixed(2)}%`;
  const formatDateLabel = (date: string): string =>
    date.slice(5).replace('-', '/');
  const trendBarHeight = (value: number): number => {
    if (value === 0) return 4;
    return Math.max(12, Math.round((value / maxTrendCalls.value) * 100));
  };
  const callStatusColor = (status: string): string => {
    if (status === 'success') return 'green';
    if (status === 'pending') return 'orange';
    if (status === 'refunded') return 'blue';
    return 'red';
  };

  const load = async (): Promise<void> => {
    loading.value = true;
    try {
      Object.assign(
        data,
        await request<DashboardData>({ url: '/console/v1/dashboard' })
      );
      loadedAt.value = new Intl.DateTimeFormat('zh-CN', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
      }).format(new Date());
    } catch {
      Message.error('工作台数据加载失败，请稍后重试');
    } finally {
      loading.value = false;
    }
  };

  onMounted(load);
</script>

<style scoped lang="less">
  .dashboard-page {
    width: calc(100% + 56px);
    min-width: 0;
    min-height: calc(100vh - 72px);
    margin: -24px -28px -48px;
    padding: 24px 28px 48px;
    background: var(--canvas);
  }

  .dashboard-hero {
    position: relative;
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    min-height: 190px;
    margin-bottom: 16px;
    padding: 30px 32px;
    overflow: hidden;
    color: var(--ink);
    background: var(--surface);
    border: 1px solid var(--line);
    border-top: 4px solid var(--accent);
    border-radius: 12px;
  }

  .hero-copy,
  .hero-actions {
    position: relative;
    z-index: 1;
  }

  .hero-kicker,
  .section-eyebrow {
    display: block;
    color: var(--accent);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.16em;
  }

  .hero-copy h2 {
    margin: 8px 0 7px;
    color: var(--ink);
    font-size: 30px;
    letter-spacing: 0;
  }

  .hero-copy > p {
    margin: 0;
    color: var(--muted);
    font-size: 13px;
  }

  .hero-statuses {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 23px;
  }

  .hero-statuses > span {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 10px;
    color: var(--ink);
    font-size: 11px;
    background: var(--canvas);
    border: 1px solid var(--line);
    border-radius: 999px;
  }

  .status-dot {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 50%;
  }

  .status-dot--online {
    background: var(--success);
  }

  .status-dot--error {
    background: var(--danger);
  }

  .status-dot--neutral {
    background: var(--muted);
  }

  .hero-actions {
    display: flex;
    align-items: flex-end;
    flex-direction: column;
    gap: 12px;
  }

  .hero-actions > div {
    display: flex;
    gap: 9px;
  }

  .updated-at {
    display: flex;
    align-items: center;
    gap: 6px;
    color: var(--muted);
    font-size: 11px;
  }

  .hero-market-button {
    color: var(--brand-blue-deep);
    background: var(--surface);
    border-color: var(--accent);
  }

  .hero-market-button:hover {
    color: var(--accent-hover);
    background: var(--brand-blue-soft);
    border-color: var(--accent-hover);
  }

  .hero-refresh-button {
    color: var(--accent);
    background: var(--brand-blue-soft);
    border-color: var(--accent);
  }

  .dashboard-metrics {
    display: grid;
    grid-template-columns: repeat(5, minmax(150px, 1fr));
    gap: 12px;
    margin-bottom: 16px;
  }

  .dashboard-metrics .metric-card {
    position: relative;
    min-height: 142px;
    padding: 17px 18px 15px;
    overflow: hidden;
    border-radius: 8px;
    transition: transform 160ms ease, border-color 160ms ease,
      box-shadow 160ms ease;
  }

  .dashboard-metrics .metric-card:hover {
    border-color: var(--accent-bright);
    transform: translateY(-2px);
  }

  .dashboard-metrics .metric-card::after {
    position: absolute;
    right: 0;
    bottom: 0;
    width: 48px;
    height: 3px;
    background: var(--metric-color);
    content: '';
  }

  .metric-card--balance {
    --metric-color: var(--accent);
    --metric-soft: var(--brand-blue-soft);
  }

  .metric-card--quota {
    --metric-color: var(--accent-bright);
    --metric-soft: var(--brand-blue-soft);
  }

  .metric-card--calls {
    --metric-color: var(--success);
    --metric-soft: color-mix(in srgb, var(--success) 10%, var(--surface));
  }

  .metric-card--spend {
    --metric-color: var(--warning);
    --metric-soft: color-mix(in srgb, var(--warning) 10%, var(--surface));
  }

  .metric-card--success {
    --metric-color: var(--brand-blue-sky);
    --metric-soft: var(--brand-blue-soft);
  }

  .metric-head {
    display: flex;
    align-items: center;
    gap: 9px;
    color: var(--muted);
    font-size: 12px;
  }

  .metric-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    color: var(--metric-color);
    background: var(--metric-soft);
    border-radius: 7px;
  }

  .dashboard-metrics strong {
    display: block;
    margin-top: 13px;
    overflow: hidden;
    color: var(--ink);
    font-size: 24px;
    letter-spacing: 0;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .dashboard-metrics p {
    margin: 7px 0 0;
    color: var(--muted);
    font-size: 11px;
  }

  .account-notice {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 64px;
    margin-bottom: 16px;
    padding: 11px 15px;
    color: var(--ink);
    background: var(--surface);
    border: 1px solid var(--line);
    border-left: 4px solid var(--notice-color);
    border-radius: 7px;
    text-decoration: none;
  }

  .account-notice--success {
    --notice-color: var(--success);
    --notice-soft: color-mix(in srgb, var(--success) 10%, var(--surface));
  }

  .account-notice--warning {
    --notice-color: var(--warning);
    --notice-soft: color-mix(in srgb, var(--warning) 10%, var(--surface));
  }

  .account-notice--danger {
    --notice-color: var(--danger);
    --notice-soft: color-mix(in srgb, var(--danger) 10%, var(--surface));
  }

  .notice-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 34px;
    width: 34px;
    height: 34px;
    color: var(--notice-color);
    background: var(--notice-soft);
    border-radius: 50%;
  }

  .notice-copy {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 3px;
  }

  .notice-copy strong {
    font-size: 13px;
  }

  .notice-copy small {
    overflow: hidden;
    color: var(--muted);
    font-size: 11px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .notice-action {
    display: flex;
    align-items: center;
    gap: 4px;
    margin-left: auto;
    color: var(--notice-color);
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
  }

  .dashboard-overview-grid,
  .dashboard-support-grid {
    display: grid;
    grid-template-columns: minmax(0, 2fr) minmax(300px, 0.8fr);
    gap: 16px;
    margin-bottom: 16px;
  }

  .dashboard-support-grid {
    grid-template-columns: minmax(0, 1fr) minmax(440px, 1fr);
  }

  .content-band {
    border-radius: 8px;
  }

  .dashboard-band-header {
    min-height: 65px;
    padding: 12px 18px;
  }

  .dashboard-band-header h3 {
    margin-top: 4px;
  }

  .section-eyebrow {
    color: var(--muted);
    font-size: 9px;
  }

  .trend-total {
    display: flex;
    align-items: flex-end;
    flex-direction: column;
    gap: 4px;
  }

  .trend-total span {
    color: var(--muted);
    font-size: 10px;
  }

  .trend-total strong {
    font-size: 15px;
  }

  .trend-chart {
    display: grid;
    grid-template-columns: repeat(7, minmax(36px, 1fr));
    gap: 14px;
    height: 248px;
    padding: 24px 22px 12px;
  }

  .trend-column {
    display: grid;
    grid-template-rows: 20px minmax(0, 1fr) 20px;
    gap: 5px;
    min-width: 0;
    text-align: center;
  }

  .trend-value,
  .trend-date {
    overflow: hidden;
    color: var(--muted);
    font-size: 10px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .trend-track {
    display: flex;
    align-items: flex-end;
    justify-content: center;
    min-height: 0;
    background-image: linear-gradient(
      var(--brand-blue-soft) 1px,
      transparent 1px
    );
    background-size: 100% 25%;
    border-bottom: 1px solid var(--line);
  }

  .trend-bar {
    display: block;
    width: min(38px, 66%);
    min-height: 5px;
    background: var(--brand-blue-sky);
    border-radius: 4px 4px 1px 1px;
    transition: height 220ms ease, background 160ms ease;
  }

  .trend-column:hover .trend-bar {
    background: var(--brand-blue-deep);
  }

  .trend-bar--empty {
    background: var(--line);
    box-shadow: none;
  }

  .trend-empty {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 248px;
  }

  .trend-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-height: 43px;
    padding: 8px 20px;
    color: var(--muted);
    font-size: 11px;
    background: var(--canvas);
    border-top: 1px solid var(--line);
  }

  .trend-footer span {
    display: flex;
    align-items: center;
    gap: 7px;
  }

  .legend-dot {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 2px;
  }

  .legend-dot--total {
    background: var(--brand-blue-sky);
  }

  .health-body {
    display: flex;
    align-items: center;
    gap: 24px;
    min-height: 291px;
    padding: 25px 22px;
  }

  .health-score {
    position: relative;
    display: flex;
    align-items: center;
    flex: 0 0 126px;
    flex-direction: column;
  }

  .health-score strong {
    position: absolute;
    top: 39px;
    font-size: 18px;
  }

  .health-score > span {
    position: absolute;
    top: 65px;
    color: var(--muted);
    font-size: 9px;
  }

  .health-score :deep(.arco-progress-circle-text) {
    display: none;
  }

  .health-breakdown {
    flex: 1;
    min-width: 0;
    margin: 0;
  }

  .health-breakdown > div {
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-height: 49px;
    border-bottom: 1px solid var(--brand-blue-soft);
  }

  .health-breakdown dt {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--muted);
    font-size: 11px;
  }

  .health-breakdown dd {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
  }

  .resource-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    min-height: 132px;
  }

  .resource-grid article {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
    padding: 20px 18px;
    border-right: 1px solid var(--line);
  }

  .resource-grid article:last-child {
    border-right: 0;
  }

  .resource-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 38px;
    width: 38px;
    height: 38px;
    color: var(--accent);
    background: var(--brand-blue-soft);
    border-radius: 8px;
  }

  .resource-grid article > div {
    display: flex;
    min-width: 0;
    flex-direction: column;
  }

  .resource-grid span,
  .resource-grid small {
    color: var(--muted);
    font-size: 10px;
  }

  .resource-grid strong {
    margin: 4px 0;
    overflow: hidden;
    font-size: 19px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .action-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .action-grid > a {
    position: relative;
    display: grid;
    grid-template-columns: 34px minmax(0, 1fr) 16px;
    grid-template-rows: auto auto;
    align-items: start;
    column-gap: 10px;
    min-width: 0;
    min-height: 77px;
    padding: 13px 15px;
    color: var(--ink);
    border-right: 1px solid var(--line);
    border-bottom: 1px solid var(--line);
    text-decoration: none;
    transition: background 150ms ease;
  }

  .action-grid > a:nth-child(2n) {
    border-right: 0;
  }

  .action-grid > a:nth-last-child(-n + 2) {
    border-bottom: 0;
  }

  .action-grid > a:hover {
    background: var(--brand-blue-soft);
  }

  .action-grid > a > .action-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    align-self: start;
    grid-column: 1;
    grid-row: 1 / 3;
    width: 34px;
    height: 34px;
    color: var(--accent);
    background: var(--brand-blue-soft);
    border-radius: 7px;
  }

  .action-copy {
    display: flex;
    min-width: 0;
    flex-direction: column;
    align-items: flex-start;
    grid-column: 2;
    grid-row: 1 / 3;
    gap: 3px;
  }

  .action-grid strong {
    display: block;
    overflow: hidden;
    line-height: 1.4;
    font-size: 12px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .action-grid small {
    display: block;
    max-width: 100%;
    overflow: hidden;
    color: var(--muted);
    font-size: 10px;
    line-height: 1.5;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .action-grid > a > .action-arrow {
    grid-column: 3;
    grid-row: 1 / 3;
    align-self: center;
    justify-self: end;
    color: var(--muted);
  }

  .recent-panel {
    width: 100%;
  }

  .recent-panel :deep(.arco-table-td) {
    white-space: nowrap;
  }

  .table-ellipsis {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }

  .dashboard-empty {
    padding: 28px 0;
  }

  @media (max-width: 1200px) {
    .dashboard-overview-grid,
    .dashboard-support-grid {
      grid-template-columns: 1fr;
    }

    .health-body {
      min-height: 210px;
    }
  }

  @media (max-width: 1060px) {
    .dashboard-metrics {
      grid-template-columns: repeat(3, minmax(0, 1fr));
    }
  }

  @media (max-width: 899px) {
    .dashboard-page {
      width: calc(100% + 32px);
      margin: -18px -16px -40px;
      padding: 18px 16px 40px;
    }

    .dashboard-hero {
      align-items: flex-start;
      flex-direction: column;
      gap: 24px;
      padding: 25px 22px;
    }

    .hero-actions {
      align-items: flex-start;
    }

    .trend-chart {
      gap: 7px;
      padding-right: 14px;
      padding-left: 14px;
    }
  }

  @media (max-width: 680px) {
    .dashboard-metrics,
    .resource-grid,
    .action-grid {
      grid-template-columns: 1fr;
    }

    .resource-grid article,
    .action-grid > a,
    .action-grid > a:nth-child(2n) {
      border-right: 0;
      border-bottom: 1px solid var(--line);
    }

    .resource-grid article:last-child,
    .action-grid > a:last-child {
      border-bottom: 0;
    }

    .notice-copy small {
      white-space: normal;
    }

    .notice-action {
      font-size: 0;
    }

    .health-body {
      align-items: stretch;
      flex-direction: column;
    }

    .hero-actions > div {
      align-items: flex-start;
      flex-direction: column;
    }

    .trend-footer {
      align-items: flex-start;
      flex-direction: column;
      gap: 5px;
    }
  }
</style>
