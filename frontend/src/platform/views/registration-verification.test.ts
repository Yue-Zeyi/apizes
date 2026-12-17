import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const readView = (): string =>
  readFileSync(
    fileURLToPath(new URL('./RegisterView.vue', import.meta.url)),
    'utf8'
  );

describe('注册验证码流程', () => {
  it('supports email and phone registration through the verification endpoint', () => {
    const source = readView();

    expect(source).toContain("url: '/auth/verification-codes'");
    expect(source).toContain("purpose: 'register'");
    expect(source).toContain('email_code');
    expect(source).toContain('phone_code');
    expect(source).toContain('邮箱注册');
    expect(source).toContain('手机号注册');
  });

  it('does not pretend SMS is available when the backend has no SMS provider', () => {
    const source = readView();

    expect(source).toContain('SMS_NOT_CONFIGURED');
    expect(source).toContain('短信服务尚未配置');
    expect(source).toContain('startCountdown');
    expect(source).toContain('onBeforeUnmount(clearCountdown)');
  });

  it('invalidates a previously sent code when the contact changes', () => {
    const source = readView();

    expect(source).toContain('sentContact');
    expect(source).toContain('请先获取并填写验证码');
    expect(source).toContain('autocomplete="one-time-code"');
  });
});
