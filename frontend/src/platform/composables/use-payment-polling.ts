import { onBeforeUnmount, ref } from 'vue';
import { request } from '../api/client';
import type { PaymentAttempt } from '../types/payment';
import { isPaymentTerminal } from '../utils/payment';

export const usePaymentPolling = (paymentId: () => number | null) => {
  const payment = ref<PaymentAttempt | null>(null);
  const loading = ref(false);
  const error = ref('');
  let timer: ReturnType<typeof setInterval> | null = null;

  const stop = (): void => {
    if (timer) clearInterval(timer);
    timer = null;
  };

  const query = async (): Promise<void> => {
    const id = paymentId();
    if (!id) return;
    loading.value = true;
    error.value = '';
    try {
      payment.value = await request<PaymentAttempt>({
        url: `/console/v1/payments/${id}`,
      });
      if (payment.value && isPaymentTerminal(payment.value.status)) stop();
    } catch {
      error.value = '支付状态查询失败，请稍后重试';
    } finally {
      loading.value = false;
    }
  };

  const start = async (): Promise<void> => {
    stop();
    await query();
    if (!payment.value || isPaymentTerminal(payment.value.status)) return;
    timer = setInterval(query, 3000);
  };

  onBeforeUnmount(stop);
  return { payment, loading, error, start, query, stop };
};

export default usePaymentPolling;
