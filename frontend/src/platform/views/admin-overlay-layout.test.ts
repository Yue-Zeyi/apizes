import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const readView = (name: string): string =>
  readFileSync(fileURLToPath(new URL(`./${name}`, import.meta.url)), 'utf8');

describe('admin overlay layout', () => {
  it('bounds provider drawers and credential modal to the viewport', () => {
    const source = readView('ProviderManagementView.vue');

    expect(source).toContain('width="min(720px, 100vw)"');
    expect(source).toContain('width="min(980px, 100vw)"');
    expect(source).toContain('width="min(560px, 100vw)"');
    expect(source).toContain('width="min(600px, calc(100vw - 32px))"');
  });

  it('bounds product overlays and stacks their mobile form grids', () => {
    const management = readView('ProductManagementView.vue');
    const editor = readView('ProductEditorView.vue');

    expect(management).toContain('width="min(760px, 100vw)"');
    expect(management).toContain('width="min(520px, calc(100vw - 32px))"');
    expect(management).toMatch(/<a-form[^>]*class="category-form"/s);
    expect(management).toMatch(
      /\.category-form\s+:deep\(\.arco-grid\)\s*{[^}]*display:\s*block/s
    );
    expect(editor).toContain('width="min(680px, calc(100vw - 32px))"');
    expect(editor).toMatch(/<a-form[^>]*class="package-form"/s);
    expect(editor).toMatch(
      /\.package-form\s+:deep\(\.arco-grid\)\s*{[^}]*display:\s*block/s
    );
  });

  it('keeps user operations and the balance modal fully visible', () => {
    const source = readView('UserManagementView.vue');

    expect(source).toContain(':scroll="{ x: 1940 }"');
    expect(source).toContain(
      '<a-table-column title="操作" :width="280" fixed="right"'
    );
    expect(source).toMatch(
      /<a-modal\s+[^>]*v-model:visible="adjustmentVisible"[^>]*width="min\(520px, calc\(100vw - 32px\)\)"/s
    );
  });
});
