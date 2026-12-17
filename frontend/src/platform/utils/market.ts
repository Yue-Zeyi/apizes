import type { MarketPricingSummary, PageData } from '../types';

export interface MarketFilters {
  keyword: string;
  categoryId?: number;
  billingMode: 'all' | 'balance_only' | 'package_first' | 'package_only';
  featuredOnly: boolean;
}

export const collectMarketPages = async <T>(
  loader: (page: number, pageSize: number) => Promise<PageData<T>>,
  pageSize = 100
): Promise<T[]> => {
  async function collectPage(pageNumber: number, items: T[]): Promise<T[]> {
    const page = await loader(pageNumber, pageSize);
    const collectedItems = [...items, ...page.data];
    const lastPage = Math.max(Number(page.last_page || pageNumber), 1);
    if (pageNumber >= lastPage || page.data.length === 0) {
      return collectedItems;
    }
    return collectPage(pageNumber + 1, collectedItems);
  }

  return collectPage(1, []);
};

const CATEGORY_FALLBACK_COLOR = '#0F62FE';
const BLACK = '#000000';
const WHITE = '#FFFFFF';
const MIN_TEXT_CONTRAST = 4.5;
const HEX_COLOR_PATTERN = /^#[0-9a-f]{6}$/i;

const relativeLuminance = (color: string): number => {
  const channels = [1, 3, 5].map((offset) => {
    const channel = parseInt(color.slice(offset, offset + 2), 16) / 255;
    return channel <= 0.04045
      ? channel / 12.92
      : ((channel + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
};

const contrastRatio = (left: string, right: string): number => {
  const leftLuminance = relativeLuminance(left);
  const rightLuminance = relativeLuminance(right);
  return (
    (Math.max(leftLuminance, rightLuminance) + 0.05) /
    (Math.min(leftLuminance, rightLuminance) + 0.05)
  );
};

export const categoryBackgroundColor = (color: unknown): string =>
  typeof color === 'string' && HEX_COLOR_PATTERN.test(color)
    ? color.toUpperCase()
    : CATEGORY_FALLBACK_COLOR;

export const categoryAccentColor = (color: unknown): string => {
  const normalized = categoryBackgroundColor(color);
  return contrastRatio(normalized, WHITE) >= MIN_TEXT_CONTRAST
    ? normalized
    : CATEGORY_FALLBACK_COLOR;
};

export const categoryAccentStyle = (
  color: unknown
): { color: string; backgroundColor: string } => ({
  color: categoryAccentColor(color),
  backgroundColor: WHITE,
});

export const categoryForegroundColor = (background: unknown): string => {
  const normalized = categoryBackgroundColor(background);
  return contrastRatio(normalized, BLACK) >= contrastRatio(normalized, WHITE)
    ? BLACK
    : WHITE;
};

export const marketKeywordFromEvent = (
  event: KeyboardEvent,
  fallback: string
): string => {
  const target = event.target as { value?: unknown } | null;
  return typeof target?.value === 'string' ? target.value : fallback;
};

const DECIMAL_PLACES = 6;

const scaledAmount = (value: string): string => {
  const match = /^(\d+)(?:\.(\d*))?$/.exec(value.trim());
  if (!match) throw new Error('金额格式无效');
  const integerPart = match[1];
  const decimalPart = `${match[2] || ''}${'0'.repeat(DECIMAL_PLACES)}`.slice(
    0,
    DECIMAL_PLACES
  );
  return `${integerPart}${decimalPart}`.replace(/^0+(?=\d)/, '');
};

const divideScaledAmount = (value: string, divisor: number): string => {
  const result = value.split('').reduce(
    (state, digit) => {
      const current = state.remainder * 10 + Number(digit);
      return {
        quotient: state.quotient + Math.floor(current / divisor).toString(),
        remainder: current % divisor,
      };
    },
    { quotient: '', remainder: 0 }
  );
  return result.quotient.replace(/^0+(?=\d)/, '');
};

const formatScaledAmount = (value: string): string => {
  const padded = value.padStart(DECIMAL_PLACES + 1, '0');
  return `${padded.slice(0, -DECIMAL_PLACES)}.${padded.slice(-DECIMAL_PLACES)}`;
};

const compareScaledAmounts = (left: string, right: string): number => {
  if (left.length !== right.length) return left.length - right.length;
  return left.localeCompare(right);
};

export const packageUnitPrice = (
  salePrice: string,
  totalUnits: number
): string | null => {
  if (!Number.isSafeInteger(totalUnits) || totalUnits <= 0) return null;
  return formatScaledAmount(
    divideScaledAmount(scaledAmount(salePrice), totalUnits)
  );
};

export const displayUnitPrice = (
  summary: MarketPricingSummary
): { amount: string; source: 'balance' | 'package' } => {
  if (
    summary.lowest_package_unit_price !== null &&
    compareScaledAmounts(
      scaledAmount(summary.lowest_package_unit_price),
      scaledAmount(summary.retail_unit_price)
    ) < 0
  ) {
    return { amount: summary.lowest_package_unit_price, source: 'package' };
  }
  return { amount: summary.retail_unit_price, source: 'balance' };
};

export const buildMarketParams = (
  filters: MarketFilters
): Record<string, string | number> => {
  const params: Record<string, string | number> = {};
  const keyword = filters.keyword.trim();
  if (keyword) params.keyword = keyword;
  if (filters.categoryId !== undefined) params.category_id = filters.categoryId;
  if (filters.billingMode !== 'all') params.billing_mode = filters.billingMode;
  if (filters.featuredOnly) params.featured = 1;
  return params;
};
