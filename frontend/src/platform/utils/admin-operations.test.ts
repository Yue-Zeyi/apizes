import { describe, expect, it } from 'vitest';
import { operationEndpoint } from './admin-operations';

describe('operationEndpoint', () => {
  it('maps package and call finance actions to their backend resources', () => {
    expect(operationEndpoint('confirm', 12)).toBe(
      '/admin/v1/package-orders/12/confirm'
    );
    expect(operationEndpoint('refund', 12)).toBe(
      '/admin/v1/package-orders/12/refund'
    );
    expect(operationEndpoint('adjust', 9)).toBe(
      '/admin/v1/user-packages/9/adjust'
    );
    expect(operationEndpoint('call-refund', 31)).toBe(
      '/admin/v1/calls/31/refund'
    );
  });
});
