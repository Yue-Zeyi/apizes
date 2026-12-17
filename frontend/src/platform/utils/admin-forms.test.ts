import { afterEach, describe, expect, it, vi } from 'vitest';
import {
  apiErrorMessage,
  credentialsForProvider,
  normalizeTrend,
} from './admin-forms';
import type { CredentialOption } from '../types';

describe('admin form helpers', () => {
  afterEach(() => {
    vi.useRealTimers();
  });

  it('prefers the backend business message and keeps a safe fallback', () => {
    expect(
      apiErrorMessage(
        { response: { data: { message: '不能冻结当前登录账户' } } },
        '保存失败'
      )
    ).toBe('不能冻结当前登录账户');
    expect(
      apiErrorMessage(
        {
          response: {
            data: { code: 'INSUFFICIENT_BALANCE', message: '余额不足' },
          },
        },
        '保存失败'
      )
    ).toBe('余额不足');
    expect(
      apiErrorMessage(
        {
          response: {
            data: {
              code: 'UPSTREAM_BUSINESS_ERROR',
              message: '请求密钥KEY不正确！',
            },
          },
        },
        '调用失败'
      )
    ).toBe('请求密钥KEY不正确！');
    expect(
      apiErrorMessage(
        {
          response: {
            data: { code: 'CUSTOM_VALIDATION', message: '自定义校验失败' },
          },
        },
        '保存失败'
      )
    ).toBe('自定义校验失败');
    expect(apiErrorMessage(new Error('network'), '保存失败')).toBe('保存失败');
  });

  it('filters credentials by provider without mutating the options', () => {
    const credentials: CredentialOption[] = [
      {
        id: 1,
        provider_id: 1,
        name: '供应商一凭证',
        credential_keys: ['token'],
        status: 'active',
      },
      {
        id: 2,
        provider_id: 2,
        name: '供应商二凭证',
        credential_keys: ['app_key'],
        status: 'active',
      },
    ];

    expect(
      credentialsForProvider(credentials, 2).map((item) => item.id)
    ).toEqual([2]);
    expect(credentials).toHaveLength(2);
  });

  it('fills missing dashboard dates with stable zero values', () => {
    const trend = normalizeTrend(
      [
        {
          date: '2026-08-27',
          total_calls: 2,
          success_calls: 1,
          failed_calls: 1,
          success_rate: 50,
          revenue: '0.200000',
          provider_cost: '0.050000',
          profit: '0.150000',
        },
      ],
      3,
      '2026-08-27'
    );

    expect(trend.map((item) => item.date)).toEqual([
      '2026-08-25',
      '2026-08-26',
      '2026-08-27',
    ]);
    expect(trend[0]).toMatchObject({
      total_calls: 0,
      revenue: '0.000000',
      profit: '0.000000',
    });
    expect(trend[2].total_calls).toBe(2);
  });

  it('uses the backend trend date instead of UTC browser date near midnight', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-08-27T00:30:00+08:00'));

    const trend = normalizeTrend(
      [
        {
          date: '2026-08-27',
          total_calls: 3,
          success_calls: 3,
          failed_calls: 0,
          success_rate: 100,
          revenue: '0.300000',
          provider_cost: '0.100000',
          profit: '0.200000',
        },
      ],
      1
    );

    expect(trend[0].date).toBe('2026-08-27');
    expect(trend[0].total_calls).toBe(3);
  });
});
