import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const source = readFileSync(
  fileURLToPath(new URL('./AccountCenterView.vue', import.meta.url)),
  'utf8'
);

describe('account center security controls', () => {
  it('exposes profile, security, and log tabs for the avatar menu destinations', () => {
    expect(source).toContain('class="account-tabs"');
    expect(source).toContain("{ key: 'profile', label: '个人中心'");
    expect(source).toContain("{ key: 'security', label: '安全设置'");
    expect(source).toContain("{ key: 'logs', label: '日志记录'");
    expect(source).toContain('query: { tab }');
  });

  it('supports current-session status, single revoke, and revoke-other flows', () => {
    expect(source).toContain('session.is_current');
    expect(source).toContain('退出其他设备');
    expect(source).toContain('/account/sessions/revoke-others');
    expect(source).toContain('url: `/account/sessions/');
    expect(source).toContain("method: 'delete'");
    expect(source).toContain('<a-popconfirm');
  });

  it('shows browser device, session type, source IP, and recent activity', () => {
    expect(source).toContain('session.device_name');
    expect(source).toContain('session.type_name');
    expect(source).toContain('session.ip_address');
    expect(source).toContain('最近活动');
  });

  it('presents login and operation records with Chinese labels', () => {
    expect(source).toContain('登录与操作记录');
    expect(source).toContain('actionLabel(record.action)');
    expect(source).toContain('targetTypeLabel(record.target_type)');
    expect(source).toContain("'auth.login.success': '登录成功'");
  });

  it('keeps shortcut icons, copy, and arrows in explicit layout slots', () => {
    expect(source).toContain('class="shortcut-icon"');
    expect(source).toContain('class="shortcut-copy"');
    expect(source).toContain('class="shortcut-arrow"');
    expect(source).toMatch(
      /\.shortcut-icon\s*\{[^}]*grid-column:\s*1[^}]*grid-row:\s*1 \/ 3/s
    );
    expect(source).toMatch(
      /\.shortcut-copy\s*\{[^}]*grid-column:\s*2[^}]*grid-row:\s*1 \/ 3/s
    );
    expect(source).toMatch(
      /\.shortcut-arrow\s*\{[^}]*grid-column:\s*3[^}]*grid-row:\s*1 \/ 3/s
    );
  });

  it('renders every account status with a Chinese label', () => {
    expect(source).toContain('accountStatusLabel(profile.status)');
    expect(source).toContain("active: '账户正常'");
    expect(source).toContain("frozen: '账户已冻结'");
    expect(source).toContain("closed: '账户已关闭'");
  });

  it('stacks account panels before the desktop sidebar crowds the content', () => {
    expect(source).toMatch(
      /@media \(max-width: 1200px\)\s*{\s*\.account-grid\s*{\s*grid-template-columns: 1fr;/s
    );
  });
});
