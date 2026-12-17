import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const read = (relative: string): string =>
  readFileSync(fileURLToPath(new URL(relative, import.meta.url)), 'utf8');

describe('认证安全前端流程', () => {
  it('shows the same 12-character strong-password rule everywhere', () => {
    const source = [
      read('./RegisterView.vue'),
      read('./ResetPasswordView.vue'),
      read('./AccountCenterView.vue'),
    ].join('\n');

    expect(source).not.toContain('至少 8 位');
    expect(source).not.toContain('password.length < 8');
    expect(source).toContain('至少 12 位');
    expect(source).toContain('大写字母、小写字母、数字和符号');
  });

  it('keeps two-factor authentication out of the login, account and routing flows', () => {
    const source = [
      read('../store/index.ts'),
      read('../types.ts'),
      read('../router/index.ts'),
      read('./LoginView.vue'),
      read('./AccountCenterView.vue'),
    ].join('\n');

    // 登录是单步的：提交账号密码后直接建立会话。
    expect(read('../store/index.ts')).toContain("url: '/auth/login'");
    expect(read('../store/index.ts')).not.toContain("url: '/auth/mfa/");

    [
      '/auth/mfa',
      '/account/mfa',
      'mfa_enabled',
      'mfa_setup_required',
      'mfa_verified',
      'two_factor',
      'recovery_code',
      'otpauth',
      '双重验证',
      '动态验证码',
      '恢复码',
    ].forEach((removed) => {
      expect(source).not.toContain(removed);
    });
  });
});
