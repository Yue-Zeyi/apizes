import type { PaymentAttempt } from '../types/payment';

export const paymentStatusLabel = (
  payment: Pick<PaymentAttempt, 'status' | 'status_text'>
): string => {
  if (payment.status_text) return payment.status_text;
  return (
    {
      creating: '正在创建',
      pending: '待支付',
      settlement_pending: '待入账',
      paid: '支付成功',
      closed: '已关闭',
      failed: '支付失败',
    }[payment.status] || '未知状态'
  );
};

export const isPaymentTerminal = (status: string): boolean =>
  ['paid', 'closed', 'failed'].includes(status);
