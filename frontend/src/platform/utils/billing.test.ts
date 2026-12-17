import { describe, expect, it } from 'vitest';
import {
  billingLabel,
  compareMoney,
  formatMoney,
  isNegativeMoney,
  multiplyMoney,
} from './billing';

describe('billing presentation', () => {
  it('maps supported modes', () => {
    expect(billingLabel('balance_only')).toBe('仅余额');
    expect(billingLabel('package_first')).toBe('套餐优先');
    expect(billingLabel('package_only')).toBe('仅套餐');
  });

  it('formats monetary values at database precision', () => {
    expect(formatMoney('0.03')).toBe('¥0.030000');
    expect(formatMoney('123456789012.345678')).toBe('¥123456789012.345678');
  });

  it('multiplies monetary values without floating point drift', () => {
    expect(multiplyMoney('0.10', 3)).toBe('0.300000');
    expect(multiplyMoney('999999999999.999999', 2)).toBe(
      '1999999999999.999998'
    );
  });

  it('compares signed six-decimal values without Number precision loss', () => {
    expect(compareMoney('0.300000', '0.3')).toBe(0);
    expect(compareMoney('100000000000.000001', '100000000000')).toBe(1);
    expect(compareMoney('-0.000001', '0')).toBe(-1);
    expect(isNegativeMoney('-0.000001')).toBe(true);
    expect(isNegativeMoney('0.000000')).toBe(false);
  });
});
