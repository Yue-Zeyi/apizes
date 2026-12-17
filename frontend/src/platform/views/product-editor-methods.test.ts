import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const source = readFileSync(
  fileURLToPath(new URL('./ProductEditorView.vue', import.meta.url)),
  'utf8'
);

describe('product platform method editor', () => {
  it('exposes every method supported by the API contract', () => {
    ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'].forEach((method) => {
      expect(source).toContain(`value="${method}"`);
    });
  });

  it('keeps the visual upstream route editor aligned with the backend contract', () => {
    const providerSource = readFileSync(
      fileURLToPath(new URL('./ProviderManagementView.vue', import.meta.url)),
      'utf8'
    );

    ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'].forEach((method) => {
      expect(providerSource).toContain(`value="${method}"`);
    });
  });
});
