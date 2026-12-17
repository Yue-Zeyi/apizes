<template>
  <section
    ><header class="page-header"
      ><div
        ><span class="page-kicker">推广分润</span><h2>推广中心</h2
        ><p
          >佣金来自下级用户的真实 API 消费毛利，套餐购买本身不产生分佣。</p
        ></div
      ><a-button
        :disabled="Number(data.summary.available_amount) <= 0"
        type="primary"
        @click="payoutVisible = true"
        ><icon-export />申请提现</a-button
      ></header
    >
    <div class="referral-banner"
      ><div
        ><span>推广码</span
        ><strong class="mono">{{ data.referral_code }}</strong></div
      ><a-button @click="copyCode"><icon-copy />复制推广链接</a-button></div
    >
    <div class="metric-grid referral-metrics"
      ><article class="metric-card"
        ><span>推广用户</span><strong>{{ data.referral_count }}</strong
        ><i></i></article
      ><article class="metric-card"
        ><span>冻结佣金</span
        ><strong>{{ formatMoney(data.summary.frozen_amount) }}</strong
        ><i></i></article
      ><article class="metric-card"
        ><span>可提现</span
        ><strong>{{ formatMoney(data.summary.available_amount) }}</strong
        ><i></i></article
      ><article class="metric-card"
        ><span>已结算</span
        ><strong>{{ formatMoney(data.summary.settled_amount) }}</strong
        ><i></i></article
      ><article class="metric-card"
        ><span>提现处理中</span
        ><strong>{{ formatMoney(data.summary.applied_amount) }}</strong
        ><i></i></article
    ></div>
    <div class="content-band"
      ><header class="band-header"><h3>佣金明细</h3></header
      ><a-table
        :loading="loading"
        :data="data.commissions"
        :pagination="false"
        :scroll="{ x: 800 }"
        ><template #columns
          ><a-table-column
            title="来源用户"
            data-index="source_user_id" /><a-table-column title="计佣基数"
            ><template #cell="{ record }">{{
              formatMoney(record.base_amount)
            }}</template></a-table-column
          ><a-table-column title="比例"
            ><template #cell="{ record }"
              >{{ Number(record.rate) * 100 }}%</template
            ></a-table-column
          ><a-table-column title="佣金"
            ><template #cell="{ record }"
              ><strong>{{ formatMoney(record.amount) }}</strong></template
            ></a-table-column
          ><a-table-column title="状态"
            ><template #cell="{ record }"
              ><a-tag>{{
                commissionStatusLabel(record.status)
              }}</a-tag></template
            ></a-table-column
          ><a-table-column title="时间" data-index="created_at" /></template
        ><template #empty
          ><div class="empty-wrap"
            ><a-empty description="暂无佣金记录" /></div></template></a-table
      ><div v-if="data.commissionsTotal > data.pageSize" class="pagination-bar">
        <a-pagination
          :total="data.commissionsTotal"
          :current="data.commissionsPage"
          :page-size="data.pageSize"
          show-total
          @change="(page) => load(page, data.referredPage, data.payoutsPage)"
        />
      </div>
      ></div
    >
    <div class="referral-tables">
      <div class="content-band"
        ><header class="band-header"><h3>直属用户</h3></header>
        <a-table :data="data.referred_users" :pagination="false" row-key="id"
          ><template #columns>
            <a-table-column title="用户 ID" data-index="id" /><a-table-column
              title="用户名"
              data-index="username"
            /><a-table-column
              title="绑定时间"
              data-index="bound_at"
            /><a-table-column
              title="注册时间"
              data-index="created_at"
            /> </template
          ><template #empty><a-empty description="暂无直属用户" /></template
        ></a-table>
        <div v-if="data.referredTotal > data.pageSize" class="pagination-bar">
          <a-pagination
            :total="data.referredTotal"
            :current="data.referredPage"
            :page-size="data.pageSize"
            show-total
            @change="
              (page) => load(data.commissionsPage, page, data.payoutsPage)
            "
          />
        </div>
      </div>
      <div class="content-band"
        ><header class="band-header"><h3>提现历史</h3></header>
        <a-table :data="data.payouts" :pagination="false" row-key="id"
          ><template #columns>
            <a-table-column
              title="申请单"
              data-index="request_no"
            /><a-table-column title="金额"
              ><template #cell="{ record }">{{
                formatMoney(record.amount)
              }}</template></a-table-column
            ><a-table-column title="状态"
              ><template #cell="{ record }">{{
                payoutStatusLabel(record.status)
              }}</template></a-table-column
            ><a-table-column
              title="申请时间"
              data-index="created_at"
            /> </template
          ><template #empty><a-empty description="暂无提现记录" /></template
        ></a-table>
        <div v-if="data.payoutsTotal > data.pageSize" class="pagination-bar">
          <a-pagination
            :total="data.payoutsTotal"
            :current="data.payoutsPage"
            :page-size="data.pageSize"
            show-total
            @change="
              (page) => load(data.commissionsPage, data.referredPage, page)
            "
          />
        </div>
      </div>
    </div>
    <a-modal
      v-model:visible="payoutVisible"
      title="申请提现"
      :ok-loading="submitting"
      @ok="submitPayout"
      ><a-alert type="warning" show-icon
        >本次申请将绑定当前全部可提现佣金。</a-alert
      ><a-form :model="payout" layout="vertical" class="payout-form"
        ><a-form-item label="提现金额"
          ><a-input
            :model-value="formatMoney(data.summary.available_amount)"
            disabled /></a-form-item
        ><a-form-item label="提现方式"
          ><a-select v-model="payout.method"
            ><a-option value="alipay">支付宝</a-option
            ><a-option value="wechat">微信</a-option
            ><a-option value="bank">银行卡</a-option></a-select
          ></a-form-item
        ><a-form-item label="收款账户"
          ><a-input v-model="payout.account" /></a-form-item></a-form
    ></a-modal>
  </section>
</template>

<script setup lang="ts">
  import { onMounted, reactive, ref } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { request } from '../api/client';
  import { formatMoney } from '../utils/billing';
  import { commissionStatusLabel, payoutStatusLabel } from '../utils/labels';

  interface Commission {
    id: number;
    source_user_id: number;
    base_amount: string;
    rate: string;
    amount: string;
    status: string;
    created_at: string;
  }
  interface ReferralData {
    referral_code: string;
    referral_count: number;
    summary: {
      frozen_amount: string;
      available_amount: string;
      applied_amount: string;
      settled_amount: string;
    };
    commissions: Commission[];
    referred_users: {
      id: number;
      username: string;
      created_at: string;
      bound_at: string;
    }[];
    payouts: {
      id: number;
      request_no: string;
      amount: string;
      status: string;
      created_at: string;
    }[];
    commissionsTotal: number;
    referredTotal: number;
    payoutsTotal: number;
    commissionsPage: number;
    referredPage: number;
    payoutsPage: number;
    pageSize: number;
  }
  interface PageEnvelope<T> {
    data: T[];
    total?: number;
    current_page?: number;
  }
  const data = reactive<ReferralData>({
    referral_code: '',
    referral_count: 0,
    summary: {
      frozen_amount: '0',
      available_amount: '0',
      applied_amount: '0',
      settled_amount: '0',
    },
    commissions: [],
    referred_users: [],
    payouts: [],
    commissionsTotal: 0,
    referredTotal: 0,
    payoutsTotal: 0,
    commissionsPage: 1,
    referredPage: 1,
    payoutsPage: 1,
    pageSize: 20,
  });
  const loading = ref(false);
  const payoutVisible = ref(false);
  const submitting = ref(false);
  const payout = reactive({ method: 'alipay', account: '' });
  function pageRows<T>(value: T[] | PageEnvelope<T>) {
    return Array.isArray(value)
      ? { data: value, total: value.length, page: 1 }
      : {
          data: value.data,
          total: value.total || value.data.length,
          page: value.current_page || 1,
        };
  }

  const load = async (
    commissionsPage = 1,
    referredPage = 1,
    payoutsPage = 1
  ) => {
    loading.value = true;
    try {
      const result = await request<
        ReferralData & {
          commissions: Commission[] | PageEnvelope<Commission>;
          referred_users:
            | ReferralData['referred_users']
            | PageEnvelope<ReferralData['referred_users'][number]>;
          payouts:
            | ReferralData['payouts']
            | PageEnvelope<ReferralData['payouts'][number]>;
        }
      >({
        url: '/console/v1/referral',
        params: {
          page_size: data.pageSize,
          commissions_page: commissionsPage,
          referred_page: referredPage,
          payouts_page: payoutsPage,
        },
      });
      const commissionRows = pageRows(result.commissions);
      const referredRows = pageRows(result.referred_users);
      const payoutRows = pageRows(result.payouts);
      Object.assign(data, result, {
        commissions: commissionRows.data,
        referred_users: referredRows.data,
        payouts: payoutRows.data,
        commissionsTotal: commissionRows.total,
        referredTotal: referredRows.total,
        payoutsTotal: payoutRows.total,
        commissionsPage: commissionRows.page,
        referredPage: referredRows.page,
        payoutsPage: payoutRows.page,
      });
    } catch {
      Message.error('推广数据加载失败');
    } finally {
      loading.value = false;
    }
  };
  const copyCode = async () => {
    try {
      await navigator.clipboard.writeText(
        `${window.location.origin}/register?ref=${data.referral_code}`
      );
      Message.success('推广链接已复制');
    } catch {
      Message.error('复制失败，请手动记录推广码');
    }
  };
  const submitPayout = async () => {
    if (!payout.account) {
      Message.warning('请输入收款账户');
      return;
    }
    submitting.value = true;
    try {
      await request({
        url: '/console/v1/payout-requests',
        method: 'post',
        data: {
          amount: data.summary.available_amount,
          payout_method: payout.method,
          payout_account: payout.account,
        },
      });
      Message.success('提现申请已提交');
      payoutVisible.value = false;
      await load();
    } catch {
      Message.error('提现申请失败，请检查佣金状态');
    } finally {
      submitting.value = false;
    }
  };
  onMounted(load);
</script>

<style scoped lang="less">
  .pagination-bar {
    display: flex;
    justify-content: flex-end;
    padding: 14px 16px 0;
  }
  .referral-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
    padding: 20px 24px;
    color: var(--color-text-1);
    background: var(--surface);
    border: 1px solid var(--color-border-2);
    border-left: 4px solid var(--brand-blue);
    border-radius: 6px;
    box-shadow: var(--shadow-sm);
  }
  .referral-banner span {
    display: block;
    color: var(--color-text-3);
    font-size: 11px;
  }
  .referral-banner strong {
    display: block;
    margin-top: 6px;
    color: var(--brand-blue-deep);
    font-size: 25px;
  }
  .referral-metrics {
    grid-template-columns: repeat(5, 1fr);
  }
  .referral-tables {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
    margin-top: 14px;
  }
  .payout-form {
    margin-top: 18px;
  }
  @media (max-width: 800px) {
    .referral-tables {
      grid-template-columns: 1fr;
    }
    .referral-metrics {
      grid-template-columns: repeat(2, 1fr);
    }
  }
  @media (max-width: 500px) {
    .referral-banner {
      align-items: flex-start;
      flex-direction: column;
      gap: 16px;
    }
    .referral-metrics {
      grid-template-columns: 1fr;
    }
  }
</style>
