import { describe, expect, it } from 'vitest';
import registrationContactPayload from './auth-contact';

describe('registration contact payload', () => {
  it('submits only the contact fields the user actually entered', () => {
    expect(registrationContactPayload(' user@example.com ', '')).toEqual({
      email: 'user@example.com',
    });
    expect(registrationContactPayload('', ' 13800138000 ')).toEqual({
      phone: '13800138000',
    });
  });

  it('requires at least one registration contact', () => {
    expect(() => registrationContactPayload(' ', '')).toThrow(
      '请至少填写手机号或邮箱'
    );
  });
});
