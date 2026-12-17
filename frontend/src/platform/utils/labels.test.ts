import { describe, expect, it } from 'vitest';
import {
  accountStatusLabel,
  apiErrorCodeLabel,
  billingSourceLabel,
  commissionStatusLabel,
  detailsStatusLabel,
  entryTypeLabel,
  fieldLabel,
  healthStatusLabel,
  operationLabel,
  packageOrderStatusLabel,
  paymentMethodLabel,
  resultCodeLabel,
  targetTypeLabel,
} from './labels';

describe('中文展示标签', () => {
  it('maps call result and billing values', () => {
    expect(resultCodeLabel('UPSTREAM_REJECTED')).toBe('上游拒绝请求');
    expect(resultCodeLabel('OK')).toBe('成功');
    expect(resultCodeLabel('403')).toBe('上游鉴权失败');
    expect(resultCodeLabel('200')).toBe('上游返回成功');
    expect(resultCodeLabel('SOME_NEW_CODE')).toBe('未知结果');
    expect(billingSourceLabel('package')).toBe('套餐次数');
    expect(billingSourceLabel(null)).toBe('未计费');
  });

  it('maps account, order and ledger values', () => {
    expect(accountStatusLabel('frozen')).toBe('账户已冻结');
    expect(packageOrderStatusLabel('pending')).toBe('待支付');
    expect(commissionStatusLabel('available')).toBe('可提现');
    expect(entryTypeLabel('expire')).toBe('次数过期');
    expect(paymentMethodLabel('wechat')).toBe('微信支付');
  });

  it('keeps unknown values in Chinese fallback text', () => {
    expect(detailsStatusLabel('unexpected')).toBe('详情状态未知');
    expect(healthStatusLabel('unexpected')).toBe('健康状态未知');
    expect(operationLabel('custom_operation')).toBe('自定义操作');
    expect(targetTypeLabel('custom_target')).toBe('其他资源');
    expect(apiErrorCodeLabel('CUSTOM_ERROR')).toBe('请求处理失败');
    expect(fieldLabel('result_code', 'CUSTOM_RESULT')).toBe('未知结果');
  });
});
