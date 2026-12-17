<template>
  <a-modal
    :visible="visible"
    :title="
      paymentState?.product_name ||
      (paymentState?.pay_mode === 'html' ? '电脑网站支付' : '扫码支付')
    "
    :width="paymentState?.pay_mode === 'html' ? 720 : 420"
    :footer="false"
    @cancel="close"
  >
    <div v-if="paymentState" class="payment-modal">
      <div class="payment-meta">
        <span>{{ paymentState.channel_name }}</span>
        <strong>¥ {{ formatMoney(paymentState.amount) }}</strong>
      </div>
      <div
        v-if="
          paymentState.pay_url &&
          paymentState.status === 'pending' &&
          paymentState.pay_mode !== 'html'
        "
        class="qr-box"
      >
        <qrcode-vue :value="paymentState.pay_url" :size="220" level="M" />
        <p>请使用{{ paymentState.channel_name }}扫码完成支付</p>
      </div>
      <div
        v-else-if="
          paymentState.pay_url &&
          paymentState.status === 'pending' &&
          paymentState.pay_mode === 'html'
        "
        class="page-pay-box"
      >
        <span class="page-pay-icon"><icon-alipay-circle /></span>
        <strong>支付宝电脑网站支付</strong>
        <p>
          请打开独立的支付宝收银台完成支付。收银台会在新窗口安全提交，完成后返回本页查询订单状态。
        </p>
        <a-button type="primary" long @click="openPagePay">
          <icon-export />打开支付宝收银台
        </a-button>
        <small v-if="openPagePayError" class="page-pay-error">
          {{ openPagePayError }}
        </small>
      </div>
      <a-result
        v-else
        :status="resultStatus"
        :title="paymentStatusLabel(paymentState)"
        :subtitle="paymentState.last_error_message || undefined"
      />
      <a-descriptions :column="1" size="small" bordered>
        <a-descriptions-item label="平台支付单号">{{
          paymentState.payment_no
        }}</a-descriptions-item>
        <a-descriptions-item label="业务订单号">{{
          paymentState.business_order_no
        }}</a-descriptions-item>
        <a-descriptions-item
          v-if="paymentState.provider_trade_no"
          label="渠道交易号"
          >{{ paymentState.provider_trade_no }}</a-descriptions-item
        >
      </a-descriptions>
      <div class="payment-actions">
        <a-button :loading="loading" @click="query">重新查询</a-button>
        <a-button
          v-if="paymentState.status === 'paid'"
          type="primary"
          @click="close"
          >完成</a-button
        >
      </div>
      <a-alert v-if="error" type="warning" class="payment-error">{{
        error
      }}</a-alert>
    </div>
  </a-modal>
</template>

<script setup lang="ts">
  import { computed, ref, watch } from 'vue';
  import QrcodeVue from 'qrcode.vue';
  import type { PaymentAttempt } from '../types/payment';
  import { formatMoney } from '../utils/billing';
  import { paymentStatusLabel } from '../utils/payment';
  import { usePaymentPolling } from '../composables/use-payment-polling';

  const props = defineProps<{
    visible: boolean;
    payment: PaymentAttempt | null;
  }>();
  const emit = defineEmits<{
    (event: 'update:visible', value: boolean): void;
    (event: 'paid'): void;
  }>();
  const paymentId = () => props.payment?.id || null;
  const {
    payment: paymentState,
    loading,
    error,
    start,
    query,
    stop,
  } = usePaymentPolling(paymentId);
  // A status update can be observed both by the polling composable and by the
  // initial query awaited in the visibility watcher. Guard the parent event so
  // a single payment can never trigger duplicate refreshes/toasts.
  const paidEmitted = ref(false);
  const openPagePayError = ref('');
  const notifyPaid = (): void => {
    if (paidEmitted.value || paymentState.value?.status !== 'paid') return;
    paidEmitted.value = true;
    emit('paid');
  };
  const resultStatus = computed(() =>
    paymentState.value?.status === 'paid' ? 'success' : 'warning'
  );
  watch(
    () => [props.visible, props.payment] as const,
    async ([visible, incoming]) => {
      if (!visible || !incoming) {
        stop();
        return;
      }
      paidEmitted.value = false;
      openPagePayError.value = '';
      paymentState.value = incoming;
      await start();
      notifyPaid();
    },
    { immediate: true }
  );
  watch(
    () => paymentState.value?.status,
    (status) => {
      if (status === 'paid') notifyPaid();
    }
  );
  const close = (): void => {
    stop();
    emit('update:visible', false);
  };
  const openPagePay = (): void => {
    const html = paymentState.value?.pay_url;
    if (!html) return;
    openPagePayError.value = '';
    const blobUrl = URL.createObjectURL(
      new Blob([html], { type: 'text/html' })
    );
    // Open a blank window first so popup blockers can associate the action
    // with the user's click. Detach the opener before loading provider HTML.
    const popup = window.open('', '_blank', 'popup,width=720,height=760');
    window.setTimeout(() => URL.revokeObjectURL(blobUrl), 60_000);
    if (!popup) {
      openPagePayError.value =
        '浏览器拦截了新窗口，请允许本站打开支付窗口后重试。';
      return;
    }
    try {
      popup.opener = null;
      popup.location.href = blobUrl;
    } catch {
      openPagePayError.value = '支付宝收银台打开失败，请重试。';
    }
  };
</script>

<style scoped lang="less">
  .payment-modal {
    text-align: center;
  }
  .payment-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
    color: var(--color-text-3);
  }
  .payment-meta strong {
    color: var(--color-text-1);
    font-size: 24px;
  }
  .qr-box {
    padding: 16px;
    background: var(--color-bg-popup);
    border: 1px solid var(--color-border-1);
  }
  .qr-box p {
    margin: 12px 0 0;
    color: var(--color-text-3);
  }
  .page-pay-box {
    display: flex;
    align-items: center;
    flex-direction: column;
    gap: 10px;
    padding: 28px 24px 24px;
    text-align: center;
    background: var(--color-fill-1);
    border: 1px solid var(--color-border-1);
  }
  .page-pay-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 48px;
    height: 48px;
    color: rgb(var(--primary-6));
    background: var(--color-primary-light-1);
    border-radius: var(--border-radius-large);
    font-size: 26px;
  }
  .page-pay-box > strong {
    color: var(--color-text-1);
    font-size: 16px;
  }
  .page-pay-box p {
    max-width: 420px;
    margin: 0;
    color: var(--color-text-3);
    font-size: 12px;
    line-height: 1.5;
  }
  .page-pay-box :deep(.arco-btn) {
    max-width: 280px;
    margin-top: 4px;
  }
  .page-pay-error {
    color: rgb(var(--danger-6));
    font-size: 12px;
  }
  .payment-actions {
    display: flex;
    justify-content: center;
    gap: 10px;
    margin-top: 18px;
  }
  .payment-error {
    margin-top: 14px;
    text-align: left;
  }
</style>
