import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const styleSource = readFileSync(
  fileURLToPath(new URL('./index.less', import.meta.url)),
  'utf8'
);
const productEditorSource = readFileSync(
  fileURLToPath(new URL('../views/ProductEditorView.vue', import.meta.url)),
  'utf8'
);
const userManagementSource = readFileSync(
  fileURLToPath(new URL('../views/UserManagementView.vue', import.meta.url)),
  'utf8'
);
const dashboardSource = readFileSync(
  fileURLToPath(new URL('../views/DashboardView.vue', import.meta.url)),
  'utf8'
);

describe('logo-derived brand palette', () => {
  it('defines the IBM Blue palette and Arco RGB tokens', () => {
    expect(styleSource).toContain('--brand-blue-deep: #0043ce');
    expect(styleSource).toContain('--brand-blue: #0f62fe');
    expect(styleSource).toContain('--brand-blue-sky: #4589ff');
    expect(styleSource).toContain('--canvas: #f4f4f4');
    expect(styleSource).toContain('--accent: var(--brand-blue)');
    expect(styleSource).toContain('--primary-6: 15, 98, 254');
    expect(styleSource).toContain('--arcoblue-6: 15, 98, 254');
    expect(styleSource).toContain('--blue-6: 15, 98, 254');
  });

  it('uses the IBM family for the shell instead of the former teal brand', () => {
    expect(styleSource).toContain('background: #ffffff !important');
    expect(styleSource).toContain('background: var(--brand-blue) !important');
    expect(styleSource).not.toContain('#087e8b');
  });

  it('keeps every Arco overlay surface white on the light theme', () => {
    ['1', '2', '3', '4', '5'].forEach((level) => {
      expect(styleSource).toContain(`--color-bg-${level}: #ffffff`);
    });
    expect(styleSource).toContain('--color-bg-popup: #ffffff');
    expect(styleSource).toContain('--color-mask-bg: rgba(22, 22, 22, 0.38)');
    expect(styleSource).not.toContain('--color-bg-3: #e0e0e0');
  });

  it('defines a complete Arco neutral and semantic token contract', () => {
    expect(styleSource).toContain('--color-fill-1: #f7f8fa');
    expect(styleSource).toContain('--color-fill-2: #f2f3f5');
    expect(styleSource).toContain('--color-border-2: #e5e6eb');
    expect(styleSource).toContain('--color-text-1: #161616');
    expect(styleSource).toContain('--success-6: 25, 128, 56');
    expect(styleSource).toContain('--warning-6: 178, 134, 0');
    expect(styleSource).toContain('--danger-6: 218, 30, 40');
  });

  it('keeps small status copy and semantic tags readable on light surfaces', () => {
    expect(styleSource).toContain('--warning: #916a00');
    expect(styleSource).toMatch(
      /\.arco-tag\.arco-tag-checked\.arco-tag-red\s*\{[^}]*color:\s*rgb\(var\(--red-7\)\)/s
    );
    expect(styleSource).toMatch(
      /\.arco-tag\.arco-tag-checked\.arco-tag-orange\s*\{[^}]*color:\s*rgb\(var\(--orange-8\)\)/s
    );
    expect(styleSource).toMatch(
      /\.arco-tag\.arco-tag-checked\.arco-tag-green\s*\{[^}]*color:\s*rgb\(var\(--green-8\)\)/s
    );
    expect(styleSource).toMatch(
      /\.arco-tag\.arco-tag-checked\.arco-tag-gray\s*\{[^}]*color:\s*rgb\(var\(--gray-8\)\)/s
    );
    expect(styleSource).toMatch(
      /\.menu-label\s*\{[^}]*color:\s*var\(--color-text-3\)/s
    );
    expect(styleSource).toMatch(
      /\.topbar-title span,\s*\.page-kicker\s*\{[^}]*color:\s*var\(--color-text-3\)/s
    );
    expect(styleSource).toMatch(/\.login-status\s*\{[^}]*color:\s*#fff/s);
    expect(styleSource).toMatch(/\.login-status svg\s*\{[^}]*color:\s*#fff/s);
    expect(productEditorSource).toMatch(
      /\.dirty-indicator\s*\{[^}]*color:\s*rgb\(var\(--warning-7\)\)/s
    );
    expect(userManagementSource).toMatch(
      /\.frozen-text\s*\{[^}]*color:\s*rgb\(var\(--warning-7\)\)/s
    );
  });

  it('applies the shared Arco overlay treatment', () => {
    expect(styleSource).toContain('.arco-modal,');
    expect(styleSource).toContain('.arco-drawer {');
    expect(styleSource).toContain('.arco-popover-popup-content,');
    expect(styleSource).toContain('.arco-message,');
    expect(styleSource).toContain('.arco-notification {');
    expect(styleSource).toMatch(
      /\.arco-modal\s*\{[^}]*max-width:\s*calc\(100vw - 32px\)/s
    );
    expect(styleSource).toMatch(/\.arco-drawer\s*\{[^}]*max-width:\s*100vw/s);
  });

  it('keeps branded typography stable and uncompressed', () => {
    expect(styleSource).not.toMatch(/font-size:\s*clamp\(/);
    expect(styleSource).not.toMatch(/letter-spacing:\s*-/);
    expect(dashboardSource).not.toMatch(/letter-spacing:\s*-/);
  });
});
