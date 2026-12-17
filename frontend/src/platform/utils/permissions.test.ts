import { describe, expect, it } from 'vitest';
import { hasAnyPermission, hasPermission } from './permissions';

describe('permission helpers', () => {
  it('checks optional and required permissions', () => {
    expect(hasPermission([], undefined)).toBe(true);
    expect(hasPermission(['api.product.manage'], 'api.product.manage')).toBe(
      true
    );
    expect(hasPermission([], 'api.product.manage')).toBe(false);
  });

  it('allows access when any configured permission matches', () => {
    expect(
      hasAnyPermission(
        ['access.role.manage'],
        ['access.role.manage', 'access.permission.manage']
      )
    ).toBe(true);
    expect(
      hasAnyPermission(
        ['api.product.view'],
        ['access.role.manage', 'access.permission.manage']
      )
    ).toBe(false);
    expect(hasAnyPermission([], undefined)).toBe(true);
  });
});
