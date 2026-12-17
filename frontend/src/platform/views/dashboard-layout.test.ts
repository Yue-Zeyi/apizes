import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const source = readFileSync(
  fileURLToPath(new URL('./DashboardView.vue', import.meta.url)),
  'utf8'
);

describe('customer dashboard operating cockpit', () => {
  it('presents real account, trend, health and resource information', () => {
    expect(source).toContain('近 7 日调用趋势');
    expect(source).toContain('调用健康');
    expect(source).toContain('接入资源');
    expect(source).toContain('常用操作');
    expect(source).toContain('最近调用');
    expect(source).toContain('data.active_api_keys');
    expect(source).toContain('data.usage_trend');
    expect(source).toContain('class="action-copy"');
    expect(source).toContain('class="action-arrow"');
    expect(source).toMatch(
      /\.action-grid > a > \.action-icon\s*\{[^}]*grid-column:\s*1[^}]*grid-row:\s*1 \/ 3/s
    );
    expect(source).toMatch(
      /\.action-copy\s*\{[^}]*grid-column:\s*2[^}]*grid-row:\s*1 \/ 3/s
    );
    expect(source).toMatch(
      /\.action-grid > a > \.action-arrow\s*\{[^}]*grid-column:\s*3[^}]*grid-row:\s*1 \/ 3/s
    );
  });

  it('derives alerts from live account state and never invents comparison data', () => {
    expect(source).toContain('const accountNotice = computed');
    expect(source).toContain('data.active_api_keys === 0');
    expect(source).toContain('Number(data.balance) <= 0');
    expect(source).not.toMatch(/同比|环比|较昨日|增长率/);
  });

  it('keeps the workbench full width and provides responsive fallbacks', () => {
    expect(source).toMatch(
      /\.dashboard-page\s*\{[^}]*width:\s*calc\(100%\s*\+\s*56px\)/s
    );
    expect(source).toMatch(
      /@media \(max-width: 899px\)[\s\S]*\.dashboard-page\s*\{[^}]*width:\s*calc\(100%\s*\+\s*32px\)/s
    );
  });
});
