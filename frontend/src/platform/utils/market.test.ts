import { describe, expect, it } from 'vitest';
import {
  buildMarketParams,
  categoryAccentColor,
  categoryAccentStyle,
  categoryBackgroundColor,
  categoryForegroundColor,
  collectMarketPages,
  displayUnitPrice,
  marketKeywordFromEvent,
  packageUnitPrice,
} from './market';

describe('market helpers', () => {
  it('collects every market page in stable order', async () => {
    const requestedPages: number[] = [];

    const rows = await collectMarketPages(async (page, pageSize) => {
      requestedPages.push(page);
      return {
        data: page === 1 ? ['商品 A', '商品 B'] : ['商品 C'],
        current_page: page,
        last_page: 2,
        per_page: pageSize,
      };
    }, 2);

    expect(requestedPages).toEqual([1, 2]);
    expect(rows).toEqual(['商品 A', '商品 B', '商品 C']);
  });

  it('keeps readable six-digit category accents and replaces unsafe colors', () => {
    expect(categoryAccentColor('#087E8B')).toBe('#087E8B');
    expect(categoryAccentColor('#087e8b')).toBe('#087E8B');
    expect(categoryAccentColor('#ffffff')).toBe('#0F62FE');
    expect(categoryAccentColor('#78A9FF')).toBe('#0F62FE');
    expect(categoryAccentColor('#fff')).toBe('#0F62FE');
    expect(categoryAccentColor('rgb(15, 98, 254)')).toBe('#0F62FE');
  });

  it('pairs category accents with the white background used for contrast checks', () => {
    expect(categoryAccentStyle('#087E8B')).toEqual({
      color: '#087E8B',
      backgroundColor: '#FFFFFF',
    });
    expect(categoryAccentStyle('#78A9FF')).toEqual({
      color: '#0F62FE',
      backgroundColor: '#FFFFFF',
    });
  });

  it('uses a black or white foreground with the strongest color-block contrast', () => {
    expect(categoryBackgroundColor('#f1c21b')).toBe('#F1C21B');
    expect(categoryForegroundColor('#F1C21B')).toBe('#000000');
    expect(categoryForegroundColor('#0F62FE')).toBe('#FFFFFF');
    expect(categoryBackgroundColor('not-a-color')).toBe('#0F62FE');
    expect(categoryForegroundColor('not-a-color')).toBe('#FFFFFF');
  });

  it('derives a six-decimal package unit price without floating display noise', () => {
    expect(packageUnitPrice('3.000000', 100)).toBe('0.030000');
    expect(packageUnitPrice('10.000000', 3)).toBe('3.333333');
    expect(packageUnitPrice('999999999999.999999', 3)).toBe(
      '333333333333.333333'
    );
    expect(packageUnitPrice('1.000000', 0)).toBeNull();
  });

  it('uses the lower available product price and identifies its source', () => {
    expect(
      displayUnitPrice({
        retail_unit_price: '0.050000',
        lowest_package_unit_price: '0.030000',
        active_package_count: 1,
        customer_type: 'retail',
      })
    ).toEqual({ amount: '0.030000', source: 'package' });
    expect(
      displayUnitPrice({
        retail_unit_price: '0.020000',
        lowest_package_unit_price: null,
        active_package_count: 0,
        customer_type: 'retail',
      })
    ).toEqual({ amount: '0.020000', source: 'balance' });
  });

  it('serializes only active market filters', () => {
    expect(
      buildMarketParams({
        keyword: ' 物流 ',
        categoryId: 12,
        billingMode: 'package_first',
        featuredOnly: true,
      })
    ).toEqual({
      keyword: '物流',
      category_id: 12,
      billing_mode: 'package_first',
      featured: 1,
    });
    expect(
      buildMarketParams({
        keyword: ' ',
        categoryId: undefined,
        billingMode: 'all',
        featuredOnly: false,
      })
    ).toEqual({});
  });

  it('uses the latest input value when Enter clears a stale keyword', () => {
    expect(
      marketKeywordFromEvent(
        { target: { value: '' } } as unknown as KeyboardEvent,
        '物流'
      )
    ).toBe('');
    expect(
      marketKeywordFromEvent(
        { target: { value: ' 身份 ' } } as unknown as KeyboardEvent,
        '物流'
      )
    ).toBe(' 身份 ');
  });
});
