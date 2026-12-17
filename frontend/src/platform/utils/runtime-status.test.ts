import { describe, expect, it } from 'vitest';
import { healthSummary, statusDisplay } from './runtime-status';

describe('运行依赖状态中文映射', () => {
  it('maps backend dependency states to stable Chinese display values', () => {
    expect(statusDisplay('ok')).toEqual({
      label: '正常',
      color: 'green',
      isHealthy: true,
    });
    expect(statusDisplay('disabled')).toEqual({
      label: '未启用',
      color: 'gray',
      isHealthy: true,
    });
    expect(statusDisplay('error')).toEqual({
      label: '异常',
      color: 'red',
      isHealthy: false,
    });
    expect(statusDisplay('waiting')).toEqual({
      label: '等待心跳',
      color: 'orange',
      isHealthy: false,
    });
    expect(statusDisplay('stale')).toEqual({
      label: '心跳超时',
      color: 'red',
      isHealthy: false,
    });
    expect(statusDisplay('unexpected')).toEqual({
      label: '未知',
      color: 'orange',
      isHealthy: false,
    });
  });

  it('summarizes healthy, degraded, and unavailable checks in Chinese', () => {
    expect(
      healthSummary(
        {
          database: 'ok',
          redis: 'ok',
          scheduler: 'ok',
          queue_worker: 'ok',
        },
        false
      )
    ).toBe('服务正常');
    expect(
      healthSummary(
        {
          database: 'ok',
          redis: 'ok',
          scheduler: 'stale',
          queue_worker: 'ok',
        },
        false
      )
    ).toBe('服务异常');
    expect(
      healthSummary(
        {
          database: 'ok',
          redis: 'ok',
          scheduler: 'ok',
          queue_worker: 'waiting',
        },
        false
      )
    ).toBe('服务异常');
    expect(healthSummary(null, true)).toBe('状态暂不可用');
    expect(healthSummary(null, false)).toBe('等待检查');
  });
});
