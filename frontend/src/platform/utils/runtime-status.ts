export interface RuntimeHealth {
  database: string;
  redis: string;
  scheduler: string;
  queue_worker: string;
}

export interface RuntimeStatusDisplay {
  label: string;
  color: 'green' | 'gray' | 'red' | 'orange';
  isHealthy: boolean;
}

const STATUS_DISPLAY: Record<string, RuntimeStatusDisplay> = {
  ok: { label: '正常', color: 'green', isHealthy: true },
  disabled: { label: '未启用', color: 'gray', isHealthy: true },
  waiting: { label: '等待心跳', color: 'orange', isHealthy: false },
  stale: { label: '心跳超时', color: 'red', isHealthy: false },
  error: { label: '异常', color: 'red', isHealthy: false },
};

const UNKNOWN_STATUS: RuntimeStatusDisplay = {
  label: '未知',
  color: 'orange',
  isHealthy: false,
};

export const statusDisplay = (status: string): RuntimeStatusDisplay =>
  STATUS_DISPLAY[status] || UNKNOWN_STATUS;

export const healthSummary = (
  health: RuntimeHealth | null,
  hasError: boolean
): string => {
  if (hasError) return '状态暂不可用';
  if (!health) return '等待检查';

  return Object.values(health).every(
    (status) => statusDisplay(status).isHealthy
  )
    ? '服务正常'
    : '服务异常';
};
