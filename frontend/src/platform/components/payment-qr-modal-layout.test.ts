import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const VIEW_PATH = fileURLToPath(
  new URL('./PaymentQrModal.vue', import.meta.url)
);

describe('payment checkout window layout', () => {
  it('opens computer website payment in a user-triggered isolated window', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toContain('打开支付宝收银台');
    expect(source).toContain("window.open('', '_blank'");
    expect(source).toContain("new Blob([html], { type: 'text/html' })");
    expect(source).not.toContain('sandbox="allow-forms');
  });
});
