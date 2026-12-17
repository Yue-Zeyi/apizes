<template>
  <a-modal
    :visible="visible"
    title="购买次数套餐"
    width="min(520px, calc(100vw - 32px))"
    :ok-loading="purchasing"
    :ok-button-props="{ disabled: !selectedPackage }"
    @cancel="close"
    @ok="purchase"
  >
    <div v-if="selectedPackage" class="purchase-summary">
      <header>
        <div>
          <span>{{ selectedPackage.badge || 'API 次数套餐' }}</span>
          <h3>{{ selectedPackage.name }}</h3>
        </div>
        <strong>{{ formatMoney(selectedPackage.sale_price) }}</strong>
      </header>
      <dl>
        <div>
          <dt>调用额度</dt>
          <dd>{{ selectedPackage.total_units.toLocaleString() }} 次</dd>
        </div>
        <div>
          <dt>有效期</dt>
          <dd>{{ selectedPackage.validity_days }} 天</dd>
        </div>
        <div>
          <dt>折算单价</dt>
          <dd>{{ formatMoney(unitPrice) }} / 次</dd>
        </div>
      </dl>
      <a-form :model="purchaseForm" layout="vertical">
        <a-form-item label="购买数量">
          <a-input-number
            v-model="purchaseForm.quantity"
            :min="1"
            :max="100"
            long
          />
        </a-form-item>
        <a-form-item label="支付方式">
          <a-radio-group
            v-model="purchaseForm.paymentProduct"
            class="payment-methods"
            type="button"
          >
            <a-radio value="wallet">钱包余额</a-radio>
            <a-radio
              v-for="option in paymentOptions"
              :key="option.code"
              :value="option.code"
              >{{ option.label }}</a-radio
            >
          </a-radio-group>
          <small v-if="paymentOptions.length === 0" class="payment-hint"
            >暂无可用在线支付产品，可使用钱包余额购买。</small
          >
        </a-form-item>
      </a-form>
      <footer>
        <span>应付合计</span>
        <strong>{{ formatMoney(totalAmount) }}</strong>
      </footer>
    </div>
  </a-modal>
  <PaymentQrModal
    v-model:visible="paymentVisible"
    :payment="payment"
    @paid="paymentCompleted"
  />
</template>

<script setup lang="ts">
  import { computed, reactive, ref, watch } from 'vue';
  import { Message } from '@arco-design/web-vue';
  import type { ApiPackage } from '../types';
  import { request } from '../api/client';
  import { formatMoney, multiplyMoney } from '../utils/billing';
  import { packageUnitPrice } from '../utils/market';
  import PaymentQrModal from './PaymentQrModal.vue';
  import type { PaymentAttempt } from '../types/payment';
  import usePaymentCapabilities from '../composables/use-payment-capabilities';

  const props = defineProps<{
    visible: boolean;
    selectedPackage: ApiPackage | null;
  }>();
  const emit = defineEmits<{
    (event: 'update:visible', value: boolean): void;
    (event: 'purchased'): void;
  }>();

  const purchasing = ref(false);
  const paymentVisible = ref(false);
  const payment = ref<PaymentAttempt | null>(null);
  const purchaseForm = reactive({ quantity: 1, paymentProduct: 'wallet' });
  const { availableProducts, load: loadPaymentCapabilities } =
    usePaymentCapabilities();
  const paymentOptions = availableProducts;
  const unitPrice = computed(
    () =>
      props.selectedPackage?.unit_price ||
      packageUnitPrice(
        props.selectedPackage?.sale_price || '0.000000',
        props.selectedPackage?.total_units || 0
      ) ||
      '0.000000'
  );
  const totalAmount = computed(() =>
    multiplyMoney(
      props.selectedPackage?.sale_price || '0.000000',
      purchaseForm.quantity
    )
  );

  watch(
    () => props.visible,
    (visible) => {
      if (!visible) return;
      purchaseForm.quantity = 1;
      purchaseForm.paymentProduct = 'wallet';
      loadPaymentCapabilities();
    }
  );

  const close = (): void => emit('update:visible', false);
  const purchase = async (): Promise<void> => {
    if (!props.selectedPackage) return;
    purchasing.value = true;
    try {
      const isExternal = purchaseForm.paymentProduct !== 'wallet';
      const selected = paymentOptions.value.find(
        (item) => item.code === purchaseForm.paymentProduct
      );
      if (isExternal && !selected) {
        Message.warning('当前在线支付产品不可用，请刷新后重试');
        return;
      }
      const result = await request<{ payment?: PaymentAttempt }>({
        url: isExternal
          ? '/console/v1/package-orders/external'
          : '/console/v1/package-orders',
        method: 'post',
        headers: { 'Idempotency-Key': `web_${Date.now()}` },
        data: {
          package_id: props.selectedPackage.id,
          quantity: purchaseForm.quantity,
          ...(isExternal
            ? {
                payment_method: selected?.code.split('.')[0],
                payment_product: purchaseForm.paymentProduct,
              }
            : {}),
        },
      });
      if (isExternal && result.payment) {
        payment.value = result.payment;
        paymentVisible.value = true;
        Message.info(
          result.payment.pay_mode === 'html'
            ? '支付订单已创建，请在支付宝电脑收银台完成支付'
            : `支付订单已创建，请使用${result.payment.channel_name}扫码完成支付`
        );
      } else {
        Message.success('套餐购买成功');
        emit('purchased');
        close();
      }
    } catch {
      Message.error('订单创建失败，请检查余额或支付方式');
    } finally {
      purchasing.value = false;
    }
  };
  const paymentCompleted = (): void => {
    Message.success('支付成功，套餐次数已到账');
    emit('purchased');
    paymentVisible.value = false;
    close();
  };
</script>

<style scoped lang="less">
  .purchase-summary header,
  .purchase-summary footer {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
  }
  .purchase-summary header {
    padding-bottom: 18px;
    border-bottom: 1px solid var(--line);
  }
  .purchase-summary header span,
  .purchase-summary dt,
  .purchase-summary footer span {
    color: var(--muted);
    font-size: 12px;
  }
  .purchase-summary h3 {
    margin: 5px 0 0;
    font-size: 18px;
  }
  .purchase-summary header strong,
  .purchase-summary footer strong {
    font-size: 22px;
  }
  .purchase-summary dl {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 1px;
    margin: 18px 0;
    background: var(--line);
    border: 1px solid var(--line);
  }
  .purchase-summary dl div {
    padding: 12px;
    background: var(--surface);
  }
  .purchase-summary dd {
    margin: 5px 0 0;
    font-weight: 700;
  }
  .purchase-summary footer {
    align-items: center;
    padding-top: 16px;
    border-top: 1px solid var(--line);
  }
  :deep(.payment-methods) {
    display: flex;
    flex-wrap: wrap;
  }
  .payment-hint {
    display: block;
    margin-top: 8px;
    color: var(--muted);
    font-size: 12px;
  }
</style>
