<template>
  <section
    ><header class="page-header"
      ><div
        ><span class="page-kicker">账户财务</span><h2>财务订单</h2
        ><p>充值、API 消费和套餐购买均记录为不可变流水。</p></div
      ><a-button type="primary" @click="rechargeVisible = true"
        ><icon-plus />账户充值</a-button
      ></header
    >
    <div class="wallet-strip"
      ><div
        ><span>可用余额</span
        ><strong>{{ formatMoney(wallet?.balance) }}</strong></div
      ><div
        ><span>冻结余额</span
        ><strong>{{ formatMoney(wallet?.frozen_balance) }}</strong></div
      ><div
        ><span>币种</span
        ><strong>{{
          wallet?.currency === 'CNY' ? '人民币' : wallet?.currency || '人民币'
        }}</strong></div
      ></div
    >
    <div class="content-band wallet-details">
      <header class="band-header">
        <h3>财务明细</h3>
        <a-button @click="load"><icon-refresh />刷新</a-button>
      </header>
      <a-tabs v-model:active-key="activeTab" type="rounded" class="wallet-tabs">
        <a-tab-pane key="ledger" title="钱包流水">
          <a-table
            :loading="loading"
            :data="ledger"
            :pagination="false"
            :scroll="{ x: 760 }"
            row-key="id"
          >
            <template #columns>
              <a-table-column title="类型" data-index="entry_type">
                <template #cell="{ record }"
                  ><a-tag>{{
                    entryTypeLabel(record.entry_type)
                  }}</a-tag></template
                >
              </a-table-column>
              <a-table-column title="变动">
                <template #cell="{ record }">
                  <strong
                    :class="
                      isNegativeMoney(record.amount) ? 'negative' : 'positive'
                    "
                    >{{ isNegativeMoney(record.amount) ? '' : '+'
                    }}{{ formatMoney(record.amount) }}</strong
                  >
                </template>
              </a-table-column>
              <a-table-column title="变动前">
                <template #cell="{ record }">{{
                  formatMoney(record.balance_before)
                }}</template>
              </a-table-column>
              <a-table-column title="变动后">
                <template #cell="{ record }">{{
                  formatMoney(record.balance_after)
                }}</template>
              </a-table-column>
              <a-table-column title="备注" data-index="remark" />
              <a-table-column title="时间" data-index="created_at" />
            </template>
            <template #empty
              ><div class="empty-wrap"
                ><a-empty description="暂无钱包流水" /></div
            ></template>
          </a-table>
          <div v-if="ledgerTotal > pageSize" class="pagination-bar">
            <a-pagination
              :total="ledgerTotal"
              :current="ledgerPage"
              :page-size="pageSize"
              show-total
              @change="loadLedger"
            />
          </div>
        </a-tab-pane>
        <a-tab-pane key="package-orders" title="套餐订单">
          <a-table
            :loading="loading"
            :data="packageOrders"
            :pagination="false"
            :scroll="{ x: 1280 }"
            row-key="id"
          >
            <template #columns>
              <a-table-column title="订单号" data-index="order_no" />
              <a-table-column title="套餐" data-index="package_name_snapshot" />
              <a-table-column title="次数" data-index="total_units" />
              <a-table-column title="金额">
                <template #cell="{ record }">{{
                  formatMoney(record.total_amount)
                }}</template>
              </a-table-column>
              <a-table-column title="支付方式">
                <template #cell="{ record }">{{
                  paymentMethodLabel(record.payment_method)
                }}</template>
              </a-table-column>
              <a-table-column title="平台支付单号">
                <template #cell="{ record }">{{
                  record.payment?.payment_no || '未创建'
                }}</template>
              </a-table-column>
              <a-table-column title="渠道交易号">
                <template #cell="{ record }">{{
                  record.payment?.provider_trade_no || '待支付'
                }}</template>
              </a-table-column>
              <a-table-column title="支付状态">
                <template #cell="{ record }"
                  ><a-tag>{{
                    record.payment?.status_text ||
                    packageOrderStatusLabel(record.status)
                  }}</a-tag></template
                >
              </a-table-column>
              <a-table-column title="退款状态">
                <template #cell="{ record }">{{
                  record.payment?.refund?.status_text || '未退款'
                }}</template>
              </a-table-column>
              <a-table-column title="状态">
                <template #cell="{ record }"
                  ><a-tag>{{
                    packageOrderStatusLabel(record.status)
                  }}</a-tag></template
                >
              </a-table-column>
              <a-table-column title="创建时间" data-index="created_at" />
            </template>
            <template #empty
              ><div class="empty-wrap"
                ><a-empty description="暂无套餐订单" /></div
            ></template>
          </a-table>
          <div v-if="packageOrderTotal > pageSize" class="pagination-bar">
            <a-pagination
              :total="packageOrderTotal"
              :current="packageOrderPage"
              :page-size="pageSize"
              show-total
              @change="loadPackageOrders"
            />
          </div>
        </a-tab-pane>
        <a-tab-pane key="recharges" title="充值订单">
          <a-table
            :loading="loading"
            :data="rechargeOrders"
            :pagination="false"
            :scroll="{ x: 1180 }"
            row-key="id"
          >
            <template #columns>
              <a-table-column title="订单号" data-index="order_no" />
              <a-table-column title="充值金额">
                <template #cell="{ record }">{{
                  formatMoney(record.amount)
                }}</template>
              </a-table-column>
              <a-table-column title="支付方式">
                <template #cell="{ record }">{{
                  paymentMethodLabel(record.payment_method)
                }}</template>
              </a-table-column>
              <a-table-column title="平台支付单号">
                <template #cell="{ record }">{{
                  record.payment?.payment_no || '未创建'
                }}</template>
              </a-table-column>
              <a-table-column title="渠道交易号">
                <template #cell="{ record }">{{
                  record.payment?.provider_trade_no || '待支付'
                }}</template>
              </a-table-column>
              <a-table-column title="支付状态">
                <template #cell="{ record }"
                  ><a-tag>{{
                    record.payment?.status_text ||
                    packageOrderStatusLabel(record.status)
                  }}</a-tag></template
                >
              </a-table-column>
              <a-table-column title="退款状态">
                <template #cell="{ record }">{{
                  record.payment?.refund?.status_text || '未退款'
                }}</template>
              </a-table-column>
              <a-table-column title="状态">
                <template #cell="{ record }"
                  ><a-tag>{{
                    packageOrderStatusLabel(record.status)
                  }}</a-tag></template
                >
              </a-table-column>
              <a-table-column title="支付时间" data-index="paid_at" />
              <a-table-column title="创建时间" data-index="created_at" />
            </template>
            <template #empty
              ><div class="empty-wrap"
                ><a-empty description="暂无充值订单" /></div
            ></template>
          </a-table>
          <div v-if="rechargeOrderTotal > pageSize" class="pagination-bar">
            <a-pagination
              :total="rechargeOrderTotal"
              :current="rechargeOrderPage"
              :page-size="pageSize"
              show-total
              @change="loadRechargeOrders"
            />
          </div>
        </a-tab-pane>
      </a-tabs>
    </div>
    <a-modal
      v-model:visible="rechargeVisible"
      title="账户充值"
      :ok-loading="recharging"
      @ok="recharge"
      ><a-alert v-if="paymentProduct === 'demo'" type="info" show-icon
        >演示支付仅用于本地开发，不会调用真实支付渠道。</a-alert
      ><a-form :model="{ amount }" layout="vertical" class="modal-form"
        ><a-form-item label="充值金额"
          ><a-input v-model="amount" placeholder="0.000000" long
            ><template #prefix>¥</template></a-input
          ></a-form-item
        ><a-form-item label="支付方式"
          ><a-radio-group
            v-model="paymentProduct"
            type="button"
            class="payment-methods"
            :disabled="
              paymentOptions.length === 0 && !paymentCapabilities?.demo_enabled
            "
            ><a-radio
              v-for="option in paymentOptions"
              :key="option.code"
              :value="option.code"
              >{{ option.label }}</a-radio
            ><a-radio v-if="paymentCapabilities?.demo_enabled" value="demo"
              >演示支付</a-radio
            ></a-radio-group
          ></a-form-item
        ></a-form
      ></a-modal
    >
    <PaymentQrModal
      v-model:visible="paymentVisible"
      :payment="payment"
      @paid="paymentCompleted"
    />
  </section>
</template>

<script setup lang="ts">
  import { onMounted, ref, watch } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import { request } from '../api/client';
  import { formatMoney, isNegativeMoney, toMoney6 } from '../utils/billing';
  import type { PageData } from '../types';
  import PaymentQrModal from '../components/PaymentQrModal.vue';
  import type { PaymentAttempt } from '../types/payment';
  import usePaymentCapabilities from '../composables/use-payment-capabilities';
  import {
    entryTypeLabel,
    packageOrderStatusLabel,
    paymentMethodLabel,
  } from '../utils/labels';

  interface Wallet {
    balance: string;
    frozen_balance: string;
    currency: string;
  }
  interface Ledger {
    id: number;
    entry_type: string;
    amount: string;
    balance_before: string;
    balance_after: string;
    remark: string;
    created_at: string;
  }
  interface PaymentSummary {
    payment_no: string;
    channel_name: string;
    status_text: string;
    provider_trade_no: string | null;
    refund: {
      status_text: string;
    } | null;
  }
  interface PackageOrder {
    id: number;
    order_no: string;
    package_name_snapshot: string;
    total_units: number;
    total_amount: string;
    payment_method: string;
    status: string;
    created_at: string;
    payment: PaymentSummary | null;
  }
  interface RechargeOrder {
    id: number;
    order_no: string;
    amount: string;
    payment_method: string | null;
    status: string;
    paid_at: string | null;
    created_at: string;
    payment: PaymentSummary | null;
  }
  const wallet = ref<Wallet | null>(null);
  const ledger = ref<Ledger[]>([]);
  const packageOrders = ref<PackageOrder[]>([]);
  const rechargeOrders = ref<RechargeOrder[]>([]);
  const activeTab = ref('ledger');
  const pageSize = 20;
  const ledgerPage = ref(1);
  const packageOrderPage = ref(1);
  const rechargeOrderPage = ref(1);
  const ledgerTotal = ref(0);
  const packageOrderTotal = ref(0);
  const rechargeOrderTotal = ref(0);
  const loading = ref(false);
  const rechargeVisible = ref(false);
  const recharging = ref(false);
  const amount = ref('100.000000');
  const {
    capabilities: paymentCapabilities,
    availableProducts,
    load: loadPaymentCapabilities,
  } = usePaymentCapabilities();
  const paymentProduct = ref('alipay.native');
  const paymentOptions = availableProducts;
  watch(paymentOptions, (options) => {
    if (
      paymentProduct.value === 'demo' ||
      options.some((item) => item.code === paymentProduct.value)
    )
      return;
    paymentProduct.value = options[0]?.code || '';
  });
  const paymentVisible = ref(false);
  const payment = ref<PaymentAttempt | null>(null);
  const loadLedger = async (page = ledgerPage.value) => {
    const walletData = await request<{
      wallet: Wallet;
      ledger: PageData<Ledger>;
    }>({
      url: '/console/v1/wallet',
      params: { page, page_size: pageSize },
    });
    wallet.value = walletData.wallet;
    ledger.value = walletData.ledger.data;
    ledgerPage.value = walletData.ledger.current_page || page;
    ledgerTotal.value =
      walletData.ledger.total || walletData.ledger.data.length;
  };
  const loadPackageOrders = async (page = packageOrderPage.value) => {
    const packageData = await request<PageData<PackageOrder>>({
      url: '/console/v1/package-orders',
      params: { page, page_size: pageSize },
    });
    packageOrders.value = packageData.data;
    packageOrderPage.value = packageData.current_page || page;
    packageOrderTotal.value = packageData.total || packageData.data.length;
  };
  const loadRechargeOrders = async (page = rechargeOrderPage.value) => {
    const rechargeData = await request<PageData<RechargeOrder>>({
      url: '/console/v1/recharges',
      params: { page, page_size: pageSize },
    });
    rechargeOrders.value = rechargeData.data;
    rechargeOrderPage.value = rechargeData.current_page || page;
    rechargeOrderTotal.value = rechargeData.total || rechargeData.data.length;
  };
  const load = async () => {
    loading.value = true;
    try {
      await Promise.all([
        loadLedger(1),
        loadPackageOrders(1),
        loadRechargeOrders(1),
        loadPaymentCapabilities(),
      ]);
    } catch {
      Message.error('财务订单加载失败');
    } finally {
      loading.value = false;
    }
  };
  const recharge = async () => {
    recharging.value = true;
    try {
      const isExternal = paymentProduct.value !== 'demo';
      const selected = paymentOptions.value.find(
        (item) => item.code === paymentProduct.value
      );
      const paymentMethod = selected?.code.split('.')[0] as
        | 'alipay'
        | 'wechat'
        | undefined;
      if (isExternal && !selected) {
        Message.warning('当前没有可用的在线支付产品，请联系管理员');
        return;
      }
      const result = await request<{ payment?: PaymentAttempt }>({
        url: isExternal
          ? '/console/v1/recharges/external'
          : '/console/v1/recharges',
        method: 'post',
        headers: isExternal
          ? { 'Idempotency-Key': `web_recharge_${Date.now()}` }
          : undefined,
        data: {
          amount: toMoney6(amount.value),
          ...(isExternal
            ? {
                payment_method: paymentMethod,
                payment_product: paymentProduct.value,
              }
            : {}),
        },
      });
      if (isExternal && result.payment) {
        payment.value = result.payment;
        paymentVisible.value = true;
        rechargeVisible.value = false;
      } else {
        Message.success('充值成功');
        rechargeVisible.value = false;
        await load();
      }
    } catch {
      Message.error('充值失败，请稍后重试');
    } finally {
      recharging.value = false;
    }
  };
  const paymentCompleted = async (): Promise<void> => {
    Message.success('支付成功，余额已到账');
    paymentVisible.value = false;
    await load();
  };
  onMounted(load);
</script>

<style scoped lang="less">
  .wallet-strip {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr;
    margin-bottom: 16px;
    background: var(--surface);
    border: 1px solid var(--color-border-2);
    border-top: 3px solid var(--brand-blue);
    border-radius: 6px;
    overflow: hidden;
    box-shadow: var(--shadow-sm);
  }
  .wallet-details .band-header {
    min-height: 62px;
    padding-top: 15px;
    padding-bottom: 15px;
  }
  .wallet-tabs {
    padding: 7px 16px 0;
  }
  .wallet-tabs :deep(.arco-tabs-nav) {
    margin-bottom: 0;
  }
  .wallet-tabs :deep(.arco-tabs-tab) {
    min-height: 42px;
    padding: 8px 22px;
  }
  .wallet-tabs :deep(.arco-tabs-content) {
    padding: 10px 0 16px;
  }
  .wallet-strip div {
    padding: 20px 24px;
    border-right: 1px solid var(--color-border-2);
  }
  .wallet-strip span {
    color: var(--color-text-3);
    font-size: 11px;
  }
  .wallet-strip strong {
    display: block;
    margin-top: 7px;
    color: var(--color-text-1);
    font-size: 25px;
  }
  .wallet-strip div:first-child strong {
    color: var(--brand-blue-deep);
  }
  .positive {
    color: var(--success);
  }
  .negative {
    color: var(--danger);
  }
  .modal-form {
    margin-top: 18px;
  }
  .pagination-bar {
    display: flex;
    justify-content: flex-end;
    padding: 14px 16px 0;
  }
  @media (max-width: 620px) {
    .wallet-strip {
      grid-template-columns: 1fr;
    }
    .wallet-strip div {
      border-right: 0;
      border-bottom: 1px solid var(--color-border-2);
    }
  }
</style>
