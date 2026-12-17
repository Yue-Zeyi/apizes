export type AdminOperationType =
  | 'confirm'
  | 'refund'
  | 'adjust'
  | 'call-refund'
  | 'recharge-refund';

export const operationEndpoint = (
  type: AdminOperationType,
  id: number
): string => {
  const paths: Record<AdminOperationType, string> = {
    'confirm': `package-orders/${id}/confirm`,
    'refund': `package-orders/${id}/refund`,
    'adjust': `user-packages/${id}/adjust`,
    'call-refund': `calls/${id}/refund`,
    'recharge-refund': `recharge-orders/${id}/refund`,
  };

  return `/admin/v1/${paths[type]}`;
};
