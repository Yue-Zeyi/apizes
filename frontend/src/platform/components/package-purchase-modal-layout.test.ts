import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const COMPONENT_PATH = fileURLToPath(
  new URL('./PackagePurchaseModal.vue', import.meta.url)
);

describe('package purchase modal layout', () => {
  it('fits the mobile viewport and lets payment methods wrap', () => {
    const source = readFileSync(COMPONENT_PATH, 'utf8');

    expect(source).toMatch(
      /<a-modal[^>]*width="min\(520px, calc\(100vw - 32px\)\)"/s
    );
    expect(source).toMatch(/<a-radio-group[^>]*class="payment-methods"/s);
    expect(source).toMatch(
      /:deep\(\.payment-methods\)\s*{[^}]*display:\s*flex[^}]*flex-wrap:\s*wrap/s
    );
  });
});
