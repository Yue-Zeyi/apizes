import type { AdminTrendPoint, CredentialOption } from '../types';
import { apiErrorCodeLabel } from './labels';

interface ApiErrorShape {
  response?: {
    data?: {
      code?: unknown;
      message?: unknown;
    };
  };
}

export const apiErrorMessage = (error: unknown, fallback: string): string => {
  const data = (error as ApiErrorShape)?.response?.data;
  const message = data?.message;
  const code = typeof data?.code === 'string' ? data.code : '';
  // Upstream business errors may carry the actionable supplier reason
  // (for example, an invalid API key). Keep that Chinese message instead of
  // replacing it with the generic "上游业务失败" label.
  if (
    typeof message === 'string' &&
    message.trim() &&
    /[\u3400-\u9fff]/.test(message)
  ) {
    return message;
  }
  if (code && code !== 'ERROR') {
    const translated = apiErrorCodeLabel(code);
    if (translated !== '请求处理失败') return translated;
  }
  if (typeof message === 'string' && message.trim()) {
    // Backend validation text is normally Chinese. Avoid surfacing an
    // untranslated upstream/transport message in the user-facing console.
    if (/[㐀-鿿]/.test(message)) return message;
  }
  return fallback;
};

export const credentialsForProvider = (
  credentials: CredentialOption[],
  providerId: number | undefined
): CredentialOption[] =>
  providerId === undefined
    ? []
    : credentials.filter((item) => item.provider_id === providerId);

const dateString = (date: Date): string => date.toISOString().slice(0, 10);

export const normalizeTrend = (
  trend: AdminTrendPoint[],
  range: number,
  endDate?: string
): AdminTrendPoint[] => {
  const byDate = new Map(trend.map((item) => [item.date, item]));
  const effectiveEndDate =
    endDate ||
    (trend.length ? trend[trend.length - 1].date : dateString(new Date()));
  const end = new Date(`${effectiveEndDate}T00:00:00.000Z`);
  return Array.from({ length: range }, (_, index) => {
    const date = new Date(end);
    date.setUTCDate(end.getUTCDate() - (range - index - 1));
    const key = dateString(date);
    return (
      byDate.get(key) || {
        date: key,
        total_calls: 0,
        success_calls: 0,
        failed_calls: 0,
        success_rate: 0,
        revenue: '0.000000',
        provider_cost: '0.000000',
        profit: '0.000000',
        p95_latency_ms: 0,
      }
    );
  });
};
