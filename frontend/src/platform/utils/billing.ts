const BILLING_LABELS: Record<string, string> = {
  balance_only: '仅余额',
  package_first: '套餐优先',
  package_only: '仅套餐',
};

export function billingLabel(mode: string): string {
  return BILLING_LABELS[mode] || '计费模式未知';
}

export function formatMoney(value: string | number | null | undefined): string {
  const raw =
    value === null || value === undefined || value === '' ? '0' : String(value);
  const normalized = raw.trim();
  const match = /^(-?)(\d+)(?:\.(\d+))?$/.exec(normalized);
  if (!match) {
    return '¥0.000000';
  }
  const fraction = `${match[3] || ''}000000`.slice(0, 6);
  return `¥${match[1]}${match[2]}.${fraction}`;
}

/** Normalize user-entered decimal text to the database's six-place scale. */
export function toMoney6(value: string | number | null | undefined): string {
  const raw =
    value === null || value === undefined || value === ''
      ? '0'
      : String(value).trim();
  const match = /^(-?)(\d+)(?:\.(\d+))?$/.exec(raw);
  if (!match) throw new Error('金额格式无效');
  return `${match[1]}${match[2]}.${`${match[3] || ''}000000`.slice(0, 6)}`;
}

/** Multiply a six-decimal amount by a positive integer without floating point. */
export function multiplyMoney(
  value: string | number | null | undefined,
  multiplier: number
): string {
  if (!Number.isSafeInteger(multiplier) || multiplier < 0) {
    throw new Error('数量格式无效');
  }
  const raw =
    value === null || value === undefined || value === '' ? '0' : String(value);
  const match = /^(-?)(\d+)(?:\.(\d+))?$/.exec(raw.trim());
  if (!match) throw new Error('金额格式无效');
  const scaled = BigInt(
    `${match[1] === '-' ? '-' : ''}${match[2]}${`${match[3] || ''}000000`.slice(
      0,
      6
    )}`
  );
  const result = scaled * BigInt(multiplier);
  const negative = result < BigInt(0);
  const digits = (negative ? -result : result).toString().padStart(7, '0');
  return `${negative ? '-' : ''}${digits.slice(0, -6)}.${digits.slice(-6)}`;
}

/** Compare fixed six-decimal money strings without converting to Number. */
export function compareMoney(
  left: string | number | null | undefined,
  right: string | number | null | undefined
): number {
  const toScaled = (value: string | number | null | undefined): bigint => {
    const raw =
      value === null || value === undefined || value === ''
        ? '0'
        : String(value);
    const match = /^(-?)(\d+)(?:\.(\d+))?$/.exec(raw.trim());
    if (!match) return BigInt(0);
    const digits = `${match[2]}${`${match[3] || ''}000000`.slice(0, 6)}`;
    const scaled = BigInt(digits);
    return match[1] === '-' ? -scaled : scaled;
  };
  const a = toScaled(left);
  const b = toScaled(right);
  if (a === b) return 0;
  return a > b ? 1 : -1;
}

export function isNegativeMoney(
  value: string | number | null | undefined
): boolean {
  return compareMoney(value, '0') < 0;
}
