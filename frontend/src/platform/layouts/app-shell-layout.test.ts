import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const shellSource = readFileSync(
  fileURLToPath(new URL('./AppShell.vue', import.meta.url)),
  'utf8'
);
const styleSource = readFileSync(
  fileURLToPath(new URL('../styles/index.less', import.meta.url)),
  'utf8'
);
const dashboardSource = readFileSync(
  fileURLToPath(new URL('../views/DashboardView.vue', import.meta.url)),
  'utf8'
);
const productDetailSource = readFileSync(
  fileURLToPath(new URL('../views/ProductDetailView.vue', import.meta.url)),
  'utf8'
);

describe('console shell width contract', () => {
  it('keeps the content column explicitly full width beside the sidebar', () => {
    expect(shellSource).toContain(
      ':class="{ \'app-main--collapsed\': collapsed }"'
    );
    expect(styleSource).toMatch(
      /\.app-main\s*{[^}]*width:\s*calc\(100%\s*-\s*224px\)/s
    );
    expect(styleSource).toMatch(
      /\.app-main--collapsed\s*{[^}]*width:\s*calc\(100%\s*-\s*48px\)/s
    );
    expect(styleSource).toMatch(
      /\.page-content\s*{[^}]*width:\s*100%[^}]*min-width:\s*0/s
    );
    expect(styleSource).toMatch(
      /\.page-content\s*>\s*\*\s*{[^}]*width:\s*100%[^}]*max-width:\s*none/s
    );
  });

  it('returns the shell to viewport width when the sidebar is hidden', () => {
    expect(styleSource).toMatch(
      /@media \(max-width: 899px\)[\s\S]*\.app-main,[\s\S]*\.app-main--collapsed\s*{[^}]*width:\s*100%[^}]*margin-left:\s*0/s
    );
  });

  it('keeps a single controlled scrollbar inside the sidebar menu', () => {
    expect(styleSource).toMatch(
      /\.app-sidebar\s*\{[^}]*overflow:\s*hidden\s*!important/s
    );
    expect(styleSource).toMatch(
      /\.app-sidebar \.arco-menu\s*{[^}]*overflow:\s*hidden/s
    );
    expect(styleSource).toMatch(
      /\.app-sidebar \.arco-menu-inner\s*{[^}]*height:\s*100%[^}]*overflow-y:\s*auto[^}]*overflow-x:\s*hidden/s
    );
    expect(styleSource).toContain(
      '.app-sidebar .arco-menu-inner::-webkit-scrollbar'
    );
  });

  it('centers icons when the sidebar is collapsed', () => {
    expect(shellSource).toContain(':title="item.label"');
    expect(shellSource).toContain('v-if="!collapsed" class="menu-item-label"');
    expect(styleSource).toMatch(
      /\.app-sidebar\.arco-layout-sider-collapsed \.arco-menu-item\s*\{[^}]*justify-content:\s*center[^}]*width:\s*40px/s
    );
    expect(styleSource).toMatch(
      /\.app-sidebar\.arco-layout-sider-collapsed \.arco-menu-item > \.arco-icon\s*\{[^}]*margin-right:\s*0 !important/s
    );
  });

  it('prevents expanded menu labels from shrinking into vertical text', () => {
    expect(styleSource).toMatch(
      /\.app-sidebar \.arco-menu-item\s*\{[^}]*display:\s*flex[^}]*align-items:\s*center[^}]*min-width:\s*0/s
    );
    expect(styleSource).toMatch(
      /\.app-sidebar \.menu-item-label\s*\{[^}]*min-width:\s*0[^}]*overflow:\s*hidden[^}]*text-overflow:\s*ellipsis[^}]*white-space:\s*nowrap/s
    );
    expect(styleSource).toMatch(
      /\.brand\s*\{[^}]*flex:\s*0 0 72px[^}]*height:\s*72px/s
    );
  });

  it('keeps selected sidebar icons readable on the accent background', () => {
    expect(styleSource).toMatch(
      /\.app-sidebar \.arco-menu-item\.arco-menu-selected \.arco-icon[\s\S]*color:\s*#fff !important/s
    );
    expect(styleSource).toMatch(
      /\.app-sidebar \.arco-menu-item\.arco-menu-selected\s*\{[^}]*background:\s*var\(--brand-blue\) !important[^}]*box-shadow:/s
    );
  });

  it('keeps the sidebar brand focused on the logo and site name', () => {
    expect(shellSource).toContain('<strong>{{ siteName }}</strong>');
    expect(shellSource).not.toContain('接口运营');
  });

  it('lets full-bleed routed surfaces reclaim the content gutters', () => {
    expect(dashboardSource).toMatch(
      /\.dashboard-page\s*\{[^}]*width:\s*calc\(100%\s*\+\s*56px\)[^}]*margin:\s*-24px\s*-28px\s*-48px/s
    );
    expect(productDetailSource).toMatch(
      /\.product-detail-page\s*\{[^}]*width:\s*calc\(100%\s*\+\s*56px\)/s
    );
    expect(dashboardSource).toMatch(
      /@media \(max-width: 899px\)[\s\S]*\.dashboard-page\s*\{[^}]*width:\s*calc\(100%\s*\+\s*32px\)/s
    );
    expect(productDetailSource).toMatch(
      /@media \(max-width: 899px\)[\s\S]*\.product-detail-page\s*\{[^}]*width:\s*calc\(100%\s*\+\s*32px\)/s
    );
  });

  it('applies the same full-width canvas to every other authenticated route', () => {
    expect(styleSource).toMatch(
      /\.page-content > \*:not\(\.dashboard-page\):not\(\.product-detail-page\)\s*\{[^}]*width:\s*calc\(100%\s*\+\s*56px\)[^}]*margin:\s*-24px\s*-28px\s*-48px/s
    );
    expect(styleSource).toMatch(
      /@media \(max-width: 899px\)[\s\S]*\.page-content > \*:not\(\.dashboard-page\):not\(\.product-detail-page\)\s*\{[^}]*width:\s*calc\(100%\s*\+\s*32px\)[^}]*margin:\s*-18px\s*-16px\s*-40px/s
    );
  });

  it('renders live Chinese service status instead of hard-coded infrastructure', () => {
    expect(shellSource).toContain('<a-popover trigger="click" position="br">');
    expect(shellSource).toContain('服务状态：{{ healthSummaryText }}');
    expect(shellSource).toContain('数据库');
    expect(shellSource).toContain('Redis');
    expect(shellSource).toContain('任务调度');
    expect(shellSource).toContain('队列进程');
    expect(shellSource).toContain('{{ databaseStatus.label }}');
    expect(shellSource).toContain('{{ redisStatus.label }}');
    expect(shellSource).toContain('{{ schedulerStatus.label }}');
    expect(shellSource).toContain('{{ queueWorkerStatus.label }}');
    expect(shellSource).toContain('aria-label="刷新服务状态"');
    expect(shellSource).toContain('@click.stop="handleRefreshHealth"');
    expect(shellSource).toContain('{{ sidebarStatusText }}');
    expect(shellSource).not.toContain('MySQL 8.0 · Redis 7.2');
    expect(styleSource).toMatch(
      /\.service-status-panel\s*\{[^}]*width:\s*240px/s
    );
  });
});
