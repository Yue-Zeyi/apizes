import { describe, expect, it } from 'vitest';
import {
  PASSWORD_POLICY_TEXT,
  validateStrongPassword,
} from './password-policy';

describe('strong password policy', () => {
  it('requires length and all four character categories', () => {
    expect(PASSWORD_POLICY_TEXT).toContain('至少 12 位');
    expect(validateStrongPassword('Weakpass1!')).toContain('至少 12 位');
    expect(validateStrongPassword('lowercasepass2026!')).not.toBeNull();
    expect(validateStrongPassword('SecurePass2026!')).toBeNull();
  });

  it('rejects account identifiers and whitespace', () => {
    expect(
      validateStrongPassword('Developer2026!', ['developer'])
    ).not.toBeNull();
    expect(
      validateStrongPassword('AccountUser2026!', ['account@example.com'])
    ).not.toBeNull();
    expect(validateStrongPassword('Secure Pass2026!')).not.toBeNull();
  });
});
